"""Synchronize the installed Laravel application over explicit, verified FTPS."""

import ftplib
import hashlib
import io
import json
import os
from pathlib import Path, PurePosixPath
import ssl
import subprocess


APP = Path("App")
STATE = ".masrofy-deployment.json"
SOURCE_DIRS = {"app", "bootstrap", "config", "database", "public", "resources", "routes"}


def digest(data):
    return hashlib.sha256(data).hexdigest()


def managed(name):
    path = PurePosixPath(name)
    if path.is_absolute() or not path.parts or ".." in path.parts or "\\" in name:
        return False
    if any(part.startswith(".env") for part in path.parts):
        return False
    if name.startswith("database/migrations/"):
        return True
    if name.startswith(("bootstrap/cache/", "database/")):
        return False
    return path.parts[0] in SOURCE_DIRS | {"vendor"} or name in {"composer.json", "composer.lock"}


def files_to_deploy():
    tracked = subprocess.check_output(["git", "ls-files", "-z", "App"]).decode().split("\0")
    files = {}
    for name in filter(None, tracked):
        relative = name.removeprefix("App/")
        if managed(relative) and not relative.endswith("/.gitignore"):
            files[relative] = Path(name)
    for path in sorted((APP / "vendor").rglob("*")):
        if path.is_file():
            relative = path.relative_to(APP).as_posix()
            if managed(relative):
                files[relative] = path
    return files


def retrieve(ftp, name):
    result = io.BytesIO()
    try:
        ftp.retrbinary(f"RETR {name}", result.write)
    except ftplib.error_perm as error:
        if str(error).startswith("550"):
            return None
        raise
    return result.getvalue()


def upload(ftp, name, data, directories):
    for parent in reversed(PurePosixPath(name).parents):
        folder = parent.as_posix()
        if folder != "." and folder not in directories:
            try:
                ftp.mkd(folder)
            except ftplib.error_perm as error:
                if not str(error).startswith("550"):
                    raise
            directories.add(folder)
    ftp.storbinary(f"STOR {name}", io.BytesIO(data))
    if retrieve(ftp, name) != data:
        raise RuntimeError(f"FTPS verification failed for {name}")


def main():
    files = files_to_deploy()
    contents = {name: path.read_bytes() for name, path in files.items()}
    hashes = {name: digest(data) for name, data in contents.items()}
    context = ssl.create_default_context()
    with ftplib.FTP_TLS(context=context, timeout=60) as ftp:
        ftp.connect("ftpupload.net", 21)
        ftp.login(os.environ["FTP_USERNAME"], os.environ["FTP_PASSWORD"])
        ftp.prot_p()
        ftp.cwd("/htdocs")
        if retrieve(ftp, ".htaccess") is None or retrieve(ftp, "public/index.php") is None:
            raise RuntimeError("Expected the existing Masrofy Laravel installation in /htdocs")

        migrations = {name for name in files if name.startswith("database/migrations/")}
        remote_migrations = {PurePosixPath(name).name for name in ftp.nlst("database/migrations") if name.endswith(".php")}
        migration_changes = remote_migrations != {PurePosixPath(name).name for name in migrations}
        for name in sorted(migrations):
            remote = retrieve(ftp, name)
            if remote is None or remote.replace(b"\r\n", b"\n") != contents[name].replace(b"\r\n", b"\n"):
                migration_changes = True
        if migration_changes and os.environ.get("MIGRATIONS_APPLIED") != "true":
            raise RuntimeError("Database migrations changed. Apply them in phpMyAdmin, then run this workflow manually with the migration confirmation selected.")

        raw_state = retrieve(ftp, STATE)
        previous = json.loads(raw_state)["files"] if raw_state else {}
        remote_lock = retrieve(ftp, "composer.lock")
        same_lock = remote_lock is not None and remote_lock.replace(b"\r\n", b"\n") == contents["composer.lock"].replace(b"\r\n", b"\n")
        directories = set()
        uploaded = 0
        # The verified initial installation already contains the locked vendor packages.
        # Synchronize its app source and regenerated Composer metadata, then track hashes.
        for name, data in sorted(contents.items(), key=lambda item: (item[0] == "composer.lock", not item[0].startswith("vendor/"), item[0])):
            if previous.get(name) == hashes[name]:
                continue
            if not previous and same_lock and name.startswith("vendor/") and not name.startswith("vendor/composer/") and name != "vendor/autoload.php":
                continue
            if not previous and same_lock and retrieve(ftp, name) == data:
                continue
            upload(ftp, name, data, directories)
            uploaded += 1

        for name in sorted(previous.keys() - hashes.keys()):
            if not managed(name):
                raise RuntimeError(f"Unexpected path in remote deployment state: {name}")
            if retrieve(ftp, name) is not None:
                ftp.delete(name)

        state = json.dumps({"commit": os.environ["GITHUB_SHA"], "files": hashes}, separators=(",", ":")).encode()
        upload(ftp, STATE, state, directories)
        print(f"Verified FTPS deployment of {os.environ['GITHUB_SHA']} ({uploaded} updated files).")


if __name__ == "__main__":
    main()

"""Synchronize the installed Laravel application over explicit, verified FTPS."""

import ftplib
import hashlib
import io
import json
import os
from pathlib import Path, PurePosixPath
import re
import ssl
import subprocess


APP = Path("App")
STATE = ".masrofy-deployment.json"
INTENT = ".masrofy-deployment-pending.json"
ACTIVE = ".masrofy-deployment-active.json"
SOURCE_DIRS = {"app", "bootstrap", "config", "database", "public", "resources", "routes"}


def digest(data):
    return hashlib.sha256(data).hexdigest()


def managed(name):
    path = PurePosixPath(name)
    if not name.isprintable() or name != path.as_posix() or "\\" in name:
        return False
    if path.is_absolute() or ".." in path.parts:
        return False
    if any(part.startswith(".env") for part in path.parts):
        return False
    if len(path.parts) < 2:
        return name in {"composer.json", "composer.lock"}
    if path.name == ".gitignore" and path.parts[0] != "vendor":
        return False
    if name.startswith("database/migrations/"):
        return True
    if name == "bootstrap/cache" or name.startswith(("bootstrap/cache/", "database/")):
        return False
    return path.parts[0] in SOURCE_DIRS | {"vendor"}


def files_to_deploy():
    tracked = subprocess.check_output(["git", "ls-files", "-z", "App"]).decode().split("\0")
    files = {}
    for name in filter(None, tracked):
        relative = name.removeprefix("App/")
        if managed(relative):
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


def previous_files(ftp, directories):
    # An interrupted transfer may have left STATE truncated or out of date.
    marker = retrieve(ftp, ACTIVE)
    if marker not in (None, b"", b"1"):
        raise RuntimeError("Invalid remote deployment marker")
    interrupted = marker is not None
    raw = retrieve(ftp, INTENT if interrupted else STATE)
    if raw is None and not interrupted:
        return {}
    try:
        state = json.loads(raw)
        files = state["files"]
    except (ValueError, TypeError, KeyError) as error:
        raise RuntimeError("Invalid remote deployment state") from error
    pending = state.get("pending", False)
    if not isinstance(pending, bool) or (interrupted and not pending):
        raise RuntimeError("Invalid remote deployment state")
    if not isinstance(files, dict) or not {"composer.lock", "public/index.php"} <= files.keys():
        raise RuntimeError("Invalid remote deployment state")
    for name, checksum in files.items():
        if not managed(name):
            raise RuntimeError(f"Unexpected path in remote deployment state: {name!r}")
        if pending and checksum is None:
            continue
        if not isinstance(checksum, str) or not re.fullmatch("[0-9a-f]{64}", checksum):
            raise RuntimeError("Invalid checksum in remote deployment state")
    if interrupted:
        # Preserve the recovery information before replacing INTENT on a retry.
        upload(ftp, STATE, raw, directories)
        ftp.delete(ACTIVE)
    return files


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
        observed = {"public/index.php": retrieve(ftp, "public/index.php")}
        if retrieve(ftp, ".htaccess") is None or observed["public/index.php"] is None:
            raise RuntimeError("Expected the existing Masrofy Laravel installation in /htdocs")

        migrations = {name for name in files if name.startswith("database/migrations/")}
        remote_migrations = {PurePosixPath(name).name for name in ftp.nlst("database/migrations") if name.endswith(".php")}
        migration_changes = remote_migrations != {PurePosixPath(name).name for name in migrations}
        for name in sorted(migrations):
            remote = retrieve(ftp, name)
            observed[name] = remote
            if remote is None or remote.replace(b"\r\n", b"\n") != contents[name].replace(b"\r\n", b"\n"):
                migration_changes = True
        if migration_changes and os.environ.get("MIGRATIONS_APPLIED") != "true":
            raise RuntimeError("Database migrations changed. Apply them in phpMyAdmin, then run this workflow manually with the migration confirmation selected.")

        directories = set()
        previous = previous_files(ftp, directories)
        remote_lock = retrieve(ftp, "composer.lock")
        observed["composer.lock"] = remote_lock
        same_lock = remote_lock is not None and remote_lock.replace(b"\r\n", b"\n") == contents["composer.lock"].replace(b"\r\n", b"\n")
        # The verified initial installation already contains the locked vendor packages.
        initial_sync = not previous and same_lock
        if initial_sync:
            previous = {
                name: checksum for name, checksum in hashes.items()
                if name.startswith("vendor/") and not name.startswith("vendor/composer/") and name != "vendor/autoload.php"
            }

        # Trust only unchanged files until the final manifest has been verified.
        # Include both revisions so a retry can restore deletions or remove new files.
        known = dict.fromkeys(previous.keys() | hashes.keys())
        for name, checksum in hashes.items():
            # Preflight may have found a missing or changed file despite the old manifest.
            if name in observed and observed[name] != contents[name]:
                continue
            if previous.get(name) == checksum:
                known[name] = checksum
        intent = json.dumps({"pending": True, "files": known}, separators=(",", ":")).encode()
        upload(ftp, INTENT, intent, directories)
        # Only activate a complete, verified intent. Even a truncated marker
        # can safely point back to it if this transfer is interrupted.
        upload(ftp, ACTIVE, b"1", directories)

        uploaded = 0
        for name, data in sorted(contents.items(), key=lambda item: (item[0] == "composer.lock", not item[0].startswith("vendor/"), item[0])):
            if known[name] is not None:
                continue
            if initial_sync and retrieve(ftp, name) == data:
                continue
            upload(ftp, name, data, directories)
            uploaded += 1

        for name in sorted(previous.keys() - hashes.keys()):
            if retrieve(ftp, name) is not None:
                ftp.delete(name)

        state = json.dumps({"commit": os.environ["GITHUB_SHA"], "files": hashes}, separators=(",", ":")).encode()
        upload(ftp, STATE, state, directories)
        ftp.delete(ACTIVE)
        ftp.delete(INTENT)
        print(f"Verified FTPS deployment of {os.environ['GITHUB_SHA']} ({uploaded} updated files).")


if __name__ == "__main__":
    main()

"""Run Chrome suites on localhost with a fresh SQLite database and mail log per suite."""

import argparse
import base64
from contextlib import closing, contextmanager
from http.client import HTTPConnection
import os
from pathlib import Path
import shutil
import socket
import subprocess
import tempfile
import time


ROOT = Path(__file__).resolve().parents[1]
SUITES = (
    "write-guards", "audit-ui", "audit-replay", "planning-browser", "check", "archive",
    "batch1", "batch2", "batch3", "batch4", "batch5-docs", "batch6", "batch7", "batch8",
    "batch9", "batch10", "recovery",
)


def local_address():
    with socket.socket() as sock:
        sock.bind(("127.0.0.1", 0))
        return sock.getsockname()


def check_login(url):
    # Never print the response body, session cookies, or Laravel's private mail log.
    with closing(HTTPConnection(url.removeprefix("http://"), timeout=15)) as connection:
        connection.request("GET", "/login")
        response = connection.getresponse()
        if response.status != 200:
            raise RuntimeError(f"GET /login returned HTTP {response.status}. Check PHP and isolated storage.")
        if b'action="/demo"' not in response.read():
            raise RuntimeError("GET /login returned HTTP 200 without the demo form. Check DEMO_ENABLED.")


@contextmanager
def server(app, public, env, log):
    host, port = local_address()
    address = f"{host}:{port}"
    url = f"http://{address}"
    env = dict(env, APP_URL=url)
    # Laravel reads LARAVEL_STORAGE_PATH from $_ENV or $_SERVER. PHP's built-in
    # server can omit inherited variables from both when variables_order is GPCS.
    with log.open("wb") as output, subprocess.Popen(
        ["php", "-d", "variables_order=EGPCS", "-S", address, "-t", str(public)], cwd=app, env=env,
        stdout=output, stderr=subprocess.STDOUT,
    ) as process:
        try:
            for _ in range(100):
                if process.poll() is not None:
                    raise RuntimeError(f"PHP exited while starting {public.name}")
                try:
                    with socket.create_connection((host, port), timeout=0.2):
                        break
                except OSError:
                    time.sleep(0.1)
            else:
                raise RuntimeError(f"Timed out starting {public.name}")
            yield url, env
        finally:
            if process.poll() is None:
                process.terminate()
                process.wait(timeout=10)


def run(root, suites):
    app = root / "App"
    app.mkdir()
    # Copy the installed application without local .env files, runtime data or caches.
    for name in ("app", "config", "resources", "routes", "public", "tests", "vendor", "database/migrations"):
        shutil.copytree(ROOT / "App" / name, app / name)
    shutil.copytree(ROOT / "App/bootstrap", app / "bootstrap", ignore=shutil.ignore_patterns("cache"))
    (app / "bootstrap/cache").mkdir()
    for name in ("artisan", "composer.json", "composer.lock"):
        shutil.copy2(ROOT / "App" / name, app / name)
    # An inherited APP_CONFIG_CACHE can override even an explicit test database.
    settings = ("APP_", "LARAVEL_", "DB_", "SESSION_", "CACHE_", "MAIL_", "LOG_", "VIEW_")
    env = {key: value for key, value in os.environ.items() if not key.startswith(settings)}
    env.update(APP_ENV="local", APP_DEBUG="false", DEMO_ENABLED="true",
               DB_CONNECTION="sqlite", DB_FOREIGN_KEYS="true", SESSION_DRIVER="file",
               CACHE_STORE="file", LOG_CHANNEL="single", MAIL_MAILER="log", QUEUE_CONNECTION="sync")
    with server(app, ROOT / "docs", env, root / "tour.log") as (tour, _):
        for suite in suites:
            storage = root / suite
            for folder in ("logs", "framework/cache/data", "framework/views", "framework/sessions", "app/private"):
                (storage / folder).mkdir(parents=True)
            db = storage / "test.sqlite"
            db.touch()
            isolated = dict(env, DB_DATABASE=str(db), MASROFY_BATCH4_DB=str(db),
                            APP_KEY="base64:" + base64.b64encode(os.urandom(32)).decode(),
                            LARAVEL_STORAGE_PATH=str(storage),
                            MASROFY_TEST_LOG=str(storage / "logs/laravel.log"))
            print(f"Running {suite}", flush=True)
            subprocess.run(["php", "artisan", "migrate", "--database=sqlite", "--quiet"], cwd=app,
                           env=isolated, check=True, timeout=60)
            with server(app, app / "public", isolated, storage / "server.log") as (url, test_env):
                check_login(url)
                args = [tour] if suite == "batch5-docs" else [url, tour]
                subprocess.run(["node", "--unhandled-rejections=strict", f"tests/{suite}.cjs", *args],
                               cwd=app, env=test_env, check=True, timeout=240)


if __name__ == "__main__":
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument("--suite", action="append", choices=SUITES,
                        help="Run only this suite. Repeat to select more than one.")
    options = parser.parse_args()
    # PHP's Windows writability check needs the per-user temp folder's inherited ACL.
    directory = Path(tempfile.gettempdir()) / ("masrofy-" + os.urandom(10).hex())
    directory.mkdir(mode=0o777 if os.name == "nt" else 0o700)
    try:
        run(directory, options.suite or SUITES)
    finally:
        shutil.rmtree(directory)

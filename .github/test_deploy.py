"""Offline deployment regressions. Run with python3 .github/test_deploy.py."""

from contextlib import redirect_stdout
import ftplib
import io
import json
import os
from pathlib import Path
from tempfile import TemporaryDirectory
import unittest
from unittest.mock import patch

import deploy_infinityfree as deploy


MIGRATION = "database/migrations/001_create_tables.php"
ORIGINAL = {
    "app/A.php": b"original A",
    "app/B.php": b"original B",
    "composer.lock": b"locked packages",
    "public/index.php": b"entry point",
    "vendor/package/file.php": b"library",
    MIGRATION: b"migration\n",
}
UPDATED = {**ORIGINAL, "app/A.php": b"updated A", "app/B.php": b"updated B"}


def hashes(files):
    return {name: deploy.digest(data) for name, data in files.items()}


class DeployTests(unittest.TestCase):
    def setUp(self):
        folder = TemporaryDirectory()
        self.addCleanup(folder.cleanup)
        self.root = Path(folder.name)
        self.remote = {**ORIGINAL, ".htaccess": b"host rules", deploy.STATE: json.dumps(
            {"commit": "initial", "files": hashes(ORIGINAL)}).encode()}
        self.writes = []
        self.fail_at = None
        self.corrupt_at = None
        self.enterContext(patch.dict(os.environ, {
            "FTP_USERNAME": "fixture", "FTP_PASSWORD": "fixture", "GITHUB_SHA": "test",
        }, clear=True))
        self.enterContext(patch.object(deploy.ssl, "create_default_context"))
        connection = self.enterContext(patch.object(deploy.ftplib, "FTP_TLS"))
        ftp = connection.return_value.__enter__.return_value
        ftp.nlst.return_value = [MIGRATION]
        ftp.retrbinary.side_effect = self.read
        ftp.storbinary.side_effect = self.write
        ftp.delete.side_effect = self.delete

    def read(self, command, receive):
        name = command.removeprefix("RETR ")
        if name not in self.remote:
            raise ftplib.error_perm("550 missing")
        receive(self.remote[name])

    def write(self, command, stream):
        name = command.removeprefix("STOR ")
        self.writes.append(name)
        data = stream.read()
        if self.fail_at == name:
            self.remote[name] = data[:len(data) // 2]
            raise ConnectionError("interrupted upload")
        self.remote[name] = b"corrupted" if name == self.corrupt_at else data

    def delete(self, name):
        del self.remote[name]
        if self.fail_at == name:
            raise ConnectionError("interrupted deletion")

    def release(self, files):
        paths = {}
        for name, data in files.items():
            path = self.root / name
            path.parent.mkdir(parents=True, exist_ok=True)
            path.write_bytes(data)
            paths[name] = path
        with patch.object(deploy, "files_to_deploy", return_value=paths), redirect_stdout(io.StringIO()):
            deploy.main()

    def interrupt(self, files, name):
        self.fail_at = name
        with self.assertRaises(ConnectionError):
            self.release(files)
        self.fail_at = None

    def assert_deployed(self, files):
        self.assertEqual(json.loads(self.remote[deploy.STATE])["files"], hashes(files))
        self.assertEqual({k: v for k, v in self.remote.items() if deploy.managed(k)}, files)
        self.assertEqual(self.remote[".htaccess"], b"host rules")
        self.assertNotIn(deploy.INTENT, self.remote)
        self.assertNotIn(deploy.ACTIVE, self.remote)

    def test_rollback_repairs_completed_and_partial_uploads(self):
        self.interrupt(UPDATED, "app/B.php")
        self.assertEqual(self.remote["app/A.php"], b"updated A")
        self.assertEqual(self.remote["app/B.php"], b"upda")
        self.release(ORIGINAL)
        self.assert_deployed(ORIGINAL)
        self.assertNotIn("vendor/package/file.php", self.writes)

    def test_retry_then_different_revision_cleans_orphans(self):
        added = {**UPDATED, "app/Added.php": b"new file"}
        self.interrupt(added, "app/B.php")
        self.interrupt(UPDATED, "app/A.php")
        self.release(UPDATED)
        self.assert_deployed(UPDATED)

    def test_interrupted_deletion_can_be_reversed(self):
        target = dict(ORIGINAL)
        del target["app/B.php"]
        self.interrupt(target, "app/B.php")
        self.release(ORIGINAL)
        self.assert_deployed(ORIGINAL)

    def test_truncated_final_manifest_can_be_recovered(self):
        self.interrupt(UPDATED, deploy.STATE)
        self.release(UPDATED)
        self.assert_deployed(UPDATED)

    def test_recovery_survives_more_interruptions(self):
        self.interrupt(UPDATED, "app/B.php")
        self.interrupt(ORIGINAL, deploy.STATE)
        self.interrupt(ORIGINAL, deploy.INTENT)
        self.interrupt(ORIGINAL, deploy.ACTIVE)
        self.release(ORIGINAL)
        self.assert_deployed(ORIGINAL)

    def test_unverified_intent_never_changes_application_files(self):
        self.corrupt_at = deploy.INTENT
        with self.assertRaisesRegex(RuntimeError, "verification failed"):
            self.release(UPDATED)
        self.assertEqual(self.writes, [deploy.INTENT])
        self.corrupt_at = None
        self.release(UPDATED)
        self.assert_deployed(UPDATED)

    def test_incomplete_recovery_data_fails_closed(self):
        self.interrupt(UPDATED, "app/B.php")
        for value in (b"{", self.remote[deploy.STATE], None):
            with self.subTest(value=value):
                if value is None:
                    del self.remote[deploy.INTENT]
                else:
                    self.remote[deploy.INTENT] = value
                self.writes.clear()
                with self.assertRaises(RuntimeError):
                    self.release(ORIGINAL)
                self.assertEqual(self.writes, [])

    def test_migration_gate_precedes_writes(self):
        target = {**ORIGINAL, MIGRATION: b"new migration"}
        with self.assertRaisesRegex(RuntimeError, "Database migrations changed"):
            self.release(target)
        self.assertEqual(self.writes, [])
        os.environ["MIGRATIONS_APPLIED"] = "true"
        self.release(target)
        self.assert_deployed(target)

    def test_preflight_reads_override_stale_manifest_hashes(self):
        for name in (MIGRATION, "public/index.php", "composer.lock"):
            self.remote[name] = b"incomplete remote copy"
        with self.assertRaisesRegex(RuntimeError, "Database migrations changed"):
            self.release(ORIGINAL)
        self.assertEqual(self.writes, [])
        os.environ["MIGRATIONS_APPLIED"] = "true"
        self.release(ORIGINAL)
        self.assert_deployed(ORIGINAL)
        del os.environ["MIGRATIONS_APPLIED"]
        self.release(ORIGINAL)
        self.assert_deployed(ORIGINAL)

    def test_invalid_remote_paths_fail_before_any_writes(self):
        for name in (".env", "/app/debug", "app/../config/test.php", "app/./test.php",
                     "app/another\nfile", "database/test.sqlite", "bootstrap//cache/test.php",
                     "storage/logs/test.log", "public/.env.example", "vendor\\test", ".htaccess",
                     "bootstrap/cache", "bootstrap/cache/config.php", "public/.gitignore", "app"):
            with self.subTest(name=name):
                self.writes.clear()
                files = {**hashes(ORIGINAL), name: deploy.digest(b"unmanaged")}
                self.remote[deploy.STATE] = json.dumps({"commit": "initial", "files": files}).encode()
                with self.assertRaises(RuntimeError):
                    self.release(UPDATED)
                self.assertEqual(self.writes, [])

    def test_malformed_manifest_fails_before_writes(self):
        invalid = [b"", b"{", b"null", b'{"files":[]}', b'{"files":{}}']
        for checksum in (None, 1234, "broken"):
            files = {**hashes(ORIGINAL), "app/A.php": checksum}
            invalid.append(json.dumps({"commit": "initial", "files": files}).encode())
        for raw in invalid:
            with self.subTest(raw=raw):
                self.writes.clear()
                self.remote[deploy.STATE] = raw
                with self.assertRaises(RuntimeError):
                    self.release(UPDATED)
                self.assertEqual(self.writes, [])

    def test_first_sync_preserves_verified_vendor_and_checks_metadata(self):
        del self.remote[deploy.STATE]
        target = {**ORIGINAL, "vendor/composer/package.php": b"metadata"}
        self.release(target)
        self.assert_deployed(target)
        self.assertNotIn("vendor/package/file.php", self.writes)
        self.assertIn("vendor/composer/package.php", self.writes)


if __name__ == "__main__":
    unittest.main()

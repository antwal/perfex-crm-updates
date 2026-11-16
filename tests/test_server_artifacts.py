import json
import logging
from pathlib import Path
import subprocess
import sys
import tempfile
from types import SimpleNamespace
import unittest
from unittest.mock import patch


SHARED = Path(__file__).resolve().parents[1] / "server/_shared"
sys.path.insert(0, str(SHARED))

import run_artifacts
import fake_update_server


class RunArtifactTests(unittest.TestCase):
    def setUp(self):
        self.temp = tempfile.TemporaryDirectory()
        self.addCleanup(self.temp.cleanup)
        self.root = Path(self.temp.name)
        (self.root / "server").mkdir()
        (self.root / "server/app.py").write_text("print('fixture')\n")
        self.output = self.root / "evidence"

    def create_run(self):
        return run_artifacts.RunArtifacts(self.root, self.output)

    def test_runs_and_repeated_cases_have_distinct_retained_directories(self):
        with patch.object(run_artifacts, "timestamp", return_value="fixed"):
            first = self.create_run()
            second = self.create_run()
        one = first.directory("fixtures", "repeated")
        two = first.directory("fixtures", "repeated")
        (one / "driver.php").write_text("fixture")
        self.assertNotEqual(first.path, second.path)
        self.assertNotEqual(one, two)
        first.finish()
        self.assertTrue((one / "driver.php").is_file())
        self.assertEqual(first.path.stat().st_mode & 0o777, 0o700)

    def test_without_git_keeps_hashes_and_declares_missing_traceability(self):
        with patch.object(run_artifacts.subprocess, "run", side_effect=FileNotFoundError("git")):
            run = self.create_run()
            run.finish()
        metadata = json.loads((run.path / "metadata.json").read_text())
        self.assertIsNone(metadata["initial"]["git"]["commit"])
        self.assertIn("server/app.py", metadata["initial"]["inputs"])
        self.assertTrue(metadata["inputs_stable"])
        self.assertFalse(metadata["final_verification_eligible"])
        self.assertEqual(metadata["status"], "complete")
        subprocess.run(["git", "-C", str(self.root), "init", "-q"], check=True)
        without_head = self.create_run()
        without_head.finish()
        self.assertIsNone(without_head.metadata["initial"]["git"]["commit"])
        self.assertIn("server/app.py", without_head.metadata["initial"]["inputs"])
        self.assertFalse(without_head.metadata["final_verification_eligible"])

    def test_changed_added_and_removed_inputs_make_run_non_conclusive(self):
        for change in ("changed", "added", "removed"):
            with self.subTest(change=change):
                source = self.root / "server/app.py"
                source.write_text("before\n")
                extra = self.root / "server/extra.py"
                if extra.exists():
                    extra.unlink()
                run = self.create_run()
                if change == "changed":
                    source.write_text("after\n")
                elif change == "added":
                    extra.write_text("new\n")
                else:
                    source.unlink()
                run.finish()
                metadata = json.loads((run.path / "metadata.json").read_text())
                self.assertFalse(metadata["inputs_stable"])
                self.assertFalse(metadata["final_verification_eligible"])

    def test_metadata_write_failure_remains_explicit_and_unfinalized_on_disk(self):
        run = self.create_run()
        (run.path / "metadata.json.tmp").mkdir()
        with self.assertRaises(OSError):
            run.finish()
        metadata = json.loads((run.path / "metadata.json").read_text())
        self.assertEqual(metadata["status"], "running")
        self.assertFalse(metadata["final_verification_eligible"])

    def test_unusable_log_destination_does_not_fall_back_to_source_folder(self):
        self.output.mkdir()
        args = SimpleNamespace(tls_key="", tls_cert="", generate_cert=False,
                               artifacts_dir="", log_file=str(self.output))
        with self.assertRaises(OSError):
            fake_update_server.run(args, str(self.root / "server"), "fixture")
        self.assertFalse((self.root / "server/server.log").exists())

    def test_fixture_mutations_and_private_outputs_are_not_source_changes(self):
        (self.root / "server/venv").mkdir()
        (self.root / "server/venv/private.py").write_text("not an input")
        (self.root / "server/key.pem").write_text("fake key")
        (self.root / "server/server.log").write_text("fake log")
        run = self.create_run()
        fixture = run.directory("fixtures", "negative")
        (fixture / "app.py").write_text("deliberately changed")
        run.finish()
        metadata = json.loads((run.path / "metadata.json").read_text())
        self.assertTrue(metadata["inputs_stable"])
        self.assertEqual(set(metadata["initial"]["inputs"]), {"server/app.py"})

    def test_git_commit_dirty_state_and_new_source_are_recorded(self):
        def git(*args):
            return subprocess.run(["git", "-C", str(self.root), *args],
                                  check=True, capture_output=True, text=True).stdout.strip()
        git("init", "-q")
        (self.root / ".gitignore").write_text("/evidence/\n")
        git("add", "server/app.py", ".gitignore")
        git("-c", "user.name=Fixture", "-c", "user.email=fixture@example.test",
            "-c", "commit.gpgsign=false", "commit", "-qm", "Fixture")
        clean = self.create_run()
        clean.finish()
        self.assertTrue(clean.metadata["final_verification_eligible"])
        removed = self.create_run()
        source = self.root / "server/app.py"
        original = source.read_text()
        source.unlink()
        removed.finish()
        self.assertFalse(removed.metadata["inputs_stable"])
        self.assertNotIn("server/app.py", removed.metadata["final"]["inputs"])
        source.write_text(original)
        (self.root / "server/new.py").write_text("new input")
        dirty = self.create_run()
        dirty.finish()
        self.assertEqual(dirty.metadata["initial"]["git"]["commit"], git("rev-parse", "HEAD"))
        self.assertTrue(dirty.metadata["initial"]["git"]["dirty"])
        self.assertIn("server/new.py", dirty.metadata["initial"]["inputs"])
        self.assertFalse(dirty.metadata["final_verification_eligible"])

    def test_creation_and_finalization_errors_are_not_success_shaped(self):
        self.output.write_text("not a directory")
        with self.assertRaises(OSError):
            self.create_run()
        self.output.unlink()
        run = self.create_run()
        with patch.object(run_artifacts, "snapshot", side_effect=OSError("input unreadable")):
            with self.assertRaisesRegex(OSError, "input unreadable"):
                run.finish()
        metadata = json.loads((run.path / "metadata.json").read_text())
        self.assertEqual(metadata["status"], "incomplete")
        self.assertFalse(metadata["final_verification_eligible"])

    def test_scoped_logging_retains_messages_and_restores_state_after_error(self):
        logger = logging.getLogger()
        previous_level, previous_handlers = logger.level, logger.handlers[:]
        log = self.root / "requests.log"
        with self.assertRaisesRegex(RuntimeError, "fixture"):
            with run_artifacts.scoped_log(log):
                logging.info("request retained")
                raise RuntimeError("fixture")
        self.assertIn("request retained", log.read_text())
        self.assertEqual(logger.level, previous_level)
        self.assertEqual(logger.handlers, previous_handlers)
        with run_artifacts.scoped_log(log):
            logging.info("next request")
        self.assertEqual(log.read_text().count("next request"), 1)

    def test_subprocess_outputs_survive_failures_and_timeouts(self):
        run = self.create_run()
        failed = run.directory("processes", "failed")
        result = run_artifacts.capture_process(
            [sys.executable, "-c", "import sys; print('out'); print('err', file=sys.stderr); sys.exit(3)"],
            failed, text=True, timeout=5)
        self.assertEqual(result.returncode, 3)
        self.assertEqual((failed / "stdout.log").read_text(), "out\n")
        self.assertEqual((failed / "stderr.log").read_text(), "err\n")
        timed = run.directory("processes", "timed")
        with self.assertRaises(subprocess.TimeoutExpired):
            run_artifacts.capture_process(
                [sys.executable, "-u", "-c", "import time; print('before timeout'); time.sleep(10)"],
                timed, timeout=0.5)
        self.assertIn(b"before timeout", (timed / "stdout.log").read_bytes())

    def test_generated_tls_stays_in_distinct_private_run_directories(self):
        args = SimpleNamespace(generate_cert=True, artifacts_dir=str(self.output),
                               tls_cert="", tls_key="")
        self.output.mkdir()
        with patch.object(fake_update_server.subprocess, "check_call") as generate:
            def write_pair(command, **kwargs):
                Path(command[command.index("-out") + 1]).write_text("fake certificate")
                Path(command[command.index("-keyout") + 1]).write_text("fake key")
            generate.side_effect = write_pair
            fake_update_server.maybe_generate_cert(args, self.root / "server")
            first = Path(args.tls_key)
            args.tls_cert, args.tls_key = "", ""
            fake_update_server.maybe_generate_cert(args, self.root / "server")
        self.assertNotEqual(first, Path(args.tls_key))
        self.assertTrue(first.is_file())
        self.assertEqual(first.stat().st_mode & 0o777, 0o600)
        self.assertFalse((self.root / "server/key.pem").exists())


if __name__ == "__main__":
    unittest.main()

import os
from pathlib import Path
import shutil
import socket
import ssl
import subprocess
import sys
import time
import unittest
import urllib.error
import urllib.request


SERVER = Path(__file__).resolve().parents[1]
MODULE = SERVER.parent / "modules" / "custom_update"
# The servers build custom_update packages from that folder; a repository hosting another module skips those tests.
needs_custom_update = unittest.skipUnless(MODULE.is_dir(), "modules/custom_update is not in this repository")
sys.path.insert(0, str(SERVER / "_shared"))
from run_artifacts import capture_process, get_run, start_process


class LauncherTests(unittest.TestCase):
    def setUp(self):
        self.root = get_run().directory("launchers", self._testMethodName)
        for name in ("_common.sh", "public-access.sh", "purchase-code.sh", "github-release.sh"):
            shutil.copy2(SERVER / name, self.root / name)
        for name in ("public-access", "purchase-code", "github-release"):
            (self.root / name).mkdir()
            shutil.copy2(SERVER / name / "app.py", self.root / name / "app.py")
        shutil.copytree(SERVER / "_shared", self.root / "_shared", ignore=shutil.ignore_patterns("__pycache__"))
        (self.root / "venv/bin").mkdir(parents=True)
        (self.root / "venv/bin/python").write_text("")
        (self.root / "venv/bin/python").chmod(0o755)
        self.bin = self.root / "bin"
        self.bin.mkdir()
        (self.bin / "python3").symlink_to(sys.executable)
        self.ngrok = self.bin / "ngrok"
        self.ngrok.write_text(
            '#!/bin/sh\nprintf "%s\\n" "$@" > "$NGROK_TEST_ARGS"\necho $$ > "$NGROK_TEST_PID"\n'
            'echo \'{"url":"https://random.example.test"}\'\n'
            'exec sleep 30\n'
        )
        self.ngrok.chmod(0o755)
        self.args_file = self.root / "ngrok-args"
        self.env = dict(os.environ, PATH=str(self.bin) + os.pathsep + os.environ["PATH"],
                        NGROK_TEST_ARGS=str(self.args_file), NGROK_TEST_PID=str(self.root / "ngrok-pid"))
        self.env.pop("NGROK_DOMAIN", None)
        self.env.pop("VIRTUAL_ENV", None)
        self.env["NGROK_DOMAIN"] = "ignored.example.test"
        self.env["CUSTOM_UPDATE_MODULE_SOURCE"] = str(MODULE)

    def run_launcher(self, name, *args):
        artifacts = get_run().directory("processes", name)
        result = capture_process(
            [str(self.root / (name + ".sh")), "--artifacts-dir", str(artifacts), *args],
            artifacts, env=self.env, text=True, timeout=10)
        for path in (self.args_file, self.root / "ngrok-pid"):
            if path.exists():
                shutil.copy2(path, artifacts / path.name)
        return result

    def test_help_handles_broken_venv_without_starting_ngrok(self):
        for name in ("public-access", "purchase-code", "github-release"):
            result = self.run_launcher(name, "--help")
            self.assertEqual(result.returncode, 0, result.stderr)
            self.assertIn("--ngrok-domain", result.stdout)
            self.assertIn("--public-url", result.stdout)
            self.assertFalse(self.args_file.exists())

    def test_default_and_domain_options_start_correct_tunnel(self):
        for name in ("public-access", "purchase-code"):
            for args, domain in [((), None), (("--ngrok-domain", "my.example.test"), "my.example.test")]:
                with self.subTest(name=name, args=args):
                    (self.root / name / "app.py").write_text(
                        'import sys\nprint("APP ARGS:", repr(sys.argv[1:]), flush=True)\n'
                    )
                    result = self.run_launcher(name, *args)
                    self.assertEqual(result.returncode, 0, result.stderr)
                    ngrok_args = self.args_file.read_text().splitlines()
                    self.assertIn("http", ngrok_args)
                    self.assertIn("--public-url", result.stdout)
                    self.assertIn("https://random.example.test", result.stdout)
                    if domain:
                        self.assertEqual(ngrok_args[ngrok_args.index("--url") + 1], "https://" + domain)
                    else:
                        self.assertNotIn("--url", ngrok_args)
                    pid = int((self.root / "ngrok-pid").read_text())
                    for _ in range(50):
                        try:
                            os.kill(pid, 0)
                        except ProcessLookupError:
                            break
                        time.sleep(0.1)
                    else:
                        self.fail(f"ngrok process {pid} was not stopped")
                    self.args_file.unlink()

    def test_invalid_missing_domain_fails_without_starting(self):
        result = self.run_launcher("public-access", "--ngrok-domain")
        self.assertNotEqual(result.returncode, 0)
        self.assertFalse(self.args_file.exists())

    def test_conflicting_tunnel_options_fail(self):
        for args in (("--ngrok-domain", "bad/path"), ("--ngrok", "--public-url", "https://example.test"),
                     ("--no-ngrok", "--ngrok-domain", "example.test")):
            result = self.run_launcher("public-access", *args)
            self.assertNotEqual(result.returncode, 0)
            self.assertFalse(self.args_file.exists())

    def test_tls_options_conflict_with_ngrok_tunnel(self):
        for args in (("--generate-cert",), ("--tls-cert", "c.pem", "--tls-key", "k.pem"),
                     ("--ngrok-domain", "my.example.test", "--tls-cert=c.pem")):
            with self.subTest(args=args):
                result = self.run_launcher("public-access", *args)
                self.assertEqual(result.returncode, 2)
                self.assertIn("--no-ngrok", result.stderr)
                self.assertFalse(self.args_file.exists())

    def test_tls_options_allowed_without_ngrok_tunnel(self):
        (self.root / "public-access/app.py").write_text(
            'import sys\nprint("APP ARGS:", repr(sys.argv[1:]), flush=True)\n'
        )
        for args in (("--no-ngrok", "--generate-cert"),
                     ("--public-url", "https://external.example.test", "--tls-cert", "c.pem")):
            with self.subTest(args=args):
                result = self.run_launcher("public-access", *args)
                self.assertEqual(result.returncode, 0, result.stderr)
                self.assertFalse(self.args_file.exists())

    def test_ngrok_occupied_domain_reports_full_error(self):
        self.ngrok.write_text(
            '#!/bin/sh\n'
            'echo "ERROR: failed to start tunnel: endpoint is already online"\n'
            'echo "ERROR: stop the existing endpoint"\n'
            'echo "ERROR: use pooling only for load balancing"\n'
            'echo "ERROR: details"\n'
            'echo "ERROR: ERR_NGROK_334"\n'
            'echo "ERROR: more details"\n'
            'exit 1\n'
        )
        result = self.run_launcher("public-access", "--ngrok-domain", "my.example.test")
        self.assertNotEqual(result.returncode, 0)
        self.assertIn("endpoint is already online", result.stderr)
        self.assertIn("ERR_NGROK_334", result.stderr)
        self.assertIn("ngrok.log", result.stderr)

    def test_external_public_url_skips_tunnel(self):
        (self.root / "public-access/app.py").write_text(
            'import sys\nprint("APP ARGS:", repr(sys.argv[1:]), flush=True)\n'
        )
        result = self.run_launcher("public-access", "--public-url", "https://external.example.test")
        self.assertEqual(result.returncode, 0, result.stderr)
        self.assertIn("https://external.example.test", result.stdout)
        self.assertFalse(self.args_file.exists())

    @needs_custom_update
    def test_local_servers_serve_manifests_and_enforce_purchase_code(self):
        for name in ("public-access", "purchase-code"):
            with self.subTest(name=name):
                with socket.socket() as sock:
                    sock.bind(("127.0.0.1", 0))
                    port = sock.getsockname()[1]
                artifacts = get_run().directory("processes", name + "-local")
                command = [str(self.root / (name + ".sh")), "--no-ngrok", "--host", "127.0.0.1",
                           "--port", str(port), "--artifacts-dir", str(artifacts)]
                with start_process(command, artifacts, env=self.env, text=True) as process:
                    try:
                        url = f"http://127.0.0.1:{port}/module-update/update-manifest.json"
                        for _ in range(50):
                            if process.poll() is not None:
                                self.fail("Server exited: " + (artifacts / "stderr.log").read_text())
                            try:
                                request = urllib.request.Request(url, headers={"Authorization": "Bearer TEST-VALID-CODE"})
                                with urllib.request.urlopen(request, timeout=1) as response:
                                    self.assertIn(b"module_packages", response.read())
                                break
                            except (OSError, urllib.error.URLError):
                                time.sleep(0.1)
                        else:
                            self.fail("Server did not become ready")
                        if name == "purchase-code":
                            with self.assertRaises(urllib.error.HTTPError) as error:
                                urllib.request.urlopen(url, timeout=1)
                            self.assertEqual(error.exception.code, 401)
                    finally:
                        process.terminate()
                        process.wait(timeout=5)

    @needs_custom_update
    @unittest.skipUnless(shutil.which("openssl"), "openssl is required for generated TLS")
    def test_generated_tls_and_explicit_log_stay_in_the_run_directory(self):
        artifacts = get_run().directory("manual-tls", "restarts")
        for attempt in range(2):
            with socket.socket() as sock:
                sock.bind(("127.0.0.1", 0))
                port = sock.getsockname()[1]
            command = [str(self.root / "public-access.sh"), "--no-ngrok", "--host", "127.0.0.1",
                       "--port", str(port), "--generate-cert", "--artifacts-dir", str(artifacts),
                       "--log-file", str(artifacts / "requests.log")]
            output = get_run().directory("processes", "generated-tls")
            with start_process(command, output, env=self.env) as process:
                try:
                    for _ in range(100):
                        if process.poll() is not None:
                            self.fail("TLS server exited: " + (output / "stderr.log").read_text())
                        certs = sorted(artifacts.glob("tls-*/cert.pem"))
                        if len(certs) == attempt + 1:
                            try:
                                newest = max(certs, key=lambda path: path.stat().st_mtime_ns)
                                context = ssl.create_default_context(cafile=str(newest))
                                with urllib.request.urlopen(f"https://127.0.0.1:{port}/",
                                                            context=context, timeout=1) as response:
                                    self.assertEqual(response.status, 200)
                                break
                            except (OSError, urllib.error.URLError):
                                pass
                        time.sleep(0.1)
                    else:
                        self.fail("Generated TLS server did not become ready")
                finally:
                    process.terminate()
                    process.wait(timeout=5)
        keys = list(artifacts.glob("tls-*/key.pem"))
        self.assertEqual(len(keys), 2)
        self.assertTrue(all(path.stat().st_mode & 0o777 == 0o600 for path in keys))
        self.assertEqual((artifacts / "requests.log").read_text().count("public-access server listening"), 2)
        self.assertFalse((self.root / "public-access/server.log").exists())
        self.assertFalse((self.root / "public-access/cert.pem").exists())


if __name__ == "__main__":
    unittest.main()

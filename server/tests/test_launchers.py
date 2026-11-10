import os
from pathlib import Path
import shutil
import socket
import subprocess
import sys
import tempfile
import time
import unittest
import urllib.error
import urllib.request


SERVER = Path(__file__).resolve().parents[1]


class LauncherTests(unittest.TestCase):
    def setUp(self):
        self.temp = tempfile.TemporaryDirectory()
        self.addCleanup(self.temp.cleanup)
        self.root = Path(self.temp.name)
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

    def run_launcher(self, name, *args):
        return subprocess.run([str(self.root / (name + ".sh")), *args],
                              env=self.env, text=True, capture_output=True, timeout=10)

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

    def test_local_servers_serve_manifests_and_enforce_purchase_code(self):
        for name in ("public-access", "purchase-code"):
            with self.subTest(name=name):
                with socket.socket() as sock:
                    sock.bind(("127.0.0.1", 0))
                    port = sock.getsockname()[1]
                command = [str(self.root / (name + ".sh")), "--no-ngrok", "--host", "127.0.0.1",
                           "--port", str(port)]
                with subprocess.Popen(command, env=self.env, stdout=subprocess.DEVNULL,
                                      stderr=subprocess.PIPE, text=True) as process:
                    try:
                        url = f"http://127.0.0.1:{port}/core-history/update-manifest.json"
                        for _ in range(50):
                            if process.poll() is not None:
                                self.fail("Server exited: " + process.stderr.read())
                            try:
                                request = urllib.request.Request(url, headers={"Authorization": "Bearer TEST-VALID-CODE"})
                                with urllib.request.urlopen(request, timeout=1) as response:
                                    self.assertIn(b"core_history", response.read())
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


if __name__ == "__main__":
    unittest.main()

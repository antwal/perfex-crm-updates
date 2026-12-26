import json
from pathlib import Path
import shutil
import ssl
import socket
import subprocess
import sys
import time
import unittest
import urllib.error
import urllib.request


SERVER = Path(__file__).resolve().parents[1]
MODULE = SERVER.parent / "modules" / "custom_update"
# The emulation serves custom_update packages built from that folder; a repository hosting another module skips it.
needs_custom_update = unittest.skipUnless(MODULE.is_dir(), "modules/custom_update is not in this repository")
sys.path.insert(0, str(SERVER / "_shared"))
from run_artifacts import capture_process, get_run, start_process

PHP_DRIVER = r"""<?php
define('BASEPATH', __DIR__);
define('CUSTOM_UPDATE_GITHUB_API_BASE', $argv[1]);
require_once $argv[2] . '/libraries/custom_update/bootstrap.php';
$allowedHosts = isset($argv[5]) && $argv[5] !== '' ? explode(',', $argv[5]) : [];
$provider = new Custom_update_github_provider('fake', $argv[3], 'test', null, $allowedHosts);

try {
    $inventory = json_decode($argv[4], true) ?: ['custom_update' => $argv[4]];
    $r = (new Custom_update_resolver($provider))->resolve($provider->fetchContext(), $inventory);
    echo json_encode([
        'module' => $r['offers'][0]['to_version'] ?? null,
        'offers' => array_map(fn ($o) => $o['module'] . ' ' . $o['to_version'], $r['offers']),
        'skipped' => array_map(fn ($s) => $s['module'] . ' ' . $s['reason'], $r['skipped']),
        'unattributed' => $r['unattributed'],
        'update_available' => $r['update_available'],
    ]);
} catch (Exception $e) {
    echo json_encode(['error' => $e->getMessage()]);
}
"""


@needs_custom_update
class GitHubEmulationTests(unittest.TestCase):
    @classmethod
    def setUpClass(cls):
        openssl = shutil.which("openssl")
        if openssl is None:
            raise unittest.SkipTest("openssl is required for the local HTTPS emulation test")

        cls.artifacts = get_run().directory("github-emulation", "https")
        cls.cert_path = cls.artifacts / "cert.pem"
        cls.key_path = cls.artifacts / "key.pem"
        cls.process = None

        try:
            capture_process(
                [
                    openssl, "req", "-x509", "-newkey", "rsa:2048", "-nodes", "-days", "2",
                    "-keyout", str(cls.key_path), "-out", str(cls.cert_path), "-subj", "/CN=localhost",
                    "-addext", "subjectAltName=DNS:localhost,IP:127.0.0.1",
                ],
                get_run().directory("processes", "openssl"),
                check=True,
            )
            cls.key_path.chmod(0o600)

            with socket.socket() as sock:
                sock.bind(("127.0.0.1", 0))
                cls.port = sock.getsockname()[1]

            cls.host = f"127.0.0.1:{cls.port}"
            cls.base = f"https://{cls.host}"
            cls.ssl_context = ssl.create_default_context(cafile=str(cls.cert_path))
            cls.process = start_process(
                [
                    sys.executable, str(SERVER / "github-release/app.py"), "--host", "127.0.0.1",
                    "--port", str(cls.port), "--public-url", cls.base, "--tls-cert", str(cls.cert_path),
                    "--tls-key", str(cls.key_path), "--module-current", "0.6.7",
                    "--log-file", str(cls.artifacts / "server.log"),
                ],
                cls.artifacts,
            )

            for _ in range(50):
                if cls.process.poll() is not None:
                    raise RuntimeError("Fake GitHub HTTPS server exited before becoming ready")
                try:
                    with urllib.request.urlopen(cls.base + "/", context=cls.ssl_context, timeout=1) as response:
                        response.read()
                    break
                except (OSError, urllib.error.URLError):
                    time.sleep(0.1)
            else:
                raise RuntimeError("Fake GitHub HTTPS server did not start")
        except Exception:
            cls._stop_server()
            raise

    @classmethod
    def tearDownClass(cls):
        cls._stop_server()

    @classmethod
    def _stop_server(cls):
        if cls.process is None or cls.process.poll() is not None:
            return

        cls.process.terminate()
        try:
            cls.process.wait(timeout=5)
        except subprocess.TimeoutExpired:
            cls.process.kill()
            cls.process.wait(timeout=5)

    def get(self, path):
        with urllib.request.urlopen(self.base + path, context=self.ssl_context, timeout=5) as response:
            body = response.read()
        evidence = get_run().directory("responses", path)
        (evidence / "response.json").write_bytes(body)
        return json.loads(body)

    def test_api_shape_and_pagination(self):
        latest = self.get("/repos/fake/module-history/releases/latest")
        self.assertEqual(latest["tag_name"], "v0.8.0")
        self.assertTrue(latest["assets"][0]["browser_download_url"].startswith(self.base + "/download/module-history/"))
        page = self.get("/repos/fake/deep-history/releases?per_page=4&page=5")
        self.assertEqual(len(page), 2)
        self.assertEqual(self.get("/repos/fake/deep-history/releases?per_page=4&page=6"), [])
        self.assertEqual(self.get("/repos/fake/module-history/releases/tags/v0.7.0")["tag_name"], "v0.7.0")

    def test_http_public_url_keeps_http_asset_links(self):
        with socket.socket() as sock:
            sock.bind(("127.0.0.1", 0))
            port = sock.getsockname()[1]
        base = f"http://127.0.0.1:{port}"
        artifacts = get_run().directory("github-emulation", "http")
        process = start_process(
            [
                sys.executable, str(SERVER / "github-release/app.py"), "--host", "127.0.0.1",
                "--port", str(port), "--public-url", base,
                "--module-current", "0.6.7",
                "--log-file", str(artifacts / "server.log"),
            ],
            artifacts,
        )

        try:
            for _ in range(50):
                if process.poll() is not None:
                    self.fail("Fake GitHub HTTP server exited before becoming ready")
                try:
                    with urllib.request.urlopen(
                        base + "/repos/fake/module-history/releases/latest", timeout=1,
                    ) as response:
                        latest = json.loads(response.read())
                    break
                except (OSError, urllib.error.URLError):
                    time.sleep(0.1)
            else:
                self.fail("Fake GitHub HTTP server did not start")

            asset_url = latest["assets"][0]["browser_download_url"]
            self.assertTrue(asset_url.startswith(base + "/download/module-history/"))
        finally:
            if process.poll() is None:
                process.terminate()
                try:
                    process.wait(timeout=5)
                except subprocess.TimeoutExpired:
                    process.kill()
                    process.wait(timeout=5)

    def test_errors(self):
        for path, code in (("/repos/fake/rate-limited/releases/latest", 403),
                           ("/repos/fake/no-releases/releases/latest", 404),
                           ("/repos/fake/unknown/releases/latest", 404)):
            with self.assertRaises(urllib.error.HTTPError) as error:
                self.get(path)
            self.assertEqual(error.exception.code, code)

    @unittest.skipUnless(shutil.which("php"), "php is required")
    def test_module_resolves_against_the_emulation(self):
        php_curl = capture_process(
            ["php", "-r", "echo extension_loaded('curl') ? 'enabled' : 'missing';"],
            get_run().directory("processes", "php-curl"), text=True, timeout=10,
        )
        self.assertEqual(php_curl.returncode, 0, php_curl.stderr)
        if php_curl.stdout != "enabled":
            self.skipTest("PHP cURL extension is required for the transport test")

        driver = self.artifacts / "driver.php"
        driver.write_text(PHP_DRIVER)

        def resolve(repo, module, allowed_hosts=None, trust_certificate=True):
            command = ["php"]
            if trust_certificate:
                command.extend([
                    "-d", f"openssl.cafile={self.cert_path}",
                    "-d", f"curl.cainfo={self.cert_path}",
                ])
            command.extend([str(driver), self.base, str(MODULE), repo, module])
            command.append(",".join([self.host] if allowed_hosts is None else allowed_hosts))
            out = capture_process(command, get_run().directory("processes", repo + "-" + module),
                                  text=True, timeout=30)
            self.assertEqual(out.returncode, 0, out.stdout + out.stderr)
            return json.loads(out.stdout)

        self.assertEqual(resolve("module-history", "0.6.7")["offers"], ["custom_update 0.7.0"])
        self.assertEqual(resolve("module-history", "0.8.0")["offers"], [])
        self.assertEqual(resolve("deep-history", "0.6.7")["module"], "0.7.0")
        self.assertIsNone(resolve("too-deep-history", "0.6.7")["module"])
        self.assertIsNone(resolve("other-module", "0.6.7")["module"])
        self.assertIsNone(resolve("other-module", "0.7.8")["module"])
        self.assertEqual(resolve("module-chain", "0.6.7")["module"], "0.7.0")
        self.assertEqual(resolve("module-chain", "0.7.0")["module"], "0.8.0")
        multi = resolve("multi-module", json.dumps({"custom_update": "0.6.7", "other_module": "9.0.0"}))
        self.assertEqual(multi["offers"], ["custom_update 0.7.0", "other_module 9.1.0"])
        self.assertEqual((multi["skipped"], multi["unattributed"], multi["update_available"]),
                         (["other_module checksum_format"], 1, True))
        self.assertEqual(resolve("multi-module", "0.6.7")["offers"], ["custom_update 0.7.0"])
        self.assertIn("does not include update-manifest.json", resolve("no-manifest", "0.6.7")["error"])
        for repo in ("up-to-date", "no-package"):
            result = resolve(repo, "0.6.7")
            self.assertEqual((result["offers"], result["skipped"], result["update_available"]), ([], [], False))
        self.assertIn(
            "GitHub API request failed",
            resolve("module-history", "0.6.7", trust_certificate=False)["error"])
        for repo in ("foreign-url", "http-url", "additional-download-host"):
            result = resolve(repo, "0.6.7")
            self.assertEqual((result["offers"], result["skipped"]), ([], ["custom_update download_url_policy"]))
        self.assertEqual(
            resolve("additional-download-host", "0.6.7", allowed_hosts=["example.com"])["skipped"],
            ["custom_update download_url_policy"])
        self.assertEqual(
            resolve("additional-download-host", "0.6.7",
                    allowed_hosts=["downloads.example.com"])["module"],
            "0.7.0")


if __name__ == "__main__":
    unittest.main()

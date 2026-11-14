import json
from pathlib import Path
import shutil
import socket
import subprocess
import sys
import time
import unittest
import urllib.error
import urllib.request


SERVER = Path(__file__).resolve().parents[1]
MODULE = SERVER.parent / "modules" / "custom_update"

PHP_DRIVER = r"""<?php
define('BASEPATH', __DIR__);
define('CUSTOM_UPDATE_GITHUB_API_BASE', $argv[1]);
require_once $argv[2] . '/libraries/custom_update/bootstrap.php';
$host = parse_url($argv[1], PHP_URL_HOST);
$port = parse_url($argv[1], PHP_URL_PORT);
$allowedHosts = [$host . ($port ? ':' . $port : '')];
if (isset($argv[7]) && $argv[7] !== '') {
    $allowedHosts = array_merge($allowedHosts, explode(',', $argv[7]));
}
$httpGet = function ($url) use ($host, $port) {
    $parts = parse_url($url);
    if (($parts['scheme'] ?? '') === 'https' && ($parts['host'] ?? '') === $host) {
        $url = 'http://' . $host . ($port ? ':' . $port : '') . ($parts['path'] ?? '')
            . (isset($parts['query']) ? '?' . $parts['query'] : '');
    }

    $context = stream_context_create(['http' => ['timeout' => 30, 'ignore_errors' => true]]);
    $body = file_get_contents($url, false, $context);
    $status = 0;
    foreach ($http_response_header ?? [] as $header) {
        if (preg_match('/^HTTP\/\S+\s+([0-9]+)/', $header, $match)) {
            $status = (int) $match[1];
        }
    }

    return ['body' => $body === false ? '' : $body, 'status_code' => $status];
};
$provider = new Custom_update_github_provider('fake', $argv[3], 'test', $httpGet, $argv[6] ?? 'all', $allowedHosts);

try {
    $r = (new Custom_update_resolver($provider))->resolve($provider->fetchContext(), (int) $argv[4], $argv[5]);
    echo json_encode([
        'core' => $r['core_package']['to_version'] ?? null,
        'module' => $r['module_package']['to_version_display'] ?? ($r['module_package']['to_version'] ?? null),
        'target' => $r['target'],
    ]);
} catch (Exception $e) {
    echo json_encode(['error' => $e->getMessage()]);
}
"""


class GitHubEmulationTests(unittest.TestCase):
    @classmethod
    def setUpClass(cls):
        with socket.socket() as sock:
            sock.bind(("127.0.0.1", 0))
            cls.port = sock.getsockname()[1]
        cls.base = f"http://127.0.0.1:{cls.port}"
        cls.process = subprocess.Popen(
            [sys.executable, str(SERVER / "github-release/app.py"), "--host", "127.0.0.1", "--port", str(cls.port),
             "--public-url", cls.base, "--core-current", "342", "--module-current", "0.6.7"],
            stdout=subprocess.DEVNULL, stderr=subprocess.DEVNULL)
        for _ in range(50):
            try:
                urllib.request.urlopen(cls.base + "/", timeout=1).read()
                break
            except OSError:
                time.sleep(0.1)
        else:
            raise RuntimeError("Fake GitHub server did not start")

    @classmethod
    def tearDownClass(cls):
        cls.process.terminate()
        cls.process.wait(timeout=5)

    def get(self, path):
        with urllib.request.urlopen(self.base + path, timeout=5) as response:
            return json.loads(response.read())

    def test_api_shape_and_pagination(self):
        latest = self.get("/repos/fake/mixed-history/releases/latest")
        self.assertEqual(latest["tag_name"], "v0.8.0")
        https_base = self.base.replace("http://", "https://", 1)
        self.assertTrue(latest["assets"][0]["browser_download_url"].startswith(https_base + "/download/mixed-history/"))
        page = self.get("/repos/fake/deep-history/releases?per_page=4&page=5")
        self.assertEqual(len(page), 2)
        self.assertEqual(self.get("/repos/fake/deep-history/releases?per_page=4&page=6"), [])
        self.assertEqual(self.get("/repos/fake/mixed-history/releases/tags/v3.4.3")["tag_name"], "v3.4.3")

    def test_errors(self):
        for path, code in (("/repos/fake/rate-limited/releases/latest", 403),
                           ("/repos/fake/no-releases/releases/latest", 404),
                           ("/repos/fake/unknown/releases/latest", 404)):
            with self.assertRaises(urllib.error.HTTPError) as error:
                self.get(path)
            self.assertEqual(error.exception.code, code)

    @unittest.skipUnless(shutil.which("php"), "php is required")
    def test_module_resolves_against_the_emulation(self):
        driver = SERVER / "tests" / "_driver.php"
        driver.write_text(PHP_DRIVER)
        self.addCleanup(driver.unlink)

        def resolve(repo, core, module, scope="all", allowed_hosts=None):
            command = ["php", str(driver), self.base, str(MODULE), repo, str(core), module, scope]
            if allowed_hosts is not None:
                command.append(",".join(allowed_hosts))
            out = subprocess.run(command,
                                 capture_output=True, text=True, timeout=30)
            self.assertEqual(out.returncode, 0, out.stdout + out.stderr)
            return json.loads(out.stdout)

        result = resolve("mixed-history", 342, "0.6.7")
        self.assertEqual((result["core"], result["module"]), (343, "0.7.0"))
        self.assertEqual(resolve("mixed-history", 342, "0.6.7", "core")["module"], None)
        self.assertEqual(resolve("mixed-history", 342, "0.6.7", "modules")["core"], None)
        self.assertEqual(resolve("mixed-history", 343, "0.8.0")["target"], "none")
        self.assertEqual(resolve("deep-history", 342, "0.6.7")["module"], "0.7.0")
        self.assertIsNone(resolve("too-deep-history", 342, "0.6.7")["module"])
        self.assertIsNone(resolve("other-module", 342, "0.6.7")["module"])
        self.assertIsNone(resolve("other-module", 342, "0.7.8")["module"])
        self.assertEqual(resolve("module-chain", 342, "0.6.7")["module"], "0.7.0")
        self.assertEqual(resolve("module-chain", 342, "0.7.0")["module"], "0.8.0")
        self.assertEqual(resolve("legacy-assets", 342, "0.6.7")["core"], 343)
        self.assertEqual(resolve("up-to-date", 342, "0.6.7")["target"], "none")
        incompatible = resolve("no-package", 342, "0.6.7")
        self.assertEqual((incompatible["core"], incompatible["module"], incompatible["target"]), (None, None, "none"))
        self.assertIn("not allowed", resolve("foreign-url", 342, "0.6.7")["error"])
        self.assertIn("https URL", resolve("http-url", 342, "0.6.7")["error"])
        self.assertIn(
            "not allowed",
            resolve("additional-download-host", 342, "0.6.7")["error"])
        self.assertIn(
            "not allowed",
            resolve("additional-download-host", 342, "0.6.7",
                    allowed_hosts=["example.com"])["error"])
        self.assertEqual(
            resolve("additional-download-host", 342, "0.6.7",
                    allowed_hosts=["downloads.example.com"])["module"],
            "0.7.0")


if __name__ == "__main__":
    unittest.main()

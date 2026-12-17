import hashlib
import importlib.util
import json
from pathlib import Path
import threading
from http.server import ThreadingHTTPServer
from types import SimpleNamespace
import unittest
import urllib.error
import urllib.request


APP = Path(__file__).resolve().parents[1] / "real-update/app.py"
spec = importlib.util.spec_from_file_location("real_update", APP)
app = importlib.util.module_from_spec(spec)
spec.loader.exec_module(app)
from fake_update_server import FakeServer
from run_artifacts import get_run, scoped_log


class RealUpdateTests(unittest.TestCase):
    def fixture(self, root):
        (root / "modules").mkdir()
        data = b"real package bytes"
        (root / "modules/custom_update-0.8.0-update.zip").write_bytes(data)
        manifest = {
            "module_latest_version": "0.8.0",
            "module_packages": [{
                "module": "custom_update", "from_version": "0.7.9", "to_version": "0.8.0",
                "asset_name": "custom_update-0.8.0-update.zip",
                "sha256": hashlib.sha256(data).hexdigest(),
            }],
        }
        return manifest, data

    def test_snapshot_preserves_manifest_and_packages(self):
        root = get_run().directory("real-update", "snapshot")
        manifest, data = self.fixture(root)
        raw = json.dumps(manifest, indent=2).encode()
        (root / "update-manifest.json").write_bytes(raw)
        scenario = app.load_release(root)["real-update"]
        release = scenario.releases[0]
        self.assertEqual(release["tag"], "v0.8.0")
        self.assertEqual(release["files"]["update-manifest.json"], raw)
        self.assertEqual(release["files"]["custom_update-0.8.0-update.zip"], data)
        (root / "modules/custom_update-0.8.0-update.zip").write_bytes(b"changed")
        self.assertEqual(release["files"]["custom_update-0.8.0-update.zip"], data)

    def test_invalid_assets_are_rejected(self):
        for case in ("missing", "checksum", "traversal", "url", "symlink", "mixed", "core_asset", "singular",
                     "no_module", "other_module_asset", "numeric_version"):
            with self.subTest(case=case):
                root = get_run().directory("real-update", case)
                manifest, _ = self.fixture(root)
                entry = manifest["module_packages"][0]
                package = root / "modules" / entry["asset_name"]
                if case == "missing":
                    package.unlink()
                elif case == "checksum":
                    package.write_bytes(b"tampered")
                elif case == "traversal":
                    entry["asset_name"] = "../secret.zip"
                elif case == "url":
                    entry["url"] = "https://example.com/package.zip"
                elif case == "mixed":
                    manifest["core_packages"] = []
                elif case == "singular":
                    manifest["module_package"] = dict(entry)
                elif case == "no_module":
                    del entry["module"]
                elif case == "other_module_asset":
                    entry["module"] = "sysinfo"
                elif case == "numeric_version":
                    manifest["module_latest_version"] = 80
                elif case == "core_asset":
                    entry["asset_name"] = "core.zip"
                    package.rename(root / "modules/core.zip")
                else:
                    package.unlink()
                    package.symlink_to(root.parent / "outside.zip")
                (root / "update-manifest.json").write_text(json.dumps(manifest))
                with self.assertRaises(ValueError):
                    app.load_release(root)

    def test_api_serves_only_the_snapshot_repository(self):
        root = get_run().directory("real-update", "api")
        with scoped_log(root / "server.log"):
            manifest, data = self.fixture(root)
            raw = json.dumps(manifest).encode()
            (root / "update-manifest.json").write_bytes(raw)
            server_app = FakeServer(
                SimpleNamespace(public_url="", module_current="0.7.9"),
                github=True, scenarios=app.load_release(root),
            )
            httpd = ThreadingHTTPServer(("127.0.0.1", 0), server_app.make_handler())
            server_app.public_base = "http://127.0.0.1:%d" % httpd.server_port
            thread = threading.Thread(target=httpd.serve_forever, daemon=True)
            thread.start()
            try:
                base = server_app.public_base
                with urllib.request.urlopen(base + "/") as response:
                    self.assertIn(b"WARNING: these packages modify the installation.", response.read())
                with urllib.request.urlopen(base + "/repos/fake/real-update/releases/latest") as response:
                    release = json.load(response)
                self.assertEqual(release["tag_name"], "v0.8.0")
                for asset in release["assets"]:
                    with urllib.request.urlopen(asset["browser_download_url"]) as response:
                        expected = raw if asset["name"] == "update-manifest.json" else data
                        self.assertEqual(response.read(), expected)
                for path in ("/repos/fake/real-update/releases?per_page=4&page=1",
                             "/repos/fake/real-update/releases/tags/v0.8.0"):
                    with urllib.request.urlopen(base + path) as response:
                        self.assertEqual(response.status, 200)
                for path in ("/repos/fake/module-history/releases/latest",
                             "/download/real-update/v0.8.0/secret.zip"):
                    with self.assertRaises(urllib.error.HTTPError) as error:
                        urllib.request.urlopen(base + path)
                    self.assertEqual(error.exception.code, 404)
            finally:
                httpd.shutdown()
                httpd.server_close()
                thread.join()

import json
import os
from pathlib import Path
import shutil
import subprocess
import tempfile
import unittest


ROOT = Path(__file__).resolve().parents[1]


class UploadTests(unittest.TestCase):
    def test_selects_assets_from_new_manifest_and_rejects_bad_json(self):
        with tempfile.TemporaryDirectory() as temp:
            root = Path(temp)
            shutil.copytree(ROOT / "scripts", root / "scripts")
            dist = root / "dist"
            dist.mkdir()
            (dist / "core.zip").write_bytes(b"core")
            (dist / "custom_update-0.6.8-update.zip").write_bytes(b"update")
            (dist / "custom_update-0.6.8.zip").write_bytes(b"install")
            manifest = dist / "update-manifest.json"
            manifest.write_text(json.dumps({
                "core_packages": [{"asset_name": "core.zip"}],
                "module_packages": [{"asset_name": "custom_update-0.6.8-update.zip"}],
            }))
            bin_dir = root / "bin"
            bin_dir.mkdir()
            gh = bin_dir / "gh"
            gh.write_text(
                '#!/bin/sh\n'
                'printf "%s\\n" "$*" >> "$CALLS"\n'
                'if [ "$1" = "release" ] && [ "$2" = "view" ]; then exit 1; fi\n'
            )
            gh.chmod(0o755)
            calls = root / "calls"
            env = dict(os.environ, PATH=str(bin_dir) + os.pathsep + os.environ["PATH"], CALLS=str(calls))
            script = str(root / "scripts/upload-github-release-assets.sh")
            result = subprocess.run([script, "--only", "module", "o/r", "v1"], env=env, capture_output=True, text=True)
            self.assertEqual(result.returncode, 0, result.stderr)
            upload = calls.read_text()
            self.assertIn("custom_update-0.6.8-update.zip", upload)
            self.assertIn("custom_update-0.6.8.zip", upload)
            self.assertNotIn("core.zip", upload)
            self.assertRegex(upload, r"release create v1 .* --latest")
            calls.unlink()
            manifest.write_text("{bad")
            result = subprocess.run([script, "o/r", "v1"], env=env, capture_output=True, text=True)
            self.assertNotEqual(result.returncode, 0)
            self.assertFalse(calls.exists())


if __name__ == "__main__":
    unittest.main()

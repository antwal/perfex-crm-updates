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
            (dist / "modules").mkdir()
            (dist / "modules/custom_update-0.6.8-update.zip").write_bytes(b"update")
            (dist / "modules/custom_update-0.6.8.zip").write_bytes(b"install")
            manifest = dist / "update-manifest.json"
            manifest.write_text(json.dumps({
                "core_packages": [{"asset_name": "core.zip"}],
                "module_packages": [{"module": "custom_update", "asset_name": "custom_update-0.6.8-update.zip"}],
            }))
            bin_dir = root / "bin"
            bin_dir.mkdir()
            gh = bin_dir / "gh"
            gh.write_text(
                '#!/bin/sh\n'
                'printf "%s\\n" "$*" >> "$CALLS"\n'
                '# The releases API lists the ids of existing releases; empty when the tag has none.\n'
                'if [ "$1" = "api" ]; then printf "%s" "${EXISTING_RELEASE:-}"; exit 0; fi\n'
            )
            gh.chmod(0o755)
            calls = root / "calls"
            env = dict(os.environ, PATH=str(bin_dir) + os.pathsep + os.environ["PATH"], CALLS=str(calls))
            script = str(root / "scripts/upload-github-release-assets.sh")
            result = subprocess.run([script, "o/r", "v1"], env=env, capture_output=True, text=True)
            self.assertEqual(result.returncode, 0, result.stderr)
            upload = calls.read_text()
            self.assertIn("custom_update-0.6.8-update.zip", upload)
            self.assertIn("custom_update-0.6.8.zip", upload)
            self.assertNotIn("core.zip", upload)
            self.assertRegex(upload, r"release create v1 .* --latest")
            self.assertIn("--title v1", upload)
            self.assertNotIn("--clobber", upload)
            calls.unlink()

            result = subprocess.run([script, "o/r", "custom_update-v1.0.0"], env=env, capture_output=True, text=True)
            self.assertEqual(result.returncode, 0, result.stderr)
            self.assertIn("--title custom_update 1.0.0", calls.read_text())
            calls.unlink()

            refused = subprocess.run([script, "o/r", "v1"], env=dict(env, EXISTING_RELEASE="123"),
                                     capture_output=True, text=True)
            self.assertNotEqual(refused.returncode, 0)
            self.assertIn("already exists", refused.stderr)
            self.assertNotIn("release create", calls.read_text())
            self.assertNotIn("release upload", calls.read_text())
            calls.unlink()

            result = subprocess.run([script, "--only", "core", "o/r", "v1"], env=env, capture_output=True, text=True)
            self.assertNotEqual(result.returncode, 0)
            self.assertIn("Usage:", result.stderr)
            self.assertFalse(calls.exists())

            gh.write_text(
                '#!/bin/sh\n'
                'printf "%s\\n" "$*" >> "$CALLS"\n'
                'if [ "$1" = "api" ]; then printf "%s" "${EXISTING_RELEASE:-}"; exit 0; fi\n'
                'if [ "$1" = "release" ] && [ "$2" = "upload" ]; then\n'
                '  for arg in "$@"; do case "$arg" in */update-manifest.json) cp "$arg" "$UPLOADED_MANIFEST";; esac; done\n'
                'fi\n'
            )
            uploaded = root / "uploaded-manifest.json"
            env["UPLOADED_MANIFEST"] = str(uploaded)
            manifest.write_text(json.dumps({
                "core_latest_version": 343,
                "core_packages": [{"asset_name": "core.zip"}],
                "core_history": ["core-history-342.json"],
                "module_latest_version": "0.6.8",
                "module_packages": [{"module": "custom_update", "asset_name": "custom_update-0.6.8-update.zip"}],
            }))
            result = subprocess.run([script, "o/r", "v1"], env=env, capture_output=True, text=True)
            self.assertEqual(result.returncode, 0, result.stderr)
            self.assertEqual(json.loads(uploaded.read_text()), {
                "module_latest_version": "0.6.8",
                "module_packages": [{"module": "custom_update", "asset_name": "custom_update-0.6.8-update.zip"}],
            })
            self.assertIn("core_packages", manifest.read_text())
            self.assertNotIn("core.zip", calls.read_text())
            calls.unlink()
            manifest.write_text("{bad")
            result = subprocess.run([script, "o/r", "v1"], env=env, capture_output=True, text=True)
            self.assertNotEqual(result.returncode, 0)
            self.assertFalse(calls.exists())


if __name__ == "__main__":
    unittest.main()

import json
import os
from pathlib import Path
import shutil
import subprocess
import tempfile
import unittest


ROOT = Path(__file__).resolve().parents[1]

# Stand-in for the GitHub CLI: logs every call, answers the releases API like GitHub would.
GH_MOCK = (
    '#!/bin/sh\n'
    'printf "%s\\n" "$*" >> "$CALLS"\n'
    '[ "$1" = "api" ] || exit 0\n'
    'case "$*" in\n'
    '  *"uploads.github.com/"*)\n'
    '    [ -z "${FAIL_UPLOAD:-}" ] || exit 1\n'
    '    for arg in "$@"; do case "$arg" in */update-manifest.json) [ -z "${UPLOADED_MANIFEST:-}" ] || cp "$arg" "$UPLOADED_MANIFEST";; esac; done\n'
    '    echo "{}";;\n'
    '  *"-X POST repos/"*) echo "77";;\n'
    '  *"-X PATCH repos/"*) echo "https://github.test/o/r/releases/tag/$3";;\n'
    '  *) printf "%s" "${EXISTING_RELEASE:-}";;\n'
    'esac\n'
)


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
            gh.write_text(GH_MOCK)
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
            # Draft first, every asset uploaded to it, then published as latest.
            self.assertIn("-X POST repos/o/r/releases -f tag_name=v1 -f name=v1 ", upload)
            self.assertIn("-F draft=true", upload)
            self.assertEqual(upload.count("uploads.github.com/repos/o/r/releases/77/assets?name="), 3)
            self.assertIn("-X PATCH repos/o/r/releases/77 -F draft=false -f make_latest=true", upload)
            self.assertLess(upload.rindex("uploads.github.com"), upload.index("-X PATCH"))
            self.assertNotIn("--clobber", upload)
            calls.unlink()

            result = subprocess.run([script, "o/r", "custom_update-v1.0.0"], env=env, capture_output=True, text=True)
            self.assertEqual(result.returncode, 0, result.stderr)
            self.assertIn("-f name=custom_update 1.0.0", calls.read_text())
            calls.unlink()

            refused = subprocess.run([script, "o/r", "v1"], env=dict(env, EXISTING_RELEASE="123"),
                                     capture_output=True, text=True)
            self.assertNotEqual(refused.returncode, 0)
            self.assertIn("already exists", refused.stderr)
            self.assertNotIn("-X POST", calls.read_text())
            self.assertNotIn("-X PATCH", calls.read_text())
            calls.unlink()

            # A failed upload stops before publishing and leaves the draft for inspection.
            failed = subprocess.run([script, "o/r", "v1"], env=dict(env, FAIL_UPLOAD="1"),
                                    capture_output=True, text=True)
            self.assertNotEqual(failed.returncode, 0)
            self.assertIn("Draft release 77 for v1 is left in place", failed.stderr)
            self.assertNotIn("-X PATCH", calls.read_text())
            calls.unlink()

            result = subprocess.run([script, "--only", "core", "o/r", "v1"], env=env, capture_output=True, text=True)
            self.assertNotEqual(result.returncode, 0)
            self.assertIn("Usage:", result.stderr)
            self.assertFalse(calls.exists())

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

import hashlib
import json
import os
from pathlib import Path
import shutil
import subprocess
import tempfile
import unittest
import zipfile


ROOT = Path(__file__).resolve().parents[1]


class ModulePackageTests(unittest.TestCase):
    def test_build_migrates_manifest_and_preserves_existing_artifacts(self):
        with tempfile.TemporaryDirectory() as temp:
            root = Path(temp)
            shutil.copytree(ROOT / "scripts", root / "scripts")
            shutil.copytree(ROOT / "modules/custom_update", root / "modules/custom_update")
            dist = root / "dist"
            dist.mkdir()
            (dist / "update-manifest.json").write_text(json.dumps({
                "latest_version": 343,
                "packages": [{"from_version": 342, "to_version": 343, "asset_name": "core.zip"}],
                "additional_data": "Core note",
            }))
            env = dict(os.environ, MODULE_ANY_FROM="1")
            command = [str(root / "scripts/build-custom-update-module-package.sh")]
            result = subprocess.run(command, env=env, capture_output=True, text=True)
            self.assertEqual(result.returncode, 0, result.stderr)
            manifest = json.loads((dist / "update-manifest.json").read_text())
            version = manifest["module_latest_version"]
            archive = dist / "modules" / f"custom_update-{version}-update.zip"
            install = dist / "modules" / f"custom_update-{version}.zip"
            entry = manifest["module_packages"][0]
            self.assertEqual(entry["sha256"], hashlib.sha256(archive.read_bytes()).hexdigest())
            self.assertNotIn("from_version", entry)
            self.assertTrue(entry["additional_data"])
            self.assertEqual(manifest["core_packages"][0]["additional_data"], "Core note")
            self.assertEqual(manifest["core_latest_version"], 343)
            self.assertNotIn("packages", manifest)
            with zipfile.ZipFile(install) as z:
                self.assertIn("custom_update/migrations/068_version_068.php", z.namelist())
            with zipfile.ZipFile(archive) as z:
                self.assertIn("modules/custom_update/migrations/068_version_068.php", z.namelist())
                self.assertFalse(any("/tests/" in name for name in z.namelist()))
            before = archive.read_bytes()
            second = subprocess.run(command, env=env, capture_output=True, text=True)
            self.assertNotEqual(second.returncode, 0)
            self.assertEqual(archive.read_bytes(), before)

    def test_invalid_manifest_is_not_overwritten_or_packaged(self):
        with tempfile.TemporaryDirectory() as temp:
            root = Path(temp)
            shutil.copytree(ROOT / "scripts", root / "scripts")
            shutil.copytree(ROOT / "modules/custom_update", root / "modules/custom_update")
            (root / "dist").mkdir()
            manifest = root / "dist/update-manifest.json"
            manifest.write_text("{bad")
            result = subprocess.run([str(root / "scripts/build-custom-update-module-package.sh")],
                                    capture_output=True, text=True)
            self.assertNotEqual(result.returncode, 0)
            self.assertEqual(manifest.read_text(), "{bad")
            self.assertFalse((root / "dist/modules").exists())


if __name__ == "__main__":
    unittest.main()

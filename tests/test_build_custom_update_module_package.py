import hashlib
import json
import os
from pathlib import Path
import re
import shutil
import subprocess
import tempfile
import unittest
import zipfile


ROOT = Path(__file__).resolve().parents[1]
CUSTOM_UPDATE = ROOT / "modules/custom_update"
# The repository may hold another module in place of custom_update (docs/publishing.md); the tests
# that package custom_update itself are then skipped, while the generic module test still runs.
needs_custom_update = unittest.skipUnless(CUSTOM_UPDATE.is_dir(), "modules/custom_update is not in this repository")


class ModulePackageTests(unittest.TestCase):
    @needs_custom_update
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
            # The source version comes from modules/custom_update/release.json.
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
            self.assertTrue(entry["additional_data"].startswith("### "))
            digits = version.replace(".", "")
            self.assertIn(f"Add migration file `{digits[:3].zfill(3)}` to match module version `{version}`.", entry["additional_data"])
            self.assertEqual(entry["module"], "custom_update")
            self.assertEqual(set(manifest), {"module_latest_version", "module_packages"})
            self.assertNotIn("packages", manifest)
            with zipfile.ZipFile(install) as z:
                self.assertIn(f"custom_update/migrations/{digits}_version_{digits}.php", z.namelist())
            with zipfile.ZipFile(archive) as z:
                self.assertIn("modules/custom_update/migrations/070_version_070.php", z.namelist())
                self.assertFalse(any("/tests/" in name for name in z.namelist()))
            for path in (install, archive):
                with zipfile.ZipFile(path) as z:
                    self.assertFalse(any(name.endswith("/release.json") for name in z.namelist()))
            before = archive.read_bytes()
            second = subprocess.run(command, env=env, capture_output=True, text=True)
            self.assertNotEqual(second.returncode, 0)
            self.assertEqual(archive.read_bytes(), before)

    @needs_custom_update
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

    @needs_custom_update
    def test_missing_changelog_version_stops_before_packaging(self):
        with tempfile.TemporaryDirectory() as temp:
            root = Path(temp)
            shutil.copytree(ROOT / "scripts", root / "scripts")
            shutil.copytree(ROOT / "modules/custom_update", root / "modules/custom_update")
            main_file = root / "modules/custom_update/custom_update.php"
            module_version_match = re.search(r"^Version:\s*(\d+\.\d+\.\d+)", main_file.read_text(), re.MULTILINE)
            self.assertIsNotNone(module_version_match)
            module_version = module_version_match.group(1)
            changelog = root / "modules/custom_update/CHANGELOG.md"
            changelog_text, removed_sections = re.subn(
                rf"(?ms)^## \[{re.escape(module_version)}\][^\n]*\n.*?(?=^## \[|\Z)",
                "",
                changelog.read_text(),
                count=1,
            )
            self.assertEqual(removed_sections, 1)
            changelog.write_text(changelog_text)
            result = subprocess.run(
                [str(root / "scripts/build-custom-update-module-package.sh")],
                capture_output=True, text=True,
            )
            self.assertNotEqual(result.returncode, 0)
            self.assertIn(f"Missing CHANGELOG.md section for module version {module_version}", result.stderr)
            self.assertFalse((root / "dist/modules").exists())

    @needs_custom_update
    def test_release_descriptor_conflicts_stop_before_packaging(self):
        with tempfile.TemporaryDirectory() as temp:
            root = Path(temp)
            shutil.copytree(ROOT / "scripts", root / "scripts")
            shutil.copytree(ROOT / "modules/custom_update", root / "modules/custom_update")
            script = str(root / "scripts/build-custom-update-module-package.sh")
            descriptor = root / "modules/custom_update/release.json"
            data = json.loads(descriptor.read_text())

            result = subprocess.run([script, "--from-version", "0.0.1"], capture_output=True, text=True)
            self.assertNotEqual(result.returncode, 0)
            self.assertIn("differs from", result.stderr)

            descriptor.write_text(json.dumps(dict(data, to_version="9.9.9")))
            result = subprocess.run([script], capture_output=True, text=True)
            self.assertNotEqual(result.returncode, 0)
            self.assertIn("to_version must match", result.stderr)
            self.assertFalse((root / "dist/modules").exists())

    def test_other_module_builds_without_latest_version(self):
        with tempfile.TemporaryDirectory() as temp:
            root = Path(temp)
            shutil.copytree(ROOT / "scripts", root / "scripts")
            module = root / "modules/sysinfo"
            (module / "migrations").mkdir(parents=True)
            (module / "sysinfo.php").write_text("<?php\n/*\nModule Name: Sysinfo\nVersion: 1.2.6\n*/\n")
            (module / "migrations/126_version_126.php").write_text("<?php\n")
            (module / "CHANGELOG.md").write_text("# Changelog\n\n## [1.2.6]\n\n### Fixed\n- Sysinfo fix.\n")
            (module / "release.json").write_text(json.dumps({"module": "sysinfo", "any_from": True, "to_version": "1.2.6"}))
            result = subprocess.run([str(root / "scripts/build-custom-update-module-package.sh"), "--module", "sysinfo"],
                                    capture_output=True, text=True)
            self.assertEqual(result.returncode, 0, result.stderr)
            manifest = json.loads((root / "dist/update-manifest.json").read_text())
            self.assertEqual(set(manifest), {"module_packages"})
            entry = manifest["module_packages"][0]
            self.assertEqual((entry["module"], entry["to_version"], entry["asset_name"]),
                             ("sysinfo", "1.2.6", "sysinfo-1.2.6-update.zip"))
            self.assertNotIn("from_version", entry)
            with zipfile.ZipFile(root / "dist/modules/sysinfo-1.2.6-update.zip") as z:
                self.assertEqual(sorted(z.namelist()), [
                    "modules/", "modules/sysinfo/", "modules/sysinfo/CHANGELOG.md", "modules/sysinfo/migrations/",
                    "modules/sysinfo/migrations/126_version_126.php", "modules/sysinfo/sysinfo.php"])


if __name__ == "__main__":
    unittest.main()

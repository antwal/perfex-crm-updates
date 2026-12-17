import json
from pathlib import Path
import subprocess
import sys
import tempfile
import unittest


ROOT = Path(__file__).resolve().parents[1]
LIB = ROOT / "scripts" / "lib"


class ScriptLibraryTests(unittest.TestCase):
    def run_python(self, script, *args, input_text=None):
        return subprocess.run(
            [sys.executable, str(LIB / script), *args],
            input=input_text,
            capture_output=True,
            text=True,
        )

    def test_module_manifest_commands_read_notes_and_write_latest_entry(self):
        with tempfile.TemporaryDirectory() as folder:
            root = Path(folder)
            manifest = root / "update-manifest.json"
            manifest.write_text(json.dumps({
                "latest_version": 343,
                "packages": [{"asset_name": "core.zip"}],
                "additional_data": "Core note",
            }))
            changelog = root / "CHANGELOG.md"
            changelog.write_text("# Changelog\n\n## [0.8.2]\n\n### Fixed\n- Correct package metadata.\n\n## [0.8.1]\n")

            notes = self.run_python(
                "module_package_manifest.py", "release-notes",
                "--manifest", str(manifest), "--changelog", str(changelog), "--version", "0.8.2",
            )
            self.assertEqual(notes.returncode, 0, notes.stderr)
            self.assertEqual(notes.stdout, "### Fixed\n- Correct package metadata.")

            updated = self.run_python(
                "module_package_manifest.py", "update-manifest",
                "--manifest", str(manifest), "--from-version", "0.8.1", "--to-version", "0.8.2",
                "--asset-name", "custom_update-0.8.2-update.zip", "--sha256", "a" * 64,
                input_text=notes.stdout,
            )
            self.assertEqual(updated.returncode, 0, updated.stderr)
            data = json.loads(manifest.read_text())
            self.assertEqual(set(data), {"module_latest_version", "module_packages"})
            self.assertEqual(data["module_latest_version"], "0.8.2")
            self.assertEqual(data["module_packages"], [{
                "module": "custom_update",
                "from_version": "0.8.1",
                "to_version": "0.8.2",
                "asset_name": "custom_update-0.8.2-update.zip",
                "sha256": "a" * 64,
                "additional_data": notes.stdout,
            }])

    def test_release_asset_list_ignores_core_and_rejects_bad_module_names(self):
        with tempfile.TemporaryDirectory() as folder:
            manifest = Path(folder) / "update-manifest.json"
            manifest.write_text(json.dumps({
                "core_packages": [{"asset_name": "core.zip"}],
                "module_packages": [
                    {"module": "custom_update", "asset_name": "custom_update-0.8.2-update.zip"},
                    {"module": "sysinfo", "asset_name": "sysinfo-1.2.6-update.zip"},
                ],
            }))
            result = self.run_python("release_assets.py", "--manifest", str(manifest))
            self.assertEqual(result.returncode, 0, result.stderr)
            self.assertEqual(result.stdout, "custom_update-0.8.2-update.zip\nsysinfo-1.2.6-update.zip\n")

            for name in ("../unsafe.zip", "core.zip", "sysinfo-1.2.6-update.zip"):
                with self.subTest(name=name):
                    manifest.write_text(json.dumps({"module_packages": [{"module": "custom_update", "asset_name": name}]}))
                    result = self.run_python("release_assets.py", "--manifest", str(manifest))
                    self.assertNotEqual(result.returncode, 0)
                    self.assertIn("Invalid asset name", result.stderr)

    def test_release_asset_list_rejects_entries_without_module_or_singular_package(self):
        with tempfile.TemporaryDirectory() as folder:
            manifest = Path(folder) / "update-manifest.json"
            for data in ({"module_packages": [{"asset_name": "custom_update-0.9.0-update.zip"}]},
                         {"module_package": {"module": "custom_update", "asset_name": "custom_update-0.9.0-update.zip"}}):
                with self.subTest(data=data):
                    manifest.write_text(json.dumps(data))
                    self.assertNotEqual(self.run_python("release_assets.py", "--manifest", str(manifest)).returncode, 0)

    def test_descriptor_is_validated_and_requires_reach_the_entry(self):
        with tempfile.TemporaryDirectory() as folder:
            root = Path(folder)
            descriptor = root / "release.json"
            manifest = root / "update-manifest.json"
            requires = {"report_helper": {"min_version": "1.1.0", "max_version_exclusive": "2.0.0"}}

            def check(data):
                descriptor.write_text(json.dumps(data))
                return self.run_python("module_package_manifest.py", "descriptor", "--descriptor", str(descriptor),
                                       "--module", "sysinfo", "--to-version", "1.2.6")

            valid = {"module": "sysinfo", "from_version": "1.2.5", "to_version": "1.2.6", "requires": requires}
            result = check(valid)
            self.assertEqual((result.returncode, result.stdout), (0, "1.2.5\n"), result.stderr)
            result = check({"module": "sysinfo", "any_from": True, "to_version": "1.2.6"})
            self.assertEqual((result.returncode, result.stdout), (0, "any\n"), result.stderr)

            invalid = [
                dict(valid, module="other"),
                dict(valid, to_version="1.2.7"),
                dict(valid, from_version="1.2.6"),
                dict(valid, from_version="1.2.10"),
                dict(valid, any_from=True),
                {"module": "sysinfo", "to_version": "1.2.6"},
                dict(valid, sha256="a" * 64),
                dict(valid, requires={"sysinfo": {"min_version": "1.0.0"}}),
                dict(valid, requires={"report_helper": {"min_version": "2.0.0", "max_version_exclusive": "2.0.0"}}),
                dict(valid, requires={"report_helper": "1.1.0"}),
            ]
            for data in invalid:
                with self.subTest(data=data):
                    self.assertNotEqual(check(data).returncode, 0)

            descriptor.write_text(json.dumps(valid))
            updated = self.run_python(
                "module_package_manifest.py", "update-manifest", "--manifest", str(manifest), "--module", "sysinfo",
                "--descriptor", str(descriptor), "--from-version", "1.2.5", "--to-version", "1.2.6",
                "--asset-name", "sysinfo-1.2.6-update.zip", "--sha256", "b" * 64, input_text="",
            )
            self.assertEqual(updated.returncode, 0, updated.stderr)
            data = json.loads(manifest.read_text())
            self.assertEqual(set(data), {"module_packages"})
            self.assertEqual(data["module_packages"][0]["module"], "sysinfo")
            self.assertEqual(data["module_packages"][0]["requires"], requires)

import hashlib
import json
from pathlib import Path
import shutil
import subprocess
import tempfile
import unittest
import zipfile


ROOT = Path(__file__).resolve().parents[1]


class CorePackageTests(unittest.TestCase):
    def setUp(self):
        self.temp = tempfile.TemporaryDirectory()
        self.addCleanup(self.temp.cleanup)
        self.root = Path(self.temp.name)
        subprocess.run(["git", "init", "-q", str(self.root)], check=True)
        shutil.copytree(ROOT / "scripts", self.root / "scripts")
        shutil.copytree(ROOT / "security", self.root / "security")
        self.dist = self.root / "dist"
        self.dist.mkdir()
        (self.dist / "update-manifest.json").write_text(json.dumps({
            "module_latest_version": "0.6.7",
            "module_packages": [{"asset_name": "custom_update.zip"}],
        }))
        for version in ("3.4.1", "3.4.2"):
            source = ROOT / f"perfex-crm-{version}"
            if not source.is_dir():
                self.skipTest(f"Local ignored snapshot missing: {source}")
            target = self.root / f"perfex-crm-{version}"
            for name in ("application/config/migration.php", "application/controllers/Core_controller.php",
                         "application/models/Core_model.php", "application/controllers/Core_portal.php",
                         "application/models/Core_portal_model.php"):
                dest = target / name
                dest.parent.mkdir(parents=True, exist_ok=True)
                shutil.copyfile(source / name, dest)

    def run_build(self, version, base, patch, *extra):
        return subprocess.run(
            [str(self.root / "scripts/build-perfex-update-package.sh"), "--to-version", version,
             "--base-dir", str(self.root / base), "--patch", str(self.root / "security" / patch), *extra],
            text=True, capture_output=True,
        )

    def test_builds_both_security_patches_with_correct_files_and_manifest(self):
        cases = [
            ("3.4.2", "perfex-crm-3.4.1", "perfex-3.4.2-core-fix.patch",
             {"application/controllers/Core_controller.php", "application/models/Core_model.php",
              "application/config/migration.php", "application/migrations/342_version_342.php"}),
            ("3.4.3", "perfex-crm-3.4.2", "perfex-3.4.3-core-fix.patch",
             {"application/controllers/Core_portal.php", "application/models/Core_portal_model.php",
              "application/config/migration.php", "application/migrations/343_version_343.php"}),
        ]
        for version, base, patch, expected in cases:
            with self.subTest(version=version):
                result = self.run_build(version, base, patch)
                self.assertEqual(result.returncode, 0, result.stderr)
                old = base.removeprefix("perfex-crm-")
                archive = self.dist / f"perfex-crm-update-from-{old}-to-{version}.zip"
                with zipfile.ZipFile(archive) as z:
                    self.assertEqual(set(z.namelist()), expected)
                    self.assertIn(f"= {version.replace('.', '')};".encode(), z.read("application/config/migration.php"))
                    for name in expected:
                        target = ROOT / f"perfex-crm-{version}"
                        if version == "3.4.3" and not target.is_dir():
                            target = ROOT / "perfex-crm"
                        self.assertEqual(z.read(name), (target / name).read_bytes())
                manifest = json.loads((self.dist / "update-manifest.json").read_text())
                self.assertEqual(manifest["core_packages"][0]["sha256"], hashlib.sha256(archive.read_bytes()).hexdigest())
                expected_note = {
                    "3.4.2": "Core update release.",
                    "3.4.3": "Core update release.",
                }
                self.assertEqual(manifest["core_packages"][0]["additional_data"], expected_note[version])
                self.assertEqual(manifest["core_latest_version"], int(version.replace(".", "")))
                if version == "3.4.3":
                    history = json.loads((self.dist / manifest["core_history"][0]).read_text())
                    self.assertEqual(history["core_packages"][0]["from_version"], 341)
                self.assertEqual(manifest["module_latest_version"], "0.6.7")
                self.assertEqual(manifest["module_packages"], [{"asset_name": "custom_update.zip"}])

    def test_existing_package_is_not_overwritten(self):
        name = "perfex-crm-update-from-3.4.2-to-3.4.3.zip"
        (self.dist / name).write_bytes(b"existing")
        manifest = (self.dist / "update-manifest.json").read_bytes()
        result = self.run_build("3.4.3", "perfex-crm-3.4.2", "perfex-3.4.3-core-fix.patch")
        self.assertNotEqual(result.returncode, 0)
        self.assertEqual((self.dist / name).read_bytes(), b"existing")
        self.assertEqual((self.dist / "update-manifest.json").read_bytes(), manifest)

    def test_existing_package_directory_is_not_overwritten(self):
        target = self.dist / "perfex-crm-update-from-3.4.2-to-3.4.3"
        target.mkdir()
        (target / "existing").write_text("keep")
        result = self.run_build("3.4.3", "perfex-crm-3.4.2", "perfex-3.4.3-core-fix.patch")
        self.assertNotEqual(result.returncode, 0)
        self.assertEqual((target / "existing").read_text(), "keep")
        self.assertEqual(list(self.dist.glob("*.zip")), [])

    def test_mismatched_target_and_source_are_rejected(self):
        for target, extra in (("3.4.4", ()), ("3.4.3", ("--from-version", "3.4.1"))):
            with self.subTest(target=target, extra=extra):
                result = self.run_build(target, "perfex-crm-3.4.2", "perfex-3.4.3-core-fix.patch", *extra)
                self.assertNotEqual(result.returncode, 0)
                self.assertEqual(list(self.dist.glob("*.zip")), [])

    def test_invalid_or_incomplete_patch_is_rejected(self):
        original = (self.root / "security/perfex-3.4.3-core-fix.patch").read_bytes()
        patch = self.root / "security/incomplete.patch"
        patch.write_bytes(original[:original.index(b"diff --git a/application/migrations/")])
        result = self.run_build("3.4.3", "perfex-crm-3.4.2", patch.name)
        self.assertNotEqual(result.returncode, 0)
        self.assertEqual(list(self.dist.glob("*.zip")), [])

    def test_patch_does_not_apply_to_modified_source(self):
        config = self.root / "perfex-crm-3.4.2/application/controllers/Core_portal.php"
        config.write_text("changed source\n")
        manifest = (self.dist / "update-manifest.json").read_bytes()
        result = self.run_build("3.4.3", "perfex-crm-3.4.2", "perfex-3.4.3-core-fix.patch")
        self.assertNotEqual(result.returncode, 0)
        self.assertEqual((self.dist / "update-manifest.json").read_bytes(), manifest)
        self.assertEqual(list(self.dist.glob("*.zip")), [])

    def test_missing_patch_is_rejected(self):
        result = subprocess.run(
            [str(self.root / "scripts/build-perfex-update-package.sh"), "--to-version", "3.4.3"],
            text=True, capture_output=True,
        )
        self.assertNotEqual(result.returncode, 0)

    def test_missing_patch_notes_file_is_rejected(self):
        (self.root / "security/perfex-3.4.3-core-fix.json").unlink(missing_ok=True)
        result = self.run_build("3.4.3", "perfex-crm-3.4.2", "perfex-3.4.3-core-fix.patch")
        self.assertNotEqual(result.returncode, 0)
        self.assertIn("release notes", result.stderr.lower())
        self.assertEqual(list(self.dist.glob("*.zip")), [])

    def test_invalid_manifest_is_not_overwritten(self):
        path = self.dist / "update-manifest.json"
        path.write_text("{bad")
        result = self.run_build("3.4.3", "perfex-crm-3.4.2", "perfex-3.4.3-core-fix.patch")
        self.assertNotEqual(result.returncode, 0)
        self.assertEqual(path.read_text(), "{bad")
        self.assertEqual(list(self.dist.glob("*.zip")), [])


class SyntheticPackageTests(unittest.TestCase):
    def test_build_without_local_perfex_snapshots(self):
        with tempfile.TemporaryDirectory() as temp:
            root = Path(temp)
            shutil.copytree(ROOT / "scripts", root / "scripts")
            subprocess.run(["git", "init", "-q", str(root)], check=True)
            base = root / "perfex-crm-1.0.0"
            (base / "application/config").mkdir(parents=True)
            (base / "application/controllers").mkdir(parents=True)
            (base / "application/config/migration.php").write_text("$config['migration_version'] = 100; // 1.0.0\n")
            (base / "application/controllers/Test.php").write_text("old\n")
            patch = root / "patch.diff"
            patch.write_text(
                "diff --git a/application/config/migration.php b/application/config/migration.php\n"
                "--- a/application/config/migration.php\n+++ b/application/config/migration.php\n"
                "@@ -1 +1 @@\n-$config['migration_version'] = 100; // 1.0.0\n"
                "+$config['migration_version'] = 101; // 1.0.1\n"
                "diff --git a/application/controllers/Test.php b/application/controllers/Test.php\n"
                "--- a/application/controllers/Test.php\n+++ b/application/controllers/Test.php\n"
                "@@ -1 +1 @@\n-old\n+new\n"
                "diff --git a/application/migrations/101_version_101.php b/application/migrations/101_version_101.php\n"
                "new file mode 100644\n--- /dev/null\n+++ b/application/migrations/101_version_101.php\n"
                "@@ -0,0 +1 @@\n+class Migration_Version_101 extends CI_Migration {}\n"
            )
            patch.with_suffix(".json").write_text(json.dumps({
                "additional_data": "Synthetic core release note.",
            }))
            result = subprocess.run(
                [str(root / "scripts/build-perfex-update-package.sh"), "--to-version", "1.0.1",
                 "--from-version", "1.0.0", "--patch", str(patch)],
                text=True, capture_output=True,
            )
            self.assertEqual(result.returncode, 0, result.stderr)
            with zipfile.ZipFile(root / "dist/perfex-crm-update-from-1.0.0-to-1.0.1.zip") as z:
                self.assertEqual(z.read("application/controllers/Test.php"), b"new\n")


if __name__ == "__main__":
    unittest.main()

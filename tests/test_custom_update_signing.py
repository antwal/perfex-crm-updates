from pathlib import Path
import subprocess
import tempfile
import unittest


ROOT = Path(__file__).resolve().parents[1]
TEST_SCRIPT = ROOT / "scripts/test-custom-update-signing.sh"


# The signing integration test builds custom_update itself; a repository that hosts another module skips it.
@unittest.skipUnless((ROOT / "modules/custom_update").is_dir(), "modules/custom_update is not in this repository")
class CustomUpdateSigningTests(unittest.TestCase):
    def test_signed_build_reuses_key_pair_and_verifies_package(self):
        with tempfile.TemporaryDirectory() as temp:
            signs_dir = Path(temp) / "signs"
            command = [str(TEST_SCRIPT), "--signs-dir", str(signs_dir)]

            first = subprocess.run(command, cwd=ROOT, capture_output=True, text=True)
            self.assertEqual(first.returncode, 0, first.stdout + first.stderr)

            secret_key = signs_dir / "custom_update-test.key"
            public_key = signs_dir / "custom_update-test.pub"
            manifest = signs_dir / "update-manifest.json"
            self.assertTrue(secret_key.is_file())
            self.assertTrue(public_key.is_file())
            self.assertTrue(manifest.is_file())
            secret_before = secret_key.read_bytes()
            public_before = public_key.read_bytes()

            second = subprocess.run(command, cwd=ROOT, capture_output=True, text=True)
            self.assertEqual(second.returncode, 0, second.stdout + second.stderr)
            self.assertEqual(secret_key.read_bytes(), secret_before)
            self.assertEqual(public_key.read_bytes(), public_before)
            self.assertIn("signed artifact verified", second.stdout)


if __name__ == "__main__":
    unittest.main()

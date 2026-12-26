import json
from pathlib import Path
import sys
import unittest
from urllib.parse import urlparse


SERVER = Path(__file__).resolve().parents[1]
sys.path.insert(0, str(SERVER / "_shared"))

from fake_update_server import MANIFEST_NAME, MODULE_SOURCE, build_github_scenarios, bump_module


class GitHubScenarioDefinitionTests(unittest.TestCase):
    # Scenario packages are built from the custom_update sources; a repository hosting another module skips this.
    @unittest.skipUnless(MODULE_SOURCE.is_dir(), "modules/custom_update is not in this repository")
    def test_additional_download_host_scenario_uses_a_direct_url(self):
        scenario = build_github_scenarios("0.6.7")["additional-download-host"]
        release = scenario.releases[0]
        manifest = json.loads(release["files"][MANIFEST_NAME])
        package = manifest["module_packages"][0]
        package_url = urlparse(package["url"])

        self.assertEqual(package["to_version"], "0.7.0")
        self.assertEqual(package_url.scheme, "https")
        self.assertEqual(package_url.hostname, "downloads.example.com")
        self.assertEqual(package_url.query, "signature=fake")
        self.assertNotIn("asset_name", package)
        self.assertEqual(set(release["files"]), {MANIFEST_NAME})

    def test_offered_versions_keep_one_digit_per_component(self):
        self.assertEqual([bump_module(v) for v in ("0.6.7", "0.8.0", "0.9.0", "1.9.3")],
                         ["0.7.0", "0.9.0", "1.0.0", "2.0.0"])


if __name__ == "__main__":
    unittest.main()

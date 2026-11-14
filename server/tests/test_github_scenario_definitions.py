import json
from pathlib import Path
import sys
import unittest
from urllib.parse import urlparse


SERVER = Path(__file__).resolve().parents[1]
sys.path.insert(0, str(SERVER / "_shared"))

from fake_update_server import MANIFEST_NAME, build_github_scenarios


class GitHubScenarioDefinitionTests(unittest.TestCase):
    def test_additional_download_host_scenario_uses_a_direct_url(self):
        scenario = build_github_scenarios(342, "0.6.7")["additional-download-host"]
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


if __name__ == "__main__":
    unittest.main()

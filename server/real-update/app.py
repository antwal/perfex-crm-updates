#!/usr/bin/env python3
"""Serve a snapshot of real dist packages through the emulated GitHub Releases API."""

import argparse
import hashlib
import json
from pathlib import Path
import re
import sys

HERE = Path(__file__).resolve().parent
sys.path.insert(0, str(HERE.parent / "_shared"))

from fake_update_server import GitHubScenario, github_release, add_common_arguments, run


def load_release(dist):
    dist = Path(dist).resolve()
    manifest_bytes = (dist / "update-manifest.json").read_bytes()
    manifest = json.loads(manifest_bytes)
    if not isinstance(manifest, dict):
        raise ValueError("update-manifest.json must contain an object.")

    files = {"update-manifest.json": manifest_bytes}
    entries = []
    for key in ("core_packages", "packages", "module_packages"):
        packages = manifest.get(key, [])
        if not isinstance(packages, list):
            raise ValueError("%s must be an array." % key)
        entries.extend(packages)
    if "module_package" in manifest:
        entries.append(manifest["module_package"])
    if not entries:
        raise ValueError("The manifest must reference at least one package.")

    for entry in entries:
        if not isinstance(entry, dict):
            raise ValueError("Package entries must be objects.")
        name = entry.get("asset_name", "")
        if not isinstance(name, str) or not re.fullmatch(r"[A-Za-z0-9][A-Za-z0-9._-]*\.zip", name):
            raise ValueError("Each package requires a safe ZIP asset_name.")
        if entry.get("url") or entry.get("download_url"):
            raise ValueError("Package URLs are not supported: use asset_name for local downloads.")
        candidates = [(dist / name).resolve(), (dist / "modules" / name).resolve()]
        for candidate in candidates:
            if dist not in candidate.parents:
                raise ValueError("Package paths must remain inside dist.")
        matches = [path for path in candidates if path.is_file()]
        if len(matches) != 1:
            raise ValueError("Expected exactly one local asset for %s." % name)
        content = matches[0].read_bytes()
        checksum = entry.get("sha256", "")
        if not isinstance(checksum, str) or not re.fullmatch(r"[0-9a-f]{64}", checksum):
            raise ValueError("A SHA-256 checksum is required for %s." % name)
        if hashlib.sha256(content).hexdigest() != checksum:
            raise ValueError("SHA-256 mismatch for %s." % name)
        files[name] = content

    version = manifest.get("module_latest_version", manifest.get("core_latest_version", manifest.get("latest_version")))
    if isinstance(version, int) and not isinstance(version, bool):
        version = ".".join(str(version))
    if not isinstance(version, str) or not re.fullmatch(r"[0-9]+\.[0-9]+\.[0-9]+", version):
        raise ValueError("A valid latest version is required for the release tag.")
    release = github_release("v" + version, files)
    return {"real-update": GitHubScenario(
        "REAL packages from dist. Applying them modifies the installation; use a backed-up test CRM.",
        [release],
    )}


def main():
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument("--github-release", action="store_true", required=True,
                        help="Serve the single fake/real-update GitHub repository")
    add_common_arguments(parser, 8083)
    args = parser.parse_args()
    try:
        scenarios = load_release(HERE.parents[1] / "dist")
    except (OSError, ValueError) as error:
        parser.error(str(error))
    print("WARNING: this server serves REAL update packages, not marker ZIPs.", flush=True)
    run(args, str(HERE), "real-update server", github=True, scenarios=scenarios)


if __name__ == "__main__":
    main()

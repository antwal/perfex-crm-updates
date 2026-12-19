#!/usr/bin/env python3
"""List or verify the release assets referenced by the update manifest."""

import argparse
import hashlib
import json
from pathlib import Path
import re
import zipfile


MODULE_KEYS = ("module_latest_version", "module_packages")
MODULE = re.compile(r"[A-Za-z0-9_-]{1,100}")


def list_assets(manifest_path):
    data = json.loads(manifest_path.read_text(encoding="utf-8"))
    if not isinstance(data, dict):
        raise ValueError("Manifest must be a JSON object")

    names = set()
    entries = data.get("module_packages", [])
    if not isinstance(entries, list):
        raise ValueError("module_packages must be an array")
    for entry in entries:
        if not isinstance(entry, dict):
            raise ValueError("Invalid module package entry")
        module = entry.get("module")
        if not isinstance(module, str) or not MODULE.fullmatch(module):
            raise ValueError("Invalid module name in module package")
        asset = entry.get("asset_name")
        if not isinstance(asset, str) or not re.fullmatch(re.escape(module) + r"-[A-Za-z0-9][A-Za-z0-9._-]*\.zip", asset):
            raise ValueError("Invalid asset name in module package")
        names.add(asset)
    if not names:
        raise ValueError("Manifest has no module package entry")
    return sorted(names)


def write_module_manifest(manifest_path, output_path):
    """Write a copy of the manifest that keeps only the module keys."""
    data = json.loads(manifest_path.read_text(encoding="utf-8"))
    if not isinstance(data, dict):
        raise ValueError("Manifest must be a JSON object")

    module_only = {key: data[key] for key in MODULE_KEYS if key in data}
    if not module_only.get("module_packages"):
        raise ValueError("Manifest has no module package entry")

    output_path.write_text(json.dumps(module_only, indent=2, ensure_ascii=False) + "\n", encoding="utf-8")


MANIFEST_NAME = "update-manifest.json"


def check_archive(path, root):
    with zipfile.ZipFile(path) as archive:
        names = archive.namelist()
        if archive.testzip() is not None:
            raise ValueError(f"{path.name} is corrupt")
    if not names:
        raise ValueError(f"{path.name} is empty")
    module = root.rstrip("/").split("/")[-1]
    for name in names:
        if name.endswith("/") and root.startswith(name):
            continue
        if not name.startswith(root) or ".." in name.split("/") or name.startswith("/"):
            raise ValueError(f"{path.name} contains {name!r} outside {root}")
        relative = name[len(root):]
        if name.endswith("/.DS_Store") or relative in ("release.json",) or relative.startswith("tests/"):
            raise ValueError(f"{path.name} contains the forbidden file {name!r}")
    if root + module + ".php" not in names:
        raise ValueError(f"{path.name} has no {root}{module}.php")


def verify_release(directory, module, version):
    """Check that a directory holds exactly the release assets of one module version."""
    install = f"{module}-{version}.zip"
    update = f"{module}-{version}-update.zip"
    expected = {install, update, MANIFEST_NAME}
    found = {path.name for path in directory.iterdir()}
    if found != expected:
        raise ValueError("Release assets must be exactly " + ", ".join(sorted(expected))
                         + "; found " + ", ".join(sorted(found)))

    manifest = json.loads((directory / MANIFEST_NAME).read_text(encoding="utf-8"))
    if list_assets(directory / MANIFEST_NAME) != [update]:
        raise ValueError(f"The manifest must reference only {update}")
    if set(manifest) - set(MODULE_KEYS):
        raise ValueError("The manifest has keys other than " + ", ".join(MODULE_KEYS))
    entries = manifest["module_packages"]
    if len(entries) != 1:
        raise ValueError("The manifest must contain exactly one module package entry")
    entry = entries[0]
    if entry["module"] != module or entry.get("to_version") != version:
        raise ValueError(f"The manifest entry must describe {module} {version}")
    if module == "custom_update":
        if manifest.get("module_latest_version") != version:
            raise ValueError(f"module_latest_version must be {version}")
    elif "module_latest_version" in manifest:
        raise ValueError("module_latest_version only describes custom_update")
    digest = hashlib.sha256((directory / update).read_bytes()).hexdigest()
    if entry.get("sha256") != digest:
        raise ValueError(f"The manifest SHA-256 does not match {update}")

    url = entry.get("url")
    if url is not None and (not isinstance(url, str) or not url.startswith("https://")
                            or not url.endswith(f"/{module}/{update}") or "?" in url or "#" in url):
        raise ValueError(f"The package url must be an https URL ending with /{module}/{update}")

    check_archive(directory / install, f"{module}/")
    check_archive(directory / update, f"modules/{module}/")
    return sorted(expected)


def package_url(directory):
    """Print the external package URL of a verified release, or nothing for GitHub-only releases."""
    entry = json.loads((directory / MANIFEST_NAME).read_text(encoding="utf-8"))["module_packages"][0]
    return entry.get("url", "")


def main():
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument("--manifest", type=Path)
    parser.add_argument("--write-module-manifest", type=Path, metavar="OUTPUT")
    parser.add_argument("--verify-release", type=Path, metavar="DIR",
                        help="Check the assets of one module release; needs --module and --version")
    parser.add_argument("--package-url", type=Path, metavar="DIR",
                        help="Print the url of the package entry of a verified release, if any")
    parser.add_argument("--module")
    parser.add_argument("--version")
    args = parser.parse_args()
    try:
        if args.package_url is not None:
            print(package_url(args.package_url))
        elif args.verify_release is not None:
            if not args.module or not args.version:
                parser.error("--verify-release needs --module and --version")
            print(*verify_release(args.verify_release, args.module, args.version), sep="\n")
        elif args.manifest is None:
            parser.error("--manifest is required")
        elif args.write_module_manifest is not None:
            write_module_manifest(args.manifest, args.write_module_manifest)
        else:
            print(*list_assets(args.manifest), sep="\n")
    except (OSError, KeyError, TypeError, ValueError, json.JSONDecodeError, zipfile.BadZipFile) as error:
        parser.error(str(error))


if __name__ == "__main__":
    main()

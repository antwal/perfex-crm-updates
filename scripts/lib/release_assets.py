#!/usr/bin/env python3
"""List release assets referenced by the update manifest."""

import argparse
import json
from pathlib import Path
import re


MODULE_KEYS = ("module_latest_version", "module_packages", "module_package", "module_additional_data")


def list_assets(manifest_path):
    data = json.loads(manifest_path.read_text(encoding="utf-8"))
    if not isinstance(data, dict):
        raise ValueError("Manifest must be a JSON object")

    names = set()
    entries = data.get("module_packages", [])
    if not isinstance(entries, list):
        raise ValueError("module_packages must be an array")
    if "module_package" in data:
        entries = entries + [data["module_package"]]
    for entry in entries:
        if not isinstance(entry, dict):
            raise ValueError("Invalid module package entry")
        asset = entry.get("asset_name")
        if not isinstance(asset, str) or not re.fullmatch(r"custom_update-[A-Za-z0-9][A-Za-z0-9._-]*\.zip", asset):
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
    if not module_only.get("module_packages") and not module_only.get("module_package"):
        raise ValueError("Manifest has no module package entry")

    output_path.write_text(json.dumps(module_only, indent=2, ensure_ascii=False) + "\n", encoding="utf-8")


def main():
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument("--manifest", type=Path, required=True)
    parser.add_argument("--write-module-manifest", type=Path, metavar="OUTPUT")
    args = parser.parse_args()
    try:
        if args.write_module_manifest is not None:
            write_module_manifest(args.manifest, args.write_module_manifest)
        else:
            print(*list_assets(args.manifest), sep="\n")
    except (OSError, ValueError, json.JSONDecodeError) as error:
        parser.error(str(error))


if __name__ == "__main__":
    main()

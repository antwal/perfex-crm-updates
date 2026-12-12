#!/usr/bin/env python3
"""List release assets referenced by the update manifest."""

import argparse
import json
from pathlib import Path
import re


def list_assets(manifest_path, scope):
    data = json.loads(manifest_path.read_text(encoding="utf-8"))
    if not isinstance(data, dict):
        raise ValueError("Manifest must be a JSON object")

    names = set()
    for key, key_scope in (("core_packages", "core"), ("module_packages", "module")):
        if scope not in ("all", key_scope):
            continue
        value = data.get(key)
        if value is None:
            continue
        if not isinstance(value, list):
            raise ValueError(f"{key} must be an array")
        for entry in value:
            if not isinstance(entry, dict):
                raise ValueError(f"Invalid {key} entry")
            asset = entry.get("asset_name")
            if asset is not None:
                if not isinstance(asset, str) or not re.fullmatch(r"[A-Za-z0-9._-]+", asset):
                    raise ValueError(f"Invalid asset name in {key}")
                names.add(asset)
    return sorted(names)


MODULE_KEYS = ("module_latest_version", "module_packages", "module_package", "module_additional_data")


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
    parser.add_argument("--scope", choices=("all", "core", "module"))
    parser.add_argument("--write-module-manifest", type=Path, metavar="OUTPUT")
    args = parser.parse_args()
    if (args.scope is None) == (args.write_module_manifest is None):
        parser.error("use exactly one of --scope or --write-module-manifest")
    try:
        if args.write_module_manifest is not None:
            write_module_manifest(args.manifest, args.write_module_manifest)
        else:
            print(*list_assets(args.manifest, args.scope), sep="\n")
    except (OSError, ValueError, json.JSONDecodeError) as error:
        parser.error(str(error))


if __name__ == "__main__":
    main()

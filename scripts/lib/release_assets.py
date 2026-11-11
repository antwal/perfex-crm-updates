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


def main():
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument("--manifest", type=Path, required=True)
    parser.add_argument("--scope", choices=("all", "core", "module"), required=True)
    args = parser.parse_args()
    try:
        print(*list_assets(args.manifest, args.scope), sep="\n")
    except (OSError, ValueError, json.JSONDecodeError) as error:
        parser.error(str(error))


if __name__ == "__main__":
    main()

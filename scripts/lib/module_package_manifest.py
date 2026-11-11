#!/usr/bin/env python3
"""Read module release notes and update the custom_update manifest."""

import argparse
import json
import os
from pathlib import Path
import re
import sys


def read_manifest(path):
    if not path.exists():
        return {}
    data = json.loads(path.read_text(encoding="utf-8"))
    if not isinstance(data, dict):
        raise ValueError("Existing manifest must be a JSON object")
    return data


def release_notes(args):
    read_manifest(args.manifest)
    changelog = args.changelog.read_text(encoding="utf-8")
    version = re.escape(args.version)
    match = re.search(r"^## \[" + version + r"\][^\r\n]*(?:\r?\n|$)", changelog, re.MULTILINE)
    if not match:
        raise ValueError(f"Missing CHANGELOG.md section for module version {args.version}.")

    section = changelog[match.end():]
    next_section = re.search(r"^## \[", section, re.MULTILINE)
    if next_section:
        section = section[:next_section.start()]
    section = section.strip()
    if not section:
        raise ValueError(f"CHANGELOG.md section for module version {args.version} is empty.")
    sys.stdout.write(section)


def update_manifest(args):
    data = read_manifest(args.manifest)
    notes = sys.stdin.read().strip()

    if "core_packages" not in data and "packages" in data:
        data["core_packages"] = data.pop("packages")
    if "core_latest_version" not in data and "latest_version" in data:
        data["core_latest_version"] = data.pop("latest_version")
    core_note = data.pop("additional_data", "")
    if core_note and data.get("core_packages"):
        data["core_packages"][0].setdefault("additional_data", core_note)
    data.pop("module_additional_data", None)

    entry = {
        "module": "custom_update",
        "from_version": args.from_version,
        "to_version": args.to_version,
        "asset_name": args.asset_name,
        "sha256": args.sha256,
    }
    if os.environ.get("MODULE_ANY_FROM") == "1":
        del entry["from_version"]
    if args.signature:
        entry["signature"] = args.signature
    if notes:
        entry["additional_data"] = notes

    data["module_packages"] = [entry]
    data["module_latest_version"] = args.to_version
    args.manifest.parent.mkdir(parents=True, exist_ok=True)
    args.manifest.write_text(json.dumps(data, indent=2) + "\n", encoding="utf-8")


def main():
    parser = argparse.ArgumentParser(description=__doc__)
    commands = parser.add_subparsers(dest="command", required=True)

    notes = commands.add_parser("release-notes", help="Print one module CHANGELOG section")
    notes.add_argument("--manifest", type=Path, required=True)
    notes.add_argument("--changelog", type=Path, required=True)
    notes.add_argument("--version", required=True)
    notes.set_defaults(handler=release_notes)

    update = commands.add_parser("update-manifest", help="Write the latest module manifest entry")
    update.add_argument("--manifest", type=Path, required=True)
    update.add_argument("--from-version", required=True)
    update.add_argument("--to-version", required=True)
    update.add_argument("--asset-name", required=True)
    update.add_argument("--sha256", required=True)
    update.add_argument("--signature", default="")
    update.set_defaults(handler=update_manifest)

    args = parser.parse_args()
    try:
        args.handler(args)
    except (OSError, UnicodeError, ValueError, json.JSONDecodeError) as error:
        parser.error(str(error))


if __name__ == "__main__":
    main()

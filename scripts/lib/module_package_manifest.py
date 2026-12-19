#!/usr/bin/env python3
"""Read module release notes and descriptors, and write the module update manifest."""

import argparse
import json
import os
from pathlib import Path
import re
import sys


VERSION = re.compile(r"[0-9]\.[0-9]\.[0-9]")
PACKAGE_STORAGES = ("github", "r2")
R2_BASE_URL = re.compile(r"https://[A-Za-z0-9.-]+(?::[0-9]{1,5})?(?:/[A-Za-z0-9._~-]+)*")
MODULE = re.compile(r"[A-Za-z0-9_-]{1,100}")


def version_key(value):
    return tuple(int(part) for part in value.split("."))


def is_version(value):
    return isinstance(value, str) and VERSION.fullmatch(value) is not None


def validate_requires(requires, module):
    """Validate the optional "requires" map (min_version included, max_version_exclusive excluded)."""
    if not isinstance(requires, dict) or not requires:
        raise ValueError('"requires" must be a non-empty object.')
    for name, rule in requires.items():
        if not MODULE.fullmatch(name) or name == module:
            raise ValueError(f'"requires" names an invalid module: {name!r}.')
        if not isinstance(rule, dict) or set(rule) - {"min_version", "max_version_exclusive"}:
            raise ValueError(f'"requires.{name}" must only contain min_version and max_version_exclusive.')
        if not is_version(rule.get("min_version")):
            raise ValueError(f'"requires.{name}.min_version" must be X.Y.Z.')
        if "max_version_exclusive" in rule and (
                not is_version(rule["max_version_exclusive"])
                or version_key(rule["max_version_exclusive"]) <= version_key(rule["min_version"])):
            raise ValueError(f'"requires.{name}.max_version_exclusive" must be X.Y.Z and greater than min_version.')


def read_descriptor(path, module, to_version):
    """Read modules/<module>/release.json; it never ships inside the packages."""
    data = json.loads(path.read_text(encoding="utf-8"))
    if not isinstance(data, dict):
        raise ValueError("The release descriptor must be a JSON object.")
    unknown = set(data) - {"module", "to_version", "from_version", "any_from", "requires", "package_storage"}
    if unknown:
        raise ValueError("Unknown release descriptor fields: " + ", ".join(sorted(unknown)) + ".")
    if data.get("module") != module:
        raise ValueError(f"The release descriptor module must be {module!r}.")
    if data.get("to_version") != to_version:
        raise ValueError(f"The release descriptor to_version must match the module Version header ({to_version}).")
    any_from = data.get("any_from", False)
    if not isinstance(any_from, bool):
        raise ValueError('"any_from" must be true or false.')
    if any_from == ("from_version" in data):
        raise ValueError('The release descriptor needs exactly one of "from_version" or "any_from": true.')
    if not any_from and (not is_version(data["from_version"])
                         or version_key(data["from_version"]) >= version_key(to_version)):
        raise ValueError("The release descriptor from_version must be X.Y.Z and lower than to_version.")
    if "requires" in data:
        validate_requires(data["requires"], module)
    if data.get("package_storage", "github") not in PACKAGE_STORAGES:
        raise ValueError('"package_storage" must be "github" or "r2".')
    return data


def r2_package_url(module, asset_name):
    """Public URL of an update package stored in Cloudflare R2 under <module>/<asset_name>."""
    base = os.environ.get("MODULE_R2_PUBLIC_BASE_URL", "").strip().rstrip("/")
    if not base:
        raise ValueError('"package_storage": "r2" needs MODULE_R2_PUBLIC_BASE_URL (the public bucket URL).')
    if not R2_BASE_URL.fullmatch(base):
        raise ValueError("MODULE_R2_PUBLIC_BASE_URL must be an https URL without credentials, query or fragment.")
    return f"{base}/{module}/{asset_name}"


TAG = re.compile(r"([A-Za-z0-9_-]{1,100})-v([0-9]\.[0-9]\.[0-9])")
HEADER_VERSION = re.compile(r"^[ \t]*Version:[ \t]*([0-9]\.[0-9]\.[0-9])[ \t]*$", re.MULTILINE)


def check_release_tag(tag, root):
    """Check that a <module>-vX.Y.Z tag matches the module header and its release descriptor."""
    match = TAG.fullmatch(tag)
    if not match:
        raise ValueError(f"Tag {tag!r} must look like <module>-vX.Y.Z with one digit per component.")
    module, version = match.groups()
    main_file = root / "modules" / module / f"{module}.php"
    if not main_file.is_file():
        raise ValueError(f"Tag {tag!r} names a module without modules/{module}/{module}.php.")
    header = HEADER_VERSION.search(main_file.read_text(encoding="utf-8"))
    if not header or header.group(1) != version:
        raise ValueError(f"The Version header of {module} does not match the tag version {version}.")
    descriptor_path = root / "modules" / module / "release.json"
    if not descriptor_path.is_file():
        raise ValueError(f"A tagged release needs modules/{module}/release.json.")
    read_descriptor(descriptor_path, module, version)
    return module, version


def release_tag(args):
    module, version = check_release_tag(args.tag, args.root)
    sys.stdout.write(f"module={module}\nversion={version}\n")


def descriptor(args):
    data = read_descriptor(args.descriptor, args.module, args.to_version)
    sys.stdout.write("any\n" if data.get("any_from") else data["from_version"] + "\n")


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
    read_manifest(args.manifest)
    notes = sys.stdin.read().strip()

    entry = {
        "module": args.module,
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
    if args.descriptor is not None and args.descriptor.exists():
        release = read_descriptor(args.descriptor, args.module, args.to_version)
        if release.get("requires") is not None:
            entry["requires"] = release["requires"]
        if release.get("package_storage") == "r2":
            # The release then omits the update ZIP, so the channel downloads it from this URL.
            entry["url"] = r2_package_url(args.module, args.asset_name)

    data = {"module_packages": [entry]}
    # module_latest_version only describes custom_update itself.
    if args.module == "custom_update":
        data = {"module_latest_version": args.to_version, **data}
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

    release = commands.add_parser("descriptor", help="Validate release.json and print its source version or 'any'")
    release.add_argument("--descriptor", type=Path, required=True)
    release.add_argument("--module", required=True)
    release.add_argument("--to-version", required=True)
    release.set_defaults(handler=descriptor)

    tag = commands.add_parser("release-tag", help="Check a <module>-vX.Y.Z tag and print module and version")
    tag.add_argument("--tag", required=True)
    tag.add_argument("--root", type=Path, default=Path(__file__).resolve().parents[2])
    tag.set_defaults(handler=release_tag)

    update = commands.add_parser("update-manifest", help="Write the latest module manifest entry")
    update.add_argument("--manifest", type=Path, required=True)
    update.add_argument("--module", default="custom_update")
    update.add_argument("--descriptor", type=Path)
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

#!/usr/bin/env python3
"""Build a Perfex update ZIP from a versioned snapshot and a complete patch."""

import argparse
import hashlib
import json
import os
from pathlib import Path, PurePosixPath
import re
import shutil
import subprocess
import sys
import tempfile
import zipfile


ROOT = Path(__file__).resolve().parent.parent
CONFIG = "application/config/migration.php"
VERSION = re.compile(r"^[0-9]+\.[0-9]+\.[0-9]+$")
CONFIG_VERSION = re.compile(
    r"^\s*\$config\['migration_version'\]\s*=\s*(\d+)\s*;\s*//\s*(\d+\.\d+\.\d+)\s*$",
    re.MULTILINE,
)


class BuildError(Exception):
    pass


def numeric(version):
    if not VERSION.fullmatch(version):
        raise BuildError(f"Invalid version {version!r}: expected X.X.X.")
    return int(version.replace(".", ""))


def read_version(config):
    matches = CONFIG_VERSION.findall(config.read_text(encoding="utf-8"))
    if len(matches) != 1:
        raise BuildError(f"Expected one migration version and dotted label in {config}.")
    number, label = matches[0]
    if int(number) != numeric(label):
        raise BuildError(f"Migration number and label disagree in {config}.")
    return label


def run_git(*args, cwd=None):
    env = os.environ.copy()
    if cwd:
        env["GIT_CEILING_DIRECTORIES"] = str(cwd.parent.resolve())
    result = subprocess.run(["git", *args], cwd=cwd, env=env, stdout=subprocess.PIPE, stderr=subprocess.PIPE)
    if result.returncode:
        raise BuildError(result.stderr.decode("utf-8", errors="replace").strip())
    return result.stdout


def patch_paths(patch):
    raw = run_git("apply", "--numstat", "-z", str(patch))
    paths = []
    for entry in raw.split(b"\0"):
        if not entry:
            continue
        parts = entry.split(b"\t", 2)
        if len(parts) != 3 or not parts[2]:
            raise BuildError("Renamed, copied, or malformed patch entries are not supported.")
        name = os.fsdecode(parts[2])
        path = PurePosixPath(name)
        if (path.is_absolute() or not path.parts or any(p in (".", "..") for p in path.parts)
                or str(path) != name or "\\" in name
                or not (path.parts[0] in ("application", "assets", "system") and len(path.parts) > 1
                        or name == "pipe.php")):
            raise BuildError(f"Unsupported package path: {name!r}.")
        if name in paths:
            raise BuildError(f"Duplicate patch path: {name}.")
        paths.append(name)
    if not paths:
        raise BuildError("Patch contains no file changes.")
    return paths


def safe_file(root, name, must_exist=False):
    path = root
    for component in PurePosixPath(name).parts:
        path = path / component
        if path.is_symlink():
            raise BuildError(f"Symlinks are not supported: {path}")
    if path.exists() and not path.is_file():
        raise BuildError(f"Not a regular file: {path}")
    if must_exist and not path.is_file():
        raise BuildError(f"Required file missing: {path}")
    return path


def build(args):
    target_number = numeric(args.to_version)
    patch = Path(args.patch).resolve(strict=True)
    if not patch.is_file():
        raise BuildError(f"Patch is not a file: {patch}")
    if args.from_version:
        numeric(args.from_version)
    if args.base_dir:
        base = Path(args.base_dir).resolve(strict=True)
    elif args.from_version:
        base = ROOT / f"perfex-crm-{args.from_version}"
    else:
        raise BuildError("Specify --base-dir or --from-version to identify the source snapshot.")
    config = safe_file(base, CONFIG, must_exist=True)
    source_version = read_version(config)
    if args.from_version and args.from_version != source_version:
        raise BuildError(f"Source version {source_version} does not match --from-version {args.from_version}.")
    if target_number <= numeric(source_version):
        raise BuildError("Target migration version must be greater than the source version.")

    paths = patch_paths(patch)
    migration = f"application/migrations/{target_number}_version_{target_number}.php"
    if CONFIG not in paths or migration not in paths:
        raise BuildError(f"Patch must include {CONFIG} and {migration}.")

    notes_path = patch.with_suffix(".json")
    try:
        notes = json.loads(notes_path.read_text(encoding="utf-8"))
    except FileNotFoundError:
        raise BuildError(f"Missing release notes file: {notes_path}")
    if not isinstance(notes, dict) or not isinstance(notes.get("additional_data"), str) or not notes["additional_data"].strip():
        raise BuildError(f"{notes_path} must contain a nonempty additional_data string.")

    dist = ROOT / "dist"
    manifest_path = dist / "update-manifest.json"
    if manifest_path.exists():
        data = json.loads(manifest_path.read_text(encoding="utf-8"))
        if not isinstance(data, dict):
            raise BuildError("Existing manifest must be a JSON object.")
    else:
        data = {}

    basename = f"perfex-crm-update-from-{source_version}-to-{args.to_version}"
    package_dir = dist / basename
    package_zip = dist / (basename + ".zip")
    if package_dir.exists() or package_dir.is_symlink() or package_zip.exists() or package_zip.is_symlink():
        raise BuildError(f"Package already exists; refusing to overwrite: {basename}")
    dist.mkdir(parents=True, exist_ok=True)

    with tempfile.TemporaryDirectory(prefix=".core-build-", dir=dist) as temp:
        temp = Path(temp)
        tree = temp / "tree"
        tree.mkdir()
        for name in paths:
            source = safe_file(base, name)
            dest = tree / name
            dest.parent.mkdir(parents=True, exist_ok=True)
            if source.is_file():
                shutil.copy2(source, dest)
        run_git("apply", "--check", str(patch), cwd=tree)
        run_git("apply", str(patch), cwd=tree)
        for name in paths:
            safe_file(tree, name, must_exist=True)
        if read_version(tree / CONFIG) != args.to_version:
            raise BuildError("Patched migration version does not match --to-version.")
        migration_text = (tree / migration).read_text(encoding="utf-8")
        if not re.search(rf"\bclass\s+Migration_Version_{target_number}\s+extends\s+CI_Migration\b", migration_text):
            raise BuildError(f"Invalid migration class in {migration}.")

        archive = temp / "package.zip"
        with zipfile.ZipFile(archive, "w", compression=zipfile.ZIP_DEFLATED) as z:
            for name in paths:
                z.write(tree / name, name)
        with zipfile.ZipFile(archive) as z:
            if z.testzip() is not None or set(z.namelist()) != set(paths):
                raise BuildError("Package ZIP failed integrity verification.")
        digest = hashlib.sha256(archive.read_bytes()).hexdigest()
        previous = data.get("core_packages", data.get("packages", []))
        history_name = None
        history_bytes = None
        if previous:
            previous_version = data.get("core_latest_version", data.get("latest_version"))
            if not isinstance(previous_version, (str, int)) or not str(previous_version).replace(".", "").isdigit():
                raise BuildError("Existing core package requires a valid core latest version.")
            history_name = f"core-history-{str(previous_version).replace('.', '')}.json"
            previous = [dict(entry) for entry in previous]
            old_note = data.get("additional_data", "")
            if old_note and "additional_data" not in previous[0]:
                previous[0]["additional_data"] = old_note
            history_bytes = (json.dumps({"core_packages": previous}, indent=2) + "\n").encode()
            history_path = dist / history_name
            if history_path.exists() and history_path.read_bytes() != history_bytes:
                raise BuildError(f"Existing history manifest differs: {history_path}")
            history = data.get("core_history", [])
            if not isinstance(history, list):
                raise BuildError("Existing core_history must be an array.")
            data["core_history"] = list(dict.fromkeys([history_name] + history))
        data["core_packages"] = [{
            "from_version": numeric(source_version),
            "to_version": target_number,
            "asset_name": package_zip.name,
            "sha256": digest,
            "additional_data": notes["additional_data"].strip(),
        }]
        data["core_latest_version"] = target_number
        data.pop("packages", None)
        data.pop("latest_version", None)
        data.pop("additional_data", None)
        module_note = data.pop("module_additional_data", "")
        if module_note and data.get("module_packages"):
            data["module_packages"][0].setdefault("additional_data", module_note)
        staged_manifest = temp / "update-manifest.json"
        staged_manifest.write_text(json.dumps(data, indent=2) + "\n", encoding="utf-8")

        package_dir.mkdir()
        history_created = False
        try:
            shutil.copytree(tree, package_dir, dirs_exist_ok=True)
            os.link(archive, package_zip)
            try:
                if history_name and not (dist / history_name).exists():
                    (temp / history_name).write_bytes(history_bytes)
                    os.link(temp / history_name, dist / history_name)
                    history_created = True
                os.replace(staged_manifest, manifest_path)
            except OSError:
                package_zip.unlink()
                if history_created:
                    (dist / history_name).unlink()
                raise
        except (OSError, shutil.Error):
            shutil.rmtree(package_dir)
            raise

    print(f"Source version: {source_version}")
    print(f"Target version: {args.to_version}")
    print(f"Package folder: {package_dir}")
    print(f"Package zip:    {package_zip}")
    print(f"SHA-256:        {digest}")
    print(f"Manifest:       {manifest_path}")


def main():
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument("--to-version", required=True, metavar="X.X.X")
    parser.add_argument("--patch", required=True, help="Complete patch with migration metadata")
    parser.add_argument("--base-dir", help="Unmodified source snapshot")
    parser.add_argument("--from-version", metavar="X.X.X", help="Source version (also selects the default snapshot)")
    args = parser.parse_args()
    try:
        build(args)
    except (BuildError, OSError, UnicodeError, json.JSONDecodeError, zipfile.BadZipFile, shutil.Error) as exc:
        print(f"Error: {exc}", file=sys.stderr)
        return 1
    return 0


if __name__ == "__main__":
    sys.exit(main())

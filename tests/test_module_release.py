import hashlib
import json
import os
from pathlib import Path
import subprocess
import sys
import tempfile
import textwrap
import unittest
import zipfile


ROOT = Path(__file__).resolve().parents[1]
LIB = ROOT / "scripts" / "lib"
PUBLISH = ROOT / "scripts" / "publish-module-release.sh"

FAKE_GH = textwrap.dedent('''\
    #!/usr/bin/env python3
    """Minimal stand-in for the GitHub CLI calls made by publish-module-release.sh."""
    import json, os, re, shutil, sys
    from pathlib import Path

    state_dir = Path(os.environ["FAKE_GH_STATE"])
    state = json.loads((state_dir / "state.json").read_text())
    args = sys.argv[1:]
    with open(state_dir / "calls.log", "a") as log:
        log.write(" ".join(args) + "\\n")

    def option(name):
        return args[args.index(name) + 1] if name in args else None

    def save():
        (state_dir / "state.json").write_text(json.dumps(state))

    method = option("-X") or "GET"
    path = next(a for a in args[1:] if a.startswith("repos/") or a.startswith("https://"))
    jq = option("--jq") or ""

    if method == "GET" and re.search(r"/releases\\?per_page", path):
        tag = re.search(r'tag_name == "([^"]+)"', jq).group(1)
        for release in state["releases"]:
            if release["tag"] == tag:
                print(release["id"])
    elif method == "GET" and "/git/ref/tags/" in path:
        if path.rsplit("/", 1)[1] not in state["tags"]:
            sys.exit(1)
        print("refs/tags/" + path.rsplit("/", 1)[1])
    elif method == "POST" and path.endswith("/releases"):
        fields = [args[i + 1] for i, a in enumerate(args) if a in ("-f", "-F")]
        values = dict(f.split("=", 1) for f in fields)
        body = Path(values["body"][1:]).read_text()
        release = {"id": 101, "tag": values["tag_name"], "name": values["name"], "body": body,
                   "draft": values["draft"] == "true", "assets": []}
        state["releases"].append(release)
        save()
        print(release["id"])
    elif method == "POST" and "/assets?name=" in path:
        name = path.split("name=", 1)[1]
        target = state_dir / "uploaded" / name
        target.parent.mkdir(exist_ok=True)
        shutil.copyfile(option("--input"), target)
        if name == state.get("corrupt"):
            with open(target, "ab") as handle:
                handle.write(b"x")
        state["releases"][-1]["assets"].append(name)
        save()
        print(name)
    elif method == "GET" and re.search(r"/releases/\\d+/assets\\?", path):
        for index, name in enumerate(state["releases"][-1]["assets"]):
            print(f"{500 + index}\\t{name}")
    elif method == "GET" and "/releases/assets/" in path:
        index = int(path.rsplit("/", 1)[1]) - 500
        name = state["releases"][-1]["assets"][index]
        sys.stdout.buffer.write((state_dir / "uploaded" / name).read_bytes())
    elif method == "PATCH":
        state["releases"][-1]["draft"] = False
        state["releases"][-1]["latest"] = "make_latest=true" in args
        save()
        print("https://github.com/owner/repo/releases/tag/" + state["releases"][-1]["tag"])
    else:
        sys.exit("unexpected gh call: " + " ".join(args))
''')


def write_zip(path, files):
    with zipfile.ZipFile(path, "w") as archive:
        for name, content in files.items():
            archive.writestr(name, content)


def append_byte(path):
    with path.open("ab") as handle:
        handle.write(b"x")


def write_release(folder, module="sysinfo", version="1.0.0", manifest_extra=None, install_files=None):
    """Write the three assets of a first module release built with "any_from": true."""
    folder.mkdir(parents=True, exist_ok=True)
    install = install_files or {f"{module}/": "", f"{module}/{module}.php": "<?php\n"}
    write_zip(folder / f"{module}-{version}.zip", install)
    update_files = {"modules/": ""}
    update_files.update({"modules/" + name: content for name, content in install.items()})
    update = folder / f"{module}-{version}-update.zip"
    write_zip(update, update_files)
    manifest = {"module_packages": [{
        "module": module,
        "to_version": version,
        "asset_name": update.name,
        "sha256": hashlib.sha256(update.read_bytes()).hexdigest(),
    }]}
    manifest.update(manifest_extra or {})
    (folder / "update-manifest.json").write_text(json.dumps(manifest))
    return folder


class ReleaseTagTests(unittest.TestCase):
    def check_tag(self, root, tag):
        return subprocess.run(
            [sys.executable, str(LIB / "module_package_manifest.py"), "release-tag", "--tag", tag, "--root", str(root)],
            capture_output=True, text=True,
        )

    def make_module(self, root, version="1.0.0", descriptor=None):
        module_dir = root / "modules" / "sysinfo"
        module_dir.mkdir(parents=True)
        (module_dir / "sysinfo.php").write_text(f"<?php\n/*\nModule Name: Sysinfo\nVersion: {version}\n*/\n")
        if descriptor is not None:
            (module_dir / "release.json").write_text(json.dumps(descriptor))

    def test_first_release_tag_with_any_from_is_accepted(self):
        with tempfile.TemporaryDirectory() as folder:
            root = Path(folder)
            self.make_module(root, descriptor={"module": "sysinfo", "to_version": "1.0.0", "any_from": True})
            result = self.check_tag(root, "sysinfo-v1.0.0")
            self.assertEqual(result.returncode, 0, result.stderr)
            self.assertEqual(result.stdout, "module=sysinfo\nversion=1.0.0\n")

    def test_tag_must_match_format_module_header_and_descriptor(self):
        with tempfile.TemporaryDirectory() as folder:
            root = Path(folder)
            self.make_module(root, descriptor={"module": "sysinfo", "to_version": "1.0.0", "any_from": True})
            cases = {
                "sysinfo-1.0.0": "must look like",
                "sysinfo-v1.0.10": "must look like",
                "other-v1.0.0": "without modules/other/other.php",
                "sysinfo-v1.0.1": "does not match the tag version",
            }
            for tag, message in cases.items():
                result = self.check_tag(root, tag)
                self.assertNotEqual(result.returncode, 0, tag)
                self.assertIn(message, result.stderr, tag)

    def test_tag_needs_a_matching_descriptor(self):
        with tempfile.TemporaryDirectory() as folder:
            root = Path(folder)
            self.make_module(root)
            self.assertIn("needs modules/sysinfo/release.json", self.check_tag(root, "sysinfo-v1.0.0").stderr)
            (root / "modules/sysinfo/release.json").write_text(json.dumps(
                {"module": "sysinfo", "to_version": "0.9.0", "any_from": True}))
            self.assertIn("to_version must match", self.check_tag(root, "sysinfo-v1.0.0").stderr)


class VerifyReleaseTests(unittest.TestCase):
    def verify(self, folder, module="sysinfo", version="1.0.0"):
        return subprocess.run(
            [sys.executable, str(LIB / "release_assets.py"), "--verify-release", str(folder),
             "--module", module, "--version", version],
            capture_output=True, text=True,
        )

    def test_valid_first_release_assets_pass(self):
        with tempfile.TemporaryDirectory() as folder:
            result = self.verify(write_release(Path(folder) / "assets"))
            self.assertEqual(result.returncode, 0, result.stderr)
            self.assertEqual(result.stdout.split(), [
                "sysinfo-1.0.0-update.zip", "sysinfo-1.0.0.zip", "update-manifest.json"])

    def test_invalid_assets_are_rejected(self):
        cases = {
            "extra file": (lambda d: (d / "notes.md").write_text("x"), "must be exactly"),
            "checksum": (lambda d: append_byte(d / "sysinfo-1.0.0-update.zip"), "SHA-256 does not match"),
            "latest key": (None, "module_latest_version only describes custom_update"),
            "tests folder": (None, "forbidden file"),
        }
        for label, (change, message) in cases.items():
            with self.subTest(label), tempfile.TemporaryDirectory() as folder:
                extra = {"module_latest_version": "1.0.0"} if label == "latest key" else None
                files = None
                if label == "tests folder":
                    files = {"sysinfo/sysinfo.php": "<?php\n", "sysinfo/tests/run.php": "<?php\n"}
                assets = write_release(Path(folder) / "assets", manifest_extra=extra, install_files=files)
                if change:
                    change(assets)
                result = self.verify(assets)
                self.assertNotEqual(result.returncode, 0)
                self.assertIn(message, result.stderr)


class PublishModuleReleaseTests(unittest.TestCase):
    def run_publish(self, state):
        folder = Path(self.enterContext(tempfile.TemporaryDirectory()))
        bin_dir = folder / "bin"
        bin_dir.mkdir()
        gh = bin_dir / "gh"
        gh.write_text(FAKE_GH)
        gh.chmod(0o755)
        state_dir = folder / "state"
        state_dir.mkdir()
        (state_dir / "state.json").write_text(json.dumps(state))
        assets = write_release(folder / "release" / "assets")
        notes = folder / "release" / "notes.md"
        notes.write_text("### Added\n- First release.\n")
        env = dict(os.environ, PATH=f"{bin_dir}{os.pathsep}{os.environ['PATH']}", FAKE_GH_STATE=str(state_dir))
        result = subprocess.run(
            ["bash", str(PUBLISH), "--repo", "owner/repo", "--tag", "sysinfo-v1.0.0",
             "--assets", str(assets), "--notes", str(notes)],
            capture_output=True, text=True, env=env,
        )
        calls = (state_dir / "calls.log").read_text() if (state_dir / "calls.log").exists() else ""
        return result, json.loads((state_dir / "state.json").read_text()), calls

    def test_draft_is_verified_then_published_as_latest(self):
        result, state, calls = self.run_publish({"releases": [], "tags": ["sysinfo-v1.0.0"]})
        self.assertEqual(result.returncode, 0, result.stderr)
        release = state["releases"][0]
        self.assertEqual((release["name"], release["draft"], release["latest"]), ("sysinfo 1.0.0", False, True))
        self.assertEqual(release["body"], "### Added\n- First release.\n")
        self.assertEqual(sorted(release["assets"]), [
            "sysinfo-1.0.0-update.zip", "sysinfo-1.0.0.zip", "update-manifest.json"])
        self.assertLess(calls.index("draft=true"), calls.index("-X PATCH"))

    def test_existing_release_is_never_overwritten(self):
        result, state, calls = self.run_publish(
            {"releases": [{"id": 7, "tag": "sysinfo-v1.0.0", "draft": True, "assets": []}], "tags": ["sysinfo-v1.0.0"]})
        self.assertNotEqual(result.returncode, 0)
        self.assertIn("already exists", result.stderr)
        self.assertNotIn("-X POST", calls)
        self.assertEqual(len(state["releases"]), 1)

    def test_missing_tag_stops_before_creating_a_release(self):
        result, state, calls = self.run_publish({"releases": [], "tags": []})
        self.assertNotEqual(result.returncode, 0)
        self.assertIn("does not exist", result.stderr)
        self.assertEqual(state["releases"], [])

    def test_mismatching_draft_asset_leaves_the_draft_unpublished(self):
        result, state, calls = self.run_publish(
            {"releases": [], "tags": ["sysinfo-v1.0.0"], "corrupt": "sysinfo-1.0.0.zip"})
        self.assertNotEqual(result.returncode, 0)
        self.assertIn("differs from the verified build", result.stderr)
        self.assertTrue(state["releases"][0]["draft"])
        self.assertNotIn("-X PATCH", calls)


if __name__ == "__main__":
    unittest.main()

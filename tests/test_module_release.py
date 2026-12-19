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

R2_BASE = "https://pub-abc123.r2.dev/modules"

FAKE_AWS = textwrap.dedent('''\
    #!/usr/bin/env python3
    """Stand-in for the aws s3api calls; objects live in $FAKE_GH_STATE/r2/<key>."""
    import os, shutil, sys
    from pathlib import Path

    args = sys.argv[1:]
    state_dir = Path(os.environ["FAKE_GH_STATE"])
    with open(state_dir / "calls.log", "a") as log:
        log.write("aws " + " ".join(args) + "\\n")
    assert os.environ.get("AWS_DEFAULT_REGION") == "auto"
    assert args[args.index("--endpoint-url") + 1] == "https://acct1.r2.cloudflarestorage.com"
    key = args[args.index("--key") + 1]
    target = state_dir / "r2" / key
    command = args[1]
    if command == "head-object":
        sys.exit(0 if target.exists() else 254)
    if command == "get-object":
        shutil.copyfile(target, args[args.index("--key") + 2])
    elif command == "put-object":
        target.parent.mkdir(parents=True, exist_ok=True)
        shutil.copyfile(args[args.index("--body") + 1], target)
''')

FAKE_CURL = textwrap.dedent('''\
    #!/usr/bin/env python3
    """Stand-in for curl that serves $FAKE_GH_STATE/r2/<key> at https://<bucket host>/<key>."""
    import os, shutil, sys
    from pathlib import Path

    args = sys.argv[1:]
    url = args[-1]
    host = "https://pub-abc123.r2.dev/"
    target = Path(os.environ["FAKE_GH_STATE"]) / "r2" / url[len(host):]
    if not url.startswith(host) or not target.exists():
        sys.exit(22)
    shutil.copyfile(target, args[args.index("-o") + 1])
''')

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


def write_release(folder, module="sysinfo", version="1.0.0", manifest_extra=None, install_files=None, url=None):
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
    if url is not None:
        manifest["module_packages"][0]["url"] = url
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
    def run_publish(self, state, r2_objects=None, url=None, env_extra=None):
        folder = Path(self.enterContext(tempfile.TemporaryDirectory()))
        bin_dir = folder / "bin"
        bin_dir.mkdir()
        gh = bin_dir / "gh"
        gh.write_text(FAKE_GH)
        gh.chmod(0o755)
        for name, source in (("aws", FAKE_AWS), ("curl", FAKE_CURL)):
            (bin_dir / name).write_text(source)
            (bin_dir / name).chmod(0o755)
        state_dir = folder / "state"
        state_dir.mkdir()
        (state_dir / "state.json").write_text(json.dumps(state))
        for key, content in (r2_objects or {}).items():
            (state_dir / "r2" / key).parent.mkdir(parents=True, exist_ok=True)
            (state_dir / "r2" / key).write_bytes(content)
        assets = write_release(folder / "release" / "assets", url=url)
        self.assets = assets
        self.state_dir = state_dir
        notes = folder / "release" / "notes.md"
        notes.write_text("### Added\n- First release.\n")
        env = dict(os.environ, PATH=f"{bin_dir}{os.pathsep}{os.environ['PATH']}", FAKE_GH_STATE=str(state_dir))
        env.update(env_extra or {})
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

    R2_ENV = {"R2_ACCOUNT_ID": "acct1", "R2_BUCKET": "perfex-modules", "R2_PUBLIC_BASE_URL": R2_BASE,
              "AWS_ACCESS_KEY_ID": "test-id", "AWS_SECRET_ACCESS_KEY": "test-secret"}
    R2_URL = R2_BASE + "/sysinfo/sysinfo-1.0.0-update.zip"

    def test_r2_release_uploads_the_update_zip_to_r2_only(self):
        result, state, calls = self.run_publish(
            {"releases": [], "tags": ["sysinfo-v1.0.0"]}, url=self.R2_URL, env_extra=self.R2_ENV)
        self.assertEqual(result.returncode, 0, result.stderr)
        stored = self.state_dir / "r2" / "modules" / "sysinfo" / "sysinfo-1.0.0-update.zip"
        self.assertEqual(stored.read_bytes(), (self.assets / "sysinfo-1.0.0-update.zip").read_bytes())
        release = state["releases"][0]
        self.assertEqual(sorted(release["assets"]), ["sysinfo-1.0.0.zip", "update-manifest.json"])
        self.assertFalse(release["draft"])
        self.assertLess(calls.index("aws s3api put-object"), calls.index("draft=true"))

    def test_r2_release_never_replaces_a_different_object(self):
        result, state, calls = self.run_publish(
            {"releases": [], "tags": ["sysinfo-v1.0.0"]}, url=self.R2_URL, env_extra=self.R2_ENV,
            r2_objects={"modules/sysinfo/sysinfo-1.0.0-update.zip": b"other"})
        self.assertNotEqual(result.returncode, 0)
        self.assertIn("different modules/sysinfo/sysinfo-1.0.0-update.zip", result.stderr)
        self.assertNotIn("put-object", calls)
        self.assertEqual(state["releases"], [])

    def test_partial_r2_configuration_stops_before_publishing(self):
        for missing in ("R2_BUCKET", "R2_ACCOUNT_ID", "AWS_SECRET_ACCESS_KEY"):
            with self.subTest(missing=missing):
                env = dict(self.R2_ENV, **{missing: ""})
                result, state, calls = self.run_publish(
                    {"releases": [], "tags": ["sysinfo-v1.0.0"]}, url=self.R2_URL, env_extra=env)
                self.assertNotEqual(result.returncode, 0)
                self.assertIn(f"{missing} is not set", result.stderr)
                self.assertEqual(state["releases"], [])


class PackageStorageTests(unittest.TestCase):
    def write_entry(self, folder, base_url=None):
        root = Path(folder)
        descriptor = root / "release.json"
        descriptor.write_text(json.dumps({"module": "sysinfo", "to_version": "1.0.0", "any_from": True}))
        env = dict(os.environ, MODULE_ANY_FROM="1")
        env.pop("MODULE_R2_PUBLIC_BASE_URL", None)
        if base_url is not None:
            env["MODULE_R2_PUBLIC_BASE_URL"] = base_url
        result = subprocess.run(
            [sys.executable, str(LIB / "module_package_manifest.py"), "update-manifest",
             "--manifest", str(root / "update-manifest.json"), "--module", "sysinfo",
             "--descriptor", str(descriptor), "--from-version", "0.0.0", "--to-version", "1.0.0",
             "--asset-name", "sysinfo-1.0.0-update.zip", "--sha256", "a" * 64],
            input="", capture_output=True, text=True, env=env,
        )
        manifest = root / "update-manifest.json"
        entry = json.loads(manifest.read_text())["module_packages"][0] if manifest.exists() else None
        return result, entry

    def test_github_is_the_default_without_r2_base_url(self):
        for base_url in (None, ""):
            with self.subTest(base_url=base_url), tempfile.TemporaryDirectory() as folder:
                result, entry = self.write_entry(folder, base_url)
                self.assertEqual(result.returncode, 0, result.stderr)
                self.assertNotIn("url", entry)

    def test_r2_base_url_adds_the_public_package_url(self):
        with tempfile.TemporaryDirectory() as folder:
            result, entry = self.write_entry(folder, base_url=R2_BASE + "/")
            self.assertEqual(result.returncode, 0, result.stderr)
            self.assertEqual(entry["url"], R2_BASE + "/sysinfo/sysinfo-1.0.0-update.zip")
            self.assertEqual(entry["asset_name"], "sysinfo-1.0.0-update.zip")

    def test_r2_base_url_must_be_a_plain_https_url(self):
        for base_url in ("http://pub-abc123.r2.dev", "https://user@pub-abc123.r2.dev", "https://pub-abc123.r2.dev/?a=1"):
            with self.subTest(base_url=base_url), tempfile.TemporaryDirectory() as folder:
                result, _ = self.write_entry(folder, base_url)
                self.assertNotEqual(result.returncode, 0)
                self.assertIn("must be an https URL", result.stderr)

    def test_descriptor_rejects_a_storage_field(self):
        with tempfile.TemporaryDirectory() as folder:
            root = Path(folder)
            (root / "release.json").write_text(json.dumps(
                {"module": "sysinfo", "to_version": "1.0.0", "any_from": True, "package_storage": "r2"}))
            result = subprocess.run(
                [sys.executable, str(LIB / "module_package_manifest.py"), "descriptor",
                 "--descriptor", str(root / "release.json"), "--module", "sysinfo", "--to-version", "1.0.0"],
                capture_output=True, text=True)
            self.assertNotEqual(result.returncode, 0)
            self.assertIn("Unknown release descriptor fields: package_storage", result.stderr)

    def test_verify_release_rejects_a_foreign_package_url(self):
        with tempfile.TemporaryDirectory() as folder:
            assets = write_release(Path(folder) / "assets", url="https://pub-abc123.r2.dev/other.zip")
            result = subprocess.run(
                [sys.executable, str(LIB / "release_assets.py"), "--verify-release", str(assets),
                 "--module", "sysinfo", "--version", "1.0.0"], capture_output=True, text=True)
            self.assertNotEqual(result.returncode, 0)
            self.assertIn("must be an https URL ending with /sysinfo/sysinfo-1.0.0-update.zip", result.stderr)


if __name__ == "__main__":
    unittest.main()

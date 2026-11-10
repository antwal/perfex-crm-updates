"""Shared engine for the fake update servers used to test the custom_update module.

Pure standard library (Python 3.8+). Each scenario is served under its own path prefix, so a
channel base URL such as http://<host>:<port>/core-update exercises exactly one behavior:

    GET /<scenario>/update-manifest.json
    GET /<scenario>/<package>.zip

The manifests are generated relative to the versions the CRM currently runs
(--core-current / --module-current), so "update available" scenarios always offer a newer version.
"""

import io
import hashlib
import json
import logging
import os
import re
import ssl
import subprocess
import sys
import time
import zipfile
from http.server import BaseHTTPRequestHandler, ThreadingHTTPServer
from urllib.parse import parse_qs, urlparse

MANIFEST_NAME = "update-manifest.json"


def digits(version):
    return int(re.sub(r"\D", "", str(version)))


def dotted(version):
    return ".".join(str(version))


def bump_module(version):
    major, minor, _patch = (int(p) for p in version.split("."))
    return "%d.%d.0" % (major, minor + 1)


def core_zip_name(frm, to):
    return "perfex-crm-update-from-%s-to-%s.zip" % (dotted(frm), dotted(to))


def build_zip(entries):
    buffer = io.BytesIO()
    with zipfile.ZipFile(buffer, "w", zipfile.ZIP_DEFLATED) as archive:
        for name, content in entries.items():
            archive.writestr(name, content)
    return buffer.getvalue()


class Scenario:
    def __init__(self, description, manifest=None, raw_manifest=None, manifest_status=200,
                 manifest_delay=0, files=None, redirect_to=None):
        self.description = description
        self.manifest = manifest
        self.raw_manifest = raw_manifest
        self.manifest_status = manifest_status
        self.manifest_delay = manifest_delay
        self.files = files or {}
        self.redirect_to = redirect_to


def build_scenarios(core_current, module_current, public_base):
    core_from = digits(core_current)
    core_to = core_from + 1
    module_to = bump_module(module_current)

    core_name = core_zip_name(core_from, core_to)
    module_name = "custom_update-%s.zip" % module_to

    # Fake packages only contain harmless marker files inside allowed roots.
    fake_core = build_zip({"application/custom_update_test_marker.txt": "Fake core update from the test server.\n"})
    fake_module = build_zip({"modules/custom_update/TEST_MARKER.txt": "Fake module update from the test server.\n"})
    traversal = build_zip({"application/ok.txt": "ok", "../evil.txt": "path traversal"})
    disallowed = build_zip({"config/app-config.php": "<?php // not an allowed root"})

    core_entry = {"from_version": core_from, "to_version": core_to, "asset_name": core_name,
                  "additional_data": "Fake core release for testing."}
    module_entry = {"from_version": module_current, "to_version": module_to, "asset_name": module_name,
                    "additional_data": "Fake module release for testing."}
    historic_core_name = core_zip_name(core_from, core_to)
    next_core_name = core_zip_name(core_to, core_to + 1)
    history_name = "core-history-%s.json" % core_to
    historical_manifest = {"core_packages": [{
        "from_version": core_from, "to_version": core_to, "asset_name": historic_core_name,
        "sha256": hashlib.sha256(fake_core).hexdigest(), "additional_data": "Historical core release.",
    }]}

    return {
        "core-update": Scenario(
            "Core update available (asset_name resolved against the base URL).",
            manifest={"core_latest_version": core_to, "core_packages": [core_entry]},
            files={core_name: fake_core}),
        "core-history": Scenario(
            "Older core update found in a historical manifest, then the latest update.",
            manifest={"core_latest_version": core_to + 1, "core_packages": [{
                "from_version": core_to, "to_version": core_to + 1, "asset_name": next_core_name,
                "sha256": hashlib.sha256(fake_core).hexdigest(), "additional_data": "Latest core release.",
            }], "core_history": [history_name]},
            files={history_name: json.dumps(historical_manifest).encode(), historic_core_name: fake_core, next_core_name: fake_core}),
        "module-update": Scenario(
            "custom_update module update available.",
            manifest={"core_latest_version": core_from, "core_packages": [],
                      "module_latest_version": module_to, "module_packages": [module_entry]},
            files={module_name: fake_module}),
        "core-and-module": Scenario(
            "Core and module updates available together (module is required first).",
            manifest={"core_latest_version": core_to, "core_packages": [core_entry],
                      "module_latest_version": module_to, "module_packages": [module_entry]},
            files={core_name: fake_core, module_name: fake_module}),
        "absolute-url": Scenario(
            "Package referenced by an absolute 'url' on the same host (uses --public-url).",
            manifest={"core_latest_version": core_to, "core_packages": [
                {"from_version": core_from, "to_version": core_to, "url": public_base + "/absolute-url/" + core_name}]},
            files={core_name: fake_core}),
        "up-to-date": Scenario(
            "Manifest equals the installed versions: nothing to update.",
            manifest={"core_latest_version": core_from, "core_packages": [],
                      "module_latest_version": str(module_current), "module_packages": []}),
        "no-package": Scenario(
            "Newer version announced but no compatible package listed.",
            manifest={"core_latest_version": core_to, "core_packages": [
                {"from_version": core_from - 5, "to_version": core_to, "asset_name": "unrelated.zip"}]}),
        "foreign-url": Scenario(
            "Package URL on another host: the module must refuse to download it.",
            manifest={"core_latest_version": core_to, "core_packages": [
                {"from_version": core_from, "to_version": core_to, "url": "https://evil.example.org/" + core_name}]}),
        "http-url": Scenario(
            "Package URL using plain http://: must be refused.",
            manifest={"core_latest_version": core_to, "core_packages": [
                {"from_version": core_from, "to_version": core_to, "url": "http://127.0.0.1/" + core_name}]}),
        "missing-asset": Scenario(
            "Package listed in the manifest but the file answers 404.",
            manifest={"core_latest_version": core_to, "core_packages": [core_entry]}),
        "empty-zip": Scenario(
            "Package download returns an empty body.",
            manifest={"core_latest_version": core_to, "core_packages": [core_entry]},
            files={core_name: b""}),
        "corrupt-zip": Scenario(
            "Package download is not a valid ZIP.",
            manifest={"core_latest_version": core_to, "core_packages": [core_entry]},
            files={core_name: b"this is definitely not a zip file"}),
        "traversal-zip": Scenario(
            "ZIP containing a '../' entry: must be rejected by the installer.",
            manifest={"core_latest_version": core_to, "core_packages": [core_entry]},
            files={core_name: traversal}),
        "disallowed-zip": Scenario(
            "ZIP containing paths outside the allowed roots: must be rejected.",
            manifest={"core_latest_version": core_to, "core_packages": [core_entry]},
            files={core_name: disallowed}),
        "invalid-json": Scenario("Manifest body is not valid JSON.", raw_manifest=b"{ this is not json"),
        "empty-manifest": Scenario("Manifest is an empty JSON object.", manifest={}),
        "server-error": Scenario("Manifest request answers HTTP 500.", raw_manifest=b"Internal Server Error", manifest_status=500),
        "not-found": Scenario("Manifest request answers HTTP 404.", raw_manifest=b"Not Found", manifest_status=404),
        "slow": Scenario(
            "Manifest answers after 40s (the module timeout is 30s).",
            manifest={"core_latest_version": core_to, "core_packages": [core_entry]}, manifest_delay=40,
            files={core_name: fake_core}),
        "oversized": Scenario(
            "Manifest larger than 1 MiB: must be rejected.",
            manifest={"core_latest_version": core_to, "core_packages": [core_entry], "additional_data": "x" * 1_200_000}),
        "redirect": Scenario(
            "Manifest answers 302 to another host: the module must not follow it.",
            raw_manifest=b"", manifest_status=302, redirect_to="https://evil.example.org/" + MANIFEST_NAME),
    }


class GitHubScenario:
    """A fake GitHub repository: releases (newest first) and their assets."""

    def __init__(self, description, releases=None, api_status=200, api_message=""):
        self.description = description
        self.releases = releases or []
        self.api_status = api_status
        self.api_message = api_message


def github_release(tag, assets, manifest=None):
    files = dict(assets)
    if manifest is not None:
        files[MANIFEST_NAME] = json.dumps(manifest, indent=2).encode()
    return {"tag": tag, "files": files}


def build_github_scenarios(core_current, module_current):
    core_from = digits(core_current)
    core_to = core_from + 1
    module_1 = bump_module(module_current)
    module_2 = bump_module(module_1)

    fake_core = build_zip({"application/custom_update_test_marker.txt": "Fake core update from the test server.\n"})
    fake_module = build_zip({"modules/custom_update/TEST_MARKER.txt": "Fake module update from the test server.\n"})

    core_name = core_zip_name(core_from, core_to)

    def module_name(version):
        return "custom_update-%s-update.zip" % version

    def core_entry():
        return {"from_version": core_from, "to_version": core_to, "asset_name": core_name,
                "sha256": hashlib.sha256(fake_core).hexdigest(), "additional_data": "Fake core release for testing."}

    def module_entry(frm, to):
        return {"from_version": frm, "to_version": to, "asset_name": module_name(to),
                "sha256": hashlib.sha256(fake_module).hexdigest(),
                "additional_data": "### Changed\n- Fake module release %s for testing." % to}

    core_release = github_release("v%s" % dotted(core_to), {core_name: fake_core}, {
        "core_latest_version": core_to, "core_packages": [core_entry()]})
    module_release_1 = github_release("v%s" % module_1, {module_name(module_1): fake_module}, {
        "module_latest_version": module_1, "module_packages": [module_entry(module_current, module_1)]})
    module_release_2 = github_release("v%s" % module_2, {module_name(module_2): fake_module}, {
        "module_latest_version": module_2, "module_packages": [module_entry(module_1, module_2)]})

    def filler(count):
        return [github_release("v0.0.%d" % index, {}) for index in range(count, 0, -1)]

    return {
        "mixed-history": GitHubScenario(
            "Newest release is module-only, then a core-only release, then the first module release: "
            "the core and a lagging module are found in older releases.",
            [module_release_2, core_release, module_release_1]),
        "core-only": GitHubScenario("One release with a core package.", [core_release]),
        "module-only": GitHubScenario("One release with a module package.", [module_release_1]),
        "core-and-module": GitHubScenario(
            "One release with both packages (the module is the minimum required version).",
            [github_release("v%s" % dotted(core_to), {core_name: fake_core, module_name(module_1): fake_module}, {
                "core_latest_version": core_to, "core_packages": [core_entry()],
                "module_latest_version": module_1,
                "module_packages": [module_entry(module_current, module_1)]})]),
        "other-module": GitHubScenario(
            "Two modules: other_module with packages for versions that are not installed or compatible (ignored), "
            "and custom_update with an upgrade for the installed version followed by a later upgrade.",
            [github_release("v%s" % module_2, {module_name(module_2): fake_module, "other-1.zip": fake_module, "other-2.zip": fake_module}, {
                "module_latest_version": module_2,
                "module_packages": [
                    dict(module_entry("9.0.0", "9.1.0"), module="other_module", asset_name="other-1.zip"),
                    dict(module_entry("9.1.0", "9.2.0"), module="other_module", asset_name="other-2.zip"),
                    dict(module_entry("0.0.1", "0.0.2"), module="custom_update"),
                    dict(module_entry(module_current, module_1), module="custom_update", asset_name=module_name(module_1)),
                    dict(module_entry(module_1, module_2), module="custom_update")]})]),
        "up-to-date": Scenario(
            "Manifest equals the installed versions: nothing to update.",
            manifest={"core_latest_version": core_from, "core_packages": [],
                      "module_latest_version": str(module_current), "module_packages": []}),
        "no-package": Scenario(
            "Newer version announced but no compatible package listed.",
            manifest={"core_latest_version": core_to, "core_packages": [
                {"from_version": core_from - 5, "to_version": core_to, "asset_name": "unrelated.zip"}]}),
        "foreign-url": Scenario(
            "Package URL on another host: the module must refuse to download it.",
            manifest={"core_latest_version": core_to, "core_packages": [
                {"from_version": core_from, "to_version": core_to, "url": "https://evil.example.org/" + core_name}]}),
        "http-url": Scenario(
            "Package URL using plain http://: must be refused.",
            manifest={"core_latest_version": core_to, "core_packages": [
                {"from_version": core_from, "to_version": core_to, "url": "http://127.0.0.1/" + core_name}]}),
        "missing-asset": Scenario(
            "Package listed in the manifest but the file answers 404.",
            manifest={"core_latest_version": core_to, "core_packages": [core_entry]}),
        "empty-zip": Scenario(
            "Package download returns an empty body.",
            manifest={"core_latest_version": core_to, "core_packages": [core_entry]},
            files={core_name: b""}),
        "corrupt-zip": Scenario(
            "Package download is not a valid ZIP.",
            manifest={"core_latest_version": core_to, "core_packages": [core_entry]},
            files={core_name: b"this is definitely not a zip file"}),
        "traversal-zip": Scenario(
            "ZIP containing a '../' entry: must be rejected by the installer.",
            manifest={"core_latest_version": core_to, "core_packages": [core_entry]},
            files={core_name: traversal}),
        "disallowed-zip": Scenario(
            "ZIP containing paths outside the allowed roots: must be rejected.",
            manifest={"core_latest_version": core_to, "core_packages": [core_entry]},
            files={core_name: disallowed}),
        "invalid-json": Scenario("Manifest body is not valid JSON.", raw_manifest=b"{ this is not json"),
        "empty-manifest": Scenario("Manifest is an empty JSON object.", manifest={}),
        "server-error": Scenario("Manifest request answers HTTP 500.", raw_manifest=b"Internal Server Error", manifest_status=500),
        "not-found": Scenario("Manifest request answers HTTP 404.", raw_manifest=b"Not Found", manifest_status=404),
        "slow": Scenario(
            "Manifest answers after 40s (the module timeout is 30s).",
            manifest={"core_latest_version": core_to, "core_packages": [core_entry]}, manifest_delay=40,
            files={core_name: fake_core}),
        "oversized": Scenario(
            "Manifest larger than 1 MiB: must be rejected.",
            manifest={"core_latest_version": core_to, "core_packages": [core_entry], "additional_data": "x" * 1_200_000}),
        "redirect": Scenario(
            "Manifest answers 302 to another host: the module must not follow it.",
            raw_manifest=b"", manifest_status=302, redirect_to="https://evil.example.org/" + MANIFEST_NAME),
    }


class GitHubScenario:
    """A fake GitHub repository: releases (newest first) and their assets."""

    def __init__(self, description, releases=None, api_status=200, api_message=""):
        self.description = description
        self.releases = releases or []
        self.api_status = api_status
        self.api_message = api_message


def github_release(tag, assets, manifest=None):
    files = dict(assets)
    if manifest is not None:
        files[MANIFEST_NAME] = json.dumps(manifest, indent=2).encode()
    return {"tag": tag, "files": files}


def build_github_scenarios(core_current, module_current):
    core_from = digits(core_current)
    core_to = core_from + 1
    module_1 = bump_module(module_current)
    module_2 = bump_module(module_1)

    fake_core = build_zip({"application/custom_update_test_marker.txt": "Fake core update from the test server.\n"})
    fake_module = build_zip({"modules/custom_update/TEST_MARKER.txt": "Fake module update from the test server.\n"})

    core_name = core_zip_name(core_from, core_to)

    def module_name(version):
        return "custom_update-%s-update.zip" % version

    def core_entry():
        return {"from_version": core_from, "to_version": core_to, "asset_name": core_name,
                "sha256": hashlib.sha256(fake_core).hexdigest(), "additional_data": "Fake core release for testing."}

    def module_entry(frm, to):
        return {"from_version": frm, "to_version": to, "asset_name": module_name(to),
                "sha256": hashlib.sha256(fake_module).hexdigest(),
                "additional_data": "### Changed\n- Fake module release %s for testing." % to}

    core_release = github_release("v%s" % dotted(core_to), {core_name: fake_core}, {
        "core_latest_version": core_to, "core_packages": [core_entry()]})
    module_release_1 = github_release("v%s" % module_1, {module_name(module_1): fake_module}, {
        "module_latest_version": module_1, "module_packages": [module_entry(module_current, module_1)]})
    module_release_2 = github_release("v%s" % module_2, {module_name(module_2): fake_module}, {
        "module_latest_version": module_2, "module_packages": [module_entry(module_1, module_2)]})

    def filler(count):
        return [github_release("v0.0.%d" % index, {}) for index in range(count, 0, -1)]

    return {
        "mixed-history": GitHubScenario(
            "Newest release is module-only, then a core-only release, then the first module release: "
            "the core and a lagging module are found in older releases.",
            [module_release_2, core_release, module_release_1]),
        "core-only": GitHubScenario("One release with a core package.", [core_release]),
        "module-only": GitHubScenario("One release with a module package.", [module_release_1]),
        "core-and-module": GitHubScenario(
            "One release with both packages (the module is the minimum required version).",
            [github_release("v%s" % dotted(core_to), {core_name: fake_core, module_name(module_1): fake_module}, {
                "core_latest_version": core_to, "core_packages": [core_entry()],
                "module_latest_version": module_1,
                "module_packages": [module_entry(module_current, module_1)]})]),
        "other-module": GitHubScenario(
            "Module package for a module other than custom_update plus a custom_update one: the other module is ignored.",
            [github_release("v%s" % module_1, {module_name(module_1): fake_module, "other.zip": fake_module}, {
                "module_latest_version": module_1,
                "module_packages": [
                    dict(module_entry(module_current, module_1), module="other_module", asset_name="other.zip"),
                    dict(module_entry(module_current, module_1), module="custom_update")]})]),
        "up-to-date": GitHubScenario(
            "Latest manifest equals the installed versions.",
            [github_release("v%s" % dotted(core_from), {}, {
                "core_latest_version": core_from, "core_packages": [],
                "module_latest_version": str(module_current), "module_packages": []})]),
        "legacy-assets": GitHubScenario(
            "No manifest: core package found from the from-X-to-Y asset name.",
            [github_release("v%s" % dotted(core_to), {core_name: fake_core})]),
        "deep-history": GitHubScenario(
            "The module package is in the 18th release (page 5): found within the 5 page search limit.",
            [module_release_2] + filler(16) + [module_release_1]),
        "too-deep-history": GitHubScenario(
            "The module package is beyond the 5 page limit: the module reports no package.",
            [module_release_2] + filler(21) + [module_release_1]),
        "no-package": GitHubScenario(
            "Newer core and module releases exist but their packages target other installed versions: "
            "an update is reported with no compatible package.",
            [github_release("v%s" % module_2, {module_name(module_2): fake_module}, {
                "module_latest_version": module_2,
                "module_packages": [module_entry("9.9.9", module_2)]}),
             github_release("v%s" % dotted(core_to), {core_name: fake_core}, {
                "core_latest_version": core_to,
                "core_packages": [dict(core_entry(), from_version=core_from - 100)]})]),
        "rate-limited": GitHubScenario(
            "Every API call answers HTTP 403 (rate limit exceeded).", api_status=403,
            api_message="API rate limit exceeded"),
        "no-releases": GitHubScenario("The repository has no releases (HTTP 404).", api_status=404, api_message="Not Found"),
    }


def mask_secret(header_value):
    if header_value.lower().startswith("bearer "):
        token = header_value[7:]
        return "Bearer " + (token[:4] + "***" + token[-2:] if len(token) > 8 else "***")
    return "***"


class FakeServer:
    def __init__(self, args, auth=None, extra_help="", github=False):
        self.args = args
        self.github = github
        self.auth = auth  # callable(headers, scenario, resource) -> (status, message) or None
        self.extra_help = extra_help
        self.public_base = args.public_url.rstrip("/")
        if github:
            self.scenarios = build_github_scenarios(args.core_current, args.module_current)
        else:
            self.scenarios = build_scenarios(args.core_current, args.module_current, self.public_base)

    def make_handler(self):
        outer = self

        class Handler(BaseHTTPRequestHandler):
            server_version = "FakeUpdateServer/1.0"

            def log_message(self, fmt, *a):
                pass

            def _send(self, status, body=b"", content_type="application/octet-stream", headers=None):
                self.send_response(status)
                self.send_header("Content-Type", content_type)
                self.send_header("Content-Length", str(len(body)))
                for key, value in (headers or {}).items():
                    self.send_header(key, value)
                self.end_headers()
                if self.command != "HEAD":
                    self.wfile.write(body)
                logging.info("RESPONSE %s %s -> %s (%d bytes)", self.command, self.path, status, len(body))

            def _log_request(self):
                headers = {}
                for key in ("Authorization", "X-Site-Url", "User-Agent", "Accept", "Host"):
                    value = self.headers.get(key)
                    if value is not None:
                        headers[key] = mask_secret(value) if key == "Authorization" else value
                logging.info("REQUEST %s %s from %s headers=%s", self.command, self.path, self.client_address[0], json.dumps(headers))

            def do_HEAD(self):
                self.do_GET()

            def do_GET(self):
                try:
                    self._handle()
                except (BrokenPipeError, ConnectionResetError):
                    logging.warning("CLIENT DISCONNECTED %s", self.path)

            def _handle(self):
                self._log_request()
                path = urlparse(self.path).path

                if path in ("", "/"):
                    return self._index()

                parts = [p for p in path.split("/") if p]
                if outer.github:
                    return self._github(parts)

                if len(parts) != 2 or parts[0] not in outer.scenarios:
                    return self._send(404, b"Unknown scenario or file", "text/plain")

                name, resource = parts
                scenario = outer.scenarios[name]

                if outer.auth:
                    denied = outer.auth(self.headers, name, resource)
                    if denied:
                        status, message = denied
                        logging.warning("AUTH DENIED scenario=%s resource=%s status=%s reason=%s", name, resource, status, message)
                        return self._send(status, json.dumps({"message": message}).encode(), "application/json")

                if resource == MANIFEST_NAME:
                    return self._manifest(name, scenario)

                if resource in scenario.files:
                    content_type = "application/json" if resource.endswith(".json") else "application/zip"
                    return self._send(200, scenario.files[resource], content_type)

                return self._send(404, b"Package not found", "text/plain")

            def _release_json(self, scenario_name, release):
                base = "%s/download/%s/%s/" % (outer.public_base, scenario_name, release["tag"])
                return {
                    "tag_name": release["tag"], "name": "Release " + release["tag"], "draft": False, "prerelease": False,
                    "html_url": "%s/releases/%s" % (outer.public_base, release["tag"]),
                    "assets": [{"name": name, "browser_download_url": base + name} for name in release["files"]],
                }

            def _github(self, parts):
                if len(parts) >= 3 and parts[0] == "download":
                    scenario = outer.scenarios.get(parts[1])
                    release = next((r for r in scenario.releases if r["tag"] == parts[2]), None) if scenario else None
                    if release and len(parts) == 4 and parts[3] in release["files"]:
                        kind = "application/json" if parts[3].endswith(".json") else "application/zip"
                        return self._send(200, release["files"][parts[3]], kind)
                    return self._send(404, b"Asset not found", "text/plain")

                # /repos/<owner>/<scenario>/releases[/latest|/tags/<tag>]
                if len(parts) < 4 or parts[0] != "repos" or parts[3] != "releases" or parts[2] not in outer.scenarios:
                    return self._send(404, json.dumps({"message": "Not Found"}).encode(), "application/json")

                name = parts[2]
                scenario = outer.scenarios[name]
                if scenario.api_status != 200:
                    return self._send(scenario.api_status, json.dumps({"message": scenario.api_message}).encode(), "application/json")

                releases = scenario.releases
                if len(parts) == 5 and parts[4] == "latest":
                    if not releases:
                        return self._send(404, json.dumps({"message": "Not Found"}).encode(), "application/json")
                    return self._send(200, json.dumps(self._release_json(name, releases[0])).encode(), "application/json")

                if len(parts) == 6 and parts[4] == "tags":
                    release = next((r for r in releases if r["tag"] == parts[5]), None)
                    if not release:
                        return self._send(404, json.dumps({"message": "Not Found"}).encode(), "application/json")
                    return self._send(200, json.dumps(self._release_json(name, release)).encode(), "application/json")

                if len(parts) == 4:
                    query = parse_qs(urlparse(self.path).query)
                    per_page = max(1, min(100, int((query.get("per_page") or ["30"])[0] or 30)))
                    page = max(1, int((query.get("page") or ["1"])[0] or 1))
                    chunk = releases[(page - 1) * per_page:page * per_page]
                    return self._send(200, json.dumps([self._release_json(name, r) for r in chunk]).encode(), "application/json")

                return self._send(404, json.dumps({"message": "Not Found"}).encode(), "application/json")

            def _manifest(self, name, scenario):
                if scenario.manifest_delay:
                    logging.info("SCENARIO %s delaying manifest by %ss", name, scenario.manifest_delay)
                    time.sleep(scenario.manifest_delay)

                if scenario.raw_manifest is not None:
                    headers = {"Location": scenario.redirect_to} if scenario.redirect_to else None
                    return self._send(scenario.manifest_status, scenario.raw_manifest, "application/json", headers)

                return self._send(scenario.manifest_status, json.dumps(scenario.manifest, indent=2).encode(), "application/json")

            def _index(self):
                lines = ["Fake update server", "",
                         "Core current: %s   Module current: %s" % (outer.args.core_current, outer.args.module_current), ""]
                if outer.github:
                    lines += ["GitHub Releases emulation. Add a GitHub channel with any owner (e.g. fake) and one of",
                              "these repositories, and point the CRM at %s/ with" % outer.public_base,
                              "    define('CUSTOM_UPDATE_GITHUB_API_BASE', '%s');" % outer.public_base,
                              "in app-config.php:", ""]
                    for name, scenario in outer.scenarios.items():
                        lines.append("  repository %s  -  %s" % (name, scenario.description))
                else:
                    lines += ["Use one of these as the channel server URL:", ""]
                    for name, scenario in outer.scenarios.items():
                        lines.append("  %s/%s  -  %s" % (outer.public_base, name, scenario.description))
                if outer.extra_help:
                    lines += ["", outer.extra_help]
                self._send(200, "\n".join(lines).encode(), "text/plain; charset=utf-8")

        return Handler


def add_common_arguments(parser, default_port):
    parser.add_argument("--host", default="0.0.0.0", help="Bind address (default 0.0.0.0)")
    parser.add_argument("--port", type=int, default=default_port, help="TCP port (default %d)" % default_port)
    parser.add_argument("--core-current", default="342", help="Core version installed in the CRM, digits only (default 342)")
    parser.add_argument("--module-current", default="0.5.0", help="custom_update version installed in the CRM (default 0.5.0)")
    parser.add_argument("--public-url", default="", help="Public base URL advertised in absolute package URLs (e.g. the https tunnel URL)")
    parser.add_argument("--tls-cert", default="", help="PEM certificate to serve HTTPS directly")
    parser.add_argument("--tls-key", default="", help="PEM private key for --tls-cert")
    parser.add_argument("--generate-cert", action="store_true", help="Generate a self-signed cert.pem/key.pem in the server folder with openssl and serve HTTPS")


def maybe_generate_cert(args, folder):
    if not args.generate_cert:
        return
    cert, key = os.path.join(folder, "cert.pem"), os.path.join(folder, "key.pem")
    if not (os.path.exists(cert) and os.path.exists(key)):
        subprocess.check_call([
            "openssl", "req", "-x509", "-newkey", "rsa:2048", "-nodes", "-days", "365",
            "-keyout", key, "-out", cert, "-subj", "/CN=localhost",
            "-addext", "subjectAltName=DNS:localhost,IP:127.0.0.1",
        ], stderr=subprocess.DEVNULL)
    args.tls_cert, args.tls_key = cert, key


def run(args, folder, name, auth=None, extra_help="", github=False):
    log_file = os.path.join(folder, "server.log")
    logging.basicConfig(
        level=logging.INFO,
        format="%(asctime)s %(levelname)s %(message)s",
        handlers=[logging.FileHandler(log_file, encoding="utf-8"), logging.StreamHandler(sys.stdout)],
    )

    maybe_generate_cert(args, folder)
    scheme = "https" if args.tls_cert else "http"
    if not args.public_url:
        args.public_url = "%s://localhost:%d" % (scheme, args.port)

    app = FakeServer(args, auth, extra_help, github)
    httpd = ThreadingHTTPServer((args.host, args.port), app.make_handler())
    httpd.daemon_threads = True

    if args.tls_cert:
        context = ssl.SSLContext(ssl.PROTOCOL_TLS_SERVER)
        context.load_cert_chain(args.tls_cert, args.tls_key or None)
        httpd.socket = context.wrap_socket(httpd.socket, server_side=True)

    logging.info("%s listening on %s://%s:%d (log file: %s)", name, scheme, args.host, args.port, log_file)
    logging.info("Public base: %s | scenarios: %s", args.public_url, ", ".join(app.scenarios))

    try:
        httpd.serve_forever()
    except KeyboardInterrupt:
        logging.info("Shutting down")
    finally:
        httpd.server_close()

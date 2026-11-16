"""Retained local evidence; metadata describes context, never unittest results."""

import atexit
from contextlib import contextmanager
from datetime import datetime
import hashlib
import json
import logging
import os
from pathlib import Path
import platform
import re
import subprocess
import sys
import tempfile


ROOT = Path(__file__).resolve().parents[2]
EXCLUDED_DIRS = {"venv", ".venv", "env", ".env", "__pycache__", ".git"}
SOURCE_SUFFIXES = {".py", ".sh", ".php", ".json", ".md", ".js", ".css", ".html", ".txt"}
_run = None


def timestamp():
    return datetime.now().astimezone().strftime("%Y-%m-%d-%H-%M-%S-%f")


def git_state(root):
    def git(*args):
        result = subprocess.run(["git", "-C", str(root), *args], capture_output=True,
                                text=True, timeout=10)
        if result.returncode:
            raise RuntimeError(result.stderr.strip() or "Git command failed")
        return result.stdout.strip()
    try:
        if Path(git("rev-parse", "--show-toplevel")).resolve() != root.resolve():
            raise RuntimeError("The input directory is not the Git repository root")
        commit = git("rev-parse", "--verify", "HEAD")
        return {"commit": commit, "short_commit": commit[:7],
                "dirty": bool(git("status", "--porcelain")), "limitation": None}
    except (FileNotFoundError, RuntimeError) as error:
        return {"commit": None, "short_commit": None, "dirty": None,
                "limitation": str(error)}


def source_file(path):
    return (not any(part in EXCLUDED_DIRS for part in path.parts)
            and (path.suffix in SOURCE_SUFFIXES or path.name == ".gitignore"))


def snapshot(root):
    state = git_state(root)
    if state["commit"]:
        result = subprocess.run(
            ["git", "-C", str(root), "ls-files", "-co", "--exclude-standard", "-z", "--",
             "server", "modules/custom_update", ".gitignore", "tests/test_server_artifacts.py"],
            check=True, capture_output=True, timeout=10,
        )
        paths = {Path(os.fsdecode(name)) for name in result.stdout.split(b"\0") if name}
        paths = {path for path in paths if source_file(path)}
    else:
        paths = set()
        for folder in ("server", "modules/custom_update"):
            for base, dirs, names in os.walk(root / folder, followlinks=False):
                dirs[:] = [name for name in dirs if name not in EXCLUDED_DIRS
                           and not (Path(base) / name).is_symlink()]
                for name in names:
                    path = (Path(base) / name).relative_to(root)
                    if source_file(path):
                        paths.add(path)
        for name in (".gitignore", "tests/test_server_artifacts.py"):
            if (root / name).is_file():
                paths.add(Path(name))
    inputs = {}
    for relative in sorted(paths):
        path = root / relative
        if path.is_symlink():
            raise RuntimeError("Symlink source input is not supported: " + str(relative))
        if not path.exists():
            continue
        digest = hashlib.sha256()
        with path.open("rb") as stream:
            for chunk in iter(lambda: stream.read(1024 * 1024), b""):
                digest.update(chunk)
        inputs[relative.as_posix()] = digest.hexdigest()
    return {"git": state, "inputs": inputs}


def new_run_directory(base, suffix):
    base = Path(base)
    base.mkdir(mode=0o700, parents=True, exist_ok=True)
    return Path(tempfile.mkdtemp(prefix=timestamp() + "-" + suffix + "-", dir=str(base)))


def tool_versions():
    versions = {"python": platform.python_version()}
    for name, args in (("php", ["php", "--version"]), ("openssl", ["openssl", "version"]),
                       ("bash", ["bash", "--version"])):
        try:
            result = subprocess.run(args, capture_output=True, text=True, timeout=10)
        except FileNotFoundError:
            versions[name] = "not available"
        else:
            versions[name] = (result.stdout or result.stderr).splitlines()[0] if (
                result.stdout or result.stderr) else "no version output"
            if result.returncode:
                versions[name] = "version probe failed: " + versions[name]
    return versions


class RunArtifacts:
    def __init__(self, root=ROOT, output_root=None):
        self.root = Path(root)
        initial = snapshot(self.root)
        self.path = new_run_directory(output_root or self.root / "tests-server",
                                      initial["git"]["short_commit"] or "no-git")
        self.metadata = {
            "id": self.path.name, "started_at": datetime.now().astimezone().isoformat(),
            "command": list(getattr(sys, "orig_argv", [sys.executable] + sys.argv)),
            "tools": tool_versions(), "initial": initial, "status": "running",
            "final_verification_eligible": False,
        }
        self._write()
        print("Server test artifacts: " + str(self.path), file=sys.stderr)
        if initial["git"]["limitation"]:
            print("Traceability limitation: " + initial["git"]["limitation"], file=sys.stderr)

    def _write(self):
        target = self.path / "metadata.json"
        temporary = self.path / "metadata.json.tmp"
        with temporary.open("w", encoding="utf-8") as stream:
            json.dump(self.metadata, stream, indent=2)
            stream.write("\n")
        temporary.chmod(0o600)
        temporary.replace(target)

    def directory(self, category, label):
        if not re.fullmatch(r"[a-zA-Z0-9_-]+", category):
            raise ValueError("Invalid artifact category")
        parent = self.path / category
        parent.mkdir(mode=0o700, exist_ok=True)
        label = re.sub(r"[^a-zA-Z0-9_-]+", "-", label).strip("-") or "case"
        return Path(tempfile.mkdtemp(prefix=label + "-", dir=str(parent)))

    def finish(self):
        if self.metadata["status"] != "running":
            return
        try:
            final = snapshot(self.root)
        except (OSError, RuntimeError, subprocess.SubprocessError) as error:
            self.metadata.update(status="incomplete", finalization_error=str(error))
            self._write()
            raise
        initial = self.metadata["initial"]
        stable = initial["inputs"] == final["inputs"]
        eligible = (stable and bool(initial["git"]["commit"])
                    and initial["git"]["commit"] == final["git"]["commit"]
                    and initial["git"]["dirty"] is False and final["git"]["dirty"] is False)
        self.metadata.update(status="complete", finished_at=datetime.now().astimezone().isoformat(),
                             final=final, inputs_stable=stable,
                             final_verification_eligible=eligible)
        self._write()
        if not stable:
            print("WARNING: source inputs changed; this run is non-conclusive.", file=sys.stderr)
        if final["git"]["limitation"] and final["git"] != initial["git"]:
            print("Traceability limitation at finalization: " + final["git"]["limitation"],
                  file=sys.stderr)
        if initial["git"]["commit"] != final["git"]["commit"]:
            print("WARNING: commit changed; this run is non-conclusive.", file=sys.stderr)


def get_run():
    global _run
    if _run is None:
        _run = RunArtifacts()
        atexit.register(_run.finish)
    return _run


def start_process(command, directory, **kwargs):
    with (directory / "stdout.log").open("xb") as stdout, (
            directory / "stderr.log").open("xb") as stderr:
        return subprocess.Popen(command, stdout=stdout, stderr=stderr, **kwargs)


def capture_process(command, directory, **kwargs):
    try:
        result = subprocess.run(command, capture_output=True, **kwargs)
    except (subprocess.TimeoutExpired, subprocess.CalledProcessError) as error:
        for name, content in (("stdout", error.stdout), ("stderr", error.stderr)):
            (directory / (name + ".log")).write_bytes(
                content.encode() if isinstance(content, str) else content or b"")
        raise
    for name, content in (("stdout", result.stdout), ("stderr", result.stderr)):
        (directory / (name + ".log")).write_bytes(
            content.encode() if isinstance(content, str) else content)
    return result


@contextmanager
def scoped_log(path):
    logger = logging.getLogger()
    level = logger.level
    handler = logging.FileHandler(str(path), encoding="utf-8")
    handler.setFormatter(logging.Formatter("%(asctime)s %(levelname)s %(message)s"))
    logger.addHandler(handler)
    logger.setLevel(min(level, logging.INFO))
    try:
        yield
    finally:
        logger.removeHandler(handler)
        handler.close()
        logger.setLevel(level)

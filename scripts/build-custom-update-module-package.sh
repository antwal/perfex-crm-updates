#!/usr/bin/env bash

set -euo pipefail

usage() {
  cat <<'USAGE'
Build a distributable custom_update module zip and register it in update-manifest.json.

Usage:
  ./scripts/build-custom-update-module-package.sh [--from-version X.X.X] [--to-version X.X.X]

Options:
  --from-version    Optional source module version for the latest module package entry.
                    If omitted and TO patch component > 0, it is inferred as previous patch.
  --to-version      Optional target module version in X.X.X format.
                    If omitted, it uses the Version header from modules/custom_update/custom_update.php.

Examples:
  ./scripts/build-custom-update-module-package.sh
  ./scripts/build-custom-update-module-package.sh --from-version 0.2.6 --to-version 0.2.7

Environment:
  MODULE_ANY_FROM   Set to 1 to omit "from_version" so one entry upgrades any older installed version.

The module release note is read from the matching version section in modules/custom_update/CHANGELOG.md.
USAGE
}

ROOT_DIR="$(cd "$(dirname "${BASH_SOURCE[0]}")/.." && pwd)"
MODULE_NAME="custom_update"
MODULE_DIR="${ROOT_DIR}/modules/${MODULE_NAME}"
MODULE_MAIN_FILE="${MODULE_DIR}/${MODULE_NAME}.php"
MODULE_MIGRATIONS_DIR="${MODULE_DIR}/migrations"
DIST_MODULES_DIR="${ROOT_DIR}/dist/modules"
MANIFEST_FILE="${ROOT_DIR}/dist/update-manifest.json"

FROM_VERSION=""
TO_VERSION=""

while [[ $# -gt 0 ]]; do
  case "$1" in
    --from-version)
      FROM_VERSION="${2:-}"
      shift 2
      ;;
    --to-version)
      TO_VERSION="${2:-}"
      shift 2
      ;;
    -h|--help)
      usage
      exit 0
      ;;
    *)
      echo "Unknown option: $1" >&2
      usage >&2
      exit 1
      ;;
  esac
done

if [[ ! -f "${MODULE_MAIN_FILE}" ]]; then
  echo "Missing module main file: ${MODULE_MAIN_FILE}" >&2
  exit 1
fi

normalize_version_to_num() {
  local value="$1"
  local digits
  digits="$(printf '%s' "${value}" | tr -cd '0-9')"
  if [[ -z "${digits}" ]]; then
    return 1
  fi
  printf '%s' "${digits}"
}

CURRENT_MODULE_VERSION="$(
  sed -nE "s/^[[:space:]]*Version:[[:space:]]*([0-9]+\\.[0-9]+\\.[0-9]+).*/\\1/p" "${MODULE_MAIN_FILE}" | head -n1
)"

if [[ -z "${CURRENT_MODULE_VERSION}" ]]; then
  echo "Unable to read module Version header from ${MODULE_MAIN_FILE}." >&2
  exit 1
fi

if [[ -z "${TO_VERSION}" ]]; then
  TO_VERSION="${CURRENT_MODULE_VERSION}"
fi

if [[ ! "${TO_VERSION}" =~ ^[0-9]+\.[0-9]+\.[0-9]+$ ]]; then
  echo "Invalid --to-version '${TO_VERSION}'. Expected X.X.X." >&2
  exit 1
fi

if [[ "${TO_VERSION}" != "${CURRENT_MODULE_VERSION}" ]]; then
  echo "Module Version header (${CURRENT_MODULE_VERSION}) and --to-version (${TO_VERSION}) do not match." >&2
  echo "Update modules/${MODULE_NAME}/${MODULE_NAME}.php first or omit --to-version." >&2
  exit 1
fi

if [[ -z "${FROM_VERSION}" ]]; then
  IFS='.' read -r v_major v_minor v_patch <<< "${TO_VERSION}"
  if (( 10#${v_patch} > 0 )); then
    FROM_VERSION="${v_major}.${v_minor}.$((10#${v_patch} - 1))"
  else
    echo "Cannot infer --from-version from ${TO_VERSION} (patch component is 0)." >&2
    echo "Please provide --from-version explicitly." >&2
    exit 1
  fi
fi

if [[ ! "${FROM_VERSION}" =~ ^[0-9]+\.[0-9]+\.[0-9]+$ ]]; then
  echo "Invalid --from-version '${FROM_VERSION}'. Expected X.X.X." >&2
  exit 1
fi

FROM_VERSION_NUM="$(normalize_version_to_num "${FROM_VERSION}")"
TO_VERSION_NUM="$(normalize_version_to_num "${TO_VERSION}")"

if (( 10#${TO_VERSION_NUM} <= 10#${FROM_VERSION_NUM} )); then
  echo "Target module version must be greater than source module version (${FROM_VERSION} -> ${TO_VERSION})." >&2
  exit 1
fi

TO_MIGRATION_NUM="$(printf '%03d' "$((10#${TO_VERSION_NUM}))")"
TO_MIGRATION_FILE="${MODULE_MIGRATIONS_DIR}/${TO_MIGRATION_NUM}_version_${TO_MIGRATION_NUM}.php"

if [[ ! -f "${TO_MIGRATION_FILE}" ]]; then
  echo "Missing module migration parity file: ${TO_MIGRATION_FILE}" >&2
  exit 1
fi

MODULE_RELEASE_NOTES="$(python3 - "${MANIFEST_FILE}" "${MODULE_DIR}/CHANGELOG.md" "${TO_VERSION}" <<'PY'
import json
import re
import sys
from pathlib import Path

manifest = Path(sys.argv[1])
if manifest.exists() and not isinstance(json.loads(manifest.read_text(encoding="utf-8")), dict):
    raise ValueError("Existing manifest must be a JSON object")

changelog = Path(sys.argv[2]).read_text(encoding="utf-8")
version = re.escape(sys.argv[3])
match = re.search(r"^## \[" + version + r"\][^\r\n]*(?:\r?\n|$)", changelog, re.MULTILINE)
if not match:
    raise ValueError(f"Missing CHANGELOG.md section for module version {sys.argv[3]}.")

section = changelog[match.end():]
next_section = re.search(r"^## \[", section, re.MULTILINE)
if next_section:
    section = section[:next_section.start()]
section = section.strip()
if not section:
    raise ValueError(f"CHANGELOG.md section for module version {sys.argv[3]} is empty.")
sys.stdout.write(section)
PY
)"

PACKAGE_BASENAME="${MODULE_NAME}-${TO_VERSION}"
PACKAGE_STAGE_DIR="${DIST_MODULES_DIR}/${PACKAGE_BASENAME}"
PACKAGE_ZIP="${DIST_MODULES_DIR}/${PACKAGE_BASENAME}.zip"
# Remote updater package: extracted at the Perfex root, so it must be rooted at modules/<name>/.
UPDATE_PACKAGE_ZIP="${DIST_MODULES_DIR}/${PACKAGE_BASENAME}-update.zip"
UPDATE_STAGE_DIR="${DIST_MODULES_DIR}/${PACKAGE_BASENAME}-update"
ASSET_NAME="$(basename "${UPDATE_PACKAGE_ZIP}")"

mkdir -p "${DIST_MODULES_DIR}"
if [[ -e "${PACKAGE_ZIP}" || -e "${PACKAGE_STAGE_DIR}" || -e "${UPDATE_PACKAGE_ZIP}" || -e "${UPDATE_STAGE_DIR}" ]]; then
  echo "Module package or staging directory already exists; refusing to overwrite version ${TO_VERSION}." >&2
  exit 1
fi
mkdir -p "${PACKAGE_STAGE_DIR}"

cp -R "${MODULE_DIR}" "${PACKAGE_STAGE_DIR}/${MODULE_NAME}"
rm -rf "${PACKAGE_STAGE_DIR}/${MODULE_NAME}/tests"
find "${PACKAGE_STAGE_DIR}" -name '.DS_Store' -delete

(
  cd "${PACKAGE_STAGE_DIR}"
  zip -rq "${PACKAGE_ZIP}" "${MODULE_NAME}"
)

mkdir -p "${UPDATE_STAGE_DIR}/modules"
cp -R "${PACKAGE_STAGE_DIR}/${MODULE_NAME}" "${UPDATE_STAGE_DIR}/modules/${MODULE_NAME}"
(
  cd "${UPDATE_STAGE_DIR}"
  zip -rq "${UPDATE_PACKAGE_ZIP}" modules
)
rm -rf "${UPDATE_STAGE_DIR}"

PACKAGE_SHA256="$(shasum -a 256 "${UPDATE_PACKAGE_ZIP}" | awk '{print $1}')"
PACKAGE_SIGNATURE=""
if [[ -n "${CUSTOM_UPDATE_SIGNING_KEY_FILE:-}" ]]; then
  PACKAGE_SIGNATURE="$(php "$(dirname "$0")/custom-update-sign.php" sign "${CUSTOM_UPDATE_SIGNING_KEY_FILE}" "${UPDATE_PACKAGE_ZIP}")"
fi

python3 - "${MANIFEST_FILE}" "${FROM_VERSION}" "${TO_VERSION}" "${ASSET_NAME}" "${PACKAGE_SHA256}" "${PACKAGE_SIGNATURE}" "${MODULE_RELEASE_NOTES}" <<'PY'
import json
import os
import sys
from pathlib import Path

manifest_path = Path(sys.argv[1])
from_version = sys.argv[2]
to_version = sys.argv[3]
asset_name = sys.argv[4]
sha256 = sys.argv[5]
signature = sys.argv[6]

if manifest_path.exists():
    data = json.loads(manifest_path.read_text(encoding="utf-8"))
    if not isinstance(data, dict):
        raise ValueError("Existing manifest must be a JSON object")
else:
    data = {}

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
    "from_version": from_version,
    "to_version": to_version,
    "asset_name": asset_name,
    "sha256": sha256,
}
if os.environ.get("MODULE_ANY_FROM") == "1":
    del entry["from_version"]
data["module_packages"] = [entry]
if signature:
    data["module_packages"][0]["signature"] = signature

data["module_latest_version"] = to_version

module_note = sys.argv[7].strip()
if module_note:
    entry["additional_data"] = module_note

manifest_path.parent.mkdir(parents=True, exist_ok=True)
manifest_path.write_text(json.dumps(data, indent=2) + "\n", encoding="utf-8")
PY

echo "Module source version: ${FROM_VERSION} (${FROM_VERSION_NUM})"
echo "Module target version: ${TO_VERSION} (${TO_VERSION_NUM})"
echo "Module zip created:    ${PACKAGE_ZIP} (install via Modules > Upload)"
echo "Updater zip created:   ${UPDATE_PACKAGE_ZIP} (referenced by the manifest)"
echo "Manifest updated:      ${MANIFEST_FILE}"

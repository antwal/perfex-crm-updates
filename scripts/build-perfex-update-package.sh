#!/usr/bin/env bash

set -euo pipefail

usage() {
  cat <<'USAGE'
Build a Perfex core update package from the local code tree.

Usage:
  ./scripts/build-perfex-update-package.sh --to-version X.X.X [--from-version X.X.X]
  ./scripts/build-perfex-update-package.sh --to-version X.X.X --patch security/<file>.patch [--base-dir DIR]

Options:
  --to-version      Required target version in X.X.X format.
  --from-version    Optional source version override in X.X.X format.
                    If omitted, the script reads the current version from:
                    perfex-crm/application/config/migration.php
  --patch           Build from a pristine Perfex tree plus this patch (git apply, run from the Perfex root).
                    The patched tree is created in a temporary folder; the source tree is not modified.
  --base-dir        Pristine Perfex tree used with --patch (default: perfex-crm-<from-version>, e.g. perfex-crm-3.4.1).
                    The source version is read from its application/config/migration.php.

Examples:
  ./scripts/build-perfex-update-package.sh --to-version 3.4.3
  ./scripts/build-perfex-update-package.sh --to-version 3.4.2 --patch security/perfex-3.4.2-core-fix.patch --base-dir perfex-crm-3.4.1
USAGE
}

ROOT_DIR="$(cd "$(dirname "${BASH_SOURCE[0]}")/.." && pwd)"
SOURCE_DIR="${ROOT_DIR}/perfex-crm"
DIST_DIR="${ROOT_DIR}/dist"
MANIFEST_FILE="${DIST_DIR}/update-manifest.json"

TO_VERSION_LABEL=""
FROM_VERSION_OVERRIDE=""
PATCH_FILE=""
BASE_DIR=""

while [[ $# -gt 0 ]]; do
  case "$1" in
    --to-version)
      TO_VERSION_LABEL="${2:-}"
      shift 2
      ;;
    --from-version)
      FROM_VERSION_OVERRIDE="${2:-}"
      shift 2
      ;;
    --patch)
      PATCH_FILE="${2:-}"
      shift 2
      ;;
    --base-dir)
      BASE_DIR="${2:-}"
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

if [[ -z "${TO_VERSION_LABEL}" ]]; then
  echo "--to-version is required." >&2
  usage >&2
  exit 1
fi

if [[ ! "${TO_VERSION_LABEL}" =~ ^[0-9]+\.[0-9]+\.[0-9]+$ ]]; then
  echo "Invalid --to-version '${TO_VERSION_LABEL}'. Expected X.X.X." >&2
  exit 1
fi

if [[ -n "${PATCH_FILE}" ]]; then
  if [[ ! -f "${PATCH_FILE}" ]]; then
    echo "Patch file not found: ${PATCH_FILE}" >&2
    exit 1
  fi
  PATCH_FILE="$(cd "$(dirname "${PATCH_FILE}")" && pwd)/$(basename "${PATCH_FILE}")"
  BASE_DIR="${BASE_DIR:-${ROOT_DIR}/perfex-crm-${FROM_VERSION_OVERRIDE:-3.4.1}}"
  if [[ ! -d "${BASE_DIR}/application" ]]; then
    echo "Base tree not found: ${BASE_DIR}" >&2
    exit 1
  fi
  PATCHED_DIR="$(mktemp -d)"
  trap 'rm -rf "${PATCHED_DIR}"' EXIT
  for rel in application/config/migration.php application/controllers/Core_controller.php application/models/Core_model.php; do
    mkdir -p "${PATCHED_DIR}/$(dirname "${rel}")"
    cp "${BASE_DIR}/${rel}" "${PATCHED_DIR}/${rel}"
  done
  (cd "${PATCHED_DIR}" && git apply "${PATCH_FILE}") || {
    echo "Patch does not apply cleanly to ${BASE_DIR}." >&2
    exit 1
  }
  SOURCE_DIR="${PATCHED_DIR}"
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

MIGRATION_CONFIG_SOURCE="${SOURCE_DIR}/application/config/migration.php"
CORE_CONTROLLER_SOURCE="${SOURCE_DIR}/application/controllers/Core_controller.php"
CORE_MODEL_SOURCE="${SOURCE_DIR}/application/models/Core_model.php"

for required_file in "${MIGRATION_CONFIG_SOURCE}" "${CORE_CONTROLLER_SOURCE}" "${CORE_MODEL_SOURCE}"; do
  if [[ ! -f "${required_file}" ]]; then
    echo "Missing required source file: ${required_file}" >&2
    exit 1
  fi
done

CURRENT_VERSION_NUM="$(
  sed -nE "s/^[[:space:]]*\\\$config\\['migration_version'\\][[:space:]]*=[[:space:]]*([0-9]+).*/\\1/p" \
    "${MIGRATION_CONFIG_SOURCE}" | head -n1
)"

CURRENT_VERSION_LABEL="$(
  sed -nE "s/^[[:space:]]*\\\$config\\['migration_version'\\][[:space:]]*=[[:space:]]*[0-9]+;[[:space:]]*\\/\\/+[[:space:]]*([0-9]+(\\.[0-9]+)+).*/\\1/p" \
    "${MIGRATION_CONFIG_SOURCE}" | head -n1
)"

if [[ -z "${CURRENT_VERSION_NUM}" ]]; then
  echo "Unable to read current Perfex migration version from ${MIGRATION_CONFIG_SOURCE}." >&2
  exit 1
fi

if [[ -n "${FROM_VERSION_OVERRIDE}" ]]; then
  if [[ ! "${FROM_VERSION_OVERRIDE}" =~ ^[0-9]+\.[0-9]+\.[0-9]+$ ]]; then
    echo "Invalid --from-version '${FROM_VERSION_OVERRIDE}'. Expected X.X.X." >&2
    exit 1
  fi
  FROM_VERSION_LABEL="${FROM_VERSION_OVERRIDE}"
  FROM_VERSION_NUM="$(normalize_version_to_num "${FROM_VERSION_OVERRIDE}")"
else
  if [[ -z "${CURRENT_VERSION_LABEL}" ]]; then
    echo "Cannot infer current dotted version label from ${MIGRATION_CONFIG_SOURCE} comment." >&2
    echo "Use --from-version X.X.X to provide it explicitly." >&2
    exit 1
  fi
  FROM_VERSION_LABEL="${CURRENT_VERSION_LABEL}"
  FROM_VERSION_NUM="${CURRENT_VERSION_NUM}"
fi

TO_VERSION_NUM="$(normalize_version_to_num "${TO_VERSION_LABEL}")"

if (( 10#${TO_VERSION_NUM} <= 10#${FROM_VERSION_NUM} )); then
  echo "Target version must be greater than source version (${FROM_VERSION_LABEL} -> ${TO_VERSION_LABEL})." >&2
  exit 1
fi

PACKAGE_BASENAME="perfex-crm-update-from-${FROM_VERSION_LABEL}-to-${TO_VERSION_LABEL}"
PACKAGE_DIR="${DIST_DIR}/${PACKAGE_BASENAME}"
PACKAGE_ZIP="${DIST_DIR}/${PACKAGE_BASENAME}.zip"
TARGET_MIGRATION_NAME="${TO_VERSION_NUM}_version_${TO_VERSION_NUM}.php"
TARGET_MIGRATION_SOURCE="${SOURCE_DIR}/application/migrations/${TARGET_MIGRATION_NAME}"
TARGET_MIGRATION_PATH="${PACKAGE_DIR}/application/migrations/${TARGET_MIGRATION_NAME}"

mkdir -p "${PACKAGE_DIR}"
rm -f "${PACKAGE_ZIP}"
find "${PACKAGE_DIR}" -mindepth 1 -delete

mkdir -p \
  "${PACKAGE_DIR}/application/controllers" \
  "${PACKAGE_DIR}/application/models" \
  "${PACKAGE_DIR}/application/config" \
  "${PACKAGE_DIR}/application/migrations"

cp "${CORE_CONTROLLER_SOURCE}" "${PACKAGE_DIR}/application/controllers/Core_controller.php"
cp "${CORE_MODEL_SOURCE}" "${PACKAGE_DIR}/application/models/Core_model.php"
cp "${MIGRATION_CONFIG_SOURCE}" "${PACKAGE_DIR}/application/config/migration.php"

LC_ALL=C perl -0pi -e "s/^\\s*\\\$config\\['migration_version'\\]\\s*=.*$/\\\$config['migration_version'] = ${TO_VERSION_NUM}; \\/\\/ ${TO_VERSION_LABEL}/m" \
  "${PACKAGE_DIR}/application/config/migration.php"

if [[ -f "${TARGET_MIGRATION_SOURCE}" ]]; then
  cp "${TARGET_MIGRATION_SOURCE}" "${TARGET_MIGRATION_PATH}"
else
  cat > "${TARGET_MIGRATION_PATH}" <<PHP
<?php

defined('BASEPATH') or exit('No direct script access allowed');

class Migration_Version_${TO_VERSION_NUM} extends CI_Migration
{
    public function up(): void
    {
        // No database changes required for ${TO_VERSION_LABEL}.
    }
}
PHP
fi

python3 - "${MANIFEST_FILE}" "${FROM_VERSION_NUM}" "${TO_VERSION_NUM}" "${PACKAGE_BASENAME}.zip" "${ROOT_DIR}/scripts/manifest-notes.json" <<'PY'
import json
import sys
from pathlib import Path

manifest_path = Path(sys.argv[1])
from_version = int(sys.argv[2])
to_version = int(sys.argv[3])
asset_name = sys.argv[4]

if manifest_path.exists():
    try:
        data = json.loads(manifest_path.read_text(encoding="utf-8"))
        if not isinstance(data, dict):
            data = {}
    except Exception:
        data = {}
else:
    data = {}

data["packages"] = [{
    "from_version": from_version,
    "to_version": to_version,
    "asset_name": asset_name,
}]

data["latest_version"] = to_version

notes = {}
try:
    notes = json.loads(Path(sys.argv[5]).read_text(encoding="utf-8"))
except Exception:
    pass

if isinstance(notes.get("additional_data"), str) and notes["additional_data"].strip():
    data["additional_data"] = notes["additional_data"].strip()
elif "additional_data" not in data:
    data["additional_data"] = "Core update release package."

manifest_path.parent.mkdir(parents=True, exist_ok=True)
manifest_path.write_text(json.dumps(data, indent=2) + "\n", encoding="utf-8")
PY

(
  cd "${PACKAGE_DIR}"
  zip -rq "${PACKAGE_ZIP}" .
)

echo "Source version:  ${FROM_VERSION_LABEL} (${FROM_VERSION_NUM})"
echo "Target version:  ${TO_VERSION_LABEL} (${TO_VERSION_NUM})"
echo "Package folder:  ${PACKAGE_DIR}"
echo "Package zip:     ${PACKAGE_ZIP}"
echo "Manifest file:   ${MANIFEST_FILE}"

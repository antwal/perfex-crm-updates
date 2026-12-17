#!/usr/bin/env bash

set -euo pipefail

usage() {
  cat <<'USAGE'
Build the distributable zips of a module and register its package in dist/update-manifest.json.

Usage:
  ./scripts/build-custom-update-module-package.sh [--module NAME] [--from-version X.Y.Z] [--to-version X.Y.Z]

Options:
  --module          Module folder under modules/ (default: custom_update).
  --from-version    Optional source module version for the latest module package entry.
                    If omitted, it is read from modules/<module>/release.json when present,
                    otherwise inferred as the previous patch when the TO patch component is > 0.
  --to-version      Optional target module version in X.Y.Z format.
                    If omitted, it uses the Version header from modules/<module>/<module>.php.

Examples:
  ./scripts/build-custom-update-module-package.sh
  ./scripts/build-custom-update-module-package.sh --from-version 0.8.9 --to-version 0.9.0
  ./scripts/build-custom-update-module-package.sh --module sysinfo

Environment:
  MODULE_ANY_FROM   Set to 1 to omit "from_version" so one entry upgrades any older installed version.

The release descriptor modules/<module>/release.json (module, to_version, from_version or any_from,
optional requires) is validated when present and never packaged.
The module release note is read from the matching version section in modules/<module>/CHANGELOG.md.
USAGE
}

ROOT_DIR="$(cd "$(dirname "${BASH_SOURCE[0]}")/.." && pwd)"
MODULE_NAME="custom_update"
DIST_MODULES_DIR="${ROOT_DIR}/dist/modules"
MANIFEST_FILE="${ROOT_DIR}/dist/update-manifest.json"

FROM_VERSION=""
TO_VERSION=""

while [[ $# -gt 0 ]]; do
  case "$1" in
    --module)
      MODULE_NAME="${2:-}"
      shift 2
      ;;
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

if [[ ! "${MODULE_NAME}" =~ ^[A-Za-z0-9_-]{1,100}$ ]]; then
  echo "Invalid --module '${MODULE_NAME}'." >&2
  exit 1
fi

MODULE_DIR="${ROOT_DIR}/modules/${MODULE_NAME}"
MODULE_MAIN_FILE="${MODULE_DIR}/${MODULE_NAME}.php"
MODULE_MIGRATIONS_DIR="${MODULE_DIR}/migrations"
RELEASE_DESCRIPTOR="${MODULE_DIR}/release.json"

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
  sed -nE "s/^[[:space:]]*Version:[[:space:]]*([0-9]\\.[0-9]\\.[0-9])[[:space:]]*$/\\1/p" "${MODULE_MAIN_FILE}" | head -n1
)"

if [[ -z "${CURRENT_MODULE_VERSION}" ]]; then
  echo "Unable to read module Version header from ${MODULE_MAIN_FILE}." >&2
  exit 1
fi

if [[ -z "${TO_VERSION}" ]]; then
  TO_VERSION="${CURRENT_MODULE_VERSION}"
fi

if [[ ! "${TO_VERSION}" =~ ^[0-9]\.[0-9]\.[0-9]$ ]]; then
  echo "Invalid --to-version '${TO_VERSION}'. Expected X.Y.Z with one digit per component." >&2
  exit 1
fi

if [[ "${TO_VERSION}" != "${CURRENT_MODULE_VERSION}" ]]; then
  echo "Module Version header (${CURRENT_MODULE_VERSION}) and --to-version (${TO_VERSION}) do not match." >&2
  echo "Update modules/${MODULE_NAME}/${MODULE_NAME}.php first or omit --to-version." >&2
  exit 1
fi

if [[ -f "${RELEASE_DESCRIPTOR}" ]]; then
  DESCRIPTOR_FROM="$(
    python3 "${ROOT_DIR}/scripts/lib/module_package_manifest.py" descriptor \
      --descriptor "${RELEASE_DESCRIPTOR}" --module "${MODULE_NAME}" --to-version "${TO_VERSION}"
  )"
  if [[ "${DESCRIPTOR_FROM}" == "any" ]]; then
    export MODULE_ANY_FROM=1
    # The manifest omits from_version; 0.0.0 only satisfies the ordering check below.
    FROM_VERSION="${FROM_VERSION:-0.0.0}"
  elif [[ -z "${FROM_VERSION}" ]]; then
    FROM_VERSION="${DESCRIPTOR_FROM}"
  elif [[ "${FROM_VERSION}" != "${DESCRIPTOR_FROM}" ]]; then
    echo "--from-version ${FROM_VERSION} differs from ${RELEASE_DESCRIPTOR} (${DESCRIPTOR_FROM})." >&2
    exit 1
  fi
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

if [[ ! "${FROM_VERSION}" =~ ^[0-9]\.[0-9]\.[0-9]$ ]]; then
  echo "Invalid --from-version '${FROM_VERSION}'. Expected X.Y.Z with one digit per component." >&2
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

MODULE_RELEASE_NOTES="$(
  python3 "${ROOT_DIR}/scripts/lib/module_package_manifest.py" release-notes \
    --manifest "${MANIFEST_FILE}" \
    --changelog "${MODULE_DIR}/CHANGELOG.md" \
    --version "${TO_VERSION}"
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
rm -f "${PACKAGE_STAGE_DIR}/${MODULE_NAME}/release.json"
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

# Both archives must ship the module only: no release descriptor, tests or macOS metadata.
for archive in "${PACKAGE_ZIP}" "${UPDATE_PACKAGE_ZIP}"; do
  if unzip -Z1 "${archive}" | grep -E "(^|/)${MODULE_NAME}/(release\.json$|tests/)|(^|/)\.DS_Store$" >/dev/null; then
    echo "Forbidden file found in ${archive}; removing the archives." >&2
    rm -f "${PACKAGE_ZIP}" "${UPDATE_PACKAGE_ZIP}"
    exit 1
  fi
done

PACKAGE_SHA256="$(shasum -a 256 "${UPDATE_PACKAGE_ZIP}" | awk '{print $1}')"
PACKAGE_SIGNATURE=""
if [[ -n "${CUSTOM_UPDATE_SIGNING_KEY_FILE:-}" ]]; then
  PACKAGE_SIGNATURE="$(php "$(dirname "$0")/custom-update-sign.php" sign "${CUSTOM_UPDATE_SIGNING_KEY_FILE}" "${UPDATE_PACKAGE_ZIP}")"
fi

printf '%s' "${MODULE_RELEASE_NOTES}" |
  python3 "${ROOT_DIR}/scripts/lib/module_package_manifest.py" update-manifest \
    --manifest "${MANIFEST_FILE}" \
    --module "${MODULE_NAME}" \
    --descriptor "${RELEASE_DESCRIPTOR}" \
    --from-version "${FROM_VERSION}" \
    --to-version "${TO_VERSION}" \
    --asset-name "${ASSET_NAME}" \
    --sha256 "${PACKAGE_SHA256}" \
    --signature "${PACKAGE_SIGNATURE}"

echo "Module source version: ${FROM_VERSION} (${FROM_VERSION_NUM})"
echo "Module target version: ${TO_VERSION} (${TO_VERSION_NUM})"
echo "Module zip created:    ${PACKAGE_ZIP} (install via Modules > Upload)"
echo "Updater zip created:   ${UPDATE_PACKAGE_ZIP} (referenced by the manifest)"
echo "Manifest updated:      ${MANIFEST_FILE}"

#!/usr/bin/env bash

set -euo pipefail

usage() {
  cat <<'USAGE'
Test and build the release assets of the module version named by a tag.

Usage:
  ./scripts/build-module-release.sh --tag <module>-vX.Y.Z --output DIR --notes FILE [--skip-tests]

The tag must match the module Version header and modules/<module>/release.json. The script runs
./scripts/run-module-tests.sh, builds the packages in a clean copy of the committed tree, and
writes exactly <module>-X.Y.Z.zip, <module>-X.Y.Z-update.zip and update-manifest.json to DIR,
which must not exist yet. FILE receives the CHANGELOG section used as release notes.

Environment:
  MODULE_SIGNING_KEY   Optional base64 Ed25519 secret key; when set, the update package is signed.
USAGE
}

ROOT_DIR="$(cd "$(dirname "${BASH_SOURCE[0]}")/.." && pwd)"
TAG=""
OUTPUT_DIR=""
NOTES_FILE=""
RUN_TESTS=1

while [[ $# -gt 0 ]]; do
  case "$1" in
    --tag)
      TAG="${2:-}"
      shift 2
      ;;
    --output)
      OUTPUT_DIR="${2:-}"
      shift 2
      ;;
    --notes)
      NOTES_FILE="${2:-}"
      shift 2
      ;;
    --skip-tests)
      RUN_TESTS=0
      shift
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

if [[ -z "${TAG}" || -z "${OUTPUT_DIR}" || -z "${NOTES_FILE}" ]]; then
  usage >&2
  exit 1
fi
if [[ -e "${OUTPUT_DIR}" ]]; then
  echo "Output directory already exists: ${OUTPUT_DIR}" >&2
  exit 1
fi

if [[ -n "$(git -C "${ROOT_DIR}" status --porcelain --untracked-files=no)" ]]; then
  echo "Tracked files differ from HEAD; commit or discard the changes before building a release." >&2
  exit 1
fi

TAG_INFO="$(python3 "${ROOT_DIR}/scripts/lib/module_package_manifest.py" release-tag --tag "${TAG}" --root "${ROOT_DIR}")"
MODULE_NAME="$(sed -n 's/^module=//p' <<< "${TAG_INFO}")"
VERSION="$(sed -n 's/^version=//p' <<< "${TAG_INFO}")"
echo "Release: ${MODULE_NAME} ${VERSION}"

if [[ "${RUN_TESTS}" == "1" ]]; then
  "${ROOT_DIR}/scripts/run-module-tests.sh" --module "${MODULE_NAME}"
fi

WORK_DIR="$(mktemp -d)"
cleanup() {
  rm -rf "${WORK_DIR}"
}
trap cleanup EXIT

# Build from the committed tree only, so local files or an existing dist/ never reach the release.
git -C "${ROOT_DIR}" archive --format=tar HEAD | tar -x -C "${WORK_DIR}"
mkdir -p "${WORK_DIR}/dist"

if [[ -n "${MODULE_SIGNING_KEY:-}" ]]; then
  KEY_FILE="${WORK_DIR}/signing.key"
  (umask 077 && printf '%s\n' "${MODULE_SIGNING_KEY}" > "${KEY_FILE}")
  export CUSTOM_UPDATE_SIGNING_KEY_FILE="${KEY_FILE}"
  echo "Signing the update package."
else
  unset CUSTOM_UPDATE_SIGNING_KEY_FILE
  echo "No MODULE_SIGNING_KEY: the update package is not signed."
fi

"${WORK_DIR}/scripts/build-custom-update-module-package.sh" --module "${MODULE_NAME}" --to-version "${VERSION}"
rm -f "${WORK_DIR}/signing.key"

mkdir -p "${OUTPUT_DIR}" "$(dirname "${NOTES_FILE}")"
cp "${WORK_DIR}/dist/modules/${MODULE_NAME}-${VERSION}.zip" \
  "${WORK_DIR}/dist/modules/${MODULE_NAME}-${VERSION}-update.zip" \
  "${WORK_DIR}/dist/update-manifest.json" \
  "${OUTPUT_DIR}/"

python3 "${ROOT_DIR}/scripts/lib/module_package_manifest.py" release-notes \
  --manifest "${OUTPUT_DIR}/update-manifest.json" \
  --changelog "${ROOT_DIR}/modules/${MODULE_NAME}/CHANGELOG.md" \
  --version "${VERSION}" > "${NOTES_FILE}"

python3 "${ROOT_DIR}/scripts/lib/release_assets.py" --verify-release "${OUTPUT_DIR}" \
  --module "${MODULE_NAME}" --version "${VERSION}"
echo "Release assets verified in ${OUTPUT_DIR}"

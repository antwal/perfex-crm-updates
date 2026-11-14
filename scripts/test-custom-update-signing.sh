#!/usr/bin/env bash

set -euo pipefail

usage() {
  cat <<'USAGE'
Build and verify a signed custom_update package in an isolated test workspace.

Usage:
  ./scripts/test-custom-update-signing.sh [--signs-dir PATH]

The default artifact directory is dist/signs. A reusable test key pair, signed
package, and test manifest are stored there; the release manifest and packages
are not modified.
USAGE
}

ROOT_DIR="$(cd "$(dirname "${BASH_SOURCE[0]}")/.." && pwd)"
SIGNS_DIR="${ROOT_DIR}/dist/signs"

while [[ $# -gt 0 ]]; do
  case "$1" in
    --signs-dir)
      SIGNS_DIR="${2:-}"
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

if [[ -z "${SIGNS_DIR}" ]]; then
  echo "--signs-dir requires a path." >&2
  exit 1
fi

if [[ "${SIGNS_DIR}" != /* ]]; then
  SIGNS_DIR="${ROOT_DIR}/${SIGNS_DIR}"
fi

if ! php -r 'exit(extension_loaded("sodium") ? 0 : 1);'; then
  echo "The PHP sodium extension is required for the signing integration test." >&2
  exit 1
fi

mkdir -p "${SIGNS_DIR}"
SECRET_KEY_FILE="${SIGNS_DIR}/custom_update-test.key"
PUBLIC_KEY_FILE="${SIGNS_DIR}/custom_update-test.pub"

if [[ -f "${SECRET_KEY_FILE}" && ! -L "${SECRET_KEY_FILE}" \
  && -f "${PUBLIC_KEY_FILE}" && ! -L "${PUBLIC_KEY_FILE}" ]]; then
  echo "Reusing the existing test signing key pair."
elif [[ ! -e "${SECRET_KEY_FILE}" && ! -L "${SECRET_KEY_FILE}" && ! -e "${PUBLIC_KEY_FILE}" && ! -L "${PUBLIC_KEY_FILE}" ]]; then
  php "${ROOT_DIR}/scripts/custom-update-sign.php" keygen "${SECRET_KEY_FILE}" > "${PUBLIC_KEY_FILE}"
  chmod 600 "${PUBLIC_KEY_FILE}"
  echo "Generated a reusable test signing key pair."
else
  echo "The test signing key pair is incomplete; refusing to overwrite either key." >&2
  exit 1
fi

php -r '
$secret = base64_decode(trim((string) @file_get_contents($argv[1])), true);
$public = base64_decode(trim((string) @file_get_contents($argv[2])), true);
if ($secret === false || strlen($secret) !== SODIUM_CRYPTO_SIGN_SECRETKEYBYTES
    || $public === false || strlen($public) !== SODIUM_CRYPTO_SIGN_PUBLICKEYBYTES
    || !hash_equals($public, sodium_crypto_sign_publickey_from_secretkey($secret))) {
    fwrite(STDERR, "The test signing key pair is invalid or does not match.\n");
    exit(1);
}
' "${SECRET_KEY_FILE}" "${PUBLIC_KEY_FILE}"

MODULE_VERSION="$(sed -nE 's/^[[:space:]]*Version:[[:space:]]*([0-9]+\.[0-9]+\.[0-9]+).*/\1/p' \
  "${ROOT_DIR}/modules/custom_update/custom_update.php" | head -n1)"
if [[ -z "${MODULE_VERSION}" ]]; then
  echo "Unable to read the custom_update module version." >&2
  exit 1
fi
FROM_VERSION="$(sed -nE 's/^## \[([0-9]+\.[0-9]+\.[0-9]+)\].*/\1/p' \
  "${ROOT_DIR}/modules/custom_update/CHANGELOG.md" | sed -n '2p')"
if [[ -z "${FROM_VERSION}" ]]; then
  echo "Unable to read the previous custom_update version from CHANGELOG.md." >&2
  exit 1
fi

TEMP_ROOT="$(mktemp -d "${TMPDIR:-/tmp}/custom-update-signing.XXXXXX")"
trap 'rm -rf "${TEMP_ROOT}"' EXIT
mkdir -p "${TEMP_ROOT}/scripts/lib" "${TEMP_ROOT}/modules"
cp "${ROOT_DIR}/scripts/build-custom-update-module-package.sh" "${TEMP_ROOT}/scripts/"
cp "${ROOT_DIR}/scripts/custom-update-sign.php" "${TEMP_ROOT}/scripts/"
cp "${ROOT_DIR}/scripts/lib/module_package_manifest.py" "${TEMP_ROOT}/scripts/lib/"
cp -R "${ROOT_DIR}/modules/custom_update" "${TEMP_ROOT}/modules/custom_update"

CUSTOM_UPDATE_SIGNING_KEY_FILE="${SECRET_KEY_FILE}" \
  "${TEMP_ROOT}/scripts/build-custom-update-module-package.sh" \
  --from-version "${FROM_VERSION}" --to-version "${MODULE_VERSION}"

PACKAGE_NAME="custom_update-${MODULE_VERSION}-update.zip"
cp "${TEMP_ROOT}/dist/modules/${PACKAGE_NAME}" "${SIGNS_DIR}/${PACKAGE_NAME}"
cp "${TEMP_ROOT}/dist/update-manifest.json" "${SIGNS_DIR}/update-manifest.json"

php "${ROOT_DIR}/modules/custom_update/tests/integrity_test.php" --signs-dir "${SIGNS_DIR}"

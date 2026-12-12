#!/usr/bin/env bash

set -euo pipefail

usage() {
  cat <<'USAGE'
Upload release assets referenced by dist/update-manifest.json to GitHub Releases.

Usage:
  ./scripts/upload-github-release-assets.sh [--only all|core|module] [--module-only-manifest] <owner/repo> <tag>

Options:
  --module-only-manifest  Upload update-manifest.json with the module keys only
                          (requires --only module). custom_update 0.8.9 and later
                          ignore core keys; this also hides core offers from 0.8.8.

Example:
  ./scripts/upload-github-release-assets.sh antwal/perfex-crm-updates v3.4.2
  ./scripts/upload-github-release-assets.sh --only module --module-only-manifest antwal/perfex-crm-updates v0.8.9
USAGE
}

ONLY_SCOPE="all"
MODULE_ONLY_MANIFEST=0

while [[ $# -gt 0 ]]; do
  case "$1" in
    --only)
      ONLY_SCOPE="${2:-}"
      shift 2
      ;;
    --module-only-manifest)
      MODULE_ONLY_MANIFEST=1
      shift
      ;;
    -h|--help)
      usage
      exit 0
      ;;
    *)
      break
      ;;
  esac
done

if [[ "${ONLY_SCOPE}" != "all" && "${ONLY_SCOPE}" != "core" && "${ONLY_SCOPE}" != "module" ]]; then
  echo "Invalid --only value '${ONLY_SCOPE}'. Expected one of: all, core, module." >&2
  exit 1
fi

if [[ "${MODULE_ONLY_MANIFEST}" == "1" && "${ONLY_SCOPE}" != "module" ]]; then
  echo "--module-only-manifest requires --only module." >&2
  exit 1
fi

REPO="${1:-}"
TAG="${2:-}"

if [[ -z "${REPO}" || -z "${TAG}" ]]; then
  usage >&2
  exit 1
fi

ROOT_DIR="$(cd "$(dirname "${BASH_SOURCE[0]}")/.." && pwd)"
DIST_DIR="${ROOT_DIR}/dist"
MANIFEST_ASSET="${DIST_DIR}/update-manifest.json"

if [[ ! -f "${MANIFEST_ASSET}" ]]; then
  echo "Manifest not found: ${MANIFEST_ASSET}" >&2
  exit 1
fi

ASSET_LINES="$(
  python3 "${ROOT_DIR}/scripts/lib/release_assets.py" \
    --manifest "${MANIFEST_ASSET}" \
    --scope "${ONLY_SCOPE}"
)"
MANIFEST_ASSET_NAMES=()
while IFS= read -r line; do
  [[ -n "${line}" ]] && MANIFEST_ASSET_NAMES+=("${line}")
done <<< "${ASSET_LINES}"

UPLOAD_MANIFEST="${MANIFEST_ASSET}"

if [[ "${MODULE_ONLY_MANIFEST}" == "1" ]]; then
  MANIFEST_TMP_DIR="$(mktemp -d)"
  trap 'rm -rf "${MANIFEST_TMP_DIR}"' EXIT
  UPLOAD_MANIFEST="${MANIFEST_TMP_DIR}/update-manifest.json"
  python3 "${ROOT_DIR}/scripts/lib/release_assets.py" \
    --manifest "${MANIFEST_ASSET}" \
    --write-module-manifest "${UPLOAD_MANIFEST}"
fi

ASSETS_TO_UPLOAD=("${UPLOAD_MANIFEST}")

for asset_name in "${MANIFEST_ASSET_NAMES[@]}"; do
  asset_path=""

  if [[ -f "${DIST_DIR}/${asset_name}" ]]; then
    asset_path="${DIST_DIR}/${asset_name}"
  else
    asset_path="$(find "${DIST_DIR}" -maxdepth 3 -type f -name "${asset_name}" | head -n1)"
  fi

  if [[ -z "${asset_path}" ]]; then
    echo "Asset referenced in manifest not found locally: ${asset_name}" >&2
    exit 1
  fi

  ASSETS_TO_UPLOAD+=("${asset_path}")

  # Also publish the first-install package (custom_update-X.zip) next to the updater package (custom_update-X-update.zip).
  if [[ "${asset_name}" == *-update.zip && ( "${ONLY_SCOPE}" == "all" || "${ONLY_SCOPE}" == "module" ) ]]; then
    install_name="${asset_name%-update.zip}.zip"
    install_path="$(dirname "${asset_path}")/${install_name}"

    if [[ "${install_name}" == custom_update-* && -f "${install_path}" ]]; then
      ASSETS_TO_UPLOAD+=("${install_path}")
    fi
  fi
done

RELEASE_TITLE="Perfex CRM ${TAG}"
if [[ "${ONLY_SCOPE}" == "module" ]]; then
  RELEASE_TITLE="Custom Update Channel ${TAG}"
fi

if ! gh release view "${TAG}" --repo "${REPO}" >/dev/null 2>&1; then
  gh release create "${TAG}" \
    --repo "${REPO}" \
    --title "${RELEASE_TITLE}" \
    --notes "Automated release assets upload." \
    --latest
fi

gh release upload "${TAG}" \
  "${ASSETS_TO_UPLOAD[@]}" \
  --repo "${REPO}" \
  --clobber

echo "Uploaded assets to ${REPO} release ${TAG}:"
for asset in "${ASSETS_TO_UPLOAD[@]}"; do
  echo "- ${asset}"
done

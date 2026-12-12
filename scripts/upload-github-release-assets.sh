#!/usr/bin/env bash

set -euo pipefail

usage() {
  cat <<'USAGE'
Upload module release assets to GitHub Releases.

Usage:
  ./scripts/upload-github-release-assets.sh <owner/repo> <tag>

Example:
  ./scripts/upload-github-release-assets.sh antwal/perfex-crm-updates v0.8.9
USAGE
}

if [[ "${1:-}" == "-h" || "${1:-}" == "--help" ]]; then
  usage
  exit 0
fi

REPO="${1:-}"
TAG="${2:-}"

if [[ $# != 2 || -z "${REPO}" || -z "${TAG}" || "${REPO}" == -* || "${TAG}" == -* ]]; then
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

MANIFEST_TMP_DIR="$(mktemp -d)"
UPLOAD_MANIFEST="${MANIFEST_TMP_DIR}/update-manifest.json"
trap 'rm -f "$UPLOAD_MANIFEST"; rmdir "$MANIFEST_TMP_DIR"' EXIT
python3 "${ROOT_DIR}/scripts/lib/release_assets.py" \
  --manifest "${MANIFEST_ASSET}" \
  --write-module-manifest "${UPLOAD_MANIFEST}"
ASSET_LINES="$(
  python3 "${ROOT_DIR}/scripts/lib/release_assets.py" --manifest "${UPLOAD_MANIFEST}"
)"

ASSETS_TO_UPLOAD=("${UPLOAD_MANIFEST}")

if [[ -L "${DIST_DIR}/modules" ]]; then
  echo "Module asset directory must not be a symbolic link." >&2
  exit 1
fi

while IFS= read -r asset_name; do
  asset_path="${DIST_DIR}/modules/${asset_name}"
  if [[ ! -f "${asset_path}" || -L "${asset_path}" ]]; then
    echo "Asset referenced in manifest not found locally: ${asset_name}" >&2
    exit 1
  fi

  ASSETS_TO_UPLOAD+=("${asset_path}")

  # Also publish the first-install package (custom_update-X.zip) next to the updater package (custom_update-X-update.zip).
  if [[ "${asset_name}" == *-update.zip ]]; then
    install_name="${asset_name%-update.zip}.zip"
    install_path="$(dirname "${asset_path}")/${install_name}"

    if [[ "${install_name}" == custom_update-* && -f "${install_path}" && ! -L "${install_path}" ]]; then
      ASSETS_TO_UPLOAD+=("${install_path}")
    fi
  fi
done <<< "${ASSET_LINES}"

RELEASE_TITLE="Custom Update Channel ${TAG}"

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

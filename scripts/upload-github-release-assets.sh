#!/usr/bin/env bash

set -euo pipefail

usage() {
  cat <<'USAGE'
Upload release assets referenced by dist/update-manifest.json to GitHub Releases.

Usage:
  ./scripts/upload-github-release-assets.sh [--only all|core|module] <owner/repo> <tag>

Example:
  ./scripts/upload-github-release-assets.sh antwal/perfex-crm-updates v3.4.2
  ./scripts/upload-github-release-assets.sh --only module antwal/perfex-crm-updates v0.2.8
USAGE
}

ONLY_SCOPE="all"

while [[ $# -gt 0 ]]; do
  case "$1" in
    --only)
      ONLY_SCOPE="${2:-}"
      shift 2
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

ASSETS_TO_UPLOAD=("${MANIFEST_ASSET}")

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

if ! gh release view "${TAG}" --repo "${REPO}" >/dev/null 2>&1; then
  gh release create "${TAG}" \
    --repo "${REPO}" \
    --title "Perfex CRM ${TAG}" \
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

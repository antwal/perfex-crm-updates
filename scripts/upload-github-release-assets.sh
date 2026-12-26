#!/usr/bin/env bash

set -euo pipefail

usage() {
  cat <<'USAGE'
Upload module release assets to a new GitHub release.

Usage:
  ./scripts/upload-github-release-assets.sh <owner/repo> <tag>

Example:
  ./scripts/upload-github-release-assets.sh antwal/perfex-crm-updates custom_update-vX.Y.Z

The tag must not have a release or draft yet: nothing already published is overwritten.
The release is created as a draft, the assets are uploaded to it and it is published as the latest
release only when every upload succeeded; a failed upload leaves the draft on GitHub for inspection
(publish or delete it by hand before running the script again).
The release is titled "<module> X.Y.Z" for a <module>-vX.Y.Z tag, otherwise with the tag itself.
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
if [[ ! "${REPO}" =~ ^[A-Za-z0-9_.-]+/[A-Za-z0-9_.-]+$ || ! "${TAG}" =~ ^[A-Za-z0-9._-]+$ ]]; then
  echo "Invalid repository '${REPO}' or tag '${TAG}'." >&2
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

  # Also publish the first-install package (<module>-X.zip) next to the updater package (<module>-X-update.zip).
  if [[ "${asset_name}" == *-update.zip ]]; then
    install_name="${asset_name%-update.zip}.zip"
    install_path="$(dirname "${asset_path}")/${install_name}"

    if [[ -f "${install_path}" && ! -L "${install_path}" ]]; then
      ASSETS_TO_UPLOAD+=("${install_path}")
    fi
  fi
done <<< "${ASSET_LINES}"

# Same title convention as scripts/publish-module-release.sh and the release workflow.
if [[ "${TAG}" =~ ^([A-Za-z0-9_-]{1,100})-v([0-9]\.[0-9]\.[0-9])$ ]]; then
  RELEASE_TITLE="${BASH_REMATCH[1]} ${BASH_REMATCH[2]}"
else
  RELEASE_TITLE="${TAG}"
fi

# Never overwrite a release: a published or draft release for the tag stops the upload.
EXISTING="$(gh api --paginate "repos/${REPO}/releases?per_page=100" \
  --jq ".[] | select(.tag_name == \"${TAG}\") | .id")"
if [[ -n "${EXISTING}" ]]; then
  echo "A release for ${TAG} already exists in ${REPO} (id ${EXISTING//$'\n'/, }); nothing is uploaded or overwritten." >&2
  echo "Delete that release on GitHub or use a new tag, then run the script again." >&2
  exit 1
fi

# Draft first, publish last, like scripts/publish-module-release.sh: a failed upload leaves the
# draft for inspection and the next run stops on the existing-release check above.
RELEASE_ID=""
on_error() {
  if [[ -n "${RELEASE_ID}" ]]; then
    echo "Draft release ${RELEASE_ID} for ${TAG} is left in place for inspection; publish or delete it by hand before running the script again." >&2
  fi
}
trap on_error ERR

RELEASE_ID="$(gh api -X POST "repos/${REPO}/releases" \
  -f tag_name="${TAG}" \
  -f name="${RELEASE_TITLE}" \
  -f body="Automated release assets upload." \
  -F draft=true \
  -F prerelease=false \
  --jq .id)"
if [[ ! "${RELEASE_ID}" =~ ^[0-9]+$ ]]; then
  echo "Unexpected release id '${RELEASE_ID}'." >&2
  exit 1
fi
echo "Draft release ${RELEASE_ID} created for ${TAG}."

for asset_path in "${ASSETS_TO_UPLOAD[@]}"; do
  asset_name="$(basename "${asset_path}")"
  gh api -X POST "https://uploads.github.com/repos/${REPO}/releases/${RELEASE_ID}/assets?name=${asset_name}" \
    -H "Content-Type: application/octet-stream" \
    --input "${asset_path}" --jq .name >/dev/null
  echo "Uploaded ${asset_name}"
done

RELEASE_URL="$(gh api -X PATCH "repos/${REPO}/releases/${RELEASE_ID}" -F draft=false -f make_latest=true --jq .html_url)"
echo "Published ${REPO} release ${TAG} (${RELEASE_URL}) with:"
for asset in "${ASSETS_TO_UPLOAD[@]}"; do
  echo "- ${asset}"
done

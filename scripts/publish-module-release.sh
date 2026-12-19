#!/usr/bin/env bash

set -euo pipefail

usage() {
  cat <<'USAGE'
Publish verified module release assets as a GitHub release, without overwriting anything.

Usage:
  ./scripts/publish-module-release.sh --repo OWNER/REPO --tag <module>-vX.Y.Z --assets DIR --notes FILE

Steps:
  1. Stop if a release (published or draft) already exists for the tag.
  2. Create a draft release for the existing tag and upload the assets in DIR.
  3. Download the assets from the draft and compare them byte by byte with DIR.
  4. Publish the draft as the latest release.
A failure after step 2 leaves the draft in place for inspection; it is never reused automatically.

Requires the GitHub CLI (gh) authenticated with contents: write (GH_TOKEN in Actions).
USAGE
}

ROOT_DIR="$(cd "$(dirname "${BASH_SOURCE[0]}")/.." && pwd)"
REPO=""
TAG=""
ASSETS_DIR=""
NOTES_FILE=""

while [[ $# -gt 0 ]]; do
  case "$1" in
    --repo)
      REPO="${2:-}"
      shift 2
      ;;
    --tag)
      TAG="${2:-}"
      shift 2
      ;;
    --assets)
      ASSETS_DIR="${2:-}"
      shift 2
      ;;
    --notes)
      NOTES_FILE="${2:-}"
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

if [[ -z "${REPO}" || -z "${TAG}" || -z "${ASSETS_DIR}" || -z "${NOTES_FILE}" ]]; then
  usage >&2
  exit 1
fi
if [[ ! "${REPO}" =~ ^[A-Za-z0-9_.-]+/[A-Za-z0-9_.-]+$ ]]; then
  echo "Invalid repository '${REPO}'." >&2
  exit 1
fi
if [[ ! "${TAG}" =~ ^([A-Za-z0-9_-]{1,100})-v([0-9]\.[0-9]\.[0-9])$ ]]; then
  echo "Invalid tag '${TAG}'." >&2
  exit 1
fi
MODULE_NAME="${BASH_REMATCH[1]}"
VERSION="${BASH_REMATCH[2]}"

if [[ ! -f "${NOTES_FILE}" ]]; then
  echo "Missing release notes file: ${NOTES_FILE}" >&2
  exit 1
fi

verify_assets() {
  python3 "${ROOT_DIR}/scripts/lib/release_assets.py" --verify-release "$1" \
    --module "${MODULE_NAME}" --version "${VERSION}"
}

ASSETS=()
while IFS= read -r name; do
  ASSETS+=("${name}")
done < <(verify_assets "${ASSETS_DIR}")

EXISTING="$(gh api --paginate "repos/${REPO}/releases?per_page=100" \
  --jq ".[] | select(.tag_name == \"${TAG}\") | .id")"
if [[ -n "${EXISTING}" ]]; then
  echo "A release for ${TAG} already exists (id ${EXISTING//$'\n'/, }); nothing is overwritten." >&2
  echo "Inspect it on GitHub: publish or delete the draft manually before running the release again." >&2
  exit 1
fi

if ! gh api "repos/${REPO}/git/ref/tags/${TAG}" --jq .ref >/dev/null; then
  echo "Tag ${TAG} does not exist in ${REPO}." >&2
  exit 1
fi

RELEASE_ID="$(gh api -X POST "repos/${REPO}/releases" \
  -f tag_name="${TAG}" \
  -f name="${MODULE_NAME} ${VERSION}" \
  -F body=@"${NOTES_FILE}" \
  -F draft=true \
  -F prerelease=false \
  --jq .id)"
if [[ ! "${RELEASE_ID}" =~ ^[0-9]+$ ]]; then
  echo "Unexpected release id '${RELEASE_ID}'." >&2
  exit 1
fi
echo "Draft release ${RELEASE_ID} created for ${TAG}."

for name in "${ASSETS[@]}"; do
  gh api -X POST "https://uploads.github.com/repos/${REPO}/releases/${RELEASE_ID}/assets?name=${name}" \
    -H "Content-Type: application/octet-stream" \
    --input "${ASSETS_DIR}/${name}" --jq .name >/dev/null
  echo "Uploaded ${name}"
done

CHECK_DIR="$(mktemp -d)"
trap 'rm -rf "${CHECK_DIR}"' EXIT

while IFS=$'\t' read -r asset_id asset_name; do
  [[ "${asset_id}" =~ ^[0-9]+$ ]] || { echo "Unexpected asset id '${asset_id}'." >&2; exit 1; }
  case "${asset_name}" in
    */*|.*|"") echo "Unexpected asset name '${asset_name}'." >&2; exit 1 ;;
  esac
  gh api "repos/${REPO}/releases/assets/${asset_id}" -H "Accept: application/octet-stream" > "${CHECK_DIR}/${asset_name}"
done < <(gh api --paginate "repos/${REPO}/releases/${RELEASE_ID}/assets?per_page=100" --jq '.[] | [.id, .name] | @tsv')

for name in "${ASSETS[@]}"; do
  if ! cmp -s "${ASSETS_DIR}/${name}" "${CHECK_DIR}/${name}"; then
    echo "Draft asset ${name} differs from the verified build; the draft is left unpublished." >&2
    exit 1
  fi
done
verify_assets "${CHECK_DIR}" >/dev/null
echo "Draft assets match the verified build."

gh api -X PATCH "repos/${REPO}/releases/${RELEASE_ID}" -F draft=false -f make_latest=true --jq .html_url
echo "Published ${MODULE_NAME} ${VERSION}."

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

When the manifest entry has a "url" (the build ran with R2_PUBLIC_BASE_URL set), the update ZIP
is first uploaded to Cloudflare R2 under <base folder>/<module>/<asset> without replacing a different existing
object, downloaded again from its public URL and compared; it is then not attached to the release,
so channels download it from R2.

Requires the GitHub CLI (gh) authenticated with contents: write (GH_TOKEN in Actions).
Cloudflare R2 also requires the AWS CLI and R2_ACCOUNT_ID, R2_BUCKET, R2_PUBLIC_BASE_URL,
AWS_ACCESS_KEY_ID and AWS_SECRET_ACCESS_KEY (an R2 API token with Object Read & Write).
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
PACKAGE_URL="$(python3 "${ROOT_DIR}/scripts/lib/release_assets.py" --package-url "${ASSETS_DIR}")"
UPDATE_ASSET="${MODULE_NAME}-${VERSION}-update.zip"
if [[ -n "${PACKAGE_URL}" ]]; then
  for name in R2_ACCOUNT_ID R2_BUCKET R2_PUBLIC_BASE_URL AWS_ACCESS_KEY_ID AWS_SECRET_ACCESS_KEY; do
    if [[ -z "$(printenv "${name}" || true)" ]]; then
      echo "R2_PUBLIC_BASE_URL enables Cloudflare R2 but ${name} is not set; nothing is published." >&2
      exit 1
    fi
  done
  if [[ ! "${R2_ACCOUNT_ID}" =~ ^[A-Za-z0-9]+$ || ! "${R2_BUCKET}" =~ ^[a-z0-9][a-z0-9-]{1,62}$ ]]; then
    echo "Invalid R2_ACCOUNT_ID or R2_BUCKET." >&2
    exit 1
  fi
  # The object key is the URL path below the bucket host, including any folder of the base URL.
  R2_BASE="${R2_PUBLIC_BASE_URL%/}"
  R2_BASE_PATH=""
  R2_BASE_REST="${R2_BASE#https://}"
  if [[ "${R2_BASE_REST}" == */* ]]; then
    R2_BASE_PATH="${R2_BASE_REST#*/}/"
  fi
  R2_KEY="${R2_BASE_PATH}${MODULE_NAME}/${UPDATE_ASSET}"
  if [[ "${PACKAGE_URL}" != "${R2_BASE}/${MODULE_NAME}/${UPDATE_ASSET}" ]]; then
    echo "The manifest package url ${PACKAGE_URL} does not match R2_PUBLIC_BASE_URL." >&2
    exit 1
  fi
  # The update ZIP is served by R2: a release asset with the same name would take precedence.
  RELEASE_ASSETS=()
  for name in "${ASSETS[@]}"; do
    [[ "${name}" == "${UPDATE_ASSET}" ]] || RELEASE_ASSETS+=("${name}")
  done
else
  RELEASE_ASSETS=("${ASSETS[@]}")
fi

if [[ -n "${EXISTING}" ]]; then
  echo "A release for ${TAG} already exists (id ${EXISTING//$'\n'/, }); nothing is overwritten." >&2
  echo "Inspect it on GitHub: publish or delete the draft manually before running the release again." >&2
  exit 1
fi

if ! gh api "repos/${REPO}/git/ref/tags/${TAG}" --jq .ref >/dev/null; then
  echo "Tag ${TAG} does not exist in ${REPO}." >&2
  exit 1
fi

CHECK_DIR="$(mktemp -d)"
trap 'rm -rf "${CHECK_DIR}"' EXIT

if [[ -n "${PACKAGE_URL}" ]]; then
  r2() {
    AWS_DEFAULT_REGION=auto \
      AWS_REQUEST_CHECKSUM_CALCULATION=when_required \
      AWS_RESPONSE_CHECKSUM_VALIDATION=when_required \
      aws s3api "$@" --endpoint-url "https://${R2_ACCOUNT_ID}.r2.cloudflarestorage.com" --bucket "${R2_BUCKET}"
  }
  if r2 head-object --key "${R2_KEY}" >/dev/null 2>&1; then
    r2 get-object --key "${R2_KEY}" "${CHECK_DIR}/r2-existing.zip" >/dev/null
    if ! cmp -s "${ASSETS_DIR}/${UPDATE_ASSET}" "${CHECK_DIR}/r2-existing.zip"; then
      echo "R2 already holds a different ${R2_KEY}; nothing is overwritten." >&2
      exit 1
    fi
    echo "R2 already holds the same ${R2_KEY}."
  else
    r2 put-object --key "${R2_KEY}" --body "${ASSETS_DIR}/${UPDATE_ASSET}" \
      --content-type application/zip >/dev/null
    echo "Uploaded ${R2_KEY} to R2."
  fi
  # Download through the public URL that channels use, retrying while it becomes available.
  for attempt in 1 2 3 4 5; do
    if curl -fsSL --proto '=https' -o "${CHECK_DIR}/r2-public.zip" "${PACKAGE_URL}" \
      && cmp -s "${ASSETS_DIR}/${UPDATE_ASSET}" "${CHECK_DIR}/r2-public.zip"; then
      break
    fi
    if [[ "${attempt}" == "5" ]]; then
      echo "The package at ${PACKAGE_URL} is missing or differs from the verified build." >&2
      exit 1
    fi
    sleep $((attempt * 5))
  done
  echo "The R2 package matches the verified build."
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

for name in "${RELEASE_ASSETS[@]}"; do
  gh api -X POST "https://uploads.github.com/repos/${REPO}/releases/${RELEASE_ID}/assets?name=${name}" \
    -H "Content-Type: application/octet-stream" \
    --input "${ASSETS_DIR}/${name}" --jq .name >/dev/null
  echo "Uploaded ${name}"
done

DRAFT_DIR="${CHECK_DIR}/draft"
mkdir "${DRAFT_DIR}"
while IFS=$'\t' read -r asset_id asset_name; do
  [[ "${asset_id}" =~ ^[0-9]+$ ]] || { echo "Unexpected asset id '${asset_id}'." >&2; exit 1; }
  case "${asset_name}" in
    */*|.*|"") echo "Unexpected asset name '${asset_name}'." >&2; exit 1 ;;
  esac
  gh api "repos/${REPO}/releases/assets/${asset_id}" -H "Accept: application/octet-stream" > "${DRAFT_DIR}/${asset_name}"
done < <(gh api --paginate "repos/${REPO}/releases/${RELEASE_ID}/assets?per_page=100" --jq '.[] | [.id, .name] | @tsv')

for name in "${RELEASE_ASSETS[@]}"; do
  if ! cmp -s "${ASSETS_DIR}/${name}" "${DRAFT_DIR}/${name}"; then
    echo "Draft asset ${name} differs from the verified build; the draft is left unpublished." >&2
    exit 1
  fi
done
if [[ -n "${PACKAGE_URL}" ]]; then
  if [[ -e "${DRAFT_DIR}/${UPDATE_ASSET}" ]]; then
    echo "The draft must not contain ${UPDATE_ASSET} when the package is stored in R2." >&2
    exit 1
  fi
  cp "${CHECK_DIR}/r2-public.zip" "${DRAFT_DIR}/${UPDATE_ASSET}"
fi
verify_assets "${DRAFT_DIR}" >/dev/null
echo "Draft assets match the verified build."

gh api -X PATCH "repos/${REPO}/releases/${RELEASE_ID}" -F draft=false -f make_latest=true --jq .html_url
echo "Published ${MODULE_NAME} ${VERSION}."

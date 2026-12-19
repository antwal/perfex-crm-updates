#!/usr/bin/env bash

set -euo pipefail

usage() {
  cat <<'USAGE'
Run the regression tests used before a module release.

Usage:
  ./scripts/run-module-tests.sh [--module NAME]

Runs modules/<module>/tests/run.php and every modules/<module>/tests/*_test.php when present,
then the Python tests under tests/ and server/tests/. Stops at the first failing suite.
USAGE
}

ROOT_DIR="$(cd "$(dirname "${BASH_SOURCE[0]}")/.." && pwd)"
MODULE_NAME="custom_update"

while [[ $# -gt 0 ]]; do
  case "$1" in
    --module)
      MODULE_NAME="${2:-}"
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

if [[ ! "${MODULE_NAME}" =~ ^[A-Za-z0-9_-]{1,100}$ || ! -d "${ROOT_DIR}/modules/${MODULE_NAME}" ]]; then
  echo "Unknown module '${MODULE_NAME}'." >&2
  exit 1
fi

TESTS_DIR="${ROOT_DIR}/modules/${MODULE_NAME}/tests"
if [[ -d "${TESTS_DIR}" ]]; then
  shopt -s nullglob
  for test_file in "${TESTS_DIR}/run.php" "${TESTS_DIR}"/*_test.php; do
    [[ -f "${test_file}" ]] || continue
    echo "==> php ${test_file#"${ROOT_DIR}/"}"
    output="$(php "${test_file}" 2>&1)" || {
      printf '%s\n' "${output}"
      echo "FAILED: ${test_file#"${ROOT_DIR}/"}" >&2
      exit 1
    }
    printf '%s\n' "${output}" | tail -n 1
  done
  shopt -u nullglob
else
  echo "No module tests in modules/${MODULE_NAME}/tests."
fi

for suite in tests server/tests; do
  if [[ -d "${ROOT_DIR}/${suite}" ]]; then
    echo "==> python3 -m unittest discover -s ${suite}"
    (cd "${ROOT_DIR}" && python3 -m unittest discover -s "${suite}")
  fi
done

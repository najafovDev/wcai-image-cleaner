#!/usr/bin/env bash
set -euo pipefail

ROOT_DIR=$(pwd)
DIST_DIR="${ROOT_DIR}/dist"
PLUGIN_DIR="wcai-image-cleaner"
ZIP_NAME="wcai-image-cleaner-${GITHUB_REF_NAME:-dev}.zip"

mkdir -p "${DIST_DIR}"

# Create a clean copy excluding dev files using .distignore
TMP_DIR=$(mktemp -d)
rsync -a "${PLUGIN_DIR}/" "${TMP_DIR}/${PLUGIN_DIR}/"   --exclude-from=".distignore" || true

cd "${TMP_DIR}"
zip -r "${ZIP_NAME}" "${PLUGIN_DIR}" >/dev/null
mv "${ZIP_NAME}" "${DIST_DIR}/"

echo "Built ${DIST_DIR}/${ZIP_NAME}"

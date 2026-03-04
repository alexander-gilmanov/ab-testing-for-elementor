#!/usr/bin/env bash
set -euo pipefail

# Build script for A/B Testing for Elementor
# Creates a production-only zip suitable for upload to WordPress.

# Folder name inside wp-content/plugins (must match plugin slug)
PLUGIN_SLUG="ab-testing-for-elementor"

ROOT_DIR="$(cd "$(dirname "${BASH_SOURCE[0]}")" && pwd)"
BUILD_DIR="$ROOT_DIR/build"
DIST_DIR="$BUILD_DIR/$PLUGIN_SLUG"

echo "Building plugin from: $ROOT_DIR"

# 1. Clean build directory
rm -rf "$DIST_DIR"
mkdir -p "$DIST_DIR"

echo "Copying production files into $DIST_DIR ..."

# 2. Copy source into build/$PLUGIN_SLUG (excluding obvious dev-only assets)
rsync -av "$ROOT_DIR"/ "$DIST_DIR"/ \
  --delete \
  --exclude 'build*' \
  --exclude '.git*' \
  --exclude '.DS_Store' \
  --exclude '.idea' \
  --exclude '.vscode' \
  --exclude '.cursor' \
  --exclude 'node_modules' \
  --exclude 'tests' \
  --exclude 'e2e' \
  --exclude 'docs' \
  --exclude 'bin' \
  --exclude 'ANALYSIS.md' \
  --exclude 'SCAFFOLD.md' \
  --exclude 'TESTING.md' \
  --exclude 'composer.lock' \
  --exclude 'phpunit.xml*' \
  --exclude 'package*.json' \
  --exclude 'playwright.*' \
  --exclude '*.log' \
  --exclude '*.sh' 

# 3. Install production Composer dependencies into build (no dev tools/tests)
# Only if composer.json is present. If not, assume vendor/ is already bundled.
if [[ -f "$DIST_DIR/composer.json" ]]; then
  if command -v composer >/dev/null 2>&1; then
    echo "Installing Composer dependencies (no-dev) in $DIST_DIR ..."
    ( cd "$DIST_DIR" && composer install --no-dev --optimize-autoloader --no-interaction --no-progress )
  else
    echo "Error: composer not found in PATH. Please install Composer or run 'composer install --no-dev' manually before building." >&2
    exit 1
  fi
else
  echo "No composer.json in $DIST_DIR; skipping composer install and reusing existing vendor/ directory."
fi

# 4. Sanity check: main plugin file must exist
if [[ ! -f "$DIST_DIR/ab-testing-for-elementor.php" ]]; then
  echo "Error: main plugin file ab-testing-for-elementor.php not found in build directory" >&2
  exit 1
fi

# 6. Create zip
cd "$BUILD_DIR"
ZIP_NAME="ab-testing-for-elementor.zip"
rm -f "$ZIP_NAME"

echo "Creating zip: $ZIP_NAME ..."
zip -r "$ZIP_NAME" "$PLUGIN_SLUG" >/dev/null

echo "Done. Output:"
echo "  $BUILD_DIR/$ZIP_NAME"


#!/usr/bin/env bash
# Builds build/hostin-shop.zip – the package to upload in WordPress (Plugins → Add New → Upload).
set -euo pipefail
ROOT="$(cd "$(dirname "$0")/.." && pwd)"
STAGE="$ROOT/build/stage/hostin-shop"

rm -rf "$ROOT/build"
mkdir -p "$STAGE"

cp -R "$ROOT/hostin-shop.php" "$ROOT/includes" "$ROOT/templates" "$ROOT/assets" "$ROOT/composer.json" "$ROOT/README.md" "$STAGE/"
[ -f "$ROOT/composer.lock" ] && cp "$ROOT/composer.lock" "$STAGE/"

composer install --working-dir="$STAGE" --no-dev --prefer-dist --optimize-autoloader --no-interaction --quiet
rm -f "$STAGE/composer.json" "$STAGE/composer.lock"

# Keep the package small: drop VCS metadata, tests, docs and examples of dependencies.
find "$STAGE/vendor" -type d \( -name .git -o -name .github -o -name tests -o -name docs -o -name examples \) -prune -exec rm -rf {} +
find "$STAGE/vendor" -type f \( -name '*.md' -o -name 'phpunit.xml*' -o -name '.gitignore' -o -name '.gitattributes' \) -delete

(cd "$ROOT/build/stage" && zip -rq "$ROOT/build/hostin-shop.zip" hostin-shop)
rm -rf "$ROOT/build/stage"
echo "Built $ROOT/build/hostin-shop.zip"

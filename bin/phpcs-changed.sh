#!/usr/bin/env bash
# Run PHPCS only on PHP files changed against a base branch.
# Usage: bin/phpcs-changed.sh [base-ref]   (default: origin/release/v1.7.0)
set -euo pipefail
BASE="${1:-origin/release/v1.7.0}"
PHPCS="${PHPCS:-phpcs}"
FILES=$(git diff --name-only --diff-filter=ACMR "$BASE"...HEAD -- '*.php' | grep -v '^package/lib/' || true)
if [ -z "$FILES" ]; then
	echo "No changed PHP files."
	exit 0
fi
echo "$FILES" | xargs "$PHPCS" --standard=phpcs.xml.dist --warning-severity=0

#!/usr/bin/env bash
# Print the calendar directory for a source checkout. Installed releases already include it.
set -euo pipefail
cd -P "$(dirname "$0")/.."
catalog=$(php -r 'require "app/Services/FrontendAssets.php"; echo (new App\Services\FrontendAssets(getcwd()))->holidayCalendarDirectory();')
if [[ ! -f "$catalog/manifest.json" ]]; then
    if [[ "$catalog" != "$PWD/storage/app/holidays" ]]; then
        echo "The installed release is missing its holiday catalog at $catalog." >&2
        exit 1
    fi

    mkdir -p storage/app
    stage=$(mktemp -d storage/app/.holiday-build.XXXXXXXX)
    trap 'rm -rf -- "$stage"' EXIT
    python3 -m venv "$stage/venv" >&2
    python="$stage/venv/bin/python"
    "$python" .github/scripts/holidays/resolve.py "$stage/requirements.txt" >&2
    "$python" -m pip --isolated install --index-url https://pypi.org/simple --only-binary=:all: --require-hashes -r "$stage/requirements.txt" >&2
    "$python" .github/scripts/holidays/generate.py --year "$(date -u +%Y)" --output "$stage/catalog" >&2
    # Publish a complete catalog even when two local builds start together.
    mv -T "$stage/catalog" "$catalog" || test -f "$catalog/manifest.json"
fi
printf '%s\n' "$catalog"

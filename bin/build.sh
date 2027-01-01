#!/bin/bash
# Build dist/loopdues.zip and dist/update.json from the committed files: bin/build.sh [commit or tag]
set -euo pipefail
cd "$(dirname "$0")/.."
ref=${1:-HEAD}
show() { git show "$ref:$1"; }
version=$(show loopdues.php | sed -n 's/^ \* Version: *//p')
constant=$(show loopdues.php | sed -n "s/^define('LOOPDUES_VERSION', '\(.*\)');/\1/p")
stable=$(show readme.txt | sed -n 's/^Stable tag: *//p')
if [ "$version" != "$constant" ] || [ "$version" != "$stable" ]; then
    echo "Versions differ: header $version, LOOPDUES_VERSION $constant, readme.txt $stable" >&2; exit 1
fi
show CHANGELOG.md | grep -qF "## [$version]" || { echo "CHANGELOG.md has no entry for $version" >&2; exit 1; }
if [[ $ref == v* ]] && [ "$ref" != "v$version" ]; then echo "Tag $ref, but the plugin says $version" >&2; exit 1; fi

mkdir -p dist
git archive --format=zip --prefix=loopdues/ -o dist/loopdues.zip "$ref"
printf '{"version":"%s","requires":"%s","requires_php":"%s","tested":"%s"}\n' "$version" \
    "$(show loopdues.php | sed -n 's/^ \* Requires at least: *//p')" "$(show loopdues.php | sed -n 's/^ \* Requires PHP: *//p')" \
    "$(show readme.txt | sed -n 's/^Tested up to: *//p')" > dist/update.json
show CHANGELOG.md | awk -v v="## [$version]" 'index($0, "## [") == 1 { on = index($0, v) == 1; next } on' > dist/notes.md
echo "Built loopdues.zip $version"

#!/bin/bash
# Test the plugin on a throwaway WordPress with Elementor and Beaver Builder. Tests the working copy, zipped and
# installed like a release. EXTRA_PLUGINS="/dir/one /dir/two" also activates a site's own plugins.
set -euo pipefail
here=$(cd "$(dirname "$0")/.." && pwd)
port=${PORT:-8099}
cache=${WP_TEST_CACHE:-${XDG_CACHE_HOME:-$HOME/.cache}/loopdues-wp-tests}
tmp=$(mktemp -d)
server=
trap '[ -z "$server" ] || kill "$server" 2>/dev/null || true; rm -rf "$tmp"' EXIT
mkdir -p "$cache"

get() { # name url: kept for a day
    if [ -z "$(find "$cache/$1" -mmin -1440 2>/dev/null)" ]; then curl -fsSL --retry 3 -o "$cache/$1.part" "$2" && mv "$cache/$1.part" "$cache/$1"; fi
}
get wordpress.zip https://wordpress.org/latest.zip
for p in elementor beaver-builder-lite-version sqlite-database-integration; do get "$p.zip" "https://downloads.wordpress.org/plugin/$p.latest-stable.zip"; done
get wp-cli.phar https://raw.githubusercontent.com/wp-cli/builds/gh-pages/phar/wp-cli.phar
get wp-cli.sha512 https://raw.githubusercontent.com/wp-cli/builds/gh-pages/phar/wp-cli.phar.sha512
echo "$(cat "$cache/wp-cli.sha512")  $cache/wp-cli.phar" | sha512sum -c --quiet

site=$tmp/wordpress plugins=$tmp/wordpress/wp-content/plugins
unzip -q "$cache/wordpress.zip" -d "$tmp"
for p in elementor beaver-builder-lite-version sqlite-database-integration; do unzip -q "$cache/$p.zip" -d "$plugins"; done
sed "s#{SQLITE_IMPLEMENTATION_FOLDER_PATH}#$plugins/sqlite-database-integration#; s#{SQLITE_PLUGIN}#sqlite-database-integration/load.php#" \
    "$plugins/sqlite-database-integration/db.copy" > "$site/wp-content/db.php"

mkdir "$plugins/loopdues"
(cd "$here" && cp -r assets includes ./*.php README.md CHANGELOG.md readme.txt "$plugins/loopdues/")
mkdir "$site/wp-content/mu-plugins" && cp "$here/tests/no-network.php" "$site/wp-content/mu-plugins/"
# A pretend newer release, for the update test.
mkdir -p "$tmp/next" && cp -r "$plugins/loopdues" "$tmp/next/"
sed -i.bak -E "s/^( \* Version: +).*/\19.9.9/; s/'LOOPDUES_VERSION', '[^']*'/'LOOPDUES_VERSION', '9.9.9'/" "$tmp/next/loopdues/loopdues.php"
(cd "$tmp/next" && php -r '$z = new ZipArchive; $z->open($argv[1], ZipArchive::CREATE); foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator("loopdues", FilesystemIterator::SKIP_DOTS)) as $f) { $z->addFile((string) $f); } $z->close();' "$site/next-release.zip")

wp() { php -d memory_limit=512M "$cache/wp-cli.phar" --allow-root --path="$site" "$@"; }
wp config create --dbname=x --dbuser=x --dbpass=x --skip-check --quiet
wp config set DISABLE_WP_CRON true --raw --quiet
wp config set WP_DEBUG true --raw --quiet
wp config set WP_DEBUG_DISPLAY false --raw --quiet
wp config set WP_DEBUG_LOG "$tmp/debug.log" --quiet
wp core install --url="http://127.0.0.1:$port" --title=Test --admin_user=admin --admin_password=test-only --admin_email=admin@example.test --skip-email --quiet
extra=()
for dir in ${EXTRA_PLUGINS:-}; do cp -r "$dir" "$plugins/"; extra+=("$(basename "$dir")"); done
wp plugin activate elementor beaver-builder-lite-version loopdues ${extra[@]+"${extra[@]}"} --quiet
echo "WordPress $(wp core version), PHP $(php -r 'echo PHP_VERSION;'), Elementor $(wp plugin get elementor --field=version), Beaver Builder $(wp plugin get beaver-builder-lite-version --field=version)"

wp eval-file "$here/tests/seed.php"
(cd "$site" && exec php -d memory_limit=256M -S "127.0.0.1:$port" >"$tmp/server.log" 2>&1) & server=$!
for _ in $(seq 50); do curl -s -o /dev/null "http://127.0.0.1:$port/wp-login.php" && break; sleep 0.2; done
wp eval-file "$here/tests/integration.php"
php "$here/tests/http.php" "http://127.0.0.1:$port"

wp eval 'delete_site_transient("update_plugins"); wp_update_plugins();' 2>/dev/null
wp plugin update loopdues --quiet
[ "$(wp plugin get loopdues --field=version)" = 9.9.9 ] && wp plugin is-active loopdues && [ ! -e "$plugins/loopdues-1" ] || { echo "FAILED: update from a release"; exit 1; }
echo "ok   installs a newer release from the Plugins page"
if grep -E "PHP (Warning|Notice|Deprecated|Fatal error|Parse error).*plugins/loopdues/" "$tmp/debug.log" 2>/dev/null; then echo "FAILED: PHP messages from the plugin"; exit 1; fi
echo "All passed."

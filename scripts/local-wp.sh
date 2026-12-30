#!/usr/bin/env bash
# Run WP-CLI against the Local (localwp.com) site "WordPress Lisäosat"
# (wordpress-lisosat.local) using Local's own PHP and MySQL binaries. Usage: scripts/local-wp.sh plugin list
#
# The PHP build is read from the site's own php.ini, so the script keeps
# working when Local updates PHP. The site must be running in Local.
set -euo pipefail
SITE_ID="VPJvnsixZ"
SITE_ROOT="$HOME/Wordpress/wordpress-lisaosat/app/public"
LOCAL="$HOME/Library/Application Support/Local"
RUN="$LOCAL/run/$SITE_ID"
SERVICES="$LOCAL/lightning-services"

if [ ! -S "$RUN/mysql/mysqld.sock" ]; then
	echo "The WordPress Lisäosat site is not running. Start it in Local and try again." >&2
	exit 1
fi

# For example php-8.4.27+0: the build the site's php.ini loads its extensions from.
php_build="$(grep -oE 'lightning-services/php-[0-9][^/]*' "$RUN/conf/php/php.ini" | head -1 | cut -d/ -f2 || true)"
php_bin="$SERVICES/$php_build/bin/darwin-arm64/bin"
if [ -z "$php_build" ] || [ ! -x "$php_bin/php" ]; then
	echo "Could not find the site's PHP build '$php_build' under $SERVICES." >&2
	exit 1
fi

# Any MySQL client will do for "wp db" commands: take the newest one Local has.
mysql_bin="$(find "$SERVICES" -maxdepth 4 -type d -path '*/mysql-*/bin/darwin-arm64/bin' | sort -V | tail -1)"

export MYSQL_HOME="$RUN/conf/mysql"
# PHP finds the database through php.ini; the mysql client behind "wp db" needs the socket named.
export MYSQL_UNIX_PORT="$RUN/mysql/mysqld.sock"
export PHPRC="$RUN/conf/php"
export WP_CLI_CONFIG_PATH="/Applications/Local.app/Contents/Resources/extraResources/bin/wp-cli/config.yaml"
export WP_CLI_DISABLE_AUTO_CHECK_UPDATE=1
export PATH="$php_bin:${mysql_bin:+$mysql_bin:}/Applications/Local.app/Contents/Resources/extraResources/bin/wp-cli/posix:$PATH"
cd "$SITE_ROOT"
exec wp "$@"

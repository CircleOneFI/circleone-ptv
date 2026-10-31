#!/usr/bin/env bash
# Run WP-CLI against the Local (localwp.com) site "PTV" at ptv.local using
# Local's own PHP and MySQL binaries. Usage: scripts/local-wp.sh plugin list
set -euo pipefail
SITE_ID="VPCnbiMYr"
LOCAL="$HOME/Library/Application Support/Local"
export MYSQL_HOME="$LOCAL/run/$SITE_ID/conf/mysql"
export PHPRC="$LOCAL/run/$SITE_ID/conf/php"
export WP_CLI_CONFIG_PATH="/Applications/Local.app/Contents/Resources/extraResources/bin/wp-cli/config.yaml"
export WP_CLI_DISABLE_AUTO_CHECK_UPDATE=1
export PATH="$LOCAL/lightning-services/mysql-8.4.0+2/bin/darwin-arm64/bin:$PATH"
export PATH="$LOCAL/lightning-services/php-8.4.18+1/bin/darwin-arm64/bin:$PATH"
export PATH="/Applications/Local.app/Contents/Resources/extraResources/bin/wp-cli/posix:$PATH"
cd "$HOME/Wordpress/ptv/app/public"
exec wp "$@"

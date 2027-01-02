#!/bin/bash
#
# Runs tests against a real, throwaway WordPress, then deletes it.
#
#   tests/bin/site.sh integration         data layer, REST and uninstall
#   tests/bin/site.sh e2e [options]       Playwright; options are passed on
#   tests/bin/site.sh with PLUGIN         with another plugin: sfwd-lms, lifterlms,
#                                         tutor, learnpress or pressprimer-quiz;
#                                         ALSO names one more to turn on
#   tests/bin/site.sh theme NAME          the player in a WordPress theme
#   tests/bin/site.sh up | sync | down    keep one site running while you work
#
# Settings come from the environment, or from tests/tmp/env (not in git):
#
#   PHP          PHP binary (php)
#   WP_CLI       wp-cli phar or script (found on the PATH)
#   WP_CORE      WordPress folder to copy; downloaded when empty
#   PLUGINS      folder to copy the other plugin from
#   THEMES       folder to copy the theme from
#   DB_HOST      host, host:port or localhost:/path/to/socket (127.0.0.1)
#   DB_USER, DB_PASSWORD   (root, root)
#   SITE         name of the site, so that several can run at once
#   PORT         port of the web server (8899)
#   ZIP          release zip to test instead of this folder (full path)
#
set -euo pipefail

ROOT="$(cd "$(dirname "$0")/../.." && pwd)"
[ -f "$ROOT/tests/tmp/env" ] && . "$ROOT/tests/tmp/env"

COMMAND="${1:-}"
[ $# -gt 0 ] && shift
SLUG=pressprimer-flashcards
PHP="${PHP:-php}"
WP_CLI="${WP_CLI:-$(command -v wp || true)}"
SITE="${SITE:-$([ "$COMMAND" = integration ] && echo integration || echo e2e)}"
export PORT="${PORT:-8899}"
DB_HOST="${DB_HOST:-127.0.0.1}"
DB_USER="${DB_USER:-root}"
DB_PASSWORD="${DB_PASSWORD-root}"

case "$SITE" in *[!a-z0-9_]*) echo "SITE: use a-z, 0-9 and _ only."; exit 1;; esac

DB="pressprimer_flashcards_t_$SITE"
BASE="${TMPDIR:-/tmp}"
DIR="${BASE%/}/pressprimer-flashcards-tests/$SITE"
export PRESSPRIMER_FLASHCARDS_SEED="$DIR/seed.json"

wp() { "$PHP" -d memory_limit=1G -d error_reporting=0 "$WP_CLI" --path="$DIR/www" "$@"; }

sql() {
	DB_HOST="$DB_HOST" DB_USER="$DB_USER" DB_PASSWORD="$DB_PASSWORD" "$PHP" -r '
		mysqli_report( MYSQLI_REPORT_OFF );
		list( $host, $rest ) = explode( ":", getenv( "DB_HOST" ) . ":", 2 );
		$rest   = rtrim( $rest, ":" );
		$socket = "/" === substr( $rest, 0, 1 ) ? $rest : null;
		$db     = new mysqli( $host, getenv( "DB_USER" ), getenv( "DB_PASSWORD" ), "", $socket ? 0 : (int) $rest, $socket );
		$db->connect_error && exit( fwrite( STDERR, $db->connect_error . "\n" ) );
		$result = $db->query( $argv[1] );
		$result || exit( fwrite( STDERR, $db->error . "\n" ) );
		if ( $result instanceof mysqli_result ) { foreach ( $result as $row ) { echo implode( " ", $row ), "\n"; } }
	' "$1"
}

sync() {
	if [ -n "${ZIP:-}" ]; then
		rm -rf "$DIR/www/wp-content/plugins/$SLUG"
		unzip -q "$ZIP" -d "$DIR/www/wp-content/plugins/"
	else
		rsync -a --delete --exclude-from="$ROOT/.distignore" "$ROOT/" "$DIR/www/wp-content/plugins/$SLUG/"
	fi
}

up() {
	[ -f "$WP_CLI" ] || { echo "WP-CLI not found. Install it, or set WP_CLI to its phar file."; exit 1; }
	[ -e "$DIR" ] && { echo "$DIR exists. Run: SITE=$SITE tests/bin/site.sh down"; exit 1; }
	mkdir -p "$DIR/www/wp-content/plugins" "$DIR/www/wp-content/mu-plugins" "$DIR/www/wp-content/themes"

	if [ -n "${WP_CORE:-}" ]; then
		rsync -a --exclude=/wp-content --exclude=/wp-config.php "$WP_CORE/" "$DIR/www/"
	else
		wp core download --skip-content --quiet
	fi

	sync
	cp "$ROOT/tests/e2e/site/mu-plugin.php" "$DIR/www/wp-content/mu-plugins/tests.php"
	mkdir "$DIR/www/wp-content/mu-plugins/tests"
	cp "$ROOT/tests/e2e/site/connector.php" "$DIR/www/wp-content/mu-plugins/tests/"
	cp -R "$ROOT/tests/e2e/site/hostile" "$DIR/www/wp-content/themes/"
	sql "CREATE DATABASE $DB"

	cat > "$DIR/www/wp-config.php" <<P
<?php
define( 'DB_NAME', '$DB' );
define( 'DB_USER', '$DB_USER' );
define( 'DB_PASSWORD', '$DB_PASSWORD' );
define( 'DB_HOST', '$DB_HOST' );
define( 'DB_CHARSET', 'utf8mb4' );
define( 'DB_COLLATE', '' );
\$table_prefix = 'wp_';
define( 'WP_DEBUG', true );
define( 'WP_DEBUG_LOG', '$DIR/debug.log' );
define( 'WP_DEBUG_DISPLAY', false );
define( 'WP_HTTP_BLOCK_EXTERNAL', true );
define( 'DISABLE_WP_CRON', true );
define( 'PRESSPRIMER_FLASHCARDS_EMAIL_INTAKE_URL', 'https://signup.invalid/' );
if ( ! defined( 'ABSPATH' ) ) { define( 'ABSPATH', __DIR__ . '/' ); }
require_once ABSPATH . 'wp-settings.php';
P

	wp core install --url="http://127.0.0.1:$PORT" --title=Tests --admin_user=tests --admin_password="$(openssl rand -hex 16)" --admin_email=tests@example.com --skip-email --quiet
	wp theme activate hostile --quiet
	wp plugin activate "$SLUG" --quiet
}

serve() {
	if curl -s -o /dev/null "http://127.0.0.1:$PORT/"; then echo "Port $PORT is in use. Set PORT to another one."; exit 1; fi
	wp eval-file "$ROOT/tests/e2e/site/seed.php"
	[ -z "${SEED_ALSO:-}" ] || wp eval-file "$ROOT/tests/e2e/site/$SEED_ALSO.php" "$1"
	PHP_CLI_SERVER_WORKERS=6 nohup "$PHP" -d memory_limit=512M -S "127.0.0.1:$PORT" -t "$DIR/www" > "$DIR/server.log" 2>&1 &
	echo $! > "$DIR/server.pid"
	disown
	for _ in $(seq 50); do curl -s -o /dev/null "http://127.0.0.1:$PORT/wp-login.php" && return; sleep 0.2; done
	echo "The web server did not start."; exit 1
}

down() {
	# The server's workers outlive it, so stop them by their folder.
	[ -f "$DIR/server.pid" ] && pkill -f -- "-S 127.0.0.1:$PORT -t $DIR/www" || true
	sql "DROP DATABASE IF EXISTS $DB" || true
	rm -rf "$DIR"
}

# PHP notices in the plugin fail the run too.
log_is_clean() {
	[ ! -s "$DIR/debug.log" ] && return 0
	# Not WordPress complaining that it can't reach WordPress.org.
	! grep -E "plugins/$SLUG/|<code>$SLUG</code>" "$DIR/debug.log"
}

case "$COMMAND" in
	up) up; serve; echo "http://127.0.0.1:$PORT  $DIR";;
	sync) sync;;
	down) down;;
	integration)
		trap down EXIT
		up
		wp option update tests_connector 1 --quiet
		PRESSPRIMER_FLASHCARDS_THROWAWAY_SITE=1 wp eval-file "$ROOT/tests/integration/run.php"
		wp option update "${SLUG//-/_}_remove_data_on_uninstall" 1 --quiet
		wp plugin deactivate "$SLUG" --quiet
		wp plugin uninstall "$SLUG" --skip-delete --quiet
		LEFT="$(sql "SHOW TABLES FROM $DB LIKE '%pressprimer%'"; sql "SELECT option_name FROM $DB.wp_options WHERE option_name LIKE '%pressprimer%' OR option_value LIKE '%pressprimer_flashcards_manage%'"; sql "SELECT meta_key FROM $DB.wp_usermeta WHERE meta_key LIKE '%pressprimer%'"; sql "SELECT meta_key FROM $DB.wp_postmeta WHERE meta_key LIKE '%pressprimer%'")"
		[ -n "$LEFT" ] && { echo "FAIL left after uninstall: $LEFT"; exit 1; }
		log_is_clean
		echo "Uninstall left nothing behind.";;
	e2e)
		trap down EXIT
		up
		serve
		(cd "$ROOT" && npx playwright test "$@")
		log_is_clean;;
	with)
		WITH="${1:-}"
		[ $# -gt 0 ] && shift
		case "$WITH" in
			sfwd-lms|lifterlms|tutor|learnpress) TESTS=lms;;
			pressprimer-quiz) TESTS=quiz;;
			*) echo "Name the plugin: sfwd-lms, lifterlms, tutor, learnpress or pressprimer-quiz."; exit 1;;
		esac
		[ -d "${PLUGINS:-}/$WITH" ] || { echo "$WITH not found. Set PLUGINS to a plugins folder that has it."; exit 1; }
		trap down EXIT
		up
		rsync -aL --exclude=.git --exclude=node_modules --exclude=/pressprimer-quiz/docs "$PLUGINS/$WITH" "$DIR/www/wp-content/plugins/"
		wp plugin activate "$WITH" --quiet
		if [ -n "${ALSO:-}" ]; then
			rsync -aL --exclude=.git --exclude=node_modules "$PLUGINS/$ALSO" "$DIR/www/wp-content/plugins/"
			wp plugin activate "$ALSO" --quiet
		fi
		wp rewrite structure '/%postname%/' --quiet
		SEED_ALSO="$TESTS" serve "$WITH"
		PRESSPRIMER_FLASHCARDS_THROWAWAY_SITE=1 wp eval-file "$ROOT/tests/integration/$TESTS.php"
		(cd "$ROOT" && npx playwright test "$TESTS.spec.js" --project=chromium "$@")
		log_is_clean;;
	theme)
		NAME="${1:-}"
		[ $# -gt 0 ] && shift
		[ -n "$NAME" ] && [ -d "${THEMES:-}/$NAME" ] || { echo "Theme '$NAME' not found. Set THEMES to a folder that has it."; exit 1; }
		trap down EXIT
		up
		rsync -aL "$THEMES/$NAME" "$DIR/www/wp-content/themes/"
		wp theme activate "$NAME" --quiet
		SEED_ALSO=theme serve "$NAME"
		(cd "$ROOT" && npx playwright test theme.spec.js --project=chromium "$@")
		log_is_clean;;
	*) sed -n '3,27p' "$0"; exit 1;;
esac

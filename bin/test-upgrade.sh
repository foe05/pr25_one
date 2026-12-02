#!/usr/bin/env bash
# Upgrade-Pfad: Daten im Format von Plugin 2.5.1 -> Ausgangsstand A (ebf1e29) -> Arbeitsstand B (P/ im Arbeitsbaum).
#
# Aufruf: bin/test-upgrade.sh
#   AHGMH_GOLDEN_UPDATE=1 bin/test-upgrade.sh      fehlende/abweichende Goldens in tests/golden/upgrade/ schreiben
#   AHGMH_UPGRADE_PATCH=<datei> bin/test-upgrade.sh nur die Kopie von B mit einem Patch (git diff relativ zur
#                                                   Repo-Wurzel) aendern - Nachweis, dass der Test Unterschiede findet
#   AHGMH_UPGRADE_OUT=<ordner> bin/test-upgrade.sh  alle Ausgaben (A, B, B direkt, Meldungen) dorthin kopieren
# Exit 0 = A entspricht den Goldens und B liest in beiden Varianten dasselbe wie A.
#
# Nur Compose-Projekt pr25-test (DB auf tmpfs, keine Ports), nie gleichzeitig mit bin/test.sh (gemeinsame DB).
# Jede Variante bekommt frische WordPress-7.1.5-Installationen im php-Container (PHP 8.4): Verzeichnis /work/wp
# (Kopie von /wp/core ohne den eingebundenen Plugin-Ordner), eigene Datenbank "upgrade", Tabellenpraefix wp_,
# WP_DEBUG aus, kein WP-Cron, keine externen HTTP-Aufrufe, Mails abgefangen (tests/upgrade/mu-upgrade-test.php).
# Alle WP-CLI-Aufrufe laufen mit eingefrorener Uhr (libfaketime, 2026-12-01 10:00:00 UTC; MySQL per SET timestamp).
#
# Ablauf je Variante (1 = ohne, 2 = mit Migrationen):
#   1. Plugin 2.5.1 (ZIP aus `git show 322ed26:...`) nach wp-content/plugins entpacken, `wp plugin activate`
#      (Aktivierungs-Hook legt die 2.5.1-Tabellen an), tests/upgrade/seed-2.5.1.php.
#   2. Update auf A (`git archive ebf1e29`): Plugin-Ordner loeschen und neu befuellen - wie die ZIP-Ersetzung im
#      Admin (Plugin_Upgrader::install mit overwrite_package: Ziel leeren, entpacken; das Plugin bleibt in
#      active_plugins, Aktivierungs-Hook laeuft NICHT). Danach der naechste Admin-Seitenaufruf mit dem neuen Code:
#      `wp eval --context=admin --user=admin` (is_admin(), plugins_loaded -> maybe_upgrade_db, admin_init).
#   3. Nur Variante 2: tests/upgrade/run-migrations.php (je Migration wie der Knopf der Migrationsseite).
#   4. tests/upgrade/read-check.php -> Ausgabe A.
#   5. Update auf B (wie 2.) -> read-check -> Ausgabe B.
#   6. "B direkt": neue frische Installation, 2.5.1 + Seed, Update direkt auf B (+ Migrationen) -> read-check.
# Vergleiche: A = Golden variantN-A; B = A; B direkt = A (Werte, streng). PHP-Meldungen/wpdb-Fehler getrennt (R10):
# A gegen variantN-A-notices, B und B direkt gegen variantN-B-notices. Variante 2 zusaetzlich das Ergebnis der
# Migrationen (variant2-migration, B direkt = A) und deren error_log-Zeilen (variant2-migration-A/B-notices).
set -u
set -o pipefail

ZIP_COMMIT=322ed26
ZIP_PATH=wp-content/plugins/250921_abschussplan-hgmh_V2_5_1.zip
A_COMMIT=ebf1e29
PLUGIN_DIR=wp-content/plugins/abschussplan-hgmh
GOLDEN_DIR=tests/golden/upgrade
FROZEN="2026-12-01 10:00:00"

# ---------------------------------------------------------------------------------------------------------------
# Teil im Container (bin/test-upgrade.sh --im-container), Arbeitsverzeichnis /repo, Quellen/Ausgaben unter /work
# ---------------------------------------------------------------------------------------------------------------

W=/work

die() { echo "FEHLER: $*" >&2; exit 1; }

wpc() {
	LD_PRELOAD=/usr/local/lib/libfaketime.so.1 FAKETIME="$FROZEN" TZ=UTC \
		wp --path="$W/wp" --url=http://example.org "$@"
}

install_251() {
	rm -rf "$W/wp" && mkdir -p "$W/wp" || die "Installationsverzeichnis"
	# /wp/core/wp-content/plugins/abschussplan-hgmh ist der eingebundene Arbeitsbaum (P/): nicht kopieren, nie beschreiben.
	tar -C /wp/core --exclude=./wp-content/plugins/abschussplan-hgmh -cf - . | tar -C "$W/wp" -xf - || die "Kopie von /wp/core"
	mkdir -p "$W/wp/wp-content/mu-plugins" && cp tests/upgrade/mu-upgrade-test.php "$W/wp/wp-content/mu-plugins/" || die "mu-plugin"
	php -r '$m = new mysqli("db", "root", "root");
		$m->query("DROP DATABASE IF EXISTS upgrade") && $m->query("CREATE DATABASE upgrade") || exit(1);' || die "Datenbank upgrade"
	cat > "$W/wp/wp-config.php" <<'PHP'
<?php
define( 'DB_NAME', 'upgrade' );
define( 'DB_USER', 'root' );
define( 'DB_PASSWORD', 'root' );
define( 'DB_HOST', 'db' );
define( 'DB_CHARSET', 'utf8mb4' );
define( 'DB_COLLATE', '' );
// Feste, verschiedene Schluessel (wp_salt() ersetzt doppelte Werte durch zufaellige aus der DB): Nonces sind bei
// eingefrorener Uhr dann in jeder Installation gleich.
foreach ( array( 'AUTH_KEY', 'SECURE_AUTH_KEY', 'LOGGED_IN_KEY', 'NONCE_KEY', 'AUTH_SALT', 'SECURE_AUTH_SALT', 'LOGGED_IN_SALT', 'NONCE_SALT' ) as $ahgmh_key ) {
	define( $ahgmh_key, 'upgrade-test-' . strtolower( $ahgmh_key ) );
}
$table_prefix = 'wp_';
define( 'WP_DEBUG', false );
define( 'DISABLE_WP_CRON', true );
define( 'WP_HTTP_BLOCK_EXTERNAL', true );
define( 'AUTOMATIC_UPDATER_DISABLED', true );
if ( ! defined( 'ABSPATH' ) ) {
	define( 'ABSPATH', __DIR__ . '/' );
}
require_once ABSPATH . 'wp-settings.php';
PHP
	wpc core install --title=Upgrade --admin_user=admin --admin_password=upgrade-test \
		--admin_email=admin@example.org --skip-email >/dev/null || die "wp core install"
	unzip -q "$W/src/2.5.1.zip" -d "$W/wp/wp-content/plugins" || die "2.5.1 entpacken"
	# Die ZIP speichert Ordner schreibgeschuetzt (dr-xr-xr-x); WordPress entpackt mit FS_CHMOD_DIR/FS_CHMOD_FILE.
	chmod -R u=rwX,go=rX "$W/wp/wp-content/plugins/abschussplan-hgmh" || die "2.5.1 Rechte"
	wpc plugin activate abschussplan-hgmh >/dev/null || die "2.5.1 aktivieren"
	wpc eval 'echo "   2.5.1 aktiv (AHGMH_PLUGIN_VERSION ", AHGMH_PLUGIN_VERSION, ")\n";' || die "2.5.1 laden"
	wpc eval-file tests/upgrade/seed-2.5.1.php --user=admin | sed 's/^/   /' || die "Seed 2.5.1"
}

# $1 = A | B
update_to() {
	rm -rf "$W/wp/wp-content/plugins/abschussplan-hgmh" || die "Plugin-Ordner leeren"
	cp -a "$W/src/$1/abschussplan-hgmh" "$W/wp/wp-content/plugins/" || die "Plugin $1 kopieren"
	AHGMH_UPDATE_TO="$1" wpc eval 'printf( "   Update auf %s: naechster Admin-Aufruf (is_admin=%s, admin_init=%d), AHGMH_PLUGIN_VERSION %s, ahgmh_db_version %s, hgmh_db_schema_version %s\n",
		getenv( "AHGMH_UPDATE_TO" ), is_admin() ? "ja" : "nein", did_action( "admin_init" ), AHGMH_PLUGIN_VERSION,
		var_export( get_option( "ahgmh_db_version" ), true ), var_export( get_option( "hgmh_db_schema_version" ), true ) );' \
		--context=admin --user=admin || die "erster Aufruf nach Update auf $1"
}

# $1 = Ausgabename
migrate() {
	AHGMH_UPGRADE_NOTICES="$W/out/$1-migration-notices.txt" \
		wpc eval-file tests/upgrade/run-migrations.php --context=admin --user=admin > "$W/out/$1-migration.txt" \
		|| die "Migrationen ($1)"
	echo "   Migrationen ausgefuehrt ($1)"
}

# $1 = Ausgabename
read_check() {
	AHGMH_UPGRADE_NOTICES="$W/out/$1-notices.txt" \
		wpc eval-file tests/upgrade/read-check.php > "$W/out/$1.txt" || die "read-check ($1)"
	echo "   read-check $1: $(wc -l < "$W/out/$1.txt") Zeilen, $(wc -l < "$W/out/$1-notices.txt") Meldungszeilen"
}

im_container() {
	mkdir -p "$W/out" || die "Ausgabeverzeichnis"
	local v
	for v in 1 2; do
		echo "== Variante $v: 2.5.1 -> A -> B"
		install_251
		update_to A
		if [ "$v" = 2 ]; then migrate "v$v-A"; fi
		read_check "v$v-A"
		update_to B
		read_check "v$v-B"
		echo "== Variante $v: 2.5.1 -> B direkt"
		install_251
		update_to B
		if [ "$v" = 2 ]; then migrate "v$v-Bdirekt"; fi
		read_check "v$v-Bdirekt"
	done
}

if [ "${1:-}" = "--im-container" ]; then
	im_container
	exit $?
fi

# ---------------------------------------------------------------------------------------------------------------
# Teil auf dem Host
# ---------------------------------------------------------------------------------------------------------------

cd "$(dirname "$0")/.."
export HOST_UID=$(id -u) HOST_GID=$(id -g) PHP_VERSION=8.4
C="docker compose -f compose.test.yml -p pr25-test"

# Gemeinsame Sperre aller Skripte im Projekt pr25-test (bin/test.sh, bin/build-zip.sh): ein zweiter Lauf bricht ab,
# statt die DB des ersten per "down" abzureissen.
if [ -z "${AHGMH_TEST_LOCKED:-}" ]; then
	exec 9> "${TMPDIR:-/tmp}/ahgmh-pr25-test.lock"
	flock -n 9 || { echo "FEHLER: bin/test.sh, bin/test-upgrade.sh oder bin/build-zip.sh laeuft bereits (Projekt pr25-test)" >&2; exit 1; }
	export AHGMH_TEST_LOCKED=1
fi

if [ -n "$($C ps -q 2>/dev/null)" ]; then
	echo "Compose-Projekt pr25-test laeuft bereits (bin/test.sh?). Erst beenden: $C down" >&2
	exit 2
fi

start=$(date +%s)
WORK=$(mktemp -d "${TMPDIR:-/tmp}/ahgmh-upgrade.XXXXXX") || exit 1
trap '$C down >/dev/null 2>&1; chmod -R u+rwX "$WORK" 2>/dev/null; rm -rf "$WORK"' EXIT

mkdir -p "$WORK/src/A" "$WORK/src/B" || exit 1
git show "$ZIP_COMMIT:$ZIP_PATH" > "$WORK/src/2.5.1.zip" || { echo "2.5.1-ZIP nicht lesbar" >&2; exit 1; }
git archive "$A_COMMIT" "$PLUGIN_DIR" | tar -x -C "$WORK/src/A" --strip-components=2 || { echo "Ausgangsstand $A_COMMIT nicht lesbar" >&2; exit 1; }
cp -a "$PLUGIN_DIR" "$WORK/src/B/" || exit 1
if [ -n "${AHGMH_UPGRADE_PATCH:-}" ]; then
	patch -s -p4 -d "$WORK/src/B/abschussplan-hgmh" < "$AHGMH_UPGRADE_PATCH" || { echo "Patch nicht anwendbar: $AHGMH_UPGRADE_PATCH" >&2; exit 1; }
	echo "Hinweis: Kopie von B mit $AHGMH_UPGRADE_PATCH geaendert (Arbeitsbaum unveraendert)"
fi

build_out=$($C build php 2>&1) || { echo "$build_out" >&2; exit 1; }
$C run --rm -T -v "$WORK:/work" php bash bin/test-upgrade.sh --im-container 2> >(grep -Ev '^ *(Container|Network) pr25-test' >&2) \
	|| { echo "FEHLER: Lauf im Container abgebrochen" >&2; exit 1; }

OUT="$WORK/out"
rc=0
if [ -n "${AHGMH_UPGRADE_OUT:-}" ]; then
	mkdir -p "$AHGMH_UPGRADE_OUT" && cp -a "$OUT"/. "$AHGMH_UPGRADE_OUT"/ && echo "Ausgaben kopiert nach $AHGMH_UPGRADE_OUT"
fi

# $1 Beschreibung, $2 erwartet, $3 ist
check() {
	if [ ! -f "$2" ]; then
		echo "FEHLT $1: $2 (erzeugen mit AHGMH_GOLDEN_UPDATE=1 bin/test-upgrade.sh)"
		rc=1
	elif cmp -s "$2" "$3"; then
		echo "ok    $1"
	else
		echo "DIFF  $1"
		diff -u --label "erwartet: ${2#"$WORK"/}" --label "ist: ${3#"$WORK"/}" "$2" "$3" | head -n 150
		rc=1
	fi
}

# $1 Golden-Name, $2 Ausgabe
golden() {
	local file="$GOLDEN_DIR/$1.txt"
	if [ -n "${AHGMH_GOLDEN_UPDATE:-}" ] && ! cmp -s "$file" "$2"; then
		mkdir -p "$GOLDEN_DIR" && cp "$2" "$file" && echo "Golden geschrieben: $file"
	fi
	check "$1 = Golden" "$file" "$2"
}

echo "== Vergleiche"
for v in 1 2; do
	golden "variant$v-A" "$OUT/v$v-A.txt"
	golden "variant$v-A-notices" "$OUT/v$v-A-notices.txt"
	check "Variante $v: B = A" "$OUT/v$v-A.txt" "$OUT/v$v-B.txt"
	check "Variante $v: B direkt = A" "$OUT/v$v-A.txt" "$OUT/v$v-Bdirekt.txt"
	golden "variant$v-B-notices" "$OUT/v$v-B-notices.txt"
	check "Variante $v: Meldungen B direkt = variant$v-B-notices" "$GOLDEN_DIR/variant$v-B-notices.txt" "$OUT/v$v-Bdirekt-notices.txt"
done
golden "variant2-migration" "$OUT/v2-A-migration.txt"
check "Variante 2: Migrationen B direkt = A" "$OUT/v2-A-migration.txt" "$OUT/v2-Bdirekt-migration.txt"
golden "variant2-migration-A-notices" "$OUT/v2-A-migration-notices.txt"
golden "variant2-migration-B-notices" "$OUT/v2-Bdirekt-migration-notices.txt"

echo "Laufzeit: $(( $(date +%s) - start )) s"
if [ "$rc" = 0 ]; then echo "UPGRADE-PFAD OK"; else echo "UPGRADE-PFAD FEHLGESCHLAGEN"; fi
exit $rc

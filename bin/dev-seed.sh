#!/usr/bin/env bash
# Dev-Instanz (Compose-Projekt pr25-dev, http://localhost:18425) einrichten bzw. auf die Fixtures zuruecksetzen.
#
# Aufruf:  docker compose -f compose.dev.yml up -d && bin/dev-seed.sh
# Wiederholbar: WordPress wird nur beim ersten Mal installiert; jeder Lauf setzt den Plugin-Zustand per
# AHGMH_Test_Fixtures::seed() auf die Fixtures zurueck (Benutzer, Tabellen, Optionen), legt fehlende Shortcode-Seiten an
# und schreibt die Passwoerter (bleiben ueber Laeufe gleich) in .dev-credentials (chmod 600, nicht im Git).
# Benutzer: admin (WordPress-Administrator, ID 1), obmann_rot (Obmann Rotwild/Nord), besucher (ohne Zuweisung).
# Passwoerter werden nie ausgegeben.
set -u
set -o pipefail
cd "$(dirname "$0")/.."

# Nie zwei Laeufe gleichzeitig (gemeinsame Datenbank der Dev-Instanz).
if [ -z "${AHGMH_DEV_LOCKED:-}" ]; then
	exec 9> "${TMPDIR:-/tmp}/ahgmh-pr25-dev.lock"
	flock -n 9 || { echo "FEHLER: bin/dev-seed.sh oder bin/http-check.sh laeuft bereits" >&2; exit 1; }
	export AHGMH_DEV_LOCKED=1
fi

URL=http://localhost:18425
CRED=.dev-credentials
C="docker compose -f compose.dev.yml -p pr25-dev"
die() { echo "FEHLER: $*" >&2; exit 1; }
# Stderr ohne Compose-Statuszeilen und ohne die harmlose WP-CLI-Warnung "WP_DEBUG already defined".
wpc() { $C run --rm -T cli wp --url="$URL" "$@" 2> >(grep -Ev '^ *Container pr25-dev|WP_DEBUG already defined' >&2); }

$C ps --status running -q wordpress | grep -q . || die "Dienst wordpress laeuft nicht: $C up -d"

# Passwoerter: vorhandene behalten, sonst zufaellig erzeugen.
if [ ! -f "$CRED" ]; then
	umask 077
	{
		for u in admin obmann_rot besucher; do echo "$u=$(openssl rand -hex 12)"; done
	} > "$CRED" || die "$CRED nicht schreibbar"
fi
chmod 600 "$CRED"
pw() { sed -n "s/^$1=//p" "$CRED"; }
for u in admin obmann_rot besucher; do [ -n "$(pw $u)" ] || die "Passwort fuer $u fehlt in $CRED (Datei loeschen und neu starten)"; done

# Auf WordPress-Dateien und wp-config warten (der Apache-Container legt sie beim ersten Start an).
for i in $(seq 1 60); do
	wpc config path >/dev/null 2>&1 && break
	sleep 2
	[ "$i" = 60 ] && die "wp-config.php im Volume nicht gefunden"
done

if ! wpc core is-installed >/dev/null 2>&1; then
	echo "== WordPress installieren"
	wpc core install --title="Abschussplan Dev" --admin_user=admin --admin_password="$(pw admin)" \
		--admin_email=admin@example.org --skip-email >/dev/null || die "core install"
	wpc option update timezone_string Europe/Berlin >/dev/null
	wpc rewrite structure '/%postname%/' >/dev/null 2>&1
fi
wpc plugin is-active abschussplan-hgmh >/dev/null 2>&1 || {
	echo "== Plugin aktivieren"
	wpc plugin activate abschussplan-hgmh >/dev/null || die "plugin activate"
}

echo "== Fixtures laden"
wpc eval 'require_once "/repo/tests/phpunit/includes/class-fixtures.php"; AHGMH_Test_Fixtures::seed(); echo "ok\n";' || die "Fixtures"

echo "== Shortcode-Seiten"
for sc in abschuss_admin abschuss_form abschuss_form_public abschuss_limits abschuss_summary abschuss_summary_table abschuss_table ahgmh_submissions; do
	slug="sc-${sc//_/-}"
	id=$(wpc post list --post_type=page --name="$slug" --post_status=any --field=ID 2>/dev/null | head -n1)
	if [ -z "$id" ]; then
		wpc post create --post_type=page --post_status=publish --post_title="$sc" --post_name="$slug" \
			--post_content="[$sc]" --porcelain >/dev/null || die "Seite $slug"
		echo "   angelegt: /$slug/"
	else
		wpc post update "$id" --post_content="[$sc]" --post_status=publish >/dev/null || die "Seite $slug"
	fi
done

echo "== Passwoerter setzen"
for u in admin obmann_rot besucher; do
	wpc user update "$u" --user_pass="$(pw $u)" >/dev/null || die "Passwort $u"
done
wpc option update ahgmh_dev_seeded "$(date -u +%FT%TZ)" >/dev/null
wpc cache flush >/dev/null 2>&1
echo "Fertig: $URL (Zugangsdaten in $CRED)"

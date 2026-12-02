#!/usr/bin/env bash
# HTTP-Pruefung gegen die Dev-Instanz (http://localhost:18425, Compose-Projekt pr25-dev): echtes WordPress-Laden,
# Header/Dateinamen, Handler mit exit/Redirect und das echte debug.log - Dinge, die PHPUnit nicht sieht.
#
# Voraussetzung: docker compose -f compose.dev.yml up -d && bin/dev-seed.sh (Zugangsdaten in .dev-credentials)
# Aufruf: bin/http-check.sh
#   AHGMH_GOLDEN_UPDATE=1 bin/http-check.sh    fehlende/abweichende Goldens in tests/golden/http/ schreiben
#   AHGMH_HTTP_SKIP_SEED=1 bin/http-check.sh   Fixtures nicht vorher neu laden (sonst setzt jeder Lauf die Daten zurueck)
#   AHGMH_HTTP_OUT=<ordner> bin/http-check.sh  alle Ist-Ausgaben dorthin kopieren
# Exit 0 = alle Ausgaben entsprechen den Goldens (tests/golden/http/), auch debug.log (nur Plugin-Eintraege, normalisiert).
# Die Instanz laeuft mit echter Uhr: heutiges Datum/Uhrzeit/Zufallsteil in Dateinamen werden zu <HEUTE>/<ZEIT>/<ZUFALL>.
# Zugangsdaten werden nie ausgegeben; Ausgaben mit Nonces/Tokens landen nicht in den Goldens.
set -u
set -o pipefail
cd "$(dirname "$0")/.."

# Nie zwei Laeufe gleichzeitig (gemeinsame Datenbank der Dev-Instanz).
if [ -z "${AHGMH_DEV_LOCKED:-}" ]; then
	exec 9> "${TMPDIR:-/tmp}/ahgmh-pr25-dev.lock"
	flock -n 9 || { echo "FEHLER: bin/dev-seed.sh oder bin/http-check.sh laeuft bereits" >&2; exit 1; }
	export AHGMH_DEV_LOCKED=1
fi

BASE=http://localhost:18425
GOLDEN_DIR=tests/golden/http
CRED=.dev-credentials
C="docker compose -f compose.dev.yml -p pr25-dev"
WPC="docker exec -u 33 pr25-dev-wordpress-1"
die() { echo "FEHLER: $*" >&2; exit 1; }

[ -f "$CRED" ] || die "$CRED fehlt - erst bin/dev-seed.sh"
$C ps --status running -q wordpress | grep -q . || die "Dev-Instanz laeuft nicht: $C up -d && bin/dev-seed.sh"
pw() { sed -n "s/^$1=//p" "$CRED"; }

T=$(mktemp -d "${TMPDIR:-/tmp}/ahgmh-http.XXXXXX") || exit 1
trap 'rm -rf "$T"' EXIT
OUT=$T/out; mkdir -p "$OUT"
start=$(date +%s)

if [ -z "${AHGMH_HTTP_SKIP_SEED:-}" ]; then
	echo "== Fixtures neu laden (bin/dev-seed.sh)"
	bin/dev-seed.sh >"$T/seed.log" 2>&1 || { cat "$T/seed.log" >&2; die "dev-seed.sh"; }
fi

wpcli() { $C run --rm -T cli wp --url="$BASE" "$@" 2> >(grep -Ev '^ *Container pr25-dev' >&2); }

# SQL ueber $wpdb (der MariaDB-Client in wordpress:cli kann MySQL 8 nicht anmelden). $1 = Anweisung, Ausgabe: erste Spalte je Zeile.
wpsql() {
	$C run --rm -T -e Q="$1" cli wp --url="$BASE" eval 'global $wpdb; $q = getenv( "Q" );
		if ( 0 === stripos( $q, "SELECT" ) ) { echo implode( " ", $wpdb->get_col( $q ) ); } else { $wpdb->query( $q ); }
		if ( $wpdb->last_error ) { fwrite( STDERR, $wpdb->last_error ); exit( 1 ); }' 2> >(grep -Ev '^ *Container pr25-dev' >&2)
}

# --- Normalisierung (Datum der Dev-Uhr, Zeit, Zufallsteil in Export-Dateinamen) -----------------------------------
# AHGMH_HTTP_FAKE_NOW="2027-01-15 10:00:00" setzt fuer die Normalisierung eine andere "heutige" Zeit (nur zum Testen der Regeln).
NOW=${AHGMH_HTTP_FAKE_NOW:-now}
D1=$(date -u -d "$NOW" +%Y-%m-%d); D2=$(date -u -d "$NOW" +%d\\.%m\\.%Y); D3=$(date -u -d "$NOW" +%d\\.%m\\.%y); YM=$(date -u -d "$NOW" +%Y/%m)
DB1=$(TZ=Europe/Berlin date -d "$NOW" +%Y-%m-%d); DB2=$(TZ=Europe/Berlin date -d "$NOW" +%d\\.%m\\.%Y); DB3=$(TZ=Europe/Berlin date -d "$NOW" +%d\\.%m\\.%y)
CUR_M=$(date -u -d "$NOW" +%-m); PM=$(date -u -d "$(date -u -d "$NOW" +%Y-%m-01) -1 month" +%Y-%m-%d); PREV_M=$(date -u -d "$PM" +%-m)
CUR_Y=$(date -u -d "$NOW" +%Y); PREV_Y=$(date -u -d "$PM" +%Y)
norm() {
	# JSON-maskierte Schraegstriche (\/) zuerst zu / machen, damit die URL-Regeln auch in JSON greifen.
	sed -E \
		-e 's#\\/#/#g' \
		-e "s/(^|[^0-9])($D1|$DB1|$D2|$DB2|$D3|$DB3)([^0-9]|\$)/\1<HEUTE>\3/g" \
		-e "s/(^|[^0-9])($D1|$DB1|$D2|$DB2|$D3|$DB3)([^0-9]|\$)/\1<HEUTE>\3/g" \
		-e 's/<HEUTE>_[0-9]{2}-[0-9]{2}-[0-9]{2}/<HEUTE>_<ZEIT>/g' \
		-e 's/(<HEUTE>_<ZEIT>)_[A-Za-z0-9]{8}\./\1_<ZUFALL>./g' \
		-e "s#/uploads/$YM/#/uploads/<JAHR>/<MONAT>/#g" \
		-e "s#$BASE##g" \
		-e "s/MONTH\\(created_at\\) = '$CUR_M'/MONTH(created_at) = '<MONAT>'/g" \
		-e "s/MONTH\\(created_at\\) = '$PREV_M'/MONTH(created_at) = '<VORMONAT>'/g" \
		-e "s/YEAR\\(created_at\\) = '($CUR_Y|$PREV_Y)'/YEAR(created_at) = '<JAHR>'/g"
}

# --- Anmeldung ---------------------------------------------------------------------------------------------------------
login() { # $1 = Benutzer
	local jar=$T/jar.$1
	curl -s --max-time 60 -c "$jar" -b "wordpress_test_cookie=WP%20Cookie%20check" -o /dev/null \
		--data-urlencode "log=$1" --data-urlencode "pwd=$(pw "$1")" -d "testcookie=1&wp-submit=Log+In" \
		-d "redirect_to=$BASE/wp-admin/" "$BASE/wp-login.php"
	grep -q wordpress_logged_in "$jar" || die "Anmeldung als $1 fehlgeschlagen"
}
for u in admin obmann_rot besucher; do login "$u"; done
: > "$T/jar.anon"

# --- Hilfen -------------------------------------------------------------------------------------------------------------
# req <benutzer> <GET|POST> <pfad> [curl-Argumente]  -> $T/h (Kopfzeilen), $T/b (Koerper), ST (Status)
req() {
	local user=$1 method=$2 path=$3; shift 3
	ST=$(curl -s --max-time 120 -b "$T/jar.$user" -X "$method" -D "$T/h" -o "$T/b" -w '%{http_code}' "$@" "$BASE/$path") || ST=000
	tr -d '\r' < "$T/h" > "$T/h2"; mv "$T/h2" "$T/h"
}
hdr() { sed -n -E "s/^$1: *//Ip" "$T/h" | tail -n1; }
title() { grep -o -i '<title>[^<]*' "$T/b" | head -n1 | sed -e 's/<title>//I' -e 's/&#8211;/-/g' -e 's/&#8212;/-/g' -e 's/&lsaquo;/</g'; }
critical() { if grep -q -e 'critical error' -e 'kritischen Fehler' -e '<b>Fatal error' "$T/b"; then echo ja; else echo nein; fi; }
nonce() { # $1 = Aktion (Dev-mu-Plugin, nur Administrator)
	local n; n=$(curl -s --max-time 60 -b "$T/jar.admin" "$BASE/wp-admin/admin-ajax.php?action=ahgmh_dev_nonce&for=$1")
	[[ "$n" =~ ^[0-9a-f]{10}$ ]] || die "Nonce $1 nicht lesbar"; echo "$n"
}

# --- debug.log leeren (Vergleich deckt genau diesen Lauf ab) ------------------------------------------------------
$WPC sh -c ': > /var/www/html/wp-content/debug.log' || die "debug.log nicht leerbar"

# --- Vorbereitung: Token einer frisch eingetragenen, noch gueltigen pending_email-Meldung (die Fixture-Tokens sind laengst
# abgelaufen). Die Zeile wird erst in Abschnitt 5 angelegt (nach allen Exporten) und am Ende wieder geloescht.
VTOKEN=aaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaa
wpsql "DELETE FROM wp_hgmh_submissions_v2 WHERE submitted_by_email = 'http-check@example.org'" >/dev/null || die "Vorbereitung"

# --- 1. Seiten: Status je Benutzer ------------------------------------------------------------------------------------
PAGES=$OUT/pages.txt; : > "$PAGES"
page() { # <benutzer> <pfad>
	req "$1" GET "$2"
	local loc; loc=$(hdr location | norm)
	printf '%s GET /%s -> %s%s title=%s kritisch=%s\n' "$1" "$2" "$ST" "${loc:+ -> $loc}" "$(title | norm)" "$(critical)" >> "$PAGES"
}
A='wp-admin/admin.php?page=abschussplan-hgmh'
ADMIN_PAGES=(
	"wp-admin/index.php"
	"$A" "$A-import" "$A-data" "$A-data&tab=submissions" "$A-data&species=Rotwild" "$A-data&species=Rehwild%20S%C3%BCd"
	"$A-data&paged=2" "$A-data&tab=unbekannt"
	"$A-settings" "$A-settings&tab=database" "$A-settings&tab=logging" "$A-settings&tab=migrations" "$A-settings&tab=unbekannt"
	"$A-wildarten" "$A-wildarten&tab=unbekannt"
	"$A-wildarten&tab=config" "$A-wildarten&tab=config&wildart=Rotwild" "$A-wildarten&tab=config&wildart=Rehwild%20S%C3%BCd"
	"$A-wildarten&tab=jagdbezirke" "$A-wildarten&tab=jagdbezirke&wildart=Rotwild" "$A-wildarten&tab=jagdbezirke&wildart=Rehwild%20S%C3%BCd"
)
SC_PAGES=(sc-abschuss-admin sc-abschuss-form sc-abschuss-form-public sc-abschuss-limits sc-abschuss-summary
	sc-abschuss-summary-table sc-abschuss-table sc-ahgmh-submissions)
for p in "${ADMIN_PAGES[@]}"; do page admin "$p"; done
for p in "$A" "$A-data" "$A-settings" "$A-wildarten" "$A-import"; do page obmann_rot "$p"; page besucher "$p"; page anon "$p"; done
for p in "${SC_PAGES[@]}"; do for u in admin obmann_rot besucher anon; do page "$u" "$p/"; done; done
page anon ""
page anon "wp-login.php"

# --- 2. Export ahgmh_quick_export (admin-ajax, wp_send_json_success) ------------------------------------------------
QJ=$OUT/quick-export.txt; : > "$QJ"
req admin POST wp-admin/admin-ajax.php -d action=ahgmh_quick_export -d nonce=0000000000 -d species=Rotwild -d format=csv
printf 'falscher Nonce: %s %s\n%s\n' "$ST" "$(hdr content-type)" "$(norm < "$T/b")" >> "$QJ"
req besucher POST wp-admin/admin-ajax.php -d action=ahgmh_quick_export -d nonce="$(nonce ahgmh_admin_nonce)" -d species=Rotwild -d format=csv
printf 'Nonce des Administrators in der Sitzung von besucher: %s\n%s\n' "$ST" "$(norm < "$T/b")" >> "$QJ"
req admin POST wp-admin/admin-ajax.php -d action=ahgmh_quick_export -d nonce="$(nonce ahgmh_admin_nonce)" -d species=Rotwild -d format=csv
printf 'Erfolg (admin, Rotwild, csv): %s %s\n' "$ST" "$(hdr content-type)" >> "$QJ"
norm < "$T/b" | sed -E 's/"size":"[^"]*"/"size":"<GROESSE>"/' >> "$QJ"; echo >> "$QJ"
DL=$(sed -n 's/.*"download_url":"\([^"]*\)".*/\1/p' "$T/b" | sed 's#\\/#/#g')
if [ -n "$DL" ]; then
	curl -s --max-time 60 -D "$T/h" -o "$T/b" -w '%{http_code}\n' "$DL" > "$T/st"; tr -d '\r' < "$T/h" > "$T/h2"; mv "$T/h2" "$T/h"
	printf 'Download: %s %s\n' "$(cat "$T/st")" "$(hdr content-type)" >> "$QJ"
	norm < "$T/b" > "$OUT/quick-export-rotwild.csv"
else
	echo "Download: keine download_url" >> "$QJ"; : > "$OUT/quick-export-rotwild.csv"
fi

# --- 3. URL-Export (admin_init, wp_redirect + exit) -----------------------------------------------------------------
UX=$OUT/url-export.txt; : > "$UX"
req admin GET "wp-admin/admin.php?ahgmh_export=1&nonce=0000000000&wildart=Rotwild&format=csv"
printf 'falscher Nonce (admin): %s %s title=%s\n' "$ST" "$(hdr location | norm)" "$(title)" >> "$UX"
req besucher GET "wp-admin/admin.php?ahgmh_export=1&nonce=$(nonce ahgmh_url_export)&wildart=Rotwild&format=csv"
printf 'besucher (Nonce des Administrators passt nicht zur Sitzung): %s %s title=%s\n' "$ST" "$(hdr location | norm)" "$(title)" >> "$UX"
req anon GET "wp-admin/admin.php?ahgmh_export=1&nonce=0000000000&wildart=Rotwild&format=csv"
printf 'anonym: %s %s\n' "$ST" "$(hdr location | norm)" >> "$UX"
req admin GET "wp-admin/admin.php?ahgmh_export=1&nonce=$(nonce ahgmh_url_export)&wildart=Rotwild&format=csv"
printf 'Erfolg (admin, Rotwild, csv): %s %s\n' "$ST" "$(hdr location | norm)" >> "$UX"
LOC=$(hdr location)
if [ -n "$LOC" ]; then
	curl -s --max-time 60 -D "$T/h" -o "$T/b" -w '%{http_code}\n' "$LOC" > "$T/st"; tr -d '\r' < "$T/h" > "$T/h2"; mv "$T/h2" "$T/h"
	printf 'Download: %s %s\n' "$(cat "$T/st")" "$(hdr content-type)" >> "$UX"
	norm < "$T/b" > "$OUT/url-export-rotwild.csv"
else
	echo "Download: keine Weiterleitung" >> "$UX"; : > "$OUT/url-export-rotwild.csv"
fi
req admin GET "wp-admin/admin.php?ahgmh_export=1&nonce=$(nonce ahgmh_url_export)&wildart=Rotwild&format=xlsx"
printf 'Erfolg (admin, Rotwild) mit format=xlsx (liefert trotzdem csv): %s %s title=%s\n' "$ST" "$(hdr location | norm)" "$(title)" >> "$UX"

# --- 4. Oeffentlicher CSV-Export (export_abschuss_csv, ohne Nonce/Rechte, auch nopriv) -------------------------------
EH=$OUT/export-public-headers.txt; : > "$EH"
pubexport() { # <name> <benutzer> <query>   -> Kopfzeilen in EH, Koerper in export-public-<name>.csv
	req "$2" GET "wp-admin/admin-ajax.php?action=export_abschuss_csv$3"
	printf '%s (%s, %s): %s | content-type: %s | content-disposition: %s\n' "$1" "$2" "${3:-ohne Parameter}" "$ST" \
		"$(hdr content-type)" "$(hdr content-disposition | norm)" >> "$EH"
	norm < "$T/b" > "$OUT/export-public-$1.csv"
}
pubexport alle anon ""
pubexport alle-admin admin ""
pubexport rotwild anon "&species=Rotwild"
pubexport rehwild-sued anon "&species=Rehwild%20S%C3%BCd"
pubexport zeitraum anon "&species=Rotwild&from=2026-06-01&to=2026-08-31"
pubexport nur-von anon "&from=2026-10-01"
pubexport dateiname anon "&filename=Mein%20Test%3A%20Export%2F1"
pubexport dateiname-species anon "&species=Damwild&filename=herbst"
pubexport unbekannte-art anon "&species=Gamswild"
# Nur Kopfzeilen (Koerper = Alle) von zusaetzlichen Dateiname-Varianten stehen in export-public-headers.txt; deren CSV
# ist mit "alle" bzw. "rotwild" inhaltsgleich oder leer und wird daher nicht einzeln als Golden abgelegt.
for f in alle-admin dateiname dateiname-species unbekannte-art; do
	printf '  Koerper %s: %s Zeilen, sha256 %s\n' "$f" "$(wc -l < "$OUT/export-public-$f.csv")" "$(sha256sum < "$OUT/export-public-$f.csv" | cut -c1-12)" >> "$EH"
	rm -f "$OUT/export-public-$f.csv"
done

# --- 5. Verifizierungslink einer pending_email-Meldung --------------------------------------------------------------
VF=$OUT/verify.txt; : > "$VF"
verify() { # <beschreibung> <token>
	req anon GET "?verify_email=$2"
	local loc; loc=$(hdr location)
	printf '%s: %s -> %s\n' "$1" "$ST" "$(printf '%s' "$loc" | norm)" >> "$VF"
	if [ -n "$loc" ]; then
		loc=${loc#"$BASE"}; req anon GET "${loc#/}"
		printf '   Meldung auf der Zielseite: %s\n' "$(grep -o 'class="alert alert-[a-z]*[^"]*"[^>]*>.\{0,40\}</i> [^<]*' "$T/b" | sed -e 's/class="//' -e 's/".*<\/i>/ |/' | head -n1)" >> "$VF"
	fi
}
verify "Fixture-Token (Meldung 8, abgelaufen)" "$(printf 'ahgmh-fixture-8' | sha256sum | cut -d' ' -f1)"
verify "unbekanntes Token" "0000000000000000000000000000000000000000000000000000000000000000"
verify "leeres Token" ""
wpsql "INSERT INTO wp_hgmh_submissions_v2 (wildart_id, eigenjagdbezirk_id, category, harvest_date, wus_number, notes, internal_note, submitted_by_user_id, submitted_by_email, submitted_at, status, verification_token, updated_at) VALUES (1, 1, 'Wildkalb (AK0)', '2026-11-30 00:00:00', '', '', '', 0, 'http-check@example.org', NOW(), 'pending_email', '$VTOKEN', NOW())" >/dev/null || die "Verifizierung (Insert)"
verify "frisches Token (noch gueltig)" "$VTOKEN"
verify "dasselbe Token nochmals (bereits verifiziert)" "$VTOKEN"
printf 'Status danach: %s\n' "$(wpsql "SELECT status FROM wp_hgmh_submissions_v2 WHERE submitted_by_email = 'http-check@example.org'" 2>/dev/null)" >> "$VF"

# --- 6. debug.log (nur Eintraege des Plugins, normalisiert; Zeitstempel, Zeilennummern, Pfade, Aufrufketten weg) ---------
DLOG=$T/debug.raw
$WPC cat /var/www/html/wp-content/debug.log > "$DLOG" 2>/dev/null || : > "$DLOG"
wpsql "DELETE FROM wp_hgmh_submissions_v2 WHERE submitted_by_email = 'http-check@example.org'" >/dev/null 2>&1
awk '
	/^\[[0-9]{2}-[A-Za-z]{3}-[0-9]{4} [0-9:]+ [A-Za-z\/_]+\] / { if (e != "") print e; sub(/^\[[^]]*\] /, ""); e = $0; next }
	{ e = e " " $0 }
	END { if (e != "") print e }
' "$DLOG" | sed -E -e 's/[[:space:]]+/ /g' > "$T/debug.entries"
grep -E 'abschussplan-hgmh|WordPress database error|hgmh_' "$T/debug.entries" \
	| sed -E -e 's/ made by .*$//' -e 's#/var/www/html/wp-content/plugins/abschussplan-hgmh/#P/#g' -e 's/ on line [0-9]+//' -e 's/[[:space:]]+$//' \
	| norm | LC_ALL=C sort | uniq -c | sed -E 's/^ *([0-9]+) /\1x /' > "$OUT/debug-log.txt"
OTHER=$(grep -Evc 'abschussplan-hgmh|WordPress database error|hgmh_' "$T/debug.entries")
echo "Hinweis: debug.log hatte $(wc -l < "$T/debug.entries") Eintraege, davon $OTHER ohne Plugin-Bezug (nicht verglichen)"
[ "$OTHER" = 0 ] || grep -Ev 'abschussplan-hgmh|WordPress database error|hgmh_' "$T/debug.entries" | sed -E 's/^(.{0,200}).*/   \1/' | LC_ALL=C sort | uniq -c | head -n 10

# --- Vergleich ------------------------------------------------------------------------------------------------------------
if [ -n "${AHGMH_HTTP_OUT:-}" ]; then mkdir -p "$AHGMH_HTTP_OUT" && cp -a "$OUT"/. "$AHGMH_HTTP_OUT"/ && echo "Ausgaben kopiert nach $AHGMH_HTTP_OUT"; fi
rc=0
echo "== Vergleiche mit $GOLDEN_DIR"
for f in "$OUT"/*; do
	name=$(basename "$f"); golden=$GOLDEN_DIR/$name
	if [ -n "${AHGMH_GOLDEN_UPDATE:-}" ] && ! cmp -s "$golden" "$f"; then
		mkdir -p "$GOLDEN_DIR" && cp "$f" "$golden" && echo "Golden geschrieben: $golden"
	fi
	if [ ! -f "$golden" ]; then
		echo "FEHLT $name (erzeugen mit AHGMH_GOLDEN_UPDATE=1)"; rc=1
	elif cmp -s "$golden" "$f"; then
		echo "ok    $name"
	else
		echo "DIFF  $name"; diff -u --label "erwartet: $name" --label "ist: $name" "$golden" "$f" | head -n 80; rc=1
	fi
done
for g in "$GOLDEN_DIR"/*; do
	[ -e "$g" ] || continue
	[ -f "$OUT/$(basename "$g")" ] || { echo "UEBRIG $(basename "$g") (Golden ohne Ausgabe)"; rc=1; }
done
echo "Laufzeit: $(( $(date +%s) - start )) s"
if [ "$rc" = 0 ]; then echo "HTTP-PRUEFUNG OK"; else echo "HTTP-PRUEFUNG FEHLGESCHLAGEN"; fi
exit $rc

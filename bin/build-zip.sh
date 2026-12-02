#!/usr/bin/env bash
# Aufruf: bin/build-zip.sh
# Baut dist/abschussplan-hgmh-<Version aus dem Plugin-Header>.zip (Wurzelordner abschussplan-hgmh/) aus dem
# COMMITTETEN Stand (git archive HEAD), nicht aus dem Arbeitsbaum. Bricht ab, wenn unter dem Plugin-Ordner etwas
# geaendert, unversioniert oder ignoriert ist (git status --porcelain --ignored). Nur Laufzeitdateien:
# *.php, admin/assets, assets, frontend/assets, languages, templates, CHANGELOG.md.
# Der Commit-Hash wird ausgegeben und steht in dist/abschussplan-hgmh-<Version>.commit.
# Pruefungen: Hauptdatei enthalten, keine /tests/-Pfade, php -l aller PHP-Dateien der ZIP unter PHP 7.4
# (php-Container von compose.test.yml, Projekt pr25-test). Exit 0 = ZIP gebaut und geprueft; letzte Zeile = Pfad.
set -euo pipefail
cd "$(dirname "$0")/.."
P=wp-content/plugins/abschussplan-hgmh
MAIN=$P/abschussplan-hgmh.php

# Gemeinsame Sperre aller Skripte im Projekt pr25-test (bin/test.sh, bin/test-upgrade.sh).
if [ -z "${AHGMH_TEST_LOCKED:-}" ]; then
	exec 9> "${TMPDIR:-/tmp}/ahgmh-pr25-test.lock"
	flock -n 9 || { echo "FEHLER: bin/test.sh, bin/test-upgrade.sh oder bin/build-zip.sh laeuft bereits (Projekt pr25-test)" >&2; exit 1; }
	export AHGMH_TEST_LOCKED=1
fi

dirty=$(git status --porcelain --ignored -- "$P")
if [ -n "$dirty" ]; then
	echo "FEHLER: $P ist nicht sauber (erst committen bzw. aufraeumen):" >&2
	echo "$dirty" >&2
	exit 1
fi
commit=$(git rev-parse HEAD)

version=$(git show "$commit:$MAIN" | sed -n 's/^ \* Version:[[:space:]]*//p' | head -n1 | tr -d '[:space:]')
[ -n "$version" ] || { echo "Version im Plugin-Header nicht gefunden" >&2; exit 1; }
out=dist/abschussplan-hgmh-$version.zip
mkdir -p dist
rm -f "$out" "${out%.zip}.commit"

# Dateien aus dem Commit (tar-Strom von git archive); Auswahl der Laufzeitdateien siehe Kopf.
git archive --format=tar "$commit" -- "$P" | python3 -I -c '
import sys, tarfile, zipfile
src, out = sys.argv[1] + "/", sys.argv[2]
files = {}
with tarfile.open(fileobj=sys.stdin.buffer, mode="r|") as t:
    for m in t:
        if not m.isfile() or not m.name.startswith(src):
            continue
        p = m.name[len(src):]
        parts = p.split("/")
        if parts[0] in ("tests", "docs") or "/tests/" in "/" + p or parts[-1] == ".gitkeep":
            continue
        keep = p.endswith(".php") or p == "CHANGELOG.md" or parts[0] in ("assets", "languages", "templates") \
            or p.startswith("admin/assets/") or p.startswith("frontend/assets/")
        if keep:
            files[p] = t.extractfile(m).read()
with zipfile.ZipFile(out, "w", zipfile.ZIP_DEFLATED) as z:
    for p in sorted(files):
        zi = zipfile.ZipInfo("abschussplan-hgmh/" + p, (2026, 1, 1, 0, 0, 0))
        zi.external_attr = 0o644 << 16
        zi.compress_type = zipfile.ZIP_DEFLATED
        z.writestr(zi, files[p])
' "$P" "$out"

list=$(unzip -Z1 "$out")
# Here-Strings statt Pipes: mit pipefail koennte ein frueh beendetes grep -q sonst als Fehler zaehlen.
grep -qx 'abschussplan-hgmh/abschussplan-hgmh.php' <<<"$list" || { echo "Hauptdatei fehlt in der ZIP" >&2; exit 1; }
if grep -q '/tests/' <<<"$list"; then echo "ZIP enthaelt /tests/-Pfade" >&2; exit 1; fi
if grep -qv '^abschussplan-hgmh/' <<<"$list"; then echo "Pfade ausserhalb des Wurzelordners" >&2; exit 1; fi

# php -l unter PHP 7.4 auf dem entpackten Inhalt der ZIP (Entpacken im Repo-Ordner dist/, vom Host-Benutzer)
chk=dist/.lint
rm -rf "$chk"; mkdir -p "$chk"
unzip -q "$out" -d "$chk"
export PHP_VERSION=7.4 HOST_UID=$(id -u) HOST_GID=$(id -g)
C="docker compose -f compose.test.yml -p pr25-test"
trap '$C down >/dev/null 2>&1; rm -rf "$chk"' EXIT
$C build php >/dev/null 2>&1 || { echo "Build des php-Containers fehlgeschlagen" >&2; exit 1; }
$C run --rm -T --no-deps php sh -c 'rc=0; n=0; for f in $(find dist/.lint -name "*.php" | sort); do n=$((n+1)); php -l "$f" >/dev/null || { php -l "$f"; rc=1; }; done; echo "php -l (PHP $(php -r "echo PHP_VERSION;")): $n Dateien"; exit $rc' || { echo "php -l fehlgeschlagen" >&2; exit 1; }

echo "$commit" > "${out%.zip}.commit"
echo "$(wc -l <<<"$list") Dateien, $(du -h "$out" | cut -f1)"
echo "Commit: $commit (${out%.zip}.commit)"
echo "$out"

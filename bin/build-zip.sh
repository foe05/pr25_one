#!/usr/bin/env bash
# Aufruf: bin/build-zip.sh
# Baut dist/abschussplan-hgmh-<Version aus dem Plugin-Header>.zip (Wurzelordner abschussplan-hgmh/) nur mit
# Laufzeitdateien: *.php, admin/assets, assets, frontend/assets, languages, templates, CHANGELOG.md.
# Pruefungen: Hauptdatei enthalten, keine /tests/-Pfade, php -l aller PHP-Dateien der ZIP unter PHP 7.4
# (php-Container von compose.test.yml, Projekt pr25-test). Exit 0 = ZIP gebaut und geprueft; letzte Zeile = Pfad.
set -eu
cd "$(dirname "$0")/.."
P=wp-content/plugins/abschussplan-hgmh
MAIN=$P/abschussplan-hgmh.php

version=$(sed -n 's/^ \* Version:[[:space:]]*//p' "$MAIN" | head -n1 | tr -d '[:space:]')
[ -n "$version" ] || { echo "Version im Plugin-Header nicht gefunden" >&2; exit 1; }
out=dist/abschussplan-hgmh-$version.zip
mkdir -p dist
rm -f "$out"

python3 -I - "$P" "$out" <<'PY'
import os, sys, zipfile
src, out = sys.argv[1], sys.argv[2]
files = []
for root, dirs, names in os.walk(src):
    rel = os.path.relpath(root, src)
    rel = '' if rel == '.' else rel
    top = rel.split(os.sep)[0] if rel else ''
    if top in ('tests', 'docs'):
        dirs[:] = []
        continue
    dirs.sort()
    for n in sorted(names):
        p = os.path.join(rel, n) if rel else n
        parts = p.split(os.sep)
        if '/tests/' in '/' + p.replace(os.sep, '/'):
            continue
        keep = p.endswith('.php') or p == 'CHANGELOG.md' or (
            parts[0] in ('assets', 'languages', 'templates')
            or p.startswith(os.path.join('admin', 'assets') + os.sep)
            or p.startswith(os.path.join('frontend', 'assets') + os.sep)
        )
        if keep and n != '.gitkeep':
            files.append(p)
with zipfile.ZipFile(out, 'w', zipfile.ZIP_DEFLATED) as z:
    for p in sorted(files):
        zi = zipfile.ZipInfo('abschussplan-hgmh/' + p.replace(os.sep, '/'), (2026, 1, 1, 0, 0, 0))
        zi.external_attr = 0o644 << 16
        zi.compress_type = zipfile.ZIP_DEFLATED
        with open(os.path.join(src, p), 'rb') as f:
            z.writestr(zi, f.read())
PY

list=$(unzip -Z1 "$out")
echo "$list" | grep -qx 'abschussplan-hgmh/abschussplan-hgmh.php' || { echo "Hauptdatei fehlt in der ZIP" >&2; exit 1; }
if echo "$list" | grep -q '/tests/'; then echo "ZIP enthaelt /tests/-Pfade" >&2; exit 1; fi
if echo "$list" | grep -v '^abschussplan-hgmh/' | grep -q .; then echo "Pfade ausserhalb des Wurzelordners" >&2; exit 1; fi

# php -l unter PHP 7.4 auf dem entpackten Inhalt der ZIP (Entpacken im Repo-Ordner dist/, vom Host-Benutzer)
chk=dist/.lint
rm -rf "$chk"; mkdir -p "$chk"
unzip -q "$out" -d "$chk"
export PHP_VERSION=7.4 HOST_UID=$(id -u) HOST_GID=$(id -g)
C="docker compose -f compose.test.yml -p pr25-test"
trap '$C down >/dev/null 2>&1; rm -rf "$chk"' EXIT
$C build php >/dev/null 2>&1 || { echo "Build des php-Containers fehlgeschlagen" >&2; exit 1; }
$C run --rm -T --no-deps php sh -c 'rc=0; n=0; for f in $(find dist/.lint -name "*.php" | sort); do n=$((n+1)); php -l "$f" >/dev/null || { php -l "$f"; rc=1; }; done; echo "php -l (PHP $(php -r "echo PHP_VERSION;")): $n Dateien"; exit $rc' || { echo "php -l fehlgeschlagen" >&2; exit 1; }

echo "$(echo "$list" | wc -l) Dateien, $(du -h "$out" | cut -f1)"
echo "$out"

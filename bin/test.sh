#!/usr/bin/env bash
# Aufruf: bin/test.sh <php84|php74> <frontend|admin|ajax|all> [phpunit-Argumente...]
# Exit 0 = gruen. Nur Compose-Projekt pr25-test, keine Ports, DB auf tmpfs.
# Eine Suite ohne *Test.php gilt als Fehler (explizit aufgerufen wie ueber "all").
# Jeder phpunit-Lauf hat ein Zeitlimit (AHGMH_PHPUNIT_TIMEOUT Sekunden, Standard 1800): Schutz gegen Haenger unter
# eingefrorener Uhr (z. B. Schleifen, die auf eine fortschreitende Zeit oder ein neues uniqid() warten).
set -u
cd "$(dirname "$0")/.."

case "${1:-}" in
	php84) export PHP_VERSION=8.4 ;;
	php74) export PHP_VERSION=7.4 ;;
	*) echo "Aufruf: bin/test.sh <php84|php74> <frontend|admin|ajax|all> [phpunit-args]" >&2; exit 2 ;;
esac
suite="${2:-}"
case "$suite" in
	frontend|admin|ajax|all) ;;
	*) echo "Aufruf: bin/test.sh <php84|php74> <frontend|admin|ajax|all> [phpunit-args]" >&2; exit 2 ;;
esac
shift 2
timeout_s="${AHGMH_PHPUNIT_TIMEOUT:-1800}"

# Nie zwei Laeufe gleichzeitig im Projekt pr25-test (gemeinsame DB; das abschliessende "down" des einen nimmt dem
# anderen die DB). Dieselbe Sperre nutzen bin/test-upgrade.sh und bin/build-zip.sh.
if [ -z "${AHGMH_TEST_LOCKED:-}" ]; then
	exec 9> "${TMPDIR:-/tmp}/ahgmh-pr25-test.lock"
	flock -n 9 || { echo "FEHLER: bin/test.sh, bin/test-upgrade.sh oder bin/build-zip.sh laeuft bereits (Projekt pr25-test)" >&2; exit 1; }
	export AHGMH_TEST_LOCKED=1
fi

# Jede Suite laeuft in eigenem PHP-Prozess, weil der Kontext (WP_ADMIN/DOING_AJAX) beim Start feststeht.
if [ "$suite" = all ]; then suites="frontend admin ajax"; else suites="$suite"; fi

export HOST_UID=$(id -u) HOST_GID=$(id -g)
C="docker compose -f compose.test.yml -p pr25-test"
trap '$C down >/dev/null 2>&1' EXIT
build_out=$($C build php 2>&1) || { echo "$build_out" >&2; exit 1; }

rc=0
for s in $suites; do
	# Leere Suite = Fehler: sonst waere "all" gruen, obwohl eine Suite gar nicht lief.
	if ! ls tests/phpunit/"$s"/*Test.php >/dev/null 2>&1; then
		echo "== $s: FEHLER keine Tests (tests/phpunit/$s/*Test.php)" >&2; rc=1; continue
	fi
	echo "== $s (PHP $PHP_VERSION)"
	# Uhr eingefroren (R8): libfaketime nur fuer phpunit (nicht fuer composer und nicht fuer timeout, dessen Uhr
	# weiterlaufen muss); absolute Zeit ohne "@" steht still. MySQL bekommt dieselbe Zeit im Bootstrap (SET timestamp).
	$C run --rm -T -e AHGMH_TEST_CONTEXT="$s" -e AHGMH_PHPUNIT_TIMEOUT="$timeout_s" php sh -c '
		[ -x vendor/bin/phpunit ] || composer install --no-interaction --no-progress --quiet || exit 1
		timeout -k 30 "$AHGMH_PHPUNIT_TIMEOUT" env LD_PRELOAD=/usr/local/lib/libfaketime.so.1 \
			FAKETIME="2026-12-01 10:00:00" TZ=UTC vendor/bin/phpunit --testsuite "$0" "$@"
		r=$?
		if [ "$r" -eq 124 ] || [ "$r" -eq 137 ]; then
			echo "FEHLER: Suite $0 nach $AHGMH_PHPUNIT_TIMEOUT s abgebrochen (Zeitlimit)" >&2
		fi
		exit $r' "$s" "$@" || rc=1
done
exit $rc

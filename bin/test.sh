#!/usr/bin/env bash
# Aufruf: bin/test.sh <php84|php74> <frontend|admin|ajax|all> [phpunit-Argumente...]
# Exit 0 = gruen. Nur Compose-Projekt pr25-test, keine Ports, DB auf tmpfs.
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

# Jede Suite laeuft in eigenem PHP-Prozess, weil der Kontext (WP_ADMIN/DOING_AJAX) beim Start feststeht.
if [ "$suite" = all ]; then suites="frontend admin ajax"; else suites="$suite"; fi

export HOST_UID=$(id -u) HOST_GID=$(id -g)
C="docker compose -f compose.test.yml -p pr25-test"
trap '$C down >/dev/null 2>&1' EXIT
build_out=$($C build php 2>&1) || { echo "$build_out" >&2; exit 1; }

rc=0
for s in $suites; do
	# Leere Suite (noch keine Tests) nicht als Fehler werten.
	if ! ls tests/phpunit/"$s"/*Test.php >/dev/null 2>&1; then
		echo "== $s: keine Tests, uebersprungen"; continue
	fi
	echo "== $s (PHP $PHP_VERSION)"
	# Uhr eingefroren (R8): libfaketime nur fuer phpunit (nicht fuer composer); absolute Zeit ohne "@"
	# steht still. MySQL bekommt dieselbe Zeit im Bootstrap (SET timestamp).
	$C run --rm -T -e AHGMH_TEST_CONTEXT="$s" php sh -c '
		[ -x vendor/bin/phpunit ] || composer install --no-interaction --no-progress --quiet || exit 1
		LD_PRELOAD=/usr/local/lib/libfaketime.so.1 FAKETIME="2026-12-01 10:00:00" TZ=UTC \
			vendor/bin/phpunit --testsuite "$0" "$@"' "$s" "$@" || rc=1
done
exit $rc

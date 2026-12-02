# CLAUDE.md – Abschussplan HGMH

WordPress-Plugin (PHP 7.4+, WP 5.0+; getestet PHP 8.4 / WP 7.1.5). Deutsch in UI, Doku, Commits.
`P/` = `wp-content/plugins/abschussplan-hgmh/`. Bekannte Fehler: `docs/bekannte-luecken.md` (Verhalten wurde beim
Aufräumen bewusst NICHT geändert – nicht stillschweigend "reparieren").

## Aufbau
- `P/abschussplan-hgmh.php` Header + Konstanten; `P/includes/class-plugin.php` Verdrahtung; `P/includes/functions.php`.
- `P/admin/class-admin-page-modern.php`: nur Menüs + Assets. Seiten: `P/admin/controllers/*`, `P/admin/views/*`,
  `P/admin/services/*`.
- `P/includes/repositories/*` (Submission: `HGMH_Submission_Repository`), `P/includes/services/class-summary-service.php`.
- `P/includes/class-database-handler.php`: Schema + `@deprecated`-Fassaden. Frontend: `P/frontend/`, `P/templates/`.
- Tests: `tests/phpunit/{frontend,admin,ajax}`, Referenzdateien `tests/golden/{frontend,admin,ajax,upgrade,http}`.

## Feste Verträge (nicht ändern)
Tabellen/Schema `wp_hgmh_*`, `AHGMH_DB_VERSION` 12; Optionen `ahgmh_*`/`hgmh_*`, User-Meta (inkl. alter, nur gelesener
Formate), Transients, Cron-Hooks; Shortcode-Namen/-Attribute; AJAX-Aktionen, Nonces, Capabilities (auch
`moderate_submissions`); REST-Routen `ahgmh/v1`; Menü-Slugs; `wp_localize_script`-Objektnamen; HTML-/JSON-/CSV-Ausgabe;
msgids + Text-Domain; weggefallene Klassen per `class_alias` (z. B. `HGMH_Moderation_Service`).

## Tests
- NUR über `bin/test.sh <php84|php74> <frontend|admin|ajax|all>`. Das Skript friert die Uhr (libfaketime) auf
  2026-12-01 10:00 UTC ein; Goldens hängen davon ab. Nie PHPUnit direkt starten.
- Testskripte NIE parallel laufen lassen (gemeinsame Test-DB, Projekt `pr25-test`).
- Upgrade-Pfad 2.5.1 → heute: `bin/test-upgrade.sh` (holt die 2.5.1-ZIP aus Commit 322ed26).
- HTTP-Prüfung der Dev-Instanz: `bin/http-check.sh`.

## Goldens
- Neue Referenzdateien kommen mit ihrem Test. Bestehende ändern sich nur in einem eigenen Commit mit Begründung.
- Regenerieren: `AHGMH_GOLDEN_UPDATE=1 bin/test.sh ...`, danach `git diff tests/golden` prüfen.
- R22: Nach Code-Verschiebungen dürfen sich in Notice-Goldens (PHP-Notices/Warnungen) nur Datei-/Zeilenangaben ändern.

## Dev-Instanz
`compose.dev.yml` (Projekt `pr25-dev`, nur `127.0.0.1:18425`), Plugin aus dem Arbeitsverzeichnis gemountet.
Beispieldaten: `bin/dev-seed.sh` (Zugangsdaten landen in `.dev-credentials`, gitignored – nie committen).
Zugriff vom Laptop: `ssh -L 18425:127.0.0.1:18425 dockeradmin@<host>` dann http://127.0.0.1:18425.

## ZIP
`bin/build-zip.sh` (ohne Argumente) baut `dist/abschussplan-hgmh-<version aus dem Plugin-Header>.zip` (Wurzelordner
`abschussplan-hgmh/`) nur mit Laufzeitdateien, prüft Hauptdatei, keine `/tests/`-Pfade und `php -l` unter PHP 7.4
(Container pr25-test) und gibt den ZIP-Pfad aus; `dist/` ist gitignored. Plugin-ZIPs gehören nicht in den Baum.

## Host-Regeln
- Docker nur in den Projekten `pr25-test` und `pr25-dev`; fremde Container/Volumes nicht anfassen.
- Kein `docker ... prune`, kein `down -v`.
- Keine Secrets committen. Befehle für Johannes als Einzeiler.

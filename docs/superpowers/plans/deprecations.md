# PHP-8.4-Deprecations im Plugin (Stand Task 11, behoben in der Final-Review-Fix-Welle)

Quelle: `wp-content/debug.log` der Dev-Instanz (WordPress 7.1.5, PHP 8.4.28, `WP_DEBUG` an) nach `bin/http-check.sh`
(alle Admin-Seiten, alle Shortcode-Seiten, alle Exportwege). Nur Plugin-Dateien (`wp-content/plugins/abschussplan-hgmh/`).
Die vollstaendige, normalisierte Liste aller Plugin-Meldungen (auch Warnungen und wpdb-Fehler) steht in
`tests/golden/http/debug-log.txt`.

| Datei | Meldung | Anzahl je http-check-Lauf (vorher) | Stand |
| --- | --- | --- | --- |
| `includes/class-form-handler.php` (`export_csv`, `fputcsv`) | `fputcsv(): the $escape parameter must be provided as its default value will change` | 17 | **behoben in 26.12.0** (Commit „fix: PHP-8.4-Deprecations fputcsv/strtotime ohne Ausgabeänderung“): beide `fputcsv`-Aufrufe geben `',', '"', '\\'` explizit an – die bisherigen Standardwerte, die CSV-Ausgabe bleibt byte-gleich (CSV-Referenzen unverändert). |
| `admin/views/class-dashboard-view.php` (früher `admin/class-admin-page-modern.php`) | `strtotime(): Passing null to parameter #1 ($datetime) of type string is deprecated` (Folge des fehlenden Schlüssels `created_at`, siehe Dashboard-Tabelle) | 8 | **behoben in 26.12.0** (derselbe Commit): `strtotime((string) $submission['created_at'])`. `strtotime('')` liefert wie `strtotime(null)` `false`; die Warnung `Undefined array key "created_at"` bleibt bewusst bestehen (Teil der Notice-Referenzen und ein eigener Befund, siehe `docs/bekannte-luecken.md`, Fachlich 3). |

Danach meldet `bin/http-check.sh` keine Deprecation in Plugin-Dateien mehr (`tests/golden/http/debug-log.txt`). Die
PHPUnit-Filter, die genau diese beiden Meldungen ausblendeten (`ExportSettingsAjaxTest::test_php_notices`,
`AdminPagesTest::collect_notices`, dazu der gleichlautende, nicht mehr greifende in `DataReadsTest::rec`), sind entfernt;
die PHPUnit-Referenzen blieben dabei unverändert.

Nicht-Deprecation-Einträge derselben Quelle (zur Einordnung, unverändert):
Warnungen `Undefined array key` (`created_at`, `user_id`, `game_species`, `field1`–`field4` in
`admin/views/class-dashboard-view.php`, `admin/services/class-dashboard-service.php` und
`templates/table-template.php`) und wpdb-Fehler `Unknown column 'created_at'` / `'game_species'` (Dashboard-Abfragen).

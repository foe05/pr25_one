# PHP-8.4-Deprecations im Plugin (Stand Task 11)

Quelle: `wp-content/debug.log` der Dev-Instanz (WordPress 7.1.5, PHP 8.4.28, `WP_DEBUG` an) nach `bin/http-check.sh`
(alle Admin-Seiten, alle Shortcode-Seiten, alle Exportwege). Nur Plugin-Dateien (`wp-content/plugins/abschussplan-hgmh/`).
Die vollstaendige, normalisierte Liste aller Plugin-Meldungen (auch Warnungen und wpdb-Fehler) steht in
`tests/golden/http/debug-log.txt`. Behoben werden die Eintraege in Phase C/D.

| Datei | Meldung | Anzahl je http-check-Lauf |
| --- | --- | --- |
| `includes/class-form-handler.php` (`export_csv`, `fputcsv`) | `fputcsv(): the $escape parameter must be provided as its default value will change` | 17 |
| `admin/class-admin-page-modern.php` | `strtotime(): Passing null to parameter #1 ($datetime) of type string is deprecated` (Folge des fehlenden Schluessels `created_at`, siehe Dashboard-Tabelle) | 8 |

Keine weiteren Deprecations in Plugin-Dateien (ausserhalb des Plugins traten keine Eintraege auf).

Nicht-Deprecation-Eintraege derselben Quelle (zur Einordnung, bleiben bis zur jeweiligen Aufgabe unveraendert):
Warnungen `Undefined array key` (`created_at`, `user_id`, `game_species`, `field1`-`field4` in
`admin/class-admin-page-modern.php` und `templates/table-template.php`) und wpdb-Fehler `Unknown column 'created_at'` /
`'game_species'` (Dashboard-Abfragen).

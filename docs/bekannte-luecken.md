# Bekannte Lücken und Befunde

Stand: 02.12.2026 (Ende der Aufräum-Runde, Version-Stand 26.12.0-Vorbereitung).

Beim Aufräumen galt: **Verhalten bleibt gleich** (Referenztests unter `tests/golden/`). Fehler, die dabei auffielen,
wurden deshalb nur dokumentiert, nicht behoben. Jeder Punkt hier ist eine Entscheidung für später. `P/` steht für
`wp-content/plugins/abschussplan-hgmh/`.

---

## SICHERHEIT (zuerst lesen)

1. **CSV-Export ohne Anmeldung.** `export_abschuss_csv` ist auch als `wp_ajax_nopriv_` registriert
   (`P/includes/class-form-handler.php`, `export_csv`) und prüft weder Login noch Nonce noch Rechte. Jeder, der
   `…/wp-admin/admin-ajax.php?action=export_abschuss_csv` aufruft, erhält **alle Meldungen inklusive interner Notiz**.
   Folge: Datenabfluss personenbezogener/jagdlicher Daten über einen öffentlichen Link.
2. **REST `POST /ahgmh/v1/submissions`** (`P/includes/class-rest-api.php`, `create_submission`): jeder angemeldete
   Benutzer (auch ohne Obmann-Zuweisung) legt Meldungen direkt als `approved` an; die Moderation wird umgangen.
3. **REST `GET /ahgmh/v1/export`**: liefert jedem angemeldeten Benutzer alle Meldungen aller Benutzer (Erfasser
   inklusive). Es gibt keine Rollenprüfung.
4. **REST anonym lesbar:** `info`, `species`, `summary`, `submissions`, `categories`, `jagdbezirke` (siehe
   `P/API-DOCUMENTATION.md`). Das schließt die Meldungsliste mit Jagdbezirk und WUS-Nummer ein (ohne interne Notiz).
5. **AJAX `ahgmh_get_jagdbezirke_by_meldegruppe`** (auch `nopriv`, `class-form-handler.php`): prüft weder Nonce noch
   Rechte; liefert Jagdbezirke zu einer Meldegruppe an jeden.
6. **Besucher ohne Obmann-Zuweisung** erzeugen über `[abschuss_form]` eine direkt freigegebene Meldung (Moderation
   umgangen, siehe auch Fachlich).
7. **Verifizierungslink / öffentliches Formular:** Der Link leitet auf `/` um; die Meldung dazu liegt in einem
   globalen 60-Sekunden-Transient, den alle Besucher sehen können. Ein URL-Export mit falschem oder fremdem Nonce
   antwortet mit HTTP 500 (`wp_die`) statt 403.
8. **Export-Dateien bleiben öffentlich im Upload-Ordner liegen.** `AHGMH_Export_Service::export_submissions`
   (`P/admin/services/class-export-service.php:71-72`) schreibt jeden Export (Knopf „Schnell-Export“ =
   `ahgmh_quick_export`, Export-Link `?ahgmh_export=1` über `admin_init`) als
   `wp-content/uploads/JJJJ/MM/abschuss_export_<Datum>_<Uhrzeit>_<8 Zufallszeichen>.csv` (bzw. `.xls`) und gibt bzw.
   leitet auf die öffentliche URL weiter (Zeile 97; `P/admin/controllers/class-export-controller.php:91` JSON,
   `:135` Redirect). Die Datei enthält alle gefilterten Meldungen **mit interner Notiz** und, wo kein WordPress-Benutzer hinterlegt ist,
   der **E-Mail-Adresse des Melders** im Feld „Erfasser“ (`class-export-service.php:129-130`, `189-190`, `215`).
   Der Download braucht keine Anmeldung; wer die URL kennt (Browser-Verlauf, Proxy-/Server-Logs, weitergeleitete
   Links, Verzeichnisanzeige, falls der Server sie für `uploads/` erlaubt), lädt die Datei.
   Das geplante Löschen greift nicht: `schedule_cleanup` plant `ahgmh_cleanup_export_file` in einer Stunde
   (`class-export-service.php:363-366`), der Callback wird aber nur in derselben Datei registriert
   (`class-export-service.php:472`), und die Datei wird nur bei `is_admin()` geladen (`P/abschussplan-hgmh.php:71-77`).
   WP-Cron läuft über `wp-cron.php`, dort ist `is_admin()` falsch – das Ereignis wird ohne Callback abgearbeitet und
   verworfen, **die Dateien werden nie gelöscht** (Referenz `tests/golden/frontend/registrations-hooks.txt`: im
   Frontend-Kontext kein Callback auf `ahgmh_cleanup_export_file`, im Admin-Kontext einer). Verhalten bewusst
   unverändert.

## DATEN

1. **Daten aus Plugin 2.5.1** liest der heutige Stand ohne manuelle Migration gar nicht (im Test 0 von 17
   Meldungen). Migration `002_migrate_existing_data.php` überspringt 9 von 17 (alle, die über das 2.5.1-Formular
   gespeichert wurden; die Meldegruppe steht dort im Jagdbezirk-Feld), meldet trotzdem SUCCESS, verwirft die
   Bemerkung, markiert ungültige Jagdbezirke aktiv und legt Duplikate an. Der in 2.5.1 gespeicherte Limit-Modus wird
   ignoriert. **Vor einem Update einer Produktivinstallation aus 2.x:** `hgmh_db_schema_version` und die Anzahl alter
   gegenüber v2-Meldungen prüfen.
2. **Migration-Rollback unter Version 2** (`002`, `TRUNCATE`) leert alle Meldungen. Der Knopf „Alle ausführen“
   (`target_version` null) führt nichts aus.
3. **Slashes:** Handler entfernen Slashes aus `$_POST` nicht; ein `"` landet als `\"` in der Datenbank.
4. **Öffentliches Formular** speichert die Bemerkung nicht und verliert die Meldegruppe.
5. **`ahgmh_delete_wildart`** (`P/admin/controllers/class-wildart-controller.php`): der Schutz „Wildart hat
   Meldungen“ greift nie, weil er die nicht existierende Spalte `game_species` abfragt – eine Wildart mit Meldungen
   lässt sich löschen.
6. **Limits speichern:** In `save_limits` (`class-form-handler.php`) heißen die Formularfelder `limits[...]`, der
   Handler liest `limit-<slug>`; das Admin-Formular **überschreibt vorhandene Limits mit 0**.
7. **Obmann-Zuweisungen im Altformat** (`ahgmh_assigned_meldegruppe_*`): `AHGMH_Permissions_Service` liest nur den
   kanonischen Meta-Schlüssel; solche Obleute haben dort keine Zuweisung. Das Entfernen alter Formate (Varianten 3/4)
   klappt nur wegen der case-insensitiven Datenbank-Kollation.
8. **Doppelte Zeilen:** Ein Jagdbezirk mit Meldegruppen zweier Wildarten erscheint in Joins doppelt (Meldungen
   werden doppelt gezählt/gelistet).

## FACHLICH

1. **Moderator** (Capability `moderate_submissions`) darf weder im Admin noch in der Tabelle freigeben/ablehnen:
   das Template prüft die Capability, der Handler nicht.
2. **Shortcodes:** `[abschuss_limits]` liest das Attribut `wildart` (alte Doku nannte `species`);
   `[abschuss_summary]` filtert `meldegruppe` nach Jagdbezirk-Namen; `[ahgmh_submissions]` erzeugt PHP-Warnungen
   (`field2/3/4`) in `P/templates/table-template.php`.
3. **Dashboard, Widget, Einstellungen → Datenbank:** SQL-Fehler, weil Spalten `created_at` / `game_species` nicht
   existieren; Zahlen sind falsch oder leer. Betroffen auch `count_submissions_last_month`,
   `count_submissions_this_month_by_status`, `get_status_counts_by_species`
   (`P/includes/repositories/class-submission-repository.php`): „Vormonat“ ist immer 0.
4. **Limit-Modus:** `get_wildart_limit_mode` liefert immer den Standardwert (liest `ahgmh_limit_mode_<key>`,
   gespeichert wird `ahgmh_limit_modes`).
5. **Admin:** Die Wildart-Auswahl kommt aus der Option `ahgmh_current_wildart`, nicht aus der URL; die Option wird
   seit dem Entfernen von `ahgmh_change_wildart` nur noch gelesen. Der Meldungen-Tab reagiert nicht auf `tab`.
   Die Checkbox-Spalte der Meldungstabelle hat keine Sammelaktion.
6. **REST `format=csv`** liefert JSON.
7. **Export-Dateiname:** Gelesen werden nur `ahgmh_export_filename_pattern` und `ahgmh_export_include_time`
   (`class-form-handler.php`, `export_csv`); in der Oberfläche sind sie nicht (mehr) speicherbar, nur per Option.
   Die Optionen `abschuss_export_filename` und `ahgmh_export_filename` liest niemand mehr.

## TECHNISCH

1. `wildart-config.js` ruft die nicht registrierte AJAX-Aktion `ahgmh_save_wildart_order` (Antwort wäre `0`), aber nur
   aus der Sortierliste `#sortable-wildart-list`, die keine Seite ausgibt – der Weg ist unerreichbar (Kommentar in
   `class-wildart-controller.php`). `dashboard.js` sendet keine AJAX-Anfragen; `ahgmh_dashboard_stats` ruft niemand auf.
2. **PHP-8.4-Deprecations – behoben in 26.12.0:** `fputcsv` mit explizitem `$escape` (`class-form-handler.php`,
   `export_csv`), `strtotime((string) …)` im Dashboard; Ausgaben unverändert. Die Warnungen `Undefined array key
   "created_at"` im Dashboard bleiben (Fachlich 3). Siehe `docs/superpowers/plans/deprecations.md`.
3. `P/includes/class-database-handler.php` enthält neben dem Schema noch `@deprecated`-Fassaden, die auf die
   Repositories zeigen; sie bleiben, weil Fremdcode sie aufrufen könnte.
4. Deinstallation (`P/uninstall.php`) räumt `abschuss_export_filename` nicht auf (Muster `ahgmh_%` /
   `abschussplan_hgmh_%` greifen nicht); `ahgmh_export_filename` steht in der Liste, existiert aber nie.

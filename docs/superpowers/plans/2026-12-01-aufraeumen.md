# Aufräumen Abschussplan HGMH – Umsetzungsplan

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:subagent-driven-development (recommended) or superpowers:executing-plans to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking.

**Goal:** Das Plugin aufräumen (tote Teile raus, Doppelungen auflösen, Admin-Monolith und Datenbank-Handler aufteilen),
ohne dass sich die Bedienung ändert – abgesichert durch Charakterisierungstests, die danach für die Weiterentwicklung bleiben.

**Architecture:** Erst ein Testnetz (PHPUnit + WordPress-Testbibliothek in Docker, Golden-Master-Dateien für alle
Ausgaben und Datenbankwirkungen), aufgenommen auf dem Ausgangsstand ebf1e29. Dann in kleinen, je grün getesteten
Schritten entfernen, verschieben, zusammenführen. Golden-Dateien ändern sich nur dort, wo das Design es ausdrücklich
erlaubt (entfernte Teile).

**Tech Stack:** PHP 8.4 (+ 7.4), WordPress 7.1.5, MySQL 8.0, PHPUnit 9.6, yoast/phpunit-polyfills ^1.1, WP-CLI, Docker Compose.

**Spec:** `docs/superpowers/specs/2026-12-01-aufraeumen-design.md`

Pfadkürzel: `P/` = `wp-content/plugins/abschussplan-hgmh/` (alle Pfade relativ zum Repo-Wurzelverzeichnis
`/srv/dev/pr25_one/.worktrees/refactor`).

## Global Constraints

- Produktiv laufen PHP 8.4 und WordPress 7.1.5; diese Kombination ist die maßgebliche Testumgebung; Referenzdateien werden dort erzeugt.
- Zusätzlich ein Testlauf mit PHP 7.4 (WordPress 7.1.5 unterstützt 7.4) und `php -l` aller Dateien unter 7.4.
- Kein neues Datenbankschema, keine Migration, `AHGMH_DB_VERSION` bleibt `12`.
- Feste Verträge: Tabellen `wp_hgmh_*`, Optionen `ahgmh_*`/`hgmh_*`, User-Meta (auch alte Formate `ahgmh_assigned_meldegruppe_*`), Shortcode-Namen/-Attribute, AJAX-Aktionsnamen, Nonce-Namen, Capability-Prüfungen (inkl. `moderate_submissions`), REST-Routen, Menü-Slugs, `wp_localize_script`-Objektnamen, HTML/JSON/CSV/Mail-Ausgaben, msgids und Text-Domain `abschussplan-hgmh`.
- Gewollte Verhaltensänderungen nur: IST-Fix (ebf1e29) und Wegfall der in Task 12–14 genannten Teile.
- Keine neue PHP-/WP-Mindestversion, keine Namespaces, kein Austausch von Bootstrap/CDN, kein JS-Umbau außer Entfernen.
- Laden zur Laufzeit ohne Composer (`require_once`), die ZIP enthält kein `vendor/`.
- Host: Docker nur mit Projektnamen `pr25-test`/`pr25-dev`, Ports nur `127.0.0.1`, kein `docker … prune`, keine Images/Volumes anderer Projekte anfassen; Container nach Gebrauch stoppen. Keine Produktivdaten.
- Commits klein, auf Branch `refactor`, Nachricht endet mit `Co-Authored-By: Claude Opus 5.5 <noreply@anthropic.com>`.
- Golden-Dateien nur in eigenen Commits neu schreiben, Commit-Nachricht nennt den Grund.

## Review Focus

1. **Namen mit Umlauten, Leerzeichen, Klammern** (Wildart „Rehwild Süd“, Meldegruppe „Nord (alt)“) – Meta-Schlüssel per `sanitize_key`, CSV, HTML müssen wie heute bleiben → Fixture in Task 2, Test in Task 9.
2. **Echte WordPress-Ladereihenfolge** – nach dem Verschieben von Code erscheinen alle Admin-Seiten in einer echten Instanz ohne PHP-Notices/Deprecations → HTTP-Prüfung in Task 11, wiederholt in Task 28.
3. **Anonyme Zugriffe** – `nopriv`-Aktionen, REST-Routen ohne Login und der öffentliche CSV-Link sind genauso offen bzw. gesperrt wie heute → anonyme Fälle in Task 5, 7 und 8.
4. **Installationen mit und ohne ausgeführte Migrationen** – beide lesen nach dem Update dieselben Daten → zwei Varianten in Task 10.
5. **Übersetzungen** – kein msgid ändert sich durch Verschieben → msgid-Vergleich in Task 27.

---

## Dateistruktur (Endstand)

| Pfad | Verantwortung |
|---|---|
| `compose.test.yml`, `dev/test/Dockerfile` | Testumgebung (`pr25-test`): `db` (mysql:8.0), `php` (php:${PHP_VERSION}-cli + mysqli, zip, WP-CLI, Composer, WP 7.1.5 + Testbibliothek) |
| `compose.dev.yml` | Dev-Instanz (`pr25-dev`): `db`, `wordpress` (wordpress:7.1.5-php8.4-apache, `127.0.0.1:18425:80`), `cli` (wordpress:cli-php8.4) |
| `bin/test.sh` | `bin/test.sh [php84\|php74] [frontend\|admin\|ajax\|all]` |
| `bin/test-upgrade.sh`, `bin/dev-seed.sh`, `bin/http-check.sh`, `bin/build-zip.sh` | Upgrade-Test, Dev-Daten, HTTP-Prüfung, ZIP |
| `composer.json` (Wurzel) | nur `require-dev`: `phpunit/phpunit ^9.6`, `yoast/phpunit-polyfills ^1.1` |
| `phpunit.xml.dist` | Testsuites `frontend`, `admin`, `ajax` |
| `tests/phpunit/bootstrap.php` | Kontext, deterministische Nonces, WP laden, Plugin frisch aktivieren |
| `tests/phpunit/includes/` | `class-testcase.php`, `class-ajax-testcase.php`, `class-fixtures.php`, `class-normalizer.php`, `trait-golden.php` |
| `tests/phpunit/{frontend,admin,ajax}/` | Tests je Kontext |
| `tests/golden/{frontend,admin,ajax,http}/` | Referenzdateien |
| `P/admin/class-admin-page-modern.php` | nur Menüs + Assets (< 500 Zeilen) |
| `P/admin/controllers/class-{submissions,settings,dashboard,obmann,export,wildart,jagdbezirk}-controller.php` | AJAX-Handler und Seiten-Callbacks je Fachbereich |
| `P/admin/views/class-{submissions,settings,dashboard,obmann,export,wildart,limits}-view.php`, `page-migrations.php` | HTML |
| `P/includes/repositories/class-{submission,wildart,meldegruppe,jagdbezirk,limits}-repository.php` | SQL je Fachbereich |
| `P/includes/services/class-summary-service.php` | `get_public_summary_data` |
| `P/includes/class-database-handler.php` | Schema + dünne Fassade |
| `P/includes/class-plugin.php`, `P/includes/functions.php` | Hauptklasse, globale Funktionen |
| `CLAUDE.md`, `README.md`, `P/CHANGELOG.md`, `docs/archiv/` | Doku |

---

## Phase A – Sicherheitsnetz (auf Ausgangsstand ebf1e29, kein Plugin-Code ändern)

### Task 1: Testumgebung und Rauchtest

**Files:**
- Create: `compose.test.yml`, `dev/test/Dockerfile`, `bin/test.sh`, `composer.json`, `phpunit.xml.dist`, `tests/phpunit/bootstrap.php`, `tests/phpunit/frontend/PluginLoadsTest.php`, `tests/phpunit/admin/PluginLoadsAdminTest.php`
- Modify: `.gitignore` (+ `vendor/`, `.phpunit.result.cache`, `dist/`, `.dev-credentials`)

**Interfaces:**
- Produces: `bin/test.sh <php84|php74> <frontend|admin|ajax|all>` (Exit 0 = grün); Env `AHGMH_TEST_CONTEXT` (`frontend|admin|ajax`), `AHGMH_GOLDEN_UPDATE=1`.
- Produces: in `bootstrap.php` pluggable `wp_create_nonce(string|int $action = -1): string` → `'n' . substr(md5((string) $action), 0, 9)` und `wp_verify_nonce($nonce, $action = -1)` → `1` bei Gleichheit, sonst `false` (vor dem Laden von WP definiert).

- [ ] **Step 1:** `dev/test/Dockerfile` mit `ARG PHP_VERSION=8.4`, `FROM php:${PHP_VERSION}-cli`, Extensions `mysqli zip`, `COPY --from=composer:2`, WP-CLI-Phar, WordPress 7.1.5 nach `/wp/core` (Tarball wordpress.org), Testbibliothek aus `wordpress-develop` Tag `7.1.5` (`tests/phpunit/includes`, `tests/phpunit/data`, `wp-tests-config-sample.php`) nach `/wp/tests`. `compose.test.yml`: `name: pr25-test`, Dienste `db` (mysql:8.0, tmpfs für Daten, keine Ports) und `php` (Build mit `PHP_VERSION` aus Env, Repo nach `/repo` gemountet, `P/` zusätzlich nach `/wp/core/wp-content/plugins/abschussplan-hgmh`).
- [ ] **Step 2:** `phpunit.xml.dist` mit drei Testsuites (Verzeichnisse `tests/phpunit/frontend|admin|ajax`). `bootstrap.php`: definiert bei `admin`/`ajax` `WP_ADMIN = true`, bei `ajax` zusätzlich `DOING_AJAX = true`; definiert die zwei Nonce-Funktionen; lädt das Plugin per `tests_add_filter('muplugins_loaded', …)`; nach dem WP-Start: alle Tabellen `{$wpdb->prefix}hgmh_%` droppen, Optionen `ahgmh_%`/`hgmh_%`/`abschuss_%` löschen, dann `do_action('activate_abschussplan-hgmh/abschussplan-hgmh.php')`.
- [ ] **Step 3:** Rauchtests schreiben: `PluginLoadsTest::test_main_class_and_tables_exist` (prüft `function_exists('abschussplan_hgmh')`, Tabelle `wptests_hgmh_submissions_v2` existiert, `get_option('ahgmh_db_version') === '12'` nach `maybe_upgrade_db`) und `PluginLoadsAdminTest::test_admin_page_class_loaded` (`class_exists('AHGMH_Admin_Page_Modern', false)` ist `true`).
- [ ] **Step 4:** `bin/test.sh php84 all` → erwartet: beide Rauchtests PASS. Danach `bin/test.sh php74 all` → PASS. Danach `docker compose -p pr25-test down` (ohne `-v` nötig: tmpfs).
- [ ] **Step 5:** Commit `test: Testumgebung (PHPUnit + WP 7.1.5 in Docker) mit Rauchtest`.

### Task 2: Golden-Master-Werkzeug, Beispieldaten, Schema-Test

**Files:**
- Create: `tests/phpunit/includes/trait-golden.php`, `class-normalizer.php`, `class-fixtures.php`, `class-testcase.php`, `tests/phpunit/frontend/SchemaTest.php`, `tests/golden/frontend/schema.txt`, `tests/golden/frontend/options-after-activation.txt`

**Interfaces:**
- Produces: `trait AHGMH_Golden { protected function assertGolden(string $name, string $actual): void }` – Datei `tests/golden/<AHGMH_TEST_CONTEXT>/<name>.txt`; vergleicht `AHGMH_Test_Normalizer::normalize($actual)`; fehlt die Datei und `AHGMH_GOLDEN_UPDATE` ist nicht gesetzt → `fail('Golden fehlt: …')`; mit `AHGMH_GOLDEN_UPDATE=1` → schreiben + `markTestIncomplete`.
- Produces: `AHGMH_Test_Normalizer::normalize(string $s): string` (ersetzt nur: Wert von `AHGMH_PLUGIN_VERSION` → `<PLUGIN_VERSION>`, `$wp_version` → `<WP_VERSION>`, heutiges Datum in `Y-m-d`, `d.m.Y`, `d.m.y` → `<HEUTE>`, Uhrzeiten `H:i:s` hinter `<HEUTE>` → `<ZEIT>`); `AHGMH_Test_Normalizer::json(string $raw): string` (dekodieren, `JSON_PRETTY_PRINT|JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES`, dann `normalize`).
- Produces: `final class AHGMH_Test_Fixtures` mit `seed(): void`, `user_id(string $key): int`, `dump_state(): string`. Benutzer-Schlüssel und feste IDs: `admin`=1001 (administrator), `obmann_rot`=1002, `obmann_dam`=1003, `besucher`=1004, `moderator`=1005 (subscriber + Cap `moderate_submissions`), `obmann_legacy1..4`=1011–1014 (je ein altes Meta-Format), `obmann_sonder`=1006 (Zuweisung „Rehwild Süd“). Anonym = 0.
- Produces: `abstract class AHGMH_TestCase extends WP_UnitTestCase` (nutzt `AHGMH_Golden`; `wpSetUpBeforeClass` ruft `AHGMH_Test_Fixtures::seed()`).

- [ ] **Step 1: Schema-Test schreiben**

```php
public function test_schema_matches_golden() {
    global $wpdb;
    $out = '';
    foreach ( $wpdb->get_col( $wpdb->prepare( 'SHOW TABLES LIKE %s', $wpdb->esc_like( $wpdb->prefix . 'hgmh_' ) . '%' ) ) as $t ) {
        $row = $wpdb->get_row( "SHOW CREATE TABLE `$t`", ARRAY_N );
        $out .= preg_replace( '/ AUTO_INCREMENT=\d+/', '', $row[1] ) . ";\n\n";
    }
    $this->assertGolden( 'schema', $out );
}
public function test_options_after_activation_match_golden() { /* alle Optionen ahgmh_%/hgmh_%/abschuss_% sortiert, Name = serialisierter Wert */ }
```

- [ ] **Step 2:** `bin/test.sh php84 frontend` → FAIL „Golden fehlt“.
- [ ] **Step 3:** Werkzeuge implementieren. `seed()` löscht zuerst alle Zeilen der Plugin-Tabellen und Benutzer ≥ 1001, legt dann **mit festen IDs per `$wpdb->insert`** an (Benutzer in `users` + `capabilities`/`user_level`-Meta): Wildarten Rotwild, Damwild, „Rehwild Süd“ (Umlaut/Leerzeichen) mit Kategorien; je Wildart Meldegruppen (darunter „Nord (alt)“); 3 Jagdbezirke (einer inaktiv) mit Meldegruppen-Zuordnung; Limits: Rotwild meldegruppenspezifisch, Damwild `hegegemeinschaft_total`, „Rehwild Süd“ nur über altes Options-System (`abschuss_category_limits`/`ahgmh_limits`); ~25 Meldungen mit festen Daten zwischen 2026-05-02 und 2026-11-28, mindestens je eine pro Status `approved`, `pending`, `pending_approval`, `email_verified`, `verified`, `pending_email`, `rejected`, eine mit Umlauten und interner Notiz; Obmann-Zuweisungen im neuen Format und für `obmann_legacy1..4` je eines der vier `ahgmh_assigned_meldegruppe_*`-Formate aus `P/includes/class-permissions-service.php:109-112`. `dump_state()` gibt alle Zeilen aller Plugin-Tabellen (nach Primärschlüssel sortiert), alle Plugin-Optionen und alle User-Meta mit Präfix `ahgmh_`/`hgmh_` als Text aus.
- [ ] **Step 4:** `AHGMH_GOLDEN_UPDATE=1 bin/test.sh php84 frontend`, dann ohne Env → PASS. Golden-Dateien lesen: plausibel (alle 10 `hgmh_*`-Tabellen inkl. `hgmh_submissions_v2`).
- [ ] **Step 5:** Commit `test: Golden-Master-Werkzeug, Beispieldaten, Schema-Referenz`.

### Task 3: Registrierungen

**Files:** Create `tests/phpunit/admin/RegistrationsTest.php`, `tests/phpunit/frontend/FrontendRegistrationsTest.php`, Goldens `registrations-*.txt`

**Interfaces:** Consumes Task 2.

- [ ] **Step 1:** Tests: `test_ajax_actions` (alle Hooks `wp_ajax_*`/`wp_ajax_nopriv_*` aus `$GLOBALS['wp_filter']`, je Zeile `hook priority anzahl_callbacks` – **ohne** Klassennamen, damit Verschieben die Referenz nicht ändert); `test_shortcodes` (Namen aus `$shortcode_tags`); `test_rest_routes` (`rest_get_server()->get_routes()` mit Methoden, nur Namespace des Plugins); `test_admin_menu` (als `admin` `do_action('admin_menu')`, `$menu`/`$submenu` des Plugins: Titel, Capability, Slug, Reihenfolge); `test_admin_assets_per_page` (je Seiten-Hook `do_action('admin_enqueue_scripts', $hook)`, Handles + src + localize-Objektnamen); `FrontendRegistrationsTest::test_frontend_assets` (nach `do_action('wp_enqueue_scripts')`).
- [ ] **Step 2:** Lauf ohne Goldens → FAIL; mit `AHGMH_GOLDEN_UPDATE=1` erzeugen; Lauf → PASS. Golden `registrations-ajax.txt` enthält rund 80 wirksame Aktionen (Schedule-, Compliance- und Dashboard-Controller sind nicht instanziiert, ihre Aktionen fehlen also; Abweichung untersuchen und im Commit erklären).
- [ ] **Step 3:** Commit `test: Referenz aller Registrierungen`.

### Task 4: Shortcodes je Rolle

**Files:** Create `tests/phpunit/frontend/ShortcodesTest.php`, Goldens `shortcode-<name>-<user>.txt`

- [ ] **Step 1:** Datenanbieter über alle 8 Shortcodes × Benutzer `anonym, besucher, obmann_rot, obmann_legacy1, moderator, admin`; Attribute je Shortcode aus `render_shortcode_reference` (`P/admin/class-admin-page-modern.php:849`) mit gültigen Fixture-Werten, `abschuss_summary`/`abschuss_limits` zusätzlich mit `species="Rehwild Süd"`. Ausgabe `do_shortcode()` → `assertGolden("shortcode-{$tag}-{$user}", $html)`. Zusätzlich je Shortcode die danach eingereihten Skripte/Styles.
- [ ] **Step 2:** Goldens erzeugen, Lauf → PASS, zweiter Lauf → PASS (Stabilität).
- [ ] **Step 3:** Commit `test: Referenz der Shortcode-Ausgaben je Rolle`.

### Task 5: AJAX – Meldungen, Moderation, Formulare

**Files:** Create `tests/phpunit/includes/class-ajax-testcase.php`, `tests/phpunit/ajax/SubmissionsAjaxTest.php`, Goldens

**Interfaces:**
- Produces: `abstract class AHGMH_Ajax_TestCase extends WP_Ajax_UnitTestCase` mit `protected function ajax(string $action, array $post, string $user = 'admin', bool $nopriv = false): array` → `['output' => string, 'state' => string]` (setzt `$_POST`/`$_REQUEST`, Benutzer, ruft `_handleAjax` bzw. bei `$nopriv` `do_action("wp_ajax_nopriv_$action")` mit denselben Ausnahmefängen; `state` = `AHGMH_Test_Fixtures::dump_state()` nach dem Aufruf).

- [ ] **Step 1:** Für jede Aktion je drei Fälle – falscher Nonce, Benutzer ohne Recht, berechtigter Benutzer mit gültigen Daten – Golden aus `output` und `state`. Aktionen: `ahgmh_delete_submission`, `ahgmh_edit_submission`, `ahgmh_get_submission_data`, `ahgmh_admin_get_jagdbezirke_by_meldegruppe`, `ahgmh_admin_approve_submission`, `ahgmh_admin_reject_submission`, `ahgmh_table_approve|reject|update|delete|get_options|get_jagdbezirke`, `submit_abschuss_form` (+nopriv), `submit_abschuss_form_public` (+nopriv), `ahgmh_refresh_table` (+nopriv), `ahgmh_get_jagdbezirke_by_meldegruppe` (+nopriv). Bei neu angelegten Zeilen nur deren neue ID im Golden durch `<NEU>` ersetzen. Mails über `pre_wp_mail` abfangen und Empfänger/Betreff/Text in den Golden aufnehmen.
- [ ] **Step 2:** Goldens erzeugen, Lauf → PASS.
- [ ] **Step 3:** Commit `test: AJAX-Referenz Meldungen und Moderation`.

### Task 6: AJAX – Wildarten, Meldegruppen, Limits, Jagdbezirke, Obmänner

**Files:** Create `tests/phpunit/ajax/ConfigAjaxTest.php`, Goldens

- [ ] **Step 1:** Wie Task 5 (drei Fälle je Aktion) für: `ahgmh_create_wildart`, `ahgmh_delete_wildart`, `ahgmh_load_wildart_config`, `ahgmh_save_wildart_categories`, `ahgmh_save_wildart_meldegruppen`, `ahgmh_toggle_limit_mode`, `ahgmh_save_limits`, `ahgmh_assign_obmann`, `ahgmh_remove_obmann`, `ahgmh_save_meldegruppe_jagdbezirke`, `ahgmh_get_jagdbezirk`, `ahgmh_create_jagdbezirk`, `ahgmh_update_jagdbezirk`, `ahgmh_delete_jagdbezirk`, `ahgmh_restore_jagdbezirk`, `ahgmh_get_meldegruppen_for_wildart`, `ahgmh_assign_obmann_meldegruppe`, `ahgmh_remove_obmann_assignment`, `ahgmh_reset_all_assignments`, `ahgmh_get_obmann_assignments`, `save_limits`. `ahgmh_remove_obmann_assignment` zusätzlich für `obmann_legacy1..4`.
- [ ] **Step 2:** Goldens erzeugen, Lauf → PASS. Commit `test: AJAX-Referenz Konfiguration`.

### Task 7: AJAX – Export, Einstellungen, Migrationen

**Files:** Create `tests/phpunit/ajax/ExportSettingsAjaxTest.php`, Goldens

- [ ] **Step 1:** Drei Fälle je Aktion für: `export_abschuss_csv` (eingeloggt **und** nopriv/anonym – CSV-Inhalt ist der Golden), `ahgmh_export_settings`, `save_export_config`, `ahgmh_save_log_api_key` (Golden zeigt nur, ob die Option gesetzt ist, nicht den Wert), `save_db_config`, `ahgmh_run_migration`, `ahgmh_rollback_migration`. `ahgmh_quick_export` beendet mit `exit` (`P/admin/controllers/class-export-controller.php:232`): hier nur die Fehlerpfade (Nonce, Recht) per PHPUnit; Erfolgspfad in Task 11 per HTTP.
- [ ] **Step 2:** Goldens erzeugen, PASS, Commit `test: AJAX-Referenz Export und Einstellungen`.

### Task 8: Admin-Seiten, Dashboard-Widget, REST

**Files:** Create `tests/phpunit/admin/AdminPagesTest.php`, `tests/phpunit/frontend/RestTest.php`, Goldens

- [ ] **Step 1:** `AdminPagesTest`: als `admin`, `do_action('admin_menu')`, je Seite und Tab `$hook = get_plugin_page_hookname($slug, $parent)`, `$_GET['page']`/`$_GET['tab']` setzen, `ob_start(); do_action($hook);` → Golden `admin-<slug>-<tab>`. Seiten: `abschussplan-hgmh`, `abschussplan-hgmh-data` (alle Tabs aus `render_data_management`), `abschussplan-hgmh-wildarten` (`config`, `jagdbezirke`, je mit `wildart=Rotwild` und `wildart=Rehwild Süd`), `abschussplan-hgmh-import`, `abschussplan-hgmh-settings` (`database`, `logging`, `migrations`). Dashboard-Widget: `do_action('wp_dashboard_setup')`, Callback aus `$wp_meta_boxes` ausführen → Golden.
- [ ] **Step 2:** `RestTest`: jede Route aus Task 3 mit GET bzw. passender Methode als `anonym`, `besucher`, `obmann_rot`, `admin` über `rest_do_request()` → Golden aus Status + `AHGMH_Test_Normalizer::json`.
- [ ] **Step 3:** Goldens erzeugen, PASS, Commit `test: Referenz Admin-Seiten, Widget, REST`.

### Task 9: Zählungen, Limits, Berechtigungen, alte Datenformate

**Files:** Create `tests/phpunit/frontend/DataReadsTest.php`; Move `P/tests/test-ist-counts.php` → Inhalt nach `tests/phpunit/frontend/IstCountsTest.php` (PHPUnit-Form), alte Datei löschen

- [ ] **Step 1:** Golden je Wildart (inkl. „Rehwild Süd“) und Meldegruppe/Jagdbezirk für: `get_category_counts`, `get_applicable_limits`, `get_applicable_limit`, `get_meldegruppen_limits`, `get_hegegemeinschaft_limit`, `get_wildart_limit_mode`, `get_public_summary_data`, `get_status_counts_by_species`, `ahgmh_get_status_badge_fallback` für 0/79/80/95/110 %. `AHGMH_Permissions_Service`: für jeden Fixture-Benutzer und jede Wildart die zugewiesene Meldegruppe und Rollenprüfungen (öffentliche statische Methoden der Klasse) → ein Golden.
- [ ] **Step 2:** Test `test_dashboard_counts_relative_to_today`: legt in der Transaktion drei Meldungen mit `current_time('mysql')` und eine im Vormonat an und prüft `count_submissions_this_month() === 3 + <Fixtures im laufenden Monat>` und `count_submissions_last_month()` per Zahl (kein Golden).
- [ ] **Step 3:** PASS, Commit `test: Referenz Zählungen, Limits, Berechtigungen inkl. alter Formate`.

### Task 10: Upgrade-Pfad

**Files:** Create `bin/test-upgrade.sh`, `tests/upgrade/seed-2.5.1.php`, `tests/upgrade/read-check.php`, `tests/golden/upgrade/`

**Interfaces:** Consumes Testumgebung (Task 1).

- [ ] **Step 1:** `tests/upgrade/seed-2.5.1.php` (WP-CLI `eval-file`) legt Daten so an, wie 2.5.1 sie speichert (Code der ZIP `wp-content/plugins/250921_abschussplan-hgmh_V2_5_1.zip` aus Commit 322ed26 lesen). `read-check.php` gibt `dump_state()`-gleichen Text plus Ausgaben von `[abschuss_summary species="Rotwild"]`, `[abschuss_table]` (als `admin`) und die Zählungen aus Task 9 aus.
- [ ] **Step 2:** `bin/test-upgrade.sh`: frische WP-7.1.5-Installation im `php`-Container (eigene DB `upgrade`), Plugin 2.5.1 aus `git show 322ed26:<zip>` installieren + aktivieren (falls 2.5.1 unter PHP 8.4 abbricht: diesen Schritt mit `PHP_VERSION=7.4`, im Commit vermerken), seed, dann Plugin-Ordner durch `git archive ebf1e29` ersetzen → `read-check` = A; dann durch Arbeitsstand ersetzen → `read-check` = B; `diff A B` muss leer sein. Variante 2: nach dem Wechsel auf ebf1e29 zusätzlich alle Migrationen ausführen (`AHGMH_Migration_Manager` wie `ajax_run_migration`), dann A/B. Beide Varianten getrennt in `tests/golden/upgrade/` ablegen.
- [ ] **Step 3:** `bin/test-upgrade.sh` → Exit 0 (A = B in beiden Varianten). Commit `test: Upgrade-Pfad 2.5.1 → Ausgangsstand → Arbeitsstand`.

### Task 11: Dev-Instanz und HTTP-Prüfung

**Files:** Create `compose.dev.yml`, `bin/dev-seed.sh`, `bin/http-check.sh`, `tests/golden/http/`; Delete `docker-compose.yml`

**Interfaces:** Consumes `AHGMH_Test_Fixtures::seed()` (per `wp eval-file`, ohne PHPUnit; die Fixture-Klasse darf dafür keine PHPUnit-Klassen benötigen).

- [ ] **Step 1:** `compose.dev.yml` (`name: pr25-dev`, `wordpress:7.1.5-php8.4-apache` auf `127.0.0.1:18425:80`, `WP_DEBUG`+`WP_DEBUG_LOG` an, Plugin aus `P/` gemountet, `cli`-Dienst `wordpress:cli-php8.4`, keine weiteren Ports). `bin/dev-seed.sh`: WP installieren (URL `http://localhost:18425`), Plugin aktivieren, Fixtures laden, eine Seite je Shortcode anlegen, für `admin`/`obmann_rot`/`besucher` Zufallspasswörter setzen und nach `.dev-credentials` (600, gitignored) schreiben.
- [ ] **Step 2:** `bin/http-check.sh`: per curl als `admin` einloggen; jede Admin-Seite/jeden Tab aus Task 8 und jede Shortcode-Seite abrufen → Status 200 erwartet; `ahgmh_quick_export` und öffentlichen `export_abschuss_csv`-Link abrufen → mit `tests/golden/http/*.csv` vergleichen; Verifizierungslink einer `pending_email`-Meldung → Status/Weiterleitung mit Golden vergleichen; am Ende `wp-content/debug.log` auf Einträge mit `abschussplan-hgmh` prüfen → muss leer sein (Review Focus 2). Exit 0 nur wenn alles passt.
- [ ] **Step 3:** `docker compose -f compose.dev.yml up -d && bin/dev-seed.sh && bin/http-check.sh` → Exit 0 (Goldens beim ersten Mal mit `AHGMH_GOLDEN_UPDATE=1`). Gefundene Deprecations unter PHP 8.4 in eine Liste `docs/superpowers/plans/deprecations.md` schreiben (werden in Phase C/D behoben). Danach `docker compose -f compose.dev.yml stop`.
- [ ] **Step 4:** Commit `test: Dev-Instanz (127.0.0.1:18425) und HTTP-Prüfung`.

**Phase-A-Abschluss:** `bin/test.sh php84 all`, `bin/test.sh php74 all`, `bin/test-upgrade.sh`, `bin/http-check.sh` grün. Ab hier gilt jede Golden-Änderung als Fehler, außer in Task 14.

---

## Phase B – Entfernen

### Task 12: Tote Dateien und tote Methoden

**Files:** Delete `P/admin/class-admin-controller.php`, `P/admin/controllers/class-{dashboard,data,settings,schedule,compliance}-controller.php`, `P/admin/services/class-{pdf,scheduler,email}-service.php`, `P/admin/services/class-limits-service.php` (wenn ohne Aufrufer), `P/admin/wildarten/index.php`, `P/admin/assets/admin-modern-legacy.js`, `P/admin/assets/admin-reports.css`, `P/assets/css/pdf-styles.css`, `P/templates/pdf/`, `P/INSTALL-DOMPDF.md`, `P/composer.json` (nur noch für dompdf/classmap da), `P/tests/fixtures/`; Modify `P/abschussplan-hgmh.php` (require-Zeilen der gelöschten Dateien)

- [ ] **Step 1:** Für jede Datei vor dem Löschen `grep -rn` nach Dateiname, Klassenname und `'<methodenname>'`-Callbacks in `P/` – Fund außerhalb toter Dateien → Datei bleibt, im Commit vermerken.
- [ ] **Step 2:** Löschen, `bin/test.sh php84 all` → PASS, Goldens unverändert (die Klassen `AHGMH_Dashboard_Controller` usw. werden hier nur entfernt; Task 15–19 legen sie neu an).
- [ ] **Step 3:** Tote Methoden in lebenden Klassen entfernen. Startliste (je Methode nochmals auf String-Callbacks, Inline-JS und Templates prüfen): `AHGMH_Admin_Page_Modern::{ajax_add_jagdbezirk, ajax_edit_jagdbezirk, ajax_delete_jagdbezirk, ajax_dashboard_stats, ajax_quick_export, ajax_export_data, ajax_load_meldegruppen_limits, ajax_load_wildart_meldegruppen, ajax_save_wildart_meldegruppen, ajax_save_meldegruppe_limits, ajax_toggle_meldegruppe_custom_limits, ajax_create_wildart, ajax_delete_wildart, ajax_load_wildart_config, ajax_save_wildart_categories, ajax_save_limits, generate_csv_content, get_available_years, render_categories_settings, render_districts_settings, render_meldegruppen_settings, render_migrations, render_obmann_management, render_species_settings}` (nur die, die nicht über `add_action` registriert sind – mit Task-3-Golden abgleichen), `AHGMH_Form_Handler::{get_category_allow_exceeding, get_meldegruppen_category_allow_exceeding, get_meldegruppen_category_limits}`, `AHGMH_Database_Handler::{clear_wildart_jagdbezirke, get_status_badge, set_wildart_limit_mode, is_assoc_array}` (nur wenn privat/ungenutzt; öffentliche bleiben bis Task 24 als Fassade), `AHGMH_Table_Display::pagination_html`. Danach erneut auf Methoden prüfen, die nur von gelöschten Methoden aufgerufen wurden.
- [ ] **Step 4:** `bin/test.sh php84 all` → PASS ohne Golden-Änderung. Commit `refactor: tote Dateien und Methoden entfernt`.

### Task 13: HTML-Mail-Zweig entfernen

**Files:** Delete `P/includes/services/class-moderation-service.php` (`HGMH_Moderation_Service`), `P/includes/services/class-email-service.php`, `P/templates/email/`, `P/tests/test-moderation-service-e2e.php`, `P/tests/test-helper-public-form.php`, `P/tests/integration-test-public-form.md`, `P/tests/sql-queries-reference.sql`, `P/tests/README.md`; Modify `P/abschussplan-hgmh.php`

- [ ] **Step 1:** Prüfen: kein Aufruf von `HGMH_Moderation_Service`/`AHGMH_Email_Service`/`templates/email` außerhalb dieser Dateien. Kein `class_alias` nötig (nur der gelöschte Test nutzte den Namen).
- [ ] **Step 2:** Löschen, `bin/test.sh php84 all` → PASS ohne Golden-Änderung (Mails in Task 5 kommen aus `AHGMH_Moderation_Service`/Verification-Service). Commit `refactor: ungenutzten HTML-Mail-Zweig entfernt`.

### Task 14: Funktionslose und schädliche Teile entfernen

**Files:** Modify `P/admin/class-admin-page-modern.php`, `P/includes/class-form-handler.php`, `P/admin/controllers/class-{wildart,jagdbezirk,export}-controller.php`, betroffene Templates/JS; Delete `P/admin/controllers/class-limits-controller.php`; Modify Goldens (eigener Commit); Modify `P/CHANGELOG.md` (Abschnitt „Unveröffentlicht – Entfernt“)

- [ ] **Step 1: Test für den Zielzustand schreiben** – `tests/phpunit/admin/RemovedTest.php::test_removed_actions_are_not_registered` mit genau dieser Liste (35):
  `ahgmh_add_category ahgmh_add_species ahgmh_change_wildart ahgmh_danger_action ahgmh_delete_category ahgmh_delete_species ahgmh_edit_category ahgmh_edit_obmann_assignment ahgmh_get_migration_status ahgmh_load_jagdbezirk_limits ahgmh_load_wildart_jagdbezirke ahgmh_rename_table ahgmh_save_category_settings ahgmh_save_jagdbezirk_limits ahgmh_save_species_default_limits ahgmh_toggle_wildart_specific ahgmh_assign_jagdbezirk_meldegruppe ahgmh_assign_jagdbezirk_meldegruppen ahgmh_get_jagdbezirke ahgmh_get_jagdbezirk_meldegruppen ahgmh_get_jagdbezirk_statistics ahgmh_export_data ahgmh_export_filtered ahgmh_get_export_options ahgmh_save_meldegruppe_limits ahgmh_toggle_meldegruppe_custom_limits delete_all_jagdbezirke delete_jagdbezirk load_species_limits save_categories save_jagdbezirk save_species save_species_limits test_db_connection update_jagdbezirk`
  (`assertFalse(has_action("wp_ajax_$a"))` und `has_action("wp_ajax_nopriv_$a")`), plus `test_admin_ui_has_no_dead_controls`: Golden-freie Prüfung, dass die Ausgaben der Einstellungsseite (Tab `database`) und von `[abschuss_admin]` als `admin` weder `sqlite` noch `postgres` (case-insensitiv), noch `rename_table`/`new_table_name`, noch die Danger-Zone-Buttons (Markup aus `ajax_danger_action`-Umfeld, z. B. `delete_all_submissions`) enthalten.
- [ ] **Step 2:** Lauf → FAIL.
- [ ] **Step 3:** Handler, Registrierungen und zugehörige UI entfernen: DB-Typ-Auswahl SQLite/PostgreSQL samt Verbindungstest, Tabellen-Umbenennen-Formular, Danger-Zone-Buttons. Prüfen, ob `save_db_config`/Option `abschuss_db_config` danach noch irgendwo gelesen wird – wenn nein, Formular und Handler `save_db_config` ebenfalls entfernen und die Aktion in die Liste aufnehmen; die Option bleibt in der DB unangetastet. Für die 35 Aktionen vorher je einmal `grep -rnE "['\"]<aktion>['\"]|action=<aktion>"` in `P/` (inkl. Inline-JS) → kein Treffer.
- [ ] **Step 4:** `bin/test.sh php84 all` → nur erwartete Golden-Abweichungen (Registrierungen, Einstellungsseite, `[abschuss_admin]`-Shortcode, Tests der entfernten Aktionen). Diese Tests aus Task 5–7 löschen, betroffene Goldens mit `AHGMH_GOLDEN_UPDATE=1` neu schreiben, Diff jeder Golden-Datei lesen: nur entfernte Elemente fehlen. Dann alle Tests PASS.
- [ ] **Step 5:** CHANGELOG-Abschnitt „Entfernt“ mit allen Aktionen und UI-Elementen. Zwei Commits: `refactor: funktionslose AJAX-Aktionen und Bedienelemente entfernt` und `test: Referenzen nach Entfernen funktionsloser Teile (gewollt laut Design)`.

---

## Phase C – Admin-Seite zerlegen

Für jeden Task gilt: Methoden **verschieben, nicht umschreiben**; Strings, HTML, Nonce-/Capability-Prüfungen bleiben
wörtlich. Der Menüeintrag in `add_admin_menu` zeigt danach auf den Controller (`array($controller, 'render_page')`),
die Menü-Reihenfolge bleibt. Controller werden in `Abschussplan_HGMH::init_admin()` instanziiert und registrieren ihre
AJAX-Aktionen im Konstruktor. Verifikation je Task: `bin/test.sh php84 all` → PASS **ohne** Golden-Änderung; danach
Commit `refactor(admin): <Bereich> in eigenen Controller`. Deprecations aus `deprecations.md`, die im verschobenen Code
liegen, im selben Task beheben (Ausgabe unverändert).

### Task 15: Daten-Seite und Meldungen → `AHGMH_Submissions_Controller`

**Files:** Create `P/admin/controllers/class-submissions-controller.php`, `P/admin/views/class-submissions-view.php`; Modify `P/admin/class-admin-page-modern.php`, `P/abschussplan-hgmh.php`

**Interfaces:** Produces `AHGMH_Submissions_Controller::__construct()`, `render_page(): void` (Callback für `abschussplan-hgmh-data`); `AHGMH_Submissions_View::render_table(array $args): void`.

- [ ] **Step 1:** Verschieben: `render_data_management`, `render_submissions_table`, `delete_submissions_by_daterange` (falls noch genutzt), `ajax_delete_submission`, `ajax_get_submission_data`, `ajax_edit_submission`, `ajax_admin_get_jagdbezirke_by_meldegruppe`, `ajax_admin_approve_submission`, `ajax_admin_reject_submission`.
- [ ] **Step 2:** Tests PASS ohne Golden-Änderung, Commit.

### Task 16: Einstellungen → `AHGMH_Settings_Controller`

**Files:** Create `P/admin/controllers/class-settings-controller.php`, `P/admin/views/class-settings-view.php`; Modify wie oben

**Interfaces:** Produces `AHGMH_Settings_Controller::render_page(): void` (Slug `abschussplan-hgmh-settings`).

- [ ] **Step 1:** Verschieben: `render_settings`, `render_database_settings` (Rest nach Task 14), `render_logging_settings`, `ajax_save_log_api_key`, `render_migrations_tab`, `ajax_run_migration`, `ajax_rollback_migration`, `get_plugin_info`, `render_plugin_info`, `render_shortcode_reference`, `ajax_export_settings`, `ajax_save_export_config`. `page-migrations.php` bleibt View.
- [ ] **Step 2:** Tests PASS, Commit.

### Task 17: Dashboard und Widget → `AHGMH_Dashboard_Controller`

**Files:** Create `P/admin/controllers/class-dashboard-controller.php`; Modify `P/admin/views/class-dashboard-view.php`, `P/admin/services/class-dashboard-service.php`

**Interfaces:** Produces `AHGMH_Dashboard_Controller::render_page(): void` (Slug `abschussplan-hgmh`), `add_dashboard_widget(): void` (Hook `wp_dashboard_setup`).

- [ ] **Step 1:** Verschieben: `render_dashboard`, `get_dashboard_stats`, `get_species_progress`, `render_species_progress`, `render_recent_activity`, `render_species_status`, `add_dashboard_widget`, `render_dashboard_widget`, `render_dashboard_widget_config`, `get_last_wus_info`, `get_last_submission_info`. Datenbeschaffung in `AHGMH_Dashboard_Service`, HTML in `AHGMH_Dashboard_View`; Duplikate mit dem vorhandenen Service/View zusammenführen, wenn sie dieselbe Ausgabe liefern (Goldens beweisen es). **Achtung:** `P/admin/assets/modules/dashboard.js` ruft `ahgmh_dashboard_stats` auf, die Aktion ist heute aber nicht registriert (nur im toten, in Task 12 gelöschten Controller gleichen Namens) – WordPress antwortet `0`. Der neue Controller registriert sie **nicht** (Registrierungs-Golden schützt das); in `CLAUDE.md` unter „Bekannte Lücken“ notieren (Task 26).
- [ ] **Step 2:** Tests PASS, Commit.

### Task 18: Wildarten-Seite, Limits, Export-Seite

**Files:** Modify `P/admin/controllers/class-wildart-controller.php`, `P/admin/views/class-wildart-view.php`, `P/admin/controllers/class-export-controller.php`; Create `P/admin/views/class-limits-view.php`, `P/admin/views/class-export-view.php`

**Interfaces:** Produces `AHGMH_Wildart_Controller::render_page(): void` (Slug `abschussplan-hgmh-wildarten`), `AHGMH_Export_Controller::render_page(): void` (Slug `abschussplan-hgmh-import`), `AHGMH_Limits_View::render(string $wildart): void`.

- [ ] **Step 1:** Verschieben: `render_wildarten_page`, `render_wildart_config`, `render_wildart_detail`, `render_jagdbezirke_settings`, `render_jagdbezirke_table`, `copy_global_jagdbezirke_to_wildarten`, `copy_wildart_jagdbezirke_to_global`, `get_default_categories`, `get_wildart_overview_stats` → Wildart-Controller/-View; `render_limits_config`, `get_ist_values_for_limits_fallback` → `AHGMH_Limits_View`; `render_import`, `render_admin_csv_export` → Export-Controller/-View.
- [ ] **Step 2:** Tests PASS, Commit.

### Task 19: Obmänner → `AHGMH_Obmann_Controller`

**Files:** Create `P/admin/controllers/class-obmann-controller.php`, `P/admin/views/class-obmann-view.php`

- [ ] **Step 1:** Verschieben: `ajax_get_meldegruppen_for_wildart`, `ajax_assign_obmann_meldegruppe`, `ajax_remove_obmann_assignment`, `ajax_reset_all_assignments`, `ajax_get_obmann_assignments`, `get_obmann_assignments`, `render_obmann_assignments_table` (+ jeweilige Aufrufer umstellen).
- [ ] **Step 2:** Tests PASS, Commit.

### Task 20: Admin-Seite verschlanken

**Files:** Modify `P/admin/class-admin-page-modern.php`

- [ ] **Step 1:** Test `tests/phpunit/admin/StructureTest.php::test_admin_page_is_slim`: Zeilenzahl von `P/admin/class-admin-page-modern.php` < 500 und kein `wp_ajax_` darin. Lauf → FAIL, falls noch Reste.
- [ ] **Step 2:** Übrig bleiben nur `__construct`, `add_admin_menu`, `enqueue_admin_scripts`. Assets werden nur hier eingebunden.
- [ ] **Step 3:** `bin/test.sh php84 all` → PASS, Goldens unverändert. Commit.

---

## Phase D – Datenbank-Handler aufteilen

Regeln für jeden Task: SQL wörtlich übernehmen. Aufrufer im Plugin auf das Repository umstellen. Die öffentliche Methode im
`AHGMH_Database_Handler` bleibt als einzeilige Weiterleitung mit `@deprecated`-Docblock (Grund: erreichbar über
`abschussplan_hgmh()->database`). Gibt es im Repository schon eine Methode für dieselbe Aufgabe, zuerst einen temporären
Test schreiben, der beide auf den Fixtures vergleicht; nur bei gleichem Ergebnis zusammenführen, sonst beide unter klaren
Namen behalten und im Docblock den Unterschied nennen. Verifikation je Task: alle Tests PASS ohne Golden-Änderung,
`bin/test-upgrade.sh` grün; Commit `refactor(db): <Bereich> ins Repository`.

### Task 21: Jagdbezirke → `AHGMH_Jagdbezirk_Repository`

- [ ] **Step 1:** Verschieben: `get_jagdbezirke`, `get_active_jagdbezirke`, `insert_jagdbezirk`, `update_jagdbezirk`, `delete_jagdbezirk`, `delete_all_jagdbezirke`, `get_wildart_jagdbezirke`, `save_wildart_jagdbezirk`, `save_global_jagdbezirk`, `clear_global_jagdbezirke`, `get_jagdbezirke_by_meldegruppe`. Abgleich mit vorhandenen `get_all`, `create`, `update`, `delete`, `get_by_meldegruppe`.
- [ ] **Step 2:** Tests PASS, Upgrade grün, Commit.

### Task 22: Wildarten und Meldegruppen-Konfiguration → `AHGMH_Wildart_Repository` / `AHGMH_Meldegruppe_Repository`

- [ ] **Step 1:** Wildart: `save_wildart`, `delete_wildart`, `save_wildart_categories`, `save_wildart_meldegruppen`, `get_wildart_overview_stats`, `check_wildart_has_submissions`. Meldegruppe: `is_wildart_specific_enabled`, `set_wildart_specific_mode`, `get_meldegruppen_for_wildart`, `get_global_meldegruppen`, `meldegruppe_exists_for_wildart`, `save_meldegruppen_config`, `get_all_meldegruppen`.
- [ ] **Step 2:** Tests PASS, Upgrade grün, Commit.

### Task 23: Limits → neues `AHGMH_Limits_Repository`

**Files:** Create `P/includes/repositories/class-limits-repository.php`

**Interfaces:** Produces `final class AHGMH_Limits_Repository` mit den unten genannten Methoden in unveränderter Signatur.

- [ ] **Step 1:** Verschieben: `meldegruppe_has_custom_limits`, `get_meldegruppen_limits`, `get_meldegruppen_allow_exceeding`, `save_meldegruppen_limits`, `toggle_meldegruppe_custom_limits`, `get_applicable_limits`, `get_applicable_limit`, `save_meldegruppen_limit`, `save_hegegemeinschaft_limit`, `get_hegegemeinschaft_limit`, `get_wildart_limit_mode`, `set_wildart_limit_mode` (falls in Task 12 nicht entfernt). Die Ausweichwege auf das alte Options-System bleiben vollständig.
- [ ] **Step 2:** Tests PASS (Task 9 deckt „Rehwild Süd“ über altes System ab), Upgrade grün, Commit.

### Task 24: Meldungen, Zählungen, Zusammenfassung

**Files:** Modify `P/includes/repositories/class-submission-repository.php`; Create `P/includes/services/class-summary-service.php`

**Interfaces:** Produces `AHGMH_Summary_Service::get_public_summary_data(...)` (Signatur wie heute im Handler); `AHGMH_Submission_Repository::COUNTED_STATUSES` und `counted_status_sql(string $alias = 's'): string` (aus ebf1e29, unverändert; `AHGMH_Database_Handler::COUNTED_STATUSES` bleibt als Verweis auf die Repository-Konstante).

- [ ] **Step 1:** Ins Repository: `insert_submission`, `get_submissions`, `get_submission_by_id`, `count_submissions`, `count_submissions_this_month`, `count_active_users`, `count_submissions_by_species_category`, `delete_submission`, `update_submission`, `delete_submissions_by_species`, `get_category_counts`, `get_submissions_by_species`, `count_submissions_by_species`, `get_submissions_by_species_and_meldegruppe`, `count_submissions_by_species_and_meldegruppe`, `get_submissions_by_meldegruppe`, `count_submissions_by_meldegruppe`, `check_wus_exists`, `delete_all_submissions`, `count_submissions_by_species_category_meldegruppe`, `count_submissions_this_month_by_status`, `count_submissions_last_month`, `get_status_counts_by_species`. In den Service: `get_public_summary_data`.
- [ ] **Step 2:** `AHGMH_Database_Handler` enthält danach nur Schema (`create_table`, `create_meldegruppen_config_table`, `create_meldegruppen_limits_table`, `get_table_name`, `cleanup_database`) und Weiterleitungen. Test `StructureTest::test_database_handler_is_facade`: jede öffentliche Nicht-Schema-Methode hat ≤ 3 Zeilen Rumpf.
- [ ] **Step 3:** Tests PASS, Upgrade grün, Commit.

---

## Phase E – Einstieg, Doku, Release

### Task 25: Hauptdatei verschlanken

**Files:** Create `P/includes/class-plugin.php`, `P/includes/functions.php`; Modify `P/abschussplan-hgmh.php`

**Interfaces:** Produces Konstante `AHGMH_PLUGIN_FILE` (= `__FILE__` der Hauptdatei); `Abschussplan_HGMH` nutzt sie für `register_activation_hook`/`register_deactivation_hook` (sonst greift die Aktivierung nicht mehr – Rauchtest aus Task 1 und Upgrade-Test prüfen das).

- [ ] **Step 1:** Klasse `Abschussplan_HGMH` nach `class-plugin.php`, `ahgmh_get_status_badge_fallback` und `abschussplan_hgmh()` nach `functions.php`. Hauptdatei: Header, Konstanten, geordnete `require_once`-Liste (gemeinsam / nur Admin wie heute), Start. Ziel < 100 Zeilen.
- [ ] **Step 2:** Alle Tests, Upgrade, `bin/http-check.sh` grün. Commit `refactor: Hauptdatei auf Laden und Start reduziert`.

### Task 26: Doku und Repo aufräumen

**Files:** Create `CLAUDE.md`, `docs/archiv/`; Modify `README.md`, `P/API-DOCUMENTATION.md`, `.gitignore`; Delete `AGENT.md`, `wp-content/plugins/*.zip`, `.arc/*.php`; Move `.arc/*.md`, `ANFORDERUNGEN.md`, `wordpress_plugin_konzept.md`, `P/{DB-UPGRADE-TESTING,PERFORMANCE-VERIFICATION,MODERATION_TEST_SCENARIOS}.md`, `P/docs/AJAX-SECURITY-GUIDE.md` → `docs/archiv/` (je Datei: veraltet → Archiv; noch zutreffend → aktualisieren und behalten); `P/JWT-SETUP.md` nur behalten, wenn JWT-Code existiert. `.claude_settings.json`, `.vscode/`, `app-assets/` nicht anfassen.

- [ ] **Step 1:** `README.md` (deutsch): Zweck, Shortcodes mit Attributen, Rollen, Installation per ZIP, Anforderungen (PHP 7.4+, WP 5.0+, getestet 8.4/7.1.5), keine SQLite/PostgreSQL-Aussage, Entwicklung (Tests, Dev-Instanz, ZIP). `CLAUDE.md` (≤ 80 Zeilen): Aufbau, feste Verträge, `bin/test.sh`, Goldens-Regel, Dev-Instanz + Tunnel, ZIP bauen, Host-Regeln. `API-DOCUMENTATION.md`: REST-Routen laut Task-3-Golden.
- [ ] **Step 2:** Prüfung: `grep -rniE "sqlite|postgres|version 3\.0|debug(-db)?\.php" README.md CLAUDE.md P/*.md` → nur Treffer im CHANGELOG-Rückblick. `git ls-files '*.zip'` → leer.
- [ ] **Step 3:** Commit `docs: Doku auf echten Stand, Altlasten ins Archiv, Plugin-ZIPs aus dem Baum`.

### Task 27: ZIP-Bau, Version 26.12.0, Übersetzungen

**Files:** Create `bin/build-zip.sh`; Modify `P/abschussplan-hgmh.php` (Header `Version: 26.12.0`, `Tested up to: 7.1`, Beschreibung ohne „Version 3.0“), `AHGMH_PLUGIN_VERSION` = `'26.12.0'`, `P/CHANGELOG.md` (Abschnitt 26.12.0: Geändert = IST-Zählung; Entfernt = Task 14; Intern = Tests, Aufteilung), `README.md`, `P/languages/abschussplan-hgmh.pot`

- [ ] **Step 1:** `bin/build-zip.sh` → `dist/abschussplan-hgmh-<Version aus Header>.zip`, Wurzelordner `abschussplan-hgmh/`, nur Laufzeitdateien (`*.php`, `admin/assets`, `assets`, `frontend/assets`, `languages`, `templates`, `CHANGELOG.md`); ohne `tests/`, `docs/`, `.gitignore`, `*.md` außer CHANGELOG. Prüfung im Skript: `unzip -l` enthält `abschussplan-hgmh/abschussplan-hgmh.php` und keine Pfade mit `/tests/`; `php -l` (PHP 7.4-Container) über alle PHP-Dateien der ZIP.
- [ ] **Step 2:** Version setzen; `AHGMH_DB_VERSION` bleibt `'12'` (Test in `StructureTest::test_db_version_unchanged`).
- [ ] **Step 3:** `.pot` per `wp i18n make-pot` neu erzeugen. msgid-Vergleich alt (ebf1e29) gegen neu: neue msgids = keine; weggefallene msgids nur aus Task 12–14 (Liste in Commit-Nachricht). `de_DE.po` unverändert lassen, wenn keine neuen msgids.
- [ ] **Step 4:** Alle Goldens unverändert (Version ist normalisiert). Commit `release: 26.12.0 – Aufräumen`.

### Task 28: Abschlussprüfung und Übergabe

- [ ] **Step 1:** `bin/test.sh php84 all`, `bin/test.sh php74 all`, `bin/test-upgrade.sh` → alle Exit 0. `git diff ebf1e29 -- tests/golden` zeigt nur die Änderungen aus Task 14.
- [ ] **Step 2:** Dev-Instanz starten, `bin/dev-seed.sh`, `bin/http-check.sh` → Exit 0, `debug.log` ohne Plugin-Einträge. Johannes den Tunnel nennen: `ssh -L 18425:127.0.0.1:18425 dockeradmin@<host>` → `http://localhost:18425/wp-admin` (Zugang aus `.dev-credentials` nur auf Nachfrage anzeigen – sind reine Dev-Passwörter). Johannes klickt Formular, Tabelle mit Moderation, Zusammenfassung, Admin-Seiten, Export durch. Danach `docker compose -f compose.dev.yml stop`.
- [ ] **Step 3:** `bin/build-zip.sh` → ZIP-Pfad an Johannes. Zahlen für den Bericht: Zeilen `class-admin-page-modern.php` und `class-database-handler.php` vorher/nachher, Anzahl Tests, entfernte Dateien.
- [ ] **Step 4:** Weiter mit dem `/aenderung`-Ablauf ab „Branch sichern“ (Push `refactor`, Rückfrage Merge).

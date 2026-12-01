# Aufräumen Abschussplan HGMH – Design

Stand 2026-12-01 · Branch `refactor` · Ausgangsstand `main` 322ed26 (v26.4.1) + Fix `fix/ist-zaehlung-status`
(per cherry-pick übernommen, ebf1e29)

## Warum

Das Plugin ist in gut einem Jahr schnell gewachsen und mehrfach umgebaut worden (v2 → v3 → v26.x, zuletzt
Funktionen entfernt). Johannes will es **weiterentwickeln**; dafür muss der Code erst aufgeräumt werden.
Für die Nutzer (Besucher, Obmann, Vorstand, Admin) bleibt **die Bedienung gleich**. Aufräumen steht im Vordergrund,
neue Funktionen kommen später auf dem aufgeräumten Stand.

## Ziele

1. **Sicherheitsnetz:** automatische Tests, die das heutige Verhalten festhalten und auch für die Weiterentwicklung
   bleiben (PHPUnit mit WordPress-Testumgebung, lauffähig in Docker auf dem Host).
2. **Tote Teile raus:** Dateien, Klassen, Assets und Abhängigkeiten, die nicht mehr geladen oder benutzt werden.
3. **Doppelungen auflösen:** je Aufgabe genau eine Klasse und genau eine Registrierung je AJAX-Aktion.
4. **Monolithen zerlegen:** `admin/class-admin-page-modern.php` (5.472 Zeilen, 34 AJAX-Handler, ~40 Render-Methoden)
   und `includes/class-database-handler.php` (2.319 Zeilen, ~75 öffentliche Methoden) auf die vorhandene Struktur
   verteilen (Controller, Services, Views, Repositories), sodass man Dinge nach Fachbereich wiederfindet.
5. **Doku stimmt:** README, Agenten-Doku und CHANGELOG beschreiben, was der Code wirklich tut.
6. **Auslieferung:** reproduzierbar gebaute ZIP als Ergebnis, Version 26.12.0.

## Nicht-Ziele

- Keine neuen Funktionen, keine Änderung an Oberfläche, Texten, Abläufen oder Rechten.
- Kein neues Datenbankschema, keine Migration, `AHGMH_DB_VERSION` bleibt `12`.
- Keine neue PHP- oder WordPress-Mindestversion, keine Namespaces/PSR-4-Umstellung, kein Austausch von Bootstrap
  oder der CDN-Einbindung, kein Umbau des JavaScripts über das Entfernen toter Dateien hinaus.
- Kein Neuschreiben (Ansatz C, verworfen).

## Anti-Ziele (wäre ein Fehlschlag, auch wenn der Code schöner ist)

- Eine vorhandene Installation verhält sich nach dem Update anders (andere Zahlen, andere HTML-Ausgabe, andere
  JSON-Antworten, verlorene Einstellungen, Fehlermeldungen, die es vorher nicht gab).
- Daten in der bestehenden Datenbank werden verändert oder sind nicht mehr lesbar – auch Daten in alten Formaten
  aus früheren Plugin-Versionen.
- Ein Umbauschritt, der sich nicht durch Tests belegen lässt.

Gewollte Verhaltensänderungen in diesem Release, sonst keine:

1. Der übernommene Fix der IST-Zählung (`COUNTED_STATUSES`, Commit ebf1e29). Die Tests halten das Verhalten
   **mit** diesem Fix fest.
2. Erreichbare, aber funktionslose oder schädliche Teile fallen weg (Entscheidung Johannes, siehe unten):
   nirgends aufgerufene AJAX-Aktionen, die Schein-Auswahl SQLite/PostgreSQL samt immer erfolgreichem
   Verbindungstest, die Aktion zum Umbenennen der Meldungstabelle, Buttons ohne Funktion (Danger-Zone ohne JS).
   In der Admin-Oberfläche und im Shortcode `[abschuss_admin]` verschwinden dadurch genau diese Elemente.

## Ausgangslage (Befund vom 01.12.2026)

- ~40.000 Zeilen PHP/JS/CSS im Plugin `wp-content/plugins/abschussplan-hgmh/`. Einstieg `abschussplan-hgmh.php`
  lädt alles per `require_once`, Admin-Teile nur bei `is_admin()` (gilt auch für `admin-ajax.php`).
- 8 Shortcodes (`abschuss_form`, `abschuss_form_public`, `abschuss_table`, `abschuss_summary`,
  `abschuss_summary_table`, `abschuss_admin`, `abschuss_limits`, `ahgmh_submissions`), rund 81 wirksam registrierte
  `wp_ajax`-Aktionen (davon ~35 von keinem JS/Template des Plugins aufgerufen), REST-API
  (`includes/class-rest-api.php`), Migrationen per `glob()` in `includes/class-migration-manager.php`.
- Tabellen heißen `wp_hgmh_*` (z. B. `hgmh_meldegruppen_limits`, `hgmh_eigenjagdbezirke`), Optionen `ahgmh_*`.
- **Keine automatischen Tests.** In `tests/` liegen Skripte für `wp eval-file` und Anleitungen für Handtests.
- **Vermutlich tot** (nirgends geladen oder nie instanziiert, Reste der im April entfernten
  Berichte/PDF/Scheduler/Compliance-Funktionen):
  `admin/class-admin-controller.php` (lädt dieselben Assets wie die Admin-Seite) und die nur von ihm instanziierten
  `admin/controllers/class-dashboard-controller.php`, `class-data-controller.php`, `class-settings-controller.php`;
  `admin/controllers/class-schedule-controller.php`, `admin/controllers/class-compliance-controller.php`,
  `admin/services/class-pdf-service.php`, `admin/services/class-scheduler-service.php`,
  `admin/services/class-email-service.php` (zweite Klasse `AHGMH_Email_Service`, nicht geladen),
  `admin/wildarten/index.php`, `admin/assets/admin-modern-legacy.js`, `admin/assets/admin-reports.css`,
  `assets/css/pdf-styles.css`, `templates/pdf/*`, `templates/email/*` (siehe HTML-Mail-Zweig),
  `INSTALL-DOMPDF.md`, `dompdf/dompdf` in `composer.json`. **Nicht** tot, obwohl kein Dateiname darauf verweist:
  `uninstall.php` (WordPress ruft es auf), `migrations/*.php` (per `glob()` geladen).
- **HTML-Mail-Zweig (tot):** `HGMH_Moderation_Service` (`includes/services/class-moderation-service.php`) wird
  geladen, aber nur von `tests/test-moderation-service-e2e.php` benutzt; mit ihm hängen
  `includes/services/class-email-service.php` (`AHGMH_Email_Service`) und alle Vorlagen in `templates/email/`.
  Die echten Mails sind Klartext aus `AHGMH_Moderation_Service` (`admin/services/`) und
  `includes/class-verification-service.php`.
- **Doppelt:** zwei Moderations-Services (siehe oben; wirksam ist `AHGMH_Moderation_Service`, benutzt von
  Admin-Seite und Tabellen-Shortcode). Die Export-Aktionen sind nur einmal wirksam registriert
  (`AHGMH_Export_Controller`; die Zeilen in der Admin-Seite sind auskommentiert). Admin-Assets werden zusätzlich
  im toten Admin-Controller eingebunden.
- **Funktionslos oder schädlich, aber erreichbar:** Auswahl SQLite/PostgreSQL in den Datenbank-Einstellungen
  (auch über `[abschuss_admin]`), Verbindungstest meldet bei PostgreSQL immer Erfolg; `ahgmh_rename_table`
  benennt die Meldungstabelle um, obwohl der Name fest im Code steht; Danger-Zone-Buttons ohne JS;
  ~35 AJAX-Aktionen ohne Aufrufer (z. B. `test_db_connection`, `delete_all_jagdbezirke`, `save_species`,
  `ahgmh_danger_action`).
- **Ausweichwege für alte Daten:** Obmann-Zuweisungen in vier alten User-Meta-Formaten, Limits im alten
  Options-System, Migrationen 001–004 (`hgmh_db_schema_version`).
- **Rollen:** Vorstand und Admin sind im Code beide `manage_options`; `frontend/templates/table.php` prüft
  zusätzlich `moderate_submissions`, die das Plugin selbst nie vergibt (könnte ein Rollen-Plugin vergeben).
- **Doku verspricht, was es nicht gibt:** SQLite/PostgreSQL-Unterstützung (kein Code dafür), „Version 3.0“ im
  Plugin-Header und in `AGENT.md`, Verweise auf `debug.php`/`debug-db.php`.
- **Repo:** ~9,6 MB Plugin-ZIPs in `wp-content/plugins/*.zip` im Git, Debug-PHP und alte Konzepte in `.arc/`,
  `.auto-claude`-Reste, `docker-compose.yml` mit Ports 3306/8080/8081 auf allen Schnittstellen (kollidiert auf dem
  Host mit dem NPM-Tunnel auf 8080).

## Ansätze

| | Ansatz | Abwägung |
|---|---|---|
| **A** | **Schrittweise umbauen hinter Charakterisierungstests** | Großer Anfangsaufwand für Tests; danach jeder Schritt belegbar, Struktur gut für Weiterentwicklung. **Gewählt.** |
| B | Nur entrümpeln (tote Teile, Doppelungen, Doku, grobe Tests) | Schnell und risikoarm, aber die 5.472-Zeilen-Klasse bleibt – genau dort würde weiterentwickelt. |
| C | Neu aufsetzen (Namespaces, PHP 8, neue Architektur) | Kein Aufräumen mehr; ohne Produktivdaten nicht nachweisbar gleich. Verworfen. |

Johannes hat am 01.12.2026 Ansatz A gewählt.

## Entschieden (von Johannes)

- Ziel: aufräumen, Bedienung bleibt gleich, Datenbank kompatibel; danach weiterentwickeln.
- Ansatz A.
- Produktiv läuft das Plugin in einer **fremden WordPress-Installation**; Johannes lädt die ZIP selbst hoch.
  Ausrollen im Sinne dieses Projekts endet bei der fertigen ZIP.
- Der Fix `fix/ist-zaehlung-status` wird in den Refactor übernommen (erledigt).
- Keine Frist.
- Erreichbare, aber funktionslose oder schädliche Teile: **alles raus** (AJAX-Aktionen ohne Aufrufer,
  Schein-DB-Auswahl, Tabellen-Umbenennung, Buttons ohne Funktion).
- Stand der Produktivinstallation ist **nicht genau bekannt** → ungünstigster Fall: alle Ausweichwege für alte
  Datenformate bleiben erhalten und werden getestet, dazu ein Upgrade-Test aus alten Versionen.
- HTML-Mail-Zweig: **löschen** (bleibt in der Git-Historie).

## Design

### Feste Verträge (dürfen sich nicht ändern)

Alles, was eine bestehende Installation oder ein Browser von außen sieht:

Ausnahme: die oben unter „Gewollte Verhaltensänderungen“ genannten Teile, die wegfallen.

- Tabellennamen und -schema (`wp_hgmh_*`), Optionsnamen (`ahgmh_*`, `hgmh_*`), User-Meta-Schlüssel (auch die
  alten Formate, die nur noch gelesen werden), Transients, Cron-Hooks.
- Shortcode-Namen und -Attribute, AJAX-Aktionsnamen, Nonce-Namen und -Aktionen, Capability-Prüfungen
  (einschließlich `moderate_submissions`),
  REST-Routen, Admin-Menü-Slugs und Seiten-URLs, Namen der per `wp_localize_script` übergebenen JS-Objekte.
- Erzeugte HTML-Ausgabe (Shortcodes, Admin-Seiten, E-Mails), JSON-Antworten, CSV-Exporte.
- Übersetzbare Zeichenketten (msgids) und Text-Domain – beim Verschieben von Code Wortlaut nicht ändern.
- Klassennamen, auf die Code außerhalb des Plugins zugreifen könnte, bleiben per `class_alias` erhalten, wenn sie
  wegfallen (z. B. `HGMH_Moderation_Service`). Builder-Entscheidung, ob ein Name das braucht.
- **Produktiv laufen PHP 8.4 und WordPress 7.1.5** (Angabe Johannes, 01.12.2026). Diese Kombination ist die
  maßgebliche Testumgebung; Referenzdateien werden dort erzeugt.
- Laut Header weiter lauffähig ab PHP 7.4 / WordPress 5.0: zusätzlich ein Testlauf mit PHP 7.4 und der neuesten
  WordPress-Version, die PHP 7.4 noch unterstützt, sowie `php -l` aller Dateien unter 7.4. Header
  `Tested up to` auf 7.1.
- Deprecation-Hinweise, die unter PHP 8.4 / WordPress 7.1 auftreten, werden beim Aufräumen beseitigt, sofern sich
  die Ausgabe dabei nicht ändert (Entscheidung Claude).

### Schritt 0 – Test- und Dev-Umgebung

- `compose.test.yml` (Projektname `pr25-test`): Datenbank (MySQL 8.0 wie bisher im Repo) und ein PHP-CLI-Container
  mit WP-CLI, Composer, PHPUnit 9.6 + `yoast/phpunit-polyfills` und der WordPress-Testbibliothek. Keine
  veröffentlichten Ports. Ein Befehl startet alle Tests (z. B. `bin/test.sh [php74|php82]`).
- `docker-compose.yml` ersetzen durch eine Dev-Instanz mit eigenem Projektnamen (`pr25-dev`), Ports nur auf
  `127.0.0.1` und freien Portnummern; Plugin aus dem Arbeitsverzeichnis gemountet; Beispieldaten per WP-CLI-Skript.
- Test-Abhängigkeiten nur in `require-dev`; nichts davon gelangt in die ZIP.

### Schritt 1 – Charakterisierungstests (vor jeder Code-Änderung)

Tests werden auf dem Stand **vor dem Umbau** (ebf1e29) geschrieben und müssen dort grün sein. Feste
Beispieldaten (Wildarten, Kategorien, Meldegruppen, Jagdbezirke, Limits beider Modi, Meldungen in allen Status,
Benutzer je Rolle Besucher/Obmann/Vorstand/Admin, ein Benutzer nur mit `moderate_submissions`, anonym).
Zusätzlich Beispieldaten in **alten Formaten**: Obmann-Zuweisungen in allen vier alten Meta-Formaten, Limits im
alten Options-System.

Teile, die laut Entscheidung wegfallen, bekommen keine Charakterisierungstests; stattdessen prüft ein Test nach
dem Entfernen, dass sie nicht mehr registriert bzw. nicht mehr in der Ausgabe sind.

- **Schema:** nach Aktivierung `SHOW CREATE TABLE` aller Plugin-Tabellen und die Liste der angelegten Optionen
  als Referenzdatei. Schützt die Datenbank-Kompatibilität.
- **Registrierungen:** Liste aller Shortcodes, AJAX-Aktionen (mit Handler-Klasse egal, aber genau einem wirksamen
  Handler), REST-Routen, Admin-Menüseiten, eingebundenen Skripte/Styles je Seite.
- **AJAX:** je Aktion mindestens: ohne Nonce/ohne Recht → heutige Fehlerantwort; mit Recht → heutige Antwort
  (JSON) und heutige Datenbankwirkung. Gilt auch für die doppelt registrierten Export-Aktionen – der Test legt
  fest, welcher Handler heute wirklich antwortet.
- **Ausgaben als Referenzdateien (Golden Master):** HTML jedes Shortcodes je Rolle, jede Admin-Seite/jeder Tab,
  CSV-Exporte, E-Mails (über `pre_wp_mail` abgefangen), REST-Antworten. Veränderliche Teile (Nonces, Zeitstempel,
  IDs) werden vor dem Vergleich normalisiert.
- **Zählungen und Limits:** IST-Werte, Limits, Status-Badges, Zusammenfassungsdaten aus dem Datenbank-Handler.
- **Alte Datenformate:** Lesen der alten Obmann- und Limit-Formate liefert dieselben Ergebnisse wie heute.
- **Upgrade-Pfad:** in der Testumgebung Plugin 2.5.1 (ZIP aus der Git-Historie) installieren, Daten anlegen,
  auf 26.4.1 aktualisieren, dann auf den Arbeitsstand; danach Schema, Migrationsstand und gelesene Daten
  vergleichen. Läuft als eigener, langsamerer Testlauf (nicht bei jedem Commit nötig, aber vor dem Release).
- Vorhandenes `tests/test-ist-counts.php` in PHPUnit überführen; die übrigen `wp eval-file`-Skripte und
  Handtest-Anleitungen nur behalten, wenn sie etwas abdecken, das PHPUnit nicht abdeckt
  (`test-moderation-service-e2e.php` testet den toten `HGMH_Moderation_Service` und fällt mit ihm weg).

Referenzdateien werden einmal auf ebf1e29 erzeugt und danach nur bei bewusster, begründeter Änderung
neu geschrieben (eigener Commit mit Begründung).

### Schritt 2 – Tote Teile entfernen

Jede Datei aus der Liste oben vor dem Entfernen prüfen (kein `require`, kein dynamisches Laden, kein Hook, keine
Referenz in JS/Templates). Abhängigkeit `dompdf/dompdf` und `INSTALL-DOMPDF.md` entfernen, wenn der PDF-Teil tot ist.
Tote Methoden innerhalb lebender Klassen ebenfalls, soweit sicher erkennbar (keine Hook-Registrierung, kein Aufruf,
auch nicht per String-Callback).

Dazu (Entscheidung Johannes):

- HTML-Mail-Zweig komplett: `HGMH_Moderation_Service`, `includes/services/class-email-service.php`,
  `templates/email/*`, `tests/test-moderation-service-e2e.php`.
- AJAX-Aktionen ohne Aufrufer im Plugin-JS/-Templates (Liste beim Entfernen im Commit festhalten).
- Schein-Auswahl SQLite/PostgreSQL samt Verbindungstest, `ahgmh_rename_table`, Danger-Zone-Buttons ohne JS –
  in Admin-Seite und `[abschuss_admin]`. Gespeicherte Optionen dazu bleiben unangetastet in der Datenbank.
- Alles Entfernte im CHANGELOG unter „Entfernt“ aufführen.

### Schritt 3 – Doppelungen auflösen

- Ein Moderations-Service: `AHGMH_Moderation_Service` bleibt (nach Schritt 2 ohnehin der einzige).
- Überschneidungen zwischen Datenbank-Handler und Repositories siehe Schritt 5.
- Prüfen, dass jede AJAX-Aktion genau eine wirksame Registrierung hat, und Assets nur an einer Stelle eingebunden
  werden (nach Entfernen des Admin-Controllers erwartet).

### Schritt 4 – Admin-Seite zerlegen

`class-admin-page-modern.php` wird zur schlanken Klasse, die Menüs registriert und an Controller/Views
weitergibt (Richtwert: unter 500 Zeilen). AJAX-Handler wandern nach Fachbereich in Controller
(`admin/controllers/`), Geschäftslogik in Services, HTML in Views/Templates. Vorhandene Controller und Services
werden weiterverwendet, nicht parallel neu angelegt. Bereich für Bereich, je Bereich ein Commit mit grünen Tests.

### Schritt 5 – Datenbank-Handler aufteilen

Methoden von `AHGMH_Database_Handler` nach Fachbereich in die vorhandenen Repositories
(Submission, Wildart, Meldegruppe, Jagdbezirk; Limits ggf. neues Repository) verschieben, Aufrufer umstellen.
SQL und Ergebnisse bleiben gleich. Ob `AHGMH_Database_Handler` als dünne Fassade bleibt oder verschwindet,
entscheidet der Builder (öffentlich erreichbar über `abschussplan_hgmh()->database` – bei Wegfall Fassade behalten).
Überschneidungen zwischen Handler und Repositories (gleiche Aufgabe, zwei Implementierungen) auf eine reduzieren.

### Schritt 6 – Laden und Einstieg

Hauptdatei auf Konstanten, Laden und Start reduzieren. Laden weiter ohne Composer-Laufzeit (ZIP enthält kein
`vendor/`): entweder geordnete `require_once`-Liste oder kleiner eigener Autoloader – Builder-Entscheidung.

### Schritt 7 – Doku und Repo

- `README.md`, `CHANGELOG.md` (Eintrag 26.12.0), Plugin-Header-Beschreibung, `API-DOCUMENTATION.md` auf echten Stand;
  falsche Versprechen raus.
- `AGENT.md` durch eine kurze `CLAUDE.md` ersetzen: Aufbau, Tests starten, Dev-Instanz, ZIP bauen, feste Verträge.
- `.arc/`, `.auto-claude`-Reste, Debug-Skripte: entfernen oder nach `docs/archiv/` verschieben (Builder-Entscheidung
  je Datei; nichts mit Fachwissen ersatzlos löschen).
- Plugin-ZIPs aus dem Arbeitsbaum entfernen (bleiben in der Git-Historie; **keine** Umschreibung der Historie).
- `bin/build-zip.sh` baut `dist/abschussplan-hgmh-<version>.zip` nur mit Laufzeitdateien (ohne Tests, Docs,
  Dev-Dateien); `dist/` in `.gitignore`.

### Schritt 8 – Abschluss

- Alle Tests grün unter PHP 8.4 + WordPress 7.1.5 und unter PHP 7.4; Upgrade-Pfad-Test grün; `php -l` aller Dateien unter 7.4.
- Version 26.12.0 in Header, Konstante, README, CHANGELOG; `AHGMH_DB_VERSION` unverändert `12`.
- `.pot` neu erzeugen; msgids müssen gleich bleiben (Diff prüfen).
- Dev-Instanz mit Beispieldaten starten, Johannes klickt sich per SSH-Tunnel durch (Formular, Tabelle mit
  Moderation, Zusammenfassung, Admin-Seiten, Export).
- ZIP bauen; Johannes installiert sie selbst.

### Fertig, wenn

- Charakterisierungstests decken Schema, Registrierungen, alle verbleibenden AJAX-Aktionen, alle Shortcodes,
  Admin-Seiten, Exporte, E-Mails, REST und alte Datenformate ab und sind auf dem Ausgangsstand wie auf dem
  Endstand grün – ohne geänderte Referenzdateien außer für die bewusst entfernten Teile (einzeln committet,
  mit Begründung).
- Upgrade-Pfad 2.5.1 → 26.4.1 → 26.12.0 getestet.
- Keine toten Dateien, keine doppelten Klassen, keine funktionslosen Bedienelemente, jede AJAX-Aktion genau
  einmal registriert und von der Oberfläche benutzt.
- Admin-Seite und Datenbank-Handler aufgeteilt (Richtwert Admin-Seite < 500 Zeilen).
- Doku stimmt, ZIP gebaut, Johannes hat die Dev-Instanz angesehen.

## Rahmen auf dem Host

- Arbeit nur im Worktree `/srv/dev/pr25_one/.worktrees/refactor`, kleine Commits auf `refactor`.
- Docker nur mit eigenen Projektnamen (`pr25-test`, `pr25-dev`), Ports nur `127.0.0.1`; Images dürfen gezogen,
  aber nichts gelöscht oder per `prune` aufgeräumt werden. Container nach Gebrauch stoppen.
- Keine Produktivdaten vorhanden; alle Tests mit erzeugten Beispieldaten.

## Dem Builder überlassen

Reihenfolge der Bereiche in Schritt 4/5, Zuschnitt der Controller/Repositories, Normalisierung der
Referenzdateien, Fassade oder nicht beim Datenbank-Handler, Autoloader oder `require_once`, Umgang mit Dateien in
`.arc/`, welche Altnamen per `class_alias` erhalten bleiben.

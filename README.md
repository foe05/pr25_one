# Abschussplan HGMH

WordPress-Plugin für Hegegemeinschaften: Abschussmeldungen erfassen, moderieren, auswerten und exportieren – mit
Kontingenten (Limits) je Wildart, Kategorie und Meldegruppe.

- **Version:** 26.12.0 (Änderungen siehe `wp-content/plugins/abschussplan-hgmh/CHANGELOG.md`).
- **Anforderungen:** PHP 7.4 oder neuer, WordPress 5.0 oder neuer. Getestet mit PHP 8.4 und WordPress 7.1.5
  (sowie PHP 7.4).
- **Datenbank:** ausschließlich die WordPress-Datenbank (MySQL/MariaDB). Tabellen `wp_hgmh_*`.
- **Lizenz:** GPL v3 oder neuer.

## Installation

1. ZIP-Datei des Plugins (`bin/build-zip.sh` erzeugt `dist/abschussplan-hgmh-26.12.0.zip`) in WordPress unter *Plugins → Installieren → Plugin hochladen* hochladen und aktivieren.
2. Beim Aktivieren und beim ersten Aufruf nach einem Update legt das Plugin fehlende Tabellen an (Schemaversion 12).
   Daten aus älteren Versionen werden dabei **nicht** übernommen: die Datenmigrationen 001–004 laufen nur über den
   Knopf „Ausfuehren“ je Migration unter *Abschussplan → Einstellungen → Migrationen*. Vor dem Update einer
   2.x-Installation `docs/bekannte-luecken.md`, Abschnitt DATEN (Punkte 1 und 2), lesen.
3. Unter *Abschussplan → Einrichtung* Wildarten, Kategorien, Meldegruppen und Jagdbezirke anlegen, unter
   *Abschussplan → Meldungen/Einstellungen* Limits und Obleute pflegen.

## Rollen

| Rolle | Wer | Rechte |
| --- | --- | --- |
| Besucher | nicht angemeldet | Zusammenfassung ansehen, öffentliches Formular mit E-Mail-Bestätigung |
| Obmann | angemeldeter Benutzer mit Meldegruppen-Zuweisung je Wildart | Meldungen für die zugewiesene Wildart erfassen und die Tabelle sehen |
| Vorstand | Benutzer mit `manage_options` (Administrator) | alles, inkl. Admin-Seiten, Einstellungen, Export |
| Moderator | Benutzer mit der Capability `moderate_submissions` | sieht die Moderations-Bedienelemente, Freigeben/Ablehnen wird aber vom Handler verweigert (siehe `docs/bekannte-luecken.md`, Fachlich) |

## Shortcodes

| Shortcode | Attribute | Zweck |
| --- | --- | --- |
| `[abschuss_form species="Rotwild"]` | `species` (Pflicht) | Meldeformular für angemeldete Benutzer |
| `[abschuss_form_public species="Rotwild"]` | `species` (Pflicht) | Öffentliches Formular mit E-Mail-Verifizierung |
| `[abschuss_table]` | `limit` (20), `page` (1), `species`, `status` (Standard `email_verified,pending_approval`) | Tabelle mit Moderation (Freigeben/Bearbeiten/Ablehnen) |
| `[ahgmh_submissions]` | `limit` (10), `page` (1) | Einfache Meldungsliste |
| `[abschuss_summary]` | `species`, `meldegruppe` (beide optional) | Zusammenfassung Ist/Soll, öffentlich |
| `[abschuss_summary_table]` | `limit` (10), `page` (1), `species`, `meldegruppe` | Übersichtstabelle |
| `[abschuss_limits]` | `wildart` | Limits-Anzeige, nur für Vorstand |
| `[abschuss_admin]` | – | Verwaltungsansicht im Frontend, nur für Vorstand |

Hinweis: `[abschuss_limits]` liest das Attribut `wildart` (nicht `species`).

## Export

CSV-Export über *Abschussplan → Export*; der Export-Link (`admin-ajax.php?action=export_abschuss_csv`) ist **öffentlich erreichbar**, er prüft weder Anmeldung noch Nonce noch Rechte (siehe `docs/bekannte-luecken.md`, Sicherheit). Die REST-Schnittstelle ist in
`wp-content/plugins/abschussplan-hgmh/API-DOCUMENTATION.md` beschrieben.

## Bekannte Lücken

Beim Aufräumen wurde das Verhalten bewusst nicht verändert. Gefundene Fehler und Sicherheitslücken stehen in
[`docs/bekannte-luecken.md`](docs/bekannte-luecken.md) – bitte vor dem Produktiveinsatz lesen.

## Entwicklung

Siehe `CLAUDE.md`. Kurz:

- Tests: `bin/test.sh <php84|php74> <frontend|admin|ajax|all>` (Docker, Projekt `pr25-test`); Upgrade-Test:
  `bin/test-upgrade.sh`.
- Dev-Instanz: `docker compose -f compose.dev.yml -p pr25-dev up -d`, Beispieldaten `bin/dev-seed.sh`,
  Erreichbar nur auf `127.0.0.1:18425`.
- Änderungen: siehe `wp-content/plugins/abschussplan-hgmh/CHANGELOG.md`. Alte Dokumente: `docs/archiv/`.

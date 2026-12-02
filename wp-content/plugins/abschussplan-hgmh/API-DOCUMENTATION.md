# Abschussplan HGMH – REST-API

Namespace: `ahgmh/v1`, Basis-URL `https://<ihre-website>/wp-json/ahgmh/v1`. Alle Antworten sind JSON der Form
`{"success": true, "data": …}` (Listen zusätzlich mit `pagination`).

Die Routen sind durch `tests/golden/admin/registrations-rest.txt` festgeschrieben.

## Authentifizierung

Das Plugin bringt **keine eigene Anmeldung** mit (kein JWT). Geschützte Routen prüfen nur `is_user_logged_in()`,
also die normale WordPress-Authentifizierung: Anmelde-Cookie mit Header `X-WP-Nonce` (`wp_create_nonce('wp_rest')`)
oder Anwendungspasswörter (HTTP Basic). Nicht angemeldet: Fehler `rest_forbidden`, HTTP 401.

## Routen

| Route | Methode | Zugriff | Zweck |
| --- | --- | --- | --- |
| `/info` | GET | anonym | Plugin-Name, Version, API-Version, Site, Features |
| `/species` | GET | anonym | Wildarten |
| `/summary` | GET | anonym | Ist/Soll-Zusammenfassung; Parameter `species`, `meldegruppe` |
| `/submissions` | GET | anonym | Meldungen ohne interne Notiz; `species`, `meldegruppe`, `page` (1), `per_page` (20) |
| `/categories` | GET | anonym | Kategorien; `species` |
| `/jagdbezirke` | GET | anonym | Jagdbezirke je Meldegruppe; `species` |
| `/submissions` | POST | angemeldet | Meldung anlegen |
| `/submissions/my` | GET | angemeldet | eigene Meldungen; `page`, `per_page` |
| `/user/profile` | GET | angemeldet | Rolle (`obmann`/`vorstand`), Rechte |
| `/export` | GET | angemeldet | alle Meldungen als JSON; `species`, `from_date`, `to_date`, `format` (nur `json`) |

### GET /submissions

Liefert nur **freigegebene** Meldungen (`approved_only`). Felder je Eintrag: `id`, `species`, `date`, `category`,
`wus` (WUS-Nummer), `jagdbezirk`, `meldegruppe`, `created_at`; die interne Notiz wird nicht ausgegeben. Dazu
`pagination` (`current_page`, `per_page`, `total_items`, `total_pages`). Die Route ist anonym lesbar, Jagdbezirk und
WUS-Nummer sind also öffentlich (siehe `docs/bekannte-luecken.md`, Sicherheit).

### POST /submissions

Pflicht: `species`, `date` (nicht in der Zukunft), `category` (muss zur Wildart gehören), `jagdbezirk`.
Optional: `wus` (7-stellig, 1000000–9999999), `bemerkung`, `interne_notiz`.
Fehler: `invalid_date`, `invalid_category`, `invalid_wus`, `duplicate_wus` (WUS-Nummer schon vergeben) (HTTP 400),
`not_authenticated` (401), `submission_failed` (500, Speichern fehlgeschlagen).

## Bekannte Eigenheiten (Verhalten bewusst unverändert)

- Anonym lesbar sind `info`, `species`, `summary`, `submissions`, `categories`, `jagdbezirke`.
- `POST /submissions` legt Meldungen für jeden angemeldeten Benutzer direkt als freigegeben an.
- `GET /export` liefert jedem angemeldeten Benutzer alle Meldungen; `format=csv` liefert weiterhin JSON.

Details: `docs/bekannte-luecken.md`.

# Status

Overdrachtsplek voor elke sessie (Claude Code, Claude-chat, Codex). Kort houden: alleen wat nu speelt. Afgerond werk staat in de releases. De repo is openbaar: geen klantnamen, klantdomeinen, inloggegevens of andere gevoelige info.

## Nu actief

Branch `dev-1.40.0`, pull request naar `main` staat open: nieuwe module Kleurprofiel P3 naar sRGB. Nog niet mergen, geen tag en geen release: eerst de snelheid hertesten.

Op een echte site getest op 28 december 2026 (WordPress 7.2, PHP 8.3, ImageMagick 7.1.2, EWWW 8.9.4) met een echte iPhone-foto van 3024 x 4032: kleuren, stand, metadata, webp, HEIC en de upload via de browser zijn goed. Omrekenen met Imagick duurde daar 16 tot 17 seconden. Daarna aangepast en nog niet op die site getest: Imagick rekent met een matrix in plaats van `profileImage()`, een foto gaat vooraf al naar de maximale maat van EWWW, `foto.heic` wordt `foto.jpg`, en de statusregel toont bij een browserupload de grote foto.

Laatste release: v1.39.1 (21 december 2026): de rapportmail en de vangnet-mail plannen nu ook een mail in voor een logregel uit de seconde van het verzenden, die eerst pas bij de volgende weigering of nooit gemaild werd. v1.37.0, v1.38.0, v1.39.0 en v1.39.1 zijn nog niet op een echte site getest.

## Volgende stap

1. Snelheid van `dev-1.40.0` hertesten op dezelfde echte site, vóór het mergen, met dezelfde iPhone-foto. Verwacht: rond 2 seconden als EWWW een maximale maat heeft, rond 6 seconden zonder. Op het tabblad Snelheid hoort "via Imagick" te staan; staat er "Imagick (profileImage)" of "GD", dan werkt de matrix daar niet. Meteen nakijken: kleuren, `foto.heic` wordt `foto.jpg`, en de statusregel na een upload via de browser.
2. Op de site met de USP-balk (template via shortcode boven de vouw) nakijken: `elementor-post-N-css` staat in de head en niet nog een keer onderaan, de widgetstijlen van icon-box ook in de head, en de statusregel op het tabblad Snelheid noemt het template. Daarna desktop-CLS vóór en na meten in PageSpeed. Ook één keer met de CSS-printmethode van Elementor op intern.
3. Op een site met het logo in header, footer en popup nakijken dat alleen het headerlogo `loading="eager"` en `skip-lazy` heeft (eerst de cache van Elementor en LiteSpeed legen).
4. Op een site met Custom Fonts Lettertype voorladen aanzetten (met het vinkje voor de kop als de kop verspringt) en vóór en na meten op desktop en mobiel.
5. Op een site waar de twijfelmail aan staat in de gaten houden of berichten met het sjabloon "Hi {Domein} {Extensie} team" nu met reden `noemt eigen domeinnaam` in de log komen, en of er geen echte berichten onterecht tussen zitten.

## Gepland

- Tijdelijke accounts: standaardtermijn van 30 dagen, per account nog aan te passen. Kleine uitbreiding van de bestaande module, die nu alleen een verloopdatum per account kent.
- Derde beveiligingsreview met Codex. Nog niet gepland, geen datum.

## Besluiten

Deze staan niet opnieuw ter discussie.

- Releases (tag + GitHub-release) maakt Claude Code, alleen vanuit de lokale sessie op de Mac.
- `main` is beschermd: alleen via een pull request, alle checks groen.
- Een branchnaam is nooit gelijk aan een tag, dus bijvoorbeeld `dev-1.37.0` en niet `1.37.0` of `v1.37.0`.
- Geen modules voor één klant.
- Geen automatische updates en geen versierapportage per site.
- Testen op een echte site, geen aparte testsite.
- `elementor_versie`, `schema_basis`, `template_css` en `kleurprofiel` staan standaard aan; `font_preload` en `rest_users` standaard uit (`rest_users` alleen aan op webshops).
- Preview-link hoort uit op live sites.
- Handmatig installeren altijd met de releasebijlage `mediamora-toolkit.zip`, niet met "Source code".

## Open vragen voor Hetty

Geen.

Laatst bijgewerkt: 28 december 2026, Claude Code (`dev-1.40.0`, Imagick sneller na test op een echte site)

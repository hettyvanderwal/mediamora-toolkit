# Status

Overdrachtsplek voor elke sessie (Claude Code, Claude-chat, Codex). Kort houden: alleen wat nu speelt. Afgerond werk staat in de releases. De repo is openbaar: geen klantnamen, klantdomeinen, inloggegevens of andere gevoelige info.

## Nu actief

Branch `dev-1.38.0` met een pull request naar `main`: nieuwe module Elementor-templates: CSS vooraan (`template_css`, tabblad Snelheid, standaard aan). Zet de CSS van templates die via `[elementor-template id="N"]` of de widget Template in pagina, single/archive-template, header of footer staan in de head in plaats van onderaan de body. Nog niet gemerged, geen release, niet op een echte site getest. Laatste release: v1.37.0 (15 december 2026), ook nog niet op een echte site getest.

## Volgende stap

1. Na groene checks: PR van `dev-1.38.0` mergen en v1.38.0 uitbrengen (tag, release, bijlage `mediamora-toolkit.zip`).
2. Op de site met de USP-balk (template via shortcode boven de vouw) nakijken: `elementor-post-N-css` staat in de head en niet nog een keer onderaan, de widgetstijlen van icon-box ook in de head, en de statusregel op het tabblad Snelheid noemt het template. Daarna desktop-CLS vóór en na meten in PageSpeed. Ook één keer met de CSS-printmethode van Elementor op intern.
3. Op een site met het logo in header, footer en popup nakijken dat alleen het headerlogo `loading="eager"` en `skip-lazy` heeft (eerst de cache van Elementor en LiteSpeed legen).
4. Op een site met Custom Fonts Lettertype voorladen aanzetten (met het vinkje voor de kop als de kop verspringt) en vóór en na meten op desktop en mobiel.

## Gepland

- Module die iPhone-foto's met een Display P3-profiel bij het uploaden omrekent naar sRGB.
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
- `elementor_versie`, `schema_basis` en `template_css` staan standaard aan; `font_preload` en `rest_users` standaard uit (`rest_users` alleen aan op webshops).
- Preview-link hoort uit op live sites.
- Handmatig installeren altijd met de releasebijlage `mediamora-toolkit.zip`, niet met "Source code".

## Open vragen voor Hetty

Geen.

Laatst bijgewerkt: 15 december 2026, Claude Code (dev-1.38.0, PR geopend)

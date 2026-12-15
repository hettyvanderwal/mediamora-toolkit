# Status

Overdrachtsplek voor elke sessie (Claude Code, Claude-chat, Codex). Kort houden: alleen wat nu speelt. Afgerond werk staat in de releases. De repo is openbaar: geen klantnamen, klantdomeinen, inloggegevens of andere gevoelige info.

## Nu actief

Branch `dev-1.37.0` met een pull request naar `main`. Laatste release: v1.36.1 (15 december 2026).

- Afbeeldingen: ruimte en voorrang: het sitelogo in de header laadt altijd direct, zodat EWWW het niet via een identieke lazy kopie in footer of popup alsnog lazy maakt.
- Lettertype voorladen: ook Custom Fonts van Elementor Pro (woff2, anders woff, ook variabele lettertypes).
- Getest met de testgevallen in `tests/`, nog niet op een echte site.

## Volgende stap

1. Pull request van `dev-1.37.0` mergen als alle checks van Controles groen zijn, daarna release v1.37.0 met de bijlage `mediamora-toolkit.zip`.
2. Op een site met het logo in header, footer en popup nakijken dat alleen het headerlogo `loading="eager"` en `skip-lazy` heeft (eerst de cache van Elementor en LiteSpeed legen).
3. Op een site met Custom Fonts Lettertype voorladen aanzetten (met het vinkje voor de kop als de kop verspringt) en vóór en na meten op desktop en mobiel.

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
- `elementor_versie` en `schema_basis` staan standaard aan; `font_preload` en `rest_users` standaard uit (`rest_users` alleen aan op webshops).
- Preview-link hoort uit op live sites.
- Handmatig installeren altijd met de releasebijlage `mediamora-toolkit.zip`, niet met "Source code".

## Open vragen voor Hetty

Geen.

Laatst bijgewerkt: 15 december 2026, Claude Code (dev-1.37.0)

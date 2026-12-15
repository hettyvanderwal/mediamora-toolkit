# Status

Overdrachtsplek voor elke sessie (Claude Code, Claude-chat, Codex). Kort houden: alleen wat nu speelt. Afgerond werk staat in de releases. De repo is openbaar: geen klantnamen, klantdomeinen, inloggegevens of andere gevoelige info.

## Nu actief

Niets actief. Op GitHub staat alleen `main`, er zijn geen open pull requests. Laatste release: v1.36.1 (15 december 2026).

## Volgende stap

1. Hetty kiest welk punt uit Gepland als eerste opgepakt wordt.
2. Daarvoor een branch `dev-<versie>` vanaf `main` en een pull request; STATUS.md bijwerken in dezelfde PR.

## Gepland

- Module die iPhone-foto's met een Display P3-profiel bij het uploaden omrekent naar sRGB.
- Derde beveiligingsreview met Codex.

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

- Tijdelijke accounts: de module bestaat al (verloopdatum per account, dagelijkse opruiming met overdracht van de content), maar heeft geen vaste standaardtermijn; de datum stel je per account in. Daarom staat het punt niet meer onder Gepland. Is een standaardtermijn, bijvoorbeeld 30 dagen, nog gewenst?
- Derde beveiligingsreview met Codex: wanneer, en over welke versie of welke onderdelen?
- Welk punt uit Gepland gaat eerst?

Laatst bijgewerkt: 15 december 2026, Claude Code

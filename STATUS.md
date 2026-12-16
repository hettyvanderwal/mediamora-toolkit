# Status

Overdrachtsplek voor elke sessie (Claude Code, Claude-chat, Codex). Kort houden: alleen wat nu speelt. Afgerond werk staat in de releases. De repo is openbaar: geen klantnamen, klantdomeinen, inloggegevens of andere gevoelige info.

## Nu actief

Niets actief. Op GitHub staat alleen `main`, er zijn geen open pull requests. Laatste release: v1.39.0 (16 december 2026): de check op de eigen domeinnaam in de anti-spam vangt nu ook de geschreven variant uit sjablonen als "Hi {Domein} {Extensie} team" (`Hi Voorbeeld Nl team`), alleen met de extensie met een hoofdletter of in hoofdletters. v1.37.0, v1.38.0 en v1.39.0 zijn nog niet op een echte site getest.

## Volgende stap

1. Op de site met de USP-balk (template via shortcode boven de vouw) nakijken: `elementor-post-N-css` staat in de head en niet nog een keer onderaan, de widgetstijlen van icon-box ook in de head, en de statusregel op het tabblad Snelheid noemt het template. Daarna desktop-CLS vóór en na meten in PageSpeed. Ook één keer met de CSS-printmethode van Elementor op intern.
2. Op een site met het logo in header, footer en popup nakijken dat alleen het headerlogo `loading="eager"` en `skip-lazy` heeft (eerst de cache van Elementor en LiteSpeed legen).
3. Op een site met Custom Fonts Lettertype voorladen aanzetten (met het vinkje voor de kop als de kop verspringt) en vóór en na meten op desktop en mobiel.
4. Op een site waar de twijfelmail aan staat in de gaten houden of berichten met het sjabloon "Hi {Domein} {Extensie} team" nu met reden `noemt eigen domeinnaam` in de log komen, en of er geen echte berichten onterecht tussen zitten.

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

Laatst bijgewerkt: 16 december 2026, Claude Code (release v1.39.0, klantdomein uit de README)

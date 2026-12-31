# Status

Overdrachtsplek voor elke sessie (Claude Code, Claude-chat, Codex). Kort houden: alleen wat nu speelt. Afgerond werk staat in de releases. De repo is openbaar: geen klantnamen, klantdomeinen, inloggegevens of andere gevoelige info.

## Nu actief

Laatste release: v1.43.0 (31 december 2026): het onderdeel Google Analytics van Cookies kan ook de nieuwe Google-code plaatsen (`gtm.js`, zonder config). Getest op een echte site met CookieYes en LiteSpeed Cache: vóór toestemming en na afwijzen geen verzoek naar Google, na accepteren `gtm.js` en precies één `page_view`, het script blijft inline (ook uit de cache), geen dubbele tag naast een losse wachtcode, en de cache wordt na opslaan geleegd. De terugval voor een bestaande site zonder `ga_code` is op die site nagebootst: oude code, en de stand is gelijk aan die van vóór 1.43.0. Nog niet gezien op een tweede site die echt bijwerkt.

v1.42.0: de Formuliermonitor maakt verschil tussen één geweigerd bericht en een storing. Getest op een echte site met Elementor Pro 4.4.5, met een echt formulier en een nagebootste weigering (550 op `DATA END`): één weigering, de dagcap, 3 weigeringen achter elkaar, hersteld en de link naar de inzending. Nog niet getest: een echte weigering door een mailserver, en de terugvalverbinding van de betaalde ASE.

v1.41.0: nieuwe module Cookies: video en Analytics na toestemming (standaard uit), samen met CookieYes. Getest op twee echte sites: YouTube met CookieYes in cloud mode en losse code, en Vimeo (met en zonder autoplay) met LiteSpeed Cache, uitgestelde scripts en gastmodus, ingelogd en uitgelogd uit de cache. Daarna ook getest: Google Analytics (oude code) met LiteSpeed Cache en de Video Playlist.

v1.40.0 (Kleurprofiel P3 naar sRGB): nog niet getest met een echte HEIC van een iPhone, en op een host helemaal zonder Imagick.

v1.37.0, v1.38.0, v1.39.0 en v1.39.1 zijn nog niet op een echte site getest.

## Volgende stap

1. Op de site met de USP-balk (template via shortcode boven de vouw) nakijken: `elementor-post-N-css` staat in de head en niet nog een keer onderaan, de widgetstijlen van icon-box ook in de head, en de statusregel op het tabblad Snelheid noemt het template. Daarna desktop-CLS vóór en na meten in PageSpeed. Ook één keer met de CSS-printmethode van Elementor op intern.
2. Op een site met het logo in header, footer en popup nakijken dat alleen het headerlogo `loading="eager"` en `skip-lazy` heeft (eerst de cache van Elementor en LiteSpeed legen).
3. Op een site met Custom Fonts Lettertype voorladen aanzetten (met het vinkje voor de kop als de kop verspringt) en vóór en na meten op desktop en mobiel.
4. Op een site waar de twijfelmail aan staat in de gaten houden of berichten met het sjabloon "Hi {Domein} {Extensie} team" nu met reden `noemt eigen domeinnaam` in de log komen, en of er geen echte berichten onterecht tussen zitten.

## Gepland

- Dashboardplugin voor MainWP: `soort` en `smtp_code` per logregel tonen, zodat een geweigerd bericht daar niet op een storing lijkt.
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
- `elementor_versie`, `schema_basis`, `template_css` en `kleurprofiel` staan standaard aan; `font_preload` en `rest_users` standaard uit (`rest_users` alleen aan op webshops), net als `cookie_toestemming`.
- Preview-link hoort uit op live sites.
- Handmatig installeren altijd met de releasebijlage `mediamora-toolkit.zip`, niet met "Source code".

## Open vragen voor Hetty

Geen.

Laatst bijgewerkt: 31 december 2026, Claude Code (v1.43.0 uitgebracht)

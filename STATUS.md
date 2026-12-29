# Status

Overdrachtsplek voor elke sessie (Claude Code, Claude-chat, Codex). Kort houden: alleen wat nu speelt. Afgerond werk staat in de releases. De repo is openbaar: geen klantnamen, klantdomeinen, inloggegevens of andere gevoelige info.

## Nu actief

v1.41.0 op branch `dev-1.41.0`, PR open, nog niet mergen: nieuwe module Cookies: video en Analytics na toestemming (standaard uit). Getest op een echte site met CookieYes in cloud mode, een YouTube-video met afbeeldingsoverlay en losse code in Elementor Custom Code: vóór een keuze, na afwijzen, alleen analytisch, alles accepteren, Nederlands en Engels, ingelogd, uitgelogd en in de editor. De twee opmaakfouten daaruit (browserrand om de knop, vlak breder dan de widget op mobiel) zijn opgelost en nagemeten op een echte site, en lokaal ook met Vimeo, een playlist, de reset van Hello Elementor en een knoprand uit de kit. Nog open op een echte site: Vimeo en LiteSpeed Cache.

Laatste release: v1.40.0 (28 december 2026): nieuwe module Kleurprofiel P3 naar sRGB, die foto's in Display P3 (iPhone) bij het uploaden omrekent naar sRGB, zodat ze niet fletser worden als EWWW de metadata verwijdert. Getest op een echte site met Imagick en EWWW. Nog niet getest: een echte HEIC van een iPhone, en een host helemaal zonder Imagick.

v1.37.0, v1.38.0, v1.39.0 en v1.39.1 zijn nog niet op een echte site getest.

## Volgende stap

1. v1.41.0: Vimeo en een pagina uit de LiteSpeed-cache testen op een echte site (vóór een keuze, na afwijzen, na accepteren). Daarna mergen en releasen.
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
- `elementor_versie`, `schema_basis`, `template_css` en `kleurprofiel` staan standaard aan; `font_preload` en `rest_users` standaard uit (`rest_users` alleen aan op webshops), net als `cookie_toestemming`.
- Preview-link hoort uit op live sites.
- Handmatig installeren altijd met de releasebijlage `mediamora-toolkit.zip`, niet met "Source code".

## Open vragen voor Hetty

Geen.

Laatst bijgewerkt: 29 december 2026, Claude Code (v1.41.0 in PR)

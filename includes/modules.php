<?php
/**
 * Mediamora Toolkit, de lijst met modules.
 *
 * Staat in een eigen bestand zodat ook uninstall.php het kan laden. Dat
 * draait zonder de rest van de plugin.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/* -------------------------------------------------------------------------
 * Modules
 *
 * losse_mu:        mu-plugin die deze module vervangt
 * losse_plugin:    gewone plugin die deze module vervangt
 * merkteken:       functie of klasse die de losse versie definieert. Laadt
 *                  die al, dan blijft de module uit, anders botsen de
 *                  functienamen en ligt de site plat.
 * vereist:         plugin die aan moet staan, anders is de module niet aan
 *                  te zetten: 'woocommerce' of 'elementor_pro'.
 * thema_merkteken: functie uit testcode in functions.php van het thema.
 *                  Die laadt na de plugins, dus bij het laden van de
 *                  modules is hij nog niet te zien en laadt de module
 *                  gewoon. De module kijkt er zelf naar in zijn hooks en
 *                  doet dan niets. Na after_setup_theme telt
 *                  mm_toolkit_status() de testcode als losse versie, zodat
 *                  het instellingenscherm en de melding hem tonen.
 * tabblad:         sleutel uit mm_toolkit_tabbladen(), het tabblad waarop
 *                  de module in het instellingenscherm staat. Alleen de
 *                  indeling; aan de opgeslagen keuzes verandert niets.
 * onderhoud:       hoort bij het onderhoudspakket. Staat de schakelaar
 *                  Onderhoudsklant uit, dan laadt de module niet, ongeacht
 *                  zijn eigen schakelaar of constante.
 * ---------------------------------------------------------------------- */

/**
 * De tabbladen van het instellingenscherm, in deze volgorde. Een intern
 * tabblad is alleen te zien en op te slaan voor Mediamora zelf, zie
 * mm_toolkit_mediamora_gebruiker().
 */
function mm_toolkit_tabbladen() {
	return array(
		'snelheid'     => array( 'naam' => 'Snelheid', 'intern' => false ),
		'beveiliging'  => array( 'naam' => 'Beveiliging', 'intern' => false ),
		'vindbaarheid' => array( 'naam' => 'Vindbaarheid', 'intern' => false ),
		'webshop'      => array( 'naam' => 'Webshop', 'intern' => false ),
		'koppelingen'  => array( 'naam' => 'Koppelingen', 'intern' => false ),
		'bouw'         => array( 'naam' => 'Bouw', 'intern' => false ),
		'mediamora'    => array( 'naam' => 'Mediamora', 'intern' => true ),
	);
}

/**
 * Is dit een e-mailadres van Mediamora? Kijkt naar het domein, standaard
 * mediamora.nl, aan te passen met het filter mm_toolkit_mediamora_domein.
 * Geen subdomeinen; hoofdletters maken niet uit.
 *
 * @param string $adres
 * @return bool
 */
function mm_toolkit_mediamora_adres( $adres ) {
	$domein = strtolower( ltrim( trim( (string) apply_filters( 'mm_toolkit_mediamora_domein', 'mediamora.nl' ) ), '@' ) );
	$adres  = strtolower( (string) $adres );
	$at     = strrpos( $adres, '@' );
	return '' !== $domein && false !== $at && substr( $adres, $at + 1 ) === $domein;
}

function mm_toolkit_modules() {
	return array(
		'alt_teksten'       => array(
			'naam'            => 'Alt-teksten',
			'uitleg'          => 'Vult bij nieuwe uploads zelf een alt-tekst in, zodat Elementor geen bestandsnamen toont. Niet nodig op een academie.',
			'bestand'         => 'alt-teksten.php',
			'standaard'       => true,
			'losse_mu'        => 'mediamora-alt-teksten.php',
			'losse_plugin'    => '',
			'merkteken'       => array( 'class', 'Mediamora_Alt_Teksten' ),
			'scherm'          => '',
			'vereist'         => '',
			'thema_merkteken' => '',
			'tabblad'         => 'vindbaarheid',
			'onderhoud'       => false,
		),
		'hero_preload'      => array(
			'naam'            => 'Hero-preload',
			'uitleg'          => 'Laat de achtergrondafbeelding of slideshow van de bovenste container vooraf laden. Scheelt vooral op mobiel op de LCP. Werkt op pagina\'s en posts, en op winkel-, categorie-, blog- en zoekpagina\'s via het archieftemplate van Elementor Pro.',
			'bestand'         => 'hero-preload.php',
			'standaard'       => true,
			'losse_mu'        => 'mediamora-hero-preload.php',
			'losse_plugin'    => '',
			'merkteken'       => array(),
			'scherm'          => '',
			'vereist'         => '',
			'thema_merkteken' => '',
			'tabblad'         => 'snelheid',
			'onderhoud'       => false,
		),
		'preview_link'      => array(
			'naam'            => 'Preview-link',
			'uitleg'          => 'Klanten kijken mee op een site in onderhoudsmodus via een link, zonder inloggen. Doet niets zodra de onderhoudsmodus uit staat. Uitzetten maakt alle bestaande links ongeldig.',
			'bestand'         => 'preview-link.php',
			'standaard'       => true,
			'losse_mu'        => 'mm-preview.php',
			'losse_plugin'    => '',
			'merkteken'       => array( 'function', 'mm_preview_key' ),
			'scherm'          => '',
			'vereist'         => '',
			'thema_merkteken' => '',
			'tabblad'         => 'bouw',
			'onderhoud'       => false,
		),
		'anti_spam'         => array(
			'naam'            => 'Anti-spam',
			'uitleg'          => 'Weigert spam via Elementor Pro-formulieren. Werkt alleen als Elementor Pro actief is.',
			'bestand'         => 'anti-spam.php',
			'standaard'       => true,
			'losse_mu'        => '',
			'losse_plugin'    => 'mediamora-anti-spam-elementor/mediamora-anti-spam-elementor.php',
			'merkteken'       => array( 'function', 'mediamora_antispam_validate_form' ),
			'scherm'          => 'options-general.php?page=mediamora-antispam',
			'vereist'         => '',
			'thema_merkteken' => '',
			'tabblad'         => 'beveiliging',
			'onderhoud'       => false,
		),
		'formuliermonitor'  => array(
			'naam'            => 'Formuliermonitor',
			'uitleg'          => 'Stuurt Mediamora een melding zodra de site een e-mail niet kan versturen, en nog een als er daarna weer een mail lukt. Test elke maand de Elementor-formulieren met een mailactie en de mailroute, en meldt alleen als daar iets misgaat. Geeft de status mee met de sync van MainWP. Hoort bij het onderhoudspakket.',
			'bestand'         => 'formuliermonitor.php',
			'standaard'       => false,
			'losse_mu'        => '',
			'losse_plugin'    => 'mediamora-formuliermonitor/mediamora-formuliermonitor.php',
			'merkteken'       => array( 'function', 'mm_monitor_verwerk_fout' ),
			'scherm'          => '',
			'vereist'         => '',
			'thema_merkteken' => '',
			'tabblad'         => 'mediamora',
			'onderhoud'       => true,
		),
		'ai_bots'           => array(
			'naam'            => 'AI-bots',
			'uitleg'          => 'Houdt per maand bij welke AI-crawlers de site bezoeken, met controle of ze echt van OpenAI, Google en de andere partijen komen, en hoeveel bezoekers via een AI-antwoord binnenkomen. Hoort bij de GEO-check.',
			'bestand'         => 'ai-bots.php',
			'standaard'       => false,
			'losse_mu'        => 'mediamora-ai-bots.php',
			'losse_plugin'    => '',
			'merkteken'       => array( 'function', 'mm_aibots_lijst' ),
			'scherm'          => 'options-general.php?page=mm-aibots',
			'vereist'         => '',
			'thema_merkteken' => '',
			'tabblad'         => 'vindbaarheid',
			'onderhoud'       => false,
		),
		'rest_users'        => array(
			'naam'            => 'REST-gebruikers afschermen',
			'uitleg'          => 'Sluit /wp-json/wp/v2/users af voor bezoekers die niet zijn ingelogd, zodat inlognamen niet uit te lezen zijn. De rest van de REST API blijft werken. Alleen nodig op een webshop, want daar blokkeert "Disable REST API" in ASE de webhooks van Mollie en MyParcel. Op andere sites blijft ASE de route.',
			'bestand'         => 'rest-users.php',
			'standaard'       => false,
			'losse_mu'        => 'mediamora-rest-users.php',
			'losse_plugin'    => '',
			'merkteken'       => array( 'function', 'mm_rest_users_afschermen' ),
			'scherm'          => '',
			'vereist'         => '',
			'thema_merkteken' => '',
			'tabblad'         => 'beveiliging',
			'onderhoud'       => false,
		),
		// Geen merkteken: de losse code in functions.php verschilt per site.
		// Email Address Obfuscator van ASE kan naast de module aan blijven
		// staan; het instellingenscherm meldt dan dat die uit kan.
		'email_afschermen'  => array(
			'naam'            => 'E-mailadressen afschermen',
			'uitleg'          => 'Schermt e-mailadressen op de voorkant af voor spambots: mailto-links, zichtbare adressen en adressen in aria-label, title en alt. Bezoekers zien en kopiëren het gewone adres en mailto-links blijven werken; zonder JavaScript staat er "info [at] domein.nl". Werkt op de hele pagina, ook de header en footer van de Theme Builder, en de gecachete HTML van LiteSpeed is al afgeschermd. Scripts (ook JSON-LD), formulieren, de kop van de pagina, het beheer, de Elementor-editor, REST, feeds en uitgaande mail blijven ongemoeid. Vervangt Email Address Obfuscator van ASE; de shortcode [obfuscate] blijft werken. Bij aan- of uitzetten wordt de LiteSpeed-cache geleegd.',
			'bestand'         => 'email-afschermen.php',
			'standaard'       => false,
			'losse_mu'        => '',
			'losse_plugin'    => '',
			'merkteken'       => array(),
			'scherm'          => '',
			'vereist'         => '',
			'thema_merkteken' => '',
			'tabblad'         => 'beveiliging',
			'onderhoud'       => false,
		),
		// Geen merkteken voor de oude functions.php-code (mm_withdrawal_text,
		// mm_consent_text): die laadt pas na de plugins. De module kijkt daar
		// zelf per soort naar op init.
		'withdrawal_waiver' => array(
			'naam'            => 'Herroepingsrecht bij afrekenen',
			'uitleg'          => 'Verplichte vinkjes boven de bestelknop: bij digitale content (zoals een online cursus) stemt de koper in met directe toegang en ziet af van het herroepingsrecht, bij een dienst (zoals coaching of een consult) stemt hij in met directe uitvoering. Per product, categorie of standaard in te stellen. De tekst komt op de bestelling, in de bestelmail en in het beheer. Alleen voor webshops: zonder WooCommerce is hij niet aan te zetten. Werkt met de klassieke checkout en de Checkout-widget van Elementor, niet met het checkoutblok.',
			'bestand'         => 'withdrawal-waiver.php',
			'standaard'       => false,
			'losse_mu'        => '',
			'losse_plugin'    => '',
			'merkteken'       => array(),
			'scherm'          => 'options-general.php?page=mm-herroeping',
			'vereist'         => 'woocommerce',
			'thema_merkteken' => '',
			'tabblad'         => 'webshop',
			'onderhoud'       => false,
		),
		// De drie modules hieronder draaiden eerst als test in functions.php,
		// als closures en dus zonder merkteken. Ze herkennen die testcode zelf.
		'popup_tik'         => array(
			'naam'            => 'Mobiel menu: vroege tik',
			'uitleg'          => 'Een tik op de hamburger voordat Elementor Pro klaar is ging verloren. Deze module onthoudt de tik en opent de popup zodra Elementor Pro zover is. Is Elementor Pro na 15 seconden nog niet klaar, dan stopt hij en gaat elke tik weer gewoon door. Doet niets zonder Elementor Pro.',
			'bestand'         => 'popup-tik.php',
			'standaard'       => true,
			'losse_mu'        => '',
			'losse_plugin'    => '',
			'merkteken'       => array(),
			'scherm'          => '',
			'vereist'         => '',
			'thema_merkteken' => '',
			'tabblad'         => 'snelheid',
			'onderhoud'       => false,
		),
		'jquery_wacht'      => array(
			'naam'            => 'jQuery-wachtrem',
			'uitleg'          => 'Met jQuery uitgesteld (LiteSpeed defer) kon Elementor starten voordat Elementor Pro luisterde, waarna mobiel menu, sticky headers en Pro-formulieren die paginaweergave niet werkten. Deze module houdt jQuery.ready vast tot DOMContentLoaded, met als vangnet het load-event, zodat jQuery.ready nooit blijft hangen als het regeltje pas na DOMContentLoaded uitvoert. Doet niets als jQuery niet is uitgesteld. Gebruikt jQuery.holdReady, dat verouderd is in jQuery 3: bij een overstap naar jQuery 4 opnieuw bekijken.',
			'bestand'         => 'jquery-wacht.php',
			'standaard'       => true,
			'losse_mu'        => '',
			'losse_plugin'    => '',
			'merkteken'       => array(),
			'scherm'          => '',
			'vereist'         => '',
			'thema_merkteken' => '',
			'tabblad'         => 'snelheid',
			'onderhoud'       => false,
		),
		'quic_cloud'        => array(
			'naam'            => 'QUIC.cloud en kritieke CSS',
			'uitleg'          => 'Aanzetten als de kritieke CSS van LiteSpeed via QUIC.cloud wordt ingericht. Laat QUIC.cloud terugbellen ondanks "REST API uitschakelen" in ASE, meldt het als #elementor-device-mode in de CCSS-allowlist ontbreekt (met een knop om het toe te voegen) en haalt de noscript-regel van EWWW Lazy Load uit de kritieke CSS, zodat lazy-load-afbeeldingen niet onzichtbaar blijven. Doet niets zonder LiteSpeed Cache.',
			'bestand'         => 'quic-cloud.php',
			'standaard'       => false,
			'losse_mu'        => '',
			'losse_plugin'    => '',
			'merkteken'       => array(),
			'scherm'          => '',
			'vereist'         => '',
			'thema_merkteken' => '',
			'tabblad'         => 'snelheid',
			'onderhoud'       => false,
		),
		'schema_basis'      => array(
			'naam'            => 'Schema op alle pagina\'s',
			'uitleg'          => 'Zorgt dat Rank Math de gegevens van het bedrijf (Organization, WebSite en WebPage) ook op gewone pagina\'s en berichten zet, niet alleen op de homepage. Nodig als het standaardschema voor pagina\'s in Rank Math op "Geen" staat. Voegt geen Article-schema toe en verandert niets op categorie- en tagpagina\'s. Doet niets zonder Rank Math.',
			'bestand'         => 'schema-basis.php',
			'standaard'       => true,
			'losse_mu'        => '',
			'losse_plugin'    => '',
			'merkteken'       => array(),
			'scherm'          => '',
			'vereist'         => '',
			'thema_merkteken' => '',
			'tabblad'         => 'vindbaarheid',
			'onderhoud'       => false,
		),
		'afbeelding_ruimte' => array(
			'naam'            => 'Afbeeldingen: ruimte en voorrang',
			'uitleg'          => 'Geeft afbeeldingen van Elementor met een eigen uitsnede (uploads/elementor/thumbs) de echte width en height, zodat de pagina niet verspringt als EWWW de bovenste afbeeldingen niet lazyloadt. Afbeeldingswidgets in de bovenste sectie van de pagina of het Theme Builder-template laden direct (loading="eager" en skip-lazy), want daar staat vaak de LCP. In de header laadt alleen het sitelogo direct, zodat het niet de placeholder overneemt van een identieke kopie in footer of popup die EWWW wel lazyloadt; de rest van de header, footer, popups en loop-items blijven zoals ze zijn. Zet geen fetchpriority, dat doet Hero-preload. Na aanzetten de cache van Elementor en LiteSpeed legen.',
			'bestand'         => 'afbeelding-ruimte.php',
			'standaard'       => true,
			'losse_mu'        => '',
			'losse_plugin'    => '',
			'merkteken'       => array(),
			'scherm'          => '',
			'vereist'         => '',
			'thema_merkteken' => 'mm_ig_elementor_img_attrs',
			'tabblad'         => 'snelheid',
			'onderhoud'       => false,
		),
		// Standaard aan: doet alleen iets bij een foto met een P3-profiel. De
		// knop voor bestaande afbeeldingen draait nooit vanzelf.
		'kleurprofiel'      => array(
			'naam'            => 'Kleurprofiel P3 naar sRGB',
			'uitleg'          => 'Rekent foto\'s met het kleurprofiel Display P3 (iPhone en veel andere toestellen) bij het uploaden om naar sRGB, voordat WordPress de verkleinde versies maakt en EWWW optimaliseert. Zonder deze stap worden ze fletser zodra GD of EWWW het profiel weghaalt. EWWW kan de metadata, met de GPS-gegevens, dus gewoon blijven verwijderen. Geldt voor JPEG, PNG en WebP, en voor HEIC als de server dat kan lezen (dat wordt een JPEG). Andere profielen blijven ongemoeid. Zonder Imagick wordt het origineel meteen verkleind naar de maximale maat van WordPress. Bestaande afbeeldingen zijn onder de tabel om te zetten.',
			'bestand'         => 'kleurprofiel.php',
			'standaard'       => true,
			'losse_mu'        => '',
			'losse_plugin'    => '',
			'merkteken'       => array(),
			'scherm'          => '',
			'vereist'         => '',
			'thema_merkteken' => '',
			'tabblad'         => 'snelheid',
			'onderhoud'       => false,
		),
		// Standaard aan: er komen geen bestanden bij, dezelfde CSS komt alleen
		// in de head in plaats van onderaan de pagina.
		'template_css'      => array(
			'naam'            => 'Elementor-templates: CSS vooraan',
			'uitleg'          => 'Een Elementor-template dat via de shortcode [elementor-template id="…"] of de widget Template in een pagina of Theme Builder-template staat, krijgt zijn CSS van Elementor pas onderaan de pagina. Staat zo\'n template boven de vouw, zoals een USP-balk, dan wordt hij eerst zonder opmaak getekend en verspringt hij zodra de CSS binnen is (CLS, die PageSpeed vaak aan de webfonts toeschrijft). Deze module zet de CSS van die templates, en van templates één niveau dieper, vooraf in de head. Kijkt in de pagina of het Theme Builder-template van single of archive, en in de header en footer. Alleen gepubliceerde templates. Er komen geen bestanden bij: dezelfde CSS komt alleen eerder, ook als Elementor de CSS intern in de pagina zet. Doet niets zonder Elementor Pro. Bij aan- of uitzetten wordt de LiteSpeed-cache geleegd.',
			'bestand'         => 'template-css.php',
			'standaard'       => true,
			'losse_mu'        => '',
			'losse_plugin'    => '',
			'merkteken'       => array(),
			'scherm'          => '',
			'vereist'         => '',
			'thema_merkteken' => '',
			'tabblad'         => 'snelheid',
			'onderhoud'       => false,
		),
		'font_preload'      => array(
			'naam'            => 'Lettertype voorladen',
			'uitleg'          => 'Laadt het bestand van het tekstlettertype uit de Elementor-kit vooraf, in het gewicht en de stijl van de kit, zodat de alinea\'s niet opnieuw worden opgemaakt als het lettertype binnenkomt. Dat scheelt layout shift (CLS). Eén bestand, om niet te concurreren met de CSS en de hero-preload. Werkt met Google Fonts die Elementor lokaal heeft staan (het woff2-bestand van de latin-subset) en met Custom Fonts van Elementor Pro (woff2, anders woff, alleen uit de eigen uploadsmap); doet niets bij een systeemlettertype. Staat standaard uit, want een font-preload maakt de eerste weergave iets trager: alleen aanzetten als PageSpeed een layout shift door een webfont laat zien, en vóór en na meten.',
			'bestand'         => 'font-preload.php',
			'standaard'       => false,
			'losse_mu'        => '',
			'losse_plugin'    => '',
			'merkteken'       => array(),
			'scherm'          => '',
			'vereist'         => '',
			'thema_merkteken' => '',
			'tabblad'         => 'snelheid',
			'onderhoud'       => false,
		),
		'elementor_versie'  => array(
			'naam'            => 'Elementor: oude versies tegenhouden',
			'uitleg'          => 'Voorkomt dat een oud tabblad van de Elementor-editor nieuwer werk overschrijft. Elk document krijgt bij het openen een vingerafdruk van de opgeslagen inhoud. Is het document daarna veranderd, door iemand anders, in een ander tabblad of via Novamira, REST of WP-CLI, dan weigert Elementor het opslaan met de melding om eerst te herladen. Geldt voor pagina\'s, berichten, templates, popups, header, footer en de site-instellingen. Autosaves naar een revisie en het voorbeeld gaan gewoon door; bij een concept schrijft de autosave het document zelf en telt hij als opslaan. Wijzigingen buiten de editor worden niet tegengehouden. Doet niets zonder Elementor en niets op de voorkant.',
			'bestand'         => 'elementor-versie.php',
			'standaard'       => true,
			'losse_mu'        => '',
			'losse_plugin'    => '',
			'merkteken'       => array(),
			'scherm'          => '',
			'vereist'         => '',
			'thema_merkteken' => '',
			'tabblad'         => 'beveiliging',
			'onderhoud'       => false,
		),
		'meta_opruimen'     => array(
			'naam'            => 'Verweesde meta opruimen',
			'uitleg'          => 'Haalt elke donderdag rond 05:00 regels uit wp_postmeta en wp_commentmeta weg waarvan de post of reactie niet meer bestaat. Die blijven achter na de wekelijkse database-opschoning van MainWP, die revisies en reacties zonder hun meta verwijdert. Werkt in kleine batches met een tijdsbudget en gaat later verder als dat op is. Geen OPTIMIZE TABLE. Verweesde regels in wp_term_relationships worden alleen geteld. Na het aanzetten wordt niets meteen opgeruimd; met Nu tellen is te zien wat er de eerste donderdag weg gaat.',
			'bestand'         => 'meta-opruimen.php',
			'standaard'       => true,
			'losse_mu'        => '',
			'losse_plugin'    => '',
			'merkteken'       => array(),
			'scherm'          => '',
			'vereist'         => '',
			'thema_merkteken' => '',
			'tabblad'         => 'mediamora',
			'onderhoud'       => true,
		),
		'instagram'         => array(
			'naam'            => 'Instagram-feed',
			'uitleg'          => 'Toont de laatste Instagram-posts met de shortcode [mm_instagram], bijvoorbeeld in de footer. De site haalt de JSON-feed van Behold twee keer per dag op en zet de foto\'s op de eigen server, dus bezoekers laden niets van Behold of Instagram en bij Behold tellen alleen die ophaalacties als views (zo\'n 60 per maand). Feed-URL en aantal posts onder Instellingen > Instagram-feed.',
			'bestand'         => 'instagram.php',
			'standaard'       => false,
			'losse_mu'        => '',
			'losse_plugin'    => '',
			'merkteken'       => array(),
			'scherm'          => 'options-general.php?page=mm-instagram',
			'vereist'         => '',
			'thema_merkteken' => '',
			'tabblad'         => 'koppelingen',
			'onderhoud'       => false,
		),
		// Geen merkteken voor losse code in functions.php (sanneburen.nl): die
		// verschilt per site en moet na het overzetten met de hand weg.
		'nieuwsbrief_vinkje' => array(
			'naam'            => 'Formulieren: nieuwsbrief alleen bij vinkje',
			'uitleg'          => 'Geeft de koppelingen met ActiveCampaign (ook MailBlue) en MailerLite in Elementor-formulieren de instelling "Alleen uitvoeren als dit veld is aangevinkt". Staat daar het ID van een vinkveld en is dat niet aangevinkt, dan slaat de koppeling die inzending stil over; de mail en de opgeslagen inzending gaan gewoon door. Een veld-ID dat niet in het formulier staat, geeft een melding in het beheer en de koppeling draait dan gewoon, zodat een tikfout geen inschrijvingen kost. Daarnaast tonen lege vinkvelden (acceptatie, en een checkbox met één optie) in de formuliermail en de inzendingen "Nee" in plaats van niets, en een aangevinkte acceptatie "Ja". Werkt vanaf Elementor Pro 4.0.3; alleen aan te zetten als Elementor Pro actief is.',
			'bestand'         => 'nieuwsbrief-vinkje.php',
			'standaard'       => false,
			'losse_mu'        => '',
			'losse_plugin'    => '',
			'merkteken'       => array(),
			'scherm'          => '',
			'vereist'         => 'elementor_pro',
			'thema_merkteken' => '',
			'tabblad'         => 'koppelingen',
			'onderhoud'       => false,
		),
		// Geen merkteken: losse code staat in Elementor Custom Code, ASE of Site
		// Kit en verschilt per site. Het eigen scherm zoekt die op en meldt hem.
		'cookie_toestemming' => array(
			'naam'            => 'Cookies: video en Analytics na toestemming',
			'uitleg'          => 'Werkt samen met CookieYes en heeft twee onderdelen die los aan en uit kunnen onder Instellingen > Cookies. Video: de Elementor-widgets Video (YouTube en Vimeo) en Video Playlist laden pas als de bezoeker alle cookies accepteert. Tot die tijd staat er een melding op het videovlak met een knop naar de cookie-instellingen. Google Analytics: plaatst de tag van Google Analytics 4, in de nieuwe (gtm.js) of de oude vorm (gtag.js met config), en wacht daarmee, als je dat wilt, op toestemming voor analytische cookies. De keuze valt in de browser, dus paginacache blijft werken. Waarschuwt voor losse code die hetzelfde doet. Bij aan- of uitzetten worden de caches geleegd.',
			'bestand'         => 'cookie-toestemming.php',
			'standaard'       => false,
			'losse_mu'        => '',
			'losse_plugin'    => '',
			'merkteken'       => array(),
			'scherm'          => 'options-general.php?page=mm-cookies',
			'vereist'         => '',
			'thema_merkteken' => '',
			'tabblad'         => 'koppelingen',
			'onderhoud'       => false,
		),
		// Op het tabblad Mediamora, maar bewust niet onder Onderhoudsklant: ook
		// voor klanten zonder onderhoud. De losse versie bestaat uit closures,
		// dus zonder merkteken; het bestand zelf is het teken.
		'tijdelijke_accounts' => array(
			'naam'            => 'Tijdelijke accounts',
			'uitleg'          => 'Accounts van externe partijen verlopen automatisch, zodat er geen beheerdersaccounts blijven rondslingeren. Bij een gebruiker zijn een verloopdatum en een erfgenaam voor de content in te stellen. Vanaf de verloopdatum wordt het account overal geweigerd; de dagelijkse cron verwijdert het en draagt de content over. Zonder geldige erfgenaam blijft het account geblokkeerd staan. Niet voor accounts van Mediamora.',
			'bestand'         => 'tijdelijke-accounts.php',
			'standaard'       => true,
			'losse_mu'        => 'mediamora-tijdelijke-accounts.php',
			'losse_plugin'    => '',
			'merkteken'       => array(),
			'scherm'          => '',
			'vereist'         => '',
			'thema_merkteken' => '',
			'tabblad'         => 'mediamora',
			'onderhoud'       => false,
		),
		// Op het tabblad Mediamora, maar niet onder Onderhoudsklant: de module
		// sluit juist een opgezegd pakket af, en moet dus ook draaien als die
		// schakelaar intussen uit is gezet.
		'einddatum'         => array(
			'naam'            => 'Afsluiten op einddatum',
			'uitleg'          => 'Voor een opgezegd onderhoudspakket. Op de ingestelde einddatum verwijdert de site zelf de lokale back-ups van WPvivid, wist de remote opslag, de back-upschema\'s en de koppeling met het Pro-account, haalt WPvivid Plugins Pro, WPvivid Backup Plugin, MainWP Child Reports en MainWP Child eraf, mailt Mediamora het resultaat en verwijdert daarna zichzelf. Draait via WP-cron, dus zonder dat er iemand hoeft in te loggen. Met de proefdraai is vooraf te zien wat er zou gebeuren.',
			'bestand'         => 'einddatum.php',
			'standaard'       => false,
			'losse_mu'        => '',
			'losse_plugin'    => '',
			'merkteken'       => array(),
			'scherm'          => '',
			'vereist'         => '',
			'thema_merkteken' => '',
			'tabblad'         => 'mediamora',
			'onderhoud'       => false,
		),
		// Geen merkteken voor de tijdelijke code op drentz.nl: die staat in
		// functions.php, laadt na de plugins en slaat zichzelf over zodra deze
		// module mm_verberg_afbeeldingstitel heeft gedefinieerd.
		'afbeeldingstitels' => array(
			'naam'            => 'Afbeeldingstitels verbergen',
			'uitleg'          => 'Met een eigen uitsnede (bijvoorbeeld 1000x1333) zet Elementor de titel uit de mediabibliotheek als title op de afbeelding, en bezoekers zien bij hover dan de bestandsnaam. Deze module haalt alleen dat title-attribuut weg; de alt-tekst en de rest blijven staan. Geldt voor de afbeeldingswidget en de andere widgets die de afbeelding op dezelfde manier opbouwen, zoals Afbeeldingsvak, Call to action en Flip box. Bij aan- of uitzetten worden de element cache van Elementor en de LiteSpeed-cache geleegd. Doet niets zonder Elementor.',
			'bestand'         => 'afbeeldingstitels.php',
			'standaard'       => true,
			'losse_mu'        => '',
			'losse_plugin'    => '',
			'merkteken'       => array(),
			'scherm'          => '',
			'vereist'         => '',
			'thema_merkteken' => '',
			'tabblad'         => 'vindbaarheid',
			'onderhoud'       => false,
		),
		// Geen merkteken voor de losse code in functions.php (artsenkompas.nl,
		// prikkel-teksten.nl): die laadt na de plugins. De module ziet zelf in
		// de graph of er al een persoon staat en doet dan niets.
		'schema_persoon'    => array(
			'naam'            => 'Persoon in schema',
			'uitleg'          => 'Zet de therapeut, coach of de mensen van het team als Person in het schema van Rank Math, met functie, titels, vakgebieden, registraties, opleidingen, lidmaatschappen, talen, profielen en foto, en koppelt ze aan de organisatie (worksFor, en founder of employee op de organisatie). Gekoppeld aan een WordPress-gebruiker wordt de persoon ook de auteur van diens blogberichten, in plaats van de losse auteur van Rank Math. Op alle pagina\'s met de algemene graph, ook samen met Schema op alle pagina\'s. Doet niets zonder Rank Math, zonder Organization in de graph, als de site in Rank Math zelf een persoon is, of als er al een persoon in het schema staat. Gegevens hieronder in te vullen na het aanzetten.',
			'bestand'         => 'schema-persoon.php',
			'standaard'       => false,
			'losse_mu'        => '',
			'losse_plugin'    => '',
			'merkteken'       => array(),
			'scherm'          => '',
			'vereist'         => '',
			'thema_merkteken' => '',
			'tabblad'         => 'vindbaarheid',
			'onderhoud'       => false,
		),
	);
}

/**
 * Staat de losse versie van deze module als bestand op de site, als plugin
 * of mu-plugin, actief of niet? Gebruikt bij het opruimen van gedeelde data,
 * zodat een losse versie die (weer) aangaat zijn opties nog heeft.
 *
 * @param array $module Een regel uit mm_toolkit_modules().
 * @return bool
 */
function mm_toolkit_los_bestand_aanwezig( $module ) {

	if ( $module['losse_mu'] && defined( 'WPMU_PLUGIN_DIR' ) && file_exists( WPMU_PLUGIN_DIR . '/' . $module['losse_mu'] ) ) {
		return true;
	}

	if ( $module['losse_plugin'] && defined( 'WP_PLUGIN_DIR' ) && file_exists( WP_PLUGIN_DIR . '/' . $module['losse_plugin'] ) ) {
		return true;
	}

	return false;
}

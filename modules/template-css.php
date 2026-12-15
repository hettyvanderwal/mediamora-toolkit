<?php
/**
 * Mediamora Toolkit, module: Elementor-templates: CSS vooraan
 * Wordt alleen geladen als de module aanstaat.
 *
 * Het probleem. Een Elementor-template dat via de shortcode
 * [elementor-template id="N"] (widget Shortcode) of via de widget Template in
 * een pagina of Theme Builder-template staat, krijgt zijn CSS-bestand
 * (elementor-post-N-css) pas als de shortcode rendert. Dat is na wp_head, dus
 * de link komt onderaan de body. Staat zo'n template boven de vouw, bijvoorbeeld
 * een USP-balk met icon-boxes naast elkaar, dan tekent de browser hem eerst
 * zonder opmaak (alles onder elkaar) en springt hij om zodra de CSS binnen is.
 * Dat is layout shift (CLS) die PageSpeed vaak aan de webfonts toeschrijft.
 *
 * De oplossing. Vooraf in de Elementor-data van de pagina, de header en de
 * footer kijken welke templates erin staan, en hun CSS in wp_enqueue_scripts
 * al laten enqueuen, zodat de link in de head staat. Daarna rendert de
 * shortcode het template gewoon; Elementor slaat de CSS dan over, want
 * Base::enqueue() houdt per handle bij dat hij al ge-enqueued is (self::$printed).
 * Zet Elementor de CSS intern in de pagina (Elementor > Instellingen >
 * Prestaties > CSS-printmethode: intern), dan hangt Base::enqueue() hem met
 * wp_add_inline_style() aan elementor-frontend, en dat staat dan ook in de head.
 * Elementor Pro doet zelf hetzelfde voor popups die via een formulier of
 * dynamische tag openen (Popup_Trigger_Styles).
 *
 * Welke documenten. Het hoofddocument zoals bij Afbeeldingen: ruimte en
 * voorrang: het Theme Builder-template van single of archive via de
 * conditions manager van Elementor Pro, anders de pagina zelf. Daarbij de
 * header en de footer van de Theme Builder. Daarin de widgets Shortcode (met
 * [elementor-template id="N"], ook id='N' en id=N) en Template (template_id),
 * en één niveau dieper: templates binnen zo'n template. Een template dat al
 * eerder gezien is, of een van de documenten zelf, telt niet nog een keer, dus
 * een lus kan niet.
 *
 * Alleen gepubliceerde posts van het type elementor_library. Niets in het
 * beheer, REST, AJAX, cron, de editor of het voorbeeld van Elementor of
 * WordPress.
 *
 * Cache. Het resultaat staat per hoofddocument (met header en footer) in een
 * transient, dus via de object cache als de site die heeft. Bij het opslaan
 * van een Elementor-document of -template gaat een versienummer omhoog dat in
 * de naam van de transient zit; alle oude transients tellen dan niet meer en
 * verlopen vanzelf. Zo klopt het ook als een template binnen een template
 * verandert, zonder bij te houden welke pagina's dat template gebruiken.
 *
 * Bewust een eigen module en geen onderdeel van Afbeeldingen: ruimte en
 * voorrang: dit gaat over CSS laden, niet over afbeeldingen, en zo is het los
 * uit te zetten als het op een site toch iets raars doet.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Versienummer van de cache, autoload. Gaat omhoog bij elke wijziging aan een
 * Elementor-document of -template.
 */
const MM_TEMPLATE_CSS_VERSIE_OPTIE = 'mm_template_css_versie';

/**
 * Wat er op de laatst bekeken pagina gebeurde, voor de statusregel.
 */
const MM_TEMPLATE_CSS_LAATSTE_OPTIE = 'mm_template_css_laatste';

/**
 * Hoe diep er gezocht wordt: 1 is alleen de templates in de documenten zelf,
 * 2 ook de templates binnen die templates.
 */
const MM_TEMPLATE_CSS_DIEPTE = 2;


/* -------------------------------------------------------------------------
 * Template-ID's vinden in de Elementor-data
 *
 * Losse functies zonder WordPress, zodat ze in tests/template-css.php te
 * testen zijn.
 * ---------------------------------------------------------------------- */

/**
 * De template-ID's uit [elementor-template id="N"] in een stuk tekst. Ook
 * id='N' en id=N, met andere attributen ervoor of erna. Een ontsnapte
 * shortcode ([[elementor-template id="N"]]) rendert WordPress als tekst en
 * telt niet.
 *
 * @param mixed $tekst
 * @return int[]
 */
function mm_template_css_ids_in_shortcode( $tekst ) {

	if ( ! is_string( $tekst ) || false === stripos( $tekst, 'elementor-template' ) ) {
		return array();
	}

	// Aanhalingstekens kunnen als entiteit in de data staan.
	$tekst = html_entity_decode( $tekst, ENT_QUOTES, 'UTF-8' );

	if ( ! preg_match_all( '/(\[?)\[elementor-template(?=[\s\]\/])([^\]]*)\](\]?)/i', $tekst, $treffers, PREG_SET_ORDER ) ) {
		return array();
	}

	$ids = array();
	foreach ( $treffers as $treffer ) {
		if ( '' !== $treffer[1] && '' !== $treffer[3] ) {
			continue;
		}
		if ( preg_match( '/(?:^|\s)id\s*=\s*(?:"\s*(\d+)\s*"|\'\s*(\d+)\s*\'|(\d+)(?=[\s\/]|$))/i', $treffer[2], $id ) ) {
			// Precies één van de drie groepen heeft het getal, de andere zijn leeg.
			$getal = (int) implode( '', array_slice( $id, 1 ) );
			if ( $getal > 0 ) {
				$ids[] = $getal;
			}
		}
	}

	return array_values( array_unique( $ids ) );
}

/**
 * De template-ID's in een elementboom van Elementor: widgets Shortcode met
 * [elementor-template] en widgets Template met template_id, op elke diepte
 * van de boom. In de volgorde waarin ze in de boom staan, zonder dubbele.
 *
 * @param mixed $data De gedecodeerde _elementor_data: een lijst met elementen.
 * @return int[]
 */
function mm_template_css_ids_in_data( $data ) {

	if ( ! is_array( $data ) ) {
		return array();
	}

	$ids = array();

	foreach ( $data as $element ) {

		if ( ! is_array( $element ) ) {
			continue;
		}

		$settings = isset( $element['settings'] ) && is_array( $element['settings'] ) ? $element['settings'] : array();

		if ( isset( $element['elType'], $element['widgetType'] ) && 'widget' === $element['elType'] ) {
			if ( 'shortcode' === $element['widgetType'] && isset( $settings['shortcode'] ) ) {
				$ids = array_merge( $ids, mm_template_css_ids_in_shortcode( $settings['shortcode'] ) );
			} elseif ( 'template' === $element['widgetType'] && isset( $settings['template_id'] ) && is_scalar( $settings['template_id'] ) ) {
				$id = trim( (string) $settings['template_id'] );
				if ( ctype_digit( $id ) && (int) $id > 0 ) {
					$ids[] = (int) $id;
				}
			}
		}

		if ( ! empty( $element['elements'] ) ) {
			$ids = array_merge( $ids, mm_template_css_ids_in_data( $element['elements'] ) );
		}
	}

	return array_values( array_unique( $ids ) );
}

/**
 * Verzamelt de templates in een set documenten, en één niveau dieper.
 *
 * @param int[]    $documenten  ID's van het hoofddocument, header en footer.
 * @param callable $data_van    Geeft voor een ID de gedecodeerde elementboom.
 * @param callable $is_template Is dit ID een gepubliceerd Elementor-template?
 * @param int      $diepte      Aantal niveaus, zie MM_TEMPLATE_CSS_DIEPTE.
 * @return array{ids: int[], verwijzingen: int} De templates om vooraan te
 *               zetten, en hoeveel verschillende template-ID's er in totaal in
 *               de data stonden (ook niet-gepubliceerde).
 */
function mm_template_css_verzamel( $documenten, $data_van, $is_template, $diepte = MM_TEMPLATE_CSS_DIEPTE ) {

	$gezien = array();
	foreach ( $documenten as $document ) {
		$gezien[ (int) $document ] = true;
	}

	$gevonden     = array();
	$verwijzingen = 0;
	$laag         = array_map( 'intval', $documenten );

	for ( $niveau = 1; $niveau <= $diepte && $laag; $niveau++ ) {
		$volgende = array();
		foreach ( $laag as $document ) {
			foreach ( mm_template_css_ids_in_data( call_user_func( $data_van, $document ) ) as $id ) {
				if ( isset( $gezien[ $id ] ) ) {
					continue;
				}
				$gezien[ $id ] = true;
				++$verwijzingen;
				if ( ! call_user_func( $is_template, $id ) ) {
					continue;
				}
				$gevonden[] = $id;
				$volgende[] = $id;
			}
		}
		$laag = $volgende;
	}

	return array(
		'ids'          => $gevonden,
		'verwijzingen' => $verwijzingen,
	);
}


/* -------------------------------------------------------------------------
 * De documenten op deze pagina
 *
 * Eigen kopie van de aanpak van Afbeeldingen: ruimte en voorrang en
 * Hero-preload, want die modules kunnen uit staan.
 * ---------------------------------------------------------------------- */

/**
 * ID van het Theme Builder-template dat Elementor Pro voor deze locatie
 * rendert, of 0.
 *
 * @param string $locatie 'single', 'archive', 'header' of 'footer'.
 * @return int
 */
function mm_template_css_locatie( $locatie ) {

	if ( ! class_exists( '\ElementorPro\Modules\ThemeBuilder\Module' ) ) {
		return 0;
	}

	// Een andere versie van Elementor Pro zonder deze methodes geeft een
	// Error, en die vangt de catch op.
	try {
		// Gesorteerd op prioriteit; single, archive, header en footer tonen er maar één.
		$documenten = \ElementorPro\Modules\ThemeBuilder\Module::instance()->get_conditions_manager()->get_documents_for_location( $locatie );
		if ( empty( $documenten ) ) {
			return 0;
		}

		return (int) reset( $documenten )->get_main_id();
	} catch ( \Throwable $e ) {
		return 0;
	}
}

/**
 * Hoofddocument, header en footer van deze pagina, in die volgorde. Een plek
 * zonder document is 0.
 *
 * @return int[]
 */
function mm_template_css_documenten() {

	$hoofd = 0;
	if ( is_singular() ) {
		$hoofd = mm_template_css_locatie( 'single' );
		if ( ! $hoofd ) {
			$hoofd = (int) get_queried_object_id();
		}
	} elseif ( is_archive() || is_home() || is_search() ) {
		$hoofd = mm_template_css_locatie( 'archive' );
	}

	return array( $hoofd, mm_template_css_locatie( 'header' ), mm_template_css_locatie( 'footer' ) );
}

/**
 * De elementboom van een document dat met Elementor is gebouwd, of een lege
 * array.
 *
 * @param int $id
 * @return array
 */
function mm_template_css_data( $id ) {

	static $cache = array();

	$id = (int) $id;
	if ( isset( $cache[ $id ] ) ) {
		return $cache[ $id ];
	}

	$data = array();
	if ( $id > 0 && 'builder' === get_post_meta( $id, '_elementor_edit_mode', true ) ) {
		$data = get_post_meta( $id, '_elementor_data', true );
		if ( is_string( $data ) && '' !== $data ) {
			$data = json_decode( $data, true );
		}
	}

	$cache[ $id ] = is_array( $data ) ? $data : array();

	return $cache[ $id ];
}

/**
 * Is dit een gepubliceerd Elementor-template?
 *
 * @param int $id
 * @return bool
 */
function mm_template_css_is_template( $id ) {
	return 'elementor_library' === get_post_type( $id ) && 'publish' === get_post_status( $id );
}


/* -------------------------------------------------------------------------
 * Wanneer wel
 * ---------------------------------------------------------------------- */

/**
 * Mag de module op dit verzoek iets doen? Alleen op een gewone pagina op de
 * voorkant, met Elementor en Elementor Pro.
 *
 * @return bool
 */
function mm_template_css_mag() {

	if ( is_admin() || wp_doing_ajax() || wp_doing_cron() || ( defined( 'REST_REQUEST' ) && REST_REQUEST ) ) {
		return false;
	}

	if ( ! did_action( 'wp' ) || is_feed() || is_embed() || is_preview() || is_customize_preview() ) {
		return false;
	}

	// De shortcode en de widget Template komen van Elementor Pro.
	if ( ! class_exists( '\Elementor\Plugin' ) || ! class_exists( '\ElementorPro\Plugin' ) || ! class_exists( '\Elementor\Core\Files\CSS\Post' ) ) {
		return false;
	}

	try {
		$elementor = \Elementor\Plugin::$instance;
		return ! $elementor->preview->is_preview_mode() && ! $elementor->editor->is_edit_mode();
	} catch ( \Throwable $e ) {
		return false;
	}
}


/* -------------------------------------------------------------------------
 * Cache
 * ---------------------------------------------------------------------- */

/**
 * Het resultaat van mm_template_css_verzamel() voor deze documenten, uit de
 * cache of vers.
 *
 * @param int[] $documenten Hoofddocument, header en footer.
 * @return array{ids: int[], verwijzingen: int, documenten: int}
 */
function mm_template_css_resultaat( $documenten ) {

	$sleutel = 'mm_template_css_' . (int) get_option( MM_TEMPLATE_CSS_VERSIE_OPTIE, 0 ) . '_' . implode( '_', array_map( 'intval', $documenten ) );

	$resultaat = get_transient( $sleutel );
	if ( is_array( $resultaat ) && isset( $resultaat['ids'], $resultaat['verwijzingen'], $resultaat['documenten'] ) && is_array( $resultaat['ids'] ) ) {
		return $resultaat;
	}

	$met_data = array();
	foreach ( $documenten as $document ) {
		if ( $document > 0 && mm_template_css_data( $document ) ) {
			$met_data[] = $document;
		}
	}

	$resultaat               = mm_template_css_verzamel( array_values( array_filter( $documenten ) ), 'mm_template_css_data', 'mm_template_css_is_template' );
	$resultaat['documenten'] = count( $met_data );

	set_transient( $sleutel, $resultaat, DAY_IN_SECONDS );

	return $resultaat;
}

/**
 * Laat de cache vervallen: het versienummer gaat omhoog, één keer per verzoek.
 */
function mm_template_css_cache_legen() {

	static $gedaan = false;
	if ( $gedaan ) {
		return;
	}
	$gedaan = true;

	update_option( MM_TEMPLATE_CSS_VERSIE_OPTIE, (int) get_option( MM_TEMPLATE_CSS_VERSIE_OPTIE, 0 ) + 1, true );
}

/**
 * Bij save_post: alleen voor templates en pagina's die met Elementor zijn
 * gebouwd, niet voor revisies en autosaves.
 *
 * @param int          $post_id
 * @param WP_Post|null $post
 */
function mm_template_css_na_opslaan( $post_id, $post = null ) {

	if ( wp_is_post_revision( $post_id ) || wp_is_post_autosave( $post_id ) ) {
		return;
	}

	$type = $post instanceof WP_Post ? $post->post_type : get_post_type( $post_id );

	if ( 'elementor_library' === $type || 'builder' === get_post_meta( $post_id, '_elementor_edit_mode', true ) ) {
		mm_template_css_cache_legen();
	}
}

add_action( 'save_post', 'mm_template_css_na_opslaan', 10, 2 );

/**
 * Een template definitief verwijderd. In de prullenbak gooien loopt via
 * save_post.
 *
 * @param int $post_id
 */
function mm_template_css_na_verwijderen( $post_id ) {
	if ( 'elementor_library' === get_post_type( $post_id ) ) {
		mm_template_css_cache_legen();
	}
}

add_action( 'delete_post', 'mm_template_css_na_verwijderen' );

/**
 * De Elementor-data veranderd buiten save_post om, zoals via Novamira, REST
 * of WP-CLI.
 *
 * @param mixed  $meta_id
 * @param int    $post_id
 * @param string $sleutel
 */
function mm_template_css_na_meta( $meta_id, $post_id, $sleutel ) {
	if ( '_elementor_data' === $sleutel && ! wp_is_post_revision( $post_id ) ) {
		mm_template_css_cache_legen();
	}
}

add_action( 'added_post_meta', 'mm_template_css_na_meta', 10, 3 );
add_action( 'updated_post_meta', 'mm_template_css_na_meta', 10, 3 );
add_action( 'deleted_post_meta', 'mm_template_css_na_meta', 10, 3 );

// Elementor > Gereedschap > Bestanden en data wissen.
add_action( 'elementor/core/files/clear_cache', 'mm_template_css_cache_legen' );


/* -------------------------------------------------------------------------
 * Vooraan zetten
 *
 * In twee stappen in wp_enqueue_scripts:
 *
 * Prioriteit 9: bepalen welke templates en elementor/post/render voor elk
 * ervan. Dat doen Elementor en de Theme Builder ook voor de pagina, header
 * en footer, net voordat Elementor zijn eigen stijlen laadt (prioriteit 10 en
 * 20). Zo nemen onderdelen die daarop wachten, zoals de stijlen van de nieuwe
 * atomaire widgets, de templates mee in die ene ronde.
 *
 * Prioriteit 30: de CSS van elk template enqueuen, na elementor-frontend en
 * de CSS van de pagina zelf. Zo blijft de volgorde in de cascade gelijk aan
 * die van vroeger, toen de templates onderaan kwamen. Ook de widgetstijlen
 * die het template nodig heeft (zoals die van icon-box) gaan dan mee naar de
 * head, zoals Elementor dat voor de pagina doet.
 * ---------------------------------------------------------------------- */

/**
 * De templates voor deze pagina, berekend in stap 1.
 *
 * @param int[]|null $nieuw Zet de lijst; null leest hem.
 * @return int[]
 */
function mm_template_css_lijst( $nieuw = null ) {
	static $lijst = array();
	if ( null !== $nieuw ) {
		$lijst = $nieuw;
	}
	return $lijst;
}

function mm_template_css_bepalen() {

	if ( ! mm_template_css_mag() ) {
		return;
	}

	$documenten = mm_template_css_documenten();
	$resultaat  = mm_template_css_resultaat( $documenten );

	// Nog een keer nakijken: een transient kan net van voor het
	// depubliceren zijn als de cache niet goed leeg ging.
	$ids = array_values( array_filter( array_map( 'intval', $resultaat['ids'] ), 'mm_template_css_is_template' ) );

	mm_template_css_lijst( $ids );
	mm_template_css_onthoud( $resultaat, $ids );

	foreach ( $ids as $id ) {
		do_action( 'elementor/post/render', $id );
	}
}

add_action( 'wp_enqueue_scripts', 'mm_template_css_bepalen', 9 );

function mm_template_css_enqueue() {

	// De lijst is alleen gevuld als mm_template_css_mag() Elementor heeft gezien.
	$ids = mm_template_css_lijst();
	if ( ! $ids ) {
		return;
	}

	// Een andere versie van Elementor zonder deze methodes geeft een Error,
	// en die vangt de catch op: dan komt de CSS gewoon weer onderaan.
	try {
		// Op een pagina met een template staat elementor-frontend er normaal
		// al. Anders, net als de Theme Builder, de stijlen van Elementor zelf
		// laden, anders komt de CSS in de interne modus alsnog onderaan.
		if ( ! wp_style_is( 'elementor-frontend', 'enqueued' ) ) {
			\Elementor\Plugin::$instance->frontend->enqueue_styles();
		}

		foreach ( $ids as $id ) {
			// Zoals de Theme Builder en Popup_Trigger_Styles van Elementor Pro.
			( new \Elementor\Core\Files\CSS\Post( $id ) )->enqueue();
			mm_template_css_widgetstijlen( $id );
		}
	} catch ( \Throwable $e ) {
		return;
	}
}

add_action( 'wp_enqueue_scripts', 'mm_template_css_enqueue', 30 );

/**
 * De stijlen van de widgets in het template (icon-box en dergelijke), zoals
 * Elementor en de Theme Builder dat in handle_page_assets() doen voor de
 * pagina, header en footer. Alleen aanroepen binnen de try van
 * mm_template_css_enqueue().
 *
 * @param int $id
 */
function mm_template_css_widgetstijlen( $id ) {

	$elementor = \Elementor\Plugin::$instance;
	$assets    = get_post_meta( $id, '_elementor_page_assets', true );

	if ( ! empty( $assets ) && is_array( $assets ) ) {
		$elementor->assets_loader->enable_assets( $assets );
		return;
	}

	$document = $elementor->documents->get( $id );
	if ( $document ) {
		$document->update_runtime_elements();
	}
}


/* -------------------------------------------------------------------------
 * Statusregel
 *
 * Wat er op de laatst bekeken pagina gebeurde. Alleen schrijven als het iets
 * anders is dan wat er al staat, en voor gewone bezoekers hooguit eens per
 * tien minuten, zodat een drukke site niet bij elke paginaweergave de
 * database in hoeft. Een beheerder die zelf kijkt, ziet het meteen. Pagina's
 * uit de LiteSpeed-cache draaien geen PHP en tellen dus niet mee.
 * ---------------------------------------------------------------------- */

/**
 * @param array $resultaat Uit mm_template_css_resultaat().
 * @param int[] $ids       De templates die echt vooraan gaan.
 */
function mm_template_css_onthoud( $resultaat, $ids ) {

	global $wp;

	if ( $ids ) {
		$reden = '';
	} elseif ( empty( $resultaat['documenten'] ) ) {
		$reden = 'geen_documenten';
	} elseif ( empty( $resultaat['verwijzingen'] ) ) {
		$reden = 'geen_verwijzingen';
	} else {
		$reden = 'niet_gepubliceerd';
	}

	// Alleen het pad, nooit de querystring: daar kan van alles in staan.
	$pad = '/' . ltrim( isset( $wp->request ) ? (string) $wp->request : '', '/' );

	$nieuw = array(
		'pad'   => $pad,
		'ids'   => array_map( 'intval', $ids ),
		'reden' => $reden,
		'tijd'  => time(),
	);

	$oud = get_option( MM_TEMPLATE_CSS_LAATSTE_OPTIE, array() );
	if ( is_array( $oud ) && isset( $oud['pad'], $oud['ids'], $oud['reden'], $oud['tijd'] ) ) {
		$zelfde = $oud['pad'] === $nieuw['pad'] && $oud['ids'] === $nieuw['ids'] && $oud['reden'] === $nieuw['reden'];
		if ( $zelfde ) {
			return;
		}
		if ( ! current_user_can( 'manage_options' ) && time() - (int) $oud['tijd'] < 10 * MINUTE_IN_SECONDS ) {
			return;
		}
	}

	update_option( MM_TEMPLATE_CSS_LAATSTE_OPTIE, $nieuw, true );
}

/**
 * De statusregel voor het instellingenscherm. Escapet zelf.
 *
 * @return string
 */
function mm_template_css_status_regel() {

	if ( ! class_exists( '\ElementorPro\Plugin' ) ) {
		return 'Doet niets: Elementor Pro is niet actief';
	}

	$laatste = get_option( MM_TEMPLATE_CSS_LAATSTE_OPTIE, array() );
	if ( ! is_array( $laatste ) || ! isset( $laatste['pad'], $laatste['ids'], $laatste['reden'], $laatste['tijd'] ) ) {
		return 'Nog geen pagina bekeken sinds het aanzetten. Bekijk een pagina op de voorkant, ingelogd (dan komt hij niet uit de cache van LiteSpeed).';
	}

	$waar = 'Laatst bekeken pagina, ' . esc_html( $laatste['pad'] ) . ' (' . esc_html( wp_date( 'j-n H:i', (int) $laatste['tijd'] ) ) . '): ';

	$ids = array_map( 'intval', (array) $laatste['ids'] );
	if ( $ids ) {
		$aantal = count( $ids );
		return $waar . $aantal . ( 1 === $aantal ? ' template' : ' templates' ) . ' vooraan gezet (ID ' . esc_html( implode( ', ', $ids ) ) . ')';
	}

	$redenen = array(
		'geen_documenten'   => 'geen Elementor-pagina en geen Theme Builder-template voor deze pagina, header of footer',
		'geen_verwijzingen' => 'geen template via de shortcode [elementor-template] of de widget Template in de pagina, header of footer',
		'niet_gepubliceerd' => 'de templates die erin staan zijn niet gepubliceerd',
	);
	$reden   = isset( $redenen[ $laatste['reden'] ] ) ? $redenen[ $laatste['reden'] ] : 'onbekende reden';

	return $waar . 'niets vooraan gezet, want ' . esc_html( $reden );
}

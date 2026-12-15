<?php
/**
 * Mediamora Toolkit, testgevallen voor Afbeeldingen: ruimte en voorrang,
 * vooral het sitelogo in de header (1.37.0).
 *
 * Draait los van WordPress, alleen vanaf de opdrachtregel:
 *   php tests/afbeelding-ruimte.php
 * Geeft exitcode 1 als er een geval misgaat.
 *
 * Elementor Pro wordt nagebootst: een header (50), een footer (60) en een
 * popup (70) als eigen documenten, geen single-template, dus het
 * hoofddocument is de pagina zelf (10).
 */

namespace ElementorPro\Modules\ThemeBuilder {

	class Nep_Document {
		private $id;
		public function __construct( $id ) {
			$this->id = $id;
		}
		public function get_main_id() {
			return $this->id;
		}
	}

	class Nep_Conditions {
		public function get_documents_for_location( $locatie ) {
			if ( 'header' === $locatie ) {
				return array( 50 => new Nep_Document( 50 ) );
			}
			if ( 'footer' === $locatie ) {
				return array( 60 => new Nep_Document( 60 ) );
			}
			return array();
		}
	}

	class Module {
		public static function instance() {
			return new self();
		}
		public function get_conditions_manager() {
			return new Nep_Conditions();
		}
	}
}

namespace {

	if ( 'cli' !== PHP_SAPI ) {
		exit;
	}

	define( 'ABSPATH', __DIR__ . '/' );

	function add_filter() {}
	function is_admin() {
		return false;
	}
	function did_action( $actie ) {
		return 'wp' === $actie ? 1 : 0;
	}
	function is_singular() {
		return true;
	}
	function is_archive() {
		return false;
	}
	function is_home() {
		return false;
	}
	function is_search() {
		return false;
	}
	function get_queried_object_id() {
		return 10;
	}
	function untrailingslashit( $tekst ) {
		return rtrim( $tekst, '/\\' );
	}
	function wp_get_upload_dir() {
		return array(
			'baseurl' => 'https://voorbeeld.nl/wp-content/uploads',
			'basedir' => '/srv/bestaat-niet/uploads',
			'error'   => false,
		);
	}

	require dirname( __DIR__ ) . '/modules/afbeelding-ruimte.php';

	$fouten = 0;
	$aantal = 0;

	function controleer( $naam, $kreeg, $verwacht ) {
		global $fouten, $aantal;
		$aantal++;
		if ( $kreeg !== $verwacht ) {
			$fouten++;
			echo "FOUT: $naam\n  verwacht: " . var_export( $verwacht, true ) . "\n  kreeg:    " . var_export( $kreeg, true ) . "\n";
		}
	}

	function widget( $type, $klassen = null ) {
		$settings = array( 'image' => array( 'url' => 'https://voorbeeld.nl/logo.png' ) );
		if ( null !== $klassen ) {
			$settings['_css_classes'] = $klassen;
		}
		return array( 'id' => $type, 'elType' => 'widget', 'widgetType' => $type, 'settings' => $settings );
	}

	function container( $kinderen ) {
		return array( 'id' => 'c', 'elType' => 'container', 'settings' => array(), 'elements' => $kinderen );
	}

	function klassen( $element ) {
		return isset( $element['settings']['_css_classes'] ) ? $element['settings']['_css_classes'] : null;
	}

	$k = MM_AFBEELDING_RUIMTE_KLASSE;

	controleer( 'header-ID via de conditions', mm_afbeelding_ruimte_header(), 50 );
	controleer( 'hoofddocument is de pagina zelf', mm_afbeelding_ruimte_hoofddocument(), 10 );

	// Header: logo diep in de tweede container, naast een menu en een
	// gewone afbeelding. Alleen het logo krijgt de markering.
	$header = array(
		container( array( widget( 'image' ) ) ),
		container(
			array(
				container( array( widget( 'theme-site-logo', 'mijn-klasse' ), widget( 'nav-menu' ) ) ),
				widget( 'theme-post-featured-image' ),
			)
		),
	);
	$uit    = mm_afbeelding_ruimte_markeer( $header, 50 );
	controleer( 'header: logo diep in de boom gemarkeerd, eigen class blijft', klassen( $uit[1]['elements'][0]['elements'][0] ), 'mijn-klasse ' . $k );
	controleer( 'header: menu niet', klassen( $uit[1]['elements'][0]['elements'][1] ), null );
	controleer( 'header: gewone afbeelding in de eerste container niet', klassen( $uit[0]['elements'][0] ), null );
	controleer( 'header: uitgelichte afbeelding niet', klassen( $uit[1]['elements'][1] ), null );
	controleer( 'header: twee keer markeren geeft geen dubbele class', mm_afbeelding_ruimte_markeer( $uit, 50 ), $uit );

	// Logo als eerste top-level element (zonder container) telt ook.
	$los = mm_afbeelding_ruimte_markeer( array( widget( 'theme-site-logo' ) ), 50 );
	controleer( 'header: logo op het hoogste niveau', klassen( $los[0] ), $k );

	// Footer en popup: dezelfde widget blijft lazy.
	$footer = array( container( array( widget( 'theme-site-logo' ), widget( 'image' ) ) ) );
	controleer( 'footer ongewijzigd', mm_afbeelding_ruimte_markeer( $footer, 60 ), $footer );
	controleer( 'popup ongewijzigd', mm_afbeelding_ruimte_markeer( $footer, 70 ), $footer );
	controleer( 'zonder document-ID ongewijzigd', mm_afbeelding_ruimte_markeer( $header, 0 ), $header );

	// Hoofddocument: zoals voorheen alleen afbeeldingswidgets in het eerste
	// top-level element, het logo daar niet.
	$pagina = array(
		container( array( widget( 'image' ), widget( 'theme-site-logo' ) ) ),
		container( array( widget( 'image' ) ) ),
	);
	$uit    = mm_afbeelding_ruimte_markeer( $pagina, 10 );
	controleer( 'pagina: afbeelding in de eerste container', klassen( $uit[0]['elements'][0] ), $k );
	controleer( 'pagina: logo niet', klassen( $uit[0]['elements'][1] ), null );
	controleer( 'pagina: tweede container niet', klassen( $uit[1]['elements'][0] ), null );

	// De <img>: het gemarkeerde headerlogo wijkt af van de kopie in de
	// footer, zodat de str_replace van EWWW de headertag niet raakt.
	$img    = '<img src="https://cdn.voorbeeld.nl/logo.png" class="attachment-full size-full" alt="Logo" loading="lazy" />';
	$kop    = mm_afbeelding_ruimte_img( $img, array( '_css_classes' => 'mijn-klasse ' . $k ) );
	$voet   = mm_afbeelding_ruimte_img( $img, array( '_css_classes' => '' ) );
	controleer( 'footerlogo ongewijzigd', $voet, $img );
	controleer( 'headerlogo eager', (bool) preg_match( '/\sloading="eager"/', $kop ) && false === strpos( $kop, 'loading="lazy"' ), true );
	controleer( 'headerlogo skip-lazy', false !== strpos( $kop, 'class="attachment-full size-full skip-lazy"' ), true );
	controleer( 'headerlogo data-no-lazy', false !== strpos( $kop, 'data-no-lazy="1"' ), true );

	$lazy   = '<img data-src="https://cdn.voorbeeld.nl/logo.png" class="lazyload" />';
	$buffer = '<header>' . $kop . '</header><footer>' . $voet . '</footer>';
	$na     = str_replace( $voet, $lazy, $buffer );
	controleer( 'str_replace op de footerkopie laat de header staan', $na, '<header>' . $kop . '</header><footer>' . $lazy . '</footer>' );

	echo $fouten ? "$fouten van $aantal gevallen fout\n" : "Alle $aantal gevallen goed\n";
	exit( $fouten ? 1 : 0 );
}

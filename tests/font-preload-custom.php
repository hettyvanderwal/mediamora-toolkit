<?php
/**
 * Mediamora Toolkit, testgevallen voor Lettertype voorladen met Custom Fonts
 * van Elementor Pro (1.37.0): van de kit via elementor_font_files naar de
 * preload in de head, de cache en de statusregel.
 *
 * Draait los van WordPress, alleen vanaf de opdrachtregel:
 *   php tests/font-preload-custom.php
 * Geeft exitcode 1 als er een geval misgaat.
 *
 * De bestanden staan echt op schijf, in een tijdelijke uploadsmap.
 */

namespace Elementor {

	class Plugin {
		public static $instance;
	}

	class Fonts {
		public static function get_font_type( $naam ) {
			$soorten = array(
				'Poppins' => 'custom',
				'Mulish'  => 'custom',
				'Roboto'  => 'googlefonts',
				'Arial'   => 'system',
			);
			return isset( $soorten[ $naam ] ) ? $soorten[ $naam ] : false;
		}
	}
}

namespace {

	if ( 'cli' !== PHP_SAPI ) {
		exit;
	}

	define( 'ABSPATH', __DIR__ . '/' );
	define( 'DAY_IN_SECONDS', 86400 );

	\Elementor\Plugin::$instance = new stdClass();

	class WP_Post {
		public $ID;
		public $post_title;
		public $post_modified_gmt;
		public function __construct( $id, $titel, $gewijzigd ) {
			$this->ID                = $id;
			$this->post_title        = $titel;
			$this->post_modified_gmt = $gewijzigd;
		}
	}

	$map = sys_get_temp_dir() . '/mm-font-custom-' . getmypid();
	mkdir( $map . '/2026/12', 0777, true );
	foreach ( array( 'poppins-600.woff2', 'poppins-600.woff', 'mulish-var.woff2' ) as $naam ) {
		file_put_contents( $map . '/2026/12/' . $naam, 'x' );
	}
	register_shutdown_function(
		function () use ( $map ) {
			array_map( 'unlink', glob( $map . '/2026/12/*' ) );
			rmdir( $map . '/2026/12' );
			rmdir( $map . '/2026' );
			rmdir( $map );
		}
	);

	$media = 'https://voorbeeld.nl/wp-content/uploads/2026/12/';

	$GLOBALS['opties']    = array(
		'elementor_active_kit'        => 5,
		'elementor_local_google_fonts' => '0',
		'mm_font_preload_kop'         => 1,
	);
	$GLOBALS['transient'] = false;
	$GLOBALS['posts']     = array(
		'Poppins' => new WP_Post( 20, 'Poppins', '2026-12-01 10:00:00' ),
		'Mulish'  => new WP_Post( 21, 'Mulish', '2026-12-01 10:00:00' ),
	);
	$GLOBALS['meta']      = array(
		5  => array(
			'_elementor_page_settings' => array(
				'system_typography' => array(
					array( '_id' => 'primary', 'typography_font_family' => 'Poppins', 'typography_font_weight' => '600' ),
					array( '_id' => 'text', 'typography_font_family' => 'Mulish', 'typography_font_weight' => '400' ),
				),
			),
		),
		20 => array(
			'elementor_font_files' => array(
				array( 'font_weight' => '400', 'font_style' => 'normal', 'woff2' => array( 'url' => $media . 'poppins-400.woff2' ) ),
				array( 'font_weight' => '600', 'font_style' => 'normal', 'woff2' => array( 'url' => $media . 'poppins-600.woff2' ), 'woff' => array( 'url' => $media . 'poppins-600.woff' ) ),
			),
		),
		21 => array(
			'elementor_font_files' => array(
				array( 'font_type' => 'variable', 'font_style' => 'normal', 'variable_weight' => 'yes', 'variable_weight_min' => '200', 'variable_weight_max' => '900', 'woff2' => array( 'url' => $media . 'mulish-var.woff2' ) ),
			),
		),
	);
	$GLOBALS['zoekingen'] = 0;

	function add_action() {}
	function trailingslashit( $tekst ) {
		return rtrim( $tekst, '/\\' ) . '/';
	}
	function get_option( $naam, $standaard = false ) {
		return array_key_exists( $naam, $GLOBALS['opties'] ) ? $GLOBALS['opties'][ $naam ] : $standaard;
	}
	function get_post_meta( $id, $sleutel, $enkel = false ) {
		return isset( $GLOBALS['meta'][ $id ][ $sleutel ] ) ? $GLOBALS['meta'][ $id ][ $sleutel ] : '';
	}
	function get_post_field( $veld, $id ) {
		return '2026-12-01 09:00:00';
	}
	function get_posts( $args ) {
		$GLOBALS['zoekingen']++;
		if ( 'elementor_font' !== $args['post_type'] || 'publish' !== $args['post_status'] ) {
			return array();
		}
		return isset( $GLOBALS['posts'][ $args['title'] ] ) ? array( $GLOBALS['posts'][ $args['title'] ] ) : array();
	}
	function get_transient( $naam ) {
		return $GLOBALS['transient'];
	}
	function set_transient( $naam, $waarde ) {
		$GLOBALS['transient'] = $waarde;
	}
	function delete_transient( $naam ) {
		$GLOBALS['transient'] = false;
	}
	function wp_upload_dir() {
		return array( 'baseurl' => 'https://voorbeeld.nl/wp-content/uploads', 'basedir' => $GLOBALS['map'], 'error' => false );
	}
	function is_admin() {
		return false;
	}
	function wp_doing_ajax() {
		return false;
	}
	function is_feed() {
		return false;
	}
	function set_url_scheme( $url ) {
		return $url;
	}
	function esc_url( $url ) {
		return $url;
	}
	function esc_attr( $tekst ) {
		return htmlspecialchars( $tekst, ENT_QUOTES );
	}
	function esc_html( $tekst ) {
		return htmlspecialchars( $tekst, ENT_QUOTES );
	}

	require dirname( __DIR__ ) . '/modules/font-preload.php';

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

	function head() {
		ob_start();
		mm_font_preload_head();
		return ob_get_clean();
	}

	// Tekst (variabel Mulish) en kop (Poppins 600), lokale Google Fonts uit.
	controleer( 'twee Custom Fonts', mm_font_preload_bestanden(), array( $media . 'mulish-var.woff2', $media . 'poppins-600.woff2' ) );
	controleer(
		'head: twee preloads met type en crossorigin',
		head(),
		'<link rel="preload" href="' . $media . 'mulish-var.woff2" as="font" type="font/woff2" crossorigin>' . "\n"
		. '<link rel="preload" href="' . $media . 'poppins-600.woff2" as="font" type="font/woff2" crossorigin>' . "\n"
	);
	controleer( 'status noemt de bestanden, geen Google Fonts-melding', mm_font_preload_status_regel(), 'Laadt voor: mulish-var.woff2, poppins-600.woff2' );

	// Zonder vinkje alleen het tekstlettertype.
	$GLOBALS['opties']['mm_font_preload_kop'] = 0;
	controleer( 'zonder vinkje alleen de tekst', mm_font_preload_bestanden(), array( $media . 'mulish-var.woff2' ) );
	$GLOBALS['opties']['mm_font_preload_kop'] = 1;
	controleer( 'vinkje weer aan: cache opnieuw gevuld', mm_font_preload_bestanden(), array( $media . 'mulish-var.woff2', $media . 'poppins-600.woff2' ) );

	// De cache: andere bestanden zonder nieuwe post_modified_gmt blijven
	// hangen, tot de meta-hook de transient leegt.
	$GLOBALS['meta'][20]['elementor_font_files'][1]['woff2'] = array( 'url' => $media . 'bestaat-niet.woff2' );
	controleer( 'cache houdt de oude url vast', mm_font_preload_bestanden(), array( $media . 'mulish-var.woff2', $media . 'poppins-600.woff2' ) );
	mm_font_preload_meta_gewijzigd( 1, 20, 'andere_meta' );
	controleer( 'andere meta leegt de cache niet', mm_font_preload_bestanden(), array( $media . 'mulish-var.woff2', $media . 'poppins-600.woff2' ) );
	mm_font_preload_meta_gewijzigd( 1, 20, 'elementor_font_files' );
	controleer( 'na de meta-hook: woff2 niet op schijf, dus woff', mm_font_preload_bestanden(), array( $media . 'mulish-var.woff2', $media . 'poppins-600.woff' ) );
	controleer( 'head: woff krijgt font/woff', false !== strpos( head(), 'href="' . $media . 'poppins-600.woff" as="font" type="font/woff" crossorigin' ), true );

	// post_modified_gmt in de sleutel: zonder hook toch opnieuw gezocht.
	$GLOBALS['meta'][20]['elementor_font_files'][1]['woff'] = array( 'url' => $media . 'ook-niet.woff' );
	$GLOBALS['posts']['Poppins']->post_modified_gmt         = '2026-12-02 10:00:00';
	controleer( 'nieuwe post_modified_gmt: opnieuw gezocht, Poppins valt af', mm_font_preload_bestanden(), array( $media . 'mulish-var.woff2' ) );

	// Hooguit twee en geen dubbele: tekst en kop allebei Mulish.
	$GLOBALS['meta'][5]['_elementor_page_settings']['system_typography'][0]['typography_font_family'] = 'Mulish';
	mm_font_preload_cache_weg();
	controleer( 'zelfde bestand maar één keer', mm_font_preload_bestanden(), array( $media . 'mulish-var.woff2' ) );

	// Custom Font zonder passend bestand: eigen melding.
	$GLOBALS['meta'][5]['_elementor_page_settings']['system_typography'][1]['typography_font_family'] = 'Poppins';
	$GLOBALS['meta'][5]['_elementor_page_settings']['system_typography'][0]['typography_font_family'] = 'Poppins';
	mm_font_preload_cache_weg();
	controleer( 'geen bestand', mm_font_preload_bestanden(), array() );
	controleer( 'status bij een Custom Font zonder bestand', mm_font_preload_status_regel(), 'Geen bestand gevonden: geen woff2- of woff-bestand in de uploadsmap bij het gewicht en de stijl van de Custom Font in de kit' );

	// Google Font en lokale fonts uit: de oude melding.
	$GLOBALS['meta'][5]['_elementor_page_settings']['system_typography'] = array( array( '_id' => 'text', 'typography_font_family' => 'Roboto' ) );
	mm_font_preload_cache_weg();
	$voor = $GLOBALS['zoekingen'];
	controleer( 'Google Font, niet lokaal', mm_font_preload_bestanden(), array() );
	controleer( 'status zonder lokale Google Fonts en zonder Custom Font', mm_font_preload_status_regel(), 'Doet niets: Google Fonts staan niet lokaal in Elementor en de kit heeft geen Custom Font' );
	controleer( 'bij een Google Font geen zoekopdracht naar Custom Fonts', $GLOBALS['zoekingen'], $voor );

	// Systeemlettertype: ook niet zoeken.
	$GLOBALS['meta'][5]['_elementor_page_settings']['system_typography'] = array( array( '_id' => 'text', 'typography_font_family' => 'Arial' ) );
	mm_font_preload_cache_weg();
	controleer( 'systeemlettertype', mm_font_preload_bestanden(), array() );
	controleer( 'bij een systeemlettertype geen zoekopdracht', $GLOBALS['zoekingen'], $voor );

	echo $fouten ? "$fouten van $aantal gevallen fout\n" : "Alle $aantal gevallen goed\n";
	exit( $fouten ? 1 : 0 );
}

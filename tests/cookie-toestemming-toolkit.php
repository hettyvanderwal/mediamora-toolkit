<?php
/**
 * Mediamora Toolkit, testgevallen voor Cookies: video en Analytics na
 * toestemming (1.41.0) in de toolkit zelf: standaard uit, en het legen van de
 * caches als de module of een onderdeel aan of uit gaat.
 *
 * Draait los van WordPress, alleen vanaf de opdrachtregel:
 *   php tests/cookie-toestemming-toolkit.php
 * Geeft exitcode 1 als er een geval misgaat.
 *
 * Het hoofdbestand laadt de modules bij het inladen, dus elk scenario draait
 * in een eigen PHP-proces. Alle andere modules staan uit.
 */

if ( 'cli' !== PHP_SAPI ) {
	exit;
}

// Per scenario: module aan (null is de standaard), instellingen, opgeslagen
// stand (null is nog geen stand), constante, LiteSpeed actief, en de
// verwachting: laadt de module, wordt de element cache geleegd, en LiteSpeed.
$video     = array( 'video' => true );
$ga        = array( 'ga' => true, 'ga_id' => 'G-TEST123456', 'ga_wacht' => false );
$scenarios = array(
	'standaard_uit'    => array( null, array(), null, null, true, false, false, false ),
	'aan_zonder_deel'  => array( true, array(), null, null, true, true, false, false ),
	'video_aangezet'   => array( true, $video, '', null, true, true, true, true ),
	'video_uitgezet'   => array( true, array(), 'video|', null, true, true, true, true ),
	'module_uitgezet'  => array( false, $video, 'video|', null, true, false, true, true ),
	'constante_uit'    => array( true, $video, 'video|', false, true, false, true, true ),
	'blijft_aan'       => array( true, $video, 'video|', null, true, true, false, false ),
	'andere_kleur'     => array( true, $video + array( 'kleur' => '#000000' ), 'video|', null, true, true, false, true ),
	'ga_aangezet'      => array( true, $ga, '', null, true, true, false, true ),
	'ga_bestaand'      => array( true, $ga, '|G-TEST123456', null, true, true, false, false ),
	'ga_andere_code'   => array( true, $ga + array( 'ga_code' => 'nieuw' ), '|G-TEST123456', null, true, true, false, true ),
	'zonder_litespeed' => array( true, $video, '', null, false, true, true, false ),
	'deactiveren'      => array( true, $video, 'video|', null, true, true, false, false ),
);

if ( ! isset( $argv[1] ) ) {
	$fout = 0;
	foreach ( array_keys( $scenarios ) as $scenario ) {
		$regels = array();
		exec( escapeshellarg( PHP_BINARY ) . ' ' . escapeshellarg( __FILE__ ) . ' ' . $scenario . ' 2>&1', $regels, $code );
		echo implode( "\n", $regels ), "\n";
		$fout += $code ? 1 : 0;
	}
	exit( $fout ? 1 : 0 );
}

$scenario = $argv[1];
list( $keuze, $instellingen, $stand, $constante, $litespeed, $laadt, $leeg, $purge ) = $scenarios[ $scenario ];

$map = sys_get_temp_dir() . '/mm-toolkit-test-' . getmypid();
mkdir( $map );
register_shutdown_function(
	function () use ( $map ) {
		@rmdir( $map );
	}
);

define( 'ABSPATH', __DIR__ . '/' );
define( 'WPMU_PLUGIN_DIR', $map );
define( 'WP_PLUGIN_DIR', $map );
define( 'HOUR_IN_SECONDS', 3600 );
if ( null !== $constante ) {
	define( 'MM_TOOLKIT_MODULE_COOKIE_TOESTEMMING', $constante );
}
if ( $litespeed ) {
	define( 'LSCWP_V', '7.9.3' );
}

$GLOBALS['hooks']   = array();
$GLOBALS['geleegd'] = array();
$GLOBALS['acties']  = array();

$keuzes = array(
	'alt_teksten'         => false,
	'hero_preload'        => false,
	'preview_link'        => false,
	'anti_spam'           => false,
	'popup_tik'           => false,
	'jquery_wacht'        => false,
	'schema_basis'        => false,
	'afbeelding_ruimte'   => false,
	'font_preload'        => false,
	'elementor_versie'    => false,
	'tijdelijke_accounts' => false,
	'afbeeldingstitels'   => false,
	'template_css'        => false,
	'kleurprofiel'        => false,
);
if ( null !== $keuze ) {
	$keuzes['cookie_toestemming'] = $keuze;
}
$GLOBALS['opties'] = array(
	'mm_toolkit_modules'         => $keuzes,
	'mm_toolkit_onderhoudsklant' => 0,
	'active_plugins'             => array( 'cookie-law-info/cookie-law-info.php' ),
	'mm_cookie_toestemming'      => $instellingen,
);
if ( null !== $stand ) {
	$GLOBALS['opties']['mm_toolkit_cookie_toestemming_stand'] = $stand;
}

function add_action( $hook, $functie ) {
	$GLOBALS['hooks'][ $hook ][] = $functie;
}
function add_filter( $hook, $functie ) {
	$GLOBALS['hooks'][ $hook ][] = $functie;
}
function do_action( $hook ) {
	$GLOBALS['acties'][] = $hook;
}
function add_shortcode() {}
function register_activation_hook() {}
function register_deactivation_hook() {}
function plugin_basename( $bestand ) {
	return basename( $bestand );
}
function apply_filters( $hook, $waarde ) {
	return $waarde;
}
function did_action() {
	return 0;
}
function is_multisite() {
	return false;
}
function delete_transient() {}
function get_option( $naam, $standaard = false ) {
	return array_key_exists( $naam, $GLOBALS['opties'] ) ? $GLOBALS['opties'][ $naam ] : $standaard;
}
function update_option( $naam, $waarde ) {
	$GLOBALS['opties'][ $naam ] = $waarde;
}
function delete_option( $naam ) {
	unset( $GLOBALS['opties'][ $naam ] );
}
function delete_post_meta_by_key( $sleutel ) {
	$GLOBALS['geleegd'][] = $sleutel;
}
function sanitize_hex_color( $kleur ) {
	return $kleur;
}
function wp_unschedule_hook() {}
function wp_clear_scheduled_hook() {}
// Geen .htaccess in de testmap, dus de echte blokfuncties doen niets.
function get_home_path() {
	return WPMU_PLUGIN_DIR . '/';
}

require dirname( __DIR__ ) . '/mediamora-toolkit.php';

function klopt( $uitkomst, $verwacht, $wat ) {
	global $goed, $totaal, $scenario;
	$totaal++;
	if ( $uitkomst === $verwacht ) {
		$goed++;
		return;
	}
	printf( "FOUT  [%s] %s: %s, verwacht %s\n", $scenario, $wat, var_export( $uitkomst, true ), var_export( $verwacht, true ) );
}

$goed   = 0;
$totaal = 0;
$module = mm_toolkit_modules()['cookie_toestemming'];

klopt( $module['tabblad'], 'koppelingen', 'tabblad' );
klopt( $module['standaard'], false, 'standaard uit' );
klopt( $module['scherm'], 'options-general.php?page=mm-cookies', 'eigen scherm' );
klopt( mm_toolkit_status()['cookie_toestemming']['laden'], $laadt, 'laadt' );
klopt( function_exists( 'mm_cookie_pagina' ), $laadt, 'bestand alleen geladen als de module laadt' );
klopt( isset( $GLOBALS['hooks']['template_redirect'] ), $laadt, 'hook op de voorkant alleen als de module laadt' );
klopt( in_array( 'mm_toolkit_cookie_toestemming_herstel', $GLOBALS['hooks']['init'], true ), true, 'zelfherstel op init' );

mm_toolkit_cookie_toestemming_herstel();

klopt( $GLOBALS['geleegd'], $leeg ? array( '_elementor_element_cache' ) : array(), 'element cache geleegd' );
klopt( $GLOBALS['acties'], $purge ? array( 'litespeed_purge_all' ) : array(), 'LiteSpeed-cache geleegd' );

// Een tweede verzoek met dezelfde stand leegt niets meer.
$GLOBALS['geleegd'] = array();
$GLOBALS['acties']  = array();
mm_toolkit_cookie_toestemming_herstel();
klopt( $GLOBALS['geleegd'], array(), 'tweede keer niets geleegd' );
klopt( $GLOBALS['acties'], array(), 'tweede keer LiteSpeed niet geleegd' );

if ( 'deactiveren' === $scenario ) {
	mm_toolkit_deactiveren();
	klopt( $GLOBALS['geleegd'], array( '_elementor_element_cache' ), 'deactiveren leegt de element cache' );
	klopt( $GLOBALS['acties'], array( 'litespeed_purge_all' ), 'deactiveren leegt LiteSpeed' );
	klopt( get_option( 'mm_toolkit_cookie_toestemming_stand', null ), null, 'deactiveren haalt de stand weg' );
}

printf( "%s: %d van %d gevallen goed\n", $scenario, $goed, $totaal );
exit( $goed === $totaal ? 0 : 1 );

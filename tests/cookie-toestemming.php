<?php
/**
 * Mediamora Toolkit, testgevallen voor Cookies: video en Analytics na
 * toestemming (1.41.0, nieuwe Google-code in 1.43.0): de HTML van de pagina,
 * de instellingen, de controle op losse code en waar de module niets hoort te
 * doen.
 *
 * Draait los van WordPress, alleen vanaf de opdrachtregel:
 *   php tests/cookie-toestemming.php
 * Geeft exitcode 1 als er een geval misgaat.
 */

if ( 'cli' !== PHP_SAPI ) {
	exit;
}

define( 'ABSPATH', __DIR__ . '/' );

$GLOBALS['hooks']   = array();
$GLOBALS['opties']  = array();
$GLOBALS['plugins'] = array( 'cookie-law-info/cookie-law-info.php' );
$GLOBALS['posts']   = array();
$GLOBALS['meta']    = array();
$GLOBALS['admin']   = false;
$GLOBALS['preview'] = false;
$GLOBALS['filters'] = array();

function add_action( $hook, $functie ) {
	$GLOBALS['hooks'][ $hook ][] = $functie;
}
function add_filter() {}
function apply_filters( $hook, $waarde ) {
	return isset( $GLOBALS['filters'][ $hook ] ) ? $GLOBALS['filters'][ $hook ]( $waarde ) : $waarde;
}
function get_option( $naam, $standaard = false ) {
	return array_key_exists( $naam, $GLOBALS['opties'] ) ? $GLOBALS['opties'][ $naam ] : $standaard;
}
function mm_toolkit_plugin_actief( $bestand ) {
	return in_array( $bestand, $GLOBALS['plugins'], true );
}
function is_admin() {
	return $GLOBALS['admin'];
}
function wp_doing_ajax() {
	return false;
}
function wp_doing_cron() {
	return false;
}
function is_feed() {
	return false;
}
function is_robots() {
	return false;
}
function is_trackback() {
	return false;
}
function is_preview() {
	return $GLOBALS['preview'];
}
function is_customize_preview() {
	return false;
}
function sanitize_hex_color( $kleur ) {
	return preg_match( '/^#([A-Fa-f0-9]{3}){1,2}$/', $kleur ) ? $kleur : null;
}
function wp_json_encode( $waarde, $vlaggen = 0 ) {
	return json_encode( $waarde, $vlaggen );
}
function esc_html( $tekst ) {
	return htmlspecialchars( (string) $tekst, ENT_QUOTES );
}
function esc_attr( $tekst ) {
	return htmlspecialchars( (string) $tekst, ENT_QUOTES );
}
function admin_url( $pad = '' ) {
	return 'https://voorbeeld.test/wp-admin/' . $pad;
}
function get_posts( $args ) {
	return 'elementor_snippet' === $args['post_type'] && 'publish' === $args['post_status'] ? $GLOBALS['posts'] : array();
}
function get_post_meta( $id, $sleutel ) {
	return '_elementor_code' === $sleutel && isset( $GLOBALS['meta'][ $id ] ) ? $GLOBALS['meta'][ $id ] : '';
}

// Voor het scherm en het opslaan.
class Doorgestuurd extends Exception {}
function current_user_can() {
	return true;
}
function check_admin_referer() {}
function wp_nonce_field() {}
function submit_button() {}
function wp_unslash( $waarde ) {
	return $waarde;
}
function sanitize_text_field( $tekst ) {
	return trim( (string) $tekst );
}
function esc_url( $url ) {
	return $url;
}
function checked( $een, $twee ) {
	return $een === $twee ? " checked='checked'" : '';
}
function update_option( $naam, $waarde ) {
	$GLOBALS['opties'][ $naam ] = $waarde;
}
function add_query_arg( $sleutel, $waarde, $url ) {
	return $url . '&' . $sleutel . '=' . $waarde;
}
function wp_safe_redirect( $url ) {
	throw new Doorgestuurd( $url );
}

$module = dirname( __DIR__ ) . '/modules/cookie-toestemming.php';
if ( ! is_file( $module ) ) {
	echo "FOUT: modules/cookie-toestemming.php ontbreekt\n";
	exit( 1 );
}
require $module;

$fouten = 0;
$aantal = 0;

function controleer( $naam, $kreeg, $verwacht = true ) {
	global $fouten, $aantal;
	++$aantal;
	if ( $kreeg !== $verwacht ) {
		++$fouten;
		echo "FOUT: $naam\n  verwacht: " . var_export( $verwacht, true ) . "\n  kreeg:    " . var_export( $kreeg, true ) . "\n";
	}
}

function heeft( $html, $stuk ) {
	return false !== strpos( $html, $stuk );
}

function zet( $instellingen, $cookieyes = true ) {
	$GLOBALS['opties']['mm_cookie_toestemming'] = $instellingen;
	$GLOBALS['plugins']                         = $cookieyes ? array( 'cookie-law-info/cookie-law-info.php' ) : array();
}

function pagina( $romp, $kop = '' ) {
	return '<!DOCTYPE html><html lang="nl-NL"><head><title>Test</title>' . $kop . '</head><body class="page">' . $romp . '</body></html>';
}

/**
 * Een widget zoals Elementor hem afdrukt.
 */
function widget( $type, $settings, $binnen, $id = 'abc1234' ) {
	return '<div class="elementor-element elementor-element-' . $id . ' elementor-widget elementor-widget-' . $type . '" data-id="' . $id . '" data-element_type="widget" data-e-type="widget" data-settings="' . esc_attr( json_encode( $settings ) ) . '" data-widget_type="' . $type . '.default"><div class="elementor-widget-container">' . $binnen . '</div></div>';
}

function youtube( $extra = array(), $overlay = '' ) {
	return widget(
		'video',
		$extra + array(
			'youtube_url' => 'https://www.youtube.com/watch?v=XHOmBV4js_E',
			'video_type'  => 'youtube',
			'controls'    => 'yes',
		),
		'<div class="elementor-wrapper elementor-open-inline"><div class="elementor-video"></div>' . $overlay . '</div>'
	);
}

function vimeo( $attribuut = 'src' ) {
	return widget(
		'video',
		array( 'video_type' => 'vimeo' ),
		'<div class="elementor-wrapper elementor-open-inline"><iframe class="elementor-video-iframe" allowfullscreen allow="clipboard-write" title="vimeo Video Player" ' . $attribuut . '="https://player.vimeo.com/video/235215203?color&amp;autopause=0&amp;loop=0#t="></iframe></div>'
	);
}

function playlist( $types = array( 'youtube', 'youtube' ) ) {
	$tabs = array();
	foreach ( $types as $type ) {
		$tabs[] = array( 'type' => $type, 'title' => 'Video' );
	}
	return widget(
		'video-playlist',
		array( 'tabs' => $tabs ),
		'<div class="e-tabs" role="region"><div class="e-tabs-main-area"><div class="e-tab-thumbnail"><img src="https://img.youtube.com/vi/XHOmBV4js_E/maxresdefault.jpg" alt="" loading="lazy" /></div><button type="button">Video</button></div></div>'
	);
}


/* -------------------------------------------------------------------------
 * Instellingen
 * ---------------------------------------------------------------------- */

$standaard = mm_cookie_instellingen();
controleer( 'standaard: video uit', $standaard['video'], false );
controleer( 'standaard: Analytics uit', $standaard['ga'], false );
controleer( 'standaard: wachten op toestemming aan', $standaard['ga_wacht'], true );

foreach ( array( 'G-ABC123DEF4', 'G-1234567890', 'G-ABCDEFGHIJ' ) as $id ) {
	controleer( "geldig meet-ID $id", mm_cookie_meet_id_geldig( $id ) );
}
foreach ( array( '', 'G-', 'g-abc123', 'G-abc123', 'UA-12345-1', 'GTM-ABC123', 'AW-123456', 'G-ABC 123', "G-ABC123\n", 'G-ABC123"', "G-ABC');alert(1)//", ' G-ABC123' ) as $id ) {
	controleer( 'ongeldig meet-ID ' . var_export( $id, true ), mm_cookie_meet_id_geldig( $id ), false );
}

zet( array( 'ga' => true, 'ga_id' => 'G-abc"><script>', 'kleur' => 'red;}body{' ) );
controleer( 'kapot meet-ID uit de optie telt niet', mm_cookie_instellingen()['ga_id'], '' );
controleer( 'kapotte kleur uit de optie telt niet', mm_cookie_instellingen()['kleur'], '' );

// De vorm van de Google-code. Sites van voor 1.43.0 hebben geen ga_code.
$vormen = array(
	'niets opgeslagen'                  => array( array(), 'nieuw' ),
	'geen ga_id, geen ga_code'          => array( array( 'video' => true, 'ga_id' => '' ), 'nieuw' ),
	'ongeldig ga_id, geen ga_code'      => array( array( 'ga' => true, 'ga_id' => 'G-klein' ), 'nieuw' ),
	'ga_id zonder ga_code'              => array( array( 'ga' => true, 'ga_id' => 'G-TEST123456' ), 'config' ),
	'ga_id zonder ga_code, ga uit'      => array( array( 'ga' => false, 'ga_id' => 'G-TEST123456' ), 'config' ),
	'ongeldige waarde met ga_id'        => array( array( 'ga_id' => 'G-TEST123456', 'ga_code' => 'gtm' ), 'config' ),
	'ongeldige waarde zonder ga_id'     => array( array( 'ga_code' => 'gtm' ), 'nieuw' ),
	'waarde van een ander type (true)'  => array( array( 'ga_id' => 'G-TEST123456', 'ga_code' => true ), 'config' ),
	'waarde van een ander type (array)' => array( array( 'ga_id' => 'G-TEST123456', 'ga_code' => array( 'nieuw' ) ), 'config' ),
	'nieuw gekozen'                     => array( array( 'ga_id' => 'G-TEST123456', 'ga_code' => 'nieuw' ), 'nieuw' ),
	'config gekozen zonder ga_id'       => array( array( 'ga_code' => 'config' ), 'config' ),
);
foreach ( $vormen as $naam => $geval ) {
	zet( $geval[0] );
	controleer( "codevorm, $naam", mm_cookie_instellingen()['ga_code'], $geval[1] );
}


/* -------------------------------------------------------------------------
 * Onderdeel A: video
 * ---------------------------------------------------------------------- */

zet( array( 'video' => true ) );

$zonder = pagina( widget( 'heading', array(), '<h2>Kop</h2>' ) );
controleer( 'pagina zonder videowidget blijft gelijk', mm_cookie_pagina( $zonder ), $zonder );

$losse_iframe = pagina( '<p>Tekst</p><iframe src="https://player.vimeo.com/video/1"></iframe>' );
controleer( 'iframe buiten een videowidget blijft gelijk', mm_cookie_pagina( $losse_iframe ), $losse_iframe );

$uit = mm_cookie_pagina( pagina( youtube() ) );
controleer( 'YouTube: handler van Elementor herkent de widget niet meer', heeft( $uit, 'data-widget_type="video.default"><' ), false );
controleer( 'YouTube: oorspronkelijk type bewaard', heeft( $uit, 'data-mm-widget_type="video.default"' ) );
controleer( 'YouTube: soort bekend', heeft( $uit, 'data-mm-soort="youtube"' ) );
controleer( 'YouTube: instellingen blijven staan', heeft( $uit, 'data-settings="{&quot;youtube_url' ) );
controleer( 'YouTube: script één keer', substr_count( $uit, 'id="mm-cookie-video"' ), 1 );
controleer( 'YouTube: CSS één keer', substr_count( $uit, 'id="mm-cookie-video-css"' ), 1 );
controleer( 'script met data-no-defer en data-no-optimize', heeft( $uit, '<script id="mm-cookie-video" data-no-defer="1" data-no-optimize="1">' ) );
controleer( 'script voor </body>', strpos( $uit, 'id="mm-cookie-video"' ) < strpos( $uit, '</body>' ) );
controleer( 'Nederlandse tekst', heeft( $uit, 'Accepteer de cookies om deze video te bekijken.' ) && heeft( $uit, 'Cookie-instellingen' ) );
controleer( 'Engelse tekst', heeft( $uit, 'Accept the cookies to watch this video.' ) && heeft( $uit, 'Cookie settings' ) );

// Zonder video_type in data-settings is het YouTube, de standaard van de widget.
$uit = mm_cookie_pagina( pagina( str_replace( ',&quot;video_type&quot;:&quot;youtube&quot;', '', youtube() ) ) );
controleer( 'YouTube zonder video_type', heeft( $uit, 'data-mm-soort="youtube"' ) );

// Lightbox: die opent zonder de handler, dus ook die attributen moeten weg.
$uit = mm_cookie_pagina( pagina( youtube( array(), '<div class="elementor-custom-embed-image-overlay" data-elementor-open-lightbox="yes" data-elementor-lightbox="{&quot;url&quot;:&quot;https:\/\/www.youtube.com\/embed\/x&quot;}" data-e-action-hash="#elementor-action%3Aaction%3Dlightbox"></div>' ) ) );
controleer( 'lightbox kan niet open', heeft( $uit, ' data-elementor-open-lightbox=' ), false );
controleer( 'lightbox ook niet via de hash in de URL', heeft( $uit, ' data-e-action-hash=' ), false );
controleer( 'lightbox ook niet via de kit-instelling voor alle afbeeldingen', heeft( $uit, ' data-elementor-lightbox=' ), false );
controleer( 'lightbox te herstellen', heeft( $uit, ' data-mm-data-elementor-open-lightbox="yes"' ) );

$uit = mm_cookie_pagina( pagina( vimeo() ) );
controleer( 'Vimeo: geen src meer', heeft( $uit, ' src="https://player.vimeo.com' ), false );
controleer( 'Vimeo: adres bewaard, ongewijzigd', heeft( $uit, ' data-mm-src="https://player.vimeo.com/video/235215203?color&amp;autopause=0&amp;loop=0#t="' ) );
controleer( 'Vimeo: soort bekend', heeft( $uit, 'data-mm-soort="vimeo"' ) );
$uit = mm_cookie_pagina( pagina( vimeo( 'data-src' ) ) );
controleer( 'Vimeo: ook data-src van een lazy loader weg', heeft( $uit, ' data-src=' ), false );
$uit = mm_cookie_pagina( pagina( vimeo() . '<iframe src="https://player.vimeo.com/video/2"></iframe>' ) );
controleer( 'Vimeo: iframe na de widget blijft staan', heeft( $uit, '<iframe src="https://player.vimeo.com/video/2">' ) );

$uit = mm_cookie_pagina( pagina( playlist() ) );
controleer( 'playlist: handler start niet', heeft( $uit, ' data-widget_type="video-playlist.default"' ), false );
controleer( 'playlist: soort bekend', heeft( $uit, 'data-mm-soort="playlist"' ) );
controleer( 'playlist: thumbnail van YouTube niet geladen', heeft( $uit, ' src="https://img.youtube.com' ), false );
controleer( 'playlist: thumbnail bewaard', heeft( $uit, ' data-mm-src="https://img.youtube.com/vi/XHOmBV4js_E/maxresdefault.jpg"' ) );
$gelijk = pagina( playlist( array( 'hosted', 'section' ) ) );
controleer( 'playlist met alleen eigen video blijft gelijk', mm_cookie_pagina( $gelijk ), $gelijk );
controleer( 'playlist met één YouTube-video telt', heeft( mm_cookie_pagina( pagina( playlist( array( 'hosted', 'youtube' ) ) ) ), 'data-mm-soort="playlist"' ) );

$eigen = pagina( widget( 'video', array( 'video_type' => 'hosted' ), '<div class="e-hosted-video elementor-wrapper"><video src="/film.mp4"></video></div>' ) );
controleer( 'eigen video blijft gelijk', mm_cookie_pagina( $eigen ), $eigen );
$leeg = pagina( widget( 'video', array( 'video_type' => 'youtube' ), '' ) );
controleer( 'lege videowidget telt niet', mm_cookie_pagina( $leeg ), $leeg );

$uit = mm_cookie_pagina( pagina( youtube() . '<div data-elementor-type="popup" class="elementor elementor-99 elementor-location-popup">' . vimeo() . '</div>' ) );
controleer( 'popup: beide widgets', substr_count( $uit, 'data-mm-widget_type="video.default"' ), 2 );
controleer( 'popup: script één keer', substr_count( $uit, 'id="mm-cookie-video"' ), 1 );

// Losse code met mm-yt-melding: wel tegenhouden, geen tweede melding.
$uit = mm_cookie_pagina( pagina( youtube() ) );
controleer( 'zonder losse code: melding bij YouTube', heeft( $uit, 'var los=false' ) );
$uit = mm_cookie_pagina( pagina( youtube() . '<script>el.className="mm-yt-melding";</script>' ) );
controleer( 'losse code: geen tweede melding', heeft( $uit, 'var los=true' ) );
controleer( 'losse code: video blijft tegengehouden', heeft( $uit, 'data-mm-widget_type="video.default"' ) );

controleer( 'standaardachtergrond is de tekstkleur van de kit', heeft( $uit, '--e-global-color-text' ) );
// Een <button> heeft van de browser een rand, en van de reset van Hello Elementor ook.
// Eén class wint van [type=button] omdat hij later staat; een knoprand uit de kit weegt zwaarder en blijft.
preg_match_all( '~[^{}]*\.mm-cookie-knop[^{}]*\{[^}]*border(?!-radius)[^}]*\}~', $uit, $randregels );
controleer( 'knoprand: precies deze ene regel, niet zwaarder', $randregels[0], array( '.mm-cookie-knop{border:0}' ) );
controleer( 'knoprand staat na de stijlen in de head', strpos( $uit, '.mm-cookie-knop{border:0}' ) > strpos( $uit, '</head>' ), true );
// Zonder width rekent de browser min-height via de beeldverhouding om naar een breedte.
controleer( 'vlak nooit breder dan de widget', preg_match( '~\.mm-cookie-vlak\{[^}]*(?<![-a-z])width:100%~', $uit ), 1 );
zet( array( 'video' => true, 'kleur' => '#123abc' ) );
$uit = mm_cookie_pagina( pagina( youtube() ) );
controleer( 'eigen achtergrondkleur', heeft( $uit, 'background:#123abc' ) );

$GLOBALS['filters']['mm_cookie_video_teksten'] = function ( $teksten ) {
	$teksten['anders'] = array( 'Eigen </script> tekst', 'Eigen knop' );
	return $teksten;
};
$uit = mm_cookie_pagina( pagina( youtube() ) );
controleer( 'filter past de tekst aan', heeft( $uit, 'Eigen knop' ) );
controleer( 'tekst kan het script niet afsluiten', heeft( $uit, 'Eigen </script>' ), false );
$GLOBALS['filters'] = array();

zet( array( 'video' => true ), false );
$html = pagina( youtube() . vimeo() );
controleer( 'CookieYes ontbreekt: video\'s werken gewoon', mm_cookie_pagina( $html ), $html );
zet( array( 'video' => false ) );
controleer( 'onderdeel uit: pagina gelijk', mm_cookie_pagina( $html ), $html );


/* -------------------------------------------------------------------------
 * Onderdeel B: Google Analytics
 * ---------------------------------------------------------------------- */

$ga   = array( 'ga' => true, 'ga_id' => 'G-TEST123456' );
$html = pagina( '<p>Tekst</p>' );
$bron = '<script async src="https://www.googletagmanager.com/gtag/js?id=G-TEST123456"';

zet( $ga + array( 'ga_wacht' => false ) );
$uit = mm_cookie_pagina( $html );
controleer( 'vinkje uit: gewone gtag', heeft( $uit, $bron ) );
controleer( 'vinkje uit: in de head', strpos( $uit, $bron ) < strpos( $uit, '</head>' ) );
controleer( 'vinkje uit: js en config', heeft( $uit, "gtag('js',new Date())" ) && heeft( $uit, "gtag('config','G-TEST123456')" ) );
controleer( 'vinkje uit: wacht nergens op', heeft( $uit, 'cookieyes' ), false );
controleer( 'vinkje uit: geen videoscript', heeft( $uit, 'mm-cookie-video' ), false );
zet( $ga + array( 'ga_wacht' => false ), false );
controleer( 'vinkje uit werkt zonder CookieYes', heeft( mm_cookie_pagina( $html ), $bron ) );

zet( $ga + array( 'ga_wacht' => true ) );
$uit = mm_cookie_pagina( $html );
controleer( 'vinkje aan: geen gtag in de HTML', heeft( $uit, '<script async src=' ), false );
controleer( 'vinkje aan: wachtscript in de head', strpos( $uit, '<script id="mm-cookie-ga" data-no-defer="1" data-no-optimize="1">' ) < strpos( $uit, '</head>' ) );
controleer( 'vinkje aan: luistert naar CookieYes', heeft( $uit, 'cookieyes_consent_update' ) );
controleer( 'vinkje aan: geen data-cookieyes', heeft( $uit, 'data-cookieyes' ), false );
zet( $ga );
controleer( 'vinkje niet opgeslagen telt als aan', heeft( mm_cookie_pagina( $html ), 'id="mm-cookie-ga"' ) );
zet( $ga, false );
controleer( 'vinkje aan zonder CookieYes: nooit laden', mm_cookie_pagina( $html ), $html );
zet( array( 'ga' => true, 'ga_id' => 'G-klein', 'ga_wacht' => false ) );
controleer( 'ongeldig meet-ID: niets', mm_cookie_pagina( $html ), $html );
zet( array( 'ga' => false, 'ga_id' => 'G-TEST123456', 'ga_wacht' => false ) );
controleer( 'onderdeel uit: niets', mm_cookie_pagina( $html ), $html );

// Beide vormen, met en zonder wachten. Zonder ga_code (de sites van voor
// 1.43.0) hoort hetzelfde te komen als bij "config".
$nieuw = $ga + array( 'ga_code' => 'nieuw' );
foreach ( array( false, true ) as $wacht ) {
	$bij = $wacht ? 'wachten' : 'niet wachten';

	zet( $ga + array( 'ga_wacht' => $wacht ) );
	$oud = mm_cookie_pagina( $html );
	zet( $ga + array( 'ga_wacht' => $wacht, 'ga_code' => 'config' ) );
	$uit = mm_cookie_pagina( $html );
	controleer( "config, $bij: gelijk aan een site zonder ga_code", $uit, $oud );
	controleer( "config, $bij: laadt gtag/js", heeft( $uit, 'https://www.googletagmanager.com/gtag/js?id=' ) );
	controleer( "config, $bij: laadt gtm.js niet", heeft( $uit, 'googletagmanager.com/gtm.js' ), false );
	controleer( "config, $bij: één config", preg_match_all( "~gtag\(\s*'config'~", $uit ), 1 );

	zet( $nieuw + array( 'ga_wacht' => $wacht ) );
	$uit = mm_cookie_pagina( $html );
	controleer( "nieuw, $bij: laadt gtm.js", heeft( $uit, 'https://www.googletagmanager.com/gtm.js?id=' ) );
	controleer( "nieuw, $bij: laadt gtag/js niet", heeft( $uit, 'googletagmanager.com/gtag/js' ), false );
	controleer( "nieuw, $bij: nergens config", heeft( $uit, 'config' ), false );
	controleer( "nieuw, $bij: meet-ID staat erin", heeft( $uit, 'G-TEST123456' ) );
	controleer( "nieuw, $bij: in de head", strpos( $uit, 'id="mm-cookie-ga"' ) < strpos( $uit, '</head>' ) );
	controleer( "nieuw, $bij: geen plaatshouder over", preg_match( '~%[A-Z]+%~', $uit ), 0 );

	foreach ( array( 'config' => $oud, 'nieuw' => $uit ) as $vorm => $code ) {
		$plekken = array(
			strpos( $code, 'dataLayer=' ) ?: strpos( $code, 'dataLayer =' ),
			strpos( $code, 'function gtag()' ) ?: strpos( $code, 'window.gtag =' ),
			strpos( $code, "gtag('js'" ),
			strpos( $code, 'https://www.googletagmanager.com/' ),
		);
		$volgorde = $plekken;
		sort( $volgorde );
		controleer( "$vorm, $bij: dataLayer, gtag, gtag('js'), script", ! in_array( false, $plekken, true ) && $volgorde === $plekken );
		controleer( "$vorm, $bij: inline script blijft inline", heeft( $code, '<script id="mm-cookie-ga" data-no-defer="1" data-no-optimize="1">' ) );
	}
}
zet( $nieuw + array( 'ga_wacht' => true ) );
$uit = mm_cookie_pagina( $html );
controleer( 'nieuw, wachten: geen script van Google in de HTML', heeft( $uit, '<script async src=' ), false );
controleer( 'nieuw, wachten: luistert naar CookieYes', heeft( $uit, 'cookieyes_consent_update' ) );
controleer( 'nieuw, wachten: wacht op het herladen voor een video', heeft( $uit, 'window.mmCookieHerlaadt' ) );
zet( $nieuw, false );
controleer( 'nieuw, wachten zonder CookieYes: nooit laden', mm_cookie_pagina( $html ), $html );

// aanwezig() in de browser: het echte patroon uit de wachtcode.
foreach ( array( 'config' => $ga, 'nieuw' => $nieuw ) as $vorm => $instelling ) {
	zet( $instelling );
	preg_match( '~return /(.+)/\.test\(s\.src\)~', mm_cookie_pagina( $html ), $patroon );
	$patroon = '#' . $patroon[1] . '#';
	controleer( "$vorm: wachtcode herkent gtag/js", preg_match( $patroon, 'https://www.googletagmanager.com/gtag/js?id=G-TEST123456' ), 1 );
	controleer( "$vorm: wachtcode herkent gtm.js", preg_match( $patroon, 'https://www.googletagmanager.com/gtm.js?id=G-TEST123456' ), 1 );
	controleer( "$vorm: wachtcode herkent geen ander script", preg_match( $patroon, 'https://voorbeeld.test/gtmxjs?id=G-TEST123456' ), 0 );
}

// Zelfde meet-ID al op de pagina.
foreach ( array( 'config', 'nieuw' ) as $vorm ) {
	zet( $ga + array( 'ga_wacht' => false, 'ga_code' => $vorm ) );
	$dubbel = array(
		'gewone tag'                  => '<script async src="https://www.googletagmanager.com/gtag/js?id=G-TEST123456"></script>',
		'uitgestelde tag'             => '<script type="litespeed/javascript" data-src="https://www.googletagmanager.com/gtag/js?id=G-TEST123456&amp;l=dataLayer"></script>',
		'losse wachtcode'             => "<script>var ID='G-TEST123456';document.addEventListener('cookieyes_consent_update',function(){gtag('config',ID)})</script>",
		'nieuwe tag'                  => '<script async src="https://www.googletagmanager.com/gtm.js?id=G-TEST123456"></script><script>window.dataLayer=window.dataLayer||[];function gtag(){dataLayer.push(arguments);}gtag(\'js\',new Date());</script>',
		'nieuwe tag, uitgesteld'      => '<script type="litespeed/javascript" data-src="https://www.googletagmanager.com/gtm.js?id=G-TEST123456"></script>',
		'nieuwe tag, losse wachtcode' => "<script>(function(){var ID='G-TEST123456';function laden(){window.dataLayer=window.dataLayer||[];var s=document.createElement('script');s.src='https://www.googletagmanager.com/gtm.js?id='+ID;document.head.appendChild(s);}document.addEventListener('cookieyes_consent_update',laden);})();</script>",
	);
	foreach ( $dubbel as $naam => $code ) {
		$al = pagina( '<p>Tekst</p>', $code );
		controleer( "$vorm, dubbel, $naam: niets erbij", mm_cookie_pagina( $al ), $al );
	}
	$al = pagina( '<p>Tekst</p>' . $dubbel['gewone tag'] );
	controleer( "$vorm, dubbel in de footer: niets erbij", mm_cookie_pagina( $al ), $al );
	$anders = array(
		'ander meet-ID'              => '<script async src="https://www.googletagmanager.com/gtag/js?id=G-ANDERS1234"></script>',
		'langer meet-ID'             => '<script async src="https://www.googletagmanager.com/gtag/js?id=G-TEST1234567"></script>',
		'ander meet-ID, nieuwe tag'  => '<script async src="https://www.googletagmanager.com/gtm.js?id=G-ANDERS1234"></script>',
		'langer meet-ID, nieuwe tag' => '<script async src="https://www.googletagmanager.com/gtm.js?id=G-TEST1234567"></script>',
		'GTM-container'              => "<script>(function(w,d,s,l,i){w[l]=w[l]||[];var f=d.getElementsByTagName(s)[0],j=d.createElement(s);j.async=true;j.src='https://www.googletagmanager.com/gtm.js?id='+i;f.parentNode.insertBefore(j,f);})(window,document,'script','dataLayer','GTM-TEST123');</script>",
		'GTM-container als tag'      => '<script async src="https://www.googletagmanager.com/gtm.js?id=GTM-TEST123"></script>',
		'uitgecommentarieerd'        => '<!-- ' . $dubbel['gewone tag'] . ' -->',
		'alleen genoemd'             => '<script type="application/json">{"id":"G-TEST123456"}</script>',
	);
	foreach ( $anders as $naam => $code ) {
		$uit = mm_cookie_pagina( pagina( '<p>Tekst</p>', $code ) );
		controleer( "$vorm, niet dubbel, $naam: wel laden", substr_count( $uit, 'id="mm-cookie-ga"' ), 1 );
	}
}

// Samen.
zet( $ga + array( 'video' => true ) );
$uit = mm_cookie_pagina( pagina( youtube() ) );
controleer( 'beide onderdelen samen', heeft( $uit, 'id="mm-cookie-ga"' ) && heeft( $uit, 'id="mm-cookie-video"' ) );

$json = '{"a":1}';
controleer( 'geen HTML-pagina blijft gelijk', mm_cookie_pagina( $json ), $json );


/* -------------------------------------------------------------------------
 * Buffer en waar de module niets doet
 * ---------------------------------------------------------------------- */

zet( array( 'video' => true ) );
controleer( 'start op template_redirect', $GLOBALS['hooks']['template_redirect'], array( 'mm_cookie_start' ) );
controleer( 'nodig op de voorkant', mm_cookie_nodig() );

$html = pagina( youtube() );
$half = (int) ( strpos( $html, 'data-widget_type' ) + 5 );
controleer( 'halve HTML wordt opgespaard', mm_cookie_buffer( substr( $html, 0, $half ), PHP_OUTPUT_HANDLER_START | PHP_OUTPUT_HANDLER_FLUSH ), '' );
controleer( 'en in één keer verwerkt', heeft( mm_cookie_buffer( substr( $html, $half ), PHP_OUTPUT_HANDLER_FINAL ), 'data-mm-widget_type="video.default"' ) );

$GLOBALS['admin'] = true;
controleer( 'niet in wp-admin', mm_cookie_nodig(), false );
$GLOBALS['admin'] = false;
$GLOBALS['preview'] = true;
controleer( 'niet in het voorbeeld van een concept', mm_cookie_nodig(), false );
$GLOBALS['preview']       = false;
$_GET['elementor-preview'] = '12';
controleer( 'niet in het editorvenster van Elementor', mm_cookie_nodig(), false );
unset( $_GET['elementor-preview'] );

zet( array( 'video' => true ), false );
controleer( 'geen buffer zonder CookieYes', mm_cookie_nodig(), false );
zet( array() );
controleer( 'geen buffer zonder onderdelen', mm_cookie_nodig(), false );
zet( $ga );
controleer( 'wel met Analytics', mm_cookie_nodig() );
zet( $ga, false );
controleer( 'geen buffer: Analytics wacht op CookieYes dat er niet is', mm_cookie_nodig(), false );

// Namaakversie van Elementor in editmodus.
eval( 'namespace Elementor; class Plugin { public static $instance; public $preview; public $editor; }
class Nep { public $aan = false; public function is_preview_mode() { return $this->aan; } public function is_edit_mode() { return $this->aan; } }
Plugin::$instance = new Plugin(); Plugin::$instance->preview = new Nep(); Plugin::$instance->editor = new Nep();' );
zet( array( 'video' => true ) );
controleer( 'met Elementor, gewone pagina', mm_cookie_nodig() );
\Elementor\Plugin::$instance->preview->aan = true;
controleer( 'niet in previewmodus', mm_cookie_nodig(), false );
\Elementor\Plugin::$instance->preview->aan = false;
\Elementor\Plugin::$instance->editor->aan  = true;
controleer( 'niet in editmodus', mm_cookie_nodig(), false );
\Elementor\Plugin::$instance->editor->aan = false;


/* -------------------------------------------------------------------------
 * Stand voor het legen van de caches
 * ---------------------------------------------------------------------- */

zet( array() );
controleer( 'stand: niets aan', mm_cookie_stand(), '' );
zet( array( 'video' => true ), false );
controleer( 'stand: video zonder CookieYes doet niets', mm_cookie_stand(), '' );
zet( array( 'video' => true ) );
$stand = mm_cookie_stand();
controleer( 'stand: video aan', 0 === strpos( $stand, 'video' ) );
zet( array( 'video' => true, 'kleur' => '#000000' ) );
controleer( 'stand: andere kleur is een andere stand', mm_cookie_stand() !== $stand );

// Letterlijk de standen van 1.42.0: zo leegt de update zelf de cache niet.
foreach ( array( '|G-TEST123456' => false, '|G-TEST123456-wacht' => true ) as $stand => $wacht ) {
	zet( $ga + array( 'ga_wacht' => $wacht ) );
	controleer( "stand $stand: gelijk voor een bestaande site", mm_cookie_stand(), $stand );
	zet( $ga + array( 'ga_wacht' => $wacht, 'ga_code' => 'config' ) );
	controleer( "stand $stand: gelijk na opslaan met de oude code", mm_cookie_stand(), $stand );
	zet( $nieuw + array( 'ga_wacht' => $wacht ) );
	controleer( "stand $stand: anders met de nieuwe code", mm_cookie_stand() !== $stand );
}
zet( array( 'video' => true, 'ga_code' => 'nieuw' ) );
controleer( 'stand: codevorm telt niet zonder Analytics', mm_cookie_stand(), 'video|' );


/* -------------------------------------------------------------------------
 * Meldingen in het scherm
 * ---------------------------------------------------------------------- */

controleer( 'geen losse code', mm_cookie_losse_code(), array() );

$GLOBALS['posts'] = array(
	(object) array( 'ID' => 7, 'post_title' => 'Analytics na toestemming' ),
	(object) array( 'ID' => 8, 'post_title' => 'Iets anders' ),
	(object) array( 'ID' => 9, 'post_title' => 'YouTube-melding' ),
);
$GLOBALS['meta']  = array(
	7 => '<script src="https://www.googletagmanager.com/gtag/js?id=G-X"></script>',
	8 => '<style>a{color:red}</style>',
	9 => '<script>document.addEventListener("cookieyes_consent_update",f);el.className="mm-yt-melding"</script>',
);
$los = mm_cookie_losse_code();
controleer( 'Custom Code: twee gevonden', array_column( $los, 'titel' ), array( 'Analytics na toestemming', 'YouTube-melding' ) );
controleer( 'Custom Code: bewerklink', $los[0]['link'], 'https://voorbeeld.test/wp-admin/post.php?post=7&action=edit' );
controleer( 'Custom Code: wat er gevonden is', $los[1]['gevonden'], array( 'cookieyes_consent_update', 'mm-yt-melding' ) );
$GLOBALS['posts'] = array();

$GLOBALS['plugins'][] = 'admin-site-enhancements/admin-site-enhancements.php';
$GLOBALS['opties']['admin_site_enhancements'] = array(
	'insert_head_body_footer_code' => true,
	'head_code'                    => '<script src="https://www.googletagmanager.com/gtag/js?id=G-X"></script>',
	'body_code'                    => '',
	'footer_code'                  => 'mm-yt-melding',
);
$los = mm_cookie_losse_code();
controleer( 'ASE: head en footer', count( $los ), 2 );
controleer( 'ASE: link naar ASE', heeft( $los[0]['link'], 'tools.php?page=admin-site-enhancements' ) );
$GLOBALS['opties']['admin_site_enhancements']['insert_head_body_footer_code'] = false;
controleer( 'ASE: uitgezette code telt niet', mm_cookie_losse_code(), array() );
$GLOBALS['opties']['admin_site_enhancements']['insert_head_body_footer_code'] = true;
$GLOBALS['plugins'] = array();
controleer( 'ASE niet actief telt niet', mm_cookie_losse_code(), array() );

$GLOBALS['plugins'] = array( 'google-site-kit/google-site-kit.php' );
$GLOBALS['opties']['googlesitekit_active_modules']       = array( 'analytics-4' );
$GLOBALS['opties']['googlesitekit_analytics-4_settings'] = array( 'measurementID' => 'G-X', 'useSnippet' => true );
controleer( 'Site Kit plaatst de tag', count( mm_cookie_losse_code() ), 1 );
$GLOBALS['opties']['googlesitekit_analytics-4_settings']['useSnippet'] = false;
controleer( 'Site Kit zonder tag', mm_cookie_losse_code(), array() );
$GLOBALS['opties']['googlesitekit_analytics-4_settings']['useSnippet'] = true;
$GLOBALS['opties']['googlesitekit_active_modules'] = array( 'search-console' );
controleer( 'Site Kit zonder Analytics', mm_cookie_losse_code(), array() );

zet( array( 'video' => true ), false );
controleer( 'statusregel meldt dat CookieYes ontbreekt', heeft( mm_cookie_status_regel(), 'CookieYes' ) );
zet( $ga, false );
controleer( 'statusregel: Analytics laadt niet', heeft( mm_cookie_status_regel(), 'niet geladen' ) );
zet( array() );
controleer( 'statusregel zonder onderdelen', mm_cookie_status_regel(), 'Nog geen onderdeel aangezet' );


/* -------------------------------------------------------------------------
 * Scherm en opslaan
 * ---------------------------------------------------------------------- */

$GLOBALS['plugins'] = array();

function gekozen_vorm() {
	ob_start();
	mm_cookie_scherm();
	preg_match_all( '~<input type="radio" name="mm_cookie_ga_code" value="(\w+)"([^>]*)>~', ob_get_clean(), $m, PREG_SET_ORDER );
	$uit = array();
	foreach ( $m as $knop ) {
		$uit[ $knop[1] ] = heeft( $knop[2], 'checked' );
	}
	return $uit;
}

zet( array() );
controleer( 'scherm: nieuwe site staat op de nieuwe code', gekozen_vorm(), array( 'nieuw' => true, 'config' => false ) );
zet( $ga );
controleer( 'scherm: bestaande site staat op de oude code', gekozen_vorm(), array( 'nieuw' => false, 'config' => true ) );

function opslaan( $post ) {
	$_POST = $post;
	try {
		mm_cookie_opslaan();
	} catch ( Doorgestuurd $e ) {
		return substr( strrchr( $e->getMessage(), '=' ), 1 );
	}
	return 'niet doorgestuurd';
}

$post = array( 'mm_cookie_ga' => '1', 'mm_cookie_ga_id' => 'G-TEST123456' );
foreach ( array( 'nieuw', 'config' ) as $vorm ) {
	zet( array() );
	controleer( "opslaan: $vorm", opslaan( $post + array( 'mm_cookie_ga_code' => $vorm ) ), 'ok' );
	controleer( "opslaan: $vorm staat in de optie", $GLOBALS['opties']['mm_cookie_toestemming']['ga_code'], $vorm );
}
foreach ( array( 'onbekend' => array( 'mm_cookie_ga_code' => 'gtm' ), 'leeg' => array() ) as $naam => $extra ) {
	zet( $ga );
	controleer( "opslaan: $naam geweigerd", opslaan( $post + $extra ), 'code' );
	controleer( "opslaan: $naam verandert niets", $GLOBALS['opties']['mm_cookie_toestemming'], $ga );
}
controleer( 'opslaan: de weigering heeft een melding', isset( mm_cookie_meldingen()['code'] ) );


echo $fouten ? "$fouten van $aantal gevallen fout\n" : "Alle $aantal gevallen goed\n";
exit( $fouten ? 1 : 0 );

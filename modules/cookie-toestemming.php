<?php
/**
 * Mediamora Toolkit, module: Cookies: video en Analytics na toestemming
 * Wordt alleen geladen als de module aanstaat.
 *
 * Werkt samen met CookieYes (plugin cookie-law-info) en heeft twee onderdelen
 * die los aan en uit kunnen, onder Instellingen > Cookies:
 *
 * A. Video. De Elementor-widgets Video (YouTube en Vimeo) en Video Playlist
 *    laden pas na toestemming. Tot die tijd staat er een melding op het
 *    videovlak, met een knop naar het voorkeurenscherm van CookieYes.
 * B. Google Analytics 4. De tag komt in de head, meteen of pas als analytics
 *    op yes staat. In een van de twee vormen die Google geeft: de nieuwe
 *    (gtm.js, zonder config) of de oude (gtag/js met config). Nooit gemengd,
 *    want gtm.js samen met config wordt door Google niet ondersteund.
 *
 * Waarom de module op de uiteindelijke HTML werkt (een outputbuffer, zoals
 * E-mailadressen afschermen) en niet met hooks op de widgets:
 * - Elementor bewaart de HTML van widgets in _elementor_element_cache. Bij een
 *   gecachete widget draaien de hooks niet. De buffer ziet altijd de HTML die
 *   echt de deur uit gaat, ook van popups en Theme Builder-templates.
 * - Alleen zo is op de hele pagina te zien of er losse code met dezelfde
 *   taak of hetzelfde meet-ID staat.
 *
 * Waarom data-widget_type wordt omgezet: Elementor start de handler van een
 * widget in elementsHandler.runReadyTrigger() op de waarde van dat attribuut
 * (frontend/element_ready/video.default). Zonder die waarde start er niets,
 * wat de overlay, lazy load of autoplay ook zegt, en komt de API van YouTube
 * nooit op de pagina. data-settings blijft staan, zodat animaties en andere
 * algemene handlers blijven werken. De lightbox opent buiten de handler om, op
 * een klik of via de hash in de URL, dus ook die attributen gaan opzij.
 *
 * De beslissing valt altijd in de browser. De HTML is voor iedereen gelijk
 * (tegengehouden), zodat paginacache blijft werken. Het script onderaan de
 * body zet bij toestemming alles terug voordat Elementor start: dat begint
 * pas op jQuery.ready, dus na DOMContentLoaded.
 *
 * Inline scripts krijgen data-no-defer en data-no-optimize, anders maakt
 * LiteSpeed er een uitgestelde data-URI van.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

const MM_COOKIE_OPTIE = 'mm_cookie_toestemming';

/**
 * Adressen waar een videowidget niets van mag laden zonder toestemming, ook
 * geen thumbnail.
 */
const MM_COOKIE_VIDEO_HOSTS = '~(?:youtube(?:-nocookie)?\.com|youtu\.be|ytimg\.com|vimeo\.com|vimeocdn\.com)~i';


/* -------------------------------------------------------------------------
 * Instellingen
 * ---------------------------------------------------------------------- */

function mm_cookie_instellingen() {
	$opgeslagen = get_option( MM_COOKIE_OPTIE, array() );
	$opgeslagen = is_array( $opgeslagen ) ? $opgeslagen : array();
	$id         = isset( $opgeslagen['ga_id'] ) ? $opgeslagen['ga_id'] : '';
	$id         = mm_cookie_meet_id_geldig( $id ) ? $id : '';
	$kleur      = isset( $opgeslagen['kleur'] ) ? $opgeslagen['kleur'] : '';
	$code       = isset( $opgeslagen['ga_code'] ) ? $opgeslagen['ga_code'] : '';

	// Sites van voor 1.43.0 hebben geen ga_code en houden de oude code.
	if ( ! mm_cookie_ga_code_geldig( $code ) ) {
		$code = '' !== $id ? 'config' : 'nieuw';
	}

	return array(
		'video'    => ! empty( $opgeslagen['video'] ),
		'kleur'    => is_string( $kleur ) ? (string) sanitize_hex_color( $kleur ) : '',
		'ga'       => ! empty( $opgeslagen['ga'] ),
		'ga_id'    => $id,
		'ga_code'  => $code,
		'ga_wacht' => ! isset( $opgeslagen['ga_wacht'] ) || (bool) $opgeslagen['ga_wacht'],
	);
}

/**
 * Alleen een meet-ID van Google Analytics 4: G- met hoofdletters en cijfers.
 */
function mm_cookie_meet_id_geldig( $id ) {
	return is_string( $id ) && 1 === preg_match( '/^G-[A-Z0-9]+$/D', $id );
}

/**
 * De vorm van de Google-code: "nieuw" (gtm.js) of "config" (gtag/js met
 * config).
 */
function mm_cookie_ga_code_geldig( $code ) {
	return in_array( $code, array( 'nieuw', 'config' ), true );
}

function mm_cookie_cookieyes_actief() {
	return mm_toolkit_plugin_actief( 'cookie-law-info/cookie-law-info.php' );
}

/**
 * Doet onderdeel A iets? Zonder CookieYes is er niets om toestemming aan te
 * vragen en werken de video's gewoon.
 */
function mm_cookie_video_aan() {
	return mm_cookie_instellingen()['video'] && mm_cookie_cookieyes_actief();
}

/**
 * Doet onderdeel B iets? Moet er gewacht worden terwijl CookieYes er niet is,
 * dan laadt Analytics nooit.
 */
function mm_cookie_ga_aan() {
	$instellingen = mm_cookie_instellingen();
	return $instellingen['ga'] && '' !== $instellingen['ga_id'] && ( ! $instellingen['ga_wacht'] || mm_cookie_cookieyes_actief() );
}

/**
 * Wat de module nu met de pagina's doet, als korte tekst. Verandert die, dan
 * leegt mm_toolkit_cookie_toestemming_herstel() de caches. Begint met "video"
 * als onderdeel A werkt, leeg als er niets gebeurt. Alleen de nieuwe
 * Google-code staat erin: zo houdt een site met de oude code de stand van voor
 * 1.43.0 en leegt de update zelf de caches niet.
 */
function mm_cookie_stand() {
	$instellingen = mm_cookie_instellingen();
	$video        = mm_cookie_video_aan() ? 'video' . $instellingen['kleur'] : '';
	$ga           = mm_cookie_ga_aan() ? $instellingen['ga_id'] . ( $instellingen['ga_wacht'] ? '-wacht' : '' ) . ( 'nieuw' === $instellingen['ga_code'] ? '-nieuw' : '' ) : '';
	return '' === $video . $ga ? '' : $video . '|' . $ga;
}


/* -------------------------------------------------------------------------
 * Buffer
 * ---------------------------------------------------------------------- */

/**
 * Hoort de buffer bij dit verzoek? Alleen de gewone voorkant, en alleen als er
 * een onderdeel werkt.
 */
function mm_cookie_nodig() {

	if ( is_admin() || wp_doing_ajax() || wp_doing_cron() ) {
		return false;
	}

	if ( ( defined( 'REST_REQUEST' ) && REST_REQUEST ) || ( defined( 'XMLRPC_REQUEST' ) && XMLRPC_REQUEST ) || ( defined( 'WP_CLI' ) && WP_CLI ) ) {
		return false;
	}

	if ( is_feed() || is_robots() || is_trackback() || is_preview() || is_customize_preview() ) {
		return false;
	}

	// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Alleen gelezen om te bepalen wat er getoond wordt, er wordt niets opgeslagen.
	if ( isset( $_GET['elementor-preview'] ) ) {
		return false;
	}

	if ( mm_cookie_elementor_bewerkt() ) {
		return false;
	}

	return mm_cookie_video_aan() || mm_cookie_ga_aan();
}

/**
 * Is dit de editor of de preview van Elementor?
 */
function mm_cookie_elementor_bewerkt() {
	if ( ! class_exists( '\Elementor\Plugin' ) ) {
		return false;
	}
	try {
		$elementor = \Elementor\Plugin::$instance;
		return $elementor->preview->is_preview_mode() || $elementor->editor->is_edit_mode();
	} catch ( Throwable $e ) {
		// Elementor is er wel, maar nog niet opgestart.
		return false;
	}
}

add_action( 'template_redirect', 'mm_cookie_start', 1 );

function mm_cookie_start() {
	if ( mm_cookie_nodig() ) {
		ob_start( 'mm_cookie_buffer' );
	}
}

/**
 * Callback van de buffer. Een tussentijdse flush wordt opgespaard tot het
 * einde, want een stuk HTML kan midden in een tag ophouden.
 *
 * @param string $html
 * @param int    $fase
 * @return string
 */
function mm_cookie_buffer( $html, $fase ) {
	static $verzameld = '';

	if ( $fase & PHP_OUTPUT_HANDLER_CLEAN ) {
		$verzameld = '';
		return '';
	}

	$verzameld .= $html;
	if ( ! ( $fase & PHP_OUTPUT_HANDLER_FINAL ) ) {
		return '';
	}

	$alles     = $verzameld;
	$verzameld = '';

	// Geen HTML, zoals een sitemap of een JSON-antwoord van een plugin.
	foreach ( headers_list() as $header ) {
		if ( 0 === stripos( $header, 'content-type:' ) && false === stripos( $header, 'text/html' ) ) {
			return $alles;
		}
	}

	try {
		return mm_cookie_pagina( $alles );
	} catch ( Throwable $e ) {
		return $alles;
	}
}

/**
 * Past beide onderdelen toe op een hele HTML-pagina. Is er niets te doen, dan
 * komt de HTML ongemoeid terug.
 *
 * @param string $html
 * @return string
 */
function mm_cookie_pagina( $html ) {

	if ( false === stripos( $html, '<body' ) ) {
		return $html;
	}

	// Eerst kijken naar losse code, voordat er eigen code bij komt.
	$los = false !== strpos( $html, 'mm-yt-melding' );
	$ga  = mm_cookie_ga_aan() && ! mm_cookie_ga_aanwezig( $html, mm_cookie_instellingen()['ga_id'] );

	if ( mm_cookie_video_aan() ) {
		$nieuw = mm_cookie_video_html( $html );
		if ( $nieuw !== $html ) {
			$html = mm_cookie_invoegen( $nieuw, '</body', mm_cookie_video_code( $los ) );
		}
	}

	if ( $ga ) {
		$instellingen = mm_cookie_instellingen();
		$html         = mm_cookie_invoegen( $html, '</head', mm_cookie_ga_code( $instellingen['ga_id'], $instellingen['ga_wacht'], $instellingen['ga_code'] ) );
	}

	return $html;
}

/**
 * Zet code vóór </head> (de eerste) of </body> (de laatste). Ontbreekt </body>,
 * dan achteraan; ontbreekt </head>, dan vóór <body>.
 */
function mm_cookie_invoegen( $html, $tag, $code ) {
	$plek = '</body' === $tag ? strripos( $html, $tag ) : stripos( $html, $tag );
	if ( false === $plek ) {
		$plek = '</body' === $tag ? strlen( $html ) : (int) stripos( $html, '<body' );
	}
	return substr( $html, 0, $plek ) . $code . substr( $html, $plek );
}


/* -------------------------------------------------------------------------
 * Onderdeel A: video
 * ---------------------------------------------------------------------- */

/**
 * Zet elke videowidget met YouTube of Vimeo op slot.
 *
 * @param string $html
 * @return string
 */
function mm_cookie_video_html( $html ) {

	$uit   = '';
	$pos   = 0;
	$zoek  = 0;
	$merk  = 'data-widget_type="video';
	$opent = '~\G<div\b(?:[^>"\']++|"[^"]*+"|\'[^\']*+\')*+>~i';

	while ( false !== ( $plek = strpos( $html, $merk, $zoek ) ) ) {

		$zoek  = $plek + strlen( $merk );
		$begin = strrpos( substr( $html, $pos, $plek - $pos ), '<' );

		if ( false === $begin || ! preg_match( $opent, $html, $m, 0, $pos + $begin ) ) {
			continue;
		}

		$begin += $pos;
		$tag    = $m[0];
		$binnen = $begin + strlen( $tag );
		if ( $binnen <= $plek ) {
			continue;
		}
		$eind  = mm_cookie_div_eind( $html, $binnen );
		$romp  = substr( $html, $binnen, $eind - $binnen );
		$soort = mm_cookie_video_soort( $tag );

		// Een widget zonder ingevulde video drukt niets af.
		if ( '' === $soort || ( false === strpos( $romp, 'elementor-wrapper' ) && false === strpos( $romp, 'e-tabs' ) ) ) {
			continue;
		}

		$tag = preg_replace(
			'~\sdata-widget_type="([^"]*)"~',
			' data-widget_type="mm-cookie-wacht" data-mm-widget_type="$1" data-mm-soort="' . $soort . '"',
			$tag,
			1
		);

		$uit .= substr( $html, $pos, $begin - $pos ) . $tag . mm_cookie_video_romp( $romp );
		$pos  = $eind;
		$zoek = $eind;
	}

	return $uit . substr( $html, $pos );
}

/**
 * YouTube, Vimeo of playlist, of leeg als er niets tegengehouden hoeft te
 * worden. Zijn de instellingen niet te lezen, dan liever wel dan niet.
 *
 * @param string $tag De openingstag van de widget.
 * @return string
 */
function mm_cookie_video_soort( $tag ) {

	$settings = array();
	if ( preg_match( '~\sdata-settings="([^"]*)"~', $tag, $m ) ) {
		$settings = json_decode( html_entity_decode( $m[1], ENT_QUOTES, 'UTF-8' ), true );
		$settings = is_array( $settings ) ? $settings : array();
	}

	if ( false !== strpos( $tag, 'data-widget_type="video-playlist.' ) ) {
		if ( empty( $settings['tabs'] ) || ! is_array( $settings['tabs'] ) ) {
			return 'playlist';
		}
		foreach ( $settings['tabs'] as $item ) {
			$type = is_array( $item ) && isset( $item['type'] ) ? $item['type'] : 'youtube';
			if ( 'youtube' === $type || 'vimeo' === $type ) {
				return 'playlist';
			}
		}
		return '';
	}

	if ( false === strpos( $tag, 'data-widget_type="video.' ) ) {
		return '';
	}

	// YouTube is de standaard van de widget.
	$type = isset( $settings['video_type'] ) ? $settings['video_type'] : 'youtube';
	return 'youtube' === $type || 'vimeo' === $type ? $type : '';
}

/**
 * Waar houdt de div op waarvan de inhoud op $start begint? Geeft de plek van
 * de sluittag, of het einde van de HTML als die ontbreekt.
 */
function mm_cookie_div_eind( $html, $start ) {
	$diepte = 1;
	$pos    = $start;
	while ( preg_match( '~<(/?)div\b~i', $html, $m, PREG_OFFSET_CAPTURE, $pos ) ) {
		$diepte += '/' === $m[1][0] ? -1 : 1;
		if ( 0 === $diepte ) {
			return $m[0][1];
		}
		$pos = $m[0][1] + strlen( $m[0][0] );
	}
	return strlen( $html );
}

/**
 * Zet binnen een widget de adressen van YouTube en Vimeo opzij, ook die van
 * een lazy loader, en de attributen waarmee de lightbox opent. Alles krijgt
 * data-mm- voor de naam; het script zet het na toestemming terug.
 */
function mm_cookie_video_romp( $romp ) {
	$nieuw = preg_replace_callback(
		'~<[a-z](?:[^>"\']++|"[^"]*+"|\'[^\']*+\')*+>~i',
		function ( $m ) {
			return (string) preg_replace_callback(
				'~(\s)((?:data-|data-lazy-|data-litespeed-)?src(?:set)?|data-elementor-(?:open-)?lightbox|data-e-action-hash)(\s*=\s*)("[^"]*"|\'[^\']*\')~i',
				function ( $a ) {
					if ( false !== stripos( $a[2], 'src' ) && ! preg_match( MM_COOKIE_VIDEO_HOSTS, $a[4] ) ) {
						return $a[0];
					}
					return $a[1] . 'data-mm-' . $a[2] . $a[3] . $a[4];
				},
				$m[0]
			);
		},
		$romp
	);
	return null === $nieuw ? $romp : $nieuw;
}

/**
 * De teksten van de melding, per taalcode van <html lang>. De sleutel "anders"
 * geldt voor alle andere talen.
 */
function mm_cookie_video_teksten() {
	/**
	 * @param array[] $teksten Taalcode => array( melding, knop ).
	 */
	return (array) apply_filters(
		'mm_cookie_video_teksten',
		array(
			'en'     => array( 'Accept the cookies to watch this video.', 'Cookie settings' ),
			'anders' => array( 'Accepteer de cookies om deze video te bekijken.', 'Cookie-instellingen' ),
		)
	);
}

/**
 * CSS en script voor onderdeel A.
 *
 * @param bool $los Staat er al losse YouTube-code met mm-yt-melding?
 * @return string
 */
function mm_cookie_video_code( $los ) {

	$kleur = mm_cookie_instellingen()['kleur'];
	$kleur = '' !== $kleur ? $kleur : 'var(--e-global-color-text,#333)';

	// :where() telt niet mee, dus een eigen afronding van de site wint altijd.
	$css = ':where(.mm-cookie-wacht .elementor-widget-container,.mm-cookie-vlak,.mm-cookie-melding){border-radius:inherit}'
		. '.mm-cookie-vlak{position:relative;display:grid!important;width:100%;min-height:200px}'
		. '.mm-cookie-knop{border:0}'
		. '.mm-cookie-vlak>*{grid-area:1/1;min-width:0}'
		. '.mm-cookie-vlak>:not(.mm-cookie-melding),.mm-cookie-vlak>:not(.mm-cookie-melding) *{visibility:hidden!important}'
		. '.mm-cookie-melding{position:relative;z-index:2;display:flex;flex-direction:column;align-items:center;justify-content:center;gap:16px;box-sizing:border-box;width:100%;min-height:200px;padding:20px;background:' . $kleur . ';color:#fff;text-align:center;font-family:var(--e-global-typography-text-font-family,inherit);font-size:16px;line-height:1.5}'
		. '.mm-cookie-melding p{margin:0;color:inherit;font:inherit}'
		. '.mm-cookie-melding .elementor-button{max-width:100%;white-space:normal;cursor:pointer}';

	$script = <<<'JS'
(function(){
	if (window.mmCookieVideo) return;
	window.mmCookieVideo = true;
	var los=%LOS%, teksten=%TEKSTEN%, soorten=['functional','analytics','performance','advertisement'];
	var namen=['src','srcset','data-src','data-srcset','data-lazy-src','data-lazy-srcset','data-litespeed-src','data-litespeed-srcset','data-elementor-open-lightbox','data-elementor-lightbox','data-e-action-hash'];
	%LEZEN%
	// Alle categorieën die de site kent moeten op yes staan, en minstens één.
	function compleet(keuze){
		var n = 0;
		for (var i = 0; i < soorten.length; i++) {
			if (!(soorten[i] in keuze)) continue;
			if (keuze[soorten[i]] !== 'yes') return false;
			n++;
		}
		return n > 0;
	}
	function vrijgeven(widget){
		widget.setAttribute('data-widget_type', widget.getAttribute('data-mm-widget_type'));
		widget.removeAttribute('data-mm-widget_type');
		widget.removeAttribute('data-mm-soort');
		widget.classList.remove('mm-cookie-wacht');
		widget.querySelectorAll('.mm-cookie-melding').forEach(function(m){ m.remove(); });
		widget.querySelectorAll('.mm-cookie-vlak').forEach(function(v){ v.classList.remove('mm-cookie-vlak'); });
		namen.forEach(function(naam){
			widget.querySelectorAll('[data-mm-' + naam + ']').forEach(function(el){
				el.setAttribute(naam, el.getAttribute('data-mm-' + naam));
				el.removeAttribute('data-mm-' + naam);
			});
		});
	}
	function melden(widget){
		var vlak = widget.querySelector('.elementor-wrapper,.e-tabs');
		if (!vlak || widget.querySelector('.mm-cookie-melding,.mm-yt-melding')) return;
		if (los && widget.getAttribute('data-mm-soort') !== 'vimeo') return;
		var taal = (document.documentElement.lang || '').toLowerCase().split(/[-_]/)[0];
		var tekst = teksten.hasOwnProperty(taal) ? teksten[taal] : teksten.anders;
		var melding = document.createElement('div'), p = document.createElement('p'), knop = document.createElement('button');
		melding.className = 'mm-cookie-melding';
		p.textContent = tekst[0];
		knop.type = 'button';
		knop.className = 'elementor-button mm-cookie-knop';
		knop.textContent = tekst[1];
		melding.appendChild(p);
		melding.appendChild(knop);
		widget.classList.add('mm-cookie-wacht');
		vlak.classList.add('mm-cookie-vlak');
		vlak.appendChild(melding);
	}
	function verwerk(widget){
		if (compleet(lees())) vrijgeven(widget); else melden(widget);
	}
	function allemaal(){ return document.querySelectorAll('[data-mm-widget_type]'); }

	allemaal().forEach(verwerk);

	// Widgets die later op de pagina komen, zoals bij meer laden in een Loop
	// Grid: vlak voordat Elementor de handler zoekt alsnog verwerken.
	function haak(){
		var h = window.elementorFrontend && window.elementorFrontend.elementsHandler;
		if (!h || !h.runReadyTrigger || h.mmCookie) return;
		var oud = h.runReadyTrigger;
		h.mmCookie = true;
		h.runReadyTrigger = function(scope){
			var el = scope && scope.jquery ? scope[0] : scope;
			if (el && el.getAttribute && el.getAttribute('data-mm-widget_type')) verwerk(el);
			return oud.apply(this, arguments);
		};
	}
	haak();
	window.addEventListener('elementor/frontend/init', haak);

	// Losse code kan zijn melding later plaatsen: dan gaat die van ons weg.
	window.addEventListener('load', function(){
		allemaal().forEach(function(widget){
			var eigen = widget.querySelector('.mm-cookie-melding');
			if (!eigen || !widget.querySelector('.mm-yt-melding')) return;
			eigen.parentNode.classList.remove('mm-cookie-vlak');
			eigen.remove();
		});
	});

	// Op document, want een popup zet zijn HTML bij het openen opnieuw neer.
	document.addEventListener('click', function(e){
		if (!e.target || !e.target.closest || !e.target.closest('.mm-cookie-knop')) return;
		e.preventDefault();
		if (typeof window.revisitCkyConsent === 'function') window.revisitCkyConsent();
	}, true);

	// Het event kan voor de cookie uit komen: eerst de keuze uit het event,
	// en pas herladen als de cookie er staat. Zonder cookie zou de melding na
	// het herladen gewoon terugkomen.
	document.addEventListener('cookieyes_consent_update', function(e){
		var keuze = lees(), detail = e.detail || {}, ja = detail.accepted || [], nee = detail.rejected || [];
		soorten.forEach(function(s){
			if (ja.indexOf(s) > -1) keuze[s] = 'yes';
			else if (s in keuze || nee.indexOf(s) > -1) keuze[s] = 'no';
		});
		if (!compleet(keuze) || !allemaal().length || window.mmCookieHerlaadt) return;
		// Analytics wacht op het herladen, anders telt de pagina dubbel.
		window.mmCookieHerlaadt = true;
		var pogingen = 0;
		setTimeout(function kijk(){
			if (compleet(lees())) { window.location.reload(); return; }
			if (++pogingen < 30) { setTimeout(kijk, 100); return; }
			window.mmCookieHerlaadt = false;
			if (window.mmCookieGa) window.mmCookieGa();
		}, 100);
	});
})();
JS;

	$script = strtr(
		$script,
		array(
			'%LOS%'     => $los ? 'true' : 'false',
			'%TEKSTEN%' => (string) wp_json_encode( mm_cookie_video_teksten(), JSON_HEX_TAG | JSON_HEX_AMP ),
			'%LEZEN%'   => mm_cookie_js_lezen(),
		)
	);

	return '<style id="mm-cookie-video-css">' . $css . '</style>'
		. '<script id="mm-cookie-video" data-no-defer="1" data-no-optimize="1">' . $script . '</script>';
}

/**
 * De functie lees(): de cookie van CookieYes als object, bijvoorbeeld
 * { analytics: 'yes', advertisement: 'no' }. Zonder cookie een leeg object.
 */
function mm_cookie_js_lezen() {
	return <<<'JS'
function lees(){
		var m = document.cookie.match(/(?:^|;\s*)cookieyes-consent=([^;]*)/), keuze = {}, tekst;
		if (!m) return keuze;
		try { tekst = decodeURIComponent(m[1]); } catch (err) { tekst = m[1]; }
		tekst.split(',').forEach(function(deel){
			var i = deel.indexOf(':');
			if (i > 0) keuze[deel.slice(0, i).trim()] = deel.slice(i + 1).trim();
		});
		return keuze;
	}
JS;
}


/* -------------------------------------------------------------------------
 * Onderdeel B: Google Analytics 4
 * ---------------------------------------------------------------------- */

/**
 * Staat er al een script met dit meet-ID op de pagina dat de tag laadt of
 * instelt? In de oude en de nieuwe vorm, ook uitgesteld (data-src) en als losse
 * wachtcode. Commentaar telt niet, een script dat het ID alleen noemt niet, en
 * een GTM-container (GTM-ID) ook niet.
 *
 * @param string $html
 * @param string $id
 * @return bool
 */
function mm_cookie_ga_aanwezig( $html, $id ) {

	if ( false === strpos( $html, $id ) ) {
		return false;
	}

	$pos = 0;
	while ( preg_match( '~<!--|<script\b~i', $html, $m, PREG_OFFSET_CAPTURE, $pos ) ) {
		$begin = $m[0][1];
		$sluit = '<!--' === $m[0][0] ? '-->' : '</script';
		$eind  = stripos( $html, $sluit, $begin + 4 );
		$eind  = false === $eind ? strlen( $html ) : $eind;
		$pos   = $eind;
		if ( '-->' === $sluit ) {
			continue;
		}
		$script = substr( $html, $begin, $eind - $begin );
		if ( preg_match( '~' . preg_quote( $id, '~' ) . '(?![A-Za-z0-9])~', $script ) && ( false !== strpos( $script, 'gtag' ) || false !== strpos( $script, 'googletagmanager.com' ) ) ) {
			return true;
		}
	}

	return false;
}

/**
 * De tag voor in de head. Zonder wachten staat hij er meteen. Met wachten laadt
 * het script pas als analytics op yes staat, uit de cookie of uit het event.
 *
 * De volgorde is steeds dataLayer, gtag, gtag('js') en dan het script. Alleen
 * de oude vorm heeft daarvoor nog gtag('config').
 *
 * Geen data-cookieyes: CookieYes zet bij accepteren alleen een src terug,
 * waardoor een inline loader nooit zou starten. De blokkeerlijst van CookieYes
 * noemt vaak alleen gtag/js en niet gtm.js, dus het wachten gebeurt hier.
 *
 * @param string $id    Geldig meet-ID.
 * @param bool   $wacht
 * @param string $code  "nieuw" of "config".
 * @return string
 */
function mm_cookie_ga_code( $id, $wacht, $code ) {

	$bron = 'https://www.googletagmanager.com/' . ( 'nieuw' === $code ? 'gtm.js' : 'gtag/js' ) . '?id=' . $id;

	if ( ! $wacht ) {
		$config = 'nieuw' === $code ? '' : "gtag('config','" . $id . "');";
		return '<script id="mm-cookie-ga" data-no-defer="1" data-no-optimize="1">window.dataLayer=window.dataLayer||[];function gtag(){dataLayer.push(arguments);}'
			. "gtag('js',new Date());" . $config . '</script>'
			// phpcs:ignore WordPress.WP.EnqueuedResources.NonEnqueuedScript -- Komt via de buffer in de head, pas als vaststaat dat de tag er nog niet is.
			. '<script async src="' . $bron . '"></script>';
	}

	$script = <<<'JS'
(function(){
	if (window.mmCookieGa) return;
	var id='%ID%', geladen = false, mag = false;
	%LEZEN%
	// De tag met dit meet-ID, in de oude of de nieuwe vorm.
	function aanwezig(){
		return Array.prototype.some.call(document.scripts, function(s){
			return /\/(?:gtag\/js|gtm\.js)\?/.test(s.src) && new RegExp('[?&]id=' + id + '(&|$)').test(s.src);
		});
	}
	function laden(){
		// Herlaadt de pagina voor een video, dan telt de weergave daarna.
		if (geladen || !mag || window.mmCookieHerlaadt) return;
		geladen = true;
		if (aanwezig()) return;
		window.dataLayer = window.dataLayer || [];
		window.gtag = window.gtag || function(){ window.dataLayer.push(arguments); };
		window.gtag('js', new Date());
%CONFIG%		var s = document.createElement('script');
		s.async = true;
		s.src = '%BRON%';
		document.head.appendChild(s);
	}
	window.mmCookieGa = laden;
	// Het event kan voor de cookie uit komen, en CookieYes houdt scripts van
	// Google tegen zolang zijn eigen keuze niet is opgeslagen. Dus hooguit een
	// seconde wachten op de cookie, en dan toch laden.
	document.addEventListener('cookieyes_consent_update', function(e){
		mag = ((e.detail && e.detail.accepted) || []).indexOf('analytics') > -1;
		if (!mag || geladen) return;
		var pogingen = 0;
		setTimeout(function kijk(){
			if (lees().analytics === 'yes' || ++pogingen > 20) laden();
			else setTimeout(kijk, 50);
		}, 0);
	});
	if (lees().analytics === 'yes') { mag = true; laden(); }
})();
JS;

	return '<script id="mm-cookie-ga" data-no-defer="1" data-no-optimize="1">'
		. strtr(
			$script,
			array(
				'%ID%'     => $id,
				'%BRON%'   => $bron,
				'%CONFIG%' => 'nieuw' === $code ? '' : "\t\twindow.gtag('config', id);\n",
				'%LEZEN%'  => mm_cookie_js_lezen(),
			)
		)
		. '</script>';
}


/* -------------------------------------------------------------------------
 * Losse code die hetzelfde doet
 * ---------------------------------------------------------------------- */

/**
 * Welke kenmerken van cookie- of trackingcode staan er in deze code?
 *
 * @return string[]
 */
function mm_cookie_kenmerken( $code ) {
	$gevonden = array();
	foreach ( array( 'googletagmanager.com', 'cookieyes_consent_update', 'mm-yt-melding' ) as $kenmerk ) {
		if ( is_string( $code ) && false !== strpos( $code, $kenmerk ) ) {
			$gevonden[] = $kenmerk;
		}
	}
	return $gevonden;
}

/**
 * Zoekt losse code in Elementor Custom Code, ASE en Site Kit. Alleen lezen, en
 * alleen op het instellingenscherm.
 *
 * @return array[] Per vondst titel, plek, link en gevonden.
 */
function mm_cookie_losse_code() {

	$los = array();

	$snippets = get_posts(
		array(
			'post_type'      => 'elementor_snippet',
			'post_status'    => 'publish',
			'posts_per_page' => -1,
		)
	);
	foreach ( $snippets as $snippet ) {
		$gevonden = mm_cookie_kenmerken( get_post_meta( $snippet->ID, '_elementor_code', true ) );
		if ( $gevonden ) {
			$los[] = array(
				'titel'    => '' !== $snippet->post_title ? $snippet->post_title : 'Zonder titel (' . (int) $snippet->ID . ')',
				'plek'     => 'Elementor Custom Code',
				'link'     => admin_url( 'post.php?post=' . (int) $snippet->ID . '&action=edit' ),
				'gevonden' => $gevonden,
			);
		}
	}

	$ase = get_option( 'admin_site_enhancements', array() );
	if ( ( defined( 'ASENHA_VERSION' ) || mm_toolkit_plugin_actief( 'admin-site-enhancements/admin-site-enhancements.php' ) ) && is_array( $ase ) && ! empty( $ase['insert_head_body_footer_code'] ) ) {
		foreach ( array(
			'head_code'   => 'Code in de head',
			'body_code'   => 'Code in de body',
			'footer_code' => 'Code in de footer',
		) as $sleutel => $titel ) {
			$gevonden = mm_cookie_kenmerken( isset( $ase[ $sleutel ] ) ? $ase[ $sleutel ] : '' );
			if ( $gevonden ) {
				$los[] = array(
					'titel'    => $titel,
					'plek'     => 'ASE',
					'link'     => admin_url( 'tools.php?page=admin-site-enhancements#custom-code' ),
					'gevonden' => $gevonden,
				);
			}
		}
	}

	$modules = get_option( 'googlesitekit_active_modules', array() );
	$tag     = get_option( 'googlesitekit_analytics-4_settings', array() );
	if ( mm_toolkit_plugin_actief( 'google-site-kit/google-site-kit.php' ) && in_array( 'analytics-4', (array) $modules, true )
		&& is_array( $tag ) && ! empty( $tag['useSnippet'] ) && ! empty( $tag['measurementID'] ) ) {
		$los[] = array(
			'titel'    => 'Analytics-tag van Site Kit (' . $tag['measurementID'] . ')',
			'plek'     => 'Site Kit van Google',
			'link'     => admin_url( 'admin.php?page=googlesitekit-settings' ),
			'gevonden' => array( 'plaatst zelf de Analytics-tag' ),
		);
	}

	return $los;
}


/* -------------------------------------------------------------------------
 * Beheer: Instellingen > Cookies
 * ---------------------------------------------------------------------- */

add_action( 'admin_menu', 'mm_cookie_menu' );

function mm_cookie_menu() {
	add_options_page( 'Cookies: video en Analytics', 'Cookies', 'manage_options', 'mm-cookies', 'mm_cookie_scherm' );
}

add_action( 'admin_post_mm_cookie_opslaan', 'mm_cookie_opslaan' );

/**
 * De meldingen na het opslaan. In de URL staat alleen de sleutel.
 */
function mm_cookie_meldingen() {
	return array(
		'ok'    => array( 'success', 'Opgeslagen.' ),
		'id'    => array( 'error', 'Niet opgeslagen: dat is geen meet-ID van Google Analytics 4. Dat begint met G- en heeft daarna alleen hoofdletters en cijfers.' ),
		'leeg'  => array( 'error', 'Niet opgeslagen: vul een meet-ID in om Google Analytics aan te zetten.' ),
		'code'  => array( 'error', 'Niet opgeslagen: kies de nieuwe of de oude Google-code.' ),
		'kleur' => array( 'error', 'Niet opgeslagen: vul de achtergrondkleur in als #rrggbb, of laat het veld leeg.' ),
	);
}

function mm_cookie_terug( $melding ) {
	wp_safe_redirect( add_query_arg( 'mm_cookie', $melding, admin_url( 'options-general.php?page=mm-cookies' ) ) );
	exit;
}

function mm_cookie_opslaan() {
	if ( ! current_user_can( 'manage_options' ) ) {
		wp_die( 'Geen toegang.' );
	}
	check_admin_referer( 'mm_cookie_opslaan' );

	$id    = isset( $_POST['mm_cookie_ga_id'] ) ? sanitize_text_field( wp_unslash( $_POST['mm_cookie_ga_id'] ) ) : '';
	$kleur = isset( $_POST['mm_cookie_kleur'] ) ? sanitize_text_field( wp_unslash( $_POST['mm_cookie_kleur'] ) ) : '';
	$code  = isset( $_POST['mm_cookie_ga_code'] ) ? sanitize_text_field( wp_unslash( $_POST['mm_cookie_ga_code'] ) ) : '';
	$ga    = ! empty( $_POST['mm_cookie_ga'] );

	if ( '' !== $id && ! mm_cookie_meet_id_geldig( $id ) ) {
		mm_cookie_terug( 'id' );
	}
	if ( $ga && '' === $id ) {
		mm_cookie_terug( 'leeg' );
	}
	if ( ! mm_cookie_ga_code_geldig( $code ) ) {
		mm_cookie_terug( 'code' );
	}
	if ( '' !== $kleur && ! sanitize_hex_color( $kleur ) ) {
		mm_cookie_terug( 'kleur' );
	}

	// De caches gaan op het volgende verzoek leeg, zie
	// mm_toolkit_cookie_toestemming_herstel().
	update_option(
		MM_COOKIE_OPTIE,
		array(
			'video'    => ! empty( $_POST['mm_cookie_video'] ),
			'kleur'    => $kleur,
			'ga'       => $ga,
			'ga_id'    => $id,
			'ga_code'  => $code,
			'ga_wacht' => ! empty( $_POST['mm_cookie_ga_wacht'] ),
		),
		true
	);
	mm_cookie_terug( 'ok' );
}

/**
 * Korte regel voor de moduletabel van de toolkit.
 */
function mm_cookie_status_regel() {

	$instellingen = mm_cookie_instellingen();
	$delen        = array();

	if ( $instellingen['video'] ) {
		$delen[] = mm_cookie_video_aan() ? 'Video na toestemming' : '<span style="color:#b32d2e;">Video: CookieYes is niet actief, video\'s laden gewoon</span>';
	}
	if ( $instellingen['ga'] && '' === $instellingen['ga_id'] ) {
		$delen[] = '<span style="color:#b32d2e;">Analytics: geen geldig meet-ID</span>';
	} elseif ( $instellingen['ga'] && ! mm_cookie_ga_aan() ) {
		$delen[] = '<span style="color:#b32d2e;">Analytics wordt niet geladen: CookieYes is niet actief</span>';
	} elseif ( $instellingen['ga'] ) {
		$delen[] = esc_html( 'Analytics ' . $instellingen['ga_id'] . ( $instellingen['ga_wacht'] ? ' na toestemming' : ' zonder toestemming' ) );
	}

	return $delen ? implode( '<br>', $delen ) : 'Nog geen onderdeel aangezet';
}

function mm_cookie_scherm() {

	if ( ! current_user_can( 'manage_options' ) ) {
		return;
	}

	$instellingen = mm_cookie_instellingen();
	$meldingen    = mm_cookie_meldingen();

	echo '<div class="wrap"><h1>Cookies: video en Analytics na toestemming</h1>';

	// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Alleen gelezen om te bepalen wat er getoond wordt, er wordt niets opgeslagen.
	$melding = isset( $_GET['mm_cookie'] ) ? sanitize_key( wp_unslash( $_GET['mm_cookie'] ) ) : '';
	if ( isset( $meldingen[ $melding ] ) ) {
		echo '<div class="notice notice-' . esc_attr( $meldingen[ $melding ][0] ) . ' is-dismissible"><p>' . esc_html( $meldingen[ $melding ][1] ) . '</p></div>';
	}

	if ( ! mm_cookie_cookieyes_actief() ) {
		echo '<div class="notice notice-error"><p><strong>CookieYes is niet actief.</strong> Video\'s laden daarom gewoon, zonder melding. ';
		echo $instellingen['ga'] && $instellingen['ga_wacht']
			? 'Google Analytics wordt op dit moment <strong>nooit geladen</strong>, want er is niets dat toestemming kan geven. Zet CookieYes aan of haal het vinkje "Wachten op toestemming" weg.'
			: 'Google Analytics met "Wachten op toestemming" wordt dan nooit geladen.';
		echo '</p></div>';
	}

	$los = mm_cookie_losse_code();
	if ( $los ) {
		echo '<div class="notice notice-warning"><p><strong>Er staat al losse code op de site die met cookies of Analytics te maken heeft.</strong> De module verandert daar niets aan. Kijk of die code weg kan als je het onderdeel hieronder aanzet, anders gebeurt hetzelfde misschien twee keer.</p><ul style="list-style:disc;padding-left:20px;">';
		foreach ( $los as $regel ) {
			echo '<li>' . esc_html( $regel['plek'] ) . ': <a href="' . esc_url( $regel['link'] ) . '">' . esc_html( $regel['titel'] ) . '</a> (' . esc_html( implode( ', ', $regel['gevonden'] ) ) . ')</li>';
		}
		echo '</ul></div>';
	}

	echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '">';
	echo '<input type="hidden" name="action" value="mm_cookie_opslaan">';
	wp_nonce_field( 'mm_cookie_opslaan' );

	echo '<h2>Video</h2>';
	echo '<p style="max-width:760px;">Voor de Elementor-widgets Video (YouTube en Vimeo) en Video Playlist, ook in popups en templates. Zolang een bezoeker niet alle cookiecategorieën heeft geaccepteerd, laadt de video niet en staat er een melding met een knop naar de cookie-instellingen. Na het accepteren herlaadt de pagina.</p>';
	echo '<table class="form-table" role="presentation"><tbody>';
	echo '<tr><th scope="row">Video na toestemming</th><td><label><input type="checkbox" name="mm_cookie_video" value="1"' . checked( $instellingen['video'], true, false ) . '> Video\'s pas laden na toestemming</label></td></tr>';
	echo '<tr><th scope="row"><label for="mm_cookie_kleur">Achtergrondkleur</label></th><td><input type="text" class="small-text" style="width:110px;" id="mm_cookie_kleur" name="mm_cookie_kleur" value="' . esc_attr( $instellingen['kleur'] ) . '" placeholder="#333333" maxlength="7"> <span class="description">Leeg is de tekstkleur van de Elementor-kit. De tekst is altijd wit, dus kies hier een donkere kleur als de tekstkleur van de site licht is.</span></td></tr>';
	echo '</tbody></table>';

	echo '<h2>Google Analytics</h2>';
	echo '<p style="max-width:760px;">Alleen Google Analytics 4. Staat er op een pagina al een tag met hetzelfde meet-ID, dan voegt de module niets toe.</p>';
	echo '<table class="form-table" role="presentation"><tbody>';
	echo '<tr><th scope="row">Google Analytics</th><td><label><input type="checkbox" name="mm_cookie_ga" value="1"' . checked( $instellingen['ga'], true, false ) . '> Google Analytics plaatsen</label></td></tr>';
	echo '<tr><th scope="row"><label for="mm_cookie_ga_id">Meet-ID</label></th><td><input type="text" class="regular-text" id="mm_cookie_ga_id" name="mm_cookie_ga_id" value="' . esc_attr( $instellingen['ga_id'] ) . '" placeholder="G-XXXXXXXXXX"></td></tr>';
	echo '<tr><th scope="row">Google-code</th><td><fieldset><legend class="screen-reader-text">Google-code</legend>';
	echo '<label><input type="radio" name="mm_cookie_ga_code" value="nieuw"' . checked( $instellingen['ga_code'], 'nieuw', false ) . '> Nieuwe Google-code (gtm.js)</label><br>';
	echo '<label><input type="radio" name="mm_cookie_ga_code" value="config"' . checked( $instellingen['ga_code'], 'config', false ) . '> Oude Google-code (gtag.js met config)</label>';
	echo '<p class="description">Kies de vorm die Google bij deze property geeft. Bestaande sites kunnen op de oude blijven.</p></fieldset></td></tr>';
	echo '<tr><th scope="row">Toestemming</th><td><label><input type="checkbox" name="mm_cookie_ga_wacht" value="1"' . checked( $instellingen['ga_wacht'], true, false ) . '> Wachten op toestemming</label><p class="description">Aan: laadt pas als de bezoeker analytische cookies accepteert in CookieYes. Uit: laadt altijd, meteen.</p></td></tr>';
	echo '</tbody></table>';

	submit_button( 'Opslaan' );
	echo '</form></div>';
}

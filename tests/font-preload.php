<?php
/**
 * Mediamora Toolkit, testgevallen voor Lettertype voorladen.
 *
 * Draait los van WordPress, alleen vanaf de opdrachtregel:
 *   php tests/font-preload.php
 * Geeft exitcode 1 als er een geval misgaat.
 */

if ( 'cli' !== PHP_SAPI ) {
	exit;
}

define( 'ABSPATH', __DIR__ . '/' );

// Het modulebestand roept bij het laden alleen add_action aan.
function add_action() {}
function trailingslashit( $tekst ) {
	return rtrim( $tekst, '/\\' ) . '/';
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

$latin  = 'U+0000-00FF, U+0131, U+0152-0153, U+02BB-02BC, U+2000-206F, U+20AC, U+2122, U+FEFF, U+FFFD';
$ext    = 'U+0100-02BA, U+02BD-02C5, U+1E00-1E9F, U+2020, U+20A0-20AB';
$basis  = 'https://voorbeeld.nl/wp-content/uploads/elementor/google-fonts/fonts/';
$blok   = function ( $stijl, $gewicht, $bestand, $bereik ) use ( $basis ) {
	return "/* x */\n@font-face {\n  font-family: 'Montserrat';\n  font-style: $stijl;\n  font-weight: $gewicht;\n  font-display: swap;\n  src: url($basis$bestand) format('woff2');\n  unicode-range: $bereik;\n}\n";
};

// Zoals Elementor het neerzet: per gewicht eerst alle cursieve subsets, dan
// de rechte. Variabel lettertype, dus per stijl één latin-bestand.
$css = '';
foreach ( array( 'italic', 'normal' ) as $stijl ) {
	foreach ( array( 100, 300, 400, 700, 900 ) as $gewicht ) {
		$css .= $blok( $stijl, $gewicht, 'montserrat-ext-' . $stijl . '.woff2', $ext );
		$css .= $blok( $stijl, $gewicht, 'montserrat-' . ( 'italic' === $stijl ? '76393105' : '49e242af' ) . '.woff2', $latin );
	}
}

controleer( 'recht 300 pakt het rechte latin-bestand, niet het cursieve', mm_font_preload_zoek_url( $css, 300, 'normal' ), $basis . 'montserrat-49e242af.woff2' );
controleer( 'cursief 400', mm_font_preload_zoek_url( $css, 400, 'italic' ), $basis . 'montserrat-76393105.woff2' );
controleer( 'gewicht dat niet bestaat', mm_font_preload_zoek_url( $css, 500, 'normal' ), '' );
controleer( 'lege css', mm_font_preload_zoek_url( '', 400, 'normal' ), '' );

// Statisch lettertype: per gewicht een eigen bestand.
$statisch = $blok( 'normal', 400, 'kleeone-400.woff2', $latin ) . $blok( 'normal', 600, 'kleeone-600.woff2', $latin ) . $blok( 'normal', 600, 'kleeone-jp.woff2', 'U+25ee8, U+25f23' );
controleer( 'statisch 600', mm_font_preload_zoek_url( $statisch, 600, 'normal' ), $basis . 'kleeone-600.woff2' );
controleer( 'alleen japanse subset telt niet', mm_font_preload_zoek_url( $blok( 'normal', 400, 'jp.woff2', 'U+25ee8' ), 400, 'normal' ), '' );

// Bereik bij een variabel lettertype, url tussen aanhalingstekens, geen font-style.
$bereik = "@font-face{font-family:'X';font-weight:100 900;src:url('{$basis}x-var.woff2') format('woff2');unicode-range:$latin}";
controleer( 'gewichtsbereik 100 900', mm_font_preload_zoek_url( $bereik, 300, 'normal' ), $basis . 'x-var.woff2' );
controleer( 'buiten het bereik', mm_font_preload_zoek_url( str_replace( '100 900', '400 700', $bereik ), 300, 'normal' ), '' );

// Latin-ext begint niet met U+0000-00FF en telt dus niet, ook niet als
// U+0000-00FF later in de lijst zou staan.
controleer( 'latin-ext', mm_font_preload_zoek_url( $blok( 'normal', 400, 'ext.woff2', $ext . ', U+0000-00FF' ), 400, 'normal' ), '' );

// Geen woff2 in src.
controleer( 'alleen woff', mm_font_preload_zoek_url( str_replace( '.woff2', '.woff', $blok( 'normal', 400, 'a.woff2', $latin ) ), 400, 'normal' ), '' );

// Gewicht uit de kit.
controleer( 'gewicht leeg', mm_font_preload_gewicht( '' ), 400 );
controleer( 'gewicht normal', mm_font_preload_gewicht( 'normal' ), 400 );
controleer( 'gewicht bold', mm_font_preload_gewicht( 'bold' ), 700 );
controleer( 'gewicht 300', mm_font_preload_gewicht( '300' ), 300 );
controleer( 'gewicht onzin', mm_font_preload_gewicht( '3x' ), 400 );

// Typografie uit de kit.
$kit = array(
	'system_typography' => array(
		array( '_id' => 'primary', 'typography_font_family' => 'Klee One', 'typography_font_weight' => '600' ),
		array( '_id' => 'secondary', 'typography_font_family' => 'Montserrat', 'typography_font_weight' => '400' ),
		array( '_id' => 'text', 'typography_font_family' => 'Montserrat', 'typography_font_weight' => '300', 'typography_font_style' => 'normal' ),
		array( '_id' => 'accent', 'typography_font_family' => '' ),
	),
);
controleer( 'kit text', mm_font_preload_kit_typografie( $kit, 'text' ), array( 'familie' => 'Montserrat', 'gewicht' => 300, 'stijl' => 'normal' ) );
controleer( 'kit primary', mm_font_preload_kit_typografie( $kit, 'primary' ), array( 'familie' => 'Klee One', 'gewicht' => 600, 'stijl' => 'normal' ) );
controleer( 'kit zonder lettertype', mm_font_preload_kit_typografie( $kit, 'accent' ), null );
controleer( 'kit zonder dit id', mm_font_preload_kit_typografie( $kit, 'bestaat-niet' ), null );
controleer( 'kit leeg', mm_font_preload_kit_typografie( array(), 'text' ), null );
$cursief = array( 'system_typography' => array( array( '_id' => 'text', 'typography_font_family' => 'Lora', 'typography_font_style' => 'italic' ) ) );
controleer( 'kit cursief', mm_font_preload_kit_typografie( $cursief, 'text' ), array( 'familie' => 'Lora', 'gewicht' => 400, 'stijl' => 'italic' ) );

// Pad van het css-bestand.
$uploads = array( 'baseurl' => 'https://voorbeeld.nl/wp-content/uploads', 'basedir' => '/srv/www/wp-content/uploads' );
controleer( 'css-pad montserrat', mm_font_preload_css_pad( 'Montserrat', $uploads ), '/srv/www/wp-content/uploads/elementor/google-fonts/css/montserrat.css' );
controleer( 'css-pad Klee One', mm_font_preload_css_pad( 'Klee One', $uploads ), '/srv/www/wp-content/uploads/elementor/google-fonts/css/kleeone.css' );
controleer( 'css-pad met rare tekens', mm_font_preload_css_pad( '../etc', $uploads ), '' );

// Pad van het woff2-bestand.
controleer( 'pad https', mm_font_preload_pad( $basis . 'montserrat-49e242af.woff2', $uploads ), '/srv/www/wp-content/uploads/elementor/google-fonts/fonts/montserrat-49e242af.woff2' );
controleer( 'pad http in de css', mm_font_preload_pad( str_replace( 'https:', 'http:', $basis ) . 'a.woff2', $uploads ), '/srv/www/wp-content/uploads/elementor/google-fonts/fonts/a.woff2' );
controleer( 'pad met query', mm_font_preload_pad( $basis . 'a.woff2?ver=1', $uploads ), '/srv/www/wp-content/uploads/elementor/google-fonts/fonts/a.woff2' );
controleer( 'pad ander domein', mm_font_preload_pad( 'https://fonts.gstatic.com/s/a.woff2', $uploads ), '' );
controleer( 'pad buiten de map', mm_font_preload_pad( $basis . '../css/a.woff2', $uploads ), '' );
controleer( 'pad submap', mm_font_preload_pad( $basis . 'sub/a.woff2', $uploads ), '' );

// Custom Fonts van Elementor Pro: varianten uit elementor_font_files.
$media  = 'https://voorbeeld.nl/wp-content/uploads/2026/12/';
$bestand = function ( $naam ) use ( $media ) {
	return array( 'id' => 1, 'url' => $media . $naam );
};
$poppins = array(
	array( 'font_weight' => '400', 'font_style' => 'normal', 'woff2' => $bestand( 'poppins-400.woff2' ), 'woff' => $bestand( 'poppins-400.woff' ), 'ttf' => $bestand( 'poppins-400.ttf' ) ),
	array( 'font_weight' => '600', 'font_style' => 'italic', 'woff2' => $bestand( 'poppins-600-cursief.woff2' ) ),
	array( 'font_weight' => '600', 'font_style' => 'normal', 'woff' => $bestand( 'poppins-600.woff' ), 'woff2' => $bestand( 'poppins-600.woff2' ) ),
	array( 'font_weight' => 'bold', 'font_style' => 'normal', 'woff' => $bestand( 'poppins-700.woff' ) ),
	array( 'font_weight' => 'normal', 'font_style' => 'oblique', 'woff2' => $bestand( 'poppins-400-oblique.woff2' ) ),
);
controleer( 'custom: gewicht 600 recht', mm_font_preload_kies_variant( $poppins, 600, 'normal', $uploads ), $media . 'poppins-600.woff2' );
controleer( 'custom: gewicht 600 cursief', mm_font_preload_kies_variant( $poppins, 600, 'italic', $uploads ), $media . 'poppins-600-cursief.woff2' );
controleer( 'custom: 400 pakt woff2, niet woff of ttf', mm_font_preload_kies_variant( $poppins, 400, 'normal', $uploads ), $media . 'poppins-400.woff2' );
controleer( 'custom: bold is 700, alleen woff', mm_font_preload_kies_variant( $poppins, 700, 'normal', $uploads ), $media . 'poppins-700.woff' );
controleer( 'custom: oblique telt als cursief, normal als 400', mm_font_preload_kies_variant( $poppins, 400, 'italic', $uploads ), $media . 'poppins-400-oblique.woff2' );
controleer( 'custom: geen passend gewicht', mm_font_preload_kies_variant( $poppins, 300, 'normal', $uploads ), '' );
controleer( 'custom: geen passende stijl', mm_font_preload_kies_variant( $poppins, 700, 'italic', $uploads ), '' );
controleer( 'custom: alleen ttf', mm_font_preload_kies_variant( array( array( 'font_weight' => '400', 'font_style' => 'normal', 'ttf' => $bestand( 'a.ttf' ) ) ), 400, 'normal', $uploads ), '' );
controleer( 'custom: geen array', mm_font_preload_kies_variant( '', 400, 'normal', $uploads ), '' );

// woff2 in een latere passende variant gaat vóór woff in een eerdere.
$dubbel = array(
	array( 'font_weight' => '400', 'font_style' => 'normal', 'woff' => $bestand( 'eerst.woff' ) ),
	array( 'font_weight' => '400', 'font_style' => 'normal', 'woff2' => $bestand( 'later.woff2' ) ),
);
controleer( 'custom: woff2 vóór woff over varianten heen', mm_font_preload_kies_variant( $dubbel, 400, 'normal', $uploads ), $media . 'later.woff2' );

// Bestaat het woff2-bestand niet op schijf, dan woff.
$bestaat = function ( $pad ) {
	return '.woff' === substr( $pad, -5 );
};
controleer( 'custom: woff2 niet op schijf, dan woff', mm_font_preload_kies_variant( $poppins, 400, 'normal', $uploads, $bestaat ), $media . 'poppins-400.woff' );
controleer( 'custom: niets op schijf', mm_font_preload_kies_variant( $poppins, 600, 'italic', $uploads, $bestaat ), '' );

// Variabel lettertype: het bereik telt, niet font_weight.
$mulish = array(
	array( 'font_type' => 'variable', 'font_weight' => 'normal', 'font_style' => 'normal', 'variable_weight' => 'yes', 'variable_weight_min' => '200', 'variable_weight_max' => '900', 'woff2' => $bestand( 'mulish-var.woff2' ) ),
	array( 'font_type' => 'variable', 'font_style' => 'italic', 'variable_weight' => 'yes', 'variable_weight_min' => '200', 'variable_weight_max' => '900', 'woff2' => $bestand( 'mulish-var-cursief.woff2' ) ),
);
controleer( 'variabel: 400 binnen 200-900', mm_font_preload_kies_variant( $mulish, 400, 'normal', $uploads ), $media . 'mulish-var.woff2' );
controleer( 'variabel: 600 cursief', mm_font_preload_kies_variant( $mulish, 600, 'italic', $uploads ), $media . 'mulish-var-cursief.woff2' );
controleer( 'variabel: 100 buiten het bereik', mm_font_preload_kies_variant( $mulish, 100, 'normal', $uploads ), '' );
controleer( 'variabel: 900 op de grens', mm_font_preload_kies_variant( $mulish, 900, 'normal', $uploads ), $media . 'mulish-var.woff2' );
$zonder_as = array( array( 'font_type' => 'variable', 'font_style' => 'normal', 'variable_weight_min' => '300', 'variable_weight_max' => '400', 'woff2' => $bestand( 'x-var.woff2' ) ) );
controleer( 'variabel zonder gewichtsas dekt alles', mm_font_preload_kies_variant( $zonder_as, 800, 'normal', $uploads ), $media . 'x-var.woff2' );

// Pad van een Custom Font.
controleer( 'custom-pad in de mediamap', mm_font_preload_custom_pad( $media . 'poppins-600.woff2', $uploads ), '/srv/www/wp-content/uploads/2026/12/poppins-600.woff2' );
controleer( 'custom-pad http en query', mm_font_preload_custom_pad( str_replace( 'https:', 'http:', $media ) . 'a.woff?ver=2', $uploads ), '/srv/www/wp-content/uploads/2026/12/a.woff' );
controleer( 'custom-pad buiten uploads', mm_font_preload_custom_pad( 'https://voorbeeld.nl/wp-content/themes/x/a.woff2', $uploads ), '' );
controleer( 'custom-pad ander domein', mm_font_preload_custom_pad( 'https://cdn.elders.nl/wp-content/uploads/a.woff2', $uploads ), '' );
controleer( 'custom-pad met ..', mm_font_preload_custom_pad( $media . '../../../wp-config.woff2', $uploads ), '' );
controleer( 'custom-pad gecodeerde ..', mm_font_preload_custom_pad( $media . '%2e%2e/a.woff2', $uploads ), '' );
controleer( 'custom-pad verborgen map', mm_font_preload_custom_pad( $media . '.git/a.woff2', $uploads ), '' );
controleer( 'custom-pad lege map', mm_font_preload_custom_pad( $media . '/a.woff2', $uploads ), '' );
controleer( 'custom-pad geen lettertype', mm_font_preload_custom_pad( $media . 'a.php', $uploads ), '' );
controleer( 'custom-pad dubbele extensie', mm_font_preload_custom_pad( $media . 'a.woff2.php', $uploads ), '' );
controleer( 'custom-pad regeleinde', mm_font_preload_custom_pad( $media . "a.woff2\n", $uploads ), '' );
controleer( 'custom: variant buiten uploads telt niet', mm_font_preload_kies_variant( array( array( 'font_weight' => '400', 'font_style' => 'normal', 'woff2' => array( 'url' => 'https://elders.nl/a.woff2' ), 'woff' => $bestand( 'b.woff' ) ) ), 400, 'normal', $uploads ), $media . 'b.woff' );
controleer( 'custom: woff2-sleutel met woff-bestand telt niet als woff2', mm_font_preload_kies_variant( array( array( 'font_weight' => '400', 'font_style' => 'normal', 'woff2' => $bestand( 'c.woff' ) ) ), 400, 'normal', $uploads ), '' );

// Pad en type in de head.
controleer( 'bestand-pad google', mm_font_preload_bestand_pad( $basis . 'a.woff2', $uploads ), '/srv/www/wp-content/uploads/elementor/google-fonts/fonts/a.woff2' );
controleer( 'bestand-pad custom', mm_font_preload_bestand_pad( $media . 'a.woff', $uploads ), '/srv/www/wp-content/uploads/2026/12/a.woff' );
controleer( 'mime woff2', mm_font_preload_mime( $media . 'a.woff2?ver=1' ), 'font/woff2' );
controleer( 'mime woff', mm_font_preload_mime( $media . 'a.woff' ), 'font/woff' );

echo $fouten ? "$fouten van $aantal gevallen fout\n" : "Alle $aantal gevallen goed\n";
exit( $fouten ? 1 : 0 );

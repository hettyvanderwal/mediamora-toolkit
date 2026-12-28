<?php
/**
 * Mediamora Toolkit, testgevallen voor Kleurprofiel P3 naar sRGB (1.40.0).
 *
 * Draait los van WordPress, alleen vanaf de opdrachtregel:
 *   php tests/kleurprofiel.php
 * Geeft exitcode 1 als er een geval misgaat. Heeft GD nodig; zonder Imagick
 * worden de gevallen voor Imagick overgeslagen, en dat staat er dan bij.
 *
 * De profielen en foto's worden hier zelf gemaakt, er staan geen echte foto's
 * in de repo.
 */

if ( 'cli' !== PHP_SAPI ) {
	exit;
}

define( 'ABSPATH', __DIR__ . '/' );
define( 'MM_TOOLKIT_MAP', dirname( __DIR__ ) );
define( 'MB_IN_BYTES', 1048576 );
define( 'MINUTE_IN_SECONDS', 60 );

$mm_grens  = 2560;
$mm_optie  = array();
$mm_meta   = array();
$mm_exif   = array( 'title' => 'Titel uit de foto', 'orientation' => 6 );
$mm_pad    = array();

$mm_filters = array();
$mm_ewww    = array();

function add_filter( $naam, $functie ) {
	$GLOBALS['mm_filters'][ $naam ][ $functie ] = $functie;
}
function remove_filter( $naam, $functie ) {
	unset( $GLOBALS['mm_filters'][ $naam ][ $functie ] );
}
function has_filter( $naam, $functie ) {
	return isset( $GLOBALS['mm_filters'][ $naam ][ $functie ] );
}
function add_action() {}
function apply_filters( $naam, $waarde ) {
	if ( 'big_image_size_threshold' === $naam ) {
		return $GLOBALS['mm_grens'];
	}
	foreach ( isset( $GLOBALS['mm_filters'][ $naam ] ) ? $GLOBALS['mm_filters'][ $naam ] : array() as $functie ) {
		$waarde = $functie( $waarde );
	}
	return $waarde;
}
function wp_get_referer() {
	return false;
}
function ewww_image_optimizer_get_option( $naam ) {
	return isset( $GLOBALS['mm_ewww'][ $naam ] ) ? $GLOBALS['mm_ewww'][ $naam ] : 0;
}
// Net als WordPress: een nummer erbij als de naam bezet is, ook door een
// bestand waar WordPress zelf een JPEG van zou maken (HEIC sinds 6.7).
function wp_unique_filename( $map, $naam ) {
	$bezet = function ( $naam ) use ( $map ) {
		$soorten = apply_filters( 'image_editor_output_format', array( 'image/heic' => 'image/jpeg' ) );
		return file_exists( $map . '/' . $naam ) || ( isset( $soorten['image/heic'] ) && file_exists( $map . '/' . pathinfo( $naam, PATHINFO_FILENAME ) . '.heic' ) );
	};
	$stam = pathinfo( $naam, PATHINFO_FILENAME );
	for ( $i = 1; $bezet( $naam ); $i++ ) {
		$naam = $stam . '-' . $i . '.jpg';
	}
	return $naam;
}
class Nepverzoek {
	private $route;
	public function __construct( $route ) {
		$this->route = $route;
	}
	public function get_route() {
		return $this->route;
	}
}
function wp_convert_hr_to_bytes( $waarde ) {
	$maal = array( 'k' => 1024, 'm' => 1048576, 'g' => 1073741824 );
	$eind = strtolower( substr( $waarde, -1 ) );
	return (int) $waarde * ( isset( $maal[ $eind ] ) ? $maal[ $eind ] : 1 );
}
function wp_constrain_dimensions( $b, $h, $mb, $mh ) {
	$schaal = min( $mb / $b, $mh / $h, 1 );
	return array( (int) round( $b * $schaal ), (int) round( $h * $schaal ) );
}
function wp_generate_password() {
	return bin2hex( random_bytes( 8 ) );
}
function wp_delete_file( $bestand ) {
	unlink( $bestand );
}
function wp_normalize_path( $pad ) {
	return str_replace( '\\', '/', $pad );
}
function wp_read_image_metadata() {
	return $GLOBALS['mm_exif'];
}
function update_option( $naam, $waarde ) {
	$GLOBALS['mm_optie'][ $naam ] = $waarde;
}
function update_post_meta( $id, $sleutel, $waarde ) {
	$GLOBALS['mm_meta'][ $id ][ $sleutel ] = $waarde;
}
function get_post_meta( $id, $sleutel ) {
	return isset( $GLOBALS['mm_meta'][ $id ][ $sleutel ] ) ? $GLOBALS['mm_meta'][ $id ][ $sleutel ] : '';
}
function metadata_exists( $soort, $id, $sleutel ) {
	return isset( $GLOBALS['mm_meta'][ $id ][ $sleutel ] );
}
function wp_cache_delete() {}
function wp_get_original_image_path( $id ) {
	return $GLOBALS['mm_pad'][ $id ];
}
function get_attached_file( $id ) {
	return $GLOBALS['mm_pad'][ $id ];
}
function get_post_mime_type( $id ) {
	return getimagesize( $GLOBALS['mm_pad'][ $id ] )['mime'];
}
function wp_is_stream( $pad ) {
	return false !== strpos( $pad, '://' );
}

require MM_TOOLKIT_MAP . '/modules/kleurprofiel.php';

$fouten = 0;
$totaal = 0;

function geval( $naam, $goed, $extra = '' ) {
	global $fouten, $totaal;
	$totaal++;
	if ( ! $goed ) {
		$fouten++;
	}
	echo ( $goed ? 'goed  ' : 'FOUT  ' ) . $naam . ( $goed || '' === $extra ? '' : ' (' . $extra . ')' ) . "\n";
}

/* Hulp: profielen en bestanden maken. */

function vast( $getal ) {
	return pack( 'N', (int) round( $getal * 65536 ) & 0xFFFFFFFF );
}

function profiel( $naam, $xyz, $curve = null, $mluc = true ) {
	$utf   = implode( '', array_map( function ( $l ) { return "\0" . $l; }, str_split( $naam ) ) );
	$desc  = $mluc
		? 'mluc' . pack( 'NNN', 0, 1, 12 ) . 'enUS' . pack( 'NN', strlen( $utf ), 28 ) . $utf
		: 'desc' . pack( 'NN', 0, strlen( $naam ) + 1 ) . $naam . "\0" . str_repeat( "\0", 78 );
	$curve = $curve ? $curve : 'para' . pack( 'Nnn', 0, 3, 0 ) . vast( 2.4 ) . vast( 1 / 1.055 ) . vast( 0.055 / 1.055 ) . vast( 1 / 12.92 ) . vast( 0.04045 );
	$tags  = array( 'desc' => $desc, 'wtpt' => 'XYZ ' . pack( 'N', 0 ) . vast( 0.9642 ) . vast( 1 ) . vast( 0.8249 ) );
	foreach ( array( 'r', 'g', 'b' ) as $i => $k ) {
		$tags[ $k . 'XYZ' ] = 'XYZ ' . pack( 'N', 0 ) . implode( '', array_map( 'vast', $xyz[ $i ] ) );
		$tags[ $k . 'TRC' ] = $curve;
	}
	$tabel = pack( 'N', count( $tags ) );
	$data  = '';
	$begin = 132 + 12 * count( $tags );
	foreach ( $tags as $tag => $inhoud ) {
		$inhoud = str_pad( $inhoud, (int) ceil( strlen( $inhoud ) / 4 ) * 4, "\0" );
		$tabel .= $tag . pack( 'NN', $begin + strlen( $data ), strlen( $inhoud ) );
		$data  .= $inhoud;
	}
	$kop = pack( 'N', 128 + strlen( $tabel . $data ) ) . "\0\0\0\0" . pack( 'N', 0x04000000 ) . 'mntrRGB XYZ ' . str_repeat( "\0", 12 ) . 'acsp' . str_repeat( "\0", 28 ) . vast( 0.9642 ) . vast( 1 ) . vast( 0.8249 );
	return str_pad( $kop, 128, "\0" ) . $tabel . $data;
}

function jpeg_met( $beeld, $icc, $stand = 0, $stukken = 1 ) {
	if ( is_string( $beeld ) ) {
		$jpeg = $beeld;
	} else {
		ob_start();
		imagejpeg( $beeld, null, 98 );
		$jpeg = ob_get_clean();
	}
	$kop  = '';
	if ( $stand ) {
		$tiff = "MM\0*" . pack( 'N', 8 ) . pack( 'n', 1 ) . pack( 'nnNnn', 0x0112, 3, 1, $stand, 0 ) . pack( 'N', 0 );
		$kop .= "\xFF\xE1" . pack( 'n', strlen( $tiff ) + 8 ) . "Exif\0\0" . $tiff;
	}
	if ( '' !== $icc ) {
		// Bewust achterstevoren: de nummering telt, niet de volgorde.
		$delen = str_split( $icc, (int) ceil( strlen( $icc ) / $stukken ) );
		foreach ( array_reverse( $delen, true ) as $i => $deel ) {
			$kop .= "\xFF\xE2" . pack( 'n', strlen( $deel ) + 16 ) . "ICC_PROFILE\0" . chr( $i + 1 ) . chr( count( $delen ) ) . $deel;
		}
	}
	return substr( $jpeg, 0, 2 ) . $kop . substr( $jpeg, 2 );
}

function png_met( $beeld, $icc ) {
	ob_start();
	imagesavealpha( $beeld, true );
	imagepng( $beeld );
	$png  = ob_get_clean();
	$blok = 'iCCP' . "P3\0\0" . gzcompress( $icc );
	return substr( $png, 0, 33 ) . pack( 'N', strlen( $blok ) - 4 ) . $blok . pack( 'N', crc32( $blok ) ) . substr( $png, 33 );
}

function webp_met( $beeld, $icc ) {
	ob_start();
	imagewebp( $beeld, null, 95 );
	$webp = substr( ob_get_clean(), 12 );
	if ( 'VP8X' === substr( $webp, 0, 4 ) ) {
		$webp = substr( $webp, 18 );
	}
	$maat = function ( $n ) {
		return substr( pack( 'V', $n - 1 ), 0, 3 );
	};
	$icc  = str_pad( $icc, strlen( $icc ) + strlen( $icc ) % 2, "\0" );
	$in   = 'WEBPVP8X' . pack( 'V', 10 ) . "\x20\0\0\0" . $maat( imagesx( $beeld ) ) . $maat( imagesy( $beeld ) ) . 'ICCP' . pack( 'V', strlen( $icc ) ) . $icc . $webp;
	return 'RIFF' . pack( 'V', strlen( $in ) ) . $in;
}

function vlak( $b, $h, $r, $g, $bl, $a = 0 ) {
	$beeld = imagecreatetruecolor( $b, $h );
	imagealphablending( $beeld, false );
	imagefill( $beeld, 0, 0, imagecolorallocatealpha( $beeld, $r, $g, $bl, $a ) );
	return $beeld;
}

function rgb( $beeld, $x, $y ) {
	$k = imagecolorat( $beeld, $x, $y );
	return array( ( $k >> 16 ) & 255, ( $k >> 8 ) & 255, $k & 255 );
}

function bijna( $a, $b, $marge ) {
	foreach ( $a as $i => $w ) {
		if ( abs( $w - $b[ $i ] ) > $marge ) {
			return false;
		}
	}
	return true;
}

$xyz_p3   = array( array( 0.5151, 0.2412, -0.0011 ), array( 0.2920, 0.6922, 0.0419 ), array( 0.1571, 0.0666, 0.7841 ) );
$xyz_srgb = array( array( 0.4361, 0.2225, 0.0139 ), array( 0.3851, 0.7169, 0.0971 ), array( 0.1431, 0.0606, 0.7139 ) );
$p3       = profiel( 'Display P3', $xyz_p3 );
$srgb     = profiel( 'sRGB IEC61966-2.1', $xyz_srgb );

$map = sys_get_temp_dir() . '/mm-kleurprofiel-' . getmypid();
mkdir( $map );

/* Herkennen. */

geval( 'beschrijving Display P3 in UTF-16', mm_kleurprofiel_is_p3( $p3 ) );
geval( 'beschrijving Display P3 in ASCII (v2)', mm_kleurprofiel_is_p3( profiel( 'Display P3', $xyz_p3, null, false ) ) );
geval( 'andere naam, primaries van P3', mm_kleurprofiel_is_p3( profiel( 'Kleur LCD', $xyz_p3 ) ) );
geval( 'sRGB niet', ! mm_kleurprofiel_is_p3( $srgb ) );
geval( 'Adobe RGB niet', ! mm_kleurprofiel_is_p3( profiel( 'Adobe RGB (1998)', array( array( 0.6097, 0.3111, 0.0195 ), array( 0.2053, 0.6257, 0.0609 ), array( 0.1492, 0.0632, 0.7446 ) ), 'curv' . pack( 'NNn', 0, 1, 563 ) ) ) );
geval( 'P3 met gamma 2,6 (bioscoop) niet', ! mm_kleurprofiel_is_p3( profiel( 'P3 D65', $xyz_p3, 'curv' . pack( 'NNn', 0, 1, 666 ) ) ) );
geval( 'meegeleverd sRGB-profiel niet', strlen( mm_kleurprofiel_srgb() ) > 128 && ! mm_kleurprofiel_is_p3( mm_kleurprofiel_srgb() ) );
geval( 'leeg en afgekapt niet', ! mm_kleurprofiel_is_p3( '' ) && ! mm_kleurprofiel_is_p3( substr( $p3, 0, 140 ) ) );

$klein = vlak( 40, 30, 200, 100, 50 );
$paden = array(
	'jpeg'                 => array( 'a.jpg', jpeg_met( $klein, $p3 ) ),
	'jpeg, EXIF, 3 delen'  => array( 'b.jpg', jpeg_met( $klein, $p3, 6, 3 ) ),
	'png'                  => array( 'c.png', png_met( $klein, $p3 ) ),
	'webp'                 => array( 'd.webp', webp_met( $klein, $p3 ) ),
	'heic'                 => array( 'e.heic', pack( 'N', 24 ) . 'ftypheic' . str_repeat( "\0", 12 ) . pack( 'N', 12 + strlen( $p3 ) ) . 'colrprof' . $p3 . 'rest' ),
);
foreach ( $paden as $soort => $deel ) {
	file_put_contents( $map . '/' . $deel[0], $deel[1] );
	geval( 'profiel uit ' . $soort, mm_kleurprofiel_icc( $map . '/' . $deel[0] ) === $p3 || rtrim( mm_kleurprofiel_icc( $map . '/' . $deel[0] ), "\0" ) === rtrim( $p3, "\0" ) );
}
file_put_contents( $map . '/f.jpg', jpeg_met( $klein, '' ) );
file_put_contents( $map . '/g.jpg', "\xFF\xD8\xFF\xE2\x00" );
geval( 'geen profiel, kapot bestand, geen bestand', '' === mm_kleurprofiel_icc( $map . '/f.jpg' ) && '' === mm_kleurprofiel_icc( $map . '/g.jpg' ) && '' === mm_kleurprofiel_icc( $map . '/bestaat-niet.jpg' ) );

/* De berekening. */

$grijs = imagecreatetruecolor( 256, 1 );
for ( $i = 0; $i < 256; $i++ ) {
	imagesetpixel( $grijs, $i, 0, $i * 0x010101 );
}
mm_kleurprofiel_pixels( $grijs );
$afwijking = 0;
for ( $i = 0; $i < 256; $i++ ) {
	foreach ( rgb( $grijs, $i, 0 ) as $w ) {
		$afwijking = max( $afwijking, abs( $w - $i ) );
	}
}
geval( 'grijs blijft grijs', $afwijking <= 1, 'afwijking ' . $afwijking );

// Los nagerekend, zonder tabellen.
function exact( $rgb ) {
	$l = array_map( function ( $w ) {
		$v = $w / 255;
		return $v <= 0.04045 ? $v / 12.92 : pow( ( $v + 0.055 ) / 1.055, 2.4 );
	}, $rgb );
	$m = array( array( 1.2249401, -0.2249404, 0 ), array( -0.0420569, 1.0420571, 0 ), array( -0.0196376, -0.0786361, 1.0982735 ) );
	return array_map( function ( $rij ) use ( $l ) {
		$v = max( 0, min( 1, $rij[0] * $l[0] + $rij[1] * $l[1] + $rij[2] * $l[2] ) );
		return (int) round( 255 * ( $v <= 0.0031308 ? 12.92 * $v : 1.055 * pow( $v, 1 / 2.4 ) - 0.055 ) );
	}, $m );
}
$goed = true;
foreach ( array( array( 200, 100, 50 ), array( 255, 0, 0 ), array( 0, 255, 0 ), array( 0, 0, 255 ), array( 224, 172, 150 ), array( 12, 40, 9 ), array( 255, 255, 255 ) ) as $kleur ) {
	$punt = vlak( 1, 1, $kleur[0], $kleur[1], $kleur[2] );
	mm_kleurprofiel_pixels( $punt );
	$goed = $goed && bijna( rgb( $punt, 0, 0 ), exact( $kleur ), 1 );
}
geval( 'kleuren gelijk aan de exacte berekening', $goed );

$glas = vlak( 2, 2, 200, 100, 50, 90 );
mm_kleurprofiel_pixels( $glas );
geval( 'doorzichtigheid blijft gelijk', 90 === ( imagecolorat( $glas, 1, 1 ) >> 24 & 127 ) );

/* Rechtop zetten, voor alle acht standen. */

$recht = imagecreatetruecolor( 5, 3 );
for ( $x = 0; $x < 5; $x++ ) {
	for ( $y = 0; $y < 3; $y++ ) {
		imagesetpixel( $recht, $x, $y, 1000 * $x + $y + 1 );
	}
}
for ( $stand = 1; $stand <= 8; $stand++ ) {
	$opslag = $stand >= 5 ? imagecreatetruecolor( 3, 5 ) : imagecreatetruecolor( 5, 3 );
	for ( $x = 0; $x < 5; $x++ ) {
		for ( $y = 0; $y < 3; $y++ ) {
			// Waar pixel (x, y) van de rechte foto in het bestand staat, volgens
			// de EXIF-standaard.
			$plek = array(
				1 => array( $x, $y ),
				2 => array( 4 - $x, $y ),
				3 => array( 4 - $x, 2 - $y ),
				4 => array( $x, 2 - $y ),
				5 => array( $y, $x ),
				6 => array( $y, 4 - $x ),
				7 => array( 2 - $y, 4 - $x ),
				8 => array( 2 - $y, $x ),
			);
			imagesetpixel( $opslag, $plek[ $stand ][0], $plek[ $stand ][1], imagecolorat( $recht, $x, $y ) );
		}
	}
	$uit  = mm_kleurprofiel_rechtop_gd( $opslag, $stand );
	$goed = 5 === imagesx( $uit ) && 3 === imagesy( $uit );
	for ( $x = 0; $goed && $x < 5; $x++ ) {
		for ( $y = 0; $y < 3; $y++ ) {
			$goed = $goed && ( imagecolorat( $uit, $x, $y ) & 0xFFFFFF ) === imagecolorat( $recht, $x, $y );
		}
	}
	geval( 'Orientation ' . $stand . ' rechtop', $goed );
}

/* Hele bestanden met GD. */

$doel = exact( array( 200, 100, 50 ) );

mm_kleurprofiel_met_gd( $map . '/b.jpg', $map . '/b.jpg' );
$na = imagecreatefromjpeg( $map . '/b.jpg' );
geval( 'GD: jpeg gedraaid en omgerekend', 30 === imagesx( $na ) && 40 === imagesy( $na ) && bijna( rgb( $na, 15, 20 ), $doel, 3 ), implode( ',', rgb( $na, 15, 20 ) ) );
geval( 'GD: geen profiel en geen Orientation meer', '' === mm_kleurprofiel_icc( $map . '/b.jpg' ) && 1 === mm_kleurprofiel_stand( $map . '/b.jpg' ) );

$mm_grens = 20;
mm_kleurprofiel_met_gd( $map . '/a.jpg', $map . '/a.jpg' );
$maat = getimagesize( $map . '/a.jpg' );
geval( 'GD: verkleind naar de grens van WordPress', 20 === $maat[0] && 15 === $maat[1] );
$mm_grens = false;
file_put_contents( $map . '/breed.jpg', jpeg_met( vlak( 3000, 30, 200, 100, 50 ), $p3 ) );
mm_kleurprofiel_met_gd( $map . '/breed.jpg', $map . '/breed.jpg' );
$maat = getimagesize( $map . '/breed.jpg' );
geval( 'GD: grens uit (EWWW), dan toch 2560', 2560 === $maat[0] );
$mm_grens = 2560;

file_put_contents( $map . '/h.png', png_met( vlak( 20, 20, 200, 100, 50, 64 ), $p3 ) );
mm_kleurprofiel_met_gd( $map . '/h.png', $map . '/h.png' );
$na = imagecreatefrompng( $map . '/h.png' );
geval( 'GD: P3-png houdt transparantie', 64 === ( imagecolorat( $na, 5, 5 ) >> 24 & 127 ) && bijna( rgb( $na, 5, 5 ), $doel, 1 ) );

mm_kleurprofiel_met_gd( $map . '/d.webp', $map . '/d.webp' );
$na = imagecreatefromwebp( $map . '/d.webp' );
geval( 'GD: webp omgerekend', bijna( rgb( $na, 20, 15 ), $doel, 5 ), implode( ',', rgb( $na, 20, 15 ) ) );

$limiet = ini_get( 'memory_limit' );
file_put_contents( $map . '/groot.jpg', jpeg_met( imagecreatetruecolor( 4000, 3000 ), $p3 ) );
$voor = md5_file( $map . '/groot.jpg' );
gc_collect_cycles();
ini_set( 'memory_limit', (string) ( memory_get_usage( true ) + 20 * MB_IN_BYTES ) );
$fout = '';
try {
	mm_kleurprofiel_met_gd( $map . '/groot.jpg', $map . '/groot.jpg' );
} catch ( RuntimeException $e ) {
	$fout = $e->getMessage();
}
ini_set( 'memory_limit', $limiet );
geval( 'GD: te weinig geheugen geeft een fout, geen crash, bestand ongewijzigd', false !== strpos( $fout, 'geheugen' ) && md5_file( $map . '/groot.jpg' ) === $voor );

/* De upload. */

function upload( $pad, $type ) {
	return mm_kleurprofiel_bij_upload( array( 'file' => $pad, 'url' => 'https://voorbeeld.nl/' . basename( $pad ), 'type' => $type ) );
}

file_put_contents( $map . '/foto.jpg', jpeg_met( $klein, $p3, 6 ) );
upload( $map . '/foto.jpg', 'image/jpeg' );
$mm_pad[1] = $map . '/foto.jpg';
mm_kleurprofiel_bij_bijlage( 1 );
geval( 'upload: P3 krijgt de markering', isset( $mm_meta[1]['_mm_p3_omgezet'] ) && 1 === $mm_meta[1]['_mm_p3_omgezet'] );
geval( 'upload: geen P3-profiel meer in het bestand', ! mm_kleurprofiel_is_p3( mm_kleurprofiel_icc( $map . '/foto.jpg' ) ) );
if ( 'GD' === $mm_optie['mm_kleurprofiel_laatste']['via'] ) {
	geval( 'upload: titel uit de EXIF blijft, Orientation is 1', array( 'title' => 'Titel uit de foto', 'orientation' => 1 ) === mm_kleurprofiel_exif_terug( array(), $map . '/foto.jpg' ) );
}

$ongemoeid = array(
	2 => array( 'srgb.jpg', jpeg_met( $klein, $srgb, 6 ), 'image/jpeg' ),
	3 => array( 'zonder.jpg', jpeg_met( $klein, '' ), 'image/jpeg' ),
	4 => array( 'glas.png', png_met( vlak( 9, 9, 10, 20, 30, 80 ), $srgb ), 'image/png' ),
);
foreach ( $ongemoeid as $id => $deel ) {
	$pad = $map . '/' . $deel[0];
	file_put_contents( $pad, $deel[1] );
	upload( $pad, $deel[2] );
	$mm_pad[ $id ] = $pad;
	mm_kleurprofiel_bij_bijlage( $id );
	geval( 'upload: ' . $deel[0] . ' byte voor byte gelijk, geen markering', file_get_contents( $pad ) === $deel[1] && ! isset( $mm_meta[ $id ] ) );
}

file_put_contents( $map . '/stuk.jpg', substr( jpeg_met( $klein, $p3 ), 0, strlen( $p3 ) + 60 ) );
$voor = md5_file( $map . '/stuk.jpg' );
$uit  = upload( $map . '/stuk.jpg', 'image/jpeg' );
geval( 'upload: kapotte P3-foto houdt de upload niet tegen', $map . '/stuk.jpg' === $uit['file'] && md5_file( $map . '/stuk.jpg' ) === $voor && '' !== $mm_optie['mm_kleurprofiel_laatste']['fout'] );

file_put_contents( $map . '/koppeling.jpg', jpeg_met( $klein, $p3 ) );
$mm_pad[5] = $map . '/koppeling.jpg';
mm_kleurprofiel_bij_bijlage( 5 );
geval( 'bijlage zonder wp_handle_upload alsnog omgerekend', isset( $mm_meta[5] ) );

file_put_contents( $map . '/oud.jpg', jpeg_met( $klein, $p3 ) );
touch( $map . '/oud.jpg', time() - 86400 );
$mm_pad[6] = $map . '/oud.jpg';
mm_kleurprofiel_bij_bijlage( 6 );
geval( 'bijlage op een bestaand bestand blijft voor de knop', ! isset( $mm_meta[6] ) && mm_kleurprofiel_is_p3( mm_kleurprofiel_icc( $map . '/oud.jpg' ) ) );

/* De maat van EWWW. */

geval( 'maat: geen grens', array( 4032, 3024 ) === mm_kleurprofiel_maat( 4032, 3024, 1, array( 0, 0 ) ) );
geval( 'maat: past al, wordt niet groter', array( 800, 600 ) === mm_kleurprofiel_maat( 800, 600, 6, array( 1920, 1920 ) ) );
geval( 'maat: alleen een breedte', array( 1920, 1440 ) === mm_kleurprofiel_maat( 4032, 3024, 1, array( 1920, 0 ) ) );
geval( 'maat: alleen een hoogte', array( 1440, 1080 ) === mm_kleurprofiel_maat( 4032, 3024, 1, array( 0, 1080 ) ) );
$goed = true;
for ( $stand = 1; $stand <= 8; $stand++ ) {
	// Rechtop hooguit 1200 breed. Liggend opgeslagen is dat bij 5 tot en met 8
	// de hoogte in het bestand.
	$goed = $goed && ( $stand >= 5 ? array( 1600, 1200 ) : array( 1200, 900 ) ) === mm_kleurprofiel_maat( 4032, 3024, $stand, array( 1200, 0 ) );
}
geval( 'maat: grens geldt rechtop, voor alle acht standen', $goed );

file_put_contents( $map . '/e1.jpg', jpeg_met( vlak( 400, 300, 200, 100, 50 ), $p3, 6 ) );
mm_kleurprofiel_met_gd( $map . '/e1.jpg', $map . '/e1.jpg', array( 150, 0 ) );
$maat = getimagesize( $map . '/e1.jpg' );
geval( 'GD: Orientation 6 verkleind naar 150 breed, rechtop', 150 === $maat[0] && 200 === $maat[1], $maat[0] . 'x' . $maat[1] );

$mm_ewww = array( 'ewww_image_optimizer_maxmediawidth' => 150, 'ewww_image_optimizer_maxmediaheight' => 0 );
geval( 'EWWW niet actief: opgeslagen grens telt niet', array( 0, 0 ) === mm_kleurprofiel_ewww_maat( 'x.jpg' ) );
add_filter( 'wp_handle_upload', 'ewww_image_optimizer_handle_upload' );
geval( 'EWWW actief: grens van de mediabibliotheek', array( 150, 0 ) === mm_kleurprofiel_ewww_maat( 'x.jpg' ) );
$mm_ewww['ewww_image_optimizer_maxotherheight'] = 90;
geval( 'EWWW: andere grens voor uploads van elders', array( 0, 90 ) === mm_kleurprofiel_ewww_maat( 'x.jpg' ) );
$_REQUEST['action'] = 'upload-attachment';
geval( 'EWWW: die geldt niet voor de mediabibliotheek', array( 150, 0 ) === mm_kleurprofiel_ewww_maat( 'x.jpg' ) );

// Rechtop gemeten, want Imagick laat de stand in de EXIF staan en GD draait.
function rechtop_maat( $pad ) {
	$maat = getimagesize( $pad );
	return mm_kleurprofiel_stand( $pad ) >= 5 ? array( $maat[1], $maat[0] ) : array( $maat[0], $maat[1] );
}
foreach ( array( 1 => array( 150, 113 ), 6 => array( 150, 200 ) ) as $stand => $verwacht ) {
	file_put_contents( $map . '/e2.jpg', jpeg_met( vlak( 400, 300, 200, 100, 50 ), $p3, $stand ) );
	upload( $map . '/e2.jpg', 'image/jpeg' );
	geval( 'upload: Orientation ' . $stand . ' meteen naar de maat van EWWW', $verwacht === rechtop_maat( $map . '/e2.jpg' ), implode( 'x', rechtop_maat( $map . '/e2.jpg' ) ) );
}
file_put_contents( $map . '/e3.jpg', jpeg_met( vlak( 400, 300, 200, 100, 50 ), $srgb ) );
$voor = md5_file( $map . '/e3.jpg' );
upload( $map . '/e3.jpg', 'image/jpeg' );
geval( 'upload: sRGB blijft ongemoeid, ook boven de grens van EWWW', md5_file( $map . '/e3.jpg' ) === $voor );

file_put_contents( $map . '/e4.jpg', jpeg_met( vlak( 400, 300, 200, 100, 50 ), $p3, 6 ) );
mm_kleurprofiel_omrekenen( $map . '/e4.jpg' );
geval( 'knop: verkleint niet naar de grens van EWWW', array( 300, 400 ) === rechtop_maat( $map . '/e4.jpg' ) );
$mm_ewww = array();
file_put_contents( $map . '/e5.jpg', jpeg_met( vlak( 400, 300, 200, 100, 50 ), $p3, 6 ) );
upload( $map . '/e5.jpg', 'image/jpeg' );
geval( 'upload: zonder grens in EWWW blijft de maat', array( 300, 400 ) === rechtop_maat( $map . '/e5.jpg' ) );

/* Losse versies uit de browser (WordPress 7.1). */

$mm_ewww  = array( 'ewww_image_optimizer_maxmediawidth' => 150 );
$mm_optie = array( 'mm_kleurprofiel_laatste' => 'de grote foto' );
geval( 'rest: het antwoord gaat ongewijzigd door', 'antwoord' === mm_kleurprofiel_rest( 'antwoord', array(), new Nepverzoek( '/wp/v2/media/12/sideload' ) ) );
file_put_contents( $map . '/v.jpg', jpeg_met( vlak( 400, 300, 200, 100, 50 ), $p3 ) );
upload( $map . '/v.jpg', 'image/jpeg' );
geval( 'losse versie: wel omgerekend, niet verkleind, statusregel blijft', ! mm_kleurprofiel_is_p3( mm_kleurprofiel_icc( $map . '/v.jpg' ) ) && array( 400, 300 ) === rechtop_maat( $map . '/v.jpg' ) && 'de grote foto' === $mm_optie['mm_kleurprofiel_laatste'] );
file_put_contents( $map . '/v2.jpg', substr( jpeg_met( $klein, $p3 ), 0, strlen( $p3 ) + 60 ) );
upload( $map . '/v2.jpg', 'image/jpeg' );
geval( 'losse versie: een fout komt wel in de statusregel', isset( $mm_optie['mm_kleurprofiel_laatste']['fout'] ) && 0 === strpos( $mm_optie['mm_kleurprofiel_laatste']['fout'], 'verkleinde versie: ' ) );
mm_kleurprofiel_rest( null, array(), new Nepverzoek( '/wp/v2/media' ) );
file_put_contents( $map . '/v3.jpg', jpeg_met( $klein, $p3 ) );
upload( $map . '/v3.jpg', 'image/jpeg' );
geval( 'grote foto via REST: wel in de statusregel', '' === $mm_optie['mm_kleurprofiel_laatste']['fout'] );
$mm_ewww = array();

/* De naam bij HEIC. */

file_put_contents( $map . '/strand.heic', 'heic' );
geval( 'HEIC: foto.heic wordt foto.jpg', 'strand.jpg' === mm_kleurprofiel_jpg_naam( $map . '/strand.heic' ) );
geval( 'HEIC: de naam is meteen bezet', is_file( $map . '/strand.jpg' ) && 'strand-1.jpg' === mm_kleurprofiel_jpg_naam( $map . '/strand.heic' ) );
file_put_contents( $map . '/duin.heic', 'heic' );
file_put_contents( $map . '/duin.jpg', 'een andere foto' );
geval( 'HEIC: bestaande foto.jpg blijft staan', 'duin-1.jpg' === mm_kleurprofiel_jpg_naam( $map . '/duin.heic' ) && 'een andere foto' === file_get_contents( $map . '/duin.jpg' ) );
geval( 'HEIC: filter voor de naam is weer weg', ! has_filter( 'image_editor_output_format', 'mm_kleurprofiel_zonder_heic' ) );
geval( 'HEIC: map zonder schrijfrechten geeft geen naam', '' === mm_kleurprofiel_jpg_naam( $map . '/bestaat-niet/foto.heic' ) );

/* De knop: nooit twee keer. */

file_put_contents( $map . '/al.jpg', jpeg_met( $klein, $p3 ) );
$voor       = md5_file( $map . '/al.jpg' );
$mm_pad[7]  = $map . '/al.jpg';
$mm_meta[7] = array( '_mm_p3_omgezet' => 1 );
geval( 'knop: gemarkeerde bijlage overgeslagen, ook als er nog een P3-profiel in zit', false === mm_kleurprofiel_bestaande( 7 ) && md5_file( $map . '/al.jpg' ) === $voor );
$mm_meta[7]['_mm_p3_bezig'] = 1;
geval( 'knop: ook met een achtergebleven _mm_p3_bezig', false === mm_kleurprofiel_bestaande( 7 ) && md5_file( $map . '/al.jpg' ) === $voor );
unset( $mm_meta[1] );
$voor = md5_file( $map . '/foto.jpg' );
geval( 'knop: omgerekende foto zonder markering wordt niet nog eens omgerekend', false === mm_kleurprofiel_bestaande( 1 ) && md5_file( $map . '/foto.jpg' ) === $voor );

/* Imagick. */

if ( ! extension_loaded( 'imagick' ) ) {
	echo "overgeslagen: Imagick staat niet op deze PHP\n";
} else {
	echo 'versie: ' . Imagick::getVersion()['versionString'] . "\n";

	geval( 'Imagick: proef met één pixel, matrix', mm_kleurprofiel_imagick_werkt( $p3, 'matrix' ) );
	geval( 'Imagick: proef met één pixel, profileImage', mm_kleurprofiel_imagick_werkt( $p3, 'profiel' ) );

	// Te veel kleuren voor een palet, met verlopende transparantie.
	$verloop = imagecreatetruecolor( 40, 40 );
	$vol     = imagecreatetruecolor( 40, 40 );
	imagealphablending( $verloop, false );
	for ( $x = 0; $x < 40; $x++ ) {
		for ( $y = 0; $y < 40; $y++ ) {
			imagesetpixel( $verloop, $x, $y, imagecolorallocatealpha( $verloop, 100 + 2 * $x, 80 + 2 * $y, 90, 3 * $x ) );
			// Ook buiten sRGB: verzadigd rood, groen en blauw.
			imagesetpixel( $vol, $x, $y, imagecolorallocate( $vol, (int) ( 6.5 * $x ), (int) ( 6.5 * $y ), ( 7 * ( $x + $y ) ) % 256 ) );
		}
	}

	foreach ( array( 'matrix', 'profiel' ) as $route ) {
		$kop = 'Imagick, ' . $route . ': ';

		file_put_contents( $map . '/im.jpg', jpeg_met( $klein, $p3, 6 ) );
		mm_kleurprofiel_met_imagick( $map . '/im.jpg', $map . '/im.jpg', array( 0, 0 ), $route );
		$na = imagecreatefromjpeg( $map . '/im.jpg' );
		geval( $kop . 'jpeg omgerekend', bijna( rgb( $na, 20, 15 ), $doel, 4 ), implode( ',', rgb( $na, 20, 15 ) ) );
		geval( $kop . 'Orientation 6 en maat blijven, profiel is sRGB', 6 === mm_kleurprofiel_stand( $map . '/im.jpg' ) && 40 === imagesx( $na ) && mm_kleurprofiel_icc( $map . '/im.jpg' ) === mm_kleurprofiel_srgb() );

		file_put_contents( $map . '/im.png', png_met( vlak( 20, 20, 200, 100, 50, 64 ), $p3 ) );
		mm_kleurprofiel_met_imagick( $map . '/im.png', $map . '/im.png', array( 0, 0 ), $route );
		$na = imagecreatefrompng( $map . '/im.png' );
		// ImageMagick bewaart een plaatje met één kleur als png met palet, en
		// dan geeft imagecolorat() het nummer in het palet in plaats van de kleur.
		imagepalettetotruecolor( $na );
		geval( $kop . 'P3-png houdt transparantie', abs( ( imagecolorat( $na, 5, 5 ) >> 24 & 127 ) - 64 ) <= 1 && bijna( rgb( $na, 5, 5 ), $doel, 3 ), implode( ',', rgb( $na, 5, 5 ) ) );

		file_put_contents( $map . '/im2.png', png_met( $verloop, $p3 ) );
		mm_kleurprofiel_met_imagick( $map . '/im2.png', $map . '/im2.png', array( 0, 0 ), $route );
		$na  = imagecreatefrompng( $map . '/im2.png' );
		$mis = array();
		for ( $x = 0; $x < 40; $x++ ) {
			for ( $y = 0; $y < 40; $y++ ) {
				$dekking = imagecolorat( $na, $x, $y ) >> 24 & 127;
				if ( abs( $dekking - 3 * $x ) > 1 || ! bijna( rgb( $na, $x, $y ), exact( array( 100 + 2 * $x, 80 + 2 * $y, 90 ) ), 2 ) ) {
					$mis[] = "$x,$y: " . implode( ',', rgb( $na, $x, $y ) ) . " a$dekking";
				}
			}
		}
		geval( $kop . 'P3-png met verloop in kleur en transparantie', imageistruecolor( $na ) && array() === $mis, implode( ' | ', array_slice( $mis, 0, 4 ) ) );

		file_put_contents( $map . '/vol-' . $route . '.png', png_met( $vol, $p3 ) );
		mm_kleurprofiel_met_imagick( $map . '/vol-' . $route . '.png', $map . '/vol-' . $route . '.png', array( 0, 0 ), $route );
	}

	$een    = imagecreatefrompng( $map . '/vol-matrix.png' );
	$twee   = imagecreatefrompng( $map . '/vol-profiel.png' );
	$gd     = imagecreatefromstring( png_met( $vol, $p3 ) );
	$grootst = array( 0, 0 );
	mm_kleurprofiel_pixels( $gd );
	for ( $x = 0; $x < 40; $x++ ) {
		for ( $y = 0; $y < 40; $y++ ) {
			$a = rgb( $een, $x, $y );
			foreach ( array( rgb( $twee, $x, $y ), rgb( $gd, $x, $y ) ) as $welke => $b ) {
				$grootst[ $welke ] = max( $grootst[ $welke ], abs( $a[0] - $b[0] ), abs( $a[1] - $b[1] ), abs( $a[2] - $b[2] ) );
			}
		}
	}
	geval( 'Imagick: matrix gelijk aan profileImage, ook bij verzadigde kleuren', $grootst[0] <= 3, 'grootste verschil ' . $grootst[0] );
	geval( 'Imagick: matrix gelijk aan GD', $grootst[1] <= 3, 'grootste verschil ' . $grootst[1] );

	// Verkleinen vóór het omrekenen.
	foreach ( array( 1 => array( 150, 113 ), 6 => array( 200, 150 ) ) as $stand => $verwacht ) {
		file_put_contents( $map . '/im3.jpg', jpeg_met( vlak( 400, 300, 200, 100, 50 ), $p3, $stand ) );
		$via = mm_kleurprofiel_omrekenen( $map . '/im3.jpg', '', array( 150, 0 ) );
		$na  = imagecreatefromjpeg( $map . '/im3.jpg' );
		geval( 'Imagick: Orientation ' . $stand . ' verkleind naar 150 breed rechtop, stand blijft', 'Imagick' === $via && imagesx( $na ) === $verwacht[0] && imagesy( $na ) === $verwacht[1] && $stand === mm_kleurprofiel_stand( $map . '/im3.jpg' ) && bijna( rgb( $na, 60, 60 ), $doel, 4 ), $via . ' ' . imagesx( $na ) . 'x' . imagesy( $na ) );
	}
	$glas = vlak( 400, 300, 200, 100, 50, 64 );
	imagefilledrectangle( $glas, 0, 0, 199, 299, imagecolorallocatealpha( $glas, 200, 100, 50, 127 ) );
	file_put_contents( $map . '/im4.png', png_met( $glas, $p3 ) );
	mm_kleurprofiel_omrekenen( $map . '/im4.png', '', array( 200, 0 ) );
	$na = imagecreatefrompng( $map . '/im4.png' );
	imagepalettetotruecolor( $na );
	geval( 'Imagick: transparante png verkleind en omgerekend', 200 === imagesx( $na ) && 150 === imagesy( $na ) && 127 === ( imagecolorat( $na, 20, 70 ) >> 24 & 127 ) && abs( ( imagecolorat( $na, 180, 70 ) >> 24 & 127 ) - 64 ) <= 1 && bijna( rgb( $na, 180, 70 ), $doel, 3 ), implode( ',', rgb( $na, 180, 70 ) ) );

	// Een JPEG in grijs, met toch een P3-profiel: de matrix weigert, daarna komt
	// een van de andere methodes.
	$grijs = new Imagick();
	$grijs->newImage( 40, 30, new ImagickPixel( 'rgb(120,120,120)' ) );
	$grijs->setImageFormat( 'jpeg' );
	$grijs->transformImageColorspace( Imagick::COLORSPACE_GRAY );
	file_put_contents( $map . '/grijs.jpg', jpeg_met( $grijs->getImageBlob(), $p3 ) );
	$voor = md5_file( $map . '/grijs.jpg' );
	$fout = '';
	try {
		mm_kleurprofiel_met_imagick( $map . '/grijs.jpg', $map . '/grijs.jpg' );
	} catch ( RuntimeException $e ) {
		$fout = $e->getMessage();
	}
	geval( 'Imagick: matrix weigert een beeld in grijs, bestand ongewijzigd', 'geen gewoon RGB' === $fout && md5_file( $map . '/grijs.jpg' ) === $voor, $fout );
	$via = mm_kleurprofiel_omrekenen( $map . '/grijs.jpg' );
	$na  = imagecreatefromjpeg( $map . '/grijs.jpg' );
	geval( 'terugval bij een beeld in grijs', 'Imagick' !== $via && bijna( rgb( $na, 20, 15 ), array( 120, 120, 120 ), 3 ), $via . ' ' . implode( ',', rgb( $na, 20, 15 ) ) );
	echo 'terugval ging via: ' . $via . "\n";

	// De hele HEIC-route. Imagick kan HEIC vaak alleen lezen, dus is het hier
	// een JPEG met een andere extensie; Imagick kijkt naar de inhoud.
	if ( mm_kleurprofiel_leest_heic( 'image/heic' ) ) {
		file_put_contents( $map . '/zee.heic', jpeg_met( vlak( 40, 30, 200, 100, 50 ), $p3, 6 ) );
		$uit = upload( $map . '/zee.heic', 'image/heic' );
		$na  = imagecreatefromjpeg( $uit['file'] );
		geval( 'HEIC: upload wordt zee.jpg, rechtop en omgerekend, HEIC is weg', $map . '/zee.jpg' === $uit['file'] && 'https://voorbeeld.nl/zee.jpg' === $uit['url'] && 'image/jpeg' === $uit['type'] && ! is_file( $map . '/zee.heic' ) && 30 === imagesx( $na ) && bijna( rgb( $na, 15, 20 ), $doel, 4 ), basename( $uit['file'] ) );
		file_put_contents( $map . '/stukje.heic', substr( jpeg_met( $klein, $p3 ), 0, strlen( $p3 ) + 60 ) );
		$uit = upload( $map . '/stukje.heic', 'image/heic' );
		geval( 'HEIC: mislukt, dan blijft het HEIC-bestand en gaat de lege jpg weg', $map . '/stukje.heic' === $uit['file'] && is_file( $map . '/stukje.heic' ) && ! is_file( $map . '/stukje.jpg' ) );
	} else {
		echo "overgeslagen: deze Imagick leest geen HEIC\n";
	}
}

geval( 'geen tijdelijke bestanden achtergebleven', array() === glob( $map . '/mm-p3-*' ) );

array_map( 'unlink', glob( $map . '/*' ) );
rmdir( $map );

echo "\n" . ( $totaal - $fouten ) . ' van ' . $totaal . " goed\n";
exit( $fouten ? 1 : 0 );

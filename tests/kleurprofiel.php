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

function add_filter() {}
function add_action() {}
function apply_filters( $naam, $waarde ) {
	return 'big_image_size_threshold' === $naam ? $GLOBALS['mm_grens'] : $waarde;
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
	ob_start();
	imagejpeg( $beeld, null, 98 );
	$jpeg = ob_get_clean();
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
	geval( 'Imagick: proef met één pixel', mm_kleurprofiel_imagick_werkt( $p3 ) );

	file_put_contents( $map . '/im.jpg', jpeg_met( $klein, $p3, 6 ) );
	mm_kleurprofiel_met_imagick( $map . '/im.jpg', $map . '/im.jpg' );
	$na = imagecreatefromjpeg( $map . '/im.jpg' );
	geval( 'Imagick: jpeg omgerekend', bijna( rgb( $na, 20, 15 ), $doel, 4 ), implode( ',', rgb( $na, 20, 15 ) ) );
	geval( 'Imagick: Orientation blijft, profiel is sRGB', 6 === mm_kleurprofiel_stand( $map . '/im.jpg' ) && mm_kleurprofiel_icc( $map . '/im.jpg' ) === mm_kleurprofiel_srgb() );

	file_put_contents( $map . '/im.png', png_met( vlak( 20, 20, 200, 100, 50, 64 ), $p3 ) );
	mm_kleurprofiel_met_imagick( $map . '/im.png', $map . '/im.png' );
	$na = imagecreatefrompng( $map . '/im.png' );
	// ImageMagick bewaart een plaatje met één kleur als png met palet, en dan
	// geeft imagecolorat() het nummer in het palet in plaats van de kleur.
	imagepalettetotruecolor( $na );
	geval( 'Imagick: P3-png houdt transparantie', abs( ( imagecolorat( $na, 5, 5 ) >> 24 & 127 ) - 64 ) <= 1 && bijna( rgb( $na, 5, 5 ), $doel, 3 ), implode( ',', rgb( $na, 5, 5 ) ) );

	// Te veel kleuren voor een palet, met verlopende transparantie.
	$verloop = imagecreatetruecolor( 40, 40 );
	imagealphablending( $verloop, false );
	for ( $x = 0; $x < 40; $x++ ) {
		for ( $y = 0; $y < 40; $y++ ) {
			imagesetpixel( $verloop, $x, $y, imagecolorallocatealpha( $verloop, 100 + 2 * $x, 80 + 2 * $y, 90, 3 * $x ) );
		}
	}
	file_put_contents( $map . '/im2.png', png_met( $verloop, $p3 ) );
	mm_kleurprofiel_met_imagick( $map . '/im2.png', $map . '/im2.png' );
	$na  = imagecreatefrompng( $map . '/im2.png' );
	$mis = array();
	foreach ( array( array( 0, 0 ), array( 10, 30 ), array( 20, 20 ), array( 39, 39 ) ) as $punt ) {
		list( $x, $y ) = $punt;
		$dekking       = imagecolorat( $na, $x, $y ) >> 24 & 127;
		if ( abs( $dekking - 3 * $x ) > 1 || ! bijna( rgb( $na, $x, $y ), exact( array( 100 + 2 * $x, 80 + 2 * $y, 90 ) ), 3 ) ) {
			$mis[] = "$x,$y: " . implode( ',', rgb( $na, $x, $y ) ) . " a$dekking";
		}
	}
	geval( 'Imagick: P3-png met verloop in kleur en transparantie', imageistruecolor( $na ) && array() === $mis, implode( ' | ', $mis ) );
}

geval( 'geen tijdelijke bestanden achtergebleven', array() === glob( $map . '/mm-p3-*' ) );

array_map( 'unlink', glob( $map . '/*' ) );
rmdir( $map );

echo "\n" . ( $totaal - $fouten ) . ' van ' . $totaal . " goed\n";
exit( $fouten ? 1 : 0 );

<?php
/**
 * Mediamora Toolkit, module: Kleurprofiel P3 naar sRGB
 * Wordt alleen geladen als de module aanstaat.
 *
 * Aanleiding: foto's van iPhones en veel andere toestellen hebben het
 * kleurprofiel Display P3. GD (hosts zonder Imagick) gooit dat profiel weg, en
 * EWWW met "Metadata verwijderen" ook als Imagick wel draait. Zonder profiel
 * leest de browser de P3-waarden als sRGB en worden foto's fletser. EWWW moet
 * de metadata blijven verwijderen (GPS-gegevens), dus rekent deze module de
 * pixels zelf om naar sRGB, voordat WordPress de verkleinde versies maakt.
 *
 * Volgorde bij een upload (nagekeken in WordPress 6.9 en EWWW 8.9.4):
 *
 * 1. wp_handle_upload, prioriteit 5: deze module.
 * 2. wp_handle_upload, prioriteit 10: EWWW draait en verkleint de upload, via
 *    de editor van WordPress. Met GD is het profiel daarna weg, dus deze
 *    module moet ervoor.
 * 3. add_attachment, prioriteit 5: deze module zet de markering. Uploads die
 *    niet langs wp_handle_upload komen (wp_upload_bits: XML-RPC, importers,
 *    koppelingen) rekent hij hier alsnog om.
 * 4. wp_generate_attachment_metadata: WordPress maakt de verkleinde versies,
 *    daarna (prioriteit 15) optimaliseert EWWW en maakt het webp.
 *
 * Imagick rekent om met dezelfde matrix als GD, in lineair licht, en zet het
 * meegeleverde assets/srgb-v4.icc erop (Compact-ICC-Profiles van Clinton
 * Ingram, CC0). profileImage() geeft hetzelfde beeld (verschil hooguit 2 op
 * 255), maar deed op een echte site bijna 15 seconden over 12 megapixel, en is
 * er nu alleen als de matrix niet kan. EXIF en dus de Orientation blijven
 * staan; WordPress draait de foto zelf.
 *
 * Verkleint EWWW nieuwe uploads, dan gaat de foto al vóór het omrekenen naar
 * die maat. Dat scheelt pixels, en EWWW doet het anders direct daarna.
 *
 * GD kent geen profielen. Daar gaat de foto eerst naar de
 * big_image_size_threshold van WordPress (2560 als die uit staat, zoals met
 * EWWW), dan rechtop, en dan pixel voor pixel
 * door de matrix. Het origineel op de server is daarna dus die kleinere
 * versie, zonder EXIF.
 *
 * Gaat er iets mis, dan blijft het bestand zoals het was en gaat de upload
 * gewoon door.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

const MM_KLEURPROFIEL_META      = '_mm_p3_omgezet';
const MM_KLEURPROFIEL_BEZIG     = '_mm_p3_bezig';
const MM_KLEURPROFIEL_OPTIE     = 'mm_kleurprofiel_laatste';
const MM_KLEURPROFIEL_KWALITEIT = 86;
const MM_KLEURPROFIEL_LEZEN     = 4194304; // bytes; het profiel staat altijd vooraan
const MM_KLEURPROFIEL_BUDGET    = 8;       // seconden nakijken per batch
const MM_KLEURPROFIEL_POGINGEN  = 3;


/* -------------------------------------------------------------------------
 * Het profiel herkennen
 * ---------------------------------------------------------------------- */

/**
 * Het ICC-profiel uit een JPEG, PNG, WebP of HEIC, of een lege string.
 *
 * @param string $bestand
 * @return string
 */
function mm_kleurprofiel_icc( $bestand ) {

	if ( ! is_file( $bestand ) || ! is_readable( $bestand ) ) {
		return '';
	}

	// phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- Lokaal bestand, en alleen het begin ervan; WP_Filesystem kan geen deel lezen.
	$data = (string) file_get_contents( $bestand, false, null, 0, MM_KLEURPROFIEL_LEZEN );

	if ( "\xFF\xD8" === substr( $data, 0, 2 ) ) {
		return mm_kleurprofiel_icc_jpeg( $data );
	}
	if ( "\x89PNG\r\n\x1A\n" === substr( $data, 0, 8 ) ) {
		return mm_kleurprofiel_icc_png( $data );
	}
	if ( 'RIFF' === substr( $data, 0, 4 ) && 'WEBP' === substr( $data, 8, 4 ) ) {
		return mm_kleurprofiel_icc_webp( $data );
	}
	if ( 'ftyp' === substr( $data, 4, 4 ) ) {
		return mm_kleurprofiel_icc_heic( $data );
	}
	return '';
}

/**
 * Getal van 1, 2 of 4 bytes, big-endian. Buiten de data: 0.
 */
function mm_kleurprofiel_getal( $data, $plek, $bytes = 4 ) {
	$getal = 0;
	for ( $i = 0; $i < $bytes; $i++ ) {
		$getal = ( $getal << 8 ) | ( isset( $data[ $plek + $i ] ) ? ord( $data[ $plek + $i ] ) : 0 );
	}
	return $getal;
}

/**
 * JPEG: het profiel zit in een of meer APP2-segmenten, genummerd.
 */
function mm_kleurprofiel_icc_jpeg( $data ) {
	$plek   = 2;
	$lengte = strlen( $data );
	$delen  = array();

	while ( $plek + 4 <= $lengte && "\xFF" === $data[ $plek ] ) {
		$soort = ord( $data[ $plek + 1 ] );
		if ( 0xFF === $soort ) {
			$plek++;
			continue;
		}
		// Begin van de beelddata, of het einde: daarna komt geen profiel meer.
		if ( 0xDA === $soort || 0xD9 === $soort ) {
			break;
		}
		$maat = mm_kleurprofiel_getal( $data, $plek + 2, 2 );
		if ( $maat < 2 ) {
			break;
		}
		if ( 0xE2 === $soort && "ICC_PROFILE\0" === substr( $data, $plek + 4, 12 ) ) {
			$delen[ mm_kleurprofiel_getal( $data, $plek + 16, 1 ) ] = substr( $data, $plek + 18, $maat - 16 );
		}
		$plek += 2 + $maat;
	}

	ksort( $delen );
	return implode( '', $delen );
}

function mm_kleurprofiel_icc_png( $data ) {
	$plek   = 8;
	$lengte = strlen( $data );

	while ( $plek + 8 <= $lengte ) {
		$maat  = mm_kleurprofiel_getal( $data, $plek );
		$soort = substr( $data, $plek + 4, 4 );
		if ( 'IDAT' === $soort || 'IEND' === $soort ) {
			break;
		}
		if ( 'iCCP' === $soort ) {
			$inhoud = substr( $data, $plek + 8, $maat );
			$einde  = strpos( $inhoud, "\0" );
			if ( false === $einde ) {
				return '';
			}
			// Naam, een nulbyte, de compressiemethode, en dan het profiel.
			return (string) @gzuncompress( substr( $inhoud, $einde + 2 ), MM_KLEURPROFIEL_LEZEN );
		}
		$plek += 12 + $maat;
	}
	return '';
}

function mm_kleurprofiel_icc_webp( $data ) {
	$plek   = 12;
	$lengte = strlen( $data );

	while ( $plek + 8 <= $lengte ) {
		$maat = unpack( 'V', substr( $data, $plek + 4, 4 ) )[1];
		if ( 'ICCP' === substr( $data, $plek, 4 ) ) {
			return substr( $data, $plek + 8, $maat );
		}
		$plek += 8 + $maat + ( $maat % 2 );
	}
	return '';
}

/**
 * HEIC: een colr-box met een profiel erin. De eerste is genoeg, alle delen van
 * een iPhone-foto hebben hetzelfde profiel.
 */
function mm_kleurprofiel_icc_heic( $data ) {
	foreach ( array( 'colrprof', 'colrrICC' ) as $kop ) {
		$plek = strpos( $data, $kop );
		if ( false !== $plek && $plek >= 4 ) {
			return substr( $data, $plek + 8, max( 0, mm_kleurprofiel_getal( $data, $plek - 4 ) - 12 ) );
		}
	}
	return '';
}

/**
 * Is dit ICC-profiel Display P3? Op de beschrijving, en anders op de primaries.
 * In beide gevallen moet de curve die van sRGB zijn: er bestaan ook
 * P3-profielen met een andere curve (HDR, bioscoop), en daar klopt de
 * berekening voor GD niet voor.
 *
 * @param string $icc
 * @return bool
 */
function mm_kleurprofiel_is_p3( $icc ) {

	if ( strlen( $icc ) < 132 || 'acsp' !== substr( $icc, 36, 4 ) || 'RGB ' !== substr( $icc, 16, 4 ) ) {
		return false;
	}

	$tags   = array();
	$aantal = min( 100, mm_kleurprofiel_getal( $icc, 128 ) );
	for ( $i = 0; $i < $aantal; $i++ ) {
		$plek = 132 + 12 * $i;
		$tags[ substr( $icc, $plek, 4 ) ] = substr( $icc, mm_kleurprofiel_getal( $icc, $plek + 4 ), mm_kleurprofiel_getal( $icc, $plek + 8 ) );
	}

	$midden = isset( $tags['rTRC'] ) ? mm_kleurprofiel_curve_midden( $tags['rTRC'] ) : null;
	if ( null === $midden || abs( $midden - 0.2140 ) > 0.012 ) {
		return false;
	}

	// De beschrijving staat in UTF-16 (mluc, v4) of ASCII (desc, v2). Zonder
	// nulbytes zijn ze gelijk te doorzoeken.
	if ( isset( $tags['desc'] ) && false !== strpos( str_replace( "\0", '', $tags['desc'] ), 'Display P3' ) ) {
		return true;
	}

	$p3 = array(
		'rXYZ' => array( 0.515, 0.241, -0.001 ),
		'gXYZ' => array( 0.292, 0.692, 0.042 ),
		'bXYZ' => array( 0.157, 0.067, 0.784 ),
	);
	foreach ( $p3 as $tag => $waarden ) {
		if ( ! isset( $tags[ $tag ] ) || strlen( $tags[ $tag ] ) < 20 ) {
			return false;
		}
		foreach ( $waarden as $i => $waarde ) {
			if ( abs( mm_kleurprofiel_vast( $tags[ $tag ], 8 + 4 * $i ) - $waarde ) > 0.005 ) {
				return false;
			}
		}
	}
	return true;
}

/**
 * s15Fixed16: een getal met teken, 16 bits voor en 16 na de komma.
 */
function mm_kleurprofiel_vast( $data, $plek ) {
	$getal = mm_kleurprofiel_getal( $data, $plek );
	return ( $getal >= 0x80000000 ? $getal - 0x100000000 : $getal ) / 65536;
}

/**
 * Wat de curve van 0,5 maakt; bij sRGB is dat 0,2140. Null als de curve niet
 * te lezen is.
 *
 * @param string $curve
 * @return float|null
 */
function mm_kleurprofiel_curve_midden( $curve ) {

	if ( 'para' === substr( $curve, 0, 4 ) ) {
		$soort = mm_kleurprofiel_getal( $curve, 8, 2 );
		$g     = mm_kleurprofiel_vast( $curve, 12 );
		if ( 0 === $soort ) {
			return pow( 0.5, $g );
		}
		if ( $soort > 4 ) {
			return null;
		}
		$basis = mm_kleurprofiel_vast( $curve, 16 ) * 0.5 + mm_kleurprofiel_vast( $curve, 20 );
		$extra = 2 === $soort ? mm_kleurprofiel_vast( $curve, 24 ) : ( 4 === $soort ? mm_kleurprofiel_vast( $curve, 32 ) : 0 );
		return $basis > 0 ? pow( $basis, $g ) + $extra : null;
	}

	if ( 'curv' === substr( $curve, 0, 4 ) ) {
		$aantal = mm_kleurprofiel_getal( $curve, 8 );
		if ( 0 === $aantal ) {
			return 0.5;
		}
		if ( 1 === $aantal ) {
			return pow( 0.5, mm_kleurprofiel_getal( $curve, 12, 2 ) / 256 );
		}
		$plek  = ( $aantal - 1 ) / 2;
		$onder = mm_kleurprofiel_getal( $curve, 12 + 2 * (int) floor( $plek ), 2 );
		$boven = mm_kleurprofiel_getal( $curve, 12 + 2 * (int) ceil( $plek ), 2 );
		return ( $onder + $boven ) / 2 / 65535;
	}

	return null;
}


/* -------------------------------------------------------------------------
 * Omrekenen
 * ---------------------------------------------------------------------- */

/**
 * Breekt af met een melding waar een waarde in staat.
 *
 * @param string $melding
 * @return never
 * @throws RuntimeException Altijd.
 */
function mm_kleurprofiel_fout( $melding ) {
	// phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- Wordt altijd opgevangen; de melding wordt pas bij het tonen ge-escaped (statusregel, en textContent bij de knop).
	throw new RuntimeException( $melding );
}

/**
 * Rekent een bestand om. Schrijft eerst naast het doel en zet het dan in één
 * keer op zijn plek, dus het bestand is nooit half geschreven.
 *
 * @param string $bestand Het bestand met een P3-profiel.
 * @param string $doel    Waar de omgerekende versie komt. Leeg: op zijn plek.
 * @param int[]  $max     Grootste breedte en hoogte, rechtop gezien. 0: geen grens.
 * @return string De methode, voor de statusregel. 'GD' als het via GD ging.
 * @throws RuntimeException Als het niet lukt; $bestand is dan niet veranderd.
 */
function mm_kleurprofiel_omrekenen( $bestand, $doel = '', $max = array( 0, 0 ) ) {

	$doel = '' === $doel ? $bestand : $doel;

	if ( function_exists( 'wp_raise_memory_limit' ) ) {
		wp_raise_memory_limit( 'image' );
	}
	if ( function_exists( 'set_time_limit' ) ) {
		@set_time_limit( 180 );
	}

	$icc    = mm_kleurprofiel_icc( $bestand );
	$routes = array(
		'matrix'  => 'Imagick',
		'profiel' => 'Imagick (profileImage)',
	);
	foreach ( $routes as $route => $naam ) {
		if ( ! mm_kleurprofiel_imagick_werkt( $icc, $route ) ) {
			continue;
		}
		try {
			mm_kleurprofiel_met_imagick( $bestand, $doel, $max, $route );
			return $naam;
		} catch ( Throwable $e ) {
			// Bijvoorbeeld een beeld dat geen gewoon RGB is, of een limiet in
			// policy.xml van de host. De volgende methode kan het dan vaak nog
			// wel; zo niet, dan komt de fout van GD.
			unset( $e );
		}
	}

	mm_kleurprofiel_met_gd( $bestand, $doel, $max );
	return 'GD';
}

/**
 * Kan Imagick hier echt omrekenen langs deze route? Een ImageMagick zonder
 * lcms plakt met profileImage() het nieuwe profiel op de foto zonder de pixels
 * te veranderen, en in oude versies werkt de matrix niet of anders. Dan zou de
 * kleur juist verloren gaan. Daarom een proef met één pixel.
 *
 * @param string $icc   Het P3-profiel uit de foto.
 * @param string $route 'matrix' of 'profiel'.
 * @return bool
 */
function mm_kleurprofiel_imagick_werkt( $icc, $route = 'matrix' ) {
	static $werkt = array();

	if ( isset( $werkt[ $route ] ) ) {
		return $werkt[ $route ];
	}
	$werkt[ $route ] = false;
	if ( '' === $icc || ! extension_loaded( 'imagick' ) || ! class_exists( 'Imagick', false ) ) {
		return false;
	}

	try {
		$proef = new Imagick();
		$proef->newImage( 1, 1, new ImagickPixel( 'rgb(200,100,50)' ) );
		$proef->setImageFormat( 'png' );
		$proef->profileImage( 'icc', $icc );
		mm_kleurprofiel_reken_imagick( $proef, $route );
		$kleur = $proef->getImagePixelColor( 0, 0 )->getColor();
		$proef->clear();
		$werkt[ $route ] = abs( $kleur['r'] - 215 ) <= 3 && abs( $kleur['g'] - 93 ) <= 3 && abs( $kleur['b'] - 31 ) <= 3;
	} catch ( Throwable $e ) {
		$werkt[ $route ] = false;
	}
	return $werkt[ $route ];
}

/**
 * Van Display P3 naar sRGB, in lineair licht. Elke rij geeft een kanaal van
 * sRGB, uit rood, groen en blauw van P3.
 *
 * @return float[][]
 */
function mm_kleurprofiel_matrix() {
	return array(
		array( 1.2249401, -0.2249404, 0.0 ),
		array( -0.0420569, 1.0420571, 0.0 ),
		array( -0.0196376, -0.0786361, 1.0982735 ),
	);
}

/**
 * Rekent een Imagick-beeld met een P3-profiel om naar sRGB, op zijn plek.
 *
 * @param Imagick $beeld
 * @param string  $route 'matrix' of 'profiel'.
 * @throws RuntimeException Als deze route niet kan; $beeld is dan onbruikbaar.
 */
function mm_kleurprofiel_reken_imagick( $beeld, $route ) {

	if ( 'matrix' !== $route ) {
		// De foto heeft zijn P3-profiel nog bij zich, en dat is dan de bron.
		$beeld->profileImage( 'icc', mm_kleurprofiel_srgb() );
		return;
	}

	if ( Imagick::COLORSPACE_SRGB !== $beeld->getImageColorspace() ) {
		throw new RuntimeException( 'geen gewoon RGB' );
	}

	// Vijf bij vijf, want 3 bij 3 weigert Imagick. De laatste twee rijen zijn
	// zwart en alpha, en blijven gelijk.
	$matrix = array();
	foreach ( mm_kleurprofiel_matrix() as $rij ) {
		array_push( $matrix, $rij[0], $rij[1], $rij[2], 0.0, 0.0 );
	}
	array_push( $matrix, 0.0, 0.0, 0.0, 1.0, 0.0 );
	array_push( $matrix, 0.0, 0.0, 0.0, 0.0, 1.0 );

	// COLORSPACE_RGB is in ImageMagick het lineaire RGB. Het ICC-profiel gaat
	// bij deze stap vanzelf weg, de EXIF blijft.
	$gelukt = $beeld->transformImageColorspace( Imagick::COLORSPACE_RGB )
		&& $beeld->colorMatrixImage( $matrix )
		&& $beeld->transformImageColorspace( Imagick::COLORSPACE_SRGB )
		&& $beeld->setImageProfile( 'icc', mm_kleurprofiel_srgb() );
	if ( ! $gelukt ) {
		throw new RuntimeException( 'de matrix werkt niet in deze Imagick' );
	}
}

/**
 * De maat van een foto binnen een grens. De grens geldt voor de foto rechtop,
 * want EWWW draait hem voordat het verkleint. Bij Orientation 5 tot en met 8
 * zijn breedte en hoogte in het bestand omgewisseld.
 *
 * @param int   $breed Zoals in het bestand.
 * @param int   $hoog  Zoals in het bestand.
 * @param int   $stand Orientation uit de EXIF.
 * @param int[] $max   Breedte en hoogte, 0 is geen grens.
 * @return int[] Breedte en hoogte zoals in het bestand; nooit groter.
 */
function mm_kleurprofiel_maat( $breed, $hoog, $stand, $max ) {
	$gedraaid  = $stand >= 5 && $stand <= 8;
	$max_breed = $max[0] > 0 ? $max[0] : PHP_INT_MAX;
	$max_hoog  = $max[1] > 0 ? $max[1] : PHP_INT_MAX;
	if ( $gedraaid ) {
		list( $max_breed, $max_hoog ) = array( $max_hoog, $max_breed );
	}
	if ( $breed <= $max_breed && $hoog <= $max_hoog ) {
		return array( $breed, $hoog );
	}
	return wp_constrain_dimensions( $breed, $hoog, min( $max_breed, $breed ), min( $max_hoog, $hoog ) );
}

function mm_kleurprofiel_srgb() {
	// phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- Eigen bestand uit de plugin.
	return (string) file_get_contents( MM_TOOLKIT_MAP . '/assets/srgb-v4.icc' );
}

/**
 * @param string $bestand
 * @param string $doel
 * @param int[]  $max   Zie mm_kleurprofiel_omrekenen().
 * @param string $route 'matrix' of 'profiel'.
 */
function mm_kleurprofiel_met_imagick( $bestand, $doel, $max = array( 0, 0 ), $route = 'matrix' ) {

	$beeld = new Imagick( $bestand );
	if ( $beeld->getNumberImages() > 1 ) {
		throw new RuntimeException( 'animatie' );
	}

	$breed = $beeld->getImageWidth();
	$hoog  = $beeld->getImageHeight();
	// EWWW draait alleen JPEG rechtop, en HEIC wordt hieronder een JPEG.
	$foto  = ! in_array( $beeld->getImageFormat(), array( 'PNG', 'WEBP' ), true );
	$stand = $foto ? $beeld->getImageOrientation() : 1;
	$nieuw = mm_kleurprofiel_maat( $breed, $hoog, $stand, $max );
	if ( $nieuw[0] !== $breed || $nieuw[1] !== $hoog ) {
		// Zoals de editor van WordPress het doet, die EWWW anders gebruikt.
		$beeld->resizeImage( $nieuw[0], $nieuw[1], Imagick::FILTER_TRIANGLE, 1 );
		if ( $foto ) {
			$beeld->unsharpMaskImage( 0.25, 0.25, 8, 0.065 );
		}
	}

	mm_kleurprofiel_reken_imagick( $beeld, $route );

	$soort = strtolower( pathinfo( $doel, PATHINFO_EXTENSION ) );
	if ( 'png' === $soort ) {
		// Losse primaries en gamma van P3 horen niet meer bij deze pixels.
		$beeld->setOption( 'png:exclude-chunks', 'cHRM,gAMA' );
	}
	if ( $doel !== $bestand && 'jpg' === $soort ) {
		// HEIC naar JPEG: rechtop zetten en de EXIF weg, anders kan een
		// achtergebleven Orientation de foto nog een keer draaien.
		mm_kleurprofiel_rechtop_imagick( $beeld );
		$beeld->setImageFormat( 'jpeg' );
		$beeld->setImageCompressionQuality( MM_KLEURPROFIEL_KWALITEIT );
	}

	$tijdelijk = mm_kleurprofiel_tijdelijk( $doel );
	try {
		$beeld->writeImage( $tijdelijk );
		$beeld->clear();
		mm_kleurprofiel_op_zijn_plek( $tijdelijk, $doel );
	} finally {
		mm_kleurprofiel_weg( $tijdelijk );
	}
}

function mm_kleurprofiel_rechtop_imagick( $beeld ) {
	$stand = $beeld->getImageOrientation();
	if ( in_array( $stand, array( 5, 6, 7, 8 ), true ) ) {
		$beeld->rotateImage( new ImagickPixel( 'none' ), in_array( $stand, array( 5, 6 ), true ) ? 90 : 270 );
	}
	if ( 3 === $stand ) {
		$beeld->rotateImage( new ImagickPixel( 'none' ), 180 );
	}
	if ( in_array( $stand, array( 2, 5, 7 ), true ) ) {
		$beeld->flopImage();
	}
	if ( 4 === $stand ) {
		$beeld->flipImage();
	}
	$beeld->setImageOrientation( Imagick::ORIENTATION_TOPLEFT );
	if ( $beeld->getImageProfiles( 'exif', false ) ) {
		$beeld->removeImageProfile( 'exif' );
	}
}

/**
 * @param string $bestand
 * @param string $doel
 * @param int[]  $max Zie mm_kleurprofiel_omrekenen().
 */
function mm_kleurprofiel_met_gd( $bestand, $doel, $max = array( 0, 0 ) ) {

	$maat = @getimagesize( $bestand );
	$laad = array(
		'image/jpeg' => 'imagecreatefromjpeg',
		'image/png'  => 'imagecreatefrompng',
		'image/webp' => 'imagecreatefromwebp',
	);
	if ( ! $maat || ! isset( $laad[ $maat['mime'] ] ) || ! function_exists( $laad[ $maat['mime'] ] ) ) {
		throw new RuntimeException( 'dit bestandstype kan de server niet lezen' );
	}
	list( $breed, $hoog ) = $maat;
	$stand                = 'image/jpeg' === $maat['mime'] ? mm_kleurprofiel_stand( $bestand ) : 1;

	/** This filter is documented in wp-admin/includes/image.php */
	$grens = (int) apply_filters( 'big_image_size_threshold', 2560, array( $breed, $hoog ), $bestand, 0 );
	// EWWW zet die grens uit (__return_false). Hier geldt dan toch de standaard
	// van WordPress: een foto van 12 of 48 megapixel pixel voor pixel omrekenen
	// duurt op gedeelde hosting te lang.
	$grens = $grens > 0 ? $grens : 2560;
	$nieuw = mm_kleurprofiel_maat( $breed, $hoog, $stand, $max );
	$nieuw = mm_kleurprofiel_maat( $nieuw[0], $nieuw[1], $stand, array( $grens, $grens ) );

	// Eén pixel is vier bytes. Bij het verkleinen staan het origineel en de
	// kleine versie in het geheugen, bij het draaien twee keer de kleine.
	$limiet = wp_convert_hr_to_bytes( (string) ini_get( 'memory_limit' ) );
	$nodig  = 4.5 * max( $breed * $hoog + $nieuw[0] * $nieuw[1], 2 * $nieuw[0] * $nieuw[1] ) + 4 * MB_IN_BYTES;
	if ( $limiet > 0 && memory_get_usage( true ) + $nodig > $limiet ) {
		mm_kleurprofiel_fout( 'te weinig geheugen voor een foto van ' . $breed . ' x ' . $hoog );
	}

	$beeld = @call_user_func( $laad[ $maat['mime'] ], $bestand );
	if ( ! $beeld ) {
		throw new RuntimeException( 'GD kan het bestand niet openen' );
	}
	if ( ! imageistruecolor( $beeld ) ) {
		imagepalettetotruecolor( $beeld );
	}

	if ( $nieuw[0] !== $breed || $nieuw[1] !== $hoog ) {
		$klein = imagecreatetruecolor( $nieuw[0], $nieuw[1] );
		imagealphablending( $klein, false );
		imagecopyresampled( $klein, $beeld, 0, 0, 0, 0, $nieuw[0], $nieuw[1], $breed, $hoog );
		$beeld = $klein;
		unset( $klein );
	}

	$beeld = mm_kleurprofiel_rechtop_gd( $beeld, $stand );
	mm_kleurprofiel_pixels( $beeld );

	$tijdelijk = mm_kleurprofiel_tijdelijk( $doel );
	try {
		if ( 'image/png' === $maat['mime'] ) {
			imagesavealpha( $beeld, true );
			$gelukt = imagepng( $beeld, $tijdelijk );
		} elseif ( 'image/webp' === $maat['mime'] ) {
			imagesavealpha( $beeld, true );
			$gelukt = imagewebp( $beeld, $tijdelijk, MM_KLEURPROFIEL_KWALITEIT );
		} else {
			$gelukt = imagejpeg( $beeld, $tijdelijk, MM_KLEURPROFIEL_KWALITEIT );
		}
		if ( ! $gelukt ) {
			throw new RuntimeException( 'opslaan mislukt' );
		}
		mm_kleurprofiel_op_zijn_plek( $tijdelijk, $doel );
	} finally {
		mm_kleurprofiel_weg( $tijdelijk );
	}
}

/**
 * De Orientation uit de EXIF, 1 tot en met 8. Zonder EXIF: 1, rechtop.
 */
function mm_kleurprofiel_stand( $bestand ) {
	if ( ! function_exists( 'exif_read_data' ) ) {
		return 1;
	}
	$exif  = @exif_read_data( $bestand );
	$stand = is_array( $exif ) && isset( $exif['Orientation'] ) ? (int) $exif['Orientation'] : 1;
	return $stand >= 1 && $stand <= 8 ? $stand : 1;
}

/**
 * Zet een GD-beeld rechtop. imagerotate() draait tegen de klok in.
 *
 * @param resource $beeld
 * @param int              $stand Orientation uit de EXIF.
 * @return resource
 */
function mm_kleurprofiel_rechtop_gd( $beeld, $stand ) {
	$hoeken = array(
		3 => 180,
		5 => 270,
		6 => 270,
		7 => 90,
		8 => 90,
	);
	if ( isset( $hoeken[ $stand ] ) ) {
		$gedraaid = imagerotate( $beeld, $hoeken[ $stand ], 0 );
		if ( ! $gedraaid ) {
			throw new RuntimeException( 'draaien mislukt' );
		}
		$beeld = $gedraaid;
	}
	if ( in_array( $stand, array( 2, 5, 7 ), true ) ) {
		imageflip( $beeld, IMG_FLIP_HORIZONTAL );
	} elseif ( 4 === $stand ) {
		imageflip( $beeld, IMG_FLIP_VERTICAL );
	}
	return $beeld;
}

/**
 * Rekent alle pixels van een GD-beeld om van Display P3 naar sRGB, op zijn
 * plek. De doorzichtigheid blijft gelijk.
 *
 * De tabellen bevatten per kanaalwaarde meteen de uitkomst van lineariseren
 * maal de matrixwaarde, op een schaal van 0 tot 4095. In de lus blijven dan
 * alleen optellen, afkappen en opzoeken over.
 *
 * @param resource $beeld Truecolor.
 */
function mm_kleurprofiel_pixels( $beeld ) {

	$m  = mm_kleurprofiel_matrix();
	$rr = array();
	$rg = array();
	$gr = array();
	$gg = array();
	$br = array();
	$bg = array();
	$bb = array();
	for ( $i = 0; $i < 256; $i++ ) {
		$v    = $i / 255;
		$lin  = 4095 * ( $v <= 0.04045 ? $v / 12.92 : pow( ( $v + 0.055 ) / 1.055, 2.4 ) );
		$rr[] = $m[0][0] * $lin + 0.5; // + 0,5 om af te ronden
		$rg[] = $m[0][1] * $lin;
		$gr[] = $m[1][0] * $lin + 0.5;
		$gg[] = $m[1][1] * $lin;
		$br[] = $m[2][0] * $lin + 0.5;
		$bg[] = $m[2][1] * $lin;
		$bb[] = $m[2][2] * $lin;
	}
	$code = array();
	for ( $i = 0; $i < 4096; $i++ ) {
		$v      = $i / 4095;
		$code[] = (int) round( 255 * ( $v <= 0.0031308 ? 12.92 * $v : 1.055 * pow( $v, 1 / 2.4 ) - 0.055 ) );
	}

	imagealphablending( $beeld, false );
	$breed  = imagesx( $beeld );
	$hoog   = imagesy( $beeld );
	$vorige = -1;
	$nieuw  = 0;

	for ( $y = 0; $y < $hoog; $y++ ) {
		for ( $x = 0; $x < $breed; $x++ ) {
			$kleur = imagecolorat( $beeld, $x, $y );
			if ( $kleur !== $vorige ) {
				$vorige = $kleur;
				$r      = ( $kleur >> 16 ) & 255;
				$g      = ( $kleur >> 8 ) & 255;
				$b      = $kleur & 255;
				$r2     = (int) ( $rr[ $r ] + $rg[ $g ] );
				$g2     = (int) ( $gr[ $r ] + $gg[ $g ] );
				$b2     = (int) ( $br[ $r ] + $bg[ $g ] + $bb[ $b ] );
				$nieuw  = ( $kleur & 0x7F000000 )
					| ( $code[ $r2 < 0 ? 0 : ( $r2 > 4095 ? 4095 : $r2 ) ] << 16 )
					| ( $code[ $g2 < 0 ? 0 : ( $g2 > 4095 ? 4095 : $g2 ) ] << 8 )
					| $code[ $b2 < 0 ? 0 : ( $b2 > 4095 ? 4095 : $b2 ) ];
			}
			imagesetpixel( $beeld, $x, $y, $nieuw );
		}
	}
}

/**
 * Een vrije naam in dezelfde map, met dezelfde extensie: Imagick en de editor
 * van WordPress kiezen daar het bestandstype op.
 */
function mm_kleurprofiel_tijdelijk( $doel ) {
	return dirname( $doel ) . '/mm-p3-' . strtolower( wp_generate_password( 16, false ) ) . '.' . pathinfo( $doel, PATHINFO_EXTENSION );
}

function mm_kleurprofiel_op_zijn_plek( $tijdelijk, $doel ) {
	clearstatcache();
	if ( ! is_file( $tijdelijk ) || ! filesize( $tijdelijk ) ) {
		throw new RuntimeException( 'opslaan mislukt' );
	}
	// Een leeg bestand is een gereserveerde naam (HEIC), geen voorbeeld.
	$rechten = @fileperms( is_file( $doel ) && filesize( $doel ) ? $doel : dirname( $doel ) );
	if ( $rechten ) {
		// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_chmod -- Zelfde rechten als het bestand dat vervangen wordt; direct, zodat het ook werkt als WP_Filesystem om FTP-gegevens zou vragen.
		@chmod( $tijdelijk, $rechten & 0666 );
	}
	// phpcs:ignore WordPress.WP.AlternativeFunctions.rename_rename -- Binnen dezelfde map, dus in één keer vervangen; WP_Filesystem verwijdert het doel eerst.
	if ( ! @rename( $tijdelijk, $doel ) ) {
		throw new RuntimeException( 'geen schrijfrechten' );
	}
	clearstatcache();
}

function mm_kleurprofiel_weg( $bestand ) {
	if ( is_file( $bestand ) ) {
		wp_delete_file( $bestand );
	}
}


/* -------------------------------------------------------------------------
 * Bij een upload
 * ---------------------------------------------------------------------- */

/**
 * Wat er in dit verzoek met een bestand is gebeurd. De sleutel is het pad
 * zonder extensie, want EWWW kan een upload naar een ander type omzetten.
 *
 * @param string     $bestand
 * @param array|null $stand   Meegegeven: bewaren.
 * @return array|null Met 'omgezet' (bool) en 'meta' (array of null).
 */
function mm_kleurprofiel_onthouden( $bestand, $stand = null ) {
	static $lijst = array();

	$sleutel = preg_replace( '/\.[^.\/]+$/', '', wp_normalize_path( $bestand ) );
	if ( null !== $stand ) {
		$lijst[ $sleutel ] = $stand;
	}
	return isset( $lijst[ $sleutel ] ) ? $lijst[ $sleutel ] : null;
}

/**
 * Kijkt een vers bestand na en rekent het zo nodig om. Gooit nooit een fout:
 * de upload moet altijd doorgaan.
 *
 * @param string $bestand
 * @param string $doel    Zie mm_kleurprofiel_omrekenen().
 * @param int[]  $max     Zie mm_kleurprofiel_omrekenen().
 * @return bool True als er is omgerekend.
 */
function mm_kleurprofiel_nieuw_bestand( $bestand, $doel = '', $max = array( 0, 0 ) ) {

	$begin   = microtime( true );
	$omgezet = false;
	$meta    = null;

	try {
		if ( mm_kleurprofiel_is_p3( mm_kleurprofiel_icc( $bestand ) ) ) {
			// GD schrijft geen EXIF, en WordPress haalt daar straks titel,
			// bijschrift en datum uit. Dus eerst uitlezen.
			if ( ! function_exists( 'wp_read_image_metadata' ) ) {
				require_once ABSPATH . 'wp-admin/includes/image.php';
			}
			$meta    = wp_read_image_metadata( $bestand );
			$via     = mm_kleurprofiel_omrekenen( $bestand, $doel, $max );
			$omgezet = true;
			$meta    = 'GD' === $via && is_array( $meta ) ? array_merge( $meta, array( 'orientation' => 1 ) ) : null;
			// De statusregel gaat over de foto, niet over de verkleinde versies
			// die de browser er los achteraan stuurt.
			if ( ! mm_kleurprofiel_losse_versie() ) {
				mm_kleurprofiel_laatste( $via, microtime( true ) - $begin );
			}
		}
	} catch ( Throwable $e ) {
		$meta = null;
		mm_kleurprofiel_laatste( '', microtime( true ) - $begin, ( mm_kleurprofiel_losse_versie() ? 'verkleinde versie: ' : '' ) . $e->getMessage() );
	}

	mm_kleurprofiel_onthouden(
		$omgezet && '' !== $doel ? $doel : $bestand,
		array(
			'omgezet' => $omgezet,
			'meta'    => $meta,
		)
	);
	return $omgezet;
}

/**
 * De uitkomst van de laatste P3-foto, voor de statuskolom.
 */
function mm_kleurprofiel_laatste( $via, $duur, $fout = '' ) {
	update_option(
		MM_KLEURPROFIEL_OPTIE,
		array(
			'datum' => time(),
			'via'   => $via,
			'duur'  => round( $duur, 1 ),
			'fout'  => $fout,
		),
		false
	);
}

add_filter( 'rest_request_before_callbacks', 'mm_kleurprofiel_rest', 10, 3 );

/**
 * Vanaf WordPress 7.1 maakt de browser de verkleinde versies en stuurt ze een
 * voor een naar /wp/v2/media/<id>/sideload. Elke versie komt dan los langs
 * wp_handle_upload. De context 'sideload' zegt niet genoeg: die hebben ook
 * grote foto's van importers en koppelingen.
 *
 * @param mixed           $antwoord Gaat ongewijzigd door.
 * @param array           $route
 * @param WP_REST_Request $verzoek
 * @return mixed
 */
function mm_kleurprofiel_rest( $antwoord, $route, $verzoek ) {
	mm_kleurprofiel_losse_versie( 1 === preg_match( '#/media/\d+/sideload$#', $verzoek->get_route() ) );
	return $antwoord;
}

/**
 * Gaat dit verzoek over een losse versie bij een foto die er al is?
 *
 * @param bool|null $stand Meegegeven: bewaren.
 * @return bool
 */
function mm_kleurprofiel_losse_versie( $stand = null ) {
	static $los = false;
	if ( null !== $stand ) {
		$los = $stand;
	}
	return $los;
}

/**
 * De maat waar EWWW deze upload straks naar verkleint. Zelfde keuze als in
 * ewww_image_optimizer_resize_upload(): voor uploads buiten de
 * mediabibliotheek om kan in EWWW een andere grens staan.
 *
 * @param string $bestand
 * @return int[] Breedte en hoogte, 0 is geen grens.
 */
function mm_kleurprofiel_ewww_maat( $bestand ) {

	$geen = array( 0, 0 );
	// Losse versies uit de browser laat EWWW met rust.
	if ( mm_kleurprofiel_losse_versie()
		|| ! function_exists( 'ewww_image_optimizer_get_option' )
		|| ! has_filter( 'wp_handle_upload', 'ewww_image_optimizer_handle_upload' )
		|| function_exists( 'imsanity_get_max_width_height' )
		|| apply_filters( 'ewww_image_optimizer_defer_resizing', false )
		|| apply_filters( 'ewww_image_optimizer_crop_image', false ) ) {
		return $geen;
	}

	$max = array(
		ewww_image_optimizer_get_option( 'ewww_image_optimizer_maxmediawidth' ),
		ewww_image_optimizer_get_option( 'ewww_image_optimizer_maxmediaheight' ),
	);

	$vandaan = (string) wp_get_referer();
	// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Alleen kijken waar de upload vandaan komt; WordPress heeft de nonce dan al gecontroleerd.
	$media = ! empty( $_REQUEST['post_id'] ) || ( isset( $_REQUEST['action'] ) && 'upload-attachment' === $_REQUEST['action'] )
		|| strpos( $vandaan, 'media-new.php' )
		|| strpos( $vandaan, '/post.php' );
	if ( ! $media ) {
		$anders = array(
			ewww_image_optimizer_get_option( 'ewww_image_optimizer_maxotherwidth' ),
			ewww_image_optimizer_get_option( 'ewww_image_optimizer_maxotherheight' ),
		);
		$max    = $anders[0] || $anders[1] ? $anders : $max;
	}

	$max = apply_filters( 'ewww_image_optimizer_resize_dimensions', $max, $bestand );
	return is_array( $max ) && isset( $max[0], $max[1] ) ? array( max( 0, (int) $max[0] ), max( 0, (int) $max[1] ) ) : $geen;
}

add_filter( 'wp_handle_upload', 'mm_kleurprofiel_bij_upload', 5 );

/**
 * @param array $upload Met file, url en type.
 * @return array
 */
function mm_kleurprofiel_bij_upload( $upload ) {

	if ( empty( $upload['file'] ) || empty( $upload['type'] ) ) {
		return $upload;
	}

	if ( in_array( $upload['type'], array( 'image/jpeg', 'image/png', 'image/webp' ), true ) ) {
		mm_kleurprofiel_nieuw_bestand( $upload['file'], '', mm_kleurprofiel_ewww_maat( $upload['file'] ) );
		return $upload;
	}

	// HEIC is niet op zijn plek om te rekenen, want de meeste servers kunnen
	// het alleen lezen. WordPress maakt er toch een JPEG van; dat gebeurt nu
	// hier, met de goede kleuren.
	if ( mm_kleurprofiel_leest_heic( $upload['type'] ) ) {
		if ( ! mm_kleurprofiel_is_p3( mm_kleurprofiel_icc( $upload['file'] ) ) ) {
			return $upload;
		}
		$map  = dirname( $upload['file'] );
		$naam = mm_kleurprofiel_jpg_naam( $upload['file'] );
		if ( '' === $naam ) {
			mm_kleurprofiel_laatste( '', 0, 'geen vrije naam voor de JPEG' );
			return $upload;
		}
		if ( mm_kleurprofiel_nieuw_bestand( $upload['file'], $map . '/' . $naam, mm_kleurprofiel_ewww_maat( $upload['file'] ) ) ) {
			mm_kleurprofiel_weg( $upload['file'] );
			$upload['file'] = $map . '/' . $naam;
			$upload['url']  = dirname( $upload['url'] ) . '/' . $naam;
			$upload['type'] = 'image/jpeg';
		} else {
			// Alleen de lege reservering.
			mm_kleurprofiel_weg( $map . '/' . $naam );
		}
	}

	return $upload;
}

/**
 * Kiest de naam van de JPEG voor een HEIC-upload en legt hem meteen vast met
 * een leeg bestand. Zo kan een andere upload de naam tijdens het omrekenen niet
 * nemen, en wordt een bestaand bestand nooit overschreven.
 *
 * @param string $heic
 * @return string De bestandsnaam, of leeg als het niet lukt.
 */
function mm_kleurprofiel_jpg_naam( $heic ) {

	$map  = dirname( $heic );
	$stam = pathinfo( $heic, PATHINFO_FILENAME );

	for ( $i = 0; $i < 20; $i++ ) {
		// WordPress houdt foto.jpg bezet zolang foto.heic er staat, omdat het
		// van HEIC zelf JPEG maakt. Hier is dat juist deze foto. De controle op
		// andere bestanden en verkleinde versies blijft wel gelden.
		add_filter( 'image_editor_output_format', 'mm_kleurprofiel_zonder_heic', PHP_INT_MAX );
		$naam = wp_unique_filename( $map, $stam . ( $i ? '-' . $i : '' ) . '.jpg' );
		remove_filter( 'image_editor_output_format', 'mm_kleurprofiel_zonder_heic', PHP_INT_MAX );

		// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fopen -- 'x' maakt het bestand alleen als het nog niet bestaat, in één stap; WP_Filesystem kan dat niet.
		$greep = @fopen( $map . '/' . $naam, 'x' );
		if ( $greep ) {
			// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose -- Hoort bij de fopen hierboven.
			fclose( $greep );
			return $naam;
		}
	}
	return '';
}

function mm_kleurprofiel_zonder_heic( $soorten ) {
	return is_array( $soorten ) ? array_diff_key( $soorten, array_flip( array( 'image/heic', 'image/heif', 'image/heic-sequence', 'image/heif-sequence' ) ) ) : $soorten;
}

function mm_kleurprofiel_leest_heic( $type ) {
	return in_array( $type, array( 'image/heic', 'image/heif' ), true )
		&& extension_loaded( 'imagick' )
		&& class_exists( 'Imagick', false )
		&& (bool) Imagick::queryFormats( 'HEIC' );
}

add_action( 'add_attachment', 'mm_kleurprofiel_bij_bijlage', 5 );

/**
 * Zet de markering. Is het bestand niet langs wp_handle_upload gekomen, dan
 * hier alsnog nakijken; de verkleinde versies zijn er nu nog niet. Alleen bij
 * een vers bestand: een bijlage op een bestaand bestand (zoals een vertaling
 * van een mediabestand) heeft al verkleinde versies, en die horen bij de knop.
 *
 * @param int $id
 */
function mm_kleurprofiel_bij_bijlage( $id ) {

	$bestand = get_attached_file( $id );
	if ( ! $bestand || wp_is_stream( $bestand ) ) {
		return;
	}

	$stand = mm_kleurprofiel_onthouden( $bestand );
	if ( null === $stand ) {
		if ( ! in_array( get_post_mime_type( $id ), array( 'image/jpeg', 'image/png', 'image/webp' ), true )
			|| ! is_file( $bestand )
			|| filemtime( $bestand ) < time() - 10 * MINUTE_IN_SECONDS ) {
			return;
		}
		mm_kleurprofiel_nieuw_bestand( $bestand );
		$stand = mm_kleurprofiel_onthouden( $bestand );
	}

	if ( $stand['omgezet'] ) {
		update_post_meta( $id, MM_KLEURPROFIEL_META, 1 );
	}
}

add_filter( 'wp_read_image_metadata', 'mm_kleurprofiel_exif_terug', 10, 2 );

/**
 * De EXIF-gegevens van voor het omrekenen met GD. Die leest WordPress in
 * hetzelfde verzoek, voor de titel en voor de metadata van de bijlage.
 */
function mm_kleurprofiel_exif_terug( $meta, $bestand ) {
	$stand = mm_kleurprofiel_onthouden( $bestand );
	return $stand && $stand['meta'] ? $stand['meta'] : $meta;
}


/* -------------------------------------------------------------------------
 * Bestaande afbeeldingen
 *
 * De knop loopt alle bijlagen zonder markering langs, op volgorde van ID, in
 * losse aanvragen: hooguit acht seconden nakijken of één foto omzetten per
 * keer. Alle bestanden houden hun naam en maat, want pagina's, CSS en caches
 * verwijzen ernaar.
 *
 * Tijdens het omzetten staat _mm_p3_bezig op de bijlage. Kapt de server het af
 * nadat het origineel al is omgerekend, dan is aan het profiel niet meer te
 * zien dat er nog werk ligt; aan die meta wel.
 * ---------------------------------------------------------------------- */

/**
 * De volgende bijlagen zonder markering.
 *
 * @param int $vanaf  Alleen ID's hierboven.
 * @param int $aantal
 * @return int[]
 */
function mm_kleurprofiel_volgende( $vanaf, $aantal ) {
	global $wpdb;
	return array_map(
		'intval',
		$wpdb->get_col(
			$wpdb->prepare(
				"SELECT p.ID FROM {$wpdb->posts} p
				LEFT JOIN {$wpdb->postmeta} m ON m.post_id = p.ID AND m.meta_key = %s
				WHERE p.post_type = 'attachment' AND p.ID > %d AND m.meta_id IS NULL
				AND p.post_mime_type IN ( %s, %s, %s, %s, %s )
				ORDER BY p.ID LIMIT %d",
				MM_KLEURPROFIEL_META,
				$vanaf,
				'image/jpeg',
				'image/png',
				'image/webp',
				'image/heic',
				'image/heif',
				$aantal
			)
		)
	);
}

/**
 * Kijkt één bestaande bijlage na en zet hem zo nodig om.
 *
 * @param int $id
 * @return bool True als hij is omgezet, false als er niets te doen was.
 * @throws RuntimeException Als het omzetten niet lukt.
 */
function mm_kleurprofiel_bestaande( $id ) {

	// De lijst bevat geen gemarkeerde bijlagen, maar een tweede tabblad kan deze
	// intussen hebben omgezet. Nooit twee keer omrekenen, dus hier nog eens.
	wp_cache_delete( $id, 'post_meta' );
	if ( metadata_exists( 'post', $id, MM_KLEURPROFIEL_META ) ) {
		return false;
	}

	$vol       = get_attached_file( $id );
	$origineel = wp_get_original_image_path( $id );
	$origineel = $origineel && is_file( $origineel ) ? $origineel : $vol;
	if ( ! $vol || wp_is_stream( $vol ) || ! is_file( $vol ) ) {
		return false;
	}

	$bezig = (int) get_post_meta( $id, MM_KLEURPROFIEL_BEZIG, true );
	$p3    = mm_kleurprofiel_is_p3( mm_kleurprofiel_icc( $origineel ) );
	if ( ! $p3 && ! $bezig ) {
		return false;
	}
	if ( $bezig >= MM_KLEURPROFIEL_POGINGEN ) {
		mm_kleurprofiel_fout( 'na ' . MM_KLEURPROFIEL_POGINGEN . ' pogingen niet gelukt' );
	}
	// Bijgesneden of gedraaid in WordPress: opnieuw maken uit het origineel
	// zou die bewerking ongedaan maken.
	if ( get_post_meta( $id, '_wp_attachment_backup_sizes', true ) ) {
		throw new RuntimeException( 'bewerkt in WordPress, zelf opnieuw uploaden' );
	}

	$type = wp_get_image_mime( $origineel );
	$heic = in_array( $type, array( 'image/heic', 'image/heif' ), true );
	if ( $heic && ! mm_kleurprofiel_leest_heic( $type ) ) {
		throw new RuntimeException( 'de server kan geen HEIC lezen' );
	}

	update_post_meta( $id, MM_KLEURPROFIEL_BEZIG, $bezig + 1 );

	$bron = $origineel;
	try {
		if ( $heic ) {
			// Het HEIC-bestand zelf blijft zoals het is.
			$bron = mm_kleurprofiel_tijdelijk( dirname( $vol ) . '/x.jpg' );
			mm_kleurprofiel_omrekenen( $origineel, $bron );
		} elseif ( $p3 ) {
			mm_kleurprofiel_omrekenen( $origineel );
		}
		mm_kleurprofiel_versies( $id, $bron, $vol );
	} finally {
		if ( $heic ) {
			mm_kleurprofiel_weg( $bron );
		}
	}

	update_post_meta( $id, MM_KLEURPROFIEL_META, 1 );
	delete_post_meta( $id, MM_KLEURPROFIEL_BEZIG );
	return true;
}

/**
 * Maakt alle versies van een bijlage opnieuw uit de omgerekende bron: het
 * grote bestand, de verkleinde versies, de thumbs van Elementor en, via EWWW,
 * het webp.
 *
 * @param int    $id
 * @param string $bron Het omgerekende bestand.
 * @param string $vol  Het bestand van de bijlage, vaak -scaled.
 */
function mm_kleurprofiel_versies( $id, $bron, $vol ) {
	global $ewww_preempt_editor;

	if ( ! function_exists( 'wp_get_registered_image_subsizes' ) || ! function_exists( 'wp_read_image_metadata' ) ) {
		require_once ABSPATH . 'wp-admin/includes/image.php';
	}

	$meta = wp_get_attachment_metadata( $id );
	$meta = is_array( $meta ) ? $meta : array();

	// EWWW hangt in de editor en optimaliseert elk bestand meteen. Hier pas aan
	// het eind, anders gebeurt het dubbel en op de tijdelijke namen.
	$vorige              = $ewww_preempt_editor;
	$ewww_preempt_editor = true;
	add_filter( 'image_editor_output_format', '__return_empty_array', PHP_INT_MAX );

	$thumbs = array();
	try {
		if ( $bron !== $vol ) {
			$maat = wp_getimagesize( $vol );
			if ( ! $maat ) {
				throw new RuntimeException( 'het grote bestand is niet te lezen' );
			}
			mm_kleurprofiel_versie( $bron, $vol, $maat[0], $maat[1], true );
		}
		mm_kleurprofiel_webp_weg( $vol );
		$maat = wp_getimagesize( $vol );
		if ( $maat ) {
			// Met GD kan een groot bestand kleiner zijn geworden.
			$meta['width']  = $maat[0];
			$meta['height'] = $maat[1];
		}
		$meta['filesize'] = wp_filesize( $vol );

		$bekend = wp_get_registered_image_subsizes();
		$gedaan = array();
		foreach ( ! empty( $meta['sizes'] ) ? $meta['sizes'] : array() as $naam => $versie ) {
			$pad = dirname( $vol ) . '/' . wp_basename( $versie['file'] );
			if ( ! isset( $gedaan[ $pad ] ) && is_file( $pad ) ) {
				$uitsnede = ! empty( $bekend[ $naam ]['crop'] ) ? $bekend[ $naam ]['crop'] : true;
				$gedaan[ $pad ] = mm_kleurprofiel_versie( $bron, $pad, (int) $versie['width'], (int) $versie['height'], $uitsnede );
				mm_kleurprofiel_webp_weg( $pad );
			}
			if ( isset( $gedaan[ $pad ] ) ) {
				$meta['sizes'][ $naam ]['width']    = $gedaan[ $pad ][0];
				$meta['sizes'][ $naam ]['height']   = $gedaan[ $pad ][1];
				$meta['sizes'][ $naam ]['filesize'] = wp_filesize( $pad );
			}
		}

		// Elementor snijdt een eigen maat altijd uit het midden van het grote
		// bestand.
		foreach ( mm_kleurprofiel_thumbs( $vol ) as $pad ) {
			$maat = wp_getimagesize( $pad );
			if ( $maat ) {
				mm_kleurprofiel_versie( $vol, $pad, $maat[0], $maat[1], true );
				mm_kleurprofiel_webp_weg( $pad );
				$thumbs[] = $pad;
			}
		}
	} finally {
		remove_filter( 'image_editor_output_format', '__return_empty_array', PHP_INT_MAX );
		$ewww_preempt_editor = $vorige;
	}

	wp_update_attachment_metadata( $id, $meta );

	if ( function_exists( 'ewww_image_optimizer_get_option' ) && ! ewww_image_optimizer_get_option( 'ewww_image_optimizer_noauto' ) ) {
		if ( function_exists( 'ewww_image_optimizer_resize_from_meta_data' ) ) {
			$na = ewww_image_optimizer_resize_from_meta_data( $meta, $id );
			if ( is_array( $na ) && $na ) {
				wp_update_attachment_metadata( $id, $na );
			}
		}
		if ( function_exists( 'ewww_image_optimizer' ) ) {
			foreach ( $thumbs as $pad ) {
				ewww_image_optimizer( $pad );
			}
		}
	}
}

/**
 * Maakt één versie opnieuw, op dezelfde plek en in dezelfde maat. Is de bron
 * kleiner, omdat GD het origineel net heeft verkleind, dan wordt de versie zo
 * groot als de bron toelaat, in dezelfde verhouding.
 *
 * @param string     $bron
 * @param string     $doel     Bestaand bestand dat vervangen wordt.
 * @param int        $breed
 * @param int        $hoog
 * @param bool|array $uitsnede True: uit het midden, array: de plek van de uitsnede.
 * @return int[] De breedte en hoogte die het zijn geworden.
 */
function mm_kleurprofiel_versie( $bron, $doel, $breed, $hoog, $uitsnede ) {

	$type   = wp_get_image_mime( $doel );
	$editor = wp_get_image_editor( $bron );
	if ( is_wp_error( $editor ) ) {
		mm_kleurprofiel_fout( $editor->get_error_message() );
	}
	$editor->maybe_exif_rotate();

	$nu    = $editor->get_size();
	$krimp = min( 1, $nu['width'] / $breed, $nu['height'] / $hoog );
	$breed = max( 1, (int) round( $breed * $krimp ) );
	$hoog  = max( 1, (int) round( $hoog * $krimp ) );
	if ( (int) $nu['width'] !== $breed || (int) $nu['height'] !== $hoog ) {
		$gelukt = $editor->resize( $breed, $hoog, $uitsnede );
		if ( is_wp_error( $gelukt ) ) {
			mm_kleurprofiel_fout( wp_basename( $doel ) . ': ' . $gelukt->get_error_message() );
		}
	}

	$tijdelijk = mm_kleurprofiel_tijdelijk( $doel );
	try {
		$klaar = $editor->save( $tijdelijk, $type ? $type : null );
		if ( is_wp_error( $klaar ) ) {
			mm_kleurprofiel_fout( $klaar->get_error_message() );
		}
		$tijdelijk = $klaar['path'];
		mm_kleurprofiel_op_zijn_plek( $tijdelijk, $doel );
	} finally {
		mm_kleurprofiel_weg( $tijdelijk );
	}
	return array( $breed, $hoog );
}

/**
 * De thumbs van Elementor bij een bestand: de naam, een streepje en een code
 * van tientallen tekens. Een andere foto waarvan de naam alleen zo begint
 * (foto.jpg en foto-2.jpg) valt er door die lange code buiten.
 *
 * @param string $vol
 * @return string[]
 */
function mm_kleurprofiel_thumbs( $vol ) {
	$uploads = wp_upload_dir( null, false );
	$map     = $uploads['basedir'] . '/elementor/thumbs';
	$inhoud  = is_dir( $map ) ? scandir( $map ) : array();
	$deel    = pathinfo( $vol );
	$patroon = '/^' . preg_quote( $deel['filename'], '/' ) . '-[a-z0-9]{30,}\.' . preg_quote( isset( $deel['extension'] ) ? $deel['extension'] : '', '/' ) . '$/i';
	$thumbs  = array();
	foreach ( preg_grep( $patroon, $inhoud ? $inhoud : array() ) as $naam ) {
		$thumbs[] = $map . '/' . $naam;
	}
	return $thumbs;
}

/**
 * Haalt het webp bij een bestand weg. EWWW maakt het anders niet opnieuw, en
 * bezoekers bleven dan de fletse versie zien.
 */
function mm_kleurprofiel_webp_weg( $pad ) {
	$paden = array( $pad . '.webp' );
	if ( function_exists( 'ewww_image_optimizer_get_webp_path' ) ) {
		$paden[] = (string) ewww_image_optimizer_get_webp_path( $pad );
	}
	foreach ( array_unique( $paden ) as $webp ) {
		if ( $webp !== $pad ) {
			mm_kleurprofiel_weg( $webp );
		}
	}
}

add_action( 'wp_ajax_mm_kleurprofiel_batch', 'mm_kleurprofiel_batch' );

/**
 * Eén batch voor de knop: geeft terug tot welk ID er is gekeken.
 */
function mm_kleurprofiel_batch() {

	if ( ! current_user_can( 'manage_options' ) ) {
		wp_send_json_error( 'Geen toegang.', 403 );
	}
	check_ajax_referer( 'mm_kleurprofiel_batch' );

	$vanaf  = isset( $_POST['vanaf'] ) ? absint( $_POST['vanaf'] ) : 0;
	$einde  = microtime( true ) + MM_KLEURPROFIEL_BUDGET;
	$stand  = array(
		'vanaf'   => $vanaf,
		'bekeken' => 0,
		'omgezet' => 0,
		'fouten'  => array(),
		'klaar'   => false,
	);
	$lijst  = mm_kleurprofiel_volgende( $vanaf, 100 );

	foreach ( $lijst as $id ) {
		$gewerkt = false;
		try {
			$gewerkt = mm_kleurprofiel_bestaande( $id );
			if ( $gewerkt ) {
				$stand['omgezet']++;
			}
		} catch ( Throwable $e ) {
			$stand['fouten'][] = '#' . $id . ' ' . get_the_title( $id ) . ': ' . $e->getMessage();
		}
		$stand['bekeken']++;
		$stand['vanaf'] = $id;
		if ( $gewerkt || microtime( true ) >= $einde ) {
			break;
		}
	}

	$stand['klaar'] = ! $lijst;
	wp_send_json_success( $stand );
}


/* -------------------------------------------------------------------------
 * Instellingenscherm
 * ---------------------------------------------------------------------- */

/**
 * Korte regel voor de statuskolom.
 */
function mm_kleurprofiel_status_regel() {
	$laatste = get_option( MM_KLEURPROFIEL_OPTIE, array() );
	if ( ! is_array( $laatste ) || empty( $laatste['datum'] ) ) {
		return 'Nog geen P3-foto geüpload';
	}
	$datum = wp_date( 'j M', $laatste['datum'] );
	if ( $laatste['fout'] ) {
		return '<span style="color:#b32d2e;">' . esc_html( 'P3-foto van ' . $datum . ' niet omgerekend: ' . $laatste['fout'] ) . '</span>';
	}
	return esc_html( 'Laatste P3-foto ' . $datum . ', via ' . $laatste['via'] . ' in ' . number_format_i18n( $laatste['duur'], 1 ) . ' s' );
}

/**
 * De knop onder de tabel, buiten het formulier van de schakelaars.
 */
function mm_kleurprofiel_overzicht() {
	?>
	<h2 id="mm-kleurprofiel" style="margin-top:32px;">Kleurprofiel: bestaande afbeeldingen</h2>
	<p style="max-width:900px;">Kijkt alle afbeeldingen na die nog niet zijn omgezet. Heeft het originele bestand nog een Display P3-profiel, dan worden het origineel, de verkleinde versies, het webp van EWWW en de uitsneden van Elementor opnieuw gemaakt met de goede kleuren, onder dezelfde bestandsnaam. Is het profiel al weg, dan is niet meer te zien dat het een P3-foto was en blijft de afbeelding zoals hij is.</p>
	<p style="max-width:900px;"><strong>Maak eerst een back-up.</strong> De originelen worden overschreven<?php echo extension_loaded( 'imagick' ) ? '' : ', en zonder Imagick ook verkleind naar de maximale maat van WordPress (standaard 2560 pixels)'; ?>. Houd deze pagina open tot het klaar is.</p>
	<p><button type="button" class="button" id="mm-kleurprofiel-knop" data-nonce="<?php echo esc_attr( wp_create_nonce( 'mm_kleurprofiel_batch' ) ); ?>">Bestaande afbeeldingen omzetten</button> <span id="mm-kleurprofiel-stand" role="status"></span></p>
	<ul id="mm-kleurprofiel-fouten" style="color:#b32d2e;"></ul>
	<script>
	(function () {
		var knop = document.getElementById('mm-kleurprofiel-knop');
		var stand = document.getElementById('mm-kleurprofiel-stand');
		var fouten = document.getElementById('mm-kleurprofiel-fouten');
		var bekeken, omgezet;

		function stop(tekst) {
			stand.textContent = tekst + ' ' + bekeken + ' bekeken, ' + omgezet + ' omgezet.';
			knop.disabled = false;
		}

		function batch(vanaf) {
			var data = new FormData();
			data.append('action', 'mm_kleurprofiel_batch');
			data.append('_ajax_nonce', knop.dataset.nonce);
			data.append('vanaf', vanaf);
			fetch(window.ajaxurl, { method: 'POST', credentials: 'same-origin', body: data }).then(function (antwoord) {
				return antwoord.json();
			}).then(function (json) {
				if (!json || !json.success) {
					throw new Error();
				}
				bekeken += json.data.bekeken;
				omgezet += json.data.omgezet;
				json.data.fouten.forEach(function (fout) {
					var regel = document.createElement('li');
					regel.textContent = fout;
					fouten.appendChild(regel);
				});
				if (json.data.klaar) {
					stop('Klaar.');
					return;
				}
				stand.textContent = 'Bezig: ' + bekeken + ' bekeken, ' + omgezet + ' omgezet.';
				batch(json.data.vanaf);
			}).catch(function () {
				stop('Gestopt: de server gaf geen goed antwoord. Klik nog een keer om verder te gaan.');
			});
		}

		knop.addEventListener('click', function () {
			if (!window.confirm('De originele bestanden worden overschreven. Is er een back-up?')) {
				return;
			}
			bekeken = 0;
			omgezet = 0;
			fouten.textContent = '';
			knop.disabled = true;
			stand.textContent = 'Bezig.';
			batch(0);
		});
	}());
	</script>
	<?php
}

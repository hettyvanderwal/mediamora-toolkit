<?php
/**
 * Mediamora Toolkit, testgevallen voor Elementor-templates: CSS vooraan
 * (1.38.0): het vinden van de template-ID's in de Elementor-data.
 *
 * Draait los van WordPress, alleen vanaf de opdrachtregel:
 *   php tests/template-css.php
 * Geeft exitcode 1 als er een geval misgaat.
 */

if ( 'cli' !== PHP_SAPI ) {
	exit;
}

define( 'ABSPATH', __DIR__ . '/' );
define( 'DAY_IN_SECONDS', 86400 );
define( 'MINUTE_IN_SECONDS', 60 );

function add_action() {}
function add_filter() {}

require dirname( __DIR__ ) . '/modules/template-css.php';

$fouten = 0;
$aantal = 0;

function controleer( $naam, $kreeg, $verwacht ) {
	global $fouten, $aantal;
	++$aantal;
	if ( $kreeg !== $verwacht ) {
		++$fouten;
		echo "FOUT: $naam\n  verwacht: " . var_export( $verwacht, true ) . "\n  kreeg:    " . var_export( $kreeg, true ) . "\n";
	}
}

function widget( $type, $settings ) {
	return array(
		'id'         => substr( md5( wp_json( $settings ) . $type ), 0, 7 ),
		'elType'     => 'widget',
		'widgetType' => $type,
		'settings'   => $settings,
		'elements'   => array(),
	);
}

function wp_json( $waarde ) {
	return (string) json_encode( $waarde );
}

function container( $kinderen ) {
	return array(
		'id'       => 'c' . count( $kinderen ),
		'elType'   => 'container',
		'settings' => array(),
		'elements' => $kinderen,
	);
}

function sc( $tekst ) {
	return widget( 'shortcode', array( 'shortcode' => $tekst ) );
}

function tpl( $id ) {
	return widget( 'template', array( 'template_id' => $id ) );
}


/* -------------------------------------------------------------------------
 * Shortcodevarianten
 * ---------------------------------------------------------------------- */

controleer( 'dubbele aanhalingstekens', mm_template_css_ids_in_shortcode( '[elementor-template id="123"]' ), array( 123 ) );
controleer( 'enkele aanhalingstekens', mm_template_css_ids_in_shortcode( "[elementor-template id='45']" ), array( 45 ) );
controleer( 'zonder aanhalingstekens', mm_template_css_ids_in_shortcode( '[elementor-template id=678]' ), array( 678 ) );
controleer( 'spaties rond =', mm_template_css_ids_in_shortcode( '[elementor-template id = "9"]' ), array( 9 ) );
controleer( 'hoofdletters', mm_template_css_ids_in_shortcode( '[Elementor-Template ID="10"]' ), array( 10 ) );
controleer( 'ander attribuut ervoor', mm_template_css_ids_in_shortcode( '[elementor-template css="false" id="11"]' ), array( 11 ) );
controleer( 'ander attribuut erna', mm_template_css_ids_in_shortcode( '[elementor-template id="12" css="true"]' ), array( 12 ) );
controleer( 'zonder aanhalingstekens met attribuut erna', mm_template_css_ids_in_shortcode( '[elementor-template id=13 css="false"]' ), array( 13 ) );
controleer( 'zelfsluitend', mm_template_css_ids_in_shortcode( '[elementor-template id="14" /]' ), array( 14 ) );
controleer( 'zelfsluitend zonder spatie', mm_template_css_ids_in_shortcode( '[elementor-template id=15/]' ), array( 15 ) );
controleer( 'entiteiten als aanhalingstekens', mm_template_css_ids_in_shortcode( '[elementor-template id=&quot;16&quot;]' ), array( 16 ) );
controleer( 'twee in één widget, dubbel weg', mm_template_css_ids_in_shortcode( 'a [elementor-template id="17"] b [elementor-template id=\'18\'] [elementor-template id="17"]' ), array( 17, 18 ) );
controleer( 'tekst eromheen', mm_template_css_ids_in_shortcode( "<p>Onze voordelen</p>\n[elementor-template id=\"19\"]\n" ), array( 19 ) );

controleer( 'ontsnapte shortcode telt niet', mm_template_css_ids_in_shortcode( '[[elementor-template id="20"]]' ), array() );
controleer( 'andere shortcode', mm_template_css_ids_in_shortcode( '[elementor-templates id="21"]' ), array() );
controleer( 'shortcode met streepje erachter', mm_template_css_ids_in_shortcode( '[elementor-template-x id="22"]' ), array() );
controleer( 'data-id is geen id', mm_template_css_ids_in_shortcode( '[elementor-template data-id="23"]' ), array() );
controleer( 'geen id', mm_template_css_ids_in_shortcode( '[elementor-template]' ), array() );
controleer( 'id 0', mm_template_css_ids_in_shortcode( '[elementor-template id="0"]' ), array() );
controleer( 'id geen getal', mm_template_css_ids_in_shortcode( '[elementor-template id="abc"]' ), array() );
controleer( 'id met letters erachter', mm_template_css_ids_in_shortcode( '[elementor-template id=24abc]' ), array() );
controleer( 'geen string', mm_template_css_ids_in_shortcode( array( '[elementor-template id="25"]' ) ), array() );
controleer( 'lege string', mm_template_css_ids_in_shortcode( '' ), array() );
controleer( 'andere shortcode van Elementor', mm_template_css_ids_in_shortcode( '[elementor-tag id="26"]' ), array() );


/* -------------------------------------------------------------------------
 * In de elementboom
 * ---------------------------------------------------------------------- */

controleer(
	'widget Shortcode diep in de boom',
	mm_template_css_ids_in_data( array( container( array( container( array( sc( '[elementor-template id="100"]' ) ) ) ) ) ) ),
	array( 100 )
);

controleer( 'widget Template met string', mm_template_css_ids_in_data( array( container( array( tpl( '200' ) ) ) ) ), array( 200 ) );
controleer( 'widget Template met int', mm_template_css_ids_in_data( array( container( array( tpl( 201 ) ) ) ) ), array( 201 ) );
controleer( 'widget Template leeg', mm_template_css_ids_in_data( array( container( array( tpl( '' ) ) ) ) ), array() );
controleer( 'widget Template geen getal', mm_template_css_ids_in_data( array( container( array( tpl( 'abc' ) ) ) ) ), array() );
controleer( 'widget Template negatief', mm_template_css_ids_in_data( array( container( array( tpl( '-5' ) ) ) ) ), array() );
controleer( 'widget Template array', mm_template_css_ids_in_data( array( container( array( tpl( array( 5 ) ) ) ) ) ), array() );

controleer(
	'volgorde van de boom, zonder dubbele',
	mm_template_css_ids_in_data(
		array(
			container( array( sc( '[elementor-template id="300"]' ), tpl( '301' ) ) ),
			container( array( tpl( '300' ), sc( '[elementor-template id="302"]' ) ) ),
		)
	),
	array( 300, 301, 302 )
);

controleer(
	'andere widgets met shortcode tellen niet',
	mm_template_css_ids_in_data(
		array(
			container(
				array(
					widget( 'text-editor', array( 'editor' => '[elementor-template id="400"]' ) ),
					widget( 'heading', array( 'title' => '[elementor-template id="401"]' ) ),
				)
			),
		)
	),
	array()
);

controleer( 'shortcode-widget zonder setting', mm_template_css_ids_in_data( array( widget( 'shortcode', array() ) ) ), array() );
controleer( 'geen array', mm_template_css_ids_in_data( 'kapot' ), array() );
controleer( 'lege data', mm_template_css_ids_in_data( array() ), array() );
controleer( 'rommel in de lijst', mm_template_css_ids_in_data( array( 'x', 5, null, array( 'elType' => 'widget' ) ) ), array() );

// Zoals het echt uit de database komt: JSON met escaped aanhalingstekens.
$json = json_encode( array( container( array( sc( '[elementor-template id="500"]' ) ) ) ) );
controleer( 'uit JSON', mm_template_css_ids_in_data( json_decode( (string) $json, true ) ), array( 500 ) );


/* -------------------------------------------------------------------------
 * Verzamelen over documenten, genest en lussen
 *
 * Documenten: 10 (pagina), 50 (header), 60 (footer). Templates 1xx, alle
 * gepubliceerd behalve 199.
 * ---------------------------------------------------------------------- */

$boom = array(
	10  => array( container( array( sc( '[elementor-template id="101"]' ), tpl( '102' ) ) ) ),
	50  => array( container( array( tpl( '103' ) ) ) ),
	60  => array(),
	101 => array( container( array( sc( "[elementor-template id='111']" ) ) ) ), // genest
	102 => array(),
	103 => array( container( array( tpl( '101' ) ) ) ), // al gezien via de pagina
	111 => array( container( array( tpl( '121' ) ) ) ), // twee niveaus dieper: niet meer
	121 => array(),
	199 => array( container( array( tpl( '131' ) ) ) ),
	131 => array(),
);

$data_van = function ( $id ) use ( &$boom ) {
	return isset( $boom[ $id ] ) ? $boom[ $id ] : array();
};

$is_template = function ( $id ) {
	return $id >= 100 && 199 !== $id;
};

$r = mm_template_css_verzamel( array( 10, 50, 60 ), $data_van, $is_template );
controleer( 'pagina, header, één niveau dieper', $r['ids'], array( 101, 102, 103, 111 ) );
controleer( 'verwijzingen geteld', $r['verwijzingen'], 4 );

$r = mm_template_css_verzamel( array( 10, 50, 60 ), $data_van, $is_template, 3 );
controleer( 'met diepte 3 ook het derde niveau', $r['ids'], array( 101, 102, 103, 111, 121 ) );

$r = mm_template_css_verzamel( array( 10 ), $data_van, $is_template, 1 );
controleer( 'met diepte 1 alleen de documenten zelf', $r['ids'], array( 101, 102 ) );

// Niet-gepubliceerd template: telt niet en wordt ook niet doorzocht.
$boom[10] = array( container( array( tpl( '199' ) ) ) );
$r        = mm_template_css_verzamel( array( 10 ), $data_van, $is_template );
controleer( 'niet gepubliceerd telt niet', $r['ids'], array() );
controleer( 'niet gepubliceerd wel als verwijzing', $r['verwijzingen'], 1 );

// Lus: 201 bevat 202, 202 bevat 201 en de pagina zelf.
$boom[10]  = array( container( array( tpl( '201' ) ) ) );
$boom[201] = array( container( array( tpl( '202' ) ) ) );
$boom[202] = array( container( array( tpl( '201' ), sc( '[elementor-template id="10"]' ), tpl( '202' ) ) ) );
$r         = mm_template_css_verzamel( array( 10 ), $data_van, $is_template, 10 );
controleer( 'lus tussen twee templates', $r['ids'], array( 201, 202 ) );

// Template dat zichzelf bevat.
$boom[10]  = array( container( array( tpl( '203' ) ) ) );
$boom[203] = array( container( array( tpl( '203' ) ) ) );
$r         = mm_template_css_verzamel( array( 10 ), $data_van, $is_template, 10 );
controleer( 'template in zichzelf', $r['ids'], array( 203 ) );

// Een document dat naar een ander document verwijst (header in de pagina).
$boom[10] = array( container( array( tpl( '50' ), tpl( '102' ) ) ) );
$r        = mm_template_css_verzamel( array( 10, 50 ), $data_van, function () {
	return true;
} );
controleer( 'documenten zelf tellen nooit', $r['ids'], array( 102, 103, 101 ) );

// Geen data.
$r = mm_template_css_verzamel( array( 60 ), $data_van, $is_template );
controleer( 'document zonder templates', $r, array( 'ids' => array(), 'verwijzingen' => 0 ) );

$r = mm_template_css_verzamel( array(), $data_van, $is_template );
controleer( 'geen documenten', $r, array( 'ids' => array(), 'verwijzingen' => 0 ) );


echo $fouten ? "$fouten van $aantal gevallen fout\n" : "Alle $aantal gevallen goed\n";
exit( $fouten ? 1 : 0 );

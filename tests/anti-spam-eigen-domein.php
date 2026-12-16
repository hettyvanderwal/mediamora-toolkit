<?php
/**
 * Mediamora Toolkit, testgevallen voor de check op de eigen domeinnaam in de
 * anti-spam (1.39.0): de letterlijke domeinnaam en de geschreven variant uit
 * sjablonen als "Hi {Domein} {Extensie} team".
 *
 * Draait los van WordPress, alleen vanaf de opdrachtregel:
 *   php tests/anti-spam-eigen-domein.php
 * Geeft exitcode 1 als er een geval misgaat.
 */

if ( 'cli' !== PHP_SAPI ) {
	exit;
}

define( 'ABSPATH', __DIR__ . '/' );

// Het modulebestand roept bij het laden alleen add_action en add_filter aan.
function add_action() {}
function add_filter() {}

$GLOBALS['home'] = 'https://www.voorbeeld.nl';
$fout_vooraf     = array();

function home_url() {
	return $GLOBALS['home'];
}
function wp_parse_url( $url, $deel ) {
	return parse_url( $url, $deel );
}

require dirname( __DIR__ ) . '/modules/anti-spam.php';

// Per home: teksten die geweigerd moeten worden (true) en die door moeten (false).
$gevallen = array(
	'https://www.voorbeeld.nl'      => array(
		array( 'Hi Voorbeeld Nl team,', true ),
		array( 'I just visited Voorbeeld Nl.', true ),
		array( 'HI VOORBEELD NL TEAM', true ),
		array( 'Ik zag net voorbeeld.nl en dacht', true ),
		array( "Hi Voorbeeld\tNl team", true ),
		array( 'Hi Voorbeeld Nl, quick question', true ),
		array( 'Ik heb een vraag over voorbeeld nl', false ),
		array( 'Ik vond Voorbeeld via Google, nl. via een advertentie', false ),
		array( 'Voorbeeldnl', false ),
		array( 'Voorbeeld', false ),
		array( 'Ik vond Voorbeeld fijn', false ),
		array( 'Hetvoorbeeld Nl', false ),
		array( 'Voorbeeld Nlx', false ),
		array( 'Voorbeeld nL', false ),
		array( "Voorbeeld\nNl", false ),
	),
	'https://www.zonnekracht.nu'    => array(
		array( 'Hi Zonnekracht Nu team', true ),
		array( 'Ik wil bij Zonnekracht nu graag boeken', false ),
		array( 'zonnekracht nu', false ),
	),
	'https://www.mijn-praktijk.nl'  => array(
		array( 'Hi Mijn-praktijk Nl team', true ),
		array( 'Hi Mijn Praktijk Nl team', true ),
		array( 'mijn praktijk nl', false ),
		array( 'Mijn Praktijk is fijn', false ),
	),
	'https://www.voorbeeld.co.uk'   => array(
		array( 'Hi Voorbeeld Co Uk team', true ),
		array( 'Hi VOORBEELD CO UK team', true ),
		array( 'Hi Voorbeeld co uk team', false ),
		array( 'Hi Voorbeeld Co team', false ),
	),
	'https://voorbeeld.nl'          => array(
		array( 'Hi Voorbeeld Nl team,', true ),
	),
	'http://127.0.0.1'              => array(
		array( 'Bel 127 0 0 1', false ),
	),
);

// Zonder naam en extensie, of bij een IP-adres, geen tweede controle.
foreach ( array( 'localhost', '127.0.0.1', '::1', '.nl', 'voorbeeld.' ) as $host ) {
	if ( '' !== mediamora_own_domain_written_pattern( $host ) ) {
		$fout_vooraf[] = $host;
	}
}

$fout   = 0;
$totaal = 5;
foreach ( $fout_vooraf as $host ) {
	$fout++;
	printf( "FOUT  patroon voor \"%s\" is niet leeg\n", $host );
}
foreach ( $gevallen as $home => $teksten ) {
	$GLOBALS['home'] = $home;
	foreach ( $teksten as $geval ) {
		list( $tekst, $verwacht ) = $geval;
		$totaal++;
		$uitkomst = mediamora_mentions_own_domain( $tekst );
		if ( $uitkomst !== $verwacht ) {
			$fout++;
			printf( "FOUT  %s: \"%s\": %s, verwacht %s\n", $home, $tekst, var_export( $uitkomst, true ), var_export( $verwacht, true ) );
		}
	}
}

printf( "%d van %d gevallen goed\n", $totaal - $fout, $totaal );
exit( $fout ? 1 : 0 );

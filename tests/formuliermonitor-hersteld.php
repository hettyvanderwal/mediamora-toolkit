<?php
/**
 * Mediamora Toolkit, testgevallen voor de Formuliermonitor: de melding
 * "hersteld", het tijdstip van de laatste geslaagde mail, het verschil
 * tussen een geweigerd bericht en een storing, het formulier in de melding
 * en de status voor de sync met MainWP.
 *
 * Draait los van WordPress, alleen vanaf de opdrachtregel:
 *   php tests/formuliermonitor-hersteld.php
 * Geeft exitcode 1 als er een geval misgaat.
 *
 * De module verstuurt zijn meldingen met de kale mail() van PHP. Die is
 * niet te vervangen, dus draait dit bestand zichzelf nog een keer in een
 * eigen proces met een sendmail_path dat naar ditzelfde bestand wijst
 * (deel "vang"). Elke melding komt zo als bestand in een tijdelijke map,
 * met onderwerp en koppen zoals mail() ze doorgeeft.
 */

if ( 'cli' !== PHP_SAPI ) {
	exit;
}

$deel = $argv[1] ?? 'start';

// Vangt één mail van mail() op. Bestaat het bestand "faal" in de map, dan
// mislukt de mail, zoals bij een hosting waar mail() niet werkt.
if ( 'vang' === $deel ) {
	$map = $argv[2];
	if ( file_exists( $map . '/faal' ) ) {
		exit( 1 );
	}
	$nummer = count( glob( $map . '/mail-*.txt' ) ) + 1;
	file_put_contents( sprintf( '%s/mail-%03d.txt', $map, $nummer ), file_get_contents( 'php://stdin' ) );
	exit( 0 );
}

if ( 'start' === $deel ) {
	$map = sys_get_temp_dir() . '/mm-monitor-test-' . getmypid();
	@mkdir( $map, 0777, true );

	$vanger = escapeshellarg( PHP_BINARY ) . ' ' . escapeshellarg( __FILE__ ) . ' vang ' . escapeshellarg( $map );
	passthru(
		escapeshellarg( PHP_BINARY ) . ' -d ' . escapeshellarg( 'sendmail_path=' . $vanger )
			. ' ' . escapeshellarg( __FILE__ ) . ' binnen ' . escapeshellarg( $map ),
		$code
	);

	array_map( 'unlink', glob( $map . '/*' ) );
	@rmdir( $map );
	exit( $code );
}

/* -------------------------------------------------------------------------
 * Deel "binnen": de module met nagebootste WordPress-functies
 * ---------------------------------------------------------------------- */

$GLOBALS['map'] = $argv[2];

date_default_timezone_set( 'Europe/Amsterdam' );

define( 'ABSPATH', __DIR__ . '/' );
define( 'MM_MONITOR_ONTVANGER', 'hetty@mediamora.nl' );
define( 'MM_TOOLKIT_VERSIE', '1.33.0' );
define( 'MAINWP_CHILD_FILE', __FILE__ );

$GLOBALS['hooks']     = array();
$GLOBALS['opties']    = array();
$GLOBALS['schrijven'] = array(); // optienaam => aantal keer weggeschreven
$GLOBALS['gewist']    = array(); // namen van weggehaalde opties
$GLOBALS['post']      = null;    // de pagina van het formulier

function add_action( $hook, $callback, $prioriteit = 10, $args = 1 ) {
	$GLOBALS['hooks'][ $hook ][] = $callback;
}
function add_filter( $hook, $callback, $prioriteit = 10, $args = 1 ) {
	add_action( $hook, $callback, $prioriteit, $args );
}
function apply_filters( $hook, $waarde, ...$rest ) {
	foreach ( $GLOBALS['hooks'][ $hook ] ?? array() as $callback ) {
		$waarde = $callback( $waarde, ...$rest );
	}
	return $waarde;
}
function do_action( $hook, ...$args ) {
	foreach ( $GLOBALS['hooks'][ $hook ] ?? array() as $callback ) {
		$callback( ...$args );
	}
}
function get_option( $naam, $standaard = false ) {
	return array_key_exists( $naam, $GLOBALS['opties'] ) ? $GLOBALS['opties'][ $naam ] : $standaard;
}
function update_option( $naam, $waarde, $autoload = null ) {
	$GLOBALS['opties'][ $naam ] = $waarde;
	$GLOBALS['schrijven'][ $naam ] = ( $GLOBALS['schrijven'][ $naam ] ?? 0 ) + 1;
	return true;
}
function delete_option( $naam ) {
	if ( ! array_key_exists( $naam, $GLOBALS['opties'] ) ) {
		return false;
	}
	unset( $GLOBALS['opties'][ $naam ] );
	$GLOBALS['gewist'][] = $naam;
	return true;
}
function current_time( $formaat ) {
	return date( $formaat );
}
function wp_date( $formaat, $tijd ) {
	return date( $formaat, $tijd );
}
function wp_timezone() {
	return new DateTimeZone( 'Europe/Amsterdam' );
}
function wp_timezone_string() {
	return 'Europe/Amsterdam';
}
function home_url() {
	return 'https://www.voorbeeld.nl';
}
function wp_parse_url( $url, $deel = -1 ) {
	return parse_url( $url, $deel );
}
function is_wp_error( $ding ) {
	return $ding instanceof WP_Error;
}

function wp_strip_all_tags( $tekst ) {
	return trim( strip_tags( $tekst ) );
}
function wp_check_invalid_utf8( $tekst, $strip = false ) {
	if ( 1 === preg_match( '//u', $tekst ) ) {
		return $tekst;
	}
	return $strip ? (string) iconv( 'UTF-8', 'UTF-8//IGNORE', $tekst ) : '';
}
function admin_url( $pad = '' ) {
	return 'https://www.voorbeeld.nl/wp-admin/' . $pad;
}
function get_post() {
	return $GLOBALS['post'];
}

class WP_Post {
	public $post_title;
	public function __construct( $titel ) {
		$this->post_title = $titel;
	}
}

class WP_Error {
	private $code;
	private $melding;
	private $gegevens;
	public function __construct( $code, $melding, $gegevens = '' ) {
		$this->code     = $code;
		$this->melding  = $melding;
		$this->gegevens = $gegevens;
	}
	public function get_error_code() {
		return $this->code;
	}
	public function get_error_message() {
		return $this->melding;
	}
	public function get_error_data() {
		return $this->gegevens;
	}
}

// Uit mediamora-toolkit.php, voor includes/mainwp.php.
$GLOBALS['monitor_laden'] = true;
function mm_toolkit_status() {
	return array(
		'formuliermonitor' => array( 'laden' => $GLOBALS['monitor_laden'] ),
		'anti_spam'        => array( 'laden' => false ),
	);
}
// Voor de formuliertest, die met de module meelaadt (zie tests/formuliertest.php).
function wp_next_scheduled() {
	return false;
}
function wp_unschedule_hook() {
	return 0;
}
function mm_toolkit_huidige_versie() {
	return '1.33.0';
}
function mm_toolkit_onderhoudsklant() {
	return $GLOBALS['monitor_laden'];
}

require dirname( __DIR__ ) . '/modules/formuliermonitor.php';
require dirname( __DIR__ ) . '/includes/mainwp.php';

$fout   = 0;
$totaal = 0;
function klopt( $uitkomst, $verwacht, $wat ) {
	$GLOBALS['totaal']++;
	if ( $uitkomst !== $verwacht ) {
		$GLOBALS['fout']++;
		printf( "FOUT  %s\n      gaf      %s\n      verwacht %s\n", $wat, var_export( $uitkomst, true ), var_export( $verwacht, true ) );
	}
}

/** De opgevangen mails, elk met onderwerp, koppen en tekst. */
function mails() {
	$mails = array();
	foreach ( glob( $GLOBALS['map'] . '/mail-*.txt' ) as $bestand ) {
		$ruw = str_replace( "\r\n", "\n", file_get_contents( $bestand ) );
		list( $kop, $tekst ) = array_pad( explode( "\n\n", $ruw, 2 ), 2, '' );
		$koppen = array();
		foreach ( explode( "\n", $kop ) as $regel ) {
			if ( preg_match( '/^([A-Za-z-]+):\s*(.*)$/', $regel, $m ) ) {
				$koppen[ strtolower( $m[1] ) ] = $m[2];
			}
		}
		$mails[] = array(
			'onderwerp' => $koppen['subject'] ?? '',
			'status'    => $koppen['x-mediamora-status'] ?? '',
			'monitor'   => $koppen['x-mediamora-monitor'] ?? '',
			'tekst'     => $tekst,
		);
	}
	return $mails;
}

function opnieuw() {
	$GLOBALS['opties']    = array();
	$GLOBALS['schrijven'] = array();
	$GLOBALS['gewist']    = array();
	$GLOBALS['phpmailer'] = null;
	array_map( 'unlink', glob( $GLOBALS['map'] . '/*' ) );
}

function storingsfout() {
	mm_monitor_verwerk_fout(
		new WP_Error( 'wp_mail_failed', 'SMTP Error: The following recipients failed: jan.jansen@voorbeeld.nl', array( 'to' => array( 'Jan <jan.jansen@voorbeeld.nl>' ) ) )
	);
}

/**
 * PHPMailer en zijn SMTP-klasse, met alleen wat de monitor leest. Net als in
 * het echt blijft de laatste fout staan tot een volgend SMTP-commando.
 */
class Nep_SMTP {
	public $fout = array( 'error' => '', 'detail' => '', 'smtp_code' => '', 'smtp_code_ex' => '' );
	public function getError() {
		return $this->fout;
	}
	public function turn() {
		$this->fout = array( 'error' => 'The SMTP TURN command is not implemented', 'detail' => '', 'smtp_code' => '', 'smtp_code_ex' => '' );
		return false;
	}
}
class Nep_PHPMailer {
	public $Mailer = 'smtp';
	public $smtp;
	public function __construct() {
		$this->smtp = new Nep_SMTP();
	}
	public function getSMTPInstance() {
		return $this->smtp;
	}
}

/**
 * Eén mail via wp_mail(), vanaf het filter wp_mail tot de actie erna.
 *
 * @param array|null $antwoord De SMTP-fout: error, detail, smtp_code en
 *                             smtp_code_ex. Null: mislukt zonder SMTP-contact.
 *                             True: gelukt.
 */
function stuur( $antwoord, $melding = 'SMTP-fout: data niet geaccepteerd.' ) {
	if ( ! is_object( $GLOBALS['phpmailer'] ) ) {
		$GLOBALS['phpmailer'] = new Nep_PHPMailer();
	}
	apply_filters( 'wp_mail', array( 'to' => 'jan.jansen@voorbeeld.nl', 'subject' => 'Aanvraag van Piet Puk' ) );
	if ( true === $antwoord ) {
		$GLOBALS['phpmailer']->smtp->fout = array( 'error' => '', 'detail' => '', 'smtp_code' => '', 'smtp_code_ex' => '' );
		do_action( 'wp_mail_succeeded', array() );
		return;
	}
	if ( null !== $antwoord ) {
		$GLOBALS['phpmailer']->smtp->fout = array_combine( array( 'error', 'detail', 'smtp_code', 'smtp_code_ex' ), $antwoord );
	}
	do_action( 'wp_mail_failed', new WP_Error( 'wp_mail_failed', $melding, array( 'to' => array( 'jan.jansen@voorbeeld.nl' ), 'subject' => 'Aanvraag van Piet Puk' ) ) );
}

function bevat( $tekst, $stuk ) {
	return false !== strpos( (string) $tekst, $stuk );
}
function logregel( $nummer = 0 ) {
	return get_option( MM_MONITOR_OPTIE_LOG, array() )[ $nummer ] ?? array();
}

// Een 5xx na de inhoud van het bericht, en andere antwoorden.
$geweigerd  = array( 'DATA END command failed', "Message rejected as spam\r\n", 550, '5.7.1' );
$tijdelijk  = array( 'DATA END command failed', 'Try again later', 451, '4.7.1' );
$verbinding = array( 'Failed to connect to server', '', '111', 'Connection refused' );
$login      = array( 'Password command failed', 'Authentication failed', 535, '5.7.8' );

$onderwerp_geweigerd = '[Formuliermonitor] voorbeeld.nl: bericht geweigerd';

$hersteld = '[Formuliermonitor] voorbeeld.nl: hersteld';

// De haken zelf.
klopt( in_array( 'mm_monitor_verwerk_fout', $GLOBALS['hooks']['wp_mail_failed'] ?? array(), true ), true, 'haak op wp_mail_failed' );
klopt( in_array( 'mm_monitor_verwerk_succes', $GLOBALS['hooks']['wp_mail_succeeded'] ?? array(), true ), true, 'haak op wp_mail_succeeded' );
mm_toolkit_mainwp_haak();
klopt( in_array( 'mm_toolkit_mainwp_sync', $GLOBALS['hooks']['mainwp_site_sync_others_data'] ?? array(), true ), true, 'haak op mainwp_site_sync_others_data' );

// 1. Fout, melding, geslaagde mail: precies één herstelmelding, storing dicht.
opnieuw();
storingsfout();
$storing = get_option( MM_MONITOR_OPTIE_STORING );
klopt( is_array( $storing ) ? array( $storing['fouten'], $storing['gemeld'] ) : null, array( 1, true ), '1: storing open en gemeld' );
storingsfout();
klopt( get_option( MM_MONITOR_OPTIE_STORING )['fouten'], 2, '1: tweede fout telt bij dezelfde storing' );
$GLOBALS['opties'][ MM_MONITOR_OPTIE_STORING ]['sinds'] = time() - ( 2 * 3600 + 5 * 60 + 10 );
mm_monitor_verwerk_succes();
mm_monitor_verwerk_succes();
$mails = mails();
klopt( count( $mails ), 2, '1: storingsmelding en één herstelmelding' );
klopt( array_column( $mails, 'onderwerp' ), array( '[Formuliermonitor] voorbeeld.nl', $hersteld ), '1: onderwerpen' );
klopt( array_column( $mails, 'status' ), array( 'storing', 'hersteld' ), '1: kop X-Mediamora-Status' );
klopt( array_column( $mails, 'monitor' ), array( '1', '1' ), '1: kop X-Mediamora-Monitor op allebei' );
klopt( bevat( $mails[1]['tekst'] ?? '', 'Duur' ), false, '1: geen duur meer in de herstelmelding' );
klopt( 1 === preg_match( '/^Laatste fout: \d{4}-\d\d-\d\d \d\d:\d\d:\d\d$/m', $mails[1]['tekst'] ?? '' ), true, '1: laatste fout in de herstelmelding' );
klopt( 1 === preg_match( '/^Eerste gelukte mail daarna: \d{4}-\d\d-\d\d \d\d:\d\d:\d\d \(Europe\/Amsterdam\)$/m', $mails[1]['tekst'] ?? '' ), true, '1: eerste gelukte mail in de herstelmelding' );
klopt( bevat( $mails[1]['tekst'] ?? '', 'is geen mail verstuurd' ) && bevat( $mails[1]['tekst'] ?? '', 'onbekend wanneer het precies weer werkte' ), true, '1: onbekend wanneer het weer werkte' );
klopt( false !== strpos( $mails[1]['tekst'] ?? '', 'Aantal fouten: 2' ), true, '1: aantal fouten in de herstelmelding' );
klopt( false !== strpos( $mails[1]['tekst'] ?? '', 'Eerste fout: ' . date( 'Y-m-d H:i', time() - 7510 ) ), true, '1: eerste fout in de herstelmelding' );
klopt( get_option( MM_MONITOR_OPTIE_STORING, 'weg' ), 'weg', '1: storing gesloten' );
klopt( false !== strpos( $mails[0]['tekst'] ?? '', 'jan.jansen' ), false, '1: geen volledig adres in de storingsmelding' );

// 2 en 3. Dezelfde dag na een herstel weer mis: dagcap bereikt, geen melding,
// dus na de volgende geslaagde mail ook geen herstelmelding. De
// herstelmelding van hierboven heeft niet meegeteld voor de dagcap.
klopt( get_option( MM_MONITOR_OPTIE_TELLER )['verstuurd'], 1, '3: herstelmelding telt niet mee voor de dagcap' );
storingsfout();
klopt( count( mails() ), 2, '2: dagcap bereikt, geen nieuwe storingsmelding' );
klopt( get_option( MM_MONITOR_OPTIE_STORING )['gemeld'], false, '2: storing open, niet gemeld' );
mm_monitor_verwerk_succes();
klopt( count( mails() ), 2, '2: geen herstelmelding zonder storingsmelding' );
klopt( get_option( MM_MONITOR_OPTIE_STORING, 'weg' ), 'weg', '2: storing stil gesloten' );

// 3. Met een dagcap van 1 zou een meetellende herstelmelding de volgende
// dag ook niets veranderen; daarom hier ook de dag erna: nieuwe teller,
// nieuwe melding, nieuwe herstelmelding.
$GLOBALS['opties'][ MM_MONITOR_OPTIE_TELLER ]['datum'] = date( 'Y-m-d', time() - 86400 );
storingsfout();
mm_monitor_verwerk_succes();
klopt( array_column( array_slice( mails(), 2 ), 'status' ), array( 'storing', 'hersteld' ), '3: volgende dag weer melding en herstel' );

// Mislukt de storingsmelding zelf, dan is er niets gemeld en komt er ook
// geen herstelmelding.
opnieuw();
touch( $GLOBALS['map'] . '/faal' );
storingsfout();
klopt( get_option( MM_MONITOR_OPTIE_STORING )['gemeld'], false, 'melding mislukt: niet gemeld' );
klopt( get_option( MM_MONITOR_OPTIE_TELLER )['verstuurd'], 0, 'melding mislukt: telt niet voor de dagcap' );
unlink( $GLOBALS['map'] . '/faal' );
mm_monitor_verwerk_succes();
klopt( count( mails() ), 0, 'melding mislukt: geen herstelmelding' );

// 4. Geslaagde mail zonder openstaande storing: geen mail, geen storing.
opnieuw();
mm_monitor_verwerk_succes();
klopt( count( mails() ), 0, '4: geen mail' );
klopt( get_option( MM_MONITOR_OPTIE_STORING, 'weg' ), 'weg', '4: geen storing' );
klopt( array_keys( $GLOBALS['schrijven'] ), array( MM_MONITOR_OPTIE_GELUKT ), '4: alleen de laatste geslaagde mail weggeschreven' );

// 5. Laatste geslaagde mail hooguit één keer per uur weggeschreven.
opnieuw();
for ( $i = 0; $i < 25; $i++ ) {
	mm_monitor_verwerk_succes();
}
klopt( $GLOBALS['schrijven'][ MM_MONITOR_OPTIE_GELUKT ] ?? 0, 1, '5: 25 mails, één keer weggeschreven' );
klopt( abs( get_option( MM_MONITOR_OPTIE_GELUKT ) - time() ) <= 1, true, '5: tijdstip is nu' );
$GLOBALS['opties'][ MM_MONITOR_OPTIE_GELUKT ] = time() - 3599;
mm_monitor_verwerk_succes();
klopt( $GLOBALS['schrijven'][ MM_MONITOR_OPTIE_GELUKT ], 1, '5: binnen het uur niet opnieuw' );
$GLOBALS['opties'][ MM_MONITOR_OPTIE_GELUKT ] = time() - 3600;
mm_monitor_verwerk_succes();
klopt( $GLOBALS['schrijven'][ MM_MONITOR_OPTIE_GELUKT ], 2, '5: na een uur wel' );

// De testknop houdt zijn onderwerp en krijgt status test.
opnieuw();
mm_monitor_verstuur_melding( array( 'tijd' => date( 'Y-m-d H:i:s' ), 'melding' => 'test', 'code' => 'test', 'ontvanger' => '@mediamora.nl' ), 0, 'test' );
klopt( array_column( mails(), 'status' ), array( 'test' ), 'testmelding: kop X-Mediamora-Status' );
klopt( array_column( mails(), 'onderwerp' ), array( '[Formuliermonitor] voorbeeld.nl' ), 'testmelding: onderwerp ongewijzigd' );

// 6. De sync-array: alleen op verzoek, en zonder ongemaskeerde adressen.
opnieuw();
storingsfout();
mm_monitor_verwerk_succes();
// Een regel van voor 1.16.0, met onderwerp en volledige adressen. Er na de
// fout bij gezet, want mm_monitor_schrijf_log() maskeert oude regels al bij
// de volgende fout; zo blijft over of de sync zelf ook maskeert.
$GLOBALS['opties'][ MM_MONITOR_OPTIE_LOG ][] = array(
	'tijd'      => '2025-03-01 10:00:00',
	'melding'   => 'Could not instantiate mail function. Afzender: info@klant.nl',
	'code'      => 'wp_mail_failed',
	'onderwerp' => 'Nieuwe aanvraag van Piet Puk',
	'ontvanger' => 'piet.puk@gmail.com',
);

klopt( apply_filters( 'mainwp_site_sync_others_data', array( 'version' => '6.4.2' ), array() ), array( 'version' => '6.4.2' ), '6: zonder verzoek niets erbij' );

$uit     = apply_filters( 'mainwp_site_sync_others_data', array( 'version' => '6.4.2' ), array( 'mediamora_toolkit' => 1 ) );
$status  = $uit['mediamora_toolkit'] ?? array();
$json    = json_encode( $status );
$monitor = $status['formuliermonitor'] ?? array();

klopt( array_keys( $status ), array( 'schema', 'toolkit_versie', 'onderhoudsklant', 'formuliermonitor', 'anti_spam', 'testinzending' ), '6: sleutels' );
klopt( array( $status['schema'], $status['toolkit_versie'], $status['onderhoudsklant'] ), array( 2, '1.33.0', true ), '6: schema, versie, onderhoudsklant' );
klopt( $status['anti_spam'], null, '6: anti_spam null zonder de module Anti-spam' );
klopt( array( $status['testinzending']['laatste_ronde'], $status['testinzending']['totaal'] ), array( null, 'niet_getest' ), '6: testinzending zonder ronde' );
klopt( array_keys( $monitor ), array( 'aan', 'storing', 'laatste_fout', 'laatste_geslaagde_mail', 'log' ), '6: sleutels formuliermonitor' );
klopt( $monitor['storing'], null, '6: geen storing na herstel' );
klopt( count( $monitor['log'] ), 2, '6: logregels' );
klopt( array_keys( $monitor['log'][0] ), array( 'tijd', 'code', 'melding', 'ontvanger', 'soort', 'smtp_code' ), '6: velden per logregel' );
klopt( array( $monitor['log'][0]['soort'], $monitor['log'][0]['smtp_code'] ), array( 'storing', null ), '6: soort en code van een fout zonder SMTP' );
klopt( array( $monitor['log'][1]['soort'], $monitor['log'][1]['smtp_code'] ), array( null, null ), '6: oude logregel zonder soort en code' );
klopt( $monitor['laatste_fout'], $monitor['log'][0]['tijd'], '6: laatste fout is de nieuwste logregel' );
klopt( $monitor['log'][1]['tijd'], '2025-03-01T10:00:00+01:00', '6: tijd met tijdzone' );
klopt( 1 === preg_match( '/^\d{4}-\d\d-\d\dT\d\d:\d\d:\d\d[+-]\d\d:\d\d$/', (string) $monitor['laatste_geslaagde_mail'] ), true, '6: laatste geslaagde mail als ISO 8601' );
klopt( preg_match( '/[a-z0-9._%+-]@/i', $json ), 0, '6: geen ongemaskeerd adres in de sync' );
klopt( false !== strpos( $json, 'Piet' ) || false !== strpos( $json, 'onderwerp' ), false, '6: geen onderwerp in de sync' );
klopt( false !== strpos( $json, '***@voorbeeld.nl' ) && false !== strpos( $json, '***@gmail.com' ), true, '6: adressen gemaskeerd, domein zichtbaar' );

storingsfout();
$monitor = apply_filters( 'mainwp_site_sync_others_data', array(), array( 'mediamora_toolkit' => 1 ) )['mediamora_toolkit']['formuliermonitor'];
klopt( array_keys( (array) $monitor['storing'] ), array( 'sinds', 'fouten', 'gemeld' ), '6: openstaande storing' );
klopt( array( $monitor['storing']['fouten'], $monitor['storing']['gemeld'] ), array( 1, false ), '6: storing met aantal en gemeld' );

// 7. 5xx na de inhoud: alleen dit bericht is geweigerd, geen storing.
opnieuw();
stuur( $geweigerd );
$mails = mails();
klopt( get_option( MM_MONITOR_OPTIE_STORING, 'weg' ), 'weg', '7: 5xx op DATA END opent geen storing' );
klopt( array_column( $mails, 'onderwerp' ), array( $onderwerp_geweigerd ), '7: onderwerp' );
klopt( array( $mails[0]['status'] ?? '', $mails[0]['monitor'] ?? '' ), array( 'geweigerd', '1' ), '7: koppen' );
klopt( bevat( $mails[0]['tekst'] ?? '', 'SMTP-code: 550' ), true, '7: code in de melding' );
klopt( bevat( $mails[0]['tekst'] ?? '', '5.7.1 Message rejected as spam' ), true, '7: reden in de melding' );
klopt( bevat( $mails[0]['tekst'] ?? '', 'De verbinding met de mailserver werkte wel' ) && bevat( $mails[0]['tekst'] ?? '', 'De ontvanger heeft dit bericht niet gekregen' ), true, '7: uitleg in gewone taal' );
klopt( bevat( $mails[0]['tekst'] ?? '', 'jan.jansen' ) || bevat( $mails[0]['tekst'] ?? '', 'Piet' ), false, '7: geen adres en geen onderwerp' );
klopt( array( logregel()['soort'] ?? '', logregel()['smtp_code'] ?? '', logregel()['smtp_detail'] ?? '' ), array( 'geweigerd', 550, '5.7.1 Message rejected as spam' ), '7: logregel' );
$sync = mm_monitor_sync_status();
klopt( array( $sync['storing'], $sync['log'][0]['soort'], $sync['log'][0]['smtp_code'] ), array( null, 'geweigerd', 550 ), '7: sync, storing blijft null' );
klopt( array_key_exists( 'smtp_detail', $sync['log'][0] ), false, '7: reden van de server niet in de sync' );
stuur( true );
klopt( count( mails() ), 1, '7: geen herstelmelding na een geweigerd bericht' );

// 8. Al het andere is een storing.
foreach ( array(
	'4xx op DATA END'            => array( $tijdelijk, 451 ),
	'mislukte verbinding'        => array( $verbinding, null ),
	'mislukte login'             => array( $login, 535 ),
	'5xx op RCPT TO'             => array( array( 'RCPT TO command failed', 'Unknown user', 550, '5.1.1' ), 550 ),
	'weggevallen bij DATA END'   => array( array( 'DATA END command failed', '', 0, null ), null ),
	'geen SMTP-antwoord'         => array( null, null ),
) as $wat => $geval ) {
	opnieuw();
	stuur( $geval[0] );
	klopt( get_option( MM_MONITOR_OPTIE_STORING )['fouten'] ?? null, 1, "8: $wat opent een storing" );
	klopt( array_column( mails(), 'onderwerp' ), array( '[Formuliermonitor] voorbeeld.nl' ), "8: $wat, onderwerp ongewijzigd" );
	klopt( array( logregel()['soort'] ?? '', logregel()['smtp_code'] ?? null ), array( 'storing', $geval[1] ), "8: $wat, logregel" );
	klopt( bevat( mails()[0]['tekst'] ?? '', 'SMTP-code:' ), null !== $geval[1], "8: $wat, code alleen als die er is" );
}

opnieuw();
stuur( $verbinding );
klopt( logregel()['smtp_detail'] ?? '', 'Connection refused', '8: reden van een mislukte verbinding' );

// 9. Geen SMTP: een SMTP-fout die er nog staat telt niet.
opnieuw();
$GLOBALS['phpmailer']         = new Nep_PHPMailer();
$GLOBALS['phpmailer']->Mailer = 'mail';
stuur( $geweigerd );
klopt( array( logregel()['soort'] ?? '', logregel()['smtp_code'] ?? null ), array( 'storing', null ), '9: Mailer mail is een storing zonder code' );
opnieuw();
$GLOBALS['phpmailer'] = new stdClass();
do_action( 'wp_mail_failed', new WP_Error( 'wp_mail_failed', 'x' ) );
klopt( logregel()['soort'] ?? '', 'storing', '9: vreemd object in $phpmailer' );

// 10. De fout van een eerdere mail in hetzelfde verzoek telt niet mee.
opnieuw();
stuur( $geweigerd );
stuur( null, 'Ongeldig adres' );
klopt( array( logregel()['soort'] ?? '', logregel()['smtp_code'] ?? null ), array( 'storing', null ), '10: oude SMTP-fout niet hergebruikt' );
opnieuw();
stuur( $geweigerd );
stuur( $geweigerd );
klopt( array( logregel( 0 )['soort'] ?? '', logregel( 1 )['soort'] ?? '' ), array( 'geweigerd', 'geweigerd' ), '10: twee keer hetzelfde antwoord, twee keer geweigerd' );

// 11. De reden: platte tekst, hooguit 200 tekens, adressen gemaskeerd.
opnieuw();
stuur( array( 'DATA END command failed', "<b>Geweigerd</b> voor <jan.jansen@voorbeeld.nl>\r\nzie\thttps://uitleg.voorbeeld", 554, '' ) );
klopt( logregel()['smtp_detail'] ?? '', 'Geweigerd voor ***@voorbeeld.nl zie https://uitleg.voorbeeld', '11: platte tekst op één regel, adres gemaskeerd' );
opnieuw();
stuur( array( 'DATA END command failed', str_repeat( 'é', 188 ) . ' jan.jansen@voorbeeld.nl', 554, '' ) );
klopt( mb_strlen( logregel()['smtp_detail'] ?? '', 'UTF-8' ), 200, '11: hooguit 200 tekens' );
klopt( bevat( logregel()['smtp_detail'] ?? '', 'jan' ), false, '11: adres op de grens ook gemaskeerd' );
opnieuw();
stuur( array( 'DATA END command failed', "Refus\xe9 spam", 554, '' ) );
klopt( logregel()['smtp_detail'] ?? '', 'Refus spam', '11: ongeldige UTF-8 eruit' );

// 12. Vangnet: drie weigeringen achter elkaar is alsnog een storing.
opnieuw();
stuur( $geweigerd );
$GLOBALS['opties'][ MM_MONITOR_OPTIE_WEIGERINGEN ]['sinds'] = time() - 3600;
stuur( $geweigerd );
klopt( get_option( MM_MONITOR_OPTIE_STORING, 'weg' ), 'weg', '12: twee weigeringen nog geen storing' );
stuur( $geweigerd );
$storing = get_option( MM_MONITOR_OPTIE_STORING );
klopt( array( $storing['fouten'] ?? null, $storing['gemeld'] ?? null ), array( 3, true ), '12: derde weigering opent een storing van drie fouten' );
klopt( abs( ( $storing['sinds'] ?? 0 ) - ( time() - 3600 ) ) <= 2, true, '12: storing begint bij de eerste weigering' );
klopt( array_column( mails(), 'status' ), array( 'geweigerd', 'storing' ), '12: één keer geweigerd, dan storing' );
klopt( bevat( mails()[1]['tekst'] ?? '', '3 berichten achter elkaar geweigerd' ), true, '12: de storingsmelding legt uit waarom' );
klopt( logregel()['soort'] ?? '', 'storing', '12: logregel van de derde' );
stuur( $geweigerd );
klopt( get_option( MM_MONITOR_OPTIE_STORING )['fouten'] ?? null, 4, '12: vierde telt bij de storing' );
stuur( true );
klopt( array_column( mails(), 'status' ), array( 'geweigerd', 'storing', 'hersteld' ), '12: daarna hersteld' );
klopt( get_option( MM_MONITOR_OPTIE_WEIGERINGEN, 'weg' ), 'weg', '12: teller weg na een gelukte mail' );

// 13. Een gelukte mail zet de teller op nul, en schrijft alleen dan.
opnieuw();
stuur( $geweigerd );
stuur( $geweigerd );
stuur( true );
stuur( $geweigerd );
stuur( $geweigerd );
klopt( get_option( MM_MONITOR_OPTIE_STORING, 'weg' ), 'weg', '13: na een gelukte mail opnieuw tellen' );
opnieuw();
stuur( true );
stuur( true );
klopt( array( $GLOBALS['gewist'], $GLOBALS['schrijven'] ), array( array(), array( MM_MONITOR_OPTIE_GELUKT => 1 ) ), '13: niets te resetten, niets geschreven' );

// 14. Losse dagcaps.
opnieuw();
stuur( $geweigerd );
stuur( $verbinding );
klopt( array_column( mails(), 'status' ), array( 'geweigerd', 'storing' ), '14: geweigerd houdt een storing niet tegen' );
stuur( true );
stuur( $geweigerd );
stuur( $verbinding );
klopt( array_column( mails(), 'status' ), array( 'geweigerd', 'storing', 'hersteld' ), '14: allebei hooguit één per dag' );
opnieuw();
stuur( $verbinding );
stuur( $geweigerd );
klopt( array_column( mails(), 'status' ), array( 'storing', 'geweigerd' ), '14: een storing houdt geweigerd niet tegen' );
// De teller van voor de update kent alleen datum, fouten en verstuurd.
opnieuw();
$GLOBALS['opties'][ MM_MONITOR_OPTIE_TELLER ] = array( 'datum' => date( 'Y-m-d' ), 'fouten' => 1, 'verstuurd' => 1 );
stuur( $geweigerd );
stuur( $verbinding );
klopt( array_column( mails(), 'status' ), array( 'geweigerd' ), '14: oude teller van vandaag blijft werken' );
klopt( get_option( MM_MONITOR_OPTIE_TELLER )['fouten'], 2, '14: een weigering telt niet bij de storingsfouten' );
// Mislukt de melding zelf, dan telt hij niet.
opnieuw();
touch( $GLOBALS['map'] . '/faal' );
stuur( $geweigerd );
unlink( $GLOBALS['map'] . '/faal' );
stuur( $geweigerd );
klopt( array_column( mails(), 'status' ), array( 'geweigerd' ), '14: mislukte melding telt niet voor de dagcap' );

// 15. Een weigering tijdens een open storing verandert die storing niet.
opnieuw();
stuur( $verbinding );
$voor = get_option( MM_MONITOR_OPTIE_STORING );
stuur( $geweigerd );
klopt( get_option( MM_MONITOR_OPTIE_STORING ), $voor, '15: open storing ongewijzigd' );

// 16. Een storing van voor de update, zonder laatste fout.
opnieuw();
$GLOBALS['opties'][ MM_MONITOR_OPTIE_STORING ] = array( 'sinds' => time() - 7200, 'fouten' => 2, 'gemeld' => true );
stuur( true );
$tekst = mails()[0]['tekst'] ?? '';
klopt( bevat( $tekst, 'Eerste fout: ' . date( 'Y-m-d H:i', time() - 7200 ) ), true, '16: eerste fout' );
klopt( bevat( $tekst, 'Laatste fout: niet bijgehouden' ), true, '16: laatste fout onbekend' );
klopt( bevat( $tekst, 'Eerste gelukte mail daarna: ' ) && bevat( $tekst, 'onbekend wanneer het precies weer werkte' ), true, '16: rest van de melding' );
opnieuw();
$GLOBALS['opties'][ MM_MONITOR_OPTIE_STORING ] = array( 'sinds' => time() - 7200, 'fouten' => 2, 'gemeld' => true );
stuur( $verbinding );
klopt( array( get_option( MM_MONITOR_OPTIE_STORING )['fouten'], abs( ( get_option( MM_MONITOR_OPTIE_STORING )['laatste'] ?? 0 ) - time() ) <= 2 ), array( 3, true ), '16: oude storing krijgt bij de volgende fout een laatste fout' );

// 17. Het formulier in de melding.
class Nep_Actie {
	private $naam;
	public function __construct( $naam ) {
		$this->naam = $naam;
	}
	public function get_name() {
		return $this->naam;
	}
}
class Nep_Opslaan extends Nep_Actie {
	private $submission_id;
	public function __construct( $id ) {
		parent::__construct( 'save-to-database' );
		$this->submission_id = $id;
	}
}
class Nep_Record {
	private $settings;
	public function __construct( $settings ) {
		$this->settings = $settings;
	}
	public function get_form_settings( $naam ) {
		return $this->settings[ $naam ] ?? null;
	}
}

/** Een inzending zoals Ajax_Handler::ajax_send_form() hem afhandelt. */
function inzending( $opslaan, $antwoorden, $settings = array() ) {
	$record = new Nep_Record( $settings + array( 'form_name' => 'Contactformulier', 'id' => 'abc1234' ) );
	apply_filters( 'elementor_pro/forms/record/actions_before', $record, null );
	if ( $opslaan ) {
		do_action( 'elementor_pro/forms/actions/after_run', $opslaan, null );
	}
	apply_filters( 'elementor_pro/forms/wp_mail_message', 'Ingevulde tekst van Piet Puk' );
	foreach ( $antwoorden as $antwoord ) {
		stuur( $antwoord );
	}
	do_action( 'elementor_pro/forms/mail_sent', array(), $record );
	do_action( 'elementor_pro/forms/actions/after_run', new Nep_Actie( 'email' ), new Exception( 'x' ) );
}

$GLOBALS['post'] = new WP_Post( 'Contact & route' );
opnieuw();
inzending( new Nep_Opslaan( 123 ), array( $geweigerd ) );
$tekst = mails()[0]['tekst'] ?? '';
klopt( bevat( $tekst, 'Formulier: Contactformulier' ), true, '17: formuliernaam' );
klopt( bevat( $tekst, 'Pagina:    Contact & route' ), true, '17: paginatitel' );
klopt( bevat( $tekst, "https://www.voorbeeld.nl/wp-admin/admin.php?page=e-form-submissions#/123\n" ), true, '17: link naar de inzending' );
klopt( bevat( $tekst, 'Piet' ) || bevat( $tekst, 'Ingevulde' ), false, '17: geen ingevulde waarden' );
klopt( bevat( json_encode( array( get_option( MM_MONITOR_OPTIE_LOG ), mm_monitor_sync_status() ) ), 'Contactformulier' ), false, '17: formulier niet in log en sync' );

// Een andere mail later in hetzelfde verzoek hoort niet bij het formulier.
stuur( $verbinding );
klopt( bevat( mails()[1]['tekst'] ?? 'Formulier:', 'Formulier:' ), false, '17: latere mail niet aan het formulier gekoppeld' );

opnieuw();
inzending( null, array( $verbinding ) );
$tekst = mails()[0]['tekst'] ?? '';
klopt( bevat( $tekst, 'Formulier: Contactformulier' ) && bevat( $tekst, 'niet opgeslagen' ), true, '17: ook bij een storing, inzending niet opgeslagen' );
klopt( bevat( $tekst, 'e-form-submissions' ), false, '17: geen link zonder inzending' );

opnieuw();
inzending( new Nep_Opslaan( 0 ), array( $geweigerd ) );
klopt( bevat( mails()[0]['tekst'] ?? '', 'niet opgeslagen' ), true, '17: opslaan mislukt' );

// Kan het ID niet gelezen worden, dan een link naar het overzicht.
opnieuw();
inzending( new Nep_Actie( 'save-to-database' ), array( $geweigerd ) );
$tekst = mails()[0]['tekst'] ?? '';
klopt( bevat( $tekst, "admin.php?page=e-form-submissions\n" ) && ! bevat( $tekst, 'niet opgeslagen' ), true, '17: ID onleesbaar, link naar het overzicht' );

// Zonder naam het element-ID, en een adres in de naam gemaskeerd.
opnieuw();
inzending( null, array( $geweigerd ), array( 'form_name' => '' ) );
klopt( bevat( mails()[0]['tekst'] ?? '', 'Formulier: abc1234' ), true, '17: zonder naam het element-ID' );
opnieuw();
inzending( null, array( $geweigerd ), array( 'form_name' => 'Mail info@klant.nl' ) );
klopt( bevat( mails()[0]['tekst'] ?? '', 'Formulier: Mail ***@klant.nl' ), true, '17: adres in de formuliernaam gemaskeerd' );

// Eén inzending met drie mails (E-mail, Bcc, E-mail 2) is één weigering.
opnieuw();
inzending( new Nep_Opslaan( 5 ), array( $geweigerd, $geweigerd, $geweigerd ) );
klopt( get_option( MM_MONITOR_OPTIE_STORING, 'weg' ), 'weg', '17: één inzending met drie mails is geen storing' );
inzending( new Nep_Opslaan( 6 ), array( $geweigerd ) );
inzending( new Nep_Opslaan( 7 ), array( $geweigerd ) );
klopt( is_array( get_option( MM_MONITOR_OPTIE_STORING ) ), true, '17: de derde inzending wel' );

// Zonder formulier geen regel over een formulier.
opnieuw();
stuur( $geweigerd );
klopt( bevat( mails()[0]['tekst'] ?? 'Formulier:', 'Formulier:' ), false, '17: zonder formulier' );

// 18. De formuliertest raakt niets van dit alles aan.
opnieuw();
mm_formuliertest_bezig( true );
inzending( new Nep_Opslaan( 9 ), array( $geweigerd, $geweigerd, $geweigerd, $verbinding, true ) );
klopt( array( $GLOBALS['opties'], $GLOBALS['schrijven'], count( mails() ) ), array( array(), array(), 0 ), '18: formuliertest schrijft en meldt niets' );
mm_formuliertest_bezig( false );
stuur( $geweigerd );
klopt( bevat( mails()[0]['tekst'] ?? 'Formulier:', 'Formulier:' ), false, '18: geen formulier blijven hangen' );

// Formuliermonitor niet geladen: aan op false en verder leeg.
$GLOBALS['monitor_laden'] = false;
$status = apply_filters( 'mainwp_site_sync_others_data', array(), array( 'mediamora_toolkit' => 1 ) )['mediamora_toolkit'];
klopt(
	$status['formuliermonitor'],
	array( 'aan' => false, 'storing' => null, 'laatste_fout' => null, 'laatste_geslaagde_mail' => null, 'log' => array() ),
	'6: monitor uit'
);
klopt( $status['onderhoudsklant'], false, '6: onderhoudsklant uit' );
klopt( array( $status['anti_spam'], $status['testinzending'] ), array( null, null ), '6: monitor uit, anti_spam en testinzending null' );

// Opruimen ruimt ook de nieuwe opties op.
$GLOBALS['opties'][ MM_MONITOR_OPTIE_GELUKT ] = time();
$GLOBALS['opties'][ MM_MONITOR_OPTIE_WEIGERINGEN ] = array( 'aantal' => 1, 'sinds' => time() );
mm_monitor_opruimen();
klopt( $GLOBALS['opties'], array(), 'opruimen: alle opties weg' );

$uninstall = file_get_contents( dirname( __DIR__ ) . '/uninstall.php' );
foreach ( array( MM_MONITOR_OPTIE_TELLER, MM_MONITOR_OPTIE_LOG, MM_MONITOR_OPTIE_STORING, MM_MONITOR_OPTIE_GELUKT, MM_MONITOR_OPTIE_WEIGERINGEN ) as $optie ) {
	klopt( false !== strpos( $uninstall, "delete_option( '" . $optie . "' )" ), true, 'uninstall.php: ' . $optie );
}

printf( "%d van %d gevallen goed\n", $totaal - $fout, $totaal );
exit( $fout ? 1 : 0 );

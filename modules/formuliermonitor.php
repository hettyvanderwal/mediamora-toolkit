<?php
/**
 * Mediamora Toolkit, module: Formuliermonitor
 * Overgenomen uit mediamora-formuliermonitor 1.0.1. Wordt alleen geladen als de module aanstaat.
 * De maandelijkse formuliertest staat in formuliertest.php en laadt mee.
 *
 * Twee soorten fouten. "geweigerd": de mailserver nam de verbinding, de login
 * en de ontvanger aan, maar weigerde dit ene bericht (5xx op DATA END).
 * "storing": al het andere. Alleen een storing blijft openstaan tot er weer
 * een mail lukt. Zie mm_monitor_smtp_antwoord().
 *
 * Nagekeken in PHPMailer 7.1.1 (WordPress 7.1):
 * - SMTP.php, sendCommand(): een geweigerd commando zet de fout op
 *   "<commando> command failed", met detail, smtp_code en smtp_code_ex. Die
 *   tekst staat vast in de code en wordt niet vertaald, anders dan de
 *   melding in de WP_Error. data() stuurt het bericht af met "DATA END".
 * - De fout blijft staan tot het volgende commando. Een mail die al voor het
 *   SMTP-contact mislukt (een ongeldige afzender, geen ontvanger) laat dus
 *   de fout van de vorige mail zien. Zie mm_monitor_wis_smtp_fout().
 * - PHPMailer.php, smtpConnect() en smtpSend(): na een mislukte login of een
 *   geweigerde ontvanger volgt nog QUIT, en dat wist de fout. Daar is dus
 *   meestal geen SMTP-code meer te lezen. Dat is een storing, zoals het hoort.
 *
 * Een tweede verbinding: gekeken in ASE 9.3.1. De gratis versie zet alleen de
 * verbinding op phpmailer_init. De terugvalverbinding zit in de betaalde
 * versie; in de gratis code staan er alleen resten van (na een mislukte
 * poging één keer opnieuw, binnen dezelfde wp_mail()). wp_mail_failed vuurt
 * dan na de laatste poging af en PHPMailer bewaart alleen de laatste fout,
 * dus telt het antwoord van de verbinding die als laatste is geprobeerd.
 * Gebruikt een plugin een eigen object naast $phpmailer, dan is er geen
 * antwoord te lezen en is het een storing.
 *
 * Het formulier erbij, nagekeken in Elementor Pro 3.27.1, 4.2.3 en 4.3.1
 * (modules/forms):
 * - classes/ajax-handler.php, ajax_send_form(): het filter
 *   elementor_pro/forms/record/actions_before (sinds 3.3.0) geeft het record
 *   vlak voor de acties draaien. De pagina van het formulier is dan de
 *   globale post (switch_to_post). Na elke actie volgt
 *   elementor_pro/forms/actions/after_run, ook als de actie mislukte.
 * - actions/email.php, run(): het filter elementor_pro/forms/wp_mail_message
 *   draait vlak voor wp_mail() en elementor_pro/forms/mail_sent vlak na de
 *   laatste Bcc, ook als het versturen mislukte. Alleen daartussen hoort een
 *   mislukte mail bij het formulier.
 * - submissions/actions/save-to-database.php: Inzendingen opslaan is de
 *   eerste actie (submissions/component.php registreert hem met prioriteit
 *   0), dus het ID is er al voor de mail. Geen enkele hook geeft het door;
 *   het staat alleen in de private eigenschap submission_id van de actie,
 *   met 0 als het opslaan mislukte.
 * - assets/js/form-submission-admin.js: het scherm Inzendingen kiest de
 *   inzending met de hash, "/" plus het ID. De URL is dus
 *   admin.php?page=e-form-submissions#/<ID>.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

require_once __DIR__ . '/formuliertest.php';

const MM_MONITOR_OPTIE_TELLER  = 'mm_monitor_teller';
const MM_MONITOR_OPTIE_LOG     = 'mm_monitor_log';
const MM_MONITOR_OPTIE_STORING = 'mm_monitor_storing';
const MM_MONITOR_OPTIE_GELUKT  = 'mm_monitor_laatst_gelukt';
const MM_MONITOR_LOG_MAX       = 20;

/**
 * De weigeringen achter elkaar, zonder gelukte mail ertussen: aantal en sinds
 * (Unix-tijd van de eerste). Bestaat alleen als er een weigering openstaat.
 */
const MM_MONITOR_OPTIE_WEIGERINGEN = 'mm_monitor_weigeringen';

/**
 * Vanaf zoveel weigeringen achter elkaar is het toch een storing, bijvoorbeeld
 * een geblokkeerd account of een verzendlimiet.
 */
const MM_MONITOR_MAX_WEIGERINGEN = 3;

/**
 * Het tijdstip van de laatste geslaagde mail gaat hooguit eens per zoveel
 * seconden naar de database. wp_mail_succeeded vuurt bij elke mail af.
 */
const MM_MONITOR_GELUKT_INTERVAL = 3600;

// De ontvanger van de meldingen, MM_MONITOR_ONTVANGER, staat sinds 1.25.0 in
// includes/ontvanger.php. Per site te overschrijven via wp-config.php.

/**
 * Maximaal aantal meldingen per site per dag.
 * Op 1 houden, anders zet een spambot de mailbox vol.
 */
if ( ! defined( 'MM_MONITOR_MAX_PER_DAG' ) ) {
	define( 'MM_MONITOR_MAX_PER_DAG', 1 );
}

/**
 * Maximaal aantal meldingen "bericht geweigerd" per site per dag. Los van
 * MM_MONITOR_MAX_PER_DAG, zodat geweigerde spam nooit een echte
 * storingsmelding op dezelfde dag tegenhoudt.
 */
if ( ! defined( 'MM_MONITOR_MAX_GEWEIGERD_PER_DAG' ) ) {
	define( 'MM_MONITOR_MAX_GEWEIGERD_PER_DAG', 1 );
}


/* -------------------------------------------------------------------------
 * Bewaking
 * ---------------------------------------------------------------------- */

/**
 * WordPress vuurt deze actie af zodra een uitgaande mail niet verstuurd kon
 * worden. Elementor, WooCommerce, wachtwoordherstel en elke plugin die
 * wp_mail() gebruikt komen hier langs.
 */
add_action( 'wp_mail_failed', 'mm_monitor_verwerk_fout', 10, 1 );

/**
 * @param WP_Error $fout
 */
function mm_monitor_verwerk_fout( $fout ) {

	// De formuliertest meldt zijn eigen uitkomst; geen storing.
	if ( ! is_wp_error( $fout ) || mm_formuliertest_bezig() ) {
		return;
	}

	/*
	 * Het onderwerp van de mislukte mail wordt bewust niet overgenomen: daar
	 * staat vaak een klantnaam of ordernummer in. Van de ontvanger alleen het
	 * domein, niet het volledige adres. Ook in de melding zelf, want PHPMailer
	 * zet er adressen in ("recipients failed: jan@voorbeeld.nl").
	 */
	$gegevens    = $fout->get_error_data();
	$antwoord    = mm_monitor_smtp_antwoord();
	$formulier   = mm_monitor_formulier_bij_mail();
	$weigeringen = $antwoord['geweigerd'] ? mm_monitor_tel_weigering() : null;

	// Het vangnet: te veel weigeringen achter elkaar is alsnog een storing.
	$geweigerd = null !== $weigeringen && $weigeringen['aantal'] < MM_MONITOR_MAX_WEIGERINGEN;

	$regel = array(
		'tijd'        => current_time( 'Y-m-d H:i:s' ),
		'melding'     => mm_monitor_maskeer_adressen( $fout->get_error_message() ),
		'code'        => $fout->get_error_code(),
		'ontvanger'   => mm_monitor_ontvanger_domein( is_array( $gegevens ) && isset( $gegevens['to'] ) ? $gegevens['to'] : '' ),
		'soort'       => $geweigerd ? 'geweigerd' : 'storing',
		'smtp_code'   => $antwoord['code'],
		'smtp_detail' => $antwoord['detail'],
	);

	mm_monitor_schrijf_log( $regel );

	$vandaag = current_time( 'Y-m-d' );
	$teller  = get_option( MM_MONITOR_OPTIE_TELLER, array() );

	if ( ! is_array( $teller ) || ! isset( $teller['datum'] ) || $teller['datum'] !== $vandaag ) {
		$teller = array(
			'datum'     => $vandaag,
			'fouten'    => 0,
			'verstuurd' => 0,
		);
	}

	// Een geweigerd bericht opent geen storing en laat een openstaande
	// storing zoals hij is.
	if ( $geweigerd ) {
		$verstuurd = isset( $teller['geweigerd_verstuurd'] ) ? (int) $teller['geweigerd_verstuurd'] : 0;

		if ( $verstuurd < MM_MONITOR_MAX_GEWEIGERD_PER_DAG && mm_monitor_verstuur_geweigerd( $regel, $formulier ) ) {
			$teller['geweigerd_verstuurd'] = $verstuurd + 1;
			update_option( MM_MONITOR_OPTIE_TELLER, $teller, false );
		}
		return;
	}

	$teller['fouten']++;

	// De openstaande storing loopt door over de dagen heen, tot er weer een
	// mail lukt. De teller hierboven is alleen voor de dagcap.
	$storing = mm_monitor_storing();

	if ( null === $storing ) {
		// Bij het vangnet horen de eerdere weigeringen bij de storing.
		$storing = array(
			'sinds'  => null === $weigeringen ? time() : $weigeringen['sinds'],
			'fouten' => null === $weigeringen ? 0 : $weigeringen['aantal'] - 1,
			'gemeld' => false,
		);
	}

	$storing['fouten']++;
	$storing['laatste'] = time();

	if ( $teller['verstuurd'] < MM_MONITOR_MAX_PER_DAG ) {
		if ( mm_monitor_verstuur_melding( $regel, $teller['fouten'], 'storing', $formulier, null === $weigeringen ? 0 : $weigeringen['aantal'] ) ) {
			$teller['verstuurd']++;
			$storing['gemeld'] = true;
		}
	}

	update_option( MM_MONITOR_OPTIE_TELLER, $teller, false );
	update_option( MM_MONITOR_OPTIE_STORING, $storing, false );
}

/**
 * De openstaande storing, of null als er geen is.
 *
 * @return array|null Met sinds (Unix-tijd), fouten, gemeld en laatste
 *                    (Unix-tijd van de laatste fout; null bij een storing
 *                    van voor 1.42.0).
 */
function mm_monitor_storing() {
	$storing = get_option( MM_MONITOR_OPTIE_STORING, null );

	if ( ! is_array( $storing ) || ! isset( $storing['sinds'], $storing['fouten'] ) ) {
		return null;
	}

	return array(
		'sinds'   => (int) $storing['sinds'],
		'fouten'  => (int) $storing['fouten'],
		'gemeld'  => ! empty( $storing['gemeld'] ),
		'laatste' => empty( $storing['laatste'] ) ? null : (int) $storing['laatste'],
	);
}

/**
 * Het antwoord van de mailserver op de mail die net mislukte.
 *
 * Kijkt niet naar de tekst van de foutmelding, want die is vertaald.
 *
 * @return array{geweigerd: bool, code: int|null, detail: string} code is
 *         null en detail leeg als er geen SMTP-antwoord te lezen is.
 */
function mm_monitor_smtp_antwoord() {
	$uit = array(
		'geweigerd' => false,
		'code'      => null,
		'detail'    => '',
	);

	$smtp = mm_monitor_smtp();
	$fout = null === $smtp ? null : $smtp->getError();

	if ( ! is_array( $fout ) || empty( $fout['error'] ) ) {
		return $uit;
	}

	// Bij een mislukte verbinding staat hier het foutnummer van het systeem
	// (111, connection refused), en dat is geen SMTP-code.
	$code = isset( $fout['smtp_code'] ) ? (int) $fout['smtp_code'] : 0;
	if ( $code >= 200 && $code <= 599 ) {
		$uit['code'] = $code;
	}

	// PHPMailer haalt de uitgebreide code (5.7.1) uit de tekst; hier weer
	// ervoor. Bij een mislukte verbinding staat de reden zelf in die code.
	$uit['detail'] = mm_monitor_korte_tekst(
		( isset( $fout['smtp_code_ex'] ) ? $fout['smtp_code_ex'] : '' ) . ' ' . ( isset( $fout['detail'] ) ? $fout['detail'] : '' )
	);

	$uit['geweigerd'] = 'DATA END command failed' === $fout['error'] && $code >= 500 && $code <= 599;

	return $uit;
}

/**
 * De SMTP-klasse van de globale $phpmailer, of null als die mail niet via
 * SMTP van PHPMailer ging.
 *
 * @return object|null
 */
function mm_monitor_smtp() {
	global $phpmailer;

	if ( ! is_object( $phpmailer ) || ! isset( $phpmailer->Mailer ) || 'smtp' !== $phpmailer->Mailer || ! method_exists( $phpmailer, 'getSMTPInstance' ) ) {
		return null;
	}

	$smtp = $phpmailer->getSMTPInstance();

	return is_object( $smtp ) && method_exists( $smtp, 'getError' ) ? $smtp : null;
}

/**
 * Aan het begin van elke wp_mail(): haalt de SMTP-fout van een eerdere mail
 * in hetzelfde verzoek weg, zodat die niet bij deze mail wordt geteld.
 *
 * Vergelijken met de vorige fout kan niet: twee mails van één inzending
 * krijgen vaak precies hetzelfde antwoord. PHPMailer heeft geen openbare
 * manier om de fout te wissen, maar turn() vervangt hem door een vaste fout
 * zonder code en stuurt niets naar de server (het commando is daar nooit
 * gemaakt). De openstaande verbinding blijft zo ongemoeid.
 */
add_filter( 'wp_mail', 'mm_monitor_wis_smtp_fout', 1 );

/**
 * @param array $mail Gaat ongewijzigd terug.
 * @return array
 */
function mm_monitor_wis_smtp_fout( $mail ) {
	if ( mm_formuliertest_bezig() ) {
		return $mail;
	}

	$smtp = mm_monitor_smtp();

	if ( null !== $smtp && method_exists( $smtp, 'turn' ) ) {
		$fout = $smtp->getError();
		if ( is_array( $fout ) && ! empty( $fout['error'] ) ) {
			$smtp->turn();
		}
	}

	return $mail;
}

/**
 * Telt een geweigerd bericht en geeft de stand terug. De mails van één
 * inzending (E-mail, E-mail 2 en elk Bcc-adres is een eigen wp_mail()) tellen
 * samen als één weigering, anders is één spambericht al een storing.
 *
 * @return array{aantal: int, sinds: int}
 */
function mm_monitor_tel_weigering() {
	$stand = get_option( MM_MONITOR_OPTIE_WEIGERINGEN, null );
	$stand = array(
		'aantal' => is_array( $stand ) && isset( $stand['aantal'] ) ? (int) $stand['aantal'] : 0,
		'sinds'  => is_array( $stand ) && isset( $stand['sinds'] ) ? (int) $stand['sinds'] : time(),
	);

	$formulier = mm_monitor_formulier_bij_mail();

	if ( null !== $formulier && $formulier['geteld'] && $stand['aantal'] > 0 ) {
		return $stand;
	}

	if ( null !== $formulier ) {
		$formulier['geteld'] = true;
		mm_monitor_formulier( $formulier );
	}

	$stand['aantal']++;
	update_option( MM_MONITOR_OPTIE_WEIGERINGEN, $stand, false );

	return $stand;
}


/* -------------------------------------------------------------------------
 * Het formulier bij de mail
 *
 * Alleen in het geheugen van dit verzoek. Zie de kop van dit bestand voor de
 * hooks van Elementor Pro. Zonder Elementor Pro vuren ze nooit af.
 * ---------------------------------------------------------------------- */

add_filter( 'elementor_pro/forms/record/actions_before', 'mm_monitor_formulier_begin', PHP_INT_MAX );
add_action( 'elementor_pro/forms/actions/after_run', 'mm_monitor_formulier_na_actie' );
add_filter( 'elementor_pro/forms/wp_mail_message', 'mm_monitor_formulier_mail_begin', PHP_INT_MAX );
add_action( 'elementor_pro/forms/mail_sent', 'mm_monitor_formulier_mail_eind', 1, 0 );

/**
 * De inzending die nu wordt verwerkt.
 *
 * @param array|null $zet Om te zetten; zonder waarde alleen lezen.
 * @return array|null Met naam, pagina, inzending (ID, 0 is niet opgeslagen,
 *                    null is wel opgeslagen maar ID onbekend), mailt en
 *                    geteld.
 */
function mm_monitor_formulier( $zet = null ) {
	static $formulier = null;
	if ( null !== $zet ) {
		$formulier = $zet;
	}
	return $formulier;
}

/**
 * Het formulier waar de mail van dit moment bij hoort, of null.
 *
 * @return array|null
 */
function mm_monitor_formulier_bij_mail() {
	$formulier = mm_monitor_formulier();

	return null !== $formulier && $formulier['mailt'] ? $formulier : null;
}

/**
 * Onthoudt de naam en de pagina. De titel komt van de post op de site en
 * niet uit referer_title van Elementor, want dat is een veld dat de bezoeker
 * meestuurt.
 *
 * @param mixed $record Form_Record van Elementor Pro, gaat ongewijzigd terug.
 * @return mixed
 */
function mm_monitor_formulier_begin( $record ) {
	if ( mm_formuliertest_bezig() || ! is_object( $record ) || ! method_exists( $record, 'get_form_settings' ) ) {
		return $record;
	}

	$naam = $record->get_form_settings( 'form_name' );
	if ( ! is_string( $naam ) || '' === trim( $naam ) ) {
		$naam = $record->get_form_settings( 'id' );
	}
	$post = get_post();

	mm_monitor_formulier(
		array(
			'naam'      => mm_monitor_korte_tekst( is_scalar( $naam ) ? $naam : '' ),
			'pagina'    => $post instanceof WP_Post ? mm_monitor_korte_tekst( $post->post_title ) : '',
			'inzending' => 0,
			'mailt'     => false,
			'geteld'    => false,
		)
	);

	return $record;
}

/**
 * Na elke actie: de mail is klaar (ook als die met een exception stopte), en
 * na Inzendingen opslaan is het ID bekend.
 *
 * @param mixed $actie Action_Base van Elementor Pro.
 */
function mm_monitor_formulier_na_actie( $actie ) {
	$formulier = mm_monitor_formulier();

	if ( null === $formulier ) {
		return;
	}

	$formulier['mailt'] = false;

	if ( is_object( $actie ) && method_exists( $actie, 'get_name' ) && 'save-to-database' === $actie->get_name() ) {
		$formulier['inzending'] = mm_monitor_inzending_id( $actie );
	}

	mm_monitor_formulier( $formulier );
}

/**
 * Leest het ID uit de private eigenschap submission_id. Een closure in de
 * scope van de klasse, want Reflection vraagt op PHP 7.4 om setAccessible(),
 * en dat is vanaf PHP 8.5 verouderd.
 *
 * @param object $actie Save_To_Database van Elementor Pro.
 * @return int|null 0 als het opslaan mislukte, null als Elementor Pro het ID
 *                  niet meer op deze plek bewaart.
 */
function mm_monitor_inzending_id( $actie ) {
	if ( ! property_exists( $actie, 'submission_id' ) ) {
		return null;
	}

	$lees = Closure::bind(
		static function ( $actie ) {
			return $actie->submission_id;
		},
		null,
		get_class( $actie )
	);

	return (int) $lees( $actie );
}

/**
 * Vlak voor wp_mail() van de mailactie.
 *
 * @param mixed $inhoud Gaat ongewijzigd terug en wordt niet gelezen.
 * @return mixed
 */
function mm_monitor_formulier_mail_begin( $inhoud ) {
	$formulier = mm_monitor_formulier();

	if ( null !== $formulier && ! mm_formuliertest_bezig() ) {
		$formulier['mailt'] = true;
		mm_monitor_formulier( $formulier );
	}

	return $inhoud;
}

/**
 * Vlak na de laatste wp_mail() van de mailactie.
 */
function mm_monitor_formulier_mail_eind() {
	$formulier = mm_monitor_formulier();

	if ( null !== $formulier ) {
		$formulier['mailt'] = false;
		mm_monitor_formulier( $formulier );
	}
}

/**
 * De regels over het formulier in een melding. Geen ingevulde waarden.
 *
 * @param array|null $formulier Zie mm_monitor_formulier().
 * @return string[]
 */
function mm_monitor_formulier_regels( $formulier ) {
	if ( null === $formulier ) {
		return array();
	}

	$regels = array( '', sprintf( 'Formulier: %s', $formulier['naam'] ) );

	if ( '' !== $formulier['pagina'] ) {
		$regels[] = sprintf( 'Pagina:    %s', $formulier['pagina'] );
	}

	$overzicht = admin_url( 'admin.php?page=e-form-submissions' );

	if ( null === $formulier['inzending'] ) {
		$regels[] = sprintf( 'Inzending: opgeslagen, zoek hem op in %s', $overzicht );
	} elseif ( $formulier['inzending'] > 0 ) {
		$regels[] = sprintf( 'Inzending: %s#/%d', $overzicht, $formulier['inzending'] );
	} else {
		$regels[] = 'Inzending: niet opgeslagen op de site';
	}

	return $regels;
}

/**
 * WordPress vuurt deze actie af zodra wp_mail() een mail heeft afgeleverd
 * bij de mailserver (vanaf WordPress 5.9). Dat gebeurt bij elke mail, dus
 * zonder openstaande storing of weigering wordt er alleen gelezen.
 */
add_action( 'wp_mail_succeeded', 'mm_monitor_verwerk_succes', 10, 0 );

function mm_monitor_verwerk_succes() {

	// De mailroute van de formuliertest is geen herstel.
	if ( mm_formuliertest_bezig() ) {
		return;
	}

	$nu = time();

	if ( $nu - (int) get_option( MM_MONITOR_OPTIE_GELUKT, 0 ) >= MM_MONITOR_GELUKT_INTERVAL ) {
		update_option( MM_MONITOR_OPTIE_GELUKT, $nu, false );
	}

	if ( null !== get_option( MM_MONITOR_OPTIE_WEIGERINGEN, null ) ) {
		delete_option( MM_MONITOR_OPTIE_WEIGERINGEN );
	}

	$storing = mm_monitor_storing();

	if ( null === $storing ) {
		return;
	}

	// Eerst sluiten. delete_option() geeft alleen true als dit verzoek de
	// storing echt weghaalde, zodat twee verzoeken die tegelijk een mail
	// versturen niet allebei een herstelmelding sturen.
	if ( ! delete_option( MM_MONITOR_OPTIE_STORING ) ) {
		return;
	}

	// Niet gemeld, bijvoorbeeld door de dagcap: dan ook geen herstelmelding.
	if ( $storing['gemeld'] ) {
		mm_monitor_verstuur_herstel( $storing, $nu );
	}
}

/**
 * Verstuurt de waarschuwing, of bij de testknop de testmelding.
 *
 * @param array      $regel
 * @param int        $aantal_vandaag
 * @param string     $status      storing of test, voor de kop X-Mediamora-Status.
 * @param array|null $formulier   Zie mm_monitor_formulier().
 * @param int        $weigeringen Aantal weigeringen achter elkaar als het
 *                                vangnet deze storing meldt, anders 0.
 * @return bool
 */
function mm_monitor_verstuur_melding( $regel, $aantal_vandaag, $status = 'storing', $formulier = null, $weigeringen = 0 ) {

	$domein = mm_monitor_domein();

	$onderwerp = sprintf( '[Formuliermonitor] %s', $domein );

	$body   = array();
	$body[] = sprintf( 'Site:     %s', $domein );
	$body[] = sprintf( 'Tijdstip: %s (%s)', $regel['tijd'], wp_timezone_string() );
	$body[] = sprintf( 'Aantal vandaag: %d', $aantal_vandaag );

	if ( '' !== $regel['ontvanger'] ) {
		$body[] = sprintf( 'Ontvanger: %s', $regel['ontvanger'] );
	}

	$body[] = '';
	$body[] = 'Melding van de server:';
	$body[] = $regel['melding'];
	$body   = array_merge( $body, mm_monitor_smtp_regels( $regel ) );

	if ( $weigeringen > 0 ) {
		$body[] = '';
		$body[] = sprintf( 'De mailserver heeft %d berichten achter elkaar geweigerd, zonder gelukte mail ertussen.', $weigeringen );
		$body[] = 'Dat kan een geblokkeerd account of een verzendlimiet zijn.';
	}

	$body   = array_merge( $body, mm_monitor_formulier_regels( $formulier ) );
	$body[] = '';
	$body[] = 'Maximaal een bericht per dag per site.';

	return mm_monitor_mail( $onderwerp, $body, $status );
}

/**
 * Meldt dat de mailserver één bericht heeft geweigerd.
 *
 * @param array      $regel     De logregel.
 * @param array|null $formulier Zie mm_monitor_formulier().
 * @return bool
 */
function mm_monitor_verstuur_geweigerd( $regel, $formulier ) {

	$domein = mm_monitor_domein();

	$body   = array();
	$body[] = sprintf( 'Site:     %s', $domein );
	$body[] = sprintf( 'Tijdstip: %s (%s)', $regel['tijd'], wp_timezone_string() );

	if ( '' !== $regel['ontvanger'] ) {
		$body[] = sprintf( 'Ontvanger: %s', $regel['ontvanger'] );
	}

	$body[] = '';
	$body[] = 'De mailserver heeft een bericht geweigerd, bijvoorbeeld omdat het op spam lijkt.';
	$body[] = 'De verbinding met de mailserver werkte wel, dus dit is geen storing.';
	$body[] = 'De ontvanger heeft dit bericht niet gekregen.';
	$body   = array_merge( $body, mm_monitor_smtp_regels( $regel ), mm_monitor_formulier_regels( $formulier ) );
	$body[] = '';
	$body[] = 'Maximaal een bericht per dag per site over geweigerde mail.';

	return mm_monitor_mail( sprintf( '[Formuliermonitor] %s: bericht geweigerd', $domein ), $body, 'geweigerd' );
}

/**
 * De SMTP-code en de reden van de server, voor zover bekend.
 *
 * @param array $regel De logregel. De testmelding heeft deze velden niet.
 * @return string[]
 */
function mm_monitor_smtp_regels( $regel ) {
	$regels = array();

	if ( ! empty( $regel['smtp_code'] ) ) {
		$regels[] = sprintf( 'SMTP-code: %d', $regel['smtp_code'] );
	}
	if ( ! empty( $regel['smtp_detail'] ) ) {
		$regels[] = sprintf( 'Reden van de server: %s', $regel['smtp_detail'] );
	}

	return $regels ? array_merge( array( '' ), $regels ) : array();
}

/**
 * Meldt dat er weer een mail is gelukt na een storing waarvoor een melding
 * is verstuurd. Telt niet mee voor MM_MONITOR_MAX_PER_DAG: er komt er
 * hooguit één per gemelde storing.
 *
 * @param array $storing Zie mm_monitor_storing().
 * @param int   $nu      Unix-tijd van de geslaagde mail.
 * @return bool
 */
function mm_monitor_verstuur_herstel( $storing, $nu ) {

	$domein = mm_monitor_domein();

	$onderwerp = sprintf( '[Formuliermonitor] %s: hersteld', $domein );

	$body   = array();
	$body[] = sprintf( 'Site:     %s', $domein );
	$body[] = sprintf( 'Eerste fout: %s', wp_date( 'Y-m-d H:i:s', $storing['sinds'] ) );
	$body[] = sprintf( 'Laatste fout: %s', null === $storing['laatste'] ? 'niet bijgehouden' : wp_date( 'Y-m-d H:i:s', $storing['laatste'] ) );
	$body[] = sprintf( 'Eerste gelukte mail daarna: %s (%s)', wp_date( 'Y-m-d H:i:s', $nu ), wp_timezone_string() );
	$body[] = sprintf( 'Aantal fouten: %d', $storing['fouten'] );
	$body[] = '';
	$body[] = 'Er is weer een mail via wp_mail() verstuurd. De storing is gesloten.';
	$body[] = 'Tussen de laatste fout en de eerste gelukte mail is geen mail verstuurd,';
	$body[] = 'dus het is onbekend wanneer het precies weer werkte.';

	return mm_monitor_mail( $onderwerp, $body, 'hersteld' );
}

/**
 * Verstuurt een melding met de kale PHP-mailfunctie.
 *
 * Bewust NIET met wp_mail(): die route is bij een storing juist de kapotte.
 * Door mail() rechtstreeks aan te roepen wordt elke SMTP-plugin,
 * OAuth-koppeling en phpmailer-filter overgeslagen en gaat het bericht
 * langs de mailserver van de hosting zelf de deur uit.
 *
 * Bijkomend voordeel: mislukt deze melding zelf, dan vuurt wp_mail_failed
 * niet opnieuw af en kan er dus geen lus ontstaan. Lukt hij, dan vuurt
 * wp_mail_succeeded ook niet af.
 *
 * @param string   $onderwerp
 * @param string[] $body   Regels van de tekst.
 * @param string   $status storing, geweigerd, hersteld, test of
 *                         formuliertest-mislukt.
 * @return bool
 */
function mm_monitor_mail( $onderwerp, $body, $status ) {

	if ( ! function_exists( 'mail' ) ) {
		return false;
	}

	$domein   = mm_monitor_domein();
	$afzender = 'no-reply@' . $domein;

	/*
	 * X-Mediamora-Monitor is de vaste kop om in de mailbox op te filteren.
	 * Die verandert nooit, ook niet als het onderwerp ooit anders wordt
	 * geformuleerd. Filter daarop en niet op de tekst van het onderwerp.
	 * X-Mediamora-Status zegt wat voor melding het is: storing, geweigerd,
	 * hersteld, test of formuliertest-mislukt.
	 */
	$headers = array(
		'From: Formuliermonitor ' . $domein . ' <' . $afzender . '>',
		'Reply-To: ' . MM_MONITOR_ONTVANGER,
		'Content-Type: text/plain; charset=UTF-8',
		'X-Mediamora-Monitor: 1',
		'X-Mediamora-Status: ' . $status,
		'X-Mediamora-Site: ' . $domein,
		'X-Mailer: Mediamora Toolkit ' . MM_TOOLKIT_VERSIE,
	);

	return @mail(
		MM_MONITOR_ONTVANGER,
		$onderwerp,
		implode( "\n", $body ),
		implode( "\r\n", $headers ),
		'-f' . $afzender
	);
}

/**
 * Het domein van deze site, zonder www.
 *
 * @return string
 */
function mm_monitor_domein() {
	$host = wp_parse_url( home_url(), PHP_URL_HOST );
	$host = is_string( $host ) ? $host : 'onbekend';

	return preg_replace( '/^www\./i', '', $host );
}

/**
 * Alleen de domeinen van de ontvanger(s), zonder naam of adres ervoor.
 * wp_mail geeft 'to' door als lijst, maar een losse string met komma's
 * kan ook, net als de vorm "Naam <adres@domein.nl>".
 *
 * @param string|array $to
 * @return string Bijvoorbeeld "@gmail.com, @mediamora.nl", of leeg.
 */
function mm_monitor_ontvanger_domein( $to ) {
	$adressen = is_array( $to ) ? $to : explode( ',', (string) $to );
	$domeinen = array();

	foreach ( $adressen as $adres ) {
		if ( preg_match( '/@([^\s>@]+)\s*>?\s*$/', trim( (string) $adres ), $m ) ) {
			$domeinen[] = '@' . strtolower( $m[1] );
		}
	}

	return implode( ', ', array_unique( $domeinen ) );
}

/**
 * Vervangt in een tekst het deel van elk e-mailadres voor de @ door ***,
 * zodat alleen het domein overblijft.
 *
 * @param string $tekst
 * @return string
 */
function mm_monitor_maskeer_adressen( $tekst ) {
	return (string) preg_replace( '/[a-z0-9._%+\'-]+@([a-z0-9-]+(?:\.[a-z0-9-]+)*\.[a-z]{2,})/i', '***@$1', (string) $tekst );
}

/**
 * Een tekst van buiten als platte tekst op één regel, zonder adressen en
 * hooguit 200 tekens. Eerst maskeren en dan pas afkappen, anders blijft een
 * adres dat over de grens loopt half staan. Ongeldige UTF-8 gaat eruit, want
 * daarmee kan het log niet worden opgeslagen.
 *
 * @param string $tekst
 * @return string
 */
function mm_monitor_korte_tekst( $tekst ) {
	$tekst = mm_monitor_maskeer_adressen( wp_check_invalid_utf8( (string) $tekst, true ) );

	// "<***@voorbeeld.nl>" is geen HTML; zonder de haken blijft het staan.
	$tekst = preg_replace( '/<(\*\*\*@[^<>\s]+)>/', '$1', $tekst );
	$tekst = trim( preg_replace( '/[\s\x00-\x1F\x7F]+/u', ' ', wp_strip_all_tags( $tekst ) ) );

	return function_exists( 'mb_substr' ) ? mb_substr( $tekst, 0, 200, 'UTF-8' ) : wp_check_invalid_utf8( substr( $tekst, 0, 200 ), true );
}

/**
 * Houdt de laatste fouten lokaal bij, zodat je achteraf kunt terugkijken
 * ook als de melding zelf niet is aangekomen.
 *
 * @param array $regel
 */
function mm_monitor_schrijf_log( $regel ) {
	$log = get_option( MM_MONITOR_OPTIE_LOG, array() );

	if ( ! is_array( $log ) ) {
		$log = array();
	}

	// Oudere regels bevatten nog het onderwerp van de mail of volledige
	// adressen in de melding. Dat gaat er bij de eerstvolgende fout alsnog uit.
	foreach ( $log as $i => $oud ) {
		if ( is_array( $oud ) ) {
			unset( $log[ $i ]['onderwerp'] );
			if ( isset( $oud['melding'] ) ) {
				$log[ $i ]['melding'] = mm_monitor_maskeer_adressen( $oud['melding'] );
			}
		}
	}

	array_unshift( $log, $regel );
	$log = array_slice( $log, 0, MM_MONITOR_LOG_MAX );

	update_option( MM_MONITOR_OPTIE_LOG, $log, false );
}

/**
 * Testknop: stuurt een testmelding om te controleren of die bij Mediamora
 * aankomt. De link staat bij de Formuliermonitor onder Instellingen >
 * Mediamora Toolkit, tabblad Mediamora, en draagt een nonce, zodat een link van buitenaf geen
 * mail kan laten versturen namens een ingelogde beheerder.
 */
function mm_monitor_test_url() {
	return wp_nonce_url( add_query_arg( 'mm_monitor_test', '1', admin_url( '/' ) ), 'mm_monitor_test' );
}

add_action( 'admin_init', 'mm_monitor_test' );

function mm_monitor_test() {

	// De link staat op het tabblad Mediamora, dus alleen voor Mediamora.
	if ( empty( $_GET['mm_monitor_test'] ) || ! current_user_can( 'manage_options' ) || ! mm_toolkit_mediamora_gebruiker() ) {
		return;
	}

	// Zonder geldige nonce niets versturen. Een oud adres zonder nonce, of een
	// verlopen link, krijgt een knop met een verse link in plaats van een mail.
	if ( empty( $_GET['_wpnonce'] ) || ! wp_verify_nonce( sanitize_key( wp_unslash( $_GET['_wpnonce'] ) ), 'mm_monitor_test' ) ) {
		wp_die(
			'<p>Deze link om een testmelding te sturen is niet (meer) geldig.</p>'
				. '<p><a class="button button-primary" href="' . esc_url( mm_monitor_test_url() ) . '">Testmelding sturen</a></p>',
			'Formuliermonitor',
			array( 'response' => 403 )
		);
	}

	$regel = array(
		'tijd'      => current_time( 'Y-m-d H:i:s' ),
		'melding'   => 'Dit is een testmelding, er is niets kapot.',
		'code'      => 'test',
		'ontvanger' => mm_monitor_ontvanger_domein( MM_MONITOR_ONTVANGER ),
	);

	$gelukt = mm_monitor_verstuur_melding( $regel, 0, 'test' );

	wp_die(
		$gelukt
			? 'Testmelding verstuurd naar ' . esc_html( MM_MONITOR_ONTVANGER ) . '. Controleer de mailbox.'
			: 'De testmelding kon niet verstuurd worden. Op deze hosting werkt de mailfunctie van de server niet.',
		'Formuliermonitor',
		array( 'response' => 200 )
	);
}


/* -------------------------------------------------------------------------
 * Status voor het MainWP-dashboard
 * ---------------------------------------------------------------------- */

/**
 * De status van de monitor voor de sync met MainWP, zie includes/mainwp.php.
 * Tijden als ISO 8601 met de tijdzone van de site. Geen onderwerpen en geen
 * volledige adressen: de logregels gaan nog een keer door de maskering,
 * want regels van voor 1.16.0 kunnen nog adressen bevatten. soort en
 * smtp_code zijn null bij regels van voor 1.42.0. De reden van de server
 * gaat niet mee.
 *
 * @return array
 */
function mm_monitor_sync_status() {
	$storing = mm_monitor_storing();
	$log     = get_option( MM_MONITOR_OPTIE_LOG, array() );
	$gelukt  = (int) get_option( MM_MONITOR_OPTIE_GELUKT, 0 );

	$regels = array();
	foreach ( array_slice( is_array( $log ) ? $log : array(), 0, 5 ) as $oud ) {
		if ( ! is_array( $oud ) ) {
			continue;
		}
		$regels[] = array(
			'tijd'      => mm_monitor_iso_lokaal( isset( $oud['tijd'] ) ? $oud['tijd'] : '' ),
			'code'      => mm_monitor_maskeer_adressen( isset( $oud['code'] ) ? $oud['code'] : '' ),
			'melding'   => mm_monitor_maskeer_adressen( isset( $oud['melding'] ) ? $oud['melding'] : '' ),
			'ontvanger' => mm_monitor_maskeer_adressen( isset( $oud['ontvanger'] ) ? $oud['ontvanger'] : '' ),
			'soort'     => isset( $oud['soort'] ) ? (string) $oud['soort'] : null,
			'smtp_code' => isset( $oud['smtp_code'] ) ? (int) $oud['smtp_code'] : null,
		);
	}

	return array(
		'storing'                => null === $storing ? null : array(
			'sinds'  => wp_date( DATE_ATOM, $storing['sinds'] ),
			'fouten' => $storing['fouten'],
			'gemeld' => $storing['gemeld'],
		),
		'laatste_fout'           => $regels ? $regels[0]['tijd'] : null,
		'laatste_geslaagde_mail' => $gelukt > 0 ? wp_date( DATE_ATOM, $gelukt ) : null,
		'log'                    => $regels,
	);
}

/**
 * Een tijd uit het log (current_time, dus in de tijdzone van de site) als
 * ISO 8601 met die tijdzone erbij.
 *
 * @param string $tijd Bijvoorbeeld "2026-11-27 14:05:00".
 * @return string|null
 */
function mm_monitor_iso_lokaal( $tijd ) {
	$datum = date_create_immutable_from_format( 'Y-m-d H:i:s', (string) $tijd, wp_timezone() );

	return $datum ? $datum->format( DATE_ATOM ) : null;
}


/**
 * Opruimen bij verwijderen van de plugin, bijvoorbeeld als een klant
 * zijn onderhoudspakket opzegt.
 */
function mm_monitor_opruimen() {
	delete_option( MM_MONITOR_OPTIE_TELLER );
	delete_option( MM_MONITOR_OPTIE_LOG );
	delete_option( MM_MONITOR_OPTIE_STORING );
	delete_option( MM_MONITOR_OPTIE_GELUKT );
	delete_option( MM_MONITOR_OPTIE_WEIGERINGEN );
	delete_option( MM_FORMULIERTEST_OPTIE );
	delete_option( MM_FORMULIERTEST_MAAND );
	delete_option( MM_FORMULIERTEST_SLOT );
	delete_option( MM_FORMULIERTEST_POGINGEN );
	wp_unschedule_hook( MM_FORMULIERTEST_HOOK );
}

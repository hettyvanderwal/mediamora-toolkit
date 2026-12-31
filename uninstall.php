<?php
/**
 * Mediamora Toolkit, opruimen bij het verwijderen van de plugin.
 *
 * WordPress laadt alleen dit bestand, niet de rest van de plugin. De lijst
 * met modules en de .htaccess-blokken komen daarom uit includes/.
 *
 * De losse versies van de modules gebruiken dezelfde opties, bestanden en
 * meta. Staat de losse versie van een module nog op de site, als plugin of
 * mu-plugin en actief of niet, dan blijft alles van die module staan.
 */

if ( ! defined( 'WP_UNINSTALL_PLUGIN' ) ) {
	exit;
}

// Bij wp plugin uninstall --deactivate is de plugin in hetzelfde verzoek al
// geladen, en staat de constante er al.
if ( ! defined( 'MM_TOOLKIT_MAP' ) ) {
	define( 'MM_TOOLKIT_MAP', __DIR__ );
}

require_once MM_TOOLKIT_MAP . '/includes/modules.php';
require_once MM_TOOLKIT_MAP . '/includes/htaccess.php';

/**
 * Verwijdert een logmap van de anti-spam met alles erin. Er komen daar
 * alleen losse bestanden in; staat er toch een submap, dan blijft de map
 * staan in plaats van dat we gaan graven.
 *
 * @param string $dir Absoluut pad zonder slash aan het eind.
 * @return bool True als de map daarna weg is.
 */
function mm_toolkit_uninstall_logmap_weg( $dir ) {

	if ( ! is_dir( $dir ) ) {
		return true;
	}

	$inhoud = @scandir( $dir );

	if ( false === $inhoud ) {
		return false;
	}

	foreach ( array_diff( $inhoud, array( '.', '..' ) ) as $bestand ) {
		$pad = $dir . '/' . $bestand;
		if ( is_dir( $pad ) && ! is_link( $pad ) ) {
			return false;
		}
		// Semgrep unlink-use: alleen bestanden uit de eigen logmap; mappen en links worden hierboven al overgeslagen.
		// phpcs:ignore WordPress.WP.AlternativeFunctions.unlink_unlink -- Eigen bestand in de eigen logmap; direct, zodat het ook werkt als WP_Filesystem om FTP-gegevens zou vragen.
		@unlink( $pad ); // nosemgrep: php.lang.security.unlink-use.unlink-use
	}

	// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_rmdir -- Eigen bestand in de eigen logmap; direct, zodat het ook werkt als WP_Filesystem om FTP-gegevens zou vragen.
	@rmdir( $dir );
	clearstatcache( true, $dir );

	return ! is_dir( $dir );
}

/**
 * Ruimt de opties, transients, cron-events en meta van één site op.
 *
 * @param bool[] $los Per modulesleutel: staat de losse versie er nog?
 */
function mm_toolkit_uninstall_site( $los ) {
	global $wpdb;

	delete_option( 'mm_toolkit_modules' );
	delete_option( 'mm_toolkit_onderhoudsklant' );
	delete_option( 'mm_tijdelijke_accounts_mail' );
	delete_option( 'mm_toolkit_afbeeldingstitels_stand' );
	delete_option( 'mm_toolkit_email_afschermen_stand' );
	delete_option( 'mm_font_preload_kop' );
	delete_option( 'mm_nieuwsbrief_vinkje_meldingen' );
	delete_transient( 'mm_font_preload' );

	// Persoon in schema: geen losse versie in een bestand, dus altijd opruimen.
	delete_option( 'mm_schema_persoon' );
	delete_option( 'mm_schema_persoon_bezet' );
	delete_transient( 'mm_toolkit_release' );
	delete_option( 'mm_toolkit_release_laatst' );
	delete_transient( 'mm_toolkit_preview_htaccess_fout' );

	// Alleen van de toolkit; de losse AI-bots kent deze instelling niet.
	delete_option( 'mm_toolkit_aibots_cache' );
	delete_transient( 'mm_toolkit_aibots_htaccess_fout' );

	if ( ! $los['alt_teksten'] ) {
		foreach ( array( '_mm_alt_bron', '_mm_alt_index', '_mm_alt_datum' ) as $sleutel ) {
			delete_metadata( 'post', 0, $sleutel, '', true );
		}
	}

	if ( ! $los['preview_link'] ) {
		delete_option( 'mm_preview_key' );
	}

	if ( ! $los['anti_spam'] ) {

		wp_clear_scheduled_hook( 'mediamora_antispam_report' );
		wp_clear_scheduled_hook( 'mediamora_antispam_nearmiss_alert' );
		wp_clear_scheduled_hook( 'mediamora_antispam_prune_logs' );

		// Eerst de map, dan pas de optie met de naam. Lukt het weghalen niet,
		// dan blijft de optie staan, zodat nog te vinden is waar de map met
		// inzendingen staat. Een naam die niet klopt kan niet van ons zijn,
		// dus daar wordt niets weggegooid.
		$naam = get_option( 'mediamora_antispam_log_dir', '' );
		$weg  = true;
		if ( is_string( $naam ) && preg_match( '/^mediamora-antispam-[a-z0-9]{8,32}$/', $naam ) ) {
			$weg = mm_toolkit_uninstall_logmap_weg( WP_CONTENT_DIR . '/uploads/' . $naam );
		}
		if ( $weg ) {
			delete_option( 'mediamora_antispam_log_dir' );
		}

		delete_option( 'mediamora_antispam_settings' );
		delete_option( 'mediamora_antispam_last_report' );
		delete_option( 'mediamora_antispam_last_nearmiss_alert' );
		delete_option( 'mediamora_antispam_last_debug_prune' );
	}

	if ( ! $los['formuliermonitor'] ) {
		delete_option( 'mm_monitor_teller' );
		delete_option( 'mm_monitor_log' );
		delete_option( 'mm_monitor_storing' );
		delete_option( 'mm_monitor_laatst_gelukt' );
		delete_option( 'mm_monitor_weigeringen' );
	}

	if ( ! $los['ai_bots'] ) {
		wp_clear_scheduled_hook( 'mm_aibots_opschonen' );
		$namen = $wpdb->get_col(
			"SELECT option_name FROM {$wpdb->options} WHERE option_name LIKE 'mm\\_aibots\\_%'"
		);
		foreach ( (array) $namen as $naam ) {
			delete_option( $naam );
		}
	}

	// Alleen het event. De user meta blijft altijd staan: worden die weggehaald
	// bij verwijderen en opnieuw installeren, dan worden de tijdelijke accounts
	// stil vaste accounts, en dat is precies wat de module moet voorkomen.
	if ( ! $los['tijdelijke_accounts'] ) {
		wp_unschedule_hook( 'mm_tijdelijke_accounts_opruimen' );
	}

	// AI-bots: de controle van de herkomst (1.36.0) kent de losse versie niet,
	// dus altijd opruimen: het event, de IP-lijsten, de logs met controle en
	// de korte cache van reverse DNS per IP-adres. De oude logs en de
	// bezoekers gaan hierboven mee als de losse versie er niet staat.
	wp_unschedule_hook( 'mm_aibots_iplijsten_ophalen' );
	delete_option( 'mm_aibots_iplijsten' );
	delete_transient( 'mm_aibots_dns_teller' );
	$namen = $wpdb->get_col(
		"SELECT option_name FROM {$wpdb->options} WHERE option_name LIKE 'mm\\_aibots\\_crawl\\_%' OR option_name LIKE '\\_transient\\_mm\\_aibots\\_ip\\_%' OR option_name LIKE '\\_transient\\_timeout\\_mm\\_aibots\\_ip\\_%'"
	);
	foreach ( (array) $namen as $naam ) {
		delete_option( $naam );
	}

	// Afsluiten op einddatum: geen losse versie, dus altijd opruimen. Draait
	// ook als de module zichzelf aan het eind verwijdert.
	wp_unschedule_hook( 'mm_einddatum_controle' );
	wp_unschedule_hook( 'mm_einddatum_vervolg' );
	delete_option( 'mm_einddatum' );
	delete_option( 'mm_einddatum_stand' );
	delete_transient( 'mm_einddatum_slot' );
	$namen = $wpdb->get_col(
		"SELECT option_name FROM {$wpdb->options} WHERE option_name LIKE '\\_transient\\_mm\\_einddatum\\_proef\\_%' OR option_name LIKE '\\_transient\\_timeout\\_mm\\_einddatum\\_proef\\_%'"
	);
	foreach ( (array) $namen as $naam ) {
		delete_option( $naam );
	}

	// Elementor-templates: CSS vooraan: geen losse versie, dus altijd opruimen.
	delete_option( 'mm_toolkit_template_css_stand' );
	delete_option( 'mm_template_css_versie' );
	delete_option( 'mm_template_css_laatste' );
	$namen = $wpdb->get_col(
		"SELECT option_name FROM {$wpdb->options} WHERE option_name LIKE '\\_transient\\_mm\\_template\\_css\\_%' OR option_name LIKE '\\_transient\\_timeout\\_mm\\_template\\_css\\_%'"
	);
	foreach ( (array) $namen as $naam ) {
		delete_option( $naam );
	}

	// Kleurprofiel: _mm_p3_omgezet blijft staan. De bestanden zelf zijn blijvend
	// omgerekend, en dat blijft waar zonder de toolkit.
	delete_option( 'mm_kleurprofiel_laatste' );
	delete_metadata( 'post', 0, '_mm_p3_bezig', '', true );

	// Formuliertest: de losse Formuliermonitor kent hem niet, dus altijd opruimen.
	wp_unschedule_hook( 'mm_formuliertest_maandelijks' );
	delete_option( 'mm_formuliertest_laatste' );
	delete_option( 'mm_formuliertest_maand' );
	delete_option( 'mm_formuliertest_slot' );
	delete_option( 'mm_formuliertest_pogingen' );

	// Verweesde meta: geen losse versie, dus altijd opruimen.
	wp_unschedule_hook( 'mm_meta_opruimen_wekelijks' );
	wp_unschedule_hook( 'mm_meta_opruimen_vervolg' );
	delete_option( 'mm_meta_opruimen_laatste' );
	delete_option( 'mm_meta_opruimen_telling' );
	delete_option( 'mm_meta_opruimen_slot' );

	// Instagram-feed: geen losse versie, dus altijd opruimen, ook de foto's.
	wp_unschedule_hook( 'mm_instagram_ophalen' );
	delete_option( 'mm_instagram_instellingen' );
	delete_option( 'mm_instagram_feed' );
	delete_option( 'mm_instagram_status' );
	delete_transient( 'mm_instagram_slot' );
	$mm_ig_uploads = wp_upload_dir( null, false );
	if ( ! empty( $mm_ig_uploads['basedir'] ) ) {
		mm_toolkit_uninstall_logmap_weg( trailingslashit( $mm_ig_uploads['basedir'] ) . 'mediamora-instagram' );
	}

	// Cookies: video en Analytics: geen losse versie, dus altijd opruimen.
	delete_option( 'mm_cookie_toestemming' );
	delete_option( 'mm_toolkit_cookie_toestemming_stand' );

	// Alleen de instellingen en de productmeta (de soort, en het vinkje van
	// 1.6.0). _mm_withdrawal_waiver en _mm_service_consent op bestellingen
	// blijven altijd staan: dat is het bewijs van de instemming.
	if ( ! $los['withdrawal_waiver'] ) {
		delete_option( 'mm_withdrawal_waiver_settings' );
		delete_metadata( 'post', 0, '_mm_withdrawal_type', '', true );
		delete_metadata( 'post', 0, '_mm_withdrawal_waiver_applies', '', true );
	}
}

// Staat de losse versie van een module nog op de site? Anders dan
// mm_toolkit_losse_versie() telt hier ook een plugin die niet actief is.
//
// Het merkteken telt hier niet mee. Wordt de plugin in hetzelfde verzoek
// gedeactiveerd en verwijderd, dan zijn de modules van de toolkit zelf nog
// geladen en vindt de controle hun eigen functies, waardoor er niets werd
// opgeruimd. Een losse versie staat altijd als bestand op de site, en dat
// vangt mm_toolkit_los_bestand_aanwezig() al.
$mm_toolkit_los = array();
foreach ( mm_toolkit_modules() as $mm_toolkit_sleutel => $mm_toolkit_module ) {
	$mm_toolkit_los[ $mm_toolkit_sleutel ] = mm_toolkit_los_bestand_aanwezig( $mm_toolkit_module );
}

if ( is_multisite() ) {
	foreach ( get_sites( array( 'fields' => 'ids', 'number' => 0 ) ) as $mm_toolkit_site ) {
		switch_to_blog( $mm_toolkit_site );
		mm_toolkit_uninstall_site( $mm_toolkit_los );
		restore_current_blog();
	}
} else {
	mm_toolkit_uninstall_site( $mm_toolkit_los );
}

// De vaste logmap van voor 1.1.0 is er maar één voor de hele installatie.
if ( ! $mm_toolkit_los['anti_spam'] ) {
	mm_toolkit_uninstall_logmap_weg( WP_CONTENT_DIR . '/uploads/mediamora-antispam' );
}

// Normaal al weg bij het deactiveren. Eén .htaccess voor de hele installatie.
mm_toolkit_preview_cache_bijwerken( false );
mm_toolkit_aibots_cache_bijwerken( false );

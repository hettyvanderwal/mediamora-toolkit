<?php
/**
 * Mediamora Toolkit, testgevallen voor de controle van de herkomst in de
 * module AI-bots (1.36.0): herkennen van namen en tokens, scans, CIDR voor
 * IPv4 en IPv6, het lezen van de IP-lijsten, de drie statussen, reverse DNS
 * met cache en limiet, en de opbouw van het nieuwe log. Sinds 1.36.1 ook
 * Claude-User en Claude-SearchBot als niet te controleren, en de eenmalige
 * omzetting van hun onbevestigde hits in de bestaande logs.
 *
 * Draait los van WordPress, alleen vanaf de opdrachtregel:
 *   php tests/ai-bots-controle.php
 * Geeft exitcode 1 als er een geval misgaat.
 */

if ( 'cli' !== PHP_SAPI ) {
	exit;
}

define( 'ABSPATH', __DIR__ . '/' );

// Het modulebestand roept bij het laden alleen add_action aan.
function add_action() {}

$GLOBALS['opties']     = array();
$GLOBALS['transients'] = array();
$GLOBALS['vandaag']    = '2026-12-07 10:00:00';

function get_option( $naam, $standaard = false ) {
	return array_key_exists( $naam, $GLOBALS['opties'] ) ? $GLOBALS['opties'][ $naam ] : $standaard;
}
function update_option( $naam, $waarde ) {
	$GLOBALS['opties'][ $naam ] = $waarde;
	return true;
}
function get_transient( $naam ) {
	return array_key_exists( $naam, $GLOBALS['transients'] ) ? $GLOBALS['transients'][ $naam ] : false;
}
function set_transient( $naam, $waarde ) {
	$GLOBALS['transients'][ $naam ] = $waarde;
	return true;
}
function wp_salt() {
	return 'zout';
}
function wp_date( $formaat, $moment = null ) {
	return date( $formaat, null === $moment ? strtotime( $GLOBALS['vandaag'] ) : $moment );
}
function wp_unslash( $waarde ) {
	return is_string( $waarde ) ? stripslashes( $waarde ) : $waarde;
}
function wp_parse_url( $url, $deel = -1 ) {
	return parse_url( $url, $deel );
}
function wp_strip_all_tags( $tekst ) {
	return trim( preg_replace( '@<[^>]*>@', '', (string) $tekst ) );
}

// Alleen voor mm_aibots_crawl_bijwerken(): geeft alle optienamen, de
// functie filtert zelf op de maandlogs.
class Nep_Wpdb {
	public $options = 'wp_options';
	public function get_col() {
		return array_keys( $GLOBALS['opties'] );
	}
}
$GLOBALS['wpdb'] = new Nep_Wpdb();

require dirname( __DIR__ ) . '/modules/ai-bots.php';

$fouten = 0;

function verwacht( $omschrijving, $gekregen, $verwacht ) {
	global $fouten;
	if ( $gekregen === $verwacht ) {
		echo "ok   $omschrijving\n";
		return;
	}
	$fouten++;
	echo "FOUT $omschrijving: verwacht " . var_export( $verwacht, true ) . ', kreeg ' . var_export( $gekregen, true ) . "\n";
}

/* Namen en tokens herkennen */

$ua = array(
	'gptbot'     => 'Mozilla/5.0 AppleWebKit/537.36 (KHTML, like Gecko; compatible; GPTBot/1.2; +https://openai.com/gptbot)',
	'chatgpt'    => 'Mozilla/5.0 AppleWebKit/537.36 (KHTML, like Gecko); compatible; ChatGPT-User/1.0; +https://openai.com/bot',
	'applebot'   => 'Mozilla/5.0 (Macintosh; Intel Mac OS X 10_15_5) AppleWebKit/605.1.15 (KHTML, like Gecko) Version/13.1.1 Safari/605.1.15 (Applebot/0.1; +http://www.apple.com/go/applebot)',
	'apple_ext'  => 'Mozilla/5.0 (compatible; Applebot-Extended/0.1; +http://www.apple.com/go/applebot)',
	'google_ext' => 'Mozilla/5.0 (compatible; Google-Extended)',
	'googlebot'  => 'Mozilla/5.0 (Linux; Android 6.0.1; Nexus 5X Build/MMB29P) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/131.0.0.0 Mobile Safari/537.36 (compatible; Googlebot/2.1; +http://www.google.com/bot.html)',
	'bingbot'    => 'Mozilla/5.0 AppleWebKit/537.36 (KHTML, like Gecko; compatible; bingbot/2.0; +http://www.bing.com/bingbot.htm) Chrome/131.0.0.0 Safari/537.36',
	'pplx_user'  => 'Mozilla/5.0 AppleWebKit/537.36 (KHTML, like Gecko; compatible; Perplexity-User/1.0; +https://perplexity.ai/perplexity-user)',
	'pplx_bot'   => 'Mozilla/5.0 AppleWebKit/537.36 (KHTML, like Gecko; compatible; PerplexityBot/1.0; +https://perplexity.ai/perplexitybot)',
	'meta'       => 'meta-externalagent/1.1 (+https://developers.facebook.com/docs/sharing/webmasters/crawler)',
	'browser'    => 'Mozilla/5.0 (Macintosh; Intel Mac OS X 10_15_7) AppleWebKit/537.36 Chrome/131 Safari/537.36',
);

verwacht( 'GPTBot', mm_aibots_herken( $ua['gptbot'] ), array( 'bot', 'GPTBot' ) );
verwacht( 'ChatGPT-User, niet GPTBot', mm_aibots_herken( $ua['chatgpt'] ), array( 'bot', 'ChatGPT-User' ) );
verwacht( 'Applebot', mm_aibots_herken( $ua['applebot'] ), array( 'bot', 'Applebot' ) );
verwacht( 'Applebot-Extended is een token, geen Applebot', mm_aibots_herken( $ua['apple_ext'] ), array( 'token', 'Applebot-Extended' ) );
verwacht( 'Google-Extended is een token', mm_aibots_herken( $ua['google_ext'] ), array( 'token', 'Google-Extended' ) );
verwacht( 'Googlebot smartphone', mm_aibots_herken( $ua['googlebot'] ), array( 'bot', 'Googlebot' ) );
verwacht( 'bingbot in kleine letters', mm_aibots_herken( $ua['bingbot'] ), array( 'bot', 'Bingbot' ) );
verwacht( 'Perplexity-User', mm_aibots_herken( $ua['pplx_user'] ), array( 'bot', 'Perplexity-User' ) );
verwacht( 'PerplexityBot', mm_aibots_herken( $ua['pplx_bot'] ), array( 'bot', 'PerplexityBot' ) );
verwacht( 'meta-externalagent', mm_aibots_herken( $ua['meta'] ), array( 'bot', 'meta-externalagent' ) );
verwacht( 'Googlebot-Image is geen Googlebot', mm_aibots_herken( 'Googlebot-Image/1.0' ), array() );
verwacht( 'NotGPTBot is geen GPTBot', mm_aibots_herken( 'NotGPTBot/1.0' ), array() );
verwacht( 'gewone browser', mm_aibots_herken( $ua['browser'] ), array() );
verwacht( 'tokens niet in de lijst', array_intersect( mm_aibots_lijst(), mm_aibots_tokens() ), array() );
verwacht( 'cache: geen ijkpunten', array_values( array_intersect( mm_aibots_cache_bots(), array( 'Googlebot', 'Bingbot' ) ) ), array() );
verwacht( 'cache: tokens wel, zodat het nep-totaal compleet is', array_values( array_intersect( array( 'Google-Extended', 'Applebot-Extended' ), mm_aibots_cache_bots() ) ), array( 'Google-Extended', 'Applebot-Extended' ) );
verwacht( 'cache: geen dubbele namen', count( mm_aibots_cache_bots() ), count( array_unique( mm_aibots_cache_bots() ) ) );
verwacht( 'cache: Applebot en ChatGPT-User wel', array_values( array_intersect( array( 'ChatGPT-User', 'Applebot' ), mm_aibots_cache_bots() ) ), array( 'ChatGPT-User', 'Applebot' ) );
foreach ( mm_aibots_lijst() as $naam ) {
	if ( ! isset( mm_aibots_controle()[ $naam ] ) ) {
		verwacht( "controle bekend voor $naam", false, true );
	}
	foreach ( mm_aibots_controle()[ $naam ]['lijsten'] ?? array() as $sleutel ) {
		if ( ! isset( mm_aibots_bronlijsten()[ $sleutel ] ) ) {
			verwacht( "lijst $sleutel bestaat", false, true );
		}
	}
}

/* Scans */

$scans = array(
	'/.env', '/laravel../.env', '/server.key', '/cgi-bin/php-cgi', '/....//proc/self/environ', '/wrangler.toml',
	'/.firebaserc', '/.git/config', '/wp-config.php.bak', '/xmlrpc.php', '/wp-login.php', '/%2e%2e/%2e%2e/etc/passwd',
	'/%252e%252e/x', '/backup.sql', '/.aws/credentials', '/docker-compose.yml', '/phpinfo', '/app/.env.production',
	'/index.php/../../etc', '/shell.PHP',
);
foreach ( $scans as $pad ) {
	verwacht( "scan: $pad", mm_aibots_is_scan( $pad ), true );
}
$geen_scans = array( '/', '/over', '/contact', '/over/', '/index.php', '/robots.txt', '/.well-known/security.txt', '/sitemap_index.xml', '/llms.txt', '/blog/inspecties-en-inventarisaties/', '/wp-content/uploads/folder.pdf' );
foreach ( $geen_scans as $pad ) {
	verwacht( "geen scan: $pad", mm_aibots_is_scan( $pad ), false );
}

/* CIDR */

verwacht( 'IPv4 in /24', mm_aibots_ip_in_bereik( '20.171.207.12', '20.171.207.0/24' ), true );
verwacht( 'IPv4 net buiten /24', mm_aibots_ip_in_bereik( '20.171.208.1', '20.171.207.0/24' ), false );
verwacht( 'IPv4 eerste van /27', mm_aibots_ip_in_bereik( '17.241.208.160', '17.241.208.160/27' ), true );
verwacht( 'IPv4 laatste van /27', mm_aibots_ip_in_bereik( '17.241.208.191', '17.241.208.160/27' ), true );
verwacht( 'IPv4 net na /27', mm_aibots_ip_in_bereik( '17.241.208.192', '17.241.208.160/27' ), false );
verwacht( 'IPv4 net voor /27', mm_aibots_ip_in_bereik( '17.241.208.159', '17.241.208.160/27' ), false );
verwacht( 'IPv4 /32', mm_aibots_ip_in_bereik( '18.97.9.96', '18.97.9.96/32' ), true );
verwacht( 'IPv4 /32 ander adres', mm_aibots_ip_in_bereik( '18.97.9.97', '18.97.9.96/32' ), false );
verwacht( 'los adres zonder prefix (Amazon)', mm_aibots_ip_in_bereik( '184.192.236.194', '184.192.236.194' ), true );
verwacht( 'IPv4 /0', mm_aibots_ip_in_bereik( '1.2.3.4', '0.0.0.0/0' ), true );
verwacht( 'IPv6 in /64', mm_aibots_ip_in_bereik( '2001:4860:4801:10::abcd', '2001:4860:4801:10::/64' ), true );
verwacht( 'IPv6 buiten /64', mm_aibots_ip_in_bereik( '2001:4860:4801:11::1', '2001:4860:4801:10::/64' ), false );
verwacht( 'IPv6 /56', mm_aibots_ip_in_bereik( '2600:1f28:365:80ff::1', '2600:1f28:365:8000::/56' ), true );
verwacht( 'IPv6 net buiten /56', mm_aibots_ip_in_bereik( '2600:1f28:365:8100::1', '2600:1f28:365:8000::/56' ), false );
verwacht( 'IPv4 nooit in IPv6-bereik', mm_aibots_ip_in_bereik( '1.2.3.4', '::/0' ), false );
verwacht( 'IPv6 nooit in IPv4-bereik', mm_aibots_ip_in_bereik( '2001:db8::1', '0.0.0.0/0' ), false );
verwacht( 'ongeldige prefixlengte', mm_aibots_ip_in_bereik( '1.2.3.4', '1.2.3.0/33' ), false );
verwacht( 'onzin als bereik', mm_aibots_ip_in_bereik( '1.2.3.4', 'abc/8' ), false );
verwacht( 'IPv4 in IPv6-notatie', mm_aibots_ip_normaal( '::ffff:20.171.207.12' ), '20.171.207.12' );
verwacht( 'geen IP-adres', mm_aibots_ip_normaal( 'localhost' ), '' );

/* Lijsten lezen */

$json = '{"creationTime":"2026-12-04T02:04:53","prefixes":[{"ipv4Prefix":"104.210.140.128/28"},{"ipv6Prefix":"2001:4860:4801:10::/64"},{"ipv4Prefix":"999.1.1.1/24"},{"ipv4Prefix":"1.2.3.0/40"},{"foo":"bar"},"x",{"ipv4Prefix":"104.210.140.128/28"}]}';
verwacht( 'JSON-lijst: alleen geldige bereiken, zonder dubbele', mm_aibots_iplijst_lezen( $json ), array( '104.210.140.128/28', '2001:4860:4801:10::/64' ) );
$html = '<html><script>var x = {"prefixes": 1};</script><pre><code class="container">{\n  &quot;creationTime&quot;: &quot;2026-09-08&quot;,\n  "prefixes": [\n    {\n      "ipv4Prefix": "3.81.1.1"\n    },\n    {\n      "ipv4Prefix": "184.192.236.194"\n    }\n  ]\n}</code></pre></html>';
verwacht( 'HTML-pagina van Amazon', mm_aibots_iplijst_lezen( str_replace( '\n', "\n", $html ), true ), array( '3.81.1.1', '184.192.236.194' ) );
verwacht( 'HTML zonder codeblok', mm_aibots_iplijst_lezen( '<html><body>Niets</body></html>', true ), 'geen geldige lijst' );
verwacht( 'geen JSON', mm_aibots_iplijst_lezen( 'Service Unavailable' ), 'geen geldige lijst' );
verwacht( 'lege lijst', mm_aibots_iplijst_lezen( '{"prefixes":[]}' ), 'geen bereiken in de lijst' );

/* Ophalen: vorige lijst blijft bij een fout */

$antwoorden = array();
$halen      = function ( $bron ) use ( &$antwoorden ) {
	return $antwoorden[ $bron['url'] ] ?? 'HTTP 503';
};
$antwoorden['https://openai.com/chatgpt-user.json'] = array( '104.210.140.0/28' );
mm_aibots_iplijsten_ophalen( $halen );
$bewaard = get_option( MM_AIBOTS_IPLIJSTEN_OPTIE );
verwacht( 'eerste keer: lijst bewaard', $bewaard['openai_user']['bereiken'], array( '104.210.140.0/28' ) );
verwacht( 'eerste keer mislukt: geen bereiken', $bewaard['openai_gptbot']['bereiken'], array() );
verwacht( 'eerste keer mislukt: melding', $bewaard['openai_gptbot']['fout'], 'HTTP 503' );
verwacht( 'alle bronnen bewaard', array_keys( $bewaard ), array_keys( mm_aibots_bronlijsten() ) );
$antwoorden = array();
mm_aibots_iplijsten_ophalen( $halen );
$bewaard = get_option( MM_AIBOTS_IPLIJSTEN_OPTIE );
verwacht( 'daarna mislukt: vorige lijst blijft', $bewaard['openai_user']['bereiken'], array( '104.210.140.0/28' ) );
verwacht( 'daarna mislukt: melding erbij', $bewaard['openai_user']['fout'], 'HTTP 503' );
$GLOBALS['opties'][ MM_AIBOTS_IPLIJSTEN_OPTIE ]['oude_lijst'] = array( 'bereiken' => array( '1.1.1.1' ) );
mm_aibots_iplijsten_ophalen( $halen );
verwacht( 'lijst die niet meer in de code staat valt weg', isset( get_option( MM_AIBOTS_IPLIJSTEN_OPTIE )['oude_lijst'] ), false );

/* Statussen */

$lijsten = array(
	'openai_user'   => array( 'bereiken' => array( '104.210.140.0/28' ) ),
	'openai_gptbot' => array( 'bereiken' => array( '20.171.207.0/24' ) ),
	'apple'         => array( 'bereiken' => array( '17.241.208.160/27' ) ),
	'google'        => array( 'bereiken' => array( '2001:4860:4801:10::/64', '66.249.66.0/27' ) ),
);
$dns_aanroepen = 0;
$dns_ja        = function () use ( &$dns_aanroepen ) {
	$dns_aanroepen++;
	return true;
};
$dns_nee       = function () use ( &$dns_aanroepen ) {
	$dns_aanroepen++;
	return false;
};

verwacht( 'ChatGPT-User uit de lijst: bevestigd', mm_aibots_status( 'ChatGPT-User', '104.210.140.5', $lijsten, $dns_nee ), MM_AIBOTS_BEVESTIGD );
verwacht( 'ChatGPT-User van elders: onbevestigd', mm_aibots_status( 'ChatGPT-User', '45.148.10.1', $lijsten, $dns_nee ), MM_AIBOTS_ONBEVESTIGD );
verwacht( 'GPTBot vanaf een ChatGPT-User-adres: onbevestigd', mm_aibots_status( 'GPTBot', '104.210.140.5', $lijsten, $dns_nee ), MM_AIBOTS_ONBEVESTIGD );
verwacht( 'nog geen lijst: niet te controleren', mm_aibots_status( 'PerplexityBot', '45.148.10.1', $lijsten, $dns_nee ), MM_AIBOTS_NIET_TE_CONTROLEREN );
verwacht( 'Meta publiceert niets: niet te controleren', mm_aibots_status( 'meta-externalagent', '57.141.5.1', $lijsten, $dns_nee ), MM_AIBOTS_NIET_TE_CONTROLEREN );
verwacht( 'intern adres: niet te controleren', mm_aibots_status( 'ChatGPT-User', '10.0.0.5', $lijsten, $dns_nee ), MM_AIBOTS_NIET_TE_CONTROLEREN );
verwacht( 'geen adres: niet te controleren', mm_aibots_status( 'ChatGPT-User', '', $lijsten, $dns_nee ), MM_AIBOTS_NIET_TE_CONTROLEREN );
verwacht( 'Googlebot via IPv6 uit de lijst', mm_aibots_status( 'Googlebot', '2001:4860:4801:10::1', $lijsten, $dns_nee ), MM_AIBOTS_BEVESTIGD );
verwacht( 'in de lijst: geen DNS nodig', $dns_aanroepen, 0 );

verwacht( 'Applebot buiten de lijst, DNS klopt: bevestigd', mm_aibots_status( 'Applebot', '17.58.101.179', $lijsten, $dns_ja ), MM_AIBOTS_BEVESTIGD );
verwacht( 'een keer DNS', $dns_aanroepen, 1 );
verwacht( 'zelfde adres: uit de cache', mm_aibots_status( 'Applebot', '17.58.101.179', $lijsten, $dns_nee ), MM_AIBOTS_BEVESTIGD );
verwacht( 'nog steeds een keer DNS', $dns_aanroepen, 1 );
verwacht( 'Applebot buiten de lijst, DNS klopt niet: onbevestigd', mm_aibots_status( 'Applebot', '45.148.10.2', $lijsten, $dns_nee ), MM_AIBOTS_ONBEVESTIGD );
verwacht( 'geen IP-adres in de naam van de cache', (bool) preg_grep( '/45\.148/', array_keys( $GLOBALS['transients'] ) ), false );
verwacht( 'CCBot zonder lijst, DNS klopt: bevestigd', mm_aibots_status( 'CCBot', '18.97.14.84', $lijsten, $dns_ja ), MM_AIBOTS_BEVESTIGD );

$GLOBALS['transients'][ MM_AIBOTS_DNS_TELLER ] = array( 'tot' => time() + 3600, 'aantal' => MM_AIBOTS_DNS_PER_UUR );
$voor = $dns_aanroepen;
verwacht( 'limiet DNS bereikt, wel een lijst: onbevestigd', mm_aibots_status( 'Applebot', '45.148.10.3', $lijsten, $dns_ja ), MM_AIBOTS_ONBEVESTIGD );
verwacht( 'limiet DNS bereikt, geen lijst: niet te controleren', mm_aibots_status( 'CCBot', '45.148.10.3', $lijsten, $dns_ja ), MM_AIBOTS_NIET_TE_CONTROLEREN );
verwacht( 'limiet: geen DNS meer', $dns_aanroepen, $voor );
$GLOBALS['transients'][ MM_AIBOTS_DNS_TELLER ] = array( 'tot' => time() - 1, 'aantal' => MM_AIBOTS_DNS_PER_UUR );
verwacht( 'na het uur weer DNS', mm_aibots_status( 'Applebot', '45.148.10.3', $lijsten, $dns_ja ), MM_AIBOTS_BEVESTIGD );
verwacht( 'teller opnieuw begonnen', $GLOBALS['transients'][ MM_AIBOTS_DNS_TELLER ]['aantal'], 1 );

/* Anthropic: alleen ClaudeBot tegen de lijst (1.36.1) */

$anthropic = array( 'anthropic' => array( 'bereiken' => array( '216.73.216.0/22', '160.79.104.10/32' ) ) );
foreach ( array( 'Claude-User', 'Claude-SearchBot' ) as $naam ) {
	verwacht( "$naam: geen lijst en geen DNS", mm_aibots_controle()[ $naam ], array( 'lijsten' => array(), 'dns' => array() ) );
	verwacht( "$naam uit de Anthropic-lijst: niet te controleren", mm_aibots_status( $naam, '216.73.216.10', $anthropic, $dns_ja ), MM_AIBOTS_NIET_TE_CONTROLEREN );
	verwacht( "$naam van elders: niet te controleren", mm_aibots_status( $naam, '45.148.10.1', $anthropic, $dns_ja ), MM_AIBOTS_NIET_TE_CONTROLEREN );
	verwacht( "$naam zonder lijsten: niet te controleren", mm_aibots_status( $naam, '45.148.10.1', array(), $dns_ja ), MM_AIBOTS_NIET_TE_CONTROLEREN );
}
verwacht( 'ClaudeBot houdt de lijst anthropic', mm_aibots_controle()['ClaudeBot']['lijsten'], array( 'anthropic' ) );
verwacht( 'ClaudeBot op 216.73.216.10: bevestigd', mm_aibots_status( 'ClaudeBot', '216.73.216.10', $anthropic, $dns_nee ), MM_AIBOTS_BEVESTIGD );
verwacht( 'ClaudeBot van elders: onbevestigd', mm_aibots_status( 'ClaudeBot', '45.148.10.1', $anthropic, $dns_nee ), MM_AIBOTS_ONBEVESTIGD );
verwacht( 'ClaudeBot zonder lijst: niet te controleren', mm_aibots_status( 'ClaudeBot', '45.148.10.1', array(), $dns_nee ), MM_AIBOTS_NIET_TE_CONTROLEREN );

$GLOBALS['opties'] = array();
$claude_ua         = array(
	'Claude-User'      => 'Mozilla/5.0 AppleWebKit/537.36 (KHTML, like Gecko; compatible; Claude-User/1.0; +Claude-User@anthropic.com)',
	'Claude-SearchBot' => 'Mozilla/5.0 AppleWebKit/537.36 (KHTML, like Gecko; compatible; Claude-SearchBot/1.0; +Searchbot@anthropic.com)',
	'ClaudeBot'        => 'Mozilla/5.0 AppleWebKit/537.36 (KHTML, like Gecko; compatible; ClaudeBot/1.0; +claudebot@anthropic.com)',
);
foreach ( $claude_ua as $naam => $tekst ) {
	verwacht( "$naam herkend", mm_aibots_herken( $tekst ), array( 'bot', $naam ) );
}
verwacht( 'log: Claude-User uit de lijst', mm_aibots_verwerk( $claude_ua['Claude-User'], '/', '216.73.216.10', $anthropic, $dns_nee ), MM_AIBOTS_NIET_TE_CONTROLEREN );
verwacht( 'log: Claude-User van elders', mm_aibots_verwerk( $claude_ua['Claude-User'], '/', '34.162.1.1', $anthropic, $dns_nee ), MM_AIBOTS_NIET_TE_CONTROLEREN );
verwacht( 'log: Claude-SearchBot', mm_aibots_verwerk( $claude_ua['Claude-SearchBot'], '/over', '34.162.1.1', $anthropic, $dns_nee ), MM_AIBOTS_NIET_TE_CONTROLEREN );
verwacht( 'log: ClaudeBot uit de lijst', mm_aibots_verwerk( $claude_ua['ClaudeBot'], '/', '216.73.216.10', $anthropic, $dns_nee ), MM_AIBOTS_BEVESTIGD );
verwacht( 'log: ClaudeBot van elders', mm_aibots_verwerk( $claude_ua['ClaudeBot'], '/', '45.148.10.1', $anthropic, $dns_nee ), MM_AIBOTS_ONBEVESTIGD );
$log = get_option( MM_AIBOTS_LOG_VOORVOEGSEL . '2026-12' );
verwacht( 'log: Claude-User alleen niet te controleren', array_keys( $log['bots']['Claude-User'] ), array( MM_AIBOTS_NIET_TE_CONTROLEREN ) );
verwacht( 'log: Claude-User twee hits op /', $log['bots']['Claude-User'][ MM_AIBOTS_NIET_TE_CONTROLEREN ]['paden'], array( '/' => 2 ) );

/* Eenmalige omzetting van Claude-User en Claude-SearchBot (1.36.1) */

$rij = function ( $paden, $robots, $eerste, $laatste, $dagen ) {
	return array(
		'paden'   => $paden,
		'robots'  => $robots,
		'eerste'  => $eerste,
		'laatste' => $laatste,
		'dagen'   => $dagen,
	);
};

$samen = mm_aibots_rij_samenvoegen(
	$rij( array( '/' => 3, '/over' => 1 ), 1, '2026-12-04', '2026-12-09', array( 9, 4 ) ),
	$rij( array( '/' => 2, '/contact' => 5 ), 2, '2026-12-02', '2026-12-08', array( 2, 8, 4 ) ),
	MM_AIBOTS_MAX_PADEN
);
verwacht( 'samenvoegen: paden opgeteld', $samen['paden'], array( '/' => 5, '/over' => 1, '/contact' => 5 ) );
verwacht( 'samenvoegen: robots opgeteld', $samen['robots'], 3 );
verwacht( 'samenvoegen: vroegste eerste', $samen['eerste'], '2026-12-02' );
verwacht( 'samenvoegen: laatste laatste', $samen['laatste'], '2026-12-09' );
verwacht( 'samenvoegen: dagen samen, zonder dubbele', $samen['dagen'], array( 2, 4, 8, 9 ) );

$samen = mm_aibots_rij_samenvoegen(
	$rij( array( '/a' => 1, '/b' => 1, '(overig)' => 4 ), 0, '2026-12-05', '2026-12-05', array( 5 ) ),
	$rij( array( '/b' => 2, '/c' => 1, '/d' => 7, '(overig)' => 3 ), 0, '', '', array() ),
	3
);
verwacht( 'limiet: drukste pad erbij, rest onder overig', $samen['paden'], array( '/a' => 1, '/b' => 3, '/d' => 7, '(overig)' => 8 ) );
verwacht( 'limiet: hits gaan niet verloren', mm_aibots_rij_hits( $samen ), 19 );
verwacht( 'lege datum in de bron telt niet', array( $samen['eerste'], $samen['laatste'] ), array( '2026-12-05', '2026-12-05' ) );

$samen = mm_aibots_rij_samenvoegen( array(), $rij( array( '/' => 2 ), 1, '2026-12-03', '2026-12-03', array( 3 ) ), MM_AIBOTS_MAX_PADEN );
verwacht( 'geen rij om in te voegen: bron wordt de rij', $samen, $rij( array( '/' => 2 ), 1, '2026-12-03', '2026-12-03', array( 3 ) ) );

$GLOBALS['opties'] = array(
	MM_AIBOTS_IPLIJSTEN_OPTIE                  => array( 'anthropic' => array( 'bereiken' => array( '216.73.216.0/22' ) ) ),
	'mm_aibots_2026-11'                        => array( 'Claude-User' => array( '/' => 4 ) ),
	MM_AIBOTS_LOG_VOORVOEGSEL . '2026-11'      => array(
		'schema' => 2,
		'bots'   => array(
			'Claude-SearchBot' => array( MM_AIBOTS_ONBEVESTIGD => $rij( array( '/blog/' => 2 ), 1, '2026-11-20', '2026-11-28', array( 20, 28 ) ) ),
		),
		'scans'  => 0,
		'tokens' => array(),
	),
	MM_AIBOTS_LOG_VOORVOEGSEL . '2026-12'      => array(
		'schema' => 2,
		'bots'   => array(
			'Claude-User' => array(
				MM_AIBOTS_BEVESTIGD           => $rij( array( '/' => 1 ), 0, '2026-12-08', '2026-12-08', array( 8 ) ),
				MM_AIBOTS_ONBEVESTIGD         => $rij( array( '/' => 6, '/diensten/' => 3 ), 0, '2026-12-01', '2026-12-10', array( 1, 5, 10 ) ),
				MM_AIBOTS_NIET_TE_CONTROLEREN => $rij( array( '/' => 1 ), 2, '2026-12-11', '2026-12-11', array( 11 ) ),
			),
			'ClaudeBot'   => array( MM_AIBOTS_ONBEVESTIGD => $rij( array( '/x/' => 1 ), 0, '2026-12-02', '2026-12-02', array( 2 ) ) ),
			'GPTBot'      => array( MM_AIBOTS_ONBEVESTIGD => $rij( array( '/y/' => 1 ), 0, '2026-12-02', '2026-12-02', array( 2 ) ) ),
		),
		'scans'  => 7,
		'tokens' => array( 'Google-Extended' => 1 ),
	),
);
$oud_crawl = $GLOBALS['opties']['mm_aibots_2026-11'];
$voor_dec  = $GLOBALS['opties'][ MM_AIBOTS_LOG_VOORVOEGSEL . '2026-12' ];

mm_aibots_crawl_bijwerken();

$nov = get_option( MM_AIBOTS_LOG_VOORVOEGSEL . '2026-11' );
$dec = get_option( MM_AIBOTS_LOG_VOORVOEGSEL . '2026-12' );
verwacht( 'omzetten: november zonder bestaande rij', $nov['bots']['Claude-SearchBot'], array( MM_AIBOTS_NIET_TE_CONTROLEREN => $rij( array( '/blog/' => 2 ), 1, '2026-11-20', '2026-11-28', array( 20, 28 ) ) ) );
verwacht( 'omzetten: geen onbevestigd meer bij Claude-User', isset( $dec['bots']['Claude-User'][ MM_AIBOTS_ONBEVESTIGD ] ), false );
verwacht(
	'omzetten: samengevoegd met de rij die er al stond',
	$dec['bots']['Claude-User'][ MM_AIBOTS_NIET_TE_CONTROLEREN ],
	$rij( array( '/' => 7, '/diensten/' => 3 ), 2, '2026-12-01', '2026-12-11', array( 1, 5, 10, 11 ) )
);
verwacht( 'omzetten: bevestigd blijft staan', $dec['bots']['Claude-User'][ MM_AIBOTS_BEVESTIGD ], $voor_dec['bots']['Claude-User'][ MM_AIBOTS_BEVESTIGD ] );
verwacht( 'omzetten: ClaudeBot onbevestigd blijft', $dec['bots']['ClaudeBot'], $voor_dec['bots']['ClaudeBot'] );
verwacht( 'omzetten: andere bots ongemoeid', $dec['bots']['GPTBot'], $voor_dec['bots']['GPTBot'] );
verwacht( 'omzetten: scans en tokens ongemoeid', array( $dec['scans'], $dec['tokens'] ), array( 7, array( 'Google-Extended' => 1 ) ) );
verwacht( 'omzetten: totaal hits gelijk', array_sum( mm_aibots_totalen( $dec['bots'] ) ), array_sum( mm_aibots_totalen( $voor_dec['bots'] ) ) );
verwacht( 'omzetten: oud log zonder controle ongemoeid', get_option( 'mm_aibots_2026-11' ), $oud_crawl );
verwacht( 'omzetten: versievlag gezet', get_option( MM_AIBOTS_CRAWL_VERSIE_OPTIE ), '1.36.1' );

// Eén keer: een nieuwe onbevestigde rij (zoals een oude versie die zou
// schrijven) blijft staan, want de vlag staat er al.
$GLOBALS['opties'][ MM_AIBOTS_LOG_VOORVOEGSEL . '2026-12' ]['bots']['Claude-User'][ MM_AIBOTS_ONBEVESTIGD ] = $rij( array( '/' => 1 ), 0, '2026-12-11', '2026-12-11', array( 11 ) );
$na_eerste = $GLOBALS['opties'];
mm_aibots_crawl_bijwerken();
verwacht( 'tweede keer: niets veranderd', $GLOBALS['opties'], $na_eerste );

// Een site die van 1.35.0 of eerder komt: geen logs met controle, alleen de vlag.
$GLOBALS['opties'] = array( 'mm_aibots_2026-10' => array( 'Claude-User' => array( '/' => 1 ) ) );
mm_aibots_crawl_bijwerken();
verwacht( 'zonder tussenversie: oud log ongemoeid, vlag gezet', $GLOBALS['opties'], array( 'mm_aibots_2026-10' => array( 'Claude-User' => array( '/' => 1 ) ), MM_AIBOTS_CRAWL_VERSIE_OPTIE => '1.36.1' ) );

// Een vlag van een eerdere versie telt als niet bijgewerkt.
$GLOBALS['opties'] = array(
	MM_AIBOTS_CRAWL_VERSIE_OPTIE          => '1.36.0',
	MM_AIBOTS_LOG_VOORVOEGSEL . '2026-12' => array( 'schema' => 2, 'bots' => array( 'Claude-User' => array( MM_AIBOTS_ONBEVESTIGD => $rij( array( '/' => 1 ), 0, '2026-12-11', '2026-12-11', array( 11 ) ) ) ), 'scans' => 0, 'tokens' => array() ),
);
mm_aibots_crawl_bijwerken();
verwacht( 'lagere vlag: wel omgezet', array_keys( get_option( MM_AIBOTS_LOG_VOORVOEGSEL . '2026-12' )['bots']['Claude-User'] ), array( MM_AIBOTS_NIET_TE_CONTROLEREN ) );

/* Het log: een scanner die zich als AI-bot voordoet */

$GLOBALS['opties'] = array();
$sleutel           = MM_AIBOTS_LOG_VOORVOEGSEL . '2026-12';
$scanner           = '45.148.10.1';
$namen             = array( 'ChatGPT-User', 'GPTBot', 'PerplexityBot', 'Perplexity-User', 'cohere-ai', 'Amazonbot', 'YouBot', 'Google-Extended', 'Applebot-Extended' );
$paden             = array( '/', '/over', '/contact', '/.env', '/laravel../.env', '/server.key', '/cgi-bin/php-cgi', '/....//proc/self/environ', '/wrangler.toml', '/.firebaserc' );
$uitkomsten        = array();
foreach ( $namen as $naam ) {
	foreach ( $paden as $pad ) {
		$uitkomst                = mm_aibots_verwerk( "Mozilla/5.0 (compatible; $naam/1.0)", $pad, $scanner, $lijsten, $dns_nee );
		$uitkomsten[ $uitkomst ] = ( $uitkomsten[ $uitkomst ] ?? 0 ) + 1;
	}
}
ksort( $uitkomsten );
verwacht(
	'scanner: 7 inbraakpaden x 9 namen scans, tokens nep, OpenAI onbevestigd, de rest (nog) niet te controleren',
	$uitkomsten,
	array(
		MM_AIBOTS_NIET_TE_CONTROLEREN => 15,
		MM_AIBOTS_ONBEVESTIGD         => 6,
		'scan'                        => 63,
		'token'                       => 6,
	)
);
$log = get_option( $sleutel );
verwacht( 'schema 2', $log['schema'], 2 );
verwacht( 'scans als één totaal', $log['scans'], 63 );
verwacht( 'tokens apart geteld', $log['tokens'], array( 'Google-Extended' => 3, 'Applebot-Extended' => 3 ) );
verwacht( 'geen bot onder een tokennaam', array_intersect( array_keys( $log['bots'] ), mm_aibots_tokens() ), array() );
verwacht( 'geen scanpaden in het log', strpos( serialize( $log ), '.env' ), false );
verwacht( 'ChatGPT-User onbevestigd', array_keys( $log['bots']['ChatGPT-User'] ), array( MM_AIBOTS_ONBEVESTIGD ) );
verwacht( 'ChatGPT-User paden', $log['bots']['ChatGPT-User'][ MM_AIBOTS_ONBEVESTIGD ]['paden'], array( '/' => 1, '/over' => 1, '/contact' => 1 ) );
verwacht( 'YouBot niet te controleren', array_keys( $log['bots']['YouBot'] ), array( MM_AIBOTS_NIET_TE_CONTROLEREN ) );
verwacht( 'geen IP-adres in het log', strpos( serialize( $log ), $scanner ), false );

/* Echte bezoeken: datums, dagen, robots.txt */

$GLOBALS['vandaag'] = '2026-12-03 23:30:00';
mm_aibots_verwerk( $ua['chatgpt'], '/robots.txt', '104.210.140.5', $lijsten, $dns_nee );
$GLOBALS['vandaag'] = '2026-12-01 08:00:00';
mm_aibots_verwerk( $ua['chatgpt'], '/diensten/', '104.210.140.5', $lijsten, $dns_nee );
$GLOBALS['vandaag'] = '2026-12-03 09:00:00';
mm_aibots_verwerk( $ua['chatgpt'], '/diensten/', '104.210.140.6', $lijsten, $dns_nee );
mm_aibots_verwerk( $ua['chatgpt'], '/wp-content/uploads/foto.jpg', '104.210.140.6', $lijsten, $dns_nee );
$rij = get_option( $sleutel )['bots']['ChatGPT-User'][ MM_AIBOTS_BEVESTIGD ];
verwacht( 'bevestigd: paden zonder robots.txt', $rij['paden'], array( '/diensten/' => 2 ) );
verwacht( 'robots.txt apart', $rij['robots'], 1 );
verwacht( 'eerste datum', $rij['eerste'], '2026-12-01' );
verwacht( 'laatste datum', $rij['laatste'], '2026-12-03' );
verwacht( 'verschillende dagen', $rij['dagen'], array( 3, 1 ) );
verwacht( 'statisch bestand telt niet', mm_aibots_rij_hits( $rij ), 3 );
verwacht( 'unieke pagina\'s', mm_aibots_rij_paginas( $rij ), 1 );

/* Padenlimiet en (overig) */

for ( $i = 0; $i < MM_AIBOTS_MAX_PADEN + 5; $i++ ) {
	mm_aibots_verwerk( $ua['gptbot'], '/pagina-' . $i . '/', '20.171.207.12', $lijsten, $dns_nee );
}
$paden = get_option( $sleutel )['bots']['GPTBot'][ MM_AIBOTS_BEVESTIGD ]['paden'];
verwacht( 'bevestigd: limiet plus overig', count( $paden ), MM_AIBOTS_MAX_PADEN + 1 );
verwacht( 'bevestigd: rest onder overig', $paden['(overig)'] ?? null, 5 );
verwacht( 'overig telt niet als pagina', mm_aibots_rij_paginas( array( 'paden' => $paden ) ), MM_AIBOTS_MAX_PADEN );
for ( $i = 0; $i < MM_AIBOTS_MAX_PADEN_ONBEVESTIGD + 3; $i++ ) {
	mm_aibots_verwerk( $ua['gptbot'], '/nep-' . $i . '/', $scanner, $lijsten, $dns_nee );
}
$paden = get_option( $sleutel )['bots']['GPTBot'][ MM_AIBOTS_ONBEVESTIGD ]['paden'];
verwacht( 'onbevestigd: lagere limiet plus overig', count( $paden ), MM_AIBOTS_MAX_PADEN_ONBEVESTIGD + 1 );
// De scanner hierboven zette al /, /over en /contact onder onbevestigd.
verwacht( 'onbevestigd: rest onder overig', $paden['(overig)'] ?? null, 6 );

$totalen = mm_aibots_totalen( get_option( $sleutel )['bots'] );
verwacht( 'totaal bevestigd', $totalen[ MM_AIBOTS_BEVESTIGD ], 3 + MM_AIBOTS_MAX_PADEN + 5 );

/* Gewone bezoeker: niets */

$voor = get_option( $sleutel );
verwacht( 'gewone bezoeker telt niet', mm_aibots_verwerk( $ua['browser'], '/.env', '1.2.3.4', $lijsten, $dns_nee ), '' );
verwacht( 'log ongewijzigd', get_option( $sleutel ), $voor );

/* Oude maanden blijven leesbaar */

verwacht( 'nieuw log van een maand zonder nieuw log', mm_aibots_log_lezen( '2026-11' ), null );
verwacht( 'nieuw log gelezen', mm_aibots_log_lezen( '2026-12' )['scans'], 63 );

echo $fouten ? "\n$fouten fout(en)\n" : "\nAlles goed\n";
exit( $fouten ? 1 : 0 );

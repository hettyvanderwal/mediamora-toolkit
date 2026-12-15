<?php
/**
 * Mediamora Toolkit, module: AI-bots
 * Overgenomen uit mediamora-ai-bots.php 1.1. Wordt alleen geladen als de module aanstaat.
 *
 * Sinds 1.36.0 telt een bezoek van een crawler niet meer alleen op naam. Per
 * verzoek met de naam van een bekende bot in de user agent kijkt de module of
 * het IP-adres ook echt van die partij is, en zet het bezoek onder een van
 * drie statussen:
 *
 *  - bevestigd:           het IP-adres staat in de lijst die de partij zelf
 *                         publiceert, of de reverse DNS met forward-bevestiging
 *                         klopt (alleen waar de partij dat zelf als methode noemt);
 *  - onbevestigd:         de naam klopt niet met de herkomst;
 *  - niet te controleren: de partij publiceert niets, of er is nog geen lijst.
 *
 * De IP-lijsten komen wekelijks binnen via WP-cron, nooit tijdens een bezoek.
 * In het log staat alleen de status, nooit een IP-adres.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

const MM_AIBOTS_MAX_PADEN = 400;

// Onbevestigde hits komen vooral van scanners met veel verschillende paden.
// Die paden zeggen weinig, dus een lagere limiet houdt de optie klein.
const MM_AIBOTS_MAX_PADEN_ONBEVESTIGD = 50;

// Nieuwe maanden, met controle. De oude maanden staan in mm_aibots_JJJJ-MM.
const MM_AIBOTS_LOG_VOORVOEGSEL = 'mm_aibots_crawl_';

const MM_AIBOTS_BEVESTIGD           = 'bevestigd';
const MM_AIBOTS_ONBEVESTIGD         = 'onbevestigd';
const MM_AIBOTS_NIET_TE_CONTROLEREN = 'niet_te_controleren';

const MM_AIBOTS_IPLIJSTEN_OPTIE = 'mm_aibots_iplijsten';
const MM_AIBOTS_IPLIJSTEN_CRON  = 'mm_aibots_iplijsten_ophalen';

// Uitkomst van reverse DNS per IP-adres: een dag bewaard, als transient met
// een gehashte naam. Daarna is hij weg; in het log komt alleen de status.
const MM_AIBOTS_DNS_BEWAREN   = 86400;
const MM_AIBOTS_DNS_TELLER    = 'mm_aibots_dns_teller';
const MM_AIBOTS_DNS_PER_UUR   = 50;
const MM_AIBOTS_DNS_VOORVOEGSEL = 'mm_aibots_ip_';

/**
 * User agents die er voor AI-zichtbaarheid toe doen.
 *
 * Een naam telt alleen als los woord: "Applebot" telt niet in
 * "Applebot-Extended" en "Googlebot" niet in "Googlebot-Image". De
 * volgorde maakt daardoor niet meer uit, maar is wel van specifiek naar
 * algemeen gebleven.
 *
 * Google-Extended en Applebot-Extended staan hier niet meer in: dat zijn
 * alleen tokens voor robots.txt, zie mm_aibots_tokens().
 */
function mm_aibots_lijst() {
    return [
        'OAI-SearchBot',
        'ChatGPT-User',
        'GPTBot',
        'Claude-SearchBot',
        'Claude-User',
        'ClaudeBot',
        'Perplexity-User',
        'PerplexityBot',
        'Applebot',
        'meta-externalagent',
        'DuckAssistBot',
        'MistralAI-User',
        'Amazonbot',
        'Bytespider',
        'CCBot',
        'YouBot',
        'cohere-ai',
        'Bingbot',
        'Googlebot',
    ];
}

/**
 * Namen die alleen in robots.txt bestaan. Google en Apple sturen met deze
 * namen geen verzoeken (Google: "Google-Extended doesn't have a separate HTTP
 * request user agent string", Apple: "Applebot-Extended does not crawl
 * webpages"). Elk verzoek met zo'n naam is dus nep. Ze worden per maand
 * alleen als totaal geteld, zonder paden.
 */
function mm_aibots_tokens() {
    return ['Google-Extended', 'Applebot-Extended'];
}

/**
 * Deze twee zijn geen AI-crawler. Ze lopen mee als ijkpunt: zie je hier wel
 * bezoek en bij de AI-bots niets, dan is dat een aanwijzing voor een blokkade.
 */
function mm_aibots_referentie() {
    return ['Bingbot', 'Googlebot'];
}

/**
 * De crawlers die met "AI-crawlers buiten de cache houden" de cache
 * overslaan: de hele lijst zonder de ijkpunten, plus de tokens. Met een
 * token komt nooit een echt verzoek, maar wel nepverkeer, en dat wordt als
 * "nep (alleen robots.txt-token)" geteld. Krijgt zo'n verzoek een gecachete
 * pagina, dan draait WordPress niet en mist dat totaal. Zonder de tokens
 * hier sloeg Applebot-Extended de cache toch over (de regel in .htaccess
 * matcht op een deel van de naam, dus "Applebot" vangt hem), maar
 * Google-Extended niet, en was het nep-totaal ongelijk.
 */
function mm_aibots_cache_bots() {
    return array_values(array_merge(mm_aibots_tokens(), array_diff(mm_aibots_lijst(), mm_aibots_referentie())));
}

/**
 * Staat deze naam als los woord in de user agent? Hoofdletters tellen niet.
 * Een letter, cijfer, - of _ ervoor of erna maakt er een andere naam van.
 */
function mm_aibots_naam_in_ua($ua, $naam) {
    return (bool) preg_match('/(?<![A-Za-z0-9_-])' . preg_quote($naam, '/') . '(?![A-Za-z0-9_-])/i', (string) $ua);
}

/**
 * Welke bot of welk token staat in de user agent? Tokens eerst.
 *
 * @param string $ua
 * @return array{0: string, 1: string}|array{} ['token' of 'bot', naam], of leeg.
 */
function mm_aibots_herken($ua) {
    foreach (mm_aibots_tokens() as $naam) {
        if (mm_aibots_naam_in_ua($ua, $naam)) {
            return ['token', $naam];
        }
    }
    foreach (mm_aibots_lijst() as $naam) {
        if (mm_aibots_naam_in_ua($ua, $naam)) {
            return ['bot', $naam];
        }
    }

    return [];
}

/**
 * Statische bestanden zijn ruis: ze zeggen niets over zichtbaarheid en
 * vullen wel de padenlimiet. CSS, afbeeldingen, fonts en de wp-mappen eruit.
 */
function mm_aibots_is_bestand($pad) {
    $ext = strtolower((string) pathinfo($pad, PATHINFO_EXTENSION));

    // Documenten zijn wel inhoud: een AI die een pdf of een sitemap ophaalt telt mee.
    if (in_array($ext, ['pdf', 'doc', 'docx', 'txt', 'csv', 'xml'], true)) {
        return false;
    }

    foreach (['/wp-content/', '/wp-includes/', '/wp-admin/'] as $map) {
        if (stripos($pad, $map) !== false) {
            return true;
        }
    }

    $negeren = [
        'css', 'js', 'map', 'json', 'jpg', 'jpeg', 'png', 'gif', 'webp', 'avif',
        'svg', 'ico', 'woff', 'woff2', 'ttf', 'otf', 'eot', 'mp4', 'webm', 'mp3', 'zip',
    ];

    return $ext !== '' && in_array($ext, $negeren, true);
}

/**
 * Is dit een verzoek naar een inbraakpad? Zulke verzoeken tellen bij geen
 * enkele bot mee, welke naam er ook in de user agent staat. Ze komen per
 * maand alleen als één totaal "scans genegeerd" in het log, zonder paden.
 *
 * Eén plek om de lijst uit te breiden.
 *
 * @param string $pad Pad zoals mm_aibots_pad() het geeft.
 * @return bool
 */
function mm_aibots_is_scan($pad) {
    $pad = strtolower((string) $pad);

    // Twee keer decoderen vangt ook %252e%252e. Backslashes als slash.
    for ($i = 0; $i < 2 && strpos($pad, '%') !== false; $i++) {
        $pad = rawurldecode($pad);
    }
    $pad = str_replace('\\', '/', $pad);

    // Uit de map omhoog.
    if (strpos($pad, '..') !== false) {
        return true;
    }

    // Verborgen bestanden en mappen (.env, .git, .aws, .firebaserc, ...),
    // behalve /.well-known/.
    if (preg_match('#/\.(?!well-known(?:/|$))[^/]#', $pad)) {
        return true;
    }

    $stukken = [
        'server.key', 'id_rsa', 'php-cgi', 'cgi-bin', 'proc/self', 'etc/passwd',
        'wp-config', 'wrangler.toml', 'phpinfo', 'phpmyadmin', 'docker-compose',
        'web.config', '/vendor/', '/actuator',
    ];
    foreach ($stukken as $stuk) {
        if (strpos($pad, $stuk) !== false) {
            return true;
        }
    }

    // PHP-bestanden, behalve index.php.
    $ext = (string) pathinfo($pad, PATHINFO_EXTENSION);
    if ($ext === 'php' && basename($pad) !== 'index.php') {
        return true;
    }

    // Back-ups, configuratie, sleutels en scripts van andere platforms.
    $extensies = [
        'sql', 'bak', 'old', 'orig', 'save', 'swp', 'ini', 'log', 'toml', 'yml', 'yaml',
        'env', 'key', 'pem', 'crt', 'conf', 'cfg', 'sh', 'phtml', 'php5', 'php7',
        'asp', 'aspx', 'jsp', 'cgi', 'pl',
    ];

    return in_array($ext, $extensies, true);
}

/**
 * Het pad uit REQUEST_URI zoals het in het log komt: zonder querystring,
 * zonder stuurtekens en hooguit 190 tekens. Niet gedecodeerd, zodat de
 * sleutels gelijk blijven aan die in bestaande logs.
 *
 * Het voorvoegsel is nodig omdat wp_parse_url() een pad als //voorbeeld.nl/x
 * anders als host leest.
 */
function mm_aibots_pad($uri) {
    // Stuurtekens eerst weg: parse_url() maakt er anders een _ van.
    $uri = preg_replace('/[\x00-\x1F\x7F]/', '', wp_unslash((string) $uri));
    $pad = (string) wp_parse_url('http://x' . $uri, PHP_URL_PATH);

    if ($pad === '' || $pad[0] !== '/') {
        $pad = '/' . $pad;
    }

    return mb_substr($pad, 0, 190);
}

/* -------------------------------------------------------------------------
 * Herkomst controleren
 * ---------------------------------------------------------------------- */

/**
 * De gepubliceerde IP-lijsten. Alle bronnen zijn van de partij zelf en
 * hebben de vorm {"prefixes": [{"ipv4Prefix": ...}, {"ipv6Prefix": ...}]}.
 * Amazon zet die JSON in een HTML-pagina, in een <code>-blok.
 *
 * Nagekeken op 7 december 2026, met de documentatie waar de lijst staat:
 *  - OpenAI:      https://developers.openai.com/api/docs/bots
 *  - Anthropic:   https://support.claude.com/en/articles/8896518
 *  - Perplexity:  https://docs.perplexity.ai/guides/bots
 *  - Apple:       https://support.apple.com/en-us/119829
 *  - DuckDuckGo:  https://duckduckgo.com/duckduckgo-help-pages/results/duckassistbot
 *  - Mistral:     https://docs.mistral.ai/robots
 *  - Amazon:      https://developer.amazon.com/en/amazonbot
 *  - Common Crawl: https://commoncrawl.org/ccbot
 *  - Bing:        https://blogs.bing.com/webmaster/2012/08/31/how-to-verify-that-bingbot-is-bingbot
 *  - Google:      https://developers.google.com/crawling/docs/crawlers-fetchers/verify-google-requests
 *
 * @return array<string, array{naam: string, url: string, html?: bool}>
 */
function mm_aibots_bronlijsten() {
    return [
        'openai_searchbot' => ['naam' => 'OpenAI OAI-SearchBot', 'url' => 'https://openai.com/searchbot.json'],
        'openai_user'      => ['naam' => 'OpenAI ChatGPT-User', 'url' => 'https://openai.com/chatgpt-user.json'],
        'openai_gptbot'    => ['naam' => 'OpenAI GPTBot', 'url' => 'https://openai.com/gptbot.json'],
        'anthropic'        => ['naam' => 'Anthropic', 'url' => 'https://claude.com/crawling/bots.json'],
        'perplexity_user'  => ['naam' => 'Perplexity-User', 'url' => 'https://www.perplexity.ai/perplexity-user.json'],
        'perplexitybot'    => ['naam' => 'PerplexityBot', 'url' => 'https://www.perplexity.ai/perplexitybot.json'],
        'apple'            => ['naam' => 'Applebot', 'url' => 'https://search.developer.apple.com/applebot.json'],
        'duckduckgo'       => ['naam' => 'DuckAssistBot', 'url' => 'https://duckduckgo.com/duckassistbot.json'],
        'mistral_user'     => ['naam' => 'MistralAI-User', 'url' => 'https://mistral.ai/mistralai-user-ips.json'],
        'amazon'           => ['naam' => 'Amazonbot', 'url' => 'https://developer.amazon.com/amazonbot/ip-addresses/', 'html' => true],
        'commoncrawl'      => ['naam' => 'CCBot', 'url' => 'https://index.commoncrawl.org/ccbot.json'],
        'bing'             => ['naam' => 'Bingbot', 'url' => 'https://www.bing.com/toolbox/bingbot.json'],
        'google'           => ['naam' => 'Googlebot', 'url' => 'https://developers.google.com/static/crawling/ipranges/common-crawlers.json'],
    ];
}

/**
 * Per bot: welke lijsten gelden, en voor welke domeinen reverse DNS met
 * forward-bevestiging mag. DNS alleen waar de partij dat zelf als methode
 * noemt, en alleen als het IP-adres niet al in een lijst staat.
 *
 * Geen lijst en geen DNS: niet te controleren. Dat geldt voor
 * meta-externalagent (Meta publiceert geen lijst), Bytespider (ByteDance),
 * YouBot (You.com) en cohere-ai (Cohere). Sinds 1.36.1 ook voor Claude-User
 * en Claude-SearchBot: Anthropic publiceert geen lijst voor deze user agents.
 * De lijst 'anthropic' zegt niet voor welke bot hij geldt en past bij
 * ClaudeBot; een echte fetch van Claude-User kwam daardoor als onbevestigd
 * binnen. ClaudeBot houdt die lijst.
 *
 * @return array<string, array{lijsten: string[], dns: string[]}>
 */
function mm_aibots_controle() {
    return [
        'OAI-SearchBot'      => ['lijsten' => ['openai_searchbot'], 'dns' => []],
        'ChatGPT-User'       => ['lijsten' => ['openai_user'], 'dns' => []],
        'GPTBot'             => ['lijsten' => ['openai_gptbot'], 'dns' => []],
        'Claude-SearchBot'   => ['lijsten' => [], 'dns' => []],
        'Claude-User'        => ['lijsten' => [], 'dns' => []],
        'ClaudeBot'          => ['lijsten' => ['anthropic'], 'dns' => []],
        'Perplexity-User'    => ['lijsten' => ['perplexity_user'], 'dns' => []],
        'PerplexityBot'      => ['lijsten' => ['perplexitybot'], 'dns' => []],
        'Applebot'           => ['lijsten' => ['apple'], 'dns' => ['applebot.apple.com']],
        'meta-externalagent' => ['lijsten' => [], 'dns' => []],
        'DuckAssistBot'      => ['lijsten' => ['duckduckgo'], 'dns' => []],
        'MistralAI-User'     => ['lijsten' => ['mistral_user'], 'dns' => []],
        'Amazonbot'          => ['lijsten' => ['amazon'], 'dns' => []],
        'Bytespider'         => ['lijsten' => [], 'dns' => []],
        'CCBot'              => ['lijsten' => ['commoncrawl'], 'dns' => ['crawl.commoncrawl.org']],
        'YouBot'             => ['lijsten' => [], 'dns' => []],
        'cohere-ai'          => ['lijsten' => [], 'dns' => []],
        'Bingbot'            => ['lijsten' => ['bing'], 'dns' => ['search.msn.com']],
        'Googlebot'          => ['lijsten' => ['google'], 'dns' => ['googlebot.com']],
    ];
}

/**
 * Een geldig IP-adres, IPv4 in IPv6 (::ffff:1.2.3.4) als IPv4. Leeg als het
 * geen IP-adres is.
 */
function mm_aibots_ip_normaal($ip) {
    $ip = strtolower(trim((string) $ip));
    if (strpos($ip, '::ffff:') === 0 && filter_var(substr($ip, 7), FILTER_VALIDATE_IP, FILTER_FLAG_IPV4)) {
        $ip = substr($ip, 7);
    }

    return filter_var($ip, FILTER_VALIDATE_IP) ? $ip : '';
}

/**
 * Het IP-adres van het verzoek. Alleen REMOTE_ADDR: een header als
 * X-Forwarded-For kan iedereen zelf meesturen, en dan zou een scanner zich
 * met het IP-adres van OpenAI als bevestigd kunnen laten tellen.
 */
function mm_aibots_bezoeker_ip() {
    // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Alleen gevalideerd als IP-adres met filter_var in mm_aibots_ip_normaal(), nergens opgeslagen of getoond.
    return mm_aibots_ip_normaal(isset($_SERVER['REMOTE_ADDR']) ? wp_unslash((string) $_SERVER['REMOTE_ADDR']) : '');
}

/**
 * Is dit een geldig bereik: een IP-adres met een optionele prefixlengte die
 * past bij IPv4 (0-32) of IPv6 (0-128)?
 */
function mm_aibots_bereik_geldig($bereik) {
    if (!is_string($bereik)) {
        return false;
    }
    $delen = explode('/', trim($bereik), 2);
    if (!filter_var($delen[0], FILTER_VALIDATE_IP)) {
        return false;
    }
    if (!isset($delen[1])) {
        return true;
    }
    $max = strpos($delen[0], ':') !== false ? 128 : 32;

    return ctype_digit($delen[1]) && (int) $delen[1] <= $max;
}

/**
 * Valt het IP-adres in het bereik (CIDR)? IPv4 en IPv6. Een bereik zonder
 * prefixlengte is één adres. IPv4 valt nooit in een IPv6-bereik en andersom.
 */
function mm_aibots_ip_in_bereik($ip, $bereik) {
    if (!mm_aibots_bereik_geldig($bereik) || !filter_var($ip, FILTER_VALIDATE_IP)) {
        return false;
    }
    $delen = explode('/', trim($bereik), 2);
    $net   = inet_pton($delen[0]);
    $adres = inet_pton($ip);
    if ($net === false || $adres === false || strlen($net) !== strlen($adres)) {
        return false;
    }

    $bits  = isset($delen[1]) ? (int) $delen[1] : strlen($net) * 8;
    $heel  = intdiv($bits, 8);
    $rest  = $bits % 8;

    if (substr($net, 0, $heel) !== substr($adres, 0, $heel)) {
        return false;
    }
    if ($rest === 0) {
        return true;
    }

    $masker = (0xFF << (8 - $rest)) & 0xFF;

    return (ord($net[$heel]) & $masker) === (ord($adres[$heel]) & $masker);
}

/**
 * De bewaarde lijsten: [sleutel => ['bereiken' => [...], 'opgehaald' => tijd,
 * 'poging' => tijd, 'fout' => tekst]].
 */
function mm_aibots_iplijsten_bewaard() {
    $lijsten = get_option(MM_AIBOTS_IPLIJSTEN_OPTIE, []);

    return is_array($lijsten) ? $lijsten : [];
}

/**
 * Reverse DNS met forward-bevestiging: de naam bij het IP-adres moet op een
 * van de domeinen eindigen, en die naam moet weer naar hetzelfde IP-adres
 * wijzen.
 *
 * @param string   $ip
 * @param string[] $domeinen
 * @return bool
 */
function mm_aibots_dns_klopt($ip, $domeinen) {
    $naam = gethostbyaddr($ip);
    if (!is_string($naam) || $naam === '' || $naam === $ip) {
        return false;
    }
    $naam = strtolower(rtrim($naam, '.'));

    $past = false;
    foreach ((array) $domeinen as $domein) {
        if ($naam === $domein || substr($naam, -strlen('.' . $domein)) === '.' . $domein) {
            $past = true;
            break;
        }
    }
    if (!$past) {
        return false;
    }

    $adressen = [];
    if (strpos($ip, ':') === false) {
        $adressen = gethostbynamel($naam);
    } else {
        $records = dns_get_record($naam, DNS_AAAA);
        foreach ((array) $records as $record) {
            if (isset($record['ipv6'])) {
                $adressen[] = $record['ipv6'];
            }
        }
    }

    $doel = inet_pton($ip);
    foreach ((array) $adressen as $adres) {
        if (filter_var($adres, FILTER_VALIDATE_IP) && inet_pton($adres) === $doel) {
            return true;
        }
    }

    return false;
}

/**
 * Uitkomst van reverse DNS, met een cache per IP-adres van een dag. De naam
 * van de transient is een gehashte waarde met het zout van de site, dus ook
 * daar staat het IP-adres niet leesbaar.
 *
 * Hooguit MM_AIBOTS_DNS_PER_UUR nieuwe opzoekingen per uur, zodat een
 * scanner met steeds een ander IP-adres de site niet traag maakt. Daarboven:
 * lege tekst, en dan beslist alleen de lijst.
 *
 * @param string        $ip
 * @param string[]      $domeinen
 * @param callable|null $opzoeken Voor de testgevallen; standaard mm_aibots_dns_klopt().
 * @return string Bevestigd, onbevestigd of leeg.
 */
function mm_aibots_dns_uitkomst($ip, $domeinen, $opzoeken = null) {
    $sleutel = MM_AIBOTS_DNS_VOORVOEGSEL . substr(hash('sha256', wp_salt('nonce') . '|' . $ip . '|' . implode(',', $domeinen)), 0, 32);
    $bewaard = get_transient($sleutel);
    if ($bewaard === MM_AIBOTS_BEVESTIGD || $bewaard === MM_AIBOTS_ONBEVESTIGD) {
        return $bewaard;
    }

    // Een vast venster van een uur. Niet steeds de looptijd verlengen, want
    // dan loopt de teller bij aanhoudend verkeer nooit af.
    $teller = get_transient(MM_AIBOTS_DNS_TELLER);
    if (!is_array($teller) || !isset($teller['tot'], $teller['aantal']) || (int) $teller['tot'] <= time()) {
        $teller = ['tot' => time() + 3600, 'aantal' => 0];
    }
    if ((int) $teller['aantal'] >= MM_AIBOTS_DNS_PER_UUR) {
        return '';
    }
    $teller['aantal'] = (int) $teller['aantal'] + 1;
    set_transient(MM_AIBOTS_DNS_TELLER, $teller, max(1, (int) $teller['tot'] - time()));

    $opzoeken = $opzoeken ? $opzoeken : 'mm_aibots_dns_klopt';
    $uitkomst = call_user_func($opzoeken, $ip, $domeinen) ? MM_AIBOTS_BEVESTIGD : MM_AIBOTS_ONBEVESTIGD;
    set_transient($sleutel, $uitkomst, MM_AIBOTS_DNS_BEWAREN);

    return $uitkomst;
}

/**
 * De status van één verzoek van een bekende bot.
 *
 * @param string        $bot      Naam uit mm_aibots_lijst().
 * @param string        $ip       Genormaliseerd IP-adres, of leeg.
 * @param array|null    $lijsten  Voor de testgevallen; standaard de bewaarde lijsten.
 * @param callable|null $opzoeken Voor de testgevallen; standaard mm_aibots_dns_klopt().
 * @return string Een van de drie statussen.
 */
function mm_aibots_status($bot, $ip, $lijsten = null, $opzoeken = null) {
    $controle = mm_aibots_controle();
    $regels   = $controle[$bot] ?? ['lijsten' => [], 'dns' => []];
    if (!$regels['lijsten'] && !$regels['dns']) {
        return MM_AIBOTS_NIET_TE_CONTROLEREN;
    }

    // Een intern of gereserveerd adres: dan zit er iets tussen (proxy, CDN
    // of de server zelf) en zegt het adres niets over de bot.
    if ($ip === '' || !filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE)) {
        return MM_AIBOTS_NIET_TE_CONTROLEREN;
    }

    if ($lijsten === null) {
        $lijsten = mm_aibots_iplijsten_bewaard();
    }

    $lijst_aanwezig = false;
    foreach ($regels['lijsten'] as $sleutel) {
        if (empty($lijsten[$sleutel]['bereiken']) || !is_array($lijsten[$sleutel]['bereiken'])) {
            continue;
        }
        $lijst_aanwezig = true;
        foreach ($lijsten[$sleutel]['bereiken'] as $bereik) {
            if (mm_aibots_ip_in_bereik($ip, $bereik)) {
                return MM_AIBOTS_BEVESTIGD;
            }
        }
    }

    if ($regels['dns']) {
        $uitkomst = mm_aibots_dns_uitkomst($ip, $regels['dns'], $opzoeken);
        if ($uitkomst !== '') {
            return $uitkomst;
        }
    }

    return $lijst_aanwezig ? MM_AIBOTS_ONBEVESTIGD : MM_AIBOTS_NIET_TE_CONTROLEREN;
}

/* -------------------------------------------------------------------------
 * IP-lijsten ophalen (WP-cron, wekelijks)
 * ---------------------------------------------------------------------- */

/**
 * Leest de bereiken uit het antwoord van een bron. Alleen geldige
 * bereiken, zonder dubbele.
 *
 * @param string $body
 * @param bool   $html De JSON staat in een <code>-blok van een HTML-pagina.
 * @return string[]|string De bereiken, of een melding als er niets bruikbaars in stond.
 */
function mm_aibots_iplijst_lezen($body, $html = false) {
    $json = (string) $body;
    if ($html) {
        $json = '';
        if (preg_match_all('#<code[^>]*>(.*?)</code>#is', (string) $body, $blokken)) {
            foreach ($blokken[1] as $blok) {
                $blok = html_entity_decode(wp_strip_all_tags($blok), ENT_QUOTES, 'UTF-8');
                if (strpos($blok, '"prefixes"') !== false) {
                    $json = $blok;
                    break;
                }
            }
        }
    }

    $data = json_decode($json, true);
    if (!is_array($data) || !isset($data['prefixes']) || !is_array($data['prefixes'])) {
        return 'geen geldige lijst';
    }

    $bereiken = [];
    foreach ($data['prefixes'] as $regel) {
        if (!is_array($regel)) {
            continue;
        }
        foreach (['ipv4Prefix', 'ipv6Prefix'] as $veld) {
            if (isset($regel[$veld]) && mm_aibots_bereik_geldig($regel[$veld])) {
                $bereiken[] = strtolower(trim($regel[$veld]));
            }
        }
    }
    $bereiken = array_slice(array_values(array_unique($bereiken)), 0, 10000);

    return $bereiken ? $bereiken : 'geen bereiken in de lijst';
}

/**
 * Haalt één lijst op.
 *
 * @param array{naam: string, url: string, html?: bool} $bron
 * @return string[]|string De bereiken, of een melding.
 */
function mm_aibots_iplijst_halen($bron) {
    $antwoord = wp_safe_remote_get($bron['url'], [
        'timeout'             => 15,
        'redirection'         => 3,
        'limit_response_size' => 3 * 1024 * 1024,
    ]);
    if (is_wp_error($antwoord)) {
        return mb_substr($antwoord->get_error_message(), 0, 200);
    }
    $code = (int) wp_remote_retrieve_response_code($antwoord);
    if ($code !== 200) {
        return 'HTTP ' . $code;
    }

    return mm_aibots_iplijst_lezen(wp_remote_retrieve_body($antwoord), !empty($bron['html']));
}

/**
 * Haalt alle lijsten op. Lukt een lijst niet, dan blijft de vorige staan en
 * komt alleen de melding erbij.
 *
 * @param callable|null $halen Voor de testgevallen; standaard mm_aibots_iplijst_halen().
 */
function mm_aibots_iplijsten_ophalen($halen = null) {
    $halen   = is_callable($halen) ? $halen : 'mm_aibots_iplijst_halen';
    $bewaard = mm_aibots_iplijsten_bewaard();
    $nieuw   = [];

    foreach (mm_aibots_bronlijsten() as $sleutel => $bron) {
        $lijst = isset($bewaard[$sleutel]) && is_array($bewaard[$sleutel]) ? $bewaard[$sleutel] : [];
        $lijst += ['bereiken' => [], 'opgehaald' => 0, 'poging' => 0, 'fout' => ''];

        $uitkomst        = call_user_func($halen, $bron);
        $lijst['poging'] = time();
        if (is_array($uitkomst) && $uitkomst) {
            $lijst['bereiken']  = $uitkomst;
            $lijst['opgehaald'] = time();
            $lijst['fout']      = '';
        } else {
            $lijst['fout'] = is_string($uitkomst) && $uitkomst !== '' ? $uitkomst : 'onbekende fout';
        }

        $nieuw[$sleutel] = $lijst;
    }

    // Lijsten die niet meer in de code staan, vallen zo vanzelf weg.
    update_option(MM_AIBOTS_IPLIJSTEN_OPTIE, $nieuw, false);
}

add_action(MM_AIBOTS_IPLIJSTEN_CRON, 'mm_aibots_iplijsten_cron');

/**
 * Het cron-event geeft geen argumenten mee; zo komt er nooit iets anders
 * dan de standaard ophaalfunctie in mm_aibots_iplijsten_ophalen() terecht.
 */
function mm_aibots_iplijsten_cron() {
    mm_aibots_iplijsten_ophalen();
}

/* -------------------------------------------------------------------------
 * Tellen
 * ---------------------------------------------------------------------- */

add_action('init', 'mm_aibots_log', 1);

function mm_aibots_log() {
    if (is_admin() || wp_doing_cron() || wp_doing_ajax()) {
        return;
    }
    if (defined('WP_CLI') && WP_CLI) {
        return;
    }

    // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.MissingUnslash, WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Alleen doorzocht op bekende botnamen, nergens opgeslagen of getoond.
    $ua = isset($_SERVER['HTTP_USER_AGENT']) ? (string) $_SERVER['HTTP_USER_AGENT'] : '';
    if ($ua === '') {
        return;
    }

    // Eerst de naam: voor gewone bezoekers stopt het hier, zonder IP-adres,
    // lijsten of DNS.
    if (!mm_aibots_herken($ua)) {
        return;
    }

    // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.MissingUnslash, WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Mm_aibots_pad() doet wp_unslash, haalt stuurtekens weg en houdt alleen het pad over; bij weergave esc_html.
    $pad = mm_aibots_pad(isset($_SERVER['REQUEST_URI']) ? $_SERVER['REQUEST_URI'] : '/');

    mm_aibots_verwerk($ua, $pad, mm_aibots_bezoeker_ip());
}

/**
 * Beoordeelt één verzoek en telt het.
 *
 * @param string        $ua
 * @param string        $pad      Pad zoals mm_aibots_pad() het geeft.
 * @param string        $ip       Genormaliseerd IP-adres, of leeg.
 * @param array|null    $lijsten  Voor de testgevallen.
 * @param callable|null $opzoeken Voor de testgevallen.
 * @return string Wat er geteld is: 'scan', 'token', een status, of leeg.
 */
function mm_aibots_verwerk($ua, $pad, $ip, $lijsten = null, $opzoeken = null) {
    $herkend = mm_aibots_herken($ua);
    if (!$herkend) {
        return '';
    }

    if (mm_aibots_is_scan($pad)) {
        mm_aibots_tel_extra('scans');

        return 'scan';
    }

    if (mm_aibots_is_bestand($pad)) {
        return '';
    }

    if ($herkend[0] === 'token') {
        mm_aibots_tel_extra('tokens', $herkend[1]);

        return 'token';
    }

    $status = mm_aibots_status($herkend[1], $ip, $lijsten, $opzoeken);
    mm_aibots_tel($herkend[1], $status, $pad);

    return $status;
}

/**
 * Een leeg log voor een nieuwe maand.
 *
 * Opbouw van mm_aibots_crawl_JJJJ-MM:
 *   schema => 2
 *   bots   => [bot => [status => [
 *                 paden   => [pad => hits],   met de padenlimiet en (overig)
 *                 robots  => hits op /robots.txt,
 *                 eerste  => 'JJJJ-MM-DD',
 *                 laatste => 'JJJJ-MM-DD',
 *                 dagen   => [dagnummers],
 *             ]]]
 *   scans  => aantal genegeerde verzoeken naar inbraakpaden
 *   tokens => [Google-Extended => aantal, Applebot-Extended => aantal]
 *
 * Maand en datum in de tijdzone van de site.
 */
function mm_aibots_log_leeg() {
    return ['schema' => 2, 'bots' => [], 'scans' => 0, 'tokens' => []];
}

/**
 * Het log van een maand, of null als die maand geen nieuw log heeft.
 *
 * @return array|null
 */
function mm_aibots_log_lezen($maand) {
    $log = get_option(MM_AIBOTS_LOG_VOORVOEGSEL . $maand, null);
    if (!is_array($log)) {
        return null;
    }

    return array_merge(mm_aibots_log_leeg(), $log);
}

function mm_aibots_log_sleutel() {
    return MM_AIBOTS_LOG_VOORVOEGSEL . wp_date('Y-m');
}

/**
 * Hoogt het totaal van de scans of van een token op.
 */
function mm_aibots_tel_extra($soort, $naam = '') {
    $key = mm_aibots_log_sleutel();
    $log = get_option($key, []);
    $log = array_merge(mm_aibots_log_leeg(), is_array($log) ? $log : []);

    if ($soort === 'scans') {
        $log['scans'] = (int) $log['scans'] + 1;
    } else {
        $log['tokens'] = (array) $log['tokens'];
        $log['tokens'][$naam] = (int) ($log['tokens'][$naam] ?? 0) + 1;
    }

    update_option($key, $log, false);
}

/**
 * Hoogt de teller op voor één verzoek van een bot.
 */
function mm_aibots_tel($bot, $status, $pad) {
    $key = mm_aibots_log_sleutel();
    $log = get_option($key, []);
    $log = array_merge(mm_aibots_log_leeg(), is_array($log) ? $log : []);

    $rij = $log['bots'][$bot][$status] ?? [];
    $rij = (is_array($rij) ? $rij : []) + ['paden' => [], 'robots' => 0, 'eerste' => '', 'laatste' => '', 'dagen' => []];

    // robots.txt apart: zegt wel dat een bot langskwam, maar niets over de inhoud.
    if ($pad === '/robots.txt') {
        $rij['robots'] = (int) $rij['robots'] + 1;
    } else {
        $max = $status === MM_AIBOTS_ONBEVESTIGD ? MM_AIBOTS_MAX_PADEN_ONBEVESTIGD : MM_AIBOTS_MAX_PADEN;
        // Alleen ophogen. Sorteren gebeurt pas op het AI-bots-scherm, zodat
        // een bezoek niet meer kost dan nodig.
        if (isset($rij['paden'][$pad])) {
            $rij['paden'][$pad]++;
        } elseif (count($rij['paden']) < $max) {
            $rij['paden'][$pad] = 1;
        } else {
            // Limiet bereikt: alleen het totaal blijven ophogen.
            $rij['paden']['(overig)'] = (int) ($rij['paden']['(overig)'] ?? 0) + 1;
        }
    }

    $datum = wp_date('Y-m-d');
    $dag   = (int) wp_date('j');
    if ($rij['eerste'] === '' || strcmp($datum, $rij['eerste']) < 0) {
        $rij['eerste'] = $datum;
    }
    if (strcmp($datum, (string) $rij['laatste']) > 0) {
        $rij['laatste'] = $datum;
    }
    if (!in_array($dag, $rij['dagen'], true)) {
        $rij['dagen'][] = $dag;
    }

    $log['bots'][$bot][$status] = $rij;

    update_option($key, $log, false);
}

/* -------------------------------------------------------------------------
 * Eenmalig bijwerken van de logs met controle
 * ---------------------------------------------------------------------- */

// Tot welke versie de logs mm_aibots_crawl_JJJJ-MM zijn bijgewerkt. Valt
// onder mm_aibots_crawl_%, dus uninstall ruimt hem mee op; opschonen en de
// maandkeuze slaan hem over, want er staat geen maand aan het eind.
const MM_AIBOTS_CRAWL_VERSIE_OPTIE = 'mm_aibots_crawl_versie';
const MM_AIBOTS_CRAWL_VERSIE       = '1.36.1';

// Bots die tot en met 1.36.0 tegen de lijst 'anthropic' werden gecontroleerd
// en sinds 1.36.1 niet te controleren zijn, zie mm_aibots_controle().
const MM_AIBOTS_ANTHROPIC_NIET_TE_CONTROLEREN = ['Claude-User', 'Claude-SearchBot'];

/**
 * Voegt de rij $bron samen in $doel, zoals mm_aibots_tel() ze opbouwt:
 * paden opgeteld met de padenlimiet $max en (overig), robots opgeteld,
 * vroegste eerste, laatste laatste en de dagen samen.
 *
 * Paden van $bron gaan erbij van veel naar weinig hits, zodat bij een volle
 * rij de drukste paden hun naam houden. (overig) telt niet mee in de limiet.
 *
 * @param array|mixed $doel
 * @param array|mixed $bron
 * @param int         $max
 * @return array
 */
function mm_aibots_rij_samenvoegen($doel, $bron, $max) {
    $leeg = ['paden' => [], 'robots' => 0, 'eerste' => '', 'laatste' => '', 'dagen' => []];
    $doel = (is_array($doel) ? $doel : []) + $leeg;
    $bron = (is_array($bron) ? $bron : []) + $leeg;

    $paden  = (array) $doel['paden'];
    $erbij  = (array) $bron['paden'];
    $overig = (int) ($paden['(overig)'] ?? 0) + (int) ($erbij['(overig)'] ?? 0);
    unset($paden['(overig)'], $erbij['(overig)']);

    arsort($erbij);
    foreach ($erbij as $pad => $hits) {
        $hits = (int) $hits;
        if (isset($paden[$pad])) {
            $paden[$pad] = (int) $paden[$pad] + $hits;
        } elseif (count($paden) < $max) {
            $paden[$pad] = $hits;
        } else {
            $overig += $hits;
        }
    }
    if ($overig > 0) {
        $paden['(overig)'] = $overig;
    }

    // Leeg betekent geen datum: dan telt de andere.
    $eerste = [];
    foreach ([(string) $doel['eerste'], (string) $bron['eerste']] as $datum) {
        if ($datum !== '') {
            $eerste[] = $datum;
        }
    }
    sort($eerste);
    $laatste = [(string) $doel['laatste'], (string) $bron['laatste']];
    rsort($laatste);

    $dagen = array_values(array_unique(array_map('intval', array_merge((array) $doel['dagen'], (array) $bron['dagen']))));
    sort($dagen);

    $doel['paden']   = $paden;
    $doel['robots']  = (int) $doel['robots'] + (int) $bron['robots'];
    $doel['eerste']  = $eerste ? $eerste[0] : '';
    $doel['laatste'] = $laatste[0];
    $doel['dagen']   = $dagen;

    return $doel;
}

/**
 * Zet in één log de onbevestigde hits van Claude-User en Claude-SearchBot
 * over naar niet te controleren. Een rij die daar al staat wordt
 * samengevoegd; de onbevestigde rij valt daarna weg. Een log zonder zulke
 * rijen komt ongewijzigd terug.
 *
 * @param array|mixed $log
 * @return array|mixed
 */
function mm_aibots_log_anthropic_omzetten($log) {
    if (!is_array($log) || empty($log['bots']) || !is_array($log['bots'])) {
        return $log;
    }

    foreach (MM_AIBOTS_ANTHROPIC_NIET_TE_CONTROLEREN as $bot) {
        if (!isset($log['bots'][$bot][MM_AIBOTS_ONBEVESTIGD])) {
            continue;
        }
        $log['bots'][$bot][MM_AIBOTS_NIET_TE_CONTROLEREN] = mm_aibots_rij_samenvoegen(
            $log['bots'][$bot][MM_AIBOTS_NIET_TE_CONTROLEREN] ?? [],
            $log['bots'][$bot][MM_AIBOTS_ONBEVESTIGD],
            MM_AIBOTS_MAX_PADEN
        );
        unset($log['bots'][$bot][MM_AIBOTS_ONBEVESTIGD]);
    }

    return $log;
}

/**
 * Werkt de bestaande logs met controle eenmalig bij. Draait zodra de
 * versievlag ontbreekt of lager is, dus ook op een site die van 1.35.0 of
 * eerder in één keer naar een latere versie gaat (dan zijn er geen logs met
 * controle en zet hij alleen de vlag), en op een site waar de module pas na
 * de update aangaat. Daarna kost het niets: de vlag wordt automatisch
 * geladen.
 */
add_action('init', 'mm_aibots_crawl_bijwerken', 0);

function mm_aibots_crawl_bijwerken() {
    if (version_compare((string) get_option(MM_AIBOTS_CRAWL_VERSIE_OPTIE, ''), MM_AIBOTS_CRAWL_VERSIE, '>=')) {
        return;
    }

    global $wpdb;
    $namen = $wpdb->get_col(
        "SELECT option_name FROM {$wpdb->options} WHERE option_name LIKE 'mm\\_aibots\\_crawl\\_%'"
    );
    foreach ((array) $namen as $naam) {
        if (!preg_match('/^mm_aibots_crawl_\d{4}-\d{2}$/', (string) $naam)) {
            continue;
        }
        $log   = get_option($naam, null);
        $nieuw = mm_aibots_log_anthropic_omzetten($log);
        if ($nieuw !== $log) {
            update_option($naam, $nieuw, false);
        }
    }

    update_option(MM_AIBOTS_CRAWL_VERSIE_OPTIE, MM_AIBOTS_CRAWL_VERSIE, true);
}

/**
 * Ruimt logs op die ouder zijn dan zes maanden.
 */
add_action('mm_aibots_opschonen', 'mm_aibots_opschonen');

function mm_aibots_opschonen() {
    global $wpdb;
    $grens = gmdate('Y-m', strtotime('-6 months'));
    // De oude crawlerlogs (mm_aibots_JJJJ-MM), de nieuwe
    // (mm_aibots_crawl_JJJJ-MM) en de bezoekerslogs
    // (mm_aibots_bezoek_JJJJ-MM): de maand aan het eind telt. De IP-lijsten
    // hebben geen maand en blijven staan.
    $rijen = $wpdb->get_col(
        "SELECT option_name FROM {$wpdb->options} WHERE option_name LIKE 'mm\\_aibots\\_%'"
    );
    foreach ((array) $rijen as $naam) {
        if (preg_match('/(\d{4}-\d{2})$/', $naam, $m) && strcmp($m[1], $grens) < 0) {
            delete_option($naam);
        }
    }
}

add_action('init', function () {
    if (!wp_next_scheduled('mm_aibots_opschonen')) {
        wp_schedule_event(time() + HOUR_IN_SECONDS, 'daily', 'mm_aibots_opschonen');
    }
    // De eerste keer binnen een minuut, zodat de controle meteen werkt.
    if (!wp_next_scheduled(MM_AIBOTS_IPLIJSTEN_CRON)) {
        wp_schedule_event(time() + MINUTE_IN_SECONDS, 'weekly', MM_AIBOTS_IPLIJSTEN_CRON);
    }
}, 20);

/* -------------------------------------------------------------------------
 * Overzicht in de beheeromgeving
 * ---------------------------------------------------------------------- */

add_action('admin_menu', function () {
    add_options_page(
        'AI-bots',
        'AI-bots',
        'manage_options',
        'mm-aibots',
        'mm_aibots_pagina'
    );
});

/**
 * Het scherm stond tot en met 1.1.0 onder Gereedschap. Bladwijzers en
 * genoteerde links naar de oude plek blijven werken.
 *
 * Hangt aan admin_page_access_denied, de action die WordPress afvuurt vlak
 * voordat het "Je hebt geen toestemming om deze pagina te bekijken" toont.
 * Dat is precies wat er gebeurt bij tools.php?page=mm-aibots nu die pagina
 * daar niet meer geregistreerd staat, dus dit is het laatste moment waarop
 * we er nog tussen kunnen komen.
 *
 * Niet op admin_init: die toegangscheck staat in wp-admin/includes/menu.php,
 * en dat bestand wordt vanuit admin.php ingeladen voordat admin_init wordt
 * afgevuurd. Op admin_init zijn we dus al te laat.
 *
 * Deze action gaat af bij elke geweigerde beheerpagina, vandaar de twee
 * controles hieronder op pagenow en page.
 */
add_action('admin_page_access_denied', 'mm_aibots_stuur_oude_url_door');

function mm_aibots_stuur_oude_url_door() {
    global $pagenow;

    if ($pagenow !== 'tools.php') {
        return;
    }

    // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Alleen gelezen om te bepalen wat er getoond wordt, er wordt niets opgeslagen.
    if (!isset($_GET['page']) || $_GET['page'] !== 'mm-aibots') {
        return;
    }

    $doel = admin_url('options-general.php?page=mm-aibots');

    // De gekozen maand meenemen, anders komt een bladwijzer naar een
    // specifieke maand alsnog op de huidige maand uit.
    // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Alleen gelezen om te bepalen wat er getoond wordt, er wordt niets opgeslagen.
    if (isset($_GET['maand'])) {
        // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Alleen gelezen om te bepalen wat er getoond wordt, er wordt niets opgeslagen.
        $doel = add_query_arg('maand', sanitize_text_field(wp_unslash($_GET['maand'])), $doel);
    }

    wp_safe_redirect($doel);
    exit;
}

/**
 * Alle maanden waarvoor een log bestaat, nieuwste eerst: oud, nieuw en
 * bezoekers.
 */
function mm_aibots_maanden() {
    global $wpdb;

    $rijen = $wpdb->get_col(
        "SELECT option_name FROM {$wpdb->options} WHERE option_name LIKE 'mm\\_aibots\\_%' ORDER BY option_name DESC"
    );

    $maanden = [];
    foreach ((array) $rijen as $naam) {
        if (preg_match('/^mm_aibots_(?:bezoek_|crawl_)?(\d{4}-\d{2})$/', $naam, $m)) {
            $maanden[] = $m[1];
        }
    }

    $maanden = array_values(array_unique($maanden));
    rsort($maanden);

    return $maanden;
}

function mm_aibots_maandnaam($maand) {
    $tijd = strtotime($maand . '-01');

    return $tijd ? date_i18n('F Y', $tijd) : $maand;
}

function mm_aibots_datum($datum) {
    $tijd = strtotime((string) $datum);

    return $tijd ? date_i18n('j M', $tijd) : '';
}

function mm_aibots_pagina() {
    if (!current_user_can('manage_options')) {
        return;
    }

    $maanden = mm_aibots_maanden();

    echo '<div class="wrap"><h1>AI-bots</h1>';

    // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Alleen gelezen om te bepalen wat er getoond wordt, er wordt niets opgeslagen.
    if (!empty($_GET['lijsten-opgehaald'])) {
        echo '<div class="notice notice-success is-dismissible"><p>IP-lijsten opgehaald.</p></div>';
    }

    if (!$maanden) {
        echo '<p>Er is nog niets gelogd. Zodra een bekende AI-crawler de site bezoekt, of een bezoeker via een AI-antwoord binnenkomt, verschijnt hier een overzicht.</p>';
        mm_aibots_iplijsten_overzicht();
        mm_aibots_cache_formulier();
        echo '</div>';

        return;
    }

    // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- De maand wordt getoetst aan de gelogde maanden; alleen gelezen om te bepalen wat er getoond wordt, er wordt niets opgeslagen.
    $huidig = isset($_GET['maand']) ? sanitize_text_field(wp_unslash($_GET['maand'])) : $maanden[0];
    if (!in_array($huidig, $maanden, true)) {
        $huidig = $maanden[0];
    }

    if (count($maanden) > 1) {
        echo '<form method="get" style="margin:1em 0;">';
        echo '<input type="hidden" name="page" value="mm-aibots" />';
        echo '<label for="mm-aibots-maand">Maand: </label>';
        echo '<select name="maand" id="mm-aibots-maand" onchange="this.form.submit()">';
        foreach ($maanden as $maand) {
            printf(
                '<option value="%s"%s>%s</option>',
                esc_attr($maand),
                selected($maand, $huidig, false),
                esc_html(mm_aibots_maandnaam($maand))
            );
        }
        echo '</select></form>';
    } else {
        printf('<p><strong>%s</strong></p>', esc_html(mm_aibots_maandnaam($huidig)));
    }

    // Het sterkste signaal bovenaan: mensen die via een AI-antwoord komen.
    mm_aibots_bezoek_sectie($huidig);

    $nieuw = mm_aibots_log_lezen($huidig);
    $oud   = get_option('mm_aibots_' . $huidig, []);
    $oud   = is_array($oud) ? $oud : [];

    if ($nieuw !== null) {
        mm_aibots_crawl_sectie($nieuw);
    }

    if ($oud) {
        mm_aibots_oud_sectie($oud, $nieuw !== null);
    }

    if ($nieuw === null && !$oud) {
        echo '<h2>AI-crawlers</h2><p>Geen bezoeken van crawlers deze maand.</p>';
    }

    $gezien = array_merge(array_keys($oud), $nieuw !== null ? array_keys((array) $nieuw['bots']) : []);
    $gemist = array_diff(mm_aibots_lijst(), $gezien, mm_aibots_referentie());
    if ($gemist) {
        printf(
            '<p><em>Deze maand niet langsgeweest: %s.</em></p>',
            esc_html(implode(', ', $gemist))
        );
    }

    mm_aibots_iplijsten_overzicht();
    mm_aibots_cache_formulier();

    echo '</div>';
}

/**
 * Statussen in de volgorde van tonen, met hun naam op het scherm.
 */
function mm_aibots_statussen() {
    return [
        MM_AIBOTS_BEVESTIGD           => 'Bevestigd',
        MM_AIBOTS_ONBEVESTIGD         => 'Onbevestigd',
        MM_AIBOTS_NIET_TE_CONTROLEREN => 'Niet te controleren',
    ];
}

/**
 * Hits van één bot met één status: pagina's plus robots.txt.
 */
function mm_aibots_rij_hits($rij) {
    return array_sum((array) ($rij['paden'] ?? [])) + (int) ($rij['robots'] ?? 0);
}

/**
 * Het aantal verschillende pagina's. "(overig)" telt niet als pagina.
 */
function mm_aibots_rij_paginas($rij) {
    $paden = (array) ($rij['paden'] ?? []);
    unset($paden['(overig)']);

    return count($paden);
}

/**
 * Totaal per status over een groep bots.
 *
 * @return array<string, int>
 */
function mm_aibots_totalen($bots) {
    $totaal = array_fill_keys(array_keys(mm_aibots_statussen()), 0);
    foreach ((array) $bots as $statussen) {
        foreach ((array) $statussen as $status => $rij) {
            if (isset($totaal[$status])) {
                $totaal[$status] += mm_aibots_rij_hits($rij);
            }
        }
    }

    return $totaal;
}

function mm_aibots_uitleg() {
    echo '<div style="max-width:820px;margin:.5em 0 1em;padding:.6em 1em;background:#fff;border-left:4px solid #72aee6;">'
        . '<p style="margin:.4em 0;"><strong>Bevestigd</strong>: het verzoek kwam echt van de partij achter de bot. Het IP-adres staat in de lijst die OpenAI, Anthropic, Perplexity, Google, Apple en anderen zelf publiceren. Alleen deze cijfers zijn hard.</p>'
        . '<p style="margin:.4em 0;"><strong>Onbevestigd</strong>: er stond wel de naam van een bekende bot in het verzoek, maar het kwam niet van die partij. Iedereen kan zich ChatGPT of Googlebot noemen; meestal is dit een scanner of een scraper die zich vermomt. Tel dit niet als bezoek van een AI.</p>'
        . '<p style="margin:.4em 0;"><strong>Niet te controleren</strong>: de partij publiceert niet waar haar bot vandaan komt (Meta, ByteDance, You.com, Cohere, en Anthropic voor Claude-User en Claude-SearchBot), of de lijst was nog niet opgehaald. Kan echt zijn, kan nep zijn.</p>'
        . '</div>';
}

/**
 * De crawlers van een maand met controle.
 */
function mm_aibots_crawl_sectie($log) {
    $referentie = mm_aibots_referentie();
    $bots       = (array) $log['bots'];
    $ai         = array_diff_key($bots, array_flip($referentie));
    $ijk        = array_intersect_key($bots, array_flip($referentie));
    $totaal     = mm_aibots_totalen($ai);

    echo '<h2>AI-crawlers</h2>';

    printf(
        '<p><strong>%s %s van AI-crawlers bevestigd.</strong> Daarnaast %s onbevestigd en %s niet te controleren.</p>',
        esc_html((string) $totaal[MM_AIBOTS_BEVESTIGD]),
        esc_html($totaal[MM_AIBOTS_BEVESTIGD] === 1 ? 'bezoek' : 'bezoeken'),
        esc_html((string) $totaal[MM_AIBOTS_ONBEVESTIGD]),
        esc_html((string) $totaal[MM_AIBOTS_NIET_TE_CONTROLEREN])
    );

    mm_aibots_uitleg();

    mm_aibots_statustabel($ai);

    $tokens = array_filter(array_map('intval', (array) $log['tokens']));
    $scans  = (int) $log['scans'];
    if ($scans || $tokens) {
        echo '<h3>Genegeerd</h3><ul style="list-style:disc;margin-left:2em;max-width:820px;">';
        if ($scans) {
            printf(
                '<li><strong>%s %s genegeerd</strong>: verzoeken naar inbraakpaden zoals <code>/.env</code> of <code>/wp-config.php</code>, met de naam van een bot in de user agent. Tellen bij geen enkele bot mee.</li>',
                esc_html((string) $scans),
                esc_html($scans === 1 ? 'scan' : 'scans')
            );
        }
        foreach ($tokens as $naam => $aantal) {
            printf(
                '<li><strong>%s: %s nep</strong> (alleen robots.txt-token). Met deze naam komen geen echte verzoeken; hij bestaat alleen om in robots.txt te kiezen of de inhoud voor AI gebruikt mag worden.</li>',
                esc_html((string) $naam),
                esc_html((string) $aantal)
            );
        }
        echo '</ul>';
    }

    if ($ijk) {
        echo '<h2>Zoekmachines (ter vergelijking)</h2>';
        mm_aibots_statustabel($ijk);

        // Staat er een proxy of CDN voor de site die het IP-adres van de
        // bezoeker niet doorgeeft, dan is REMOTE_ADDR het adres van die
        // proxy en is niets bevestigd. Googlebot en Bingbot zijn dan het
        // eerste dat opvalt.
        $ijk_totaal = mm_aibots_totalen($ijk);
        if ($ijk_totaal[MM_AIBOTS_BEVESTIGD] === 0 && $ijk_totaal[MM_AIBOTS_ONBEVESTIGD] >= 10) {
            echo '<div class="notice notice-warning inline" style="max-width:820px;"><p>Geen enkel bezoek van Googlebot of Bingbot is bevestigd. '
                . 'Mogelijk staat er een proxy of CDN vóór de site (bijvoorbeeld Cloudflare) die het IP-adres van de bezoeker niet aan PHP doorgeeft. '
                . 'Dan is "onbevestigd" hier niet betrouwbaar en klopt de controle pas als de server het echte IP-adres in REMOTE_ADDR zet.</p></div>';
        }
    }
}

/**
 * Een tabel met per bot een regel per status, en daaronder per bot de
 * pagina's.
 */
function mm_aibots_statustabel($bots) {
    if (!$bots) {
        echo '<p>Geen bezoeken deze maand.</p>';

        return;
    }

    // Meeste bevestigde hits bovenaan, daarna het totaal.
    uksort($bots, function ($a, $b) use ($bots) {
        $ta = mm_aibots_totalen([$bots[$a]]);
        $tb = mm_aibots_totalen([$bots[$b]]);
        if ($ta[MM_AIBOTS_BEVESTIGD] !== $tb[MM_AIBOTS_BEVESTIGD]) {
            return $tb[MM_AIBOTS_BEVESTIGD] <=> $ta[MM_AIBOTS_BEVESTIGD];
        }

        return array_sum($tb) <=> array_sum($ta);
    });

    echo '<table class="widefat striped" style="max-width:1000px;margin-bottom:1em;"><thead><tr>'
        . '<th>Bot</th><th>Status</th><th>Hits</th><th>Pagina\'s</th><th>robots.txt</th><th>Dagen</th><th>Eerste</th><th>Laatste</th>'
        . '</tr></thead><tbody>';

    foreach ($bots as $bot => $statussen) {
        $regels = array_intersect_key(mm_aibots_statussen(), (array) $statussen);
        $eerste = true;
        foreach ($regels as $status => $label) {
            $rij = (array) $statussen[$status];
            echo '<tr>';
            if ($eerste) {
                printf('<td rowspan="%d"><strong>%s</strong></td>', (int) count($regels), esc_html((string) $bot));
                $eerste = false;
            }
            $kleur = $status === MM_AIBOTS_BEVESTIGD ? '#00a32a' : ($status === MM_AIBOTS_ONBEVESTIGD ? '#b32d2e' : '#646970');
            printf(
                '<td style="color:%s;">%s</td><td>%s</td><td>%s</td><td>%s</td><td>%s</td><td>%s</td><td>%s</td></tr>',
                esc_attr($kleur),
                esc_html($label),
                esc_html((string) mm_aibots_rij_hits($rij)),
                esc_html((string) mm_aibots_rij_paginas($rij) . (isset($rij['paden']['(overig)']) ? '+' : '')),
                esc_html((string) (int) ($rij['robots'] ?? 0)),
                esc_html((string) count((array) ($rij['dagen'] ?? []))),
                esc_html(mm_aibots_datum($rij['eerste'] ?? '')),
                esc_html(mm_aibots_datum($rij['laatste'] ?? ''))
            );
        }
    }

    echo '</tbody></table>';

    foreach ($bots as $bot => $statussen) {
        printf('<details style="max-width:820px;margin-bottom:.5em;"><summary>Pagina\'s van %s</summary>', esc_html((string) $bot));
        foreach (mm_aibots_statussen() as $status => $label) {
            if (empty($statussen[$status]['paden'])) {
                continue;
            }
            printf('<h4 style="margin:.8em 0 .3em;">%s</h4>', esc_html($label));
            mm_aibots_padentabel((array) $statussen[$status]['paden']);
        }
        echo '</details>';
    }
}

/**
 * Pagina's met hun aantal, meeste bovenaan. "(overig)" als laatste regel.
 */
function mm_aibots_padentabel($paden) {
    $overig = $paden['(overig)'] ?? null;
    unset($paden['(overig)']);
    arsort($paden);
    if ($overig !== null) {
        $paden['(overig)'] = $overig;
    }

    echo '<table class="widefat striped" style="margin-bottom:1em;"><thead><tr><th>Pagina</th><th style="width:100px;">Hits</th></tr></thead><tbody>';
    foreach ($paden as $pad => $aantal) {
        echo '<tr><td>';
        if ($pad === '(overig)') {
            echo '<em>overige pagina\'s</em>';
        } else {
            printf(
                '<a href="%s" target="_blank" rel="noopener">%s</a>',
                esc_url(home_url($pad)),
                esc_html($pad)
            );
        }
        printf('</td><td>%s</td></tr>', esc_html((string) $aantal));
    }
    echo '</tbody></table>';
}

/**
 * Een maand (of het begin van een maand) van vóór 1.36.0: alleen op naam
 * geteld, zonder controle.
 */
function mm_aibots_oud_sectie($log, $deels) {
    $referentie = mm_aibots_referentie();

    $totalen = [];
    foreach ($log as $bot => $paden) {
        $totalen[$bot] = array_sum((array) $paden);
    }
    arsort($totalen);

    $ai  = array_diff_key($totalen, array_flip($referentie));
    $ijk = array_intersect_key($totalen, array_flip($referentie));

    echo '<h2>Zonder controle</h2>';
    echo '<div class="notice notice-warning inline" style="max-width:820px;"><p>';
    echo $deels
        ? 'Deze maand is eerst nog geteld met een versie van vóór 1.36.0. '
        : 'Deze maand is geteld met een versie van vóór 1.36.0. ';
    echo 'Toen telde een bezoek alleen op de naam in de user agent, zonder controle van de herkomst. '
        . 'Hier zitten dus ook nepbezoeken tussen: scanners die zich als AI-bot voordoen, en Google-Extended en Applebot-Extended, die nooit echte verzoeken doen. '
        . 'Gebruik deze cijfers niet als bewijs dat een AI de site leest.</p></div>';

    printf(
        '<p>%s bezoeken op naam van AI-crawlers, verdeeld over %s namen.</p>',
        esc_html((string) array_sum($ai)),
        esc_html((string) count($ai))
    );

    mm_aibots_tabel('AI-crawlers, zonder controle', $ai, $log);

    if ($ijk) {
        mm_aibots_tabel('Zoekmachines, zonder controle', $ijk, $log);
    }
}

/**
 * Stand van de IP-lijsten, met een knop om ze nu op te halen.
 */
function mm_aibots_iplijsten_overzicht() {
    $lijsten = mm_aibots_iplijsten_bewaard();
    $volgende = wp_next_scheduled(MM_AIBOTS_IPLIJSTEN_CRON);

    echo '<details style="max-width:1000px;margin:2em 0 1em;"><summary><strong>IP-lijsten</strong></summary>';
    echo '<p class="description">De lijsten die OpenAI, Anthropic, Perplexity, Google, Bing, Apple en anderen zelf publiceren. Wekelijks opgehaald; mislukt dat, dan blijft de vorige lijst gelden.';
    if ($volgende) {
        printf(' Volgende keer: %s.', esc_html(wp_date('j F Y H:i', $volgende)));
    }
    echo '</p>';

    echo '<table class="widefat striped" style="margin-bottom:1em;"><thead><tr><th>Lijst</th><th>Bereiken</th><th>Opgehaald</th><th>Laatste melding</th></tr></thead><tbody>';
    foreach (mm_aibots_bronlijsten() as $sleutel => $bron) {
        $lijst = isset($lijsten[$sleutel]) && is_array($lijsten[$sleutel]) ? $lijsten[$sleutel] : [];
        printf(
            '<tr><td><a href="%s" target="_blank" rel="noopener">%s</a></td><td>%s</td><td>%s</td><td>%s</td></tr>',
            esc_url($bron['url']),
            esc_html($bron['naam']),
            esc_html((string) count((array) ($lijst['bereiken'] ?? []))),
            esc_html(!empty($lijst['opgehaald']) ? wp_date('j M Y H:i', (int) $lijst['opgehaald']) : 'nog niet'),
            esc_html((string) ($lijst['fout'] ?? ''))
        );
    }
    echo '</tbody></table>';

    echo '<form method="post" action="' . esc_url(admin_url('admin-post.php')) . '">';
    echo '<input type="hidden" name="action" value="mm_aibots_iplijsten" />';
    wp_nonce_field('mm_aibots_iplijsten');
    submit_button('Lijsten nu ophalen', 'secondary', 'submit', false);
    echo '</form></details>';
}

add_action('admin_post_mm_aibots_iplijsten', 'mm_aibots_iplijsten_nu');

function mm_aibots_iplijsten_nu() {
    if (!current_user_can('manage_options')) {
        wp_die('Geen toegang.');
    }
    check_admin_referer('mm_aibots_iplijsten');

    mm_aibots_iplijsten_ophalen();

    wp_safe_redirect(add_query_arg('lijsten-opgehaald', '1', admin_url('options-general.php?page=mm-aibots')));
    exit;
}

/* -------------------------------------------------------------------------
 * Instelling: AI-crawlers buiten de cache houden
 *
 * Het blok in .htaccess zelf regelt de toolkit, zie "AI-bots:
 * LiteSpeed-cache overslaan" in mediamora-toolkit.php.
 * ---------------------------------------------------------------------- */

function mm_aibots_cache_formulier() {
    $litespeed = mm_toolkit_litespeed_server() === true;
    $aan = (bool) get_option(MM_TOOLKIT_AIBOTS_CACHE_OPTIE, false);

    // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Alleen gelezen om te bepalen wat er getoond wordt, er wordt niets opgeslagen.
    if (!empty($_GET['cache-opgeslagen'])) {
        echo '<div class="notice notice-success is-dismissible"><p>Opgeslagen.</p></div>';
    }

    echo '<h2>Instelling</h2>';
    echo '<form method="post" action="' . esc_url(admin_url('admin-post.php')) . '" style="max-width:820px;margin:1em 0 1.5em;">';
    echo '<input type="hidden" name="action" value="mm_aibots_cache" />';
    wp_nonce_field('mm_aibots_cache');

    printf(
        '<label><input type="checkbox" name="mm_aibots_cache" value="1"%s%s /> <strong>AI-crawlers buiten de cache houden</strong></label>',
        checked($aan, true, false),
        disabled(!$litespeed, true, false)
    );

    if (!$litespeed) {
        echo ' <span style="color:#646970;">Alleen op LiteSpeed.</span>';
    }

    echo '<p class="description">LiteSpeed geeft gecachete pagina\'s zonder dat WordPress draait, en dan wordt een bezoek niet geteld. '
        . 'Met dit vinkje krijgen AI-crawlers altijd een verse pagina, zodat elk bezoek meetelt. '
        . 'Dat geeft meer serverbelasting, vooral bij drukke crawlers als GPTBot en Bytespider. '
        . 'Googlebot en Bingbot blijven gecachet; hun aantallen blijven daardoor te laag en zijn dan niet meer één op één te vergelijken met die van de AI-crawlers.</p>';

    if ($aan && get_transient('mm_toolkit_aibots_htaccess_fout')) {
        echo '<p style="color:#b32d2e;">Kon .htaccess niet bijwerken: AI-crawlers krijgen nog gecachete pagina\'s.</p>';
    }

    if ($litespeed) {
        submit_button('Opslaan', 'secondary', 'submit', false);
    }

    echo '</form>';
}

add_action('admin_post_mm_aibots_cache', 'mm_aibots_cache_opslaan');

function mm_aibots_cache_opslaan() {
    if (!current_user_can('manage_options')) {
        wp_die('Geen toegang.');
    }
    check_admin_referer('mm_aibots_cache');

    update_option(MM_TOOLKIT_AIBOTS_CACHE_OPTIE, !empty($_POST['mm_aibots_cache']), false);

    // Een nieuwe poging, ook als het eerder misging.
    delete_transient('mm_toolkit_aibots_htaccess_fout');
    mm_toolkit_aibots_cache_bijwerken(mm_toolkit_aibots_cache_gewenst());

    wp_safe_redirect(add_query_arg('cache-opgeslagen', '1', admin_url('options-general.php?page=mm-aibots')));
    exit;
}

/**
 * Tabel in de oude vorm: [naam => [pad => aantal]]. Voor de oude maanden en
 * voor de bezoekers vanuit AI-antwoorden.
 */
function mm_aibots_tabel($titel, $totalen, $log) {
    printf('<h2>%s</h2>', esc_html($titel));

    if (!$totalen) {
        echo '<p>Geen bezoeken deze maand.</p>';

        return;
    }

    foreach ($totalen as $bot => $totaal) {
        $paden = isset($log[$bot]) ? (array) $log[$bot] : [];
        arsort($paden);

        printf(
            '<h3 style="margin-bottom:.3em;">%s <span style="font-weight:400;color:#646970;">(%s %s, %s %s)</span></h3>',
            esc_html($bot),
            esc_html((string) $totaal),
            esc_html($totaal === 1 ? 'bezoek' : 'bezoeken'),
            esc_html((string) count($paden)),
            esc_html(count($paden) === 1 ? 'pagina' : 'pagina\'s')
        );

        echo '<table class="widefat striped" style="max-width:820px;margin-bottom:1.5em;"><thead><tr><th>Pagina</th><th style="width:100px;">Bezoeken</th></tr></thead><tbody>';

        foreach ($paden as $pad => $aantal) {
            echo '<tr><td>';
            if ($pad === '(overig)') {
                echo '<em>overige pagina\'s</em>';
            } else {
                printf(
                    '<a href="%s" target="_blank" rel="noopener">%s</a>',
                    esc_url(home_url($pad)),
                    esc_html($pad)
                );
            }
            printf('</td><td>%s</td></tr>', esc_html((string) $aantal));
        }

        echo '</tbody></table>';
    }
}

/* -------------------------------------------------------------------------
 * Bezoekers vanuit AI-antwoorden
 *
 * De crawlers hierboven laten zien dat een AI de site leest. Dit deel telt
 * de mensen die daarna echt doorklikken: bezoekers met een AI-dienst als
 * verwijzer (chatgpt.com, perplexity.ai, ...) of met zo'n dienst in
 * utm_source (ChatGPT zet utm_source=chatgpt.com achter zijn links).
 *
 * Tellen gebeurt in de browser: een echte bezoeker krijgt op LiteSpeed
 * meestal een gecachete pagina zonder dat PHP draait. Een klein script in
 * de pagina kijkt naar de verwijzer en de URL, en meldt alleen een bezoek
 * als het om een AI-dienst gaat. Dat gaat via admin-ajax.php, omdat ASE
 * de REST API voor bezoekers vaak dichtzet.
 *
 * Geen cookies, geen sessionStorage, geen IP-adres: alleen een teller per
 * maand, per bron en per pagina. Een herlaadactie telt daardoor opnieuw.
 * Google AI Overviews en AI Mode komen binnen als google.com en zijn zo
 * niet van gewoon zoekverkeer te onderscheiden; die staan in het rapport
 * Generatieve AI van Search Console.
 * ---------------------------------------------------------------------- */

/**
 * Bekende AI-diensten. Per dienst de verwijzers (domein, subdomeinen tellen
 * mee) en de woorden waaraan een utm_source herkend wordt. Een utm_source
 * die gelijk is aan een van de domeinen telt ook.
 */
function mm_aibots_bronnen() {
    return [
        'ChatGPT'    => ['hosts' => ['chatgpt.com', 'chat.openai.com'], 'utm' => ['chatgpt', 'openai']],
        'Perplexity' => ['hosts' => ['perplexity.ai'], 'utm' => ['perplexity']],
        'Gemini'     => ['hosts' => ['gemini.google.com', 'bard.google.com'], 'utm' => ['gemini']],
        'Copilot'    => ['hosts' => ['copilot.microsoft.com', 'copilot.cloud.microsoft', 'm365.cloud.microsoft'], 'utm' => ['copilot']],
        'Claude'     => ['hosts' => ['claude.ai'], 'utm' => ['claude.ai', 'anthropic']],
        'Mistral'    => ['hosts' => ['chat.mistral.ai'], 'utm' => ['mistral']],
        'DeepSeek'   => ['hosts' => ['chat.deepseek.com'], 'utm' => ['deepseek']],
        'Meta AI'    => ['hosts' => ['meta.ai'], 'utm' => ['meta.ai']],
        'Grok'       => ['hosts' => ['grok.com'], 'utm' => ['grok']],
        'You.com'    => ['hosts' => ['you.com'], 'utm' => ['you.com']],
    ];
}

/**
 * Zet een host of utm-waarde om naar kleine letters, zonder www. en
 * zonder punt aan het eind.
 */
function mm_aibots_bron_normaal($waarde) {
    $waarde = strtolower(trim((string) $waarde));
    $waarde = preg_replace('/^www\./', '', $waarde);

    return rtrim(mb_substr($waarde, 0, 100), '.');
}

/**
 * Welke AI-dienst hoort bij deze verwijzer of utm_source? Lege tekst als
 * het geen bekende dienst is. De verwijzer gaat voor.
 *
 * @param string $host Host van de verwijzer, zonder pad.
 * @param string $utm  Waarde van utm_source.
 * @return string
 */
function mm_aibots_bron($host, $utm) {
    $host = mm_aibots_bron_normaal($host);
    $utm  = mm_aibots_bron_normaal($utm);

    if ($host !== '') {
        foreach (mm_aibots_bronnen() as $naam => $bron) {
            foreach ($bron['hosts'] as $domein) {
                if ($host === $domein || substr($host, -strlen('.' . $domein)) === '.' . $domein) {
                    return $naam;
                }
            }
        }
    }

    if ($utm !== '') {
        foreach (mm_aibots_bronnen() as $naam => $bron) {
            if (in_array($utm, $bron['hosts'], true)) {
                return $naam;
            }
            foreach ($bron['utm'] as $woord) {
                if (strpos($utm, $woord) !== false) {
                    return $naam;
                }
            }
        }
    }

    return '';
}

/**
 * Hoogt de teller op voor één bezoek. Zelfde opbouw als het crawlerlog:
 * [bron => [pad => aantal]], met dezelfde padenlimiet.
 */
function mm_aibots_bezoek_tel($bron, $pad) {
    $key = 'mm_aibots_bezoek_' . gmdate('Y-m');
    $log = get_option($key, []);
    if (!is_array($log)) {
        $log = [];
    }

    if (!isset($log[$bron])) {
        $log[$bron] = [];
    }

    if (isset($log[$bron][$pad])) {
        $log[$bron][$pad]++;
    } elseif (count($log[$bron]) < MM_AIBOTS_MAX_PADEN) {
        $log[$bron][$pad] = 1;
    } else {
        $log[$bron]['(overig)'] = (int) ($log[$bron]['(overig)'] ?? 0) + 1;
    }

    update_option($key, $log, false);
}

/**
 * Beoordeelt een melding uit de browser en telt hem als hij klopt.
 *
 * Een melding kan iedereen sturen, dus de server beslist: alleen een
 * bekende bron, een pagina op deze site en geen crawler als user agent.
 * Komt de melding met een Origin van een ander domein, dan telt hij niet.
 *
 * @param array  $data   De POST-velden h (host verwijzer), u (utm_source), p (pad).
 * @param string $ua     User agent van de melding.
 * @param string $origin Origin-header van de melding, of leeg.
 * @return string De getelde bron, of leeg als er niets geteld is.
 */
function mm_aibots_bezoek_verwerk($data, $ua, $origin) {
    $data = is_array($data) ? $data : [];

    if ($origin !== '') {
        $eigen = strtolower((string) wp_parse_url(home_url(), PHP_URL_HOST));
        $van   = strtolower((string) wp_parse_url($origin, PHP_URL_HOST));
        if ($van === '' || preg_replace('/^www\./', '', $van) !== preg_replace('/^www\./', '', $eigen)) {
            return '';
        }
    }

    // Ook de robots.txt-tokens: daarmee doet geen echte bezoeker een verzoek.
    foreach (array_merge(mm_aibots_lijst(), mm_aibots_tokens()) as $naam) {
        if (stripos((string) $ua, $naam) !== false) {
            return '';
        }
    }

    $host = isset($data['h']) ? sanitize_text_field(wp_unslash((string) $data['h'])) : '';
    $utm  = isset($data['u']) ? sanitize_text_field(wp_unslash((string) $data['u'])) : '';
    $bron = mm_aibots_bron($host, $utm);
    if ($bron === '') {
        return '';
    }

    $pad = mm_aibots_pad(isset($data['p']) ? (string) $data['p'] : '/');
    if (mm_aibots_is_bestand($pad)) {
        return '';
    }

    mm_aibots_bezoek_tel($bron, $pad);

    return $bron;
}

add_action('wp_ajax_nopriv_mm_aibezoek', 'mm_aibots_bezoek_ontvang');
add_action('wp_ajax_mm_aibezoek', 'mm_aibots_bezoek_ontvang');

function mm_aibots_bezoek_ontvang() {
    // phpcs:disable WordPress.Security.NonceVerification.Missing, WordPress.Security.ValidatedSanitizedInput.MissingUnslash, WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Openbaar baken vanaf gecachete pagina's, dus geen nonce mogelijk. mm_aibots_bezoek_verwerk() schoont de velden zelf op; user-agent en Origin worden alleen vergeleken.
    mm_aibots_bezoek_verwerk(
        $_POST,
        isset($_SERVER['HTTP_USER_AGENT']) ? (string) $_SERVER['HTTP_USER_AGENT'] : '',
        isset($_SERVER['HTTP_ORIGIN']) ? (string) $_SERVER['HTTP_ORIGIN'] : ''
    );
    // phpcs:enable WordPress.Security.NonceVerification.Missing, WordPress.Security.ValidatedSanitizedInput.MissingUnslash, WordPress.Security.ValidatedSanitizedInput.InputNotSanitized

    // Het script kijkt niet naar het antwoord.
    status_header(204);
    exit;
}

/**
 * Het script in de pagina. Doet niets tenzij verwijzer of utm_source bij
 * een bekende AI-dienst hoort; de lijst komt uit mm_aibots_bronnen(), zodat
 * er maar één plek is om een dienst toe te voegen.
 *
 * In de head en met data-no-optimize/data-no-defer, zodat LiteSpeed het
 * niet uitstelt tot de eerste muisbeweging: wie meteen weer weggaat, telt
 * dan ook.
 */
add_action('wp_head', 'mm_aibots_bezoek_script', 1);

function mm_aibots_bezoek_script() {
    if (is_admin() || is_user_logged_in() || is_feed() || is_robots()) {
        return;
    }

    $hosts = [];
    $utm   = [];
    foreach (mm_aibots_bronnen() as $bron) {
        $hosts = array_merge($hosts, $bron['hosts']);
        $utm   = array_merge($utm, $bron['utm']);
    }

    $instellingen = wp_json_encode([
        'a' => admin_url('admin-ajax.php'),
        'h' => array_values(array_unique($hosts)),
        'u' => array_values(array_unique($utm)),
    ]);

    $js = '(function(c){try{'
        . 'var h="",r=document.referrer,u="";'
        . 'if(r){h=new URL(r).hostname.toLowerCase().replace(/^www\./,"");}'
        . 'if(h===location.hostname.toLowerCase().replace(/^www\./,"")){h="";}'
        . 'u=(new URLSearchParams(location.search).get("utm_source")||"").toLowerCase();'
        . 'function t(w,s){if(!w)return false;for(var i=0;i<c.h.length;i++){var d=c.h[i];if(w===d||(!s&&w.slice(-d.length-1)==="."+d))return true;}'
        . 'if(s){for(var j=0;j<c.u.length;j++){if(w.indexOf(c.u[j])!==-1)return true;}}return false;}'
        . 'if(!t(h,false)&&!t(u,true))return;'
        . 'var d=new URLSearchParams();d.append("action","mm_aibezoek");d.append("h",h);d.append("u",u);d.append("p",location.pathname);'
        . 'if(navigator.sendBeacon){navigator.sendBeacon(c.a,d);}else{fetch(c.a,{method:"POST",body:d,keepalive:true,credentials:"omit"});}'
        . '}catch(e){}})(' . $instellingen . ');';

    wp_print_inline_script_tag($js, [
        'id'                => 'mm-aibezoek',
        'data-no-optimize'  => '1',
        'data-no-defer'     => '1',
        'data-cfasync'      => 'false',
    ]);
}

/**
 * Het blok bovenaan het AI-bots-scherm.
 */
function mm_aibots_bezoek_sectie($maand) {
    $log = get_option('mm_aibots_bezoek_' . $maand, []);
    if (!is_array($log)) {
        $log = [];
    }

    $totalen = [];
    foreach ($log as $bron => $paden) {
        $totalen[$bron] = array_sum((array) $paden);
    }
    arsort($totalen);

    printf(
        '<p>%s %s vanuit AI-antwoorden.</p>',
        esc_html((string) array_sum($totalen)),
        esc_html(array_sum($totalen) === 1 ? 'bezoeker' : 'bezoekers')
    );

    mm_aibots_tabel('Bezoekers vanuit AI-antwoorden', $totalen, $log);

    echo '<p class="description" style="max-width:820px;margin-bottom:2em;">'
        . 'Mensen die via een link in ChatGPT, Perplexity, Gemini, Copilot, Claude of een andere AI-dienst op de site komen, per landingspagina. '
        . 'Herkend aan de verwijzer of aan utm_source. Zonder cookies en zonder IP-adres; herladen telt opnieuw, ingelogde gebruikers tellen niet. '
        . 'Google AI Overviews en AI Mode zijn hier niet te zien: die komen binnen als gewoon Google-verkeer en staan in Search Console onder Generatieve AI.</p>';
}

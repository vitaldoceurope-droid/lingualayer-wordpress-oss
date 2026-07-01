<?php
/**
 * Plugin Name:       LinguaLayer — AI Translation
 * Plugin URI:        https://viataling.com
 * Description:       Translate your whole WordPress site automatically with AI through the LinguaLayer Gateway — no content duplication, includes forms and dynamic content. Add your license key and you're done.
 * Version:           1.1.0
 * Requires at least: 5.6
 * Requires PHP:      7.4
 * Author:            Mohamed Hounaini (ViataLing)
 * Author URI:        https://viataling.com
 * License:           MIT
 * Text Domain:       lingualayer
 *
 * ───────────────────────────────────────────────────────────────────────────
 * Architecture (gateway mode):
 *   This plugin is a THIN client. It does NOT run any LLM locally. It reuses
 *   the exact same browser client (lingua.js) and the same managed Gateway as
 *   the LinguaLayer Laravel package, so a WordPress site behaves identically:
 *
 *     1. wp_head  → injects <meta name="lingua-config">; the browser client
 *                   lingua.js is BUNDLED (assets/lingua.js) and enqueued locally
 *     2. REST     → /wp-json/lingualayer/v1/translate-input  (form input → source)
 *                   /wp-json/lingualayer/v1/translate-dom    (source → target)
 *                   These proxy to the Gateway server-side, attaching the
 *                   X-License-Key header. The license key NEVER reaches the
 *                   browser.
 *
 * Fail-safe contract: every Gateway call is wrapped. On ANY error the endpoint
 * returns the original text, so a network/LLM/license failure can never break
 * the host site — exactly like the Laravel package's atomic guarantee.
 * ───────────────────────────────────────────────────────────────────────────
 */

if (! defined('ABSPATH')) {
    exit; // No direct access.
}

define('LINGUALAYER_WP_VERSION', '1.1.0');
define('LINGUALAYER_OPTION', 'lingualayer_settings');

/* ===========================================================================
 * Settings
 * ======================================================================== */

/**
 * Read the plugin settings, merged over safe defaults. NEVER returns a partial
 * array, so callers can rely on every key existing.
 *
 * @return array<string,string>
 */
function lingualayer_get_settings()
{
    $defaults = array(
        'gateway_url'       => 'https://viataling.com',
        'license_key'       => '',
        'source_language'   => 'en',
        'target_languages'  => '', // comma-separated codes; empty = use license/all
        'selector_position' => 'top-right',
        'selector_style'    => 'flags',
        'verify_ssl'        => '1',
    );

    $saved = get_option(LINGUALAYER_OPTION, array());
    if (! is_array($saved)) {
        $saved = array();
    }

    return array_merge($defaults, $saved);
}

/**
 * The full built-in language set (mirrors the Laravel package's
 * config/lingua.php supported_languages). code => [name, flag].
 *
 * @return array<string,array<string,string>>
 */
function lingualayer_all_languages()
{
    return array(
        'es'  => array('name' => 'Español',           'flag' => '🇪🇸'),
        'en'  => array('name' => 'English',           'flag' => '🇬🇧'),
        'fr'  => array('name' => 'Français',          'flag' => '🇫🇷'),
        'de'  => array('name' => 'Deutsch',           'flag' => '🇩🇪'),
        'it'  => array('name' => 'Italiano',          'flag' => '🇮🇹'),
        'pt'  => array('name' => 'Português',         'flag' => '🇵🇹'),
        'nl'  => array('name' => 'Nederlands',        'flag' => '🇳🇱'),
        'pl'  => array('name' => 'Polski',            'flag' => '🇵🇱'),
        'ru'  => array('name' => 'Русский',           'flag' => '🇷🇺'),
        'uk'  => array('name' => 'Українська',        'flag' => '🇺🇦'),
        'cs'  => array('name' => 'Čeština',           'flag' => '🇨🇿'),
        'sk'  => array('name' => 'Slovenčina',        'flag' => '🇸🇰'),
        'ro'  => array('name' => 'Română',            'flag' => '🇷🇴'),
        'hu'  => array('name' => 'Magyar',            'flag' => '🇭🇺'),
        'el'  => array('name' => 'Ελληνικά',          'flag' => '🇬🇷'),
        'bg'  => array('name' => 'Български',          'flag' => '🇧🇬'),
        'hr'  => array('name' => 'Hrvatski',          'flag' => '🇭🇷'),
        'sr'  => array('name' => 'Српски',            'flag' => '🇷🇸'),
        'sv'  => array('name' => 'Svenska',           'flag' => '🇸🇪'),
        'no'  => array('name' => 'Norsk',             'flag' => '🇳🇴'),
        'da'  => array('name' => 'Dansk',             'flag' => '🇩🇰'),
        'fi'  => array('name' => 'Suomi',             'flag' => '🇫🇮'),
        'tr'  => array('name' => 'Türkçe',            'flag' => '🇹🇷'),
        'ar'  => array('name' => 'العربية',           'flag' => '🇸🇦'),
        'he'  => array('name' => 'עברית',             'flag' => '🇮🇱'),
        'fa'  => array('name' => 'فارسی',             'flag' => '🇮🇷'),
        'ur'  => array('name' => 'اردو',              'flag' => '🇵🇰'),
        'hi'  => array('name' => 'हिन्दी',              'flag' => '🇮🇳'),
        'bn'  => array('name' => 'বাংলা',             'flag' => '🇧🇩'),
        'ta'  => array('name' => 'தமிழ்',             'flag' => '🇮🇳'),
        'zh'  => array('name' => '中文',               'flag' => '🇨🇳'),
        'ja'  => array('name' => '日本語',             'flag' => '🇯🇵'),
        'ko'  => array('name' => '한국어',             'flag' => '🇰🇷'),
        'th'  => array('name' => 'ไทย',               'flag' => '🇹🇭'),
        'vi'  => array('name' => 'Tiếng Việt',        'flag' => '🇻🇳'),
        'id'  => array('name' => 'Bahasa Indonesia',  'flag' => '🇮🇩'),
        'ms'  => array('name' => 'Bahasa Melayu',     'flag' => '🇲🇾'),
        'fil' => array('name' => 'Filipino',          'flag' => '🇵🇭'),
        'sw'  => array('name' => 'Kiswahili',         'flag' => '🇰🇪'),
        'ca'  => array('name' => 'Català',            'flag' => '🇦🇩'),
    );
}

/** Form field names that must NEVER be translated. @return array<int,string> */
function lingualayer_excluded_fields()
{
    return array('password', 'password_confirmation', '_token', 'token', 'email', 'phone', 'tel', 'url', 'file', 'image');
}

/** Field-name substrings whose fields must be skipped. @return array<int,string> */
function lingualayer_skip_field_patterns()
{
    return array(
        'name', 'firstname', 'first_name', 'lastname', 'last_name',
        'username', 'company', 'organization', 'address', 'city',
        'country', 'zip', 'postal', 'code', 'nif', 'dni', 'cif',
    );
}

/**
 * The host this site serves, for the Gateway's domain-binding check. Never
 * emits localhost/127.0.0.1 (returns '' instead) so a misconfigured site can
 * never send a bogus domain to the Gateway.
 *
 * @return string
 */
function lingualayer_domain()
{
    $host = wp_parse_url(home_url(), PHP_URL_HOST);
    if (! is_string($host) || $host === '' || $host === 'localhost' || $host === '127.0.0.1') {
        return '';
    }

    return $host;
}

/**
 * The languages the selector should offer: the source language + the chosen
 * targets (admin override, else the license entitlement, else all built-ins).
 * Never returns an empty list.
 *
 * @param array<string,string> $opts
 * @return array<string,array<string,string>>
 */
function lingualayer_selector_languages($opts)
{
    $all = lingualayer_all_languages();

    $targets = array_filter(array_map('trim', explode(',', (string) $opts['target_languages'])));
    if (empty($targets)) {
        $allowed = get_transient('lingualayer_allowed_languages');
        if (is_array($allowed) && ! empty($allowed)) {
            $targets = $allowed;
        } else {
            return $all; // unrestricted
        }
    }

    $keep = array_merge(array(strtolower($opts['source_language'])), array_map('strtolower', $targets));

    $filtered = array();
    foreach ($all as $code => $meta) {
        if (in_array(strtolower($code), $keep, true)) {
            $filtered[$code] = $meta;
        }
    }

    return empty($filtered) ? $all : $filtered;
}

/* ===========================================================================
 * Front-end injection — the only thing the page needs (zero-touch for visitors)
 * ======================================================================== */

add_action('wp_head', 'lingualayer_inject_head', 1);
function lingualayer_inject_head()
{
    $opts = lingualayer_get_settings();

    // Not configured → do absolutely nothing. A bare install never mutates the
    // site's output until a gateway URL + license key are entered.
    if ($opts['gateway_url'] === '' || $opts['license_key'] === '') {
        return;
    }

    $config = array(
        'source_language'     => $opts['source_language'],
        'supported_languages' => lingualayer_selector_languages($opts),
        'selector_position'   => $opts['selector_position'],
        'selector_style'      => $opts['selector_style'],
        'auto_detect'         => true,
        'translate_input_url' => rest_url('lingualayer/v1/translate-input'),
        'translate_dom_url'   => rest_url('lingualayer/v1/translate-dom'),
        'excluded_fields'     => lingualayer_excluded_fields(),
        'skip_field_patterns' => lingualayer_skip_field_patterns(),
    );

    // Config is exposed as a data attribute; esc_attr keeps it XSS-safe and
    // passes Plugin Check. The bundled lingua.js reads meta[name="lingua-config"]
    // and JSON.parses it. The client itself is enqueued LOCALLY in
    // lingualayer_enqueue_assets() — never loaded from a remote server.
    $json = wp_json_encode($config, JSON_UNESCAPED_UNICODE);

    echo "\n<meta name=\"lingua-config\" content=\"" . esc_attr($json) . "\">\n";
}

/**
 * Enqueue the BUNDLED browser client. WordPress.org requires a plugin's
 * executable JavaScript to ship inside the package (not be fetched from a
 * remote server), so lingua.js lives in assets/ and is served by the site.
 */
add_action('wp_enqueue_scripts', 'lingualayer_enqueue_assets');
function lingualayer_enqueue_assets()
{
    $opts = lingualayer_get_settings();
    if ($opts['gateway_url'] === '' || $opts['license_key'] === '') {
        return;
    }

    wp_enqueue_script(
        'lingualayer',
        plugins_url('assets/lingua.js', __FILE__),
        array(),
        LINGUALAYER_WP_VERSION,
        true
    );
}

/* ===========================================================================
 * REST proxy endpoints — call the Gateway server-side (license stays secret)
 * ======================================================================== */

add_action('rest_api_init', 'lingualayer_register_routes');
function lingualayer_register_routes()
{
    // Public, like the Laravel package's /lingua/translate-* routes. The real
    // spend guard is the Gateway itself (license + quota + rate limiting).
    register_rest_route('lingualayer/v1', '/translate-dom', array(
        'methods'             => 'POST',
        'callback'            => 'lingualayer_rest_translate_dom',
        'permission_callback' => '__return_true',
    ));

    register_rest_route('lingualayer/v1', '/translate-input', array(
        'methods'             => 'POST',
        'callback'            => 'lingualayer_rest_translate_input',
        'permission_callback' => '__return_true',
    ));
}

/**
 * Anti-abuse guard: bound the work a single public request can trigger, so a
 * caller cannot fan one request out into huge billed Gateway batches.
 *
 * @param mixed $fields
 * @return bool true if within limits
 */
function lingualayer_request_within_limits($fields)
{
    if (! is_array($fields) || count($fields) > 200) {
        return false;
    }
    $bytes = 0;
    foreach ($fields as $v) {
        if (is_string($v)) {
            $bytes += strlen($v);
            if ($bytes > 100000) { // ~100 KB of text per request
                return false;
            }
        }
    }

    return true;
}

/**
 * Best-effort per-IP throttle so a flood of translate calls cannot exhaust the
 * host's PHP workers (each call holds a worker for the Gateway round-trip).
 *
 * @return bool true if the caller is over the limit and should be refused
 */
function lingualayer_rate_limited()
{
    $ip = isset($_SERVER['REMOTE_ADDR']) ? sanitize_text_field(wp_unslash($_SERVER['REMOTE_ADDR'])) : '';
    if ($ip === '') {
        return false;
    }
    $key   = 'lingualayer_rl_' . md5($ip);
    $count = (int) get_transient($key);
    if ($count >= 120) { // > 120 translate requests / minute / IP
        return true;
    }
    set_transient($key, $count + 1, MINUTE_IN_SECONDS);

    return false;
}

/**
 * Make our two endpoints TRULY public — for logged-in visitors too.
 *
 * WordPress' REST API rejects any request from a logged-in user (valid auth
 * cookie) with HTTP 403 "rest_cookie_invalid_nonce" when no X-WP-Nonce is sent.
 * The shared lingua.js does not send that nonce (it carries a Laravel-style
 * X-CSRF-TOKEN), so without this an admin/member browsing the site would get
 * 403s on every translate call. We short-circuit the cookie-nonce check for
 * OUR namespace only; the endpoints perform no privileged action, so this is
 * safe — the real spend guard is the Gateway's own license + quota.
 *
 * @param mixed $result
 * @return mixed
 */
add_filter('rest_authentication_errors', 'lingualayer_public_rest_routes', 5);
function lingualayer_public_rest_routes($result)
{
    // Skip the nonce ONLY for the route WordPress will ACTUALLY dispatch — never
    // for a route merely *named* in the URL path. WP::parse_request() resolves a
    // single effective `rest_route` with precedence $_POST > $_GET > URL path.
    //
    // Matching the path (or OR-ing several sources) is exploitable: an attacker
    // could POST to /wp-json/lingualayer/v1/translate-dom while overriding
    // rest_route=/wp/v2/users in the body — WordPress would dispatch the
    // privileged core route while we skipped its CSRF nonce (site-wide REST
    // CSRF). So we compute the effective route exactly as WP does, honouring the
    // same precedence, and only skip the nonce when THAT route is ours.
    // Prefer the route WordPress ALREADY resolved during WP::parse_request().
    // This filter fires later (inside serve_request), so query_vars['rest_route']
    // is the exact route WP will dispatch — reading it makes "the route we trust"
    // identical by construction to "the route WP dispatches", immune to any drift.
    if (isset($GLOBALS['wp']->query_vars['rest_route']) && is_string($GLOBALS['wp']->query_vars['rest_route'])) {
        $route = (string) $GLOBALS['wp']->query_vars['rest_route'];
    } elseif (isset($_POST['rest_route'])) { // phpcs:ignore WordPress.Security.NonceVerification.Missing
        // Fallback, honouring WP's own precedence $_POST > $_GET > path.
        $route = is_string($_POST['rest_route']) ? (string) wp_unslash($_POST['rest_route']) : '';
    } elseif (isset($_GET['rest_route'])) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended
        $route = is_string($_GET['rest_route']) ? (string) wp_unslash($_GET['rest_route']) : '';
    } else {
        $uri    = isset($_SERVER['REQUEST_URI']) ? (string) wp_unslash($_SERVER['REQUEST_URI']) : '';
        $path   = (string) wp_parse_url($uri, PHP_URL_PATH);
        $prefix = '/' . rest_get_url_prefix() . '/';
        $pos    = strpos($path, $prefix);
        $route  = ($pos !== false) ? substr($path, $pos + strlen($prefix) - 1) : '';
    }

    if (strpos(ltrim($route, '/'), 'lingualayer/v1/') === 0) {
        return true; // our endpoints are intentionally public → skip the nonce gate
    }

    return $result;
}

/**
 * source_language → target_lang. Mirrors the Laravel /lingua/translate-dom
 * route: key-preserving, fail-safe (empty object on any failure → JS keeps the
 * source text).
 *
 * @param WP_REST_Request $req
 * @return WP_REST_Response
 */
function lingualayer_rest_translate_dom($req)
{
    $opts   = lingualayer_get_settings();
    $source = $opts['source_language'];

    $fields = $req->get_param('fields');
    $target = $req->get_param('target_lang');
    if (! $target) {
        $target = $req->get_header('X-Lingua-Lang');
    }
    if (! $target) {
        $target = $source;
    }

    if (! is_array($fields) || empty($fields) || $target === $source
        || lingualayer_rate_limited() || ! lingualayer_request_within_limits($fields)) {
        return new WP_REST_Response(array('fields' => (object) array()), 200);
    }

    $keys   = array_keys($fields);
    $values = array();
    foreach ($fields as $v) {
        $values[] = is_string($v) ? $v : '';
    }

    $translated = lingualayer_gateway_translate_batch($values, $source, $target);
    if ($translated === null) {
        return new WP_REST_Response(array('fields' => (object) array()), 200);
    }

    $out = array();
    foreach ($keys as $i => $k) {
        $out[$k] = isset($translated[$i]) ? $translated[$i] : $values[$i];
    }

    return new WP_REST_Response(array('fields' => $out), 200);
}

/**
 * Form input (typed in the user's UI language) → source_language. Mirrors the
 * Laravel /lingua/translate-input route, including excluded fields + skip
 * patterns. Fail-safe: returns the originals on any failure (never blocks a
 * form submit).
 *
 * @param WP_REST_Request $req
 * @return WP_REST_Response
 */
function lingualayer_rest_translate_input($req)
{
    $opts     = lingualayer_get_settings();
    $source   = $opts['source_language'];
    $userLang = $req->get_param('source_lang');
    if (! $userLang) {
        $userLang = $source;
    }

    $fields = $req->get_param('fields');

    if ($userLang === $source || ! is_array($fields) || empty($fields)
        || lingualayer_rate_limited() || ! lingualayer_request_within_limits($fields)) {
        return new WP_REST_Response(array('fields' => $fields), 200);
    }

    $excluded     = lingualayer_excluded_fields();
    $skipPatterns = lingualayer_skip_field_patterns();

    $toTranslate = array();
    $fieldNames  = array();
    $skipped     = array();

    foreach ($fields as $name => $value) {
        if (in_array($name, $excluded, true)) {
            $skipped[$name] = $value;
            continue;
        }

        $nameLower   = strtolower((string) $name);
        $matchesSkip = false;
        foreach ($skipPatterns as $pattern) {
            if (strpos($nameLower, strtolower($pattern)) !== false) {
                $matchesSkip = true;
                break;
            }
        }
        if ($matchesSkip) {
            $skipped[$name] = $value;
            continue;
        }

        // mb_strlen guarded: a host without the mbstring extension must not
        // fatal here — fall back to strlen. (|| short-circuits so trim() never
        // runs on a non-string.)
        if (! is_string($value) || (function_exists('mb_strlen') ? mb_strlen(trim($value)) : strlen(trim($value))) < 2) {
            $skipped[$name] = $value;
            continue;
        }

        $toTranslate[] = $value;
        $fieldNames[]  = $name;
    }

    if (empty($toTranslate)) {
        return new WP_REST_Response(array('fields' => $fields), 200);
    }

    // The values were typed in $userLang — translate them INTO $source so the
    // WordPress form handler receives data in the site's native language.
    $translated = lingualayer_gateway_translate_batch($toTranslate, $userLang, $source);
    if ($translated === null) {
        return new WP_REST_Response(array('fields' => $fields), 200);
    }

    $result = $skipped;
    foreach ($fieldNames as $i => $name) {
        $result[$name] = isset($translated[$i]) ? $translated[$i] : $toTranslate[$i];
    }

    return new WP_REST_Response(array('fields' => $result), 200);
}

/* ===========================================================================
 * Gateway HTTP client
 * ======================================================================== */

/**
 * POST a batch of texts to the Gateway and return the positional translations,
 * or null on ANY failure (caller falls back to the source text).
 *
 * @param array<int,string> $texts
 * @return array<int,string>|null
 */
function lingualayer_gateway_translate_batch($texts, $source, $target)
{
    $opts = lingualayer_get_settings();
    if ($opts['gateway_url'] === '' || $opts['license_key'] === '' || empty($texts)) {
        return null;
    }

    $url  = rtrim($opts['gateway_url'], '/') . '/api/v1/translate-batch';
    $body = array(
        'texts'         => array_values($texts),
        'source'        => $source,
        'target'        => $target,
        'client_domain' => lingualayer_domain(),
    );

    $args = array(
        'timeout'   => 30,
        'sslverify' => $opts['verify_ssl'] !== '0',
        'headers'   => array(
            'Content-Type'              => 'application/json',
            'Accept'                    => 'application/json',
            'X-License-Key'             => $opts['license_key'],
            'X-Lingua-Version'          => LINGUALAYER_WP_VERSION . '-wp',
            'X-Lingua-Domain'           => lingualayer_domain(),
            'User-Agent'                => 'LinguaLayer-WP/' . LINGUALAYER_WP_VERSION,
        ),
        'body'      => wp_json_encode($body),
    );

    $resp = wp_remote_post($url, $args);

    if (is_wp_error($resp)) {
        return null;
    }
    if ((int) wp_remote_retrieve_response_code($resp) !== 200) {
        return null;
    }

    $data = json_decode(wp_remote_retrieve_body($resp), true);
    $translations = isset($data['translations']) ? $data['translations'] : null;

    if (! is_array($translations) || count($translations) !== count($texts)) {
        return null;
    }

    return array_values($translations);
}

/**
 * Verify the license against the Gateway. Returns [bool valid, string message]
 * and, on success, caches the plan's allowed languages for the selector.
 *
 * @param array<string,string> $opts
 * @return array{0:bool,1:string}
 */
function lingualayer_verify_license($opts)
{
    if ($opts['gateway_url'] === '' || $opts['license_key'] === '') {
        return array(false, __('Enter a Gateway URL and a license key first.', 'lingualayer'));
    }

    $url  = rtrim($opts['gateway_url'], '/') . '/api/v1/license/verify';
    $args = array(
        'timeout'   => 15,
        'sslverify' => $opts['verify_ssl'] !== '0',
        'headers'   => array(
            'Content-Type'               => 'application/json',
            'Accept'                     => 'application/json',
        ),
        'body'      => wp_json_encode(array(
            'license_key' => $opts['license_key'],
            'domain'      => lingualayer_domain(),
        )),
    );

    $resp = wp_remote_post($url, $args);
    if (is_wp_error($resp)) {
        return array(false, __('Could not reach the Gateway: ', 'lingualayer') . $resp->get_error_message());
    }

    $data  = json_decode(wp_remote_retrieve_body($resp), true);
    $valid = is_array($data) && ! empty($data['valid']);

    if ($valid) {
        $allowed = (isset($data['allowed_languages']) && is_array($data['allowed_languages']) && ! empty($data['allowed_languages']))
            ? array_values($data['allowed_languages'])
            : null;
        if ($allowed !== null) {
            set_transient('lingualayer_allowed_languages', $allowed, DAY_IN_SECONDS);
        } else {
            delete_transient('lingualayer_allowed_languages');
        }
        $plan = isset($data['plan']) ? (string) $data['plan'] : 'unknown';

        return array(true, __('License valid. Plan: ', 'lingualayer') . $plan);
    }

    $reason = is_array($data) && isset($data['reason']) ? (string) $data['reason'] : __('invalid', 'lingualayer');

    return array(false, __('License verification failed: ', 'lingualayer') . $reason);
}

/* ===========================================================================
 * Admin settings page
 * ======================================================================== */

add_action('admin_menu', 'lingualayer_admin_menu');
function lingualayer_admin_menu()
{
    add_options_page(
        'LinguaLayer',
        'LinguaLayer',
        'manage_options',
        'lingualayer',
        'lingualayer_settings_page'
    );
}

add_action('admin_init', 'lingualayer_register_settings');
function lingualayer_register_settings()
{
    register_setting('lingualayer_group', LINGUALAYER_OPTION, 'lingualayer_sanitize_settings');
}

/**
 * Sanitize + (re)verify the license whenever settings are saved.
 *
 * @param mixed $input
 * @return array<string,string>
 */
function lingualayer_sanitize_settings($input)
{
    $position = isset($input['selector_position']) ? sanitize_text_field($input['selector_position']) : 'top-right';
    if (! in_array($position, array('top-right', 'top-left', 'bottom-right', 'bottom-left'), true)) {
        $position = 'top-right';
    }

    $style = isset($input['selector_style']) ? sanitize_text_field($input['selector_style']) : 'flags';
    if (! in_array($style, array('flags', 'names', 'both'), true)) {
        $style = 'flags';
    }

    $clean = array(
        'gateway_url'       => isset($input['gateway_url']) ? esc_url_raw(trim($input['gateway_url'])) : '',
        'license_key'       => isset($input['license_key']) ? sanitize_text_field(trim($input['license_key'])) : '',
        'source_language'   => isset($input['source_language']) ? sanitize_text_field(strtolower(trim($input['source_language']))) : 'en',
        'target_languages'  => isset($input['target_languages']) ? sanitize_text_field(strtolower(trim($input['target_languages']))) : '',
        'selector_position' => $position,
        'selector_style'    => $style,
        'verify_ssl'        => (isset($input['verify_ssl']) && $input['verify_ssl'] === '1') ? '1' : '0',
    );

    if ($clean['source_language'] === '') {
        $clean['source_language'] = 'en';
    }

    // Live license check so the admin gets immediate feedback + the selector
    // learns the plan's allowed languages.
    list($valid, $message) = lingualayer_verify_license($clean);
    set_transient('lingualayer_license_status', array('valid' => $valid, 'message' => $message), HOUR_IN_SECONDS);

    return $clean;
}

function lingualayer_settings_page()
{
    if (! current_user_can('manage_options')) {
        return;
    }

    $opts   = lingualayer_get_settings();
    $status = get_transient('lingualayer_license_status');
    $rest   = esc_url(rest_url('lingualayer/v1/translate-dom'));
    ?>
    <div class="wrap">
        <h1>LinguaLayer — <?php esc_html_e('AI Translation', 'lingualayer'); ?></h1>
        <p><?php esc_html_e('Translate your whole site automatically through the LinguaLayer Gateway. Enter your license key and pick your languages — visitors get a language selector and every page is translated on the fly.', 'lingualayer'); ?></p>

        <?php if (is_array($status)) : ?>
            <div class="notice <?php echo $status['valid'] ? 'notice-success' : 'notice-error'; ?>">
                <p><strong><?php echo esc_html($status['message']); ?></strong></p>
            </div>
        <?php endif; ?>

        <?php if ($opts['gateway_url'] === '' || $opts['license_key'] === '') : ?>
            <div class="notice notice-warning">
                <p><?php esc_html_e('LinguaLayer is installed but not active yet — add your Gateway URL and license key below.', 'lingualayer'); ?></p>
            </div>
        <?php endif; ?>

        <form method="post" action="options.php">
            <?php settings_fields('lingualayer_group'); ?>
            <table class="form-table" role="presentation">
                <tr>
                    <th scope="row"><label for="ll_gateway_url"><?php esc_html_e('Gateway URL', 'lingualayer'); ?></label></th>
                    <td>
                        <input name="<?php echo esc_attr(LINGUALAYER_OPTION); ?>[gateway_url]" id="ll_gateway_url" type="url" class="regular-text" value="<?php echo esc_attr($opts['gateway_url']); ?>" placeholder="https://viataling.com" />
                        <p class="description"><?php esc_html_e('Your LinguaLayer Gateway endpoint.', 'lingualayer'); ?></p>
                    </td>
                </tr>
                <tr>
                    <th scope="row"><label for="ll_license_key"><?php esc_html_e('License key', 'lingualayer'); ?></label></th>
                    <td>
                        <input name="<?php echo esc_attr(LINGUALAYER_OPTION); ?>[license_key]" id="ll_license_key" type="text" class="regular-text" value="<?php echo esc_attr($opts['license_key']); ?>" placeholder="LL-XXXX-XXXX-XXXX-XXXX" autocomplete="off" />
                        <p class="description"><?php esc_html_e('Stays on the server — never sent to the browser.', 'lingualayer'); ?></p>
                    </td>
                </tr>
                <tr>
                    <th scope="row"><label for="ll_source"><?php esc_html_e('Source language', 'lingualayer'); ?></label></th>
                    <td>
                        <input name="<?php echo esc_attr(LINGUALAYER_OPTION); ?>[source_language]" id="ll_source" type="text" class="small-text" value="<?php echo esc_attr($opts['source_language']); ?>" placeholder="en" />
                        <p class="description"><?php esc_html_e('The language your content is written in (ISO 639-1, e.g. en, es, fr).', 'lingualayer'); ?></p>
                    </td>
                </tr>
                <tr>
                    <th scope="row"><label for="ll_targets"><?php esc_html_e('Target languages', 'lingualayer'); ?></label></th>
                    <td>
                        <input name="<?php echo esc_attr(LINGUALAYER_OPTION); ?>[target_languages]" id="ll_targets" type="text" class="regular-text" value="<?php echo esc_attr($opts['target_languages']); ?>" placeholder="en,fr,de" />
                        <p class="description"><?php esc_html_e('Comma-separated codes to offer in the selector. Leave empty to use your license entitlement (or all languages).', 'lingualayer'); ?></p>
                    </td>
                </tr>
                <tr>
                    <th scope="row"><label for="ll_pos"><?php esc_html_e('Selector position', 'lingualayer'); ?></label></th>
                    <td>
                        <select name="<?php echo esc_attr(LINGUALAYER_OPTION); ?>[selector_position]" id="ll_pos">
                            <?php
                            foreach (array('top-right', 'top-left', 'bottom-right', 'bottom-left') as $pos) {
                                printf(
                                    '<option value="%s" %s>%s</option>',
                                    esc_attr($pos),
                                    selected($opts['selector_position'], $pos, false),
                                    esc_html($pos)
                                );
                            }
                            ?>
                        </select>
                    </td>
                </tr>
                <tr>
                    <th scope="row"><label for="ll_style"><?php esc_html_e('Selector style', 'lingualayer'); ?></label></th>
                    <td>
                        <select name="<?php echo esc_attr(LINGUALAYER_OPTION); ?>[selector_style]" id="ll_style">
                            <?php
                            foreach (array('flags', 'names', 'both') as $style) {
                                printf(
                                    '<option value="%s" %s>%s</option>',
                                    esc_attr($style),
                                    selected($opts['selector_style'], $style, false),
                                    esc_html($style)
                                );
                            }
                            ?>
                        </select>
                    </td>
                </tr>
                <tr>
                    <th scope="row"><?php esc_html_e('Verify SSL', 'lingualayer'); ?></th>
                    <td>
                        <label>
                            <input type="checkbox" name="<?php echo esc_attr(LINGUALAYER_OPTION); ?>[verify_ssl]" value="1" <?php checked($opts['verify_ssl'], '1'); ?> />
                            <?php esc_html_e('Verify the Gateway TLS certificate (recommended; leave enabled in production).', 'lingualayer'); ?>
                        </label>
                    </td>
                </tr>
            </table>
            <?php submit_button(__('Save & verify license', 'lingualayer')); ?>
        </form>

        <hr />
        <h2><?php esc_html_e('Health check', 'lingualayer'); ?></h2>
        <p><?php esc_html_e('Proxy endpoint (the browser posts here, never to the Gateway):', 'lingualayer'); ?> <code><?php echo esc_url($rest); ?></code></p>
        <p class="description"><?php esc_html_e('After saving with a valid license, open any page on your site: a language selector appears and switching language translates the page.', 'lingualayer'); ?></p>
    </div>
    <?php
}

/* ===========================================================================
 * Lifecycle
 * ======================================================================== */

register_activation_hook(__FILE__, 'lingualayer_activate');
function lingualayer_activate()
{
    if (get_option(LINGUALAYER_OPTION, null) === null) {
        add_option(LINGUALAYER_OPTION, lingualayer_get_settings());
    }
}

register_deactivation_hook(__FILE__, 'lingualayer_deactivate');
function lingualayer_deactivate()
{
    delete_transient('lingualayer_allowed_languages');
    delete_transient('lingualayer_license_status');
}

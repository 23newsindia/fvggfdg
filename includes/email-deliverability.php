<?php
/**
 * Email deliverability helpers for your newsletter/download emails.
 * - Keeps ALL methods from your old class (same names & signatures).
 * - Improves header hygiene (no duplicate Content-Type / List-Unsubscribe).
 * - Safer detection of "our" emails (supports X-WNS, X-Plugin, subject hints, legacy).
 * - Sets PHPMailer Sender/MessageID correctly (helps Return-Path).
 *
 * NOTE: For best inboxing (esp. Gmail), also configure DNS:
 *   SPF (TXT), DKIM (selector), DMARC (p=quarantine or p=none at first).
 */
if (!defined('ABSPATH')) { exit; }

if (!class_exists('WNS_Email_Deliverability')):

class WNS_Email_Deliverability {

    /**
     * Initialize deliverability enhancements
     */
    public static function init() {
        // Enhance outgoing mail (headers/content) only for our emails
        add_filter('wp_mail',               array(__CLASS__, 'enhance_email_headers'), 10, 1);
        add_action('phpmailer_init',        array(__CLASS__, 'configure_phpmailer'));
        add_filter('wns_email_batch_size',  array(__CLASS__, 'adjust_batch_size_by_time'));
        add_filter('wns_email_content',     array(__CLASS__, 'optimize_email_content'), 10, 2);
        add_action('wp_mail_succeeded',     array(__CLASS__, 'track_email_success'));
        add_action('wp_mail_failed',        array(__CLASS__, 'track_email_failure'));
    }

    /**
     * Enhance email headers for better deliverability
     * (keeps your old behavior but prevents duplicates and supports markers)
     */
    public static function enhance_email_headers($args) {
        // Only touch "our" emails
        if (!self::is_newsletter_email($args)) {
            return $args;
        }

        $site_name   = get_bloginfo('name');
        $site_domain = parse_url(home_url(), PHP_URL_HOST);
        $admin_email = sanitize_email(get_option('admin_email'));
        if (!$admin_email) {
            // fallback — WordPress will provide default if needed
            $admin_email = 'no-reply@' . ($site_domain ?: 'localhost');
        }

        // Normalize incoming headers to a flat array of "Name: value"
        $incoming = array();
        if (isset($args['headers']) && !empty($args['headers'])) {
            if (is_array($args['headers'])) {
                $incoming = array_map('strval', $args['headers']);
            } else {
                $incoming = preg_split('/\r\n|\n|\r/', (string) $args['headers']);
            }
        }

        // Strip any existing Content-Type / List-Unsubscribe to avoid duplicates
        $cleaned = array();
$has_ct = false;
$has_list_unsub = false;

foreach ($incoming as $h) {
    $h = trim((string)$h);
    if ($h === '') { continue; }

    if (stripos($h, 'Content-Type:') === 0) {
        if (!$has_ct) {           // keep the first one
            $cleaned[] = $h;
            $has_ct = true;
        }
        continue;                  // drop any duplicates
    }
    if (stripos($h, 'List-Unsubscribe:') === 0) {
        if (!$has_list_unsub) {    // keep the first one
            $cleaned[] = $h;
            $has_list_unsub = true;
        }
        continue;
    }
    $cleaned[] = $h;
}









        // Build List-Unsubscribe (URL + mailto)
$recipient_email = is_array($args['to']) ? reset($args['to']) : $args['to'];
$recipient_email = sanitize_email($recipient_email);

$unsub_url = (function_exists('wns_get_unsubscribe_link') && $recipient_email)
    ? wns_get_unsubscribe_link($recipient_email)
    : home_url('/unsubscribe/');

// Do NOT encode the email address itself; encode only query parts if needed
$mailto = 'mailto:' . $admin_email . '?subject=unsubscribe';

// Enhanced headers
$enhanced_headers = array(
    // Authentication / identity
    'From: ' . $site_name . ' <' . $admin_email . '>',
    'Reply-To: ' . $admin_email,
    'Sender: ' . $admin_email,
    'Return-Path: ' . $admin_email,

    // Content type & encoding
    $has_ct ? null : 'Content-Type: text/html; charset=UTF-8',
    'Content-Transfer-Encoding: 8bit',
    'MIME-Version: 1.0',

    // RFC 2369 / 8058 list headers
    'List-ID: ' . $site_name . ' Newsletter <newsletter.' . $site_domain . '>',
    $has_list_unsub ? null : 'List-Unsubscribe: <' . esc_url($unsub_url) . '>, <' . $mailto . '>',
    'List-Unsubscribe-Post: List-Unsubscribe=One-Click',
    'List-Archive: <' . esc_url(home_url()) . '>',
    'List-Owner: <mailto:' . $admin_email . '>',
    'List-Subscribe: <' . esc_url(home_url()) . '>',

    // Client hints
    'X-Mailer: WordPress/' . get_bloginfo('version') . ' - Newsletter System',
    'X-Priority: 3',
    'X-MSMail-Priority: Normal',
    'Importance: Normal',

    // Bulk classification
    'Precedence: bulk',
    'Auto-Submitted: auto-generated',

    // Gmail / responders
    'X-Google-Original-From: ' . $admin_email,
    'X-Auto-Response-Suppress: All',

    // Feedback / campaign
    'X-Campaign-ID: newsletter-' . date('Y-m-d'),
    'X-Mailer-LID: ' . md5($site_domain . date('Y-m-d')),

    // Security-ish headers
    'X-Content-Type-Options: nosniff',
    'X-Frame-Options: DENY',
);



        // Drop nulls
        $enhanced_headers = array_values(array_filter($enhanced_headers, fn($v)=>!is_null($v)));
        $args['headers'] = !empty($cleaned) ? array_merge($cleaned, $enhanced_headers) : $enhanced_headers;
        // Merge back
        if (!empty($cleaned)) {
            $args['headers'] = array_merge($cleaned, $enhanced_headers);
        } else {
            $args['headers'] = $enhanced_headers;
        }

        return $args;
    }
    
    
    
    
    

    /**
     * Configure PHPMailer for optimal delivery
     * (same as your old, with Sender/MessageID)
     */
    public static function configure_phpmailer($phpmailer) {
        $phpmailer->CharSet       = 'UTF-8';
        $phpmailer->Encoding      = '8bit';
        $phpmailer->WordWrap      = 78;
        $phpmailer->SMTPKeepAlive = true;
        $phpmailer->Timeout       = 30;
        if (property_exists($phpmailer, 'SMTPTimeout')) {
            $phpmailer->SMTPTimeout = 30;
        }

        $domain = parse_url(home_url(), PHP_URL_HOST);
        $phpmailer->MessageID = '<' . uniqid('', true) . '@' . $domain . '>';

        // Proper envelope sender -> influences Return-Path
        $admin_email = sanitize_email(get_option('admin_email'));
        if (!empty($admin_email)) {
            $phpmailer->Sender = $admin_email;
        }
    }

    /**
     * Adjust batch size based on time of day and reputation (unchanged)
     */
    public static function adjust_batch_size_by_time($batch_size) {
        $current_hour     = (int) date('H');
        $reputation_score = self::get_email_reputation_score();

        if ($current_hour >= 9 && $current_hour <= 17) {
            $batch_size = min($batch_size, 50);
        }
        if ($reputation_score < 0.8) {
            $batch_size = min($batch_size, 25);
        } elseif ($reputation_score > 0.95) {
            $batch_size = min((int) round($batch_size * 1.5), 200);
        }
        return $batch_size;
    }

    /**
     * Content optimizer (keeps all your old helpers)
     */
    public static function optimize_email_content($content, $type = 'newsletter') {
        $content = self::preserve_urls_in_content($content);
        $content = self::remove_spam_triggers($content);
        $content = self::ensure_text_html_balance($content);
        $content = self::ensure_unsubscribe_compliance($content);
        $content = self::add_view_in_browser_link($content);
        return $content;
    }

    /**
     * Keep raw URL case (no-op here; your templates already handle it)
     */
    private static function preserve_urls_in_content($content) {
        // Intentionally leave URLs untouched here; your template layer may sanitize.
        return $content;
    }

    /**
     * Remove common spammy patterns (unchanged)
     */
    private static function remove_spam_triggers($content) {
        $spam_words = array(
            'FREE!', 'URGENT!', 'ACT NOW!', 'LIMITED TIME!',
            'CLICK HERE NOW', 'MAKE MONEY FAST', 'GUARANTEED',
            'NO OBLIGATION', 'RISK FREE', 'CASH BONUS'
        );
        foreach ($spam_words as $word) {
            $content = str_ireplace($word, ucwords(strtolower($word)), $content);
        }
        // excessive punctuation/caps
        $content = preg_replace('/!{2,}/', '!', $content);
        $content = preg_replace('/\?{2,}/', '?', $content);
        $content = preg_replace_callback('/[A-Z]{4,}/', function($m){
            return ucfirst(strtolower($m[0]));
        }, $content);
        return $content;
    }

    /**
     * Ensure alt text & non-generic anchors
     */
    private static function ensure_text_html_balance($content) {
        // add alt if missing
        $content = preg_replace(
            '/<img([^>]*?)(?:alt=["\'][^"\']*["\'])?([^>]*?)>/i',
            '<img$1 alt="Newsletter Image"$2>',
            $content
        );
        // generic link text -> descriptive
        $content = preg_replace(
            '/<a([^>]*)>(?:\s*(?:click here|here|link)\s*)<\/a>/i',
            '<a$1>Read More</a>',
            $content
        );
        return $content;
    }

    /**
     * Ensure unsubscribe link is present (unchanged)
     */
    private static function ensure_unsubscribe_compliance($content) {
        if (strpos($content, '{unsubscribe_link}') === false) {
            $content .= '<br><br><small><a href="{unsubscribe_link}">Unsubscribe from this newsletter</a></small>';
        }
        return $content;
    }

    /**
     * Add view-in-browser line (unchanged)
     */
    private static function add_view_in_browser_link($content) {
        $browser_link = '<p style="text-align: center; font-size: 12px; color: #666;">'
            . 'Having trouble viewing this email? <a href="' . esc_url(home_url()) . '">View it in your browser</a>'
            . '</p>';
        return $browser_link . $content;
    }

    /**
     * Decide if this email is ours.
     * Backward compatible with your OLD logic + supports new markers.
     */
    private static function is_newsletter_email($args) {
        $headers = isset($args['headers']) ? $args['headers'] : array();
        $subject = isset($args['subject']) ? (string) $args['subject'] : '';

        // Normalize to string
        if (is_array($headers)) {
            $headers_str = implode("\n", array_map('strval', $headers));
        } else {
            $headers_str = (string) $headers;
        }

        // 1) New markers (preferred)
        if (preg_match('/^\s*X-WNS:/mi', $headers_str))   { return true; }
        if (preg_match('/^\s*X-Plugin:\s*WP Newsletter Plugin/i', $headers_str)) { return true; }

        // 2) Legacy heuristic (your old behavior)
        if (stripos($headers_str, 'newsletter') !== false) { return true; }

        // 3) Subject hint (helps when headers are minimal)
        if (preg_match('/\b(newsletter|download|verify|verification)\b/i', $subject)) { return true; }

        // 4) Allow themes/plugins to force-enable
        if (apply_filters('wns_is_plugin_email', false, $args)) { return true; }

        return false;
    }

    /**
     * Track success/failure (unchanged)
     */
    public static function track_email_success($mail_data = null) {
        $stats = get_option('wns_email_stats', array(
            'sent' => 0,
            'failed' => 0,
            'last_reset' => time(),
        ));
        $stats['sent']++;
        update_option('wns_email_stats', $stats);
    }

    public static function track_email_failure($wp_error) {
        $stats = get_option('wns_email_stats', array(
            'sent' => 0,
            'failed' => 0,
            'last_reset' => time(),
        ));
        $stats['failed']++;
        update_option('wns_email_stats', $stats);

        if (is_wp_error($wp_error)) {
            error_log('WNS Email Failure: ' . $wp_error->get_error_message());
        } else {
            error_log('WNS Email Failure (unknown)');
        }
    }

    /**
     * Reputation score (unchanged)
     */
    private static function get_email_reputation_score() {
        $stats = get_option('wns_email_stats', array(
            'sent' => 0,
            'failed' => 0,
            'last_reset' => time(),
        ));
        $total = (int) $stats['sent'] + (int) $stats['failed'];
        if ($total === 0) {
            return 1.0;
        }
        return (int) $stats['sent'] / $total;
    }

    /**
     * Progressive delay helper (unchanged)
     */
    public static function get_progressive_delay($batch_number) {
        $base_delay = 60; // 1 minute
        $progressive_delay = $base_delay * (1 + ($batch_number * 0.1));
        return min($progressive_delay, 600); // cap at 10 minutes
    }
}

endif;

// Bootstrap once
if (!defined('WNS_DELIVERABILITY_INIT')) {
    define('WNS_DELIVERABILITY_INIT', true);
    // Safe timing for filters
    add_action('plugins_loaded', array('WNS_Email_Deliverability', 'init'));
}

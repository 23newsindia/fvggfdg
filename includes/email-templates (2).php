<?php
if (!defined('ABSPATH')) { exit; }

class WNS_Email_Templates
{
    /**
     * Helper: preserve URL case inside content while keeping basic safety.
     */
    public static function preserve_url_case_in_content($content) {
        $urls = [];
        $processed_content = preg_replace_callback('/https?:\/\/[^\s"]+/', function ($matches) use (&$urls) {
            $placeholder = '__URL__' . count($urls) . '__';
            $urls[$placeholder] = $matches[0];
            return $placeholder;
        }, $content);

        // Allow basic HTML but avoid scripts; then auto-paragraph
        $processed_content = wpautop(wp_kses_post($processed_content));

        foreach ($urls as $placeholder => $original_url) {
            if (filter_var($original_url, FILTER_VALIDATE_URL)) {
                $processed_content = str_replace($placeholder, $original_url, $processed_content);
            }
        }
        return $processed_content;
    }

    /**
     * Minimal wrapper with inline CSS only (no <head>, no <style>).
     */
    public static function get_email_wrapper($content, $title = '') {
        $site_name  = get_bloginfo('name');
        $site_url   = home_url();
        $year       = date_i18n('Y');
        $preheader  = $title ? $title . ' — ' . date_i18n('M j, Y') : $site_name;

        // Hidden preheader (Gmail inbox preview)
        $preheader_html = '<div style="opacity:0;color:transparent;height:0;width:0;max-height:0;max-width:0;overflow:hidden;font-size:1px;line-height:1px">'
            . esc_html($preheader) . '</div>';

        $footer_left  = '&copy; ' . esc_html($year) . ' ' . esc_html($site_name)
            . '<br><a href="' . esc_url($site_url . '/privacy') . '" style="color:#666;text-decoration:underline">Privacy policy</a>'
            . ' | <a href="' . esc_url($site_url . '/terms') . '" style="color:#666;text-decoration:underline">Terms of use</a><br>'
            . esc_html(parse_url($site_url, PHP_URL_HOST));

        // {recipient_email} usually replaced upstream by the sender
        $footer_right = 'Email sent to {recipient_email}<br>'
            . '<a href="' . esc_url($site_url . '/unsubscribe') . '" style="color:#666;text-decoration:underline">Unsubscribe</a>'
            . ' | <a href="' . esc_url($site_url) . '" style="color:#666;text-decoration:underline">Visit Website</a>';

        return '
<table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0" style="background-color:#FFFFFE">
  <tr>
    <td align="center" style="padding:0">
      <table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0" style="width:100%;max-width:788px;background-color:#FFFFFE">

        <tr>
          <td style="padding:24px 14px">
            ' . $preheader_html . '
            ' . $content . '
            <table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0" style="border-top:1px solid #e8e8e8;margin-top:32px">
              <tr>
                <td style="padding:16px 14px">
                  <table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0">
                    <tr>
                      <td style="color:#666;font-family:-apple-system, BlinkMacSystemFont, \'Segoe UI\', Roboto, Helvetica, Arial, sans-serif;font-size:12px;line-height:1.4;padding:4px 0" width="50%">
                        ' . $footer_left . '
                      </td>
                      <td align="right" width="50%" style="color:#666;font-family:-apple-system, BlinkMacSystemFont, \'Segoe UI\', Roboto, Helvetica, Arial, sans-serif;font-size:12px;line-height:1.4;padding:4px 0">
                        ' . $footer_right . '
                      </td>
                    </tr>
                  </table>
                </td>
              </tr>
            </table>
          </td>
        </tr>
      </table>
    </td>
  </tr>
</table>';
    }

    /**
     * Newsletter (freeform) content with inline styles only.
     */
    public static function get_newsletter_template($subject, $content) {
        $title_style = 'margin:0;color:#000;font-family:-apple-system, BlinkMacSystemFont, \'Segoe UI\', Roboto, Helvetica, Arial, sans-serif;font-size:32px;font-weight:700;line-height:1.3';
        $date_style  = 'color:#999;font-family:-apple-system, BlinkMacSystemFont, \'Segoe UI\', Roboto, Helvetica, Arial, sans-serif;font-size:14px;line-height:1.4';
        $body_style  = 'color:#00000e;font-family:-apple-system, BlinkMacSystemFont, \'Segoe UI\', Roboto, Helvetica, Arial, sans-serif;font-size:16px;line-height:1.6';

        $formatted_content = '
          <table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0">
            <tr>
              <td style="padding:0 0 8px 0">
                <h1 style="' . $title_style . '">' . esc_html($subject) . '</h1>
              </td>
            </tr>
            <tr>
              <td style="padding:0 0 20px 0">
                <div style="' . $date_style . '">' . date_i18n('d M Y') . '</div>
              </td>
            </tr>
          </table>
          <div style="' . $body_style . '">' . self::preserve_url_case_in_content($content) . '</div>';

        return self::get_email_wrapper($formatted_content, $subject);
    }

    /**
     * New post (Patreon‑style) with everything inlined.
     */
    public static function get_new_post_template($post) {
        $post_title = get_the_title($post->ID);
        $post_url   = get_permalink($post->ID);
        $author_id  = $post->post_author;
        $author     = get_the_author_meta('display_name', $author_id);
        $author_url = get_author_posts_url($author_id);
        $avatar     = get_avatar_url($author_id, ['size' => 84]);
        $thumb_url  = get_the_post_thumbnail_url($post->ID, 'large');

        $title_style   = 'margin:0;color:#000;font-family:-apple-system, BlinkMacSystemFont, \'Segoe UI\', Roboto, Helvetica, Arial, sans-serif;font-size:28px;font-weight:700;letter-spacing:-0.2px;line-height:1.3;text-decoration:none;word-break:break-word';

        $date_style    = 'color:#999;font-family:-apple-system, BlinkMacSystemFont, \'Segoe UI\', Roboto, Helvetica, Arial, sans-serif;font-size:16px;line-height:1.4';
        $btn_style     = 'background:transparent;border:1px solid #CCC;border-radius:9999px;color:#000;display:inline-block;white-space:nowrap;font-family:-apple-system, BlinkMacSystemFont, \'Segoe UI\', Roboto, Helvetica, Arial, sans-serif;font-size:14px;font-weight:700;letter-spacing:0.2px;line-height:19.6px;padding:9px 18px;text-decoration:none';

      
      
        $body_style    = 'color:#00000e;font-family:-apple-system, BlinkMacSystemFont, \'Segoe UI\', Roboto, Helvetica, Arial, sans-serif;font-size:18px;line-height:1.4';
        $cta_title     = 'color:#000;font-family:-apple-system, BlinkMacSystemFont, \'Segoe UI\', Roboto, Helvetica, Arial, sans-serif;font-size:22px;font-weight:600;letter-spacing:-0.3px;line-height:1.3';
        $cta_text      = 'color:#666;font-family:-apple-system, BlinkMacSystemFont, \'Segoe UI\', Roboto, Helvetica, Arial, sans-serif;font-size:16px;line-height:1.4';
        $cta_btn_style = 'background:#000;border-radius:50px;color:#fff;display:inline-block;font-family:-apple-system, BlinkMacSystemFont, \'Segoe UI\', Roboto, Helvetica, Arial, sans-serif;font-size:16px;font-weight:700;letter-spacing:0.2px;line-height:16px;padding:14px 26px;text-decoration:none';

        // Excerpt
        if (has_excerpt($post->ID)) {
            $excerpt = wpautop(esc_html(get_the_excerpt($post->ID)));
        } else {
            $excerpt = '<p>' . esc_html(wp_trim_words(wp_strip_all_tags($post->post_content), 30)) . '</p>';
        }

        $img_html = '';
        if ($thumb_url) {
          $img_html = '<img src="' . esc_url($thumb_url) . '" alt="' . esc_attr($post_title) . '" width="100%" style="width:100%;max-width:760px;height:auto;border-radius:8px;margin:20px 0;display:block">';

        }

        $content = '
          <table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0" style="margin-bottom:24px">
            <tr>
              <td style="width:75%;vertical-align:top">
                <h1 style="' . $title_style . '"><a href="' . esc_url($post_url) . '" style="color:#000;text-decoration:none">' . esc_html($post_title) . '</a></h1>
                <div style="' . $date_style . '">' . date_i18n('d M Y', strtotime($post->post_date)) . '</div>
              </td>
             
            </tr>
          </table>

          <table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0" style="border-top:1px solid #e8e8e8;border-bottom:1px solid #e8e8e8;padding:20px 0;margin:24px 0">
            <tr>
              <td style="width:42px;vertical-align:top">
                <img src="' . esc_url($avatar) . '" alt="' . esc_attr($author) . '" style="width:42px;height:42px;border-radius:4px;display:block">
              </td>
              <td style="padding-left:12px;vertical-align:middle">
                <a href="' . esc_url($author_url) . '" style="color:#000;text-decoration:none;font-family:-apple-system, BlinkMacSystemFont, \'Segoe UI\', Roboto, Helvetica, Arial, sans-serif;font-size:16px;font-weight:500">' . esc_html($author) . '</a>
              </td>
               <td style="vertical-align:middle;text-align:right;white-space:nowrap">
  <a href="' . esc_url($post_url) . '" style="' . $btn_style . '">Read Article</a>
</td>

            </tr>
          </table>

          <div style="' . $body_style . '">' . $img_html . self::preserve_url_case_in_content($excerpt) . '
            <div style="text-align:center;margin:30px 0">
              <a href="' . esc_url($post_url) . '" style="color:#666;text-decoration:underline;font-size:16px">Read full article →</a>
            </div>
          </div>

          <table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0" style="background:#F5F5F5;border-radius:8px;padding:24px 20px;margin:32px 0;text-align:left">
            <tr>
              <td style="vertical-align:middle">
                <div style="' . $cta_title . '">Did you enjoy this article?</div>
                <div style="' . $cta_text . '">Share this post with someone who might find it interesting.</div>
              </td>
              <td style="width:200px;vertical-align:middle;text-align:right">
                <a href="' . esc_url($post_url) . '" style="' . $cta_btn_style . '">Share Article</a>
              </td>
            </tr>
          </table>';

        return self::get_email_wrapper($content, $post_title);
    }
}

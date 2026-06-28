<?php

/**
 * Plugin Name: AI Provider for Cloudflare
 * Plugin URI: https://aiacfpro.online
 * Description: Cloudflare Workers AI provider for the WordPress AI Client (Llama, Mistral, Qwen, and FLUX images).
 * Requires at least: 6.9
 * Requires PHP: 7.4
 * Version: 1.0.0
 * Author: Deepak Bhojwani
 * Author URI: https://deepakbhojwani.online
 * License: GPL-2.0-or-later
 * License URI: https://spdx.org/licenses/GPL-2.0-or-later.html
 * Text Domain: ai-provider-for-cloudflare
 *
 * Cloudflare and Workers AI are trademarks of Cloudflare, Inc. This plugin is an
 * independent integration and is not affiliated with, endorsed by, or sponsored
 * by Cloudflare, Inc.
 *
 * @package WordPress\CloudflareAiProvider
 */

declare(strict_types=1);

namespace WordPress\CloudflareAiProvider;

use WordPress\AiClient\AiClient;
use WordPress\CloudflareAiProvider\Provider\CloudflareProvider;

if (!defined('ABSPATH')) {
    return;
}

require_once __DIR__ . '/src/autoload.php';

/**
 * Registers the AI Provider for Cloudflare with the AI Client.
 *
 * @since 1.0.0
 *
 * @return void
 */
function register_provider(): void
{
    if (!class_exists(AiClient::class)) {
        return;
    }

    $registry = AiClient::defaultRegistry();

    if ($registry->hasProvider(CloudflareProvider::class)) {
        return;
    }

    $registry->registerProvider(CloudflareProvider::class);
}

add_action('init', __NAMESPACE__ . '\\register_provider', 5);

/**
 * AJAX action name used to dismiss the admin notices.
 *
 * @since 1.0.0
 */
const DISMISS_NOTICE_ACTION = 'ai_provider_for_cloudflare_dismiss_notice';

/**
 * Map of notice keys to the user meta key recording their per-user dismissal.
 *
 * @since 1.0.0
 *
 * @var array<string, string>
 */
const NOTICE_META_KEYS = [
    'client' => 'ai_provider_for_cloudflare_client_notice_dismissed',
    'account' => 'ai_provider_for_cloudflare_account_notice_dismissed',
];

/**
 * Shows an admin notice when the plugin cannot operate yet.
 *
 * Two conditions are surfaced, each as a dismissible, per-user notice scoped to the Dashboard and
 * Plugins screens:
 *
 * 1. The PHP AI Client is not available (bundled with WordPress 7.0 or the WordPress AI plugin).
 * 2. The AI Client is present, but no Cloudflare account ID has been configured. Cloudflare's API
 *    URL embeds the account ID, so without it no request can be made.
 *
 * @since 1.0.0
 *
 * @return void
 */
function maybe_show_admin_notice(): void
{
    if (!current_user_can('manage_options')) {
        return;
    }

    // Only show on the Dashboard and Plugins screens, not on every admin page.
    $screen = function_exists('get_current_screen') ? get_current_screen() : null;
    if (!$screen || !in_array($screen->id, ['dashboard', 'plugins'], true)) {
        return;
    }

    if (!class_exists(AiClient::class)) {
        render_notice(
            'client',
            __(
                // phpcs:ignore Generic.Files.LineLength.TooLong -- Translatable strings must not be split.
                'AI Provider for Cloudflare requires the PHP AI Client, which is bundled with WordPress 7.0 or the WordPress AI plugin. Please install and activate it to enable the Cloudflare provider.',
                'ai-provider-for-cloudflare'
            )
        );
        return;
    }

    if (!CloudflareProvider::hasAccountId()) {
        render_notice(
            'account',
            __(
                // phpcs:ignore Generic.Files.LineLength.TooLong -- Translatable strings must not be split.
                'AI Provider for Cloudflare needs your Cloudflare account ID. Define the CLOUDFLARE_ACCOUNT_ID constant (and a CLOUDFLARE_API_KEY token) in wp-config.php to enable the Cloudflare provider.',
                'ai-provider-for-cloudflare'
            )
        );
    }
}

add_action('admin_notices', __NAMESPACE__ . '\\maybe_show_admin_notice');

/**
 * Renders a single dismissible admin notice for the given key.
 *
 * @since 1.0.0
 *
 * @param string $key     The notice key, used to record dismissal. One of the NOTICE_META_KEYS keys.
 * @param string $message The already-translated, human-readable notice message.
 * @return void
 */
function render_notice(string $key, string $message): void
{
    if (!isset(NOTICE_META_KEYS[$key])) {
        return;
    }

    // Respect a previous per-user dismissal.
    if (get_user_meta(get_current_user_id(), NOTICE_META_KEYS[$key], true)) {
        return;
    }

    printf(
        // phpcs:ignore Generic.Files.LineLength.TooLong -- Static notice markup.
        '<div id="ai-provider-for-cloudflare-notice" class="notice notice-warning is-dismissible" data-nonce="%s" data-notice="%s"><p>%s</p></div>',
        esc_attr(wp_create_nonce(DISMISS_NOTICE_ACTION)),
        esc_attr($key),
        esc_html($message)
    );

    // Persist the dismissal when the user clicks the notice's "X" (no jQuery dependency).
    wp_print_inline_script_tag(
        "document.addEventListener('click',function(e){"
        . "if(!e.target.classList.contains('notice-dismiss')){return;}"
        . "var n=e.target.closest('#ai-provider-for-cloudflare-notice');"
        . "if(!n){return;}"
        . "var b=new FormData();"
        . "b.append('action'," . wp_json_encode(DISMISS_NOTICE_ACTION) . ");"
        . "b.append('nonce',n.getAttribute('data-nonce'));"
        . "b.append('notice',n.getAttribute('data-notice'));"
        . "fetch(window.ajaxurl,{method:'POST',credentials:'same-origin',body:b});"
        . "});"
    );
}

/**
 * Persists the per-user dismissal of an admin notice.
 *
 * @since 1.0.0
 *
 * @return void
 */
function dismiss_notice(): void
{
    if (!current_user_can('manage_options')) {
        wp_send_json_error(null, 403);
    }

    check_ajax_referer(DISMISS_NOTICE_ACTION, 'nonce');

    $key = isset($_POST['notice']) ? sanitize_key(wp_unslash($_POST['notice'])) : '';
    if (!isset(NOTICE_META_KEYS[$key])) {
        wp_send_json_error(null, 400);
    }

    update_user_meta(get_current_user_id(), NOTICE_META_KEYS[$key], 1);

    wp_send_json_success();
}

add_action('wp_ajax_' . DISMISS_NOTICE_ACTION, __NAMESPACE__ . '\\dismiss_notice');

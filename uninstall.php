<?php

/**
 * Uninstall handler for AI Provider for Cloudflare.
 *
 * The plugin stores no options, tables, transients, or cron events. The only
 * persisted data is per-user meta flags recording dismissal of the admin
 * notices, which are removed here.
 *
 * @package WordPress\CloudflareAiProvider
 */

declare(strict_types=1);

if (!defined('WP_UNINSTALL_PLUGIN')) {
    exit;
}

// Remove the dismissal flags for all users. Keep these keys in sync with
// NOTICE_META_KEYS in ai-provider-for-cloudflare.php.
delete_metadata('user', 0, 'ai_provider_for_cloudflare_client_notice_dismissed', '', true);
delete_metadata('user', 0, 'ai_provider_for_cloudflare_account_notice_dismissed', '', true);

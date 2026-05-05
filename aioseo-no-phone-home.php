<?php
/**
 * Plugin Name: AIOSEO No Phone Home
 * Description: Blocks AIOSEO outbound calls (usage tracking, license checks, notifications, email reports). Deactivate temporarily if you need to troubleshoot AIOSEO connectivity.
 * Version: 1.0.0
 * Author: Michael Hurston
 */

// Exit if accessed directly.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Domains that serve no user-facing purpose — only benefit AIOSEO's servers.
 * On-demand features (AI generator, SeoBoost, Semrush, Search Statistics) are
 * intentionally left unblocked so they still work if you use them.
 */
const AIOSEO_BLOCKED_DOMAINS = [
	'aiousage.com',             // Usage tracking — sends your settings + admin email weekly
	'licensing.aioseo.com',     // License verification
	'licensing-cdn.aioseo.com', // License feature manifests
	'plugin-cdn.aioseo.com',    // In-admin notification banners
	'cdn.aioseo.com',           // Help/docs panel content
	'connect.aioseo.com',       // Account connect feature
	'static.aioseo.io',         // Email report images (server-side fetch)
	'upgrade.aioseo.com',       // Upgrade prompt endpoints
];

/**
 * Intercepts outbound HTTP requests and short-circuits any going to blocked domains.
 * Returning a non-false value from pre_http_request skips the actual request.
 */
add_filter( 'pre_http_request', static function ( $preempt, $args, $url ) {
	$host = wp_parse_url( $url, PHP_URL_HOST );
	if ( ! $host ) {
		return $preempt;
	}

	foreach ( AIOSEO_BLOCKED_DOMAINS as $blocked ) {
		if ( $host === $blocked || str_ends_with( $host, '.' . $blocked ) ) {
			return new WP_Error( 'aioseo_blocked', 'Blocked by AIOSEO No Phone Home plugin.' );
		}
	}

	// Block aioseo.com API endpoints (blog feed, connect) but not doc/help links
	// which are only ever opened in the browser, not fetched server-side.
	if ( $host === 'aioseo.com' && str_contains( $url, '/wp-json/' ) ) {
		return new WP_Error( 'aioseo_blocked', 'Blocked by AIOSEO No Phone Home plugin.' );
	}

	return $preempt;
}, 10, 3 );

/**
 * Unregisters AIOSEO's recurring background jobs so they never get scheduled
 * and never trigger WP-Cron on page loads.
 */
add_action( 'init', static function () {
	$actions_to_remove = [
		'aioseo_send_usage_data',            // Usage tracking
		'aioseo_license_check',              // Daily license ping
		'aioseo_license_check_expired',      // Expired-license retry ping
		'aioseo_admin_notifications_update', // Notification banner refresh
		'aioseo_report_summary',             // Email report send
		'aioseo_email_reports_enable_reminder', // Email report upsell nag
	];

	foreach ( $actions_to_remove as $action ) {
		// Remove the action handler so even if the job fires it's a no-op.
		remove_all_actions( $action );

		// Unschedule any pending WP-Cron events with this hook.
		$timestamp = wp_next_scheduled( $action );
		if ( $timestamp ) {
			wp_unschedule_event( $timestamp, $action );
		}
		wp_clear_scheduled_hook( $action );
	}
}, 1 );

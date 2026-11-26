<?php

namespace AXOContextToolsAI\WordPress;

defined( 'ABSPATH' ) || exit;

const CONFIG_OPTION = 'axoct_prehide_config';
const REFRESH_LOCK = 'axoct_prehide_refresh';
const REFRESH_HOOK = 'axoct_refresh_prehide';
const FIRST_REFRESH_HOOK = 'axoct_refresh_prehide_once';
const MAX_CONFIG_AGE = 6 * 3600;

function install_token( $token ): string {
	return is_string( $token ) && preg_match( '/\Aaxowp_[a-f0-9]{64}\z/', trim( $token ) ) ? trim( $token ) : '';
}

function site_id( string $url ): string {
	preg_match( '/\?site=([A-Za-z0-9_-]+)/', $url, $matches );
	return $matches[1] ?? '';
}

function refresh_identity( array $settings ): string {
	$url   = tag_url( $settings['tag_url'] ?? '' );
	$token = install_token( $settings['install_token'] ?? '' );
	if ( empty( $settings['enabled'] ) || empty( $settings['automatic'] ) || '' === $url || '' === $token ) {
		return '';
	}
	return hash( 'sha256', $url . "\0" . $token );
}

function validate_config( $config, string $site ): ?array {
	if ( ! is_array( $config ) || 1 !== ( $config['version'] ?? null ) || $site !== ( $config['site_id'] ?? null ) ) {
		return null;
	}
	$url       = tag_url( $config['tag_url'] ?? '' );
	$hash      = $config['zones_hash'] ?? '';
	$strategy  = $config['strategy'] ?? '';
	$timeout   = $config['max_hide_ms'] ?? null;
	$selectors = $config['selectors'] ?? null;
	if ( '' === $url || $site !== site_id( $url ) || ! is_string( $hash ) || ! preg_match( '/\A[a-f0-9]{12}\z/', $hash )
		|| ! in_array( $strategy, array( 'always', 'cookie', 'never' ), true ) || ! is_int( $timeout ) || $timeout < 0 || $timeout > 8000
		|| ! is_array( $selectors ) || count( $selectors ) > 100 ) {
		return null;
	}
	foreach ( $selectors as $selector ) {
		if ( ! is_string( $selector ) || '' === trim( $selector ) || strlen( $selector ) > 500
			|| preg_match( '/[{};<\x00-\x1f]|\/\*/', $selector ) ) {
			return null;
		}
	}
	return array( 'tag_url' => $url, 'zones_hash' => $hash, 'strategy' => $strategy,
		'max_hide_ms' => $timeout, 'selectors' => array_values( $selectors ) );
}

function refresh_config(): void {
	$settings = (array) get_option( OPTION, array() );
	$identity = refresh_identity( $settings );
	if ( '' === $identity ) {
		return;
	}
	// A scheduled refresh and a manual refresh can run at the same time.
	require_once ABSPATH . 'wp-admin/includes/class-wp-upgrader.php';
	if ( ! \WP_Upgrader::create_lock( REFRESH_LOCK, MINUTE_IN_SECONDS ) ) {
		return;
	}
	try {
		fetch_config( $settings, $identity );
	} finally {
		\WP_Upgrader::release_lock( REFRESH_LOCK );
	}
}

function fetch_config( array $settings, string $identity ): void {
	$site = site_id( tag_url( $settings['tag_url'] ) );
	$response = wp_remote_get( 'https://axoapp.ai/api/sites/' . rawurlencode( $site ) . '/snippet?format=wordpress-v1', array(
		'headers' => array( 'x-api-key' => install_token( $settings['install_token'] ), 'Accept' => 'application/json' ),
		'timeout' => 5,
		'redirection' => 0,
		'limit_response_size' => 65536,
	) );
	if ( $identity !== refresh_identity( (array) get_option( OPTION, array() ) ) ) {
		return;
	}
	$status = wp_remote_retrieve_response_code( $response );
	$config = 200 === $status ? validate_config( json_decode( wp_remote_retrieve_body( $response ), true ), $site ) : null;
	$cache  = (array) get_option( CONFIG_OPTION, array() );
	if ( is_wp_error( $response ) || $status >= 500 || 429 === $status ) {
		return;
	}
	$record = array( 'identity' => $identity, 'config' => $config, 'loaded_at' => time() );
	update_option( CONFIG_OPTION, $record, false );
	if ( ( $cache['config'] ?? null ) !== $record['config'] || ( $cache['identity'] ?? '' ) !== $identity ) {
		do_action( 'axocontexttoolsai_wordpress_install_changed' );
	}
}

function cached_config( array $settings ): ?array {
	$identity = refresh_identity( $settings );
	if ( '' === $identity ) {
		return null;
	}
	$cache = (array) get_option( CONFIG_OPTION, array() );
	$expires = ( $cache['loaded_at'] ?? 0 ) + MAX_CONFIG_AGE;
	if ( $identity !== ( $cache['identity'] ?? '' ) || time() >= $expires || ! is_array( $cache['config'] ?? null ) ) {
		return null;
	}
	return $cache['config'] + array( 'expires_at' => $expires * 1000 );
}

function effective_tag_url( array $settings ): string {
	return cached_config( $settings )['tag_url'] ?? tag_url( $settings['tag_url'] ?? '' );
}

function schedule_refresh(): void {
	if ( '' === refresh_identity( (array) get_option( OPTION, array() ) ) ) {
		stop_refresh();
		return;
	}
	if ( ! wp_next_scheduled( REFRESH_HOOK ) ) {
		wp_schedule_event( time() + HOUR_IN_SECONDS, 'hourly', REFRESH_HOOK );
	}
	if ( ! wp_next_scheduled( FIRST_REFRESH_HOOK ) ) {
		wp_schedule_single_event( time(), FIRST_REFRESH_HOOK );
	}
}

function settings_changed( $before, $after ): void {
	if ( $before !== $after ) {
		delete_option( CONFIG_OPTION );
		schedule_refresh();
		do_action( 'axocontexttoolsai_wordpress_install_changed' );
	}
}

function stop_refresh(): void {
	wp_clear_scheduled_hook( REFRESH_HOOK );
	wp_clear_scheduled_hook( FIRST_REFRESH_HOOK );
}

function refresh_from_admin(): void {
	if ( ! current_user_can( 'manage_options' ) ) {
		wp_die( esc_html__( 'You cannot manage AXO settings.', 'axo-context-tools-ai' ), '', array( 'response' => 403 ) );
	}
	check_admin_referer( 'axoct_refresh_prehide' );
	refresh_config();
	wp_safe_redirect( admin_url( 'options-general.php?page=' . MENU_SLUG ) );
	exit;
}

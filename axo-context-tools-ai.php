<?php
/**
 * Plugin Name: AXO Context Tools AI
 * Description: Connect an existing AXO site to WordPress for personalization and measurement.
 * Version: 0.2.1
 * Requires at least: 6.3
 * Requires PHP: 7.4
 * Author: AXO Solutions, Inc.
 * Author URI: https://axoapp.ai/
 * License: GPL-2.0-or-later
 * License URI: https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain: axo-context-tools-ai
 */

namespace AXOContextToolsAI\WordPress;

defined( 'ABSPATH' ) || exit;

const OPTION = 'axoct_install';
const MENU_SLUG = 'axoct-settings';
const SCRIPT_HANDLE = 'axoct-site-tag';
const LEGACY_PLUGIN = 'axo-personalization/axo.php';
require_once __DIR__ . '/refresh.php';
require_once __DIR__ . '/compatibility.php';

/** Accept only AXO's public tag URL, including the optional version pin. */
function tag_url( $value ): string {
	if ( ! is_string( $value ) || strlen( $value ) > 512 ) {
		return '';
	}
	$url = trim( $value );
	$pattern = '~\Ahttps://(?:app\.)?axoapp\.ai/(?:tag\.js|api/tag/[a-f0-9]{7,40})\?site=[A-Za-z0-9_-]{1,128}(?:&v=[a-f0-9]{7,40})?\z~';
	return preg_match( $pattern, $url ) ? $url : '';
}

function sanitize_settings( $input ): array {
	$previous = (array) get_option( OPTION, array() );
	if ( ! is_array( $input ) ) {
		return $previous;
	}
	$value = $input['tag_url'] ?? '';
	// phpcs:ignore WordPress.WP.EnqueuedResources.NonEnqueuedScript -- This pattern parses administrator input. The markup never renders.
	if ( is_string( $value ) && strlen( $value ) <= 512 && preg_match( '~\A<script src="([^"\r\n]+)" defer></script>\z~', trim( $value ), $matches ) ) {
		$value = $matches[1];
	}
	$url = tag_url( $value );
	if ( '' !== $value && '' === $url ) {
		add_settings_error( OPTION, 'axoct_invalid_tag', __( 'Enter the AXO tag URL from your site’s Install page.', 'axo-context-tools-ai' ) );
		return $previous;
	}
	$enabled = $input['enabled'] ?? false;
	$automatic = $input['automatic'] ?? false;
	$token = '';
	if ( true === $automatic || '1' === $automatic ) {
		$submitted_token = $input['install_token'] ?? '';
		$token = install_token( $submitted_token );
		if ( '' === $submitted_token && site_id( $url ) === site_id( tag_url( $previous['tag_url'] ?? '' ) ) ) {
			$token = install_token( $previous['install_token'] ?? '' );
		}
		if ( '' === $token ) {
			add_settings_error( OPTION, 'axoct_invalid_install_token', __( 'Enter the WordPress install token from AXO for this site.', 'axo-context-tools-ai' ) );
			return $previous;
		}
	}
	return array(
		'tag_url' => $url,
		'enabled' => '' !== $url && ( true === $enabled || '1' === $enabled ),
		'automatic' => '' !== $token,
		'install_token' => $token,
	);
}

function register_settings(): void {
	register_setting( OPTION, OPTION, array(
		'type' => 'array',
		'sanitize_callback' => '\AXOContextToolsAI\WordPress\sanitize_settings',
	) );
}

function add_menu(): void {
	add_options_page( __( 'AXO Context Tools AI', 'axo-context-tools-ai' ), __( 'AXO Context Tools AI', 'axo-context-tools-ai' ), 'manage_options', MENU_SLUG, __NAMESPACE__ . '\render_settings' );
}

function legacy_plugin_active(): bool {
	return in_array( LEGACY_PLUGIN, (array) get_option( 'active_plugins', array() ), true );
}

function render_settings(): void {
	if ( ! current_user_can( 'manage_options' ) ) {
		return;
	}
	$settings = (array) get_option( OPTION, array() );
	?>
	<div class="wrap">
		<h1><?php esc_html_e( 'AXO Context Tools AI', 'axo-context-tools-ai' ); ?></h1>
		<?php settings_errors(); ?>
		<?php if ( legacy_plugin_active() ) : ?>
			<div class="notice notice-info inline">
				<p><?php esc_html_e( 'Deactivate AXO Personalization 0.2.0 to switch to this plugin. Your saved settings carry over on activation.', 'axo-context-tools-ai' ); ?></p>
			</div>
		<?php endif; ?>
		<form action="options.php" method="post">
			<?php settings_fields( OPTION ); ?>
			<table class="form-table" role="presentation">
				<tr>
					<th scope="row"><label for="axoct-tag-url"><?php esc_html_e( 'AXO tag', 'axo-context-tools-ai' ); ?></label></th>
					<td><input type="text" id="axoct-tag-url" name="axoct_install[tag_url]" class="large-text" maxlength="512" value="<?php echo esc_attr( tag_url( $settings['tag_url'] ?? '' ) ); ?>" aria-describedby="axoct-tag-help" />
					<p class="description" id="axoct-tag-help"><?php esc_html_e( 'In AXO, open your site’s Install page and copy the Advanced script-only snippet. If your site uses a pinned tag, copy only the tag URL from the recommended snippet’s src attribute. Remove any previous AXO installation before enabling the plugin.', 'axo-context-tools-ai' ); ?></p></td>
				</tr>
				<tr>
					<th scope="row"><label for="axoct-install-token"><?php esc_html_e( 'Zone flicker protection', 'axo-context-tools-ai' ); ?></label></th>
					<td><label><input type="checkbox" name="axoct_install[automatic]" value="1" <?php checked( ! empty( $settings['automatic'] ) ); ?> /> <?php esc_html_e( 'Keep protection current automatically', 'axo-context-tools-ai' ); ?></label>
					<p><input type="password" id="axoct-install-token" class="large-text" maxlength="70" name="axoct_install[install_token]" autocomplete="new-password" /></p>
					<p class="description"><?php esc_html_e( 'Copy the WordPress install token from your site’s Install page in AXO. Leave this field blank to keep a saved token. Clearing the checkbox removes the token.', 'axo-context-tools-ai' ); ?></p></td>
				</tr>
				<tr>
					<th scope="row"><?php esc_html_e( 'Load the AXO tag', 'axo-context-tools-ai' ); ?></th>
					<td><label><input type="checkbox" name="axoct_install[enabled]" value="1" <?php checked( ! empty( $settings['enabled'] ) ); ?> />
					<?php esc_html_e( 'Enable AXO personalization and measurement on public pages.', 'axo-context-tools-ai' ); ?></label>
					<p class="description"><?php esc_html_e( 'Visitors’ browsers will contact AXO. Set up your site’s consent controls before enabling the tag.', 'axo-context-tools-ai' ); ?></p></td>
				</tr>
			</table>
			<?php submit_button(); ?>
		</form>
		<?php if ( '' !== refresh_identity( $settings ) ) : ?>
			<p><?php echo esc_html( protection_status( $settings ) ); ?></p>
			<form action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" method="post">
				<input type="hidden" name="action" value="axoct_refresh_prehide" />
				<?php wp_nonce_field( 'axoct_refresh_prehide' ); ?>
				<?php submit_button( __( 'Refresh protection now', 'axo-context-tools-ai' ), 'secondary', 'submit', false ); ?>
			</form>
		<?php endif; ?>
		<?php $affiliate_prefixes = affiliate_prefixes(); ?>
		<?php if ( $affiliate_prefixes ) : ?>
			<h2><?php esc_html_e( 'Affiliate link prefixes', 'axo-context-tools-ai' ); ?></h2>
			<p><?php esc_html_e( 'Review these WordPress paths before adding them to your site’s affiliate click settings in AXO.', 'axo-context-tools-ai' ); ?></p>
			<ul>
				<?php foreach ( $affiliate_prefixes as $name => $path ) : ?>
					<li><?php echo esc_html( $name ); ?> <code><?php echo esc_html( $path ); ?></code></li>
				<?php endforeach; ?>
			</ul>
		<?php endif; ?>
	</div>
	<?php
}

function protection_status( array $settings ): string {
	$config = cached_config( $settings );
	if ( $config && 'never' !== $config['strategy'] && $config['selectors'] ) {
		return __( 'WordPress has current zone protection settings. Check AXO Install for the mode seen by visitors.', 'axo-context-tools-ai' );
	}
	if ( $config ) {
		return __( 'The current AXO settings use Basic installation.', 'axo-context-tools-ai' );
	}
	return __( 'WordPress is using Basic installation until it can refresh the protection settings. Try Refresh protection now and check the token if the issue persists.', 'axo-context-tools-ai' );
}

function public_page(): bool {
	return ! ( is_multisite() || is_admin() || is_preview() || is_customize_preview() || current_user_can( 'manage_options' ) || legacy_plugin_active() );
}

function enqueue_tag(): void {
	if ( ! public_page() ) {
		return;
	}
	$settings = (array) get_option( OPTION, array() );
	$url      = effective_tag_url( $settings );
	if ( true !== ( $settings['enabled'] ?? false ) || '' === $url ) {
		return;
	}
	// phpcs:ignore WordPress.WP.EnqueuedResourceParameters.MissingVersion -- AXO controls the version in the validated URL.
	wp_enqueue_script( SCRIPT_HANDLE, $url, array(), null, array( 'strategy' => 'defer', 'in_footer' => false ) );
}

function print_prehide(): void {
	if ( ! public_page() ) {
		return;
	}
	$settings = (array) get_option( OPTION, array() );
	$config = cached_config( $settings );
	if ( ! $config || 'never' === $config['strategy'] || ! $config['selectors'] ) {
		return;
	}
	unset( $config['tag_url'] );
	$data = wp_json_encode( $config, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT );
	$prehide = file_get_contents( __DIR__ . '/prehide.js' );
	if ( is_string( $data ) && is_string( $prehide ) ) {
		wp_print_inline_script_tag( '(' . $prehide . ')(' . $data . ');', array_merge( array( 'id' => PREHIDE_ID ), optimizer_attributes() ) );
	}
}

function activate(): void {
	if ( is_multisite() ) {
		wp_die( esc_html__( 'This version of AXO supports single-site WordPress installations.', 'axo-context-tools-ai' ), '', array( 'back_link' => true ) );
	}
	if ( false === get_option( OPTION, false ) ) {
		// Read the option from the pre-directory ZIP once. Its uninstall owns that old option.
		$legacy = get_option( 'axo_install', array() );
		add_option( OPTION, sanitize_settings( $legacy ), '', false );
	}
	schedule_refresh();
}

register_activation_hook( __FILE__, __NAMESPACE__ . '\activate' );
register_deactivation_hook( __FILE__, __NAMESPACE__ . '\stop_refresh' );
add_action( 'admin_init', __NAMESPACE__ . '\register_settings' );
add_action( 'admin_menu', __NAMESPACE__ . '\add_menu' );
add_action( 'wp_enqueue_scripts', __NAMESPACE__ . '\enqueue_tag', 1 );
add_action( 'wp_head', __NAMESPACE__ . '\print_prehide', 0 );
add_action( 'update_option_' . OPTION, __NAMESPACE__ . '\settings_changed', 10, 2 );
add_action( REFRESH_HOOK, __NAMESPACE__ . '\refresh_config' );
add_action( FIRST_REFRESH_HOOK, __NAMESPACE__ . '\refresh_config' );
add_action( 'admin_post_axoct_refresh_prehide', __NAMESPACE__ . '\refresh_from_admin' );

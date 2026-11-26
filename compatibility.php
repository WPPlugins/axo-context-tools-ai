<?php

namespace AXOContextToolsAI\WordPress;

defined( 'ABSPATH' ) || exit;

const PREHIDE_ID = 'axoct-wordpress-prehide';

function optimizer_attributes(): array {
	return array( 'nowprocket' => true, 'data-noptimize' => '1', 'data-no-optimize' => '1', 'data-cfasync' => 'false' );
}

function protect_tag( string $html, string $handle ): string {
	if ( SCRIPT_HANDLE !== $handle ) {
		return $html;
	}
	$tag = new \WP_HTML_Tag_Processor( $html );
	if ( $tag->next_tag( 'SCRIPT' ) ) {
		foreach ( optimizer_attributes() as $attribute => $value ) {
			$tag->set_attribute( $attribute, $value );
		}
	}
	return $tag->get_updated_html();
}

function exclude_handle( array $handles ): array {
	$handles[] = SCRIPT_HANDLE;
	return $handles;
}

function exclude_prehide_id( array $ids ): array {
	$ids[] = PREHIDE_ID;
	return $ids;
}

function exclude_rocket_inline( array $patterns ): array {
	$patterns[] = 'axoctWordPressPrehide';
	return $patterns;
}

/** Jetpack passes regex capture pairs containing each tag and its offset. */
function keep_prehide_in_head( array $scripts ): array {
	return array_values( array_filter( $scripts, static function ( $match ) {
		if ( ! is_array( $match ) || ! is_string( $match[0] ?? null ) ) {
			return true;
		}
		$tag = new \WP_HTML_Tag_Processor( $match[0] );
		return ! $tag->next_tag( 'SCRIPT' ) || PREHIDE_ID !== $tag->get_attribute( 'id' );
	} ) );
}

add_filter( 'jetpack_boost_render_blocking_js_exclude_handles', __NAMESPACE__ . '\exclude_handle' );
add_filter( 'jetpack_boost_render_blocking_js_exclude_scripts', __NAMESPACE__ . '\keep_prehide_in_head' );
add_filter( 'rocket_defer_inline_exclusions', __NAMESPACE__ . '\exclude_rocket_inline' );
add_filter( 'sgo_js_async_exclude', __NAMESPACE__ . '\exclude_handle' );
add_filter( 'sgo_js_minify_exclude', __NAMESPACE__ . '\exclude_handle' );
add_filter( 'sgo_javascript_combine_exclude', __NAMESPACE__ . '\exclude_handle' );
add_filter( 'sgo_javascript_combine_exclude_ids', __NAMESPACE__ . '\exclude_prehide_id' );
add_filter( 'script_loader_tag', __NAMESPACE__ . '\protect_tag', 10, 2 );

/** Report configured rewrite prefixes for review without changing redirect URLs. */
function affiliate_prefixes(): array {
	// phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- Pretty Links defines this filter for reading its configured prefix.
	$pretty_links = apply_filters( 'prli_link_prefix_for_source', '', 'admin' );
	$prefixes = array( 'Pretty Links' => $pretty_links );
	foreach ( array( 'ThirstyAffiliates' => 'thirstylink', 'Lasso Lite' => 'surl' ) as $name => $type ) {
		$post_type = get_post_type_object( $type );
		$slug = $post_type->rewrite['slug'] ?? '';
		if ( is_string( $slug ) && '' !== trim( $slug, '/' ) ) {
			global $wp_rewrite;
			$front = ! empty( $post_type->rewrite['with_front'] ) ? $wp_rewrite->front : $wp_rewrite->root;
			$prefixes[ $name ] = trim( (string) $front, '/' ) . '/' . $slug;
		}
	}
	$out = array();
	foreach ( $prefixes as $name => $prefix ) {
		if ( ! is_string( $prefix ) ) {
			continue;
		}
		$prefix = trim( $prefix, '/' );
		if ( ! preg_match( '~\A[A-Za-z0-9_-]+(?:/[A-Za-z0-9_-]+)*\z~', $prefix ) || strlen( $prefix ) > 180 ) {
			continue;
		}
		$path = wp_parse_url( home_url( '/' . $prefix . '/' ), PHP_URL_PATH );
		if ( is_string( $path ) ) {
			$out[ $name ] = $path;
		}
	}
	return $out;
}

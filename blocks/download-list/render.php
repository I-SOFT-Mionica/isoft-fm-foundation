<?php
/**
 * Server-side render for isoft-fm-foundation/download-list block.
 *
 * Available variables (injected by WordPress):
 *   $attributes  array   Block attributes.
 *   $content     string  Inner blocks content (unused — dynamic block).
 *   $block       WP_Block
 */
defined( 'ABSPATH' ) || exit;

// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound -- Locals passed in by the including class; not actual globals.

$atts = array(
	'category'              => absint( $attributes['category'] ?? 0 ) ?: '',
	'include_subcategories' => array_key_exists( 'includeSubcategories', $attributes )
		? ( ! empty( $attributes['includeSubcategories'] ) ? '1' : '0' )
		: '1',
	'tag'                   => absint( $attributes['tag'] ?? 0 ) ?: '',
	'limit'                 => absint( $attributes['limit'] ?? 10 ),
	'orderby'               => sanitize_key( $attributes['orderby'] ?? 'date' ),
	'order'                 => sanitize_key( $attributes['order'] ?? 'DESC' ),
	'layout'                => sanitize_key( $attributes['layout'] ?? '' ),
	'show_search'           => ! empty( $attributes['showSearch'] ) ? '1' : '0',
);

/**
 * Filters the [isoft_fmf_list] attributes the list block renders with.
 *
 * An add-on that registered its own attribute on this block (with the
 * `register_block_type_args` filter, and in the editor with
 * `blocks.registerBlockType`) maps it to a shortcode attribute here. It
 * then reads it from `isoft_fmf_listing_query_args` after accepting it
 * through WordPress's `shortcode_atts_isoft_fmf_list` filter. Values must
 * be scalars; Foundation's own attributes keep Foundation's values.
 *
 * @since 1.1.0
 * @param array    $atts       Shortcode attributes Foundation built.
 * @param array    $attributes The block's attributes.
 * @param WP_Block $block      The block.
 */
$extra = apply_filters( 'isoft_fmf_list_block_atts', $atts, $attributes, $block ?? null );
if ( is_array( $extra ) ) {
	foreach ( $extra as $key => $value ) {
		$key = sanitize_key( (string) $key );
		if ( '' === $key || array_key_exists( $key, $atts ) || ! is_scalar( $value ) ) {
			continue;
		}
		// Square brackets would end the shortcode early.
		$atts[ $key ] = str_replace( array( '[', ']' ), '', (string) $value );
	}
}

// Reuse shortcode output — single source of truth.
// HTML is built by our own shortcode handler (each variable is escaped at the
// template level); wp_kses() here is the explicit boundary escape the WP.org
// reviewers expect at block-callback level.
echo wp_kses( do_shortcode( '[isoft_fmf_list' . isoft_fmf_atts_to_string( $atts ) . ']' ), isoft_fmf_allowed_html() );

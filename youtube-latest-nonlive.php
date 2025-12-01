<?php
/**
 * Plugin Name:  YouTube – Latest Non-Live
 * Description:  Shows the most recent non-live YouTube upload for a channel using a YouTube Data API v3 key (no OAuth).
 * Version:      0.4.0
 * Author:       CodeGreer
 * Text Domain:  ytlatest
 */

namespace YTLatest;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

require_once __DIR__ . '/inc/Admin.php';
require_once __DIR__ . '/inc/Api.php';

use YTLatest\Admin\Admin;
use YTLatest\Api\Api;

/**
 * Ensure default options exist on activation.
 */
function activate(): void {
	$defaults = Admin::defaults();
	$existing = get_option( Admin::OPTION_KEY, [] );
	if ( ! is_array( $existing ) ) {
		$existing = [];
	}
	update_option( Admin::OPTION_KEY, wp_parse_args( $existing, $defaults ), false );
}
register_activation_hook( __FILE__, __NAMESPACE__ . '\\activate' );

/**
 * Shortcode: [yt_latest_nonlive]
 *
 * Options:
 * - layout="embed|thumb|link|json"
 * - target="_blank"                 (thumb/link)
 * - class="your-css-class"
 * - max_width="800"                 (embed only, px; default 800)
 * - ratio="16:9"                    (embed only; e.g., 16:9, 4:3, 1:1)
 * - align="content|full"            (embed only; default content. "full" breaks out of the theme column)
 */
function shortcode_handler( $atts = [] ): string {
	$atts = shortcode_atts( [
		'layout'    => 'thumb',
		'target'    => '',
		'class'     => '',
		'max_width' => '800',
		'ratio'     => '16:9',
		'align'     => 'content',
	], $atts, 'yt_latest_nonlive' );

	$result = Api::get_latest_non_live();
	if ( is_wp_error( $result ) ) {
		return '<div class="ytlatest-error">' . esc_html( $result->get_error_message() ) . '</div>';
	}

	$url    = esc_url( $result['url'] ?? '' );
	$title  = esc_attr( $result['title'] ?? '' );
	$thumb  = esc_url( $result['thumbnail'] ?? '' );
	$cls    = $atts['class'] ? ' ' . sanitize_html_class( $atts['class'] ) : '';
	$target = $atts['target'] ? ' target="' . esc_attr( $atts['target'] ) . '"' : '';
	$align  = strtolower( trim( (string) $atts['align'] ) );
	if ( ! in_array( $align, [ 'content', 'full' ], true ) ) {
		$align = 'content';
	}

	switch ( strtolower( $atts['layout'] ) ) {
		case 'embed':
			// Extract 11-char video ID.
			$vid = '';
			if ( preg_match( '~[?&]v=([A-Za-z0-9_-]{11})~', $url, $m ) ) {
				$vid = $m[1];
			}
			if ( ! $vid && ! empty( $result['videoId'] ) ) {
				$vid = preg_replace( '/[^A-Za-z0-9_-]/', '', (string) $result['videoId'] );
			}
			if ( ! $vid ) {
				return '<div class="ytlatest-error">Could not determine video ID.</div>';
			}

			// Parse ratio "W:H".
			$ratio = (string) $atts['ratio'];
			if ( preg_match( '/^\s*(\d+)\s*:\s*(\d+)\s*$/', $ratio, $rm ) && (int) $rm[1] > 0 && (int) $rm[2] > 0 ) {
				$w = (int) $rm[1];
				$h = (int) $rm[2];
			} else {
				$w = 16; $h = 9;
			}

			// Sanitize max width.
			$maxw = (int) preg_replace( '/[^\d]/', '', (string) $atts['max_width'] );
			if ( $maxw < 200 ) $maxw = 200;
			if ( $maxw > 1920 ) $maxw = 1920;

			$embed_src = esc_url( 'https://www.youtube-nocookie.com/embed/' . $vid . '?rel=0&modestbranding=1' );

			// Placement controls width; iframe owns height via aspect-ratio.
			$placement_style = ( $align === 'full' )
				? sprintf(
					'width:min(100vw,%dpx);max-width:100vw;margin-left:50%%;transform:translateX(-50%%);',
					$maxw
				)
				: sprintf(
					'width:100%%;max-width:%dpx;margin:0 auto;',
					$maxw
				);

			$wrapper_style = $placement_style . 'background:#000;border-radius:12px;overflow:hidden;';

			// Harden iframe against theme CSS; rely on aspect-ratio for height.
			$iframe_style  = sprintf(
				'display:block;width:100%% !important;height:auto !important;border:0;aspect-ratio:%d / %d;',
				$w, $h
			);

			$extra_class = ( $align === 'full' ) ? ' alignfull' : '';

			return sprintf(
				'<div class="ytlatest-embed%s%s" style="%s"><iframe src="%s" title="%s" style="%s" loading="lazy" decoding="async" allow="accelerometer; autoplay; clipboard-write; encrypted-media; gyroscope; picture-in-picture; web-share" referrerpolicy="strict-origin-when-cross-origin" allowfullscreen></iframe></div>',
				$extra_class,
				$cls,
				esc_attr( $wrapper_style ),
				$embed_src,
				esc_attr( $title ?: 'YouTube video' ),
				esc_attr( $iframe_style )
			);

		case 'link':
			return sprintf(
				'<a class="ytlatest-link%s" href="%s"%s>%s</a>',
				$cls,
				$url,
				$target,
				$title
			);

		case 'json':
			return '<pre class="ytlatest-json' . $cls . '">' . esc_html( wp_json_encode( $result, JSON_PRETTY_PRINT ) ) . '</pre>';

		case 'thumb':
		default:
			if ( $thumb ) {
				return sprintf(
					'<a class="ytlatest-thumb%s" href="%s"%s><img src="%s" alt="%s" loading="lazy" decoding="async"></a>',
					$cls,
					$url,
					$target,
					$thumb,
					$title
				);
			}
			return sprintf(
				'<a class="ytlatest-link%s" href="%s"%s>%s</a>',
				$cls,
				$url,
				$target,
				$title
			);
	}
}

/**
 * Register shortcode.
 */
add_action( 'init', function () {
	add_shortcode( 'yt_latest_nonlive', __NAMESPACE__ . '\\shortcode_handler' );
} );

/**
 * Small helper for themes/templates.
 */
function ytl_get_latest_video() {
	return Api::get_latest_non_live();
}


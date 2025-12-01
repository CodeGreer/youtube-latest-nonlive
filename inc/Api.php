<?php
/**
 * API-key YouTube fetcher for "YouTube Latest Non-Live".
 *
 * - Uses YouTube Data API v3 via API key (no OAuth).
 * - Pulls recent channel uploads, filters out LIVE/UPCOMING and (optionally) Shorts.
 * - Excludes former livestream VODs when "Exclude live/upcoming" is enabled.
 * - Ensures videos are embeddable (videoEmbeddable=true).
 * - Caches results with a transient keyed to settings.
 *
 * @package YouTubeLatestNonLive
 */

namespace YTLatest\Api;

use YTLatest\Admin\Admin;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class Api {
	// Bump prefix to invalidate old cached entries after filter changes.
	const TRANSIENT_KEY   = 'ytlatest_result_v5_';
	const LOCK_KEY_SUFFIX = '_lock';
	const LOCK_DURATION   = 30; // seconds

	/**
	 * Public entry: get the latest non-live video object or WP_Error.
	 *
	 * @return array|\WP_Error {
	 *   @type string $videoId
	 *   @type string $title
	 *   @type string $description
	 *   @type string $thumbnail
	 *   @type string $publishedAt (RFC3339)
	 *   @type string $url          (https://www.youtube.com/watch?v=VIDEO_ID)
	 * }
	 */
	public static function get_latest_non_live() {
		$opts = Admin::get_settings();

		if ( empty( $opts['api_key'] ) || empty( $opts['channel_id'] ) ) {
			return new \WP_Error( 'ytlatest_config', __( 'API key or Channel ID missing.', 'ytlatest' ) );
		}

		// Cache key varies by key settings that influence selection.
		$cache_key = self::TRANSIENT_KEY . md5( wp_json_encode( [
			$opts['api_key'],
			$opts['channel_id'],
			(int) $opts['max_results'],
			(int) $opts['exclude_live'],
			(int) $opts['include_shorts'],
		] ) );

		// Check cache first
		$cached = get_transient( $cache_key );
		if ( is_array( $cached ) && isset( $cached['videoId'] ) ) {
			return $cached;
		}

		// Rate limiting: check if another process is already fetching
		$lock_key = $cache_key . self::LOCK_KEY_SUFFIX;

		if ( get_transient( $lock_key ) ) {
			// Another process is fetching. Wait briefly and return cached data if available.
			sleep( 1 );
			$cached = get_transient( $cache_key );
			if ( is_array( $cached ) && isset( $cached['videoId'] ) ) {
				return $cached;
			}
			return new \WP_Error(
				'ytlatest_rate_limit',
				__( 'Another request is in progress. Please try again in a moment.', 'ytlatest' )
			);
		}

		// Acquire lock before making API calls
		set_transient( $lock_key, true, self::LOCK_DURATION );

		// 1) search.list to get recent video IDs
		$search_items = self::search_recent_videos( $opts );
		if ( is_wp_error( $search_items ) ) {
			delete_transient( $lock_key ); // Release lock on error
			return $search_items;
		}
		if ( empty( $search_items ) ) {
			delete_transient( $lock_key ); // Release lock on error
			return new \WP_Error( 'ytlatest_empty', __( 'No recent items returned by YouTube.', 'ytlatest' ) );
		}

		// Collect video IDs
		$video_ids = array_values( array_unique( array_map(
			function( $it ) { return $it['id']['videoId'] ?? ''; },
			$search_items
		) ) );
		$video_ids = array_filter( $video_ids );

		// 2) videos.list to get duration + liveStreamingDetails
		$details_map = self::videos_content_and_live_details( $opts, $video_ids );
		if ( is_wp_error( $details_map ) ) {
			delete_transient( $lock_key ); // Release lock on error
			return $details_map;
		}

		// 3) Filter to "latest non-live" applying live/shorts rules
		$candidates = [];
		foreach ( $search_items as $item ) {
			$snip   = $item['snippet'] ?? [];
			$vid    = $item['id']['videoId'] ?? '';
			$status = $snip['liveBroadcastContent'] ?? 'none'; // 'none' | 'live' | 'upcoming'
			if ( ! $vid ) {
				continue;
			}

			// Exclude live/upcoming and former livestream VODs if requested.
			if ( ! empty( $opts['exclude_live'] ) ) {
				$was_stream = ! empty( $details_map[ $vid ]['has_lsd'] );
				if ( $status === 'live' || $status === 'upcoming' || $was_stream ) {
					continue;
				}
			}

			// Exclude Shorts if requested OFF.
			if ( empty( $opts['include_shorts'] ) ) {
				$thumbs   = $snip['thumbnails'] ?? [];
				$is_vert  = self::is_vertical_thumb( $thumbs ); // portrait thumbs often signal Shorts
				$dur_iso  = $details_map[ $vid ]['duration'] ?? null; // ISO 8601, e.g. PT60S
				$dur_sec  = $dur_iso ? self::iso_duration_to_seconds( $dur_iso ) : 0;
				$has_tag  = self::looks_like_shorts_text( (string) ( $snip['title'] ?? '' ), (string) ( $snip['description'] ?? '' ) );

				// Treat as Short if any signal matches.
				if ( $dur_sec && $dur_sec <= 61 ) {
					continue;
				}
				if ( $is_vert || $has_tag ) {
					continue;
				}
			}

			$candidates[] = [
				'videoId'     => $vid,
				'title'       => (string) ( $snip['title'] ?? '' ),
				'description' => (string) ( $snip['description'] ?? '' ),
				'thumbnail'   => self::pick_thumb( $snip['thumbnails'] ?? [] ),
				'publishedAt' => (string) ( $snip['publishedAt'] ?? '' ),
			];
		}

		if ( empty( $candidates ) ) {
			delete_transient( $lock_key ); // Release lock on error
			return new \WP_Error( 'ytlatest_filtered_empty', __( 'All recent items were filtered out (live/upcoming/shorts).', 'ytlatest' ) );
		}

		// Sort by publishedAt desc and pick first.
		usort( $candidates, function( $a, $b ) {
			$ta = strtotime( $a['publishedAt'] ?? '' ) ?: 0;
			$tb = strtotime( $b['publishedAt'] ?? '' ) ?: 0;
			return $tb <=> $ta;
		} );

		$top = $candidates[0];
		$top['url'] = 'https://www.youtube.com/watch?v=' . $top['videoId'];

		// Cache the result
		set_transient( $cache_key, $top, max( 60, (int) $opts['cache_ttl'] ) );

		// Release lock after successful completion
		delete_transient( $lock_key );

		return $top;
	}

	/**
	 * Call search.list to retrieve recent videos for a channel.
	 *
	 * @param array $opts Settings from Admin::get_settings().
	 * @return array|\WP_Error
	 */
	private static function search_recent_videos( array $opts ) {
		$endpoint = add_query_arg( [
			'key'               => $opts['api_key'],
			'part'              => 'snippet',
			'channelId'         => $opts['channel_id'],
			'order'             => 'date',
			'maxResults'        => min( 50, max( 1, (int) $opts['max_results'] ) ),
			'type'              => 'video',
			'videoEmbeddable'   => 'true', // <— ensure we only consider embeddable videos
			// No eventType / no videoDuration. We filter locally.
		], 'https://www.googleapis.com/youtube/v3/search' );

		$res = wp_remote_get( $endpoint, [ 'timeout' => 15 ] );
		if ( is_wp_error( $res ) ) {
			return $res;
		}

		$code = wp_remote_retrieve_response_code( $res );
		$body = wp_remote_retrieve_body( $res );
		if ( (int) $code !== 200 ) {
			return new \WP_Error( 'ytlatest_http_' . $code, sprintf( __( 'YouTube search failed (%d).', 'ytlatest' ), $code ), $body );
		}

		$json = json_decode( $body, true );

		// Surface API errors clearly.
		if ( is_array( $json ) && isset( $json['error'] ) ) {
			$msg = $json['error']['message'] ?? 'Unknown YouTube API error';
			return new \WP_Error( 'ytlatest_api_error', 'YouTube error: ' . $msg, $body );
		}

		if ( is_array( $json ) && ! empty( $json['items'] ) ) {
			return $json['items'];
		}

		return [];
	}

	/**
	 * Call videos.list to map id => contentDetails (duration) + liveStreamingDetails flag.
	 *
	 * @param array    $opts Settings.
	 * @param string[] $ids  Video IDs.
	 * @return array|\WP_Error Map [ videoId => [ 'duration' => 'PT#M#S', 'has_lsd' => bool ] ]
	 */
	private static function videos_content_and_live_details( array $opts, array $ids ) {
		if ( empty( $ids ) ) {
			return [];
		}

		$chunks = array_chunk( $ids, 50 );
		$map    = [];

		foreach ( $chunks as $chunk ) {
			$endpoint = add_query_arg( [
				'key'  => $opts['api_key'],
				'part' => 'contentDetails,liveStreamingDetails',
				'id'   => implode( ',', $chunk ),
			], 'https://www.googleapis.com/youtube/v3/videos' );

			$res = wp_remote_get( $endpoint, [ 'timeout' => 15 ] );
			if ( is_wp_error( $res ) ) {
				return $res;
			}
			$code = wp_remote_retrieve_response_code( $res );
			$body = wp_remote_retrieve_body( $res );
			if ( (int) $code !== 200 ) {
				return new \WP_Error( 'ytlatest_http_' . $code, sprintf( __( 'YouTube videos lookup failed (%d).', 'ytlatest' ), $code ), $body );
			}
			$json = json_decode( $body, true );
			if ( ! empty( $json['items'] ) && is_array( $json['items'] ) ) {
				foreach ( $json['items'] as $it ) {
					$vid = $it['id'] ?? '';
					if ( $vid ) {
						$map[ $vid ] = [
							'duration' => (string) ( $it['contentDetails']['duration'] ?? '' ),
							'has_lsd'  => ! empty( $it['liveStreamingDetails'] ), // present => was/ is a livestream
						];
					}
				}
			}
		}

		return $map;
	}

	/**
	 * Pick the best available thumbnail URL.
	 *
	 * @param array $thumbs
	 * @return string
	 */
	private static function pick_thumb( array $thumbs ): string {
		foreach ( [ 'maxres', 'standard', 'high', 'medium', 'default' ] as $key ) {
			if ( ! empty( $thumbs[ $key ]['url'] ) ) {
				return (string) $thumbs[ $key ]['url'];
			}
		}
		return '';
	}

	/**
	 * Try to detect portrait thumbnails (often Shorts).
	 *
	 * @param array $thumbs
	 * @return bool
	 */
	private static function is_vertical_thumb( array $thumbs ): bool {
		foreach ( $thumbs as $t ) {
			$w = isset( $t['width'] ) ? (int) $t['width'] : 0;
			$h = isset( $t['height'] ) ? (int) $t['height'] : 0;
			if ( $w > 0 && $h > 0 && $h > $w ) {
				return true;
			}
		}
		return false;
	}

	/**
	 * Detect #shorts hints in title or description.
	 */
	private static function looks_like_shorts_text( string $title, string $desc ): bool {
		if ( preg_match( '/#shorts\b/i', $title ) || preg_match( '/#shorts\b/i', $desc ) ) {
			return true;
		}
		// Soft signal: the word "shorts" by itself.
		if ( preg_match( '/\bshorts?\b/i', $title ) || preg_match( '/\bshorts?\b/i', $desc ) ) {
			return true;
		}
		return false;
	}

	/**
	 * Convert ISO 8601 duration to seconds.
	 *
	 * @param string $iso e.g. PT1M0S, PT59S, PT2H03M
	 * @return int
	 */
	private static function iso_duration_to_seconds( string $iso ): int {
		if ( ! $iso ) {
			return 0;
		}
		$pattern = '/PT(?:(\d+)H)?(?:(\d+)M)?(?:(\d+)S)?/';
		if ( preg_match( $pattern, $iso, $m ) ) {
			$h   = isset( $m[1] ) ? (int) $m[1] : 0;
			$min = isset( $m[2] ) ? (int) $m[2] : 0;
			$s   = isset( $m[3] ) ? (int) $m[3] : 0;
			return $h * 3600 + $min * 60 + $s;
		}
		return 0;
	}
}


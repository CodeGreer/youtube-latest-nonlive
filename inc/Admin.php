<?php
/**
 * Admin settings for "YouTube Latest Non-Live" (API key mode).
 *
 * @package YouTubeLatestNonLive
 */

namespace YTLatest\Admin;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class Admin {
	const OPTION_KEY = 'ytlatest_settings';

	/** Default settings */
	public static function defaults(): array {
		return [
			'api_key'        => '',
			'channel_id'     => '',
			'max_results'    => 10,   // 1..50
			'exclude_live'   => 1,    // 1 = exclude live/upcoming
			'include_shorts' => 0,    // 0 = hide shorts by default
			'cache_ttl'      => 900,  // seconds (15m)
		];
	}

	/** Public accessor with defaults merged */
	public static function get_settings(): array {
		$opts = get_option( self::OPTION_KEY, [] );
		if ( ! is_array( $opts ) ) $opts = [];
		return wp_parse_args( $opts, self::defaults() );
	}

	/** Boot admin hooks */
	public static function init(): void {
		if ( is_admin() ) {
			add_action( 'admin_init', [ __CLASS__, 'register' ] );
			add_action( 'admin_menu', [ __CLASS__, 'menu' ] );
		}
	}
	public static function register(): void {
		register_setting(
			'ytlatest_group',
			self::OPTION_KEY,
			[
				'type'              => 'array',
				'sanitize_callback' => [ __CLASS__, 'sanitize' ],
				'default'           => self::defaults(),
				'show_in_rest'      => false,
			]
		);

		add_settings_section(
			'ytlatest_main',
			__( 'YouTube API Settings', 'ytlatest' ),
			function () {
				echo '<p>' . esc_html__( 'Provide a YouTube Data API v3 key and the Channel ID (starts with UC…). OAuth is not required.', 'ytlatest' ) . '</p>';
			},
			'ytlatest_page'
		);

		self::add_field( 'api_key',        __( 'API Key', 'ytlatest' ),        [ __CLASS__, 'field_api_key' ] );
		self::add_field( 'channel_id',     __( 'Channel ID (UC…)', 'ytlatest' ), [ __CLASS__, 'field_channel_id' ] );
		self::add_field( 'max_results',    __( 'Max Results to scan', 'ytlatest' ), [ __CLASS__, 'field_max_results' ] );
		self::add_field( 'exclude_live',   __( 'Exclude live / upcoming', 'ytlatest' ), [ __CLASS__, 'field_exclude_live' ] );
		self::add_field( 'include_shorts', __( 'Include Shorts (<60s)', 'ytlatest' ), [ __CLASS__, 'field_include_shorts' ] );
		self::add_field( 'cache_ttl',      __( 'Cache TTL (seconds)', 'ytlatest' ), [ __CLASS__, 'field_cache_ttl' ] );
	}

	private static function add_field( string $key, string $label, $callback ): void {
		add_settings_field(
			'ytlatest_' . $key,
			esc_html( $label ),
			$callback,
			'ytlatest_page',
			'ytlatest_main',
			[ 'key' => $key ]
		);
	}

	public static function menu(): void {
		add_options_page(
			__( 'YouTube Latest', 'ytlatest' ),
			__( 'YouTube Latest', 'ytlatest' ),
			'manage_options',
			'ytlatest',
			[ __CLASS__, 'render' ]
		);
	}

	/** Render settings page */
	public static function render(): void {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}
		$opts = self::get_settings();
		?>
		<div class="wrap">
			<h1><?php echo esc_html__( 'YouTube Latest Non-Live', 'ytlatest' ); ?></h1>
			<form method="post" action="options.php">
				<?php
					settings_fields( 'ytlatest_group' );
					do_settings_sections( 'ytlatest_page' );
					submit_button();
				?>
			</form>

			<hr />
			<p>
				<code>[yt_latest_nonlive]</code>
				<?php echo esc_html__( 'Shortcode options:', 'ytlatest' ); ?>
				<code>layout="thumb|link|json"</code>,
				<code>target="_blank"</code>,
				<code>class="..."></code>
			</p>
		</div>
		<?php
	}

	/** Sanitize and normalize inputs (NO UPPERCASE on Channel ID) */
	public static function sanitize( $input ): array {
		$in   = is_array( $input ) ? $input : [];
		$prev = self::get_settings();

		$clean = [
			'api_key'        => isset( $in['api_key'] ) ? trim( (string) $in['api_key'] ) : $prev['api_key'],
			// IMPORTANT: preserve case; just strip internal whitespace
			'channel_id'     => isset( $in['channel_id'] ) ? preg_replace( '/\s+/', '', (string) $in['channel_id'] ) : $prev['channel_id'],
			'max_results'    => isset( $in['max_results'] ) ? (int) $in['max_results'] : $prev['max_results'],
			'exclude_live'   => empty( $in['exclude_live'] ) ? 0 : 1,
			'include_shorts' => empty( $in['include_shorts'] ) ? 0 : 1,
			'cache_ttl'      => isset( $in['cache_ttl'] ) ? (int) $in['cache_ttl'] : $prev['cache_ttl'],
		];

		// Bounds
		if ( $clean['max_results'] < 1 )  $clean['max_results'] = 1;
		if ( $clean['max_results'] > 50 ) $clean['max_results'] = 50;
		if ( $clean['cache_ttl']   < 30 ) $clean['cache_ttl']   = 30;
		if ( $clean['cache_ttl']   > 86400 ) $clean['cache_ttl'] = 86400;

		return $clean;
	}

	/* ==== Field renderers ==== */

	public static function field_api_key( array $args ): void {
		$opts = self::get_settings();
		printf(
			'<input type="text" class="regular-text" name="%1$s[api_key]" value="%2$s" autocomplete="off" />' .
			'<p class="description">%3$s</p>',
			esc_attr( self::OPTION_KEY ),
			esc_attr( $opts['api_key'] ),
			esc_html__( 'Create in Google Cloud → APIs & Services → Credentials → API key. Restrict to YouTube Data API v3.', 'ytlatest' )
		);
	}

	public static function field_channel_id( array $args ): void {
		$opts = self::get_settings();
		printf(
			'<input type="text" class="regular-text" name="%1$s[channel_id]" value="%2$s" />' .
			'<p class="description">%3$s</p>',
			esc_attr( self::OPTION_KEY ),
			esc_attr( $opts['channel_id'] ),
			esc_html__( 'Paste the Channel ID starting with UC… (not @handle).', 'ytlatest' )
		);
	}

	public static function field_max_results( array $args ): void {
		$opts = self::get_settings();
		printf(
			'<input type="number" min="1" max="50" name="%1$s[max_results]" value="%2$d" />' .
			'<p class="description">%3$s</p>',
			esc_attr( self::OPTION_KEY ),
			(int) $opts['max_results'],
			esc_html__( 'How many recent uploads to scan before filtering.', 'ytlatest' )
		);
	}

	public static function field_exclude_live( array $args ): void {
		$opts = self::get_settings();
		printf(
			'<label><input type="checkbox" name="%1$s[exclude_live]" value="1" %2$s /> %3$s</label>',
			esc_attr( self::OPTION_KEY ),
			checked( ! empty( $opts['exclude_live'] ), true, false ),
			esc_html__( 'Hide live and upcoming streams', 'ytlatest' )
		);
	}

	public static function field_include_shorts( array $args ): void {
		$opts = self::get_settings();
		printf(
			'<label><input type="checkbox" name="%1$s[include_shorts]" value="1" %2$s /> %3$s</label>',
			esc_attr( self::OPTION_KEY ),
			checked( ! empty( $opts['include_shorts'] ), true, false ),
			esc_html__( 'Also include Shorts (under ~60 seconds)', 'ytlatest' )
		);
	}

	public static function field_cache_ttl( array $args ): void {
		$opts = self::get_settings();
		printf(
			'<input type="number" min="30" max="86400" step="30" name="%1$s[cache_ttl]" value="%2$d" />' .
			'<p class="description">%3$s</p>',
			esc_attr( self::OPTION_KEY ),
			(int) $opts['cache_ttl'],
			esc_html__( 'How long to cache API results (seconds).', 'ytlatest' )
		);
	}
}

// Boot
Admin::init();


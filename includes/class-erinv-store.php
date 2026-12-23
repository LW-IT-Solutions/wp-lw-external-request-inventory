<?php
/**
 * Host inventory: server-side HTTP API requests and browser scan results, stored as host names only.
 *
 * @package ExternalRequestInventory
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/** Stores and reports external hosts. Never stores full URLs, query strings or visitor data. */
class ERINV_Store {
	/** Option with the server-side request log. */
	const SERVER = 'erinv_server';

	/** Option with the latest browser scan. */
	const BROWSER = 'erinv_browser';

	/** Option with settings. */
	const SETTINGS = 'erinv_settings';

	/** Hosts kept per list. */
	const MAX_HOSTS = 300;

	/** Components and pages kept per host. */
	const MAX_ITEMS = 5;

	/** Resource types the browser scan may report. "deferred": the address sits in a data attribute or a script of
	 * type text/plain, as lazy loaders and consent tools leave it until a script loads it.
	 */
	const TYPES = array( 'script', 'style', 'font', 'image', 'media', 'iframe', 'embed', 'form', 'preconnect', 'prefetch', 'inline-script', 'inline-style', 'css', 'deferred' );

	/** Hosts seen during this request, written once at shutdown.
	 * @var array
	 */
	private static $pending = array();

	/** Stored settings with defaults: recording state and the hosts marked as reviewed.
	 * @return array
	 */
	private static function settings() {
		$settings = get_option( self::SETTINGS, array() );
		$settings = is_array( $settings ) ? $settings : array();
		return array(
			'record'   => ! isset( $settings['record'] ) || (bool) $settings['record'],
			'reviewed' => isset( $settings['reviewed'] ) && is_array( $settings['reviewed'] ) ? $settings['reviewed'] : array(),
		);
	}

	/** Whether server-side recording is on. It is on after activation.
	 * @return bool
	 */
	public static function recording() {
		return self::settings()['record'];
	}

	/** Switch server-side recording. Other settings are kept.
	 * @param bool $on New state.
	 */
	public static function set_recording( $on ) {
		$settings           = self::settings();
		$settings['record'] = (bool) $on;
		update_option( self::SETTINGS, $settings, false );
	}

	/** Hosts the administrator marked as reviewed, with the time of marking.
	 * @return array Host => timestamp.
	 */
	public static function reviewed() {
		return self::settings()['reviewed'];
	}

	/** Mark a host as reviewed, or remove the mark. Only valid host names are stored.
	 * @param string $host Host name.
	 * @param bool   $on   Mark or unmark.
	 * @return bool Whether the host was valid.
	 */
	public static function set_reviewed( $host, $on ) {
		$host = self::clean_host( $host );
		if ( '' === $host ) {
			return false;
		}
		$settings = self::settings();
		if ( $on ) {
			$settings['reviewed'][ $host ] = time();
			if ( count( $settings['reviewed'] ) > self::MAX_HOSTS * 2 ) {
				asort( $settings['reviewed'] );
				$settings['reviewed'] = array_slice( $settings['reviewed'], -self::MAX_HOSTS * 2, null, true );
			}
		} else {
			unset( $settings['reviewed'][ $host ] );
		}
		update_option( self::SETTINGS, $settings, false );
		return true;
	}

	/** Note an outgoing HTTP API request. Hooked to pre_http_request as the last filter; never changes the request.
	 * A request that another filter has already answered (for example from a cache) or that WP_HTTP_BLOCK_EXTERNAL
	 * blocks does not leave the site and is not counted.
	 *
	 * @param false|array|WP_Error $preempt Short-circuit value of other filters.
	 * @param array                $args    Request arguments.
	 * @param string               $url     Request URL.
	 * @return false|array|WP_Error Unchanged.
	 */
	public static function observe( $preempt, $args, $url ) {
		if ( false !== $preempt ) {
			return $preempt;
		}
		$host = self::host( (string) $url );
		if ( '' === $host || self::is_own( $host ) || ( new WP_Http() )->block_request( $url ) ) {
			return $preempt;
		}
		if ( ! self::$pending ) {
			// Last, so that requests which other shutdown actions send are written as well.
			add_action( 'shutdown', array( __CLASS__, 'flush' ), PHP_INT_MAX );
		}
		if ( ! isset( self::$pending[ $host ] ) ) {
			self::$pending[ $host ] = array(
				'count'    => 0,
				'sources'  => array(),
				'contexts' => array(),
			);
		}
		++self::$pending[ $host ]['count'];
		self::$pending[ $host ]['sources'][ self::component() ] = true;
		self::$pending[ $host ]['contexts'][ self::context() ]  = true;
		return $preempt;
	}

	/** Write the hosts of this request to the log. */
	public static function flush() {
		$log = self::server_log();
		$now = time();
		foreach ( self::$pending as $host => $seen ) {
			if ( ! isset( $log['hosts'][ $host ] ) ) {
				if ( count( $log['hosts'] ) >= self::MAX_HOSTS ) {
					++$log['dropped'];
					continue;
				}
				$log['hosts'][ $host ] = array(
					'first'    => $now,
					'last'     => $now,
					'count'    => 0,
					'sources'  => array(),
					'contexts' => array(),
				);
			}
			$entry             = $log['hosts'][ $host ];
			$entry['last']     = $now;
			$entry['count']   += $seen['count'];
			$entry['sources']  = array_slice( array_values( array_unique( array_merge( $entry['sources'], array_keys( $seen['sources'] ) ) ) ), 0, self::MAX_ITEMS );
			$entry['contexts'] = array_values( array_unique( array_merge( $entry['contexts'], array_keys( $seen['contexts'] ) ) ) );

			$log['hosts'][ $host ] = $entry;
		}
		self::$pending = array();
		update_option( self::SERVER, $log, false );
	}

	/** The stored server log with defaults.
	 * @return array
	 */
	private static function server_log() {
		$log = get_option( self::SERVER, array() );
		$log = is_array( $log ) ? $log : array();
		return array(
			'since'   => isset( $log['since'] ) ? (int) $log['since'] : time(),
			'dropped' => isset( $log['dropped'] ) ? (int) $log['dropped'] : 0,
			'hosts'   => isset( $log['hosts'] ) && is_array( $log['hosts'] ) ? $log['hosts'] : array(),
		);
	}

	/** Start a new server log. */
	public static function clear_server() {
		update_option(
			self::SERVER,
			array(
				'since'   => time(),
				'dropped' => 0,
				'hosts'   => array(),
			),
			false
		);
	}

	/** The plugin, must-use plugin or theme that started a request, from the call stack. File paths are not stored.
	 * @return string Component key such as "plugin:woocommerce", or "core".
	 */
	private static function component() {
		static $own = null, $active = null, $theme_root = null;
		if ( null === $own ) {
			$own    = strtok( plugin_basename( __DIR__ ), '/' );
			$active = array();
			$files  = array_merge( (array) get_option( 'active_plugins', array() ), is_multisite() ? array_keys( (array) get_site_option( 'active_sitewide_plugins', array() ) ) : array() );
			foreach ( $files as $file ) {
				$active[ strtok( (string) $file, '/' ) ] = true;
			}
			$theme_root = trailingslashit( wp_normalize_path( get_theme_root() ) );
		}
		// The call stack is read only to name the plugin or theme of a request. Arguments are not collected,
		// and only the folder or file name of the component is kept, never a path.
		$trace = debug_backtrace( DEBUG_BACKTRACE_IGNORE_ARGS ); // phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_debug_backtrace -- attribution of HTTP API requests to a component, see above.
		foreach ( $trace as $frame ) {
			if ( empty( $frame['file'] ) ) {
				continue;
			}
			$file = wp_normalize_path( $frame['file'] );
			// plugin_basename() returns the path relative to the plugins or must-use plugins folder, or the path itself.
			$relative = plugin_basename( $file );
			if ( trim( $file, '/' ) !== $relative ) {
				$slug = strtok( $relative, '/' );
				if ( $slug === $own ) {
					continue;
				}
				// A plugin that is being activated or deleted is not in the list of active plugins, but in the plugins folder.
				return isset( $active[ $slug ] ) || file_exists( dirname( __DIR__, 2 ) . '/' . $slug ) ? 'plugin:' . $slug : 'mu-plugin:' . basename( $slug, '.php' );
			}
			if ( 0 === strpos( $file, $theme_root ) ) {
				return 'theme:' . strtok( substr( $file, strlen( $theme_root ) ), '/' );
			}
		}
		return 'core';
	}

	/** Kind of request that made the call.
	 * @return string
	 */
	private static function context() {
		if ( wp_doing_cron() ) {
			return 'cron';
		}
		if ( defined( 'WP_CLI' ) && WP_CLI ) {
			return 'cli';
		}
		if ( wp_doing_ajax() ) {
			return 'ajax';
		}
		if ( defined( 'REST_REQUEST' ) && REST_REQUEST ) {
			return 'rest';
		}
		return is_admin() ? 'admin' : 'front';
	}

	/** Lower-case host of a URL, or an empty string.
	 * @param string $url URL.
	 * @return string
	 */
	public static function host( $url ) {
		$host = wp_parse_url( $url, PHP_URL_HOST );
		return is_string( $host ) ? self::clean_host( $host ) : '';
	}

	/** Validate a host name or IP address.
	 * @param string $host Candidate.
	 * @return string Clean host or empty string.
	 */
	public static function clean_host( $host ) {
		$host = strtolower( rtrim( trim( (string) $host ), '.' ) );
		$host = trim( $host, '[]' );
		if ( strlen( $host ) > 253 ) {
			return '';
		}
		if ( filter_var( $host, FILTER_VALIDATE_IP ) ) {
			return $host;
		}
		return preg_match( '/^(?:[a-z0-9](?:[a-z0-9-]{0,61}[a-z0-9])?\.)+[a-z0-9-]{2,63}$/', $host ) ? $host : '';
	}

	/** Hosts of this site as the addresses contain them, also names without a dot such as "localhost".
	 * @return array
	 */
	public static function own_hosts() {
		$own = array();
		foreach ( array( home_url(), site_url(), admin_url() ) as $url ) {
			$own[] = trim( strtolower( (string) wp_parse_url( $url, PHP_URL_HOST ) ), '[]' );
		}
		return array_values( array_unique( array_filter( $own ) ) );
	}

	/** Whether a host belongs to this site.
	 * @param string $host Host.
	 * @return bool
	 */
	public static function is_own( $host ) {
		static $own = null;
		if ( null === $own ) {
			$own = self::own_hosts();
		}
		return in_array( $host, $own, true );
	}

	/** Store a browser scan sent from the tools screen.
	 * @param array $hosts Host => array( 'types' => array, 'pages' => array ), already validated.
	 * @param array $pages   Scanned page paths.
	 * @param array $further Paths of the further pages entered for this scan.
	 * @param int   $count   Number of scanned pages. With plain permalinks several pages share one path.
	 * @return array Stored scan.
	 */
	public static function save_scan( $hosts, $pages, $further = array(), $count = 0 ) {
		$old   = get_option( self::BROWSER, array() );
		$old   = is_array( $old ) ? $old : array();
		$known = isset( $old['known'] ) && is_array( $old['known'] ) ? $old['known'] : array();
		$now   = time();
		$new   = array();
		foreach ( array_keys( $hosts ) as $host ) {
			if ( ! isset( $known[ $host ] ) ) {
				$known[ $host ] = $now;
				if ( isset( $old['scanned'] ) ) {
					$new[] = $host;
				}
			}
		}
		if ( count( $known ) > self::MAX_HOSTS * 2 ) {
			asort( $known );
			$known = array_slice( $known, -self::MAX_HOSTS * 2, null, true );
		}
		$scan = array(
			'scanned' => $now,
			'pages'   => $pages,
			'count'   => max( (int) $count, count( $pages ) ),
			'further' => $further,
			'hosts'   => $hosts,
			'known'   => $known,
			'new'     => $new,
		);
		update_option( self::BROWSER, $scan, false );
		return $scan;
	}

	/** Validate scan data from the browser.
	 * @param mixed $raw Decoded JSON.
	 * @return array Host => types and pages.
	 */
	public static function clean_scan( $raw ) {
		$hosts = array();
		if ( ! is_array( $raw ) ) {
			return $hosts;
		}
		foreach ( $raw as $host => $info ) {
			$host = self::clean_host( sanitize_text_field( (string) $host ) );
			if ( '' === $host || self::is_own( $host ) || ! is_array( $info ) || count( $hosts ) >= self::MAX_HOSTS ) {
				continue;
			}
			// Only known resource types are kept.
			$types = isset( $info['types'] ) && is_array( $info['types'] ) ? array_values( array_intersect( self::TYPES, array_map( 'sanitize_key', array_filter( $info['types'], 'is_string' ) ) ) ) : array();
			$pages = isset( $info['pages'] ) && is_array( $info['pages'] ) ? self::clean_paths( $info['pages'] ) : array();
			if ( $types ) {
				$hosts[ $host ] = array(
					'types' => $types,
					'pages' => array_slice( $pages, 0, self::MAX_ITEMS ),
				);
			}
		}
		ksort( $hosts );
		return $hosts;
	}

	/** Keep site-relative paths only: sanitized, starting with one slash, without query string or fragment.
	 * @param array $paths Candidates.
	 * @return array
	 */
	public static function clean_paths( $paths ) {
		$clean = array();
		foreach ( $paths as $path ) {
			$path = is_string( $path ) ? substr( sanitize_text_field( $path ), 0, 200 ) : '';
			if ( '' !== $path && '/' === $path[0] && ( ! isset( $path[1] ) || '/' !== $path[1] ) && ! preg_match( '/[\s<>"\'\\\\?#]/', $path ) ) {
				$clean[] = $path;
			}
		}
		return array_values( array_unique( $clean ) );
	}

	/** Combined report of browser and server hosts with the privacy policy check.
	 * @return array
	 */
	public static function report() {
		$server   = self::server_log();
		$browser  = get_option( self::BROWSER, array() );
		$browser  = is_array( $browser ) ? $browser : array();
		$b_hosts  = isset( $browser['hosts'] ) && is_array( $browser['hosts'] ) ? $browser['hosts'] : array();
		$known    = isset( $browser['known'] ) && is_array( $browser['known'] ) ? $browser['known'] : array();
		$new      = isset( $browser['new'] ) && is_array( $browser['new'] ) ? $browser['new'] : array();
		$policy   = self::policy_text();
		$names    = self::component_names();
		$reviewed = self::reviewed();
		$rows     = array();
		foreach ( array_unique( array_merge( array_keys( $b_hosts ), array_keys( $server['hosts'] ) ) ) as $host ) {
			$first = array();
			$row   = array(
				'host'     => $host,
				'service'  => self::service( $host ),
				'browser'  => null,
				'server'   => null,
				'new'      => in_array( $host, $new, true ),
				'policy'   => null === $policy ? null : self::mentioned( $host, $policy ),
				'reviewed' => isset( $reviewed[ $host ] ),
			);
			if ( isset( $b_hosts[ $host ] ) ) {
				$row['browser'] = $b_hosts[ $host ];
				if ( isset( $known[ $host ] ) ) {
					$first[] = (int) $known[ $host ];
				}
			}
			if ( isset( $server['hosts'][ $host ] ) ) {
				$entry         = $server['hosts'][ $host ];
				$first[]       = (int) $entry['first'];
				$row['server'] = array(
					'count'    => (int) $entry['count'],
					'last'     => self::date( (int) $entry['last'] ),
					'last_iso' => gmdate( 'c', (int) $entry['last'] ),
					'sources'  => array_map(
						function ( $key ) use ( $names ) {
							if ( isset( $names[ $key ] ) ) {
								return $names[ $key ];
							}
							/* translators: %s: file name of a must-use plugin. */
							return 0 === strpos( $key, 'mu-plugin:' ) ? sprintf( __( 'Must-use plugin: %s', 'lw-external-request-inventory' ), substr( $key, 10 ) ) : $key;
						},
						$entry['sources']
					),
					'contexts' => $entry['contexts'],
				);
			}
			$first_ts         = $first ? min( $first ) : 0;
			$row['first']     = $first_ts ? self::date( $first_ts ) : '';
			$row['first_ts']  = $first_ts;
			$row['first_iso'] = $first_ts ? gmdate( 'c', $first_ts ) : '';
			// The same moment in two parts, so that the table can keep the time on one line.
			$row['first_day']  = $first_ts ? wp_date( get_option( 'date_format' ), $first_ts ) : '';
			$row['first_time'] = $first_ts ? wp_date( get_option( 'time_format' ), $first_ts ) : '';
			$rows[]            = $row;
		}
		usort( $rows, array( __CLASS__, 'compare_rows' ) );
		$policy_id = (int) get_option( 'wp_page_for_privacy_policy' );
		$scanned   = isset( $browser['scanned'] ) ? (int) $browser['scanned'] : 0;
		return array(
			'rows'           => $rows,
			'scanned'        => $scanned ? self::date( $scanned ) : '',
			'scanned_days'   => $scanned ? (int) floor( ( time() - $scanned ) / DAY_IN_SECONDS ) : -1,
			'pages'          => isset( $browser['pages'] ) ? $browser['pages'] : array(),
			'page_count'     => isset( $browser['count'] ) ? (int) $browser['count'] : count( isset( $browser['pages'] ) ? (array) $browser['pages'] : array() ),
			'recording'      => self::recording(),
			'server_since'   => self::date( $server['since'] ),
			'dropped'        => $server['dropped'],
			'policy_url'     => null === $policy ? '' : (string) get_permalink( $policy_id ),
			'policy_edit'    => null !== $policy && current_user_can( 'edit_post', $policy_id ) ? (string) get_edit_post_link( $policy_id, 'raw' ) : '',
			'policy_changed' => null === $policy ? '' : wp_date( get_option( 'date_format' ), (int) get_post_modified_time( 'U', true, $policy_id ) ),
		);
	}

	/** Order of the report: hosts still to review first (not named, not marked as reviewed), new hosts first within
	 * each group, then by host name.
	 *
	 * @param array $a Row.
	 * @param array $b Row.
	 * @return int
	 */
	public static function compare_rows( $a, $b ) {
		$rank   = function ( $row ) {
			$group = false === $row['policy'] ? ( empty( $row['reviewed'] ) ? 0 : 2 ) : 4;
			return $group + ( $row['new'] ? 0 : 1 );
		};
		$rank_a = $rank( $a );
		$rank_b = $rank( $b );
		return $rank_a === $rank_b ? strcmp( $a['host'], $b['host'] ) : $rank_a - $rank_b;
	}

	/** Lower-case text of the published privacy policy page, or null. Blocks such as synced patterns and shortcodes
	 * that list services (as many consent plugins offer) are rendered first, so that their text counts as well.
	 * Output they print is discarded.
	 *
	 * @return string|null
	 */
	private static function policy_text() {
		$id = (int) get_option( 'wp_page_for_privacy_policy' );
		if ( ! $id || 'publish' !== get_post_status( $id ) ) {
			return null;
		}
		$post     = get_post( $id );
		$content  = (string) $post->post_content;
		$rendered = '';
		ob_start();
		try {
			$rendered = do_shortcode( do_blocks( $content ) );
		} catch ( Throwable $e ) {
			$rendered = '';
		}
		ob_end_clean();
		// Entities are decoded and every kind of white space (also the non-breaking space the editor inserts) becomes
		// one space, so that "Google&nbsp;Fonts" counts as "google fonts".
		$text = html_entity_decode( wp_strip_all_tags( $content . ' ' . $rendered . ' ' . $post->post_title ), ENT_QUOTES, 'UTF-8' );
		$flat = preg_replace( '/\s+/u', ' ', $text );
		return strtolower( null === $flat ? $text : $flat );
	}

	/** Whether the policy names the host, its domain or its known service.
	 * @param string $host Host.
	 * @param string $text Lower-case policy text.
	 * @return bool
	 */
	public static function mentioned( $host, $text ) {
		$needles = array_merge( array( $host, self::domain( $host ) ), self::aliases( self::service( $host ) ) );
		foreach ( array_unique( $needles ) as $needle ) {
			if ( '' !== $needle && preg_match( '/(?<![a-z0-9])' . preg_quote( $needle, '/' ) . '(?![a-z0-9])/', $text ) ) {
				return true;
			}
		}
		return false;
	}

	/** Words that name a service in a privacy policy. Short or ambiguous names get specific words.
	 * @param string $service Service name.
	 * @return array Lower-case search words.
	 */
	private static function aliases( $service ) {
		$aliases = self::data( 'aliases' );
		if ( isset( $aliases[ $service ] ) ) {
			return $aliases[ $service ];
		}
		return strlen( $service ) >= 5 ? array( strtolower( $service ) ) : array();
	}

	/** Registrable domain, approximated: two labels, or three for second-level public suffixes such as co.uk.
	 * @param string $host Host.
	 * @return string
	 */
	public static function domain( $host ) {
		if ( filter_var( $host, FILTER_VALIDATE_IP ) ) {
			return $host;
		}
		$labels = explode( '.', $host );
		$count  = count( $labels );
		if ( $count < 3 ) {
			return $host;
		}
		$second = $labels[ $count - 2 ];
		$take   = ( 2 === strlen( $labels[ $count - 1 ] ) && in_array( $second, array( 'co', 'com', 'org', 'net', 'gov', 'ac', 'edu' ), true ) ) ? 3 : 2;
		return implode( '.', array_slice( $labels, -$take ) );
	}

	/** Name of a well-known service behind a host, or an empty string.
	 * @param string $host Host.
	 * @return string
	 */
	public static function service( $host ) {
		foreach ( self::data( 'services' ) as $suffix => $name ) {
			if ( $host === $suffix || substr( $host, -strlen( $suffix ) - 1 ) === '.' . $suffix ) {
				return $name;
			}
		}
		return '';
	}

	/** Recognition data from includes/services.json.
	 * @param string $key "services" or "aliases".
	 * @return array
	 */
	private static function data( $key ) {
		static $data = null;
		if ( null === $data ) {
			$data = wp_json_file_decode( __DIR__ . '/services.json', array( 'associative' => true ) );
			$data = is_array( $data ) ? $data : array();
		}
		return isset( $data[ $key ] ) && is_array( $data[ $key ] ) ? $data[ $key ] : array();
	}

	/** Readable names for component keys.
	 * @return array Key => name.
	 */
	private static function component_names() {
		$names = array( 'core' => __( 'WordPress core or code outside plugins and themes', 'lw-external-request-inventory' ) );
		if ( ! function_exists( 'get_plugins' ) ) {
			require_once ABSPATH . 'wp-admin/includes/plugin.php';
		}
		foreach ( get_plugins() as $file => $data ) {
			$slug = strtok( $file, '/' );
			/* translators: %s: plugin name. */
			$names[ 'plugin:' . $slug ] = sprintf( __( 'Plugin: %s', 'lw-external-request-inventory' ), $data['Name'] );
		}
		foreach ( wp_get_themes() as $slug => $theme ) {
			/* translators: %s: theme name. */
			$names[ 'theme:' . $slug ] = sprintf( __( 'Theme: %s', 'lw-external-request-inventory' ), $theme->get( 'Name' ) );
		}
		return $names;
	}

	/** Site-formatted date.
	 * @param int $time Timestamp.
	 * @return string
	 */
	private static function date( $time ) {
		return wp_date( get_option( 'date_format' ) . ' ' . get_option( 'time_format' ), $time );
	}
}

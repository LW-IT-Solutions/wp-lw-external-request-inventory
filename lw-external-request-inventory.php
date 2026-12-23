<?php
/**
 * Plugin Name: LW External Request Inventory
 * Description: List the external hosts your site contacts: server-side HTTP requests and resources in your public pages, checked against your privacy policy page. Stores host names, counts, dates, component names and page paths, no full URLs or visitor data.
 * Version: 0.5.0
 * Requires at least: 6.2
 * Requires PHP: 7.4
 * Author: LW IT Solutions
 * Author URI: https://www.lukaswojcik.com/
 * License: GPL-2.0-or-later
 * License URI: https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain: lw-external-request-inventory
 *
 * @package ExternalRequestInventory
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}
define( 'ERINV_VERSION', '0.5.0' );
require_once __DIR__ . '/includes/class-erinv-store.php';

register_activation_hook( __FILE__, 'erinv_activate' );
if ( ERINV_Store::recording() ) {
	// The last filter: it sees whether another one has answered the request without contacting the host.
	add_filter( 'pre_http_request', array( 'ERINV_Store', 'observe' ), PHP_INT_MAX, 3 );
}
add_action( 'admin_menu', 'erinv_admin_menu' );
add_action( 'admin_enqueue_scripts', 'erinv_admin_assets' );
add_action( 'admin_init', 'erinv_privacy_content' );
add_action( 'wp_ajax_erinv_report', 'erinv_ajax_report' );
add_action( 'wp_ajax_erinv_save', 'erinv_ajax_save' );
add_action( 'wp_ajax_erinv_action', 'erinv_ajax_action' );
add_filter( 'plugin_action_links_' . plugin_basename( __FILE__ ), 'erinv_action_links' );

/** Activation: start the server log, so its start date is the activation date. An existing log is kept. */
function erinv_activate() {
	if ( false === get_option( ERINV_Store::SERVER ) ) {
		ERINV_Store::clear_server();
	}
}

/** Address of the tools screen.
 * @return string
 */
function erinv_screen_url() {
	return admin_url( 'tools.php?page=lw-external-request-inventory' );
}

/** Register the tools screen and its help tabs. */
function erinv_admin_menu() {
	$hook = add_management_page( __( 'LW External Request Inventory', 'lw-external-request-inventory' ), __( 'External Requests', 'lw-external-request-inventory' ), 'manage_options', 'lw-external-request-inventory', 'erinv_admin_page' );
	if ( $hook ) {
		add_action( 'load-' . $hook, 'erinv_help_tabs' );
	}
}

/** Link to the inventory in the plugin list.
 * @param array $links Action links.
 * @return array
 */
function erinv_action_links( $links ) {
	if ( current_user_can( 'manage_options' ) ) {
		array_unshift( $links, '<a href="' . esc_url( erinv_screen_url() ) . '">' . esc_html__( 'Open inventory', 'lw-external-request-inventory' ) . '</a>' );
	}
	return $links;
}

/** Help tabs of the tools screen (Help button at the top right). */
function erinv_help_tabs() {
	$screen = get_current_screen();
	if ( ! $screen ) {
		return;
	}
	$tabs = array(
		'erinv-help-use'     => array(
			__( 'How to use', 'lw-external-request-inventory' ),
			array(
				__( 'Click "Scan pages" to load the public pages of this site in your browser and list the external hosts they use. Server requests are recorded in the background from activation.', 'lw-external-request-inventory' ),
				__( 'In the list, "not named" means that the host, its domain and its service name do not appear in the privacy policy page. If the policy covers a host in other words, mark it as reviewed; reviewed hosts move down and are left out of the copied text.', 'lw-external-request-inventory' ),
				__( 'Column headings sort the list. The filter buttons and the search field narrow it down; the CSV export follows the current filter.', 'lw-external-request-inventory' ),
			),
		),
		'erinv-help-keys'    => array(
			__( 'Keyboard', 'lw-external-request-inventory' ),
			array(
				__( '"/" moves the cursor to the host filter, Escape clears it.', 'lw-external-request-inventory' ),
				__( 'In the confirmation dialog, Escape cancels; the focus starts on "Cancel".', 'lw-external-request-inventory' ),
				__( 'A running scan can be stopped with the "Stop scan" button. Nothing is saved then.', 'lw-external-request-inventory' ),
			),
		),
		'erinv-help-privacy' => array(
			__( 'Privacy and limits', 'lw-external-request-inventory' ),
			array(
				__( 'Only host names, counts, dates, component names and page paths are stored. No full URLs, query strings or visitor data. The plugin makes no external requests and sets no cookies.', 'lw-external-request-inventory' ),
				__( 'Resources that scripts add after the page has loaded are not visible to the scan. Addresses that lazy loaders or consent tools keep in data attributes are listed as "deferred". Requests that bypass the WordPress HTTP API are not recorded.', 'lw-external-request-inventory' ),
				__( 'The privacy policy check is a text match and a prompt for review, not legal advice.', 'lw-external-request-inventory' ),
			),
		),
	);
	foreach ( $tabs as $id => $tab ) {
		$html = '';
		foreach ( $tab[1] as $paragraph ) {
			$html .= '<p>' . esc_html( $paragraph ) . '</p>';
		}
		$screen->add_help_tab(
			array(
				'id'      => $id,
				'title'   => $tab[0],
				'content' => $html,
			)
		);
	}
	$screen->set_help_sidebar( '<p><strong>' . esc_html__( 'Settings', 'lw-external-request-inventory' ) . '</strong></p><p><a href="' . esc_url( admin_url( 'options-privacy.php' ) ) . '">' . esc_html__( 'Privacy policy page', 'lw-external-request-inventory' ) . '</a></p>' );
}

/** Suggested text for the privacy policy guide (Settings > Privacy > Policy guide). */
function erinv_privacy_content() {
	if ( ! function_exists( 'wp_add_privacy_policy_content' ) ) {
		return;
	}
	wp_add_privacy_policy_content(
		__( 'LW External Request Inventory', 'lw-external-request-inventory' ),
		'<p>' . esc_html__( 'This plugin is a tool for administrators. It stores no data about visitors and sets no cookies. It keeps the names of external hosts that this site contacts, with counts, dates, the names of the plugins or themes that made server requests and the paths of scanned pages.', 'lw-external-request-inventory' ) . '</p>'
	);
}

/** Public pages of this site that the browser scan loads first.
 * @return array Absolute URLs on this site.
 */
function erinv_scan_urls() {
	$urls   = array( home_url( '/' ) );
	$policy = (int) get_option( 'wp_page_for_privacy_policy' );
	if ( $policy && 'publish' === get_post_status( $policy ) ) {
		$urls[] = get_permalink( $policy );
	}
	$limits = array(
		'post' => 5,
		'page' => 3,
	);
	foreach ( $limits as $type => $limit ) {
		$query = new WP_Query(
			array(
				'post_type'              => $type,
				'post_status'            => 'publish',
				'posts_per_page'         => $limit,
				'has_password'           => false,
				'no_found_rows'          => true,
				'ignore_sticky_posts'    => true,
				'fields'                 => 'ids',
				'update_post_meta_cache' => false,
				'update_post_term_cache' => false,
			)
		);
		foreach ( $query->posts as $id ) {
			$urls[] = get_permalink( $id );
		}
	}
	// A plugin can point a permalink to another website. The scan loads pages of this site only.
	return array_values(
		array_unique(
			array_filter(
				$urls,
				function ( $url ) {
					return ERINV_Store::is_own( strtolower( (string) wp_parse_url( (string) $url, PHP_URL_HOST ) ) );
				}
			)
		)
	);
}

/**
 * Further pages entered for the previous scan, so the next scan covers them again.
 * Each scan replaces the browser results; without them, hosts found only there would drop out.
 *
 * @return string[] Addresses on this site.
 */
function erinv_further_pages() {
	$scan = get_option( ERINV_Store::BROWSER, array() );
	if ( ! is_array( $scan ) || empty( $scan['further'] ) || ! is_array( $scan['further'] ) ) {
		return array();
	}
	$home   = wp_parse_url( home_url() );
	$origin = $home['scheme'] . '://' . $home['host'] . ( isset( $home['port'] ) ? ':' . $home['port'] : '' );
	$urls   = array();
	foreach ( ERINV_Store::clean_paths( $scan['further'] ) as $path ) {
		$urls[] = $origin . $path;
	}
	return array_slice( $urls, 0, 20 );
}

/** Load local assets only on our screen.
 * @param string $hook Current screen.
 */
function erinv_admin_assets( $hook ) {
	if ( 'tools_page_lw-external-request-inventory' !== $hook ) {
		return;
	}
	wp_enqueue_style( 'erinv-admin', plugins_url( 'assets/admin.css', __FILE__ ), array(), ERINV_VERSION );
	wp_enqueue_script( 'erinv-admin', plugins_url( 'assets/admin.js', __FILE__ ), array( 'wp-i18n' ), ERINV_VERSION, true );
	// Texts with a number are translated in the script with wp.i18n._n(), so every language gets its plural forms.
	wp_set_script_translations( 'erinv-admin', 'lw-external-request-inventory' );
	wp_localize_script(
		'erinv-admin',
		'ERINV',
		array(
			'url'     => admin_url( 'admin-ajax.php' ),
			'nonce'   => wp_create_nonce( 'erinv' ),
			'pages'   => erinv_scan_urls(),
			'privacy' => admin_url( 'options-privacy.php' ),
			'own'     => ERINV_Store::own_hosts(),
			'max'     => 20,
			'wait'    => 30,
			'text'    => array(
				'stop'       => __( 'Stop scan', 'lw-external-request-inventory' ),
				'stopped'    => __( 'Scan stopped. Nothing was saved; the results of the previous scan stay.', 'lw-external-request-inventory' ),
				/* translators: %s: page address. */
				'slow'       => __( 'Not loaded within 30 seconds: %s', 'lw-external-request-inventory' ),
				/* translators: 1: number of pages scanned, 2: date and time. */
				'scannedOk'  => __( 'Pages scanned: %1$d. Last scan: %2$s', 'lw-external-request-inventory' ),
				'reviewed'   => __( 'reviewed', 'lw-external-request-inventory' ),
				'fReviewed'  => __( 'Reviewed', 'lw-external-request-inventory' ),
				'markRev'    => __( 'Mark as reviewed', 'lw-external-request-inventory' ),
				'unmarkRev'  => __( 'Undo review', 'lw-external-request-inventory' ),
				/* translators: %s: host name. */
				'markRevFor' => __( 'Mark %s as reviewed', 'lw-external-request-inventory' ),
				/* translators: %s: host name. */
				'unmarkFor'  => __( 'Undo the review of %s', 'lw-external-request-inventory' ),
				/* translators: %s: host name. */
				'revDone'    => __( '%s is marked as reviewed.', 'lw-external-request-inventory' ),
				/* translators: %s: host name. */
				'revUndone'  => __( 'The review mark of %s was removed.', 'lw-external-request-inventory' ),
				'tileOpen'   => __( 'Not named and not reviewed', 'lw-external-request-inventory' ),
				'showAll'    => __( 'Show all hosts', 'lw-external-request-inventory' ),
				'policyEdit' => __( 'Edit privacy policy', 'lw-external-request-inventory' ),
				/* translators: %s: date. */
				'policyDate' => __( 'Last changed: %s', 'lw-external-request-inventory' ),
				/* translators: %1$s is the column name, %2$s the word for ascending or descending order. */
				'sorted'     => __( 'Sorted by %1$s, %2$s.', 'lw-external-request-inventory' ),
				'asc'        => __( 'ascending', 'lw-external-request-inventory' ),
				'desc'       => __( 'descending', 'lw-external-request-inventory' ),
				'expired'    => __( 'The session has expired. Please reload the page.', 'lw-external-request-inventory' ),
				'paused'     => __( 'Recording paused.', 'lw-external-request-inventory' ),
				'resumed'    => __( 'Recording resumed.', 'lw-external-request-inventory' ),
				'cleared'    => __( 'Server log cleared. A new log has started.', 'lw-external-request-inventory' ),
				'loading'    => __( 'Loading…', 'lw-external-request-inventory' ),
				/* translators: 1: current page number, 2: number of pages, 3: page address. */
				'scanning'   => __( 'Scanning %1$d of %2$d: %3$s', 'lw-external-request-inventory' ),
				/* translators: 1: number of pages scanned, 2: number of pages that failed, 3: date and time. */
				'scanned'    => __( 'Pages scanned: %1$d, failed: %2$d. Last scan: %3$s', 'lw-external-request-inventory' ),
				/* translators: 1: date and time, 2: number of pages. */
				'last'       => __( 'Last scan: %1$s, pages: %2$d.', 'lw-external-request-inventory' ),
				'never'      => __( 'No browser scan yet.', 'lw-external-request-inventory' ),
				'tileHosts'  => __( 'External hosts', 'lw-external-request-inventory' ),
				'tileNo'     => __( 'Not named in the privacy policy', 'lw-external-request-inventory' ),
				'tileNew'    => __( 'New since the previous scan', 'lw-external-request-inventory' ),
				'tileCover'  => __( 'Named in the privacy policy', 'lw-external-request-inventory' ),
				/* translators: %s: date and time. */
				'tileReq'    => __( 'Server requests since %s', 'lw-external-request-inventory' ),
				'onlyB'      => __( 'Browser only', 'lw-external-request-inventory' ),
				'onlyS'      => __( 'Server only', 'lw-external-request-inventory' ),
				'both'       => __( 'Browser and server', 'lw-external-request-inventory' ),
				'sources'    => __( 'Where the hosts were found', 'lw-external-request-inventory' ),
				'all'        => __( 'All', 'lw-external-request-inventory' ),
				'fNo'        => __( 'Not named', 'lw-external-request-inventory' ),
				'fNew'       => __( 'New', 'lw-external-request-inventory' ),
				'noMatch'    => __( 'No host matches the filter.', 'lw-external-request-inventory' ),
				'recOn'      => __( 'Recording', 'lw-external-request-inventory' ),
				'recOff'     => __( 'Paused', 'lw-external-request-inventory' ),
				'pagesLbl'   => __( 'Pages:', 'lw-external-request-inventory' ),
				'notes'      => __( 'Not every page could be scanned:', 'lw-external-request-inventory' ),
				'policyOpen' => __( 'View privacy policy', 'lw-external-request-inventory' ),
				'policySet'  => __( 'Choose a privacy policy page', 'lw-external-request-inventory' ),
				'cols'       => array( __( 'Host', 'lw-external-request-inventory' ), __( 'Where', 'lw-external-request-inventory' ), __( 'First seen', 'lw-external-request-inventory' ), __( 'Privacy policy', 'lw-external-request-inventory' ) ),
				'error'      => __( 'The request failed. Please retry or reload the page.', 'lw-external-request-inventory' ),
				/* translators: %s: page address. */
				'failed'     => __( 'Could not load: %s', 'lw-external-request-inventory' ),
				/* translators: %s: page address. */
				'redirect'   => __( 'Not loaded, the address redirects (redirects are not followed): %s', 'lw-external-request-inventory' ),
				/* translators: %s: address entered by the user. */
				'foreign'    => __( 'Skipped, not on this site: %s', 'lw-external-request-inventory' ),
				'nopolicy'   => __( 'No published privacy policy page is set under Settings > Privacy, so the policy check is skipped.', 'lw-external-request-inventory' ),
				'empty'      => __( 'No external hosts recorded yet.', 'lw-external-request-inventory' ),
				'browser'    => __( 'Browser', 'lw-external-request-inventory' ),
				'server'     => __( 'Server', 'lw-external-request-inventory' ),
				'new'        => __( 'new', 'lw-external-request-inventory' ),
				'yes'        => __( 'named', 'lw-external-request-inventory' ),
				'no'         => __( 'not named', 'lw-external-request-inventory' ),
				'na'         => __( 'no policy page', 'lw-external-request-inventory' ),
				/* translators: %s: date and time. */
				'recordOn'   => __( 'Recording server requests since %s.', 'lw-external-request-inventory' ),
				'recordOff'  => __( 'Recording of server requests is paused.', 'lw-external-request-inventory' ),
				'pause'      => __( 'Pause recording', 'lw-external-request-inventory' ),
				'resume'     => __( 'Resume recording', 'lw-external-request-inventory' ),
				'clearTitle' => __( 'Clear server log', 'lw-external-request-inventory' ),
				'confirmClr' => __( 'Delete the recorded server hosts and start a new log?', 'lw-external-request-inventory' ),
				'clearOk'    => __( 'Clear log', 'lw-external-request-inventory' ),
				'cancel'     => __( 'Cancel', 'lw-external-request-inventory' ),
				'flowB'      => __( 'Visitors\' browsers', 'lw-external-request-inventory' ),
				'flowS'      => __( 'Server (WordPress)', 'lw-external-request-inventory' ),
				/* translators: 1: host name, 2: where it was found, 3: privacy policy state. */
				'flowHost'   => __( '%1$s – %2$s – %3$s. Show in the list.', 'lw-external-request-inventory' ),
				'flowYes'    => __( 'named in the privacy policy', 'lw-external-request-inventory' ),
				'flowNo'     => __( 'not named in the privacy policy', 'lw-external-request-inventory' ),
				'flowNa'     => __( 'privacy policy not checked', 'lw-external-request-inventory' ),
				/* translators: 1: page number, 2: number of pages. */
				'stepOf'     => __( 'Page %1$d of %2$d', 'lw-external-request-inventory' ),
				'stepWait'   => __( 'waiting', 'lw-external-request-inventory' ),
				'stepNow'    => __( 'loading …', 'lw-external-request-inventory' ),
				'stepFail'   => __( 'not scanned', 'lw-external-request-inventory' ),
				'stepNone'   => __( 'no external host', 'lw-external-request-inventory' ),
				'copied'     => __( 'Copied to the clipboard.', 'lw-external-request-inventory' ),
				'copyNone'   => __( 'Every host is named in the privacy policy or marked as reviewed; there is nothing to copy.', 'lw-external-request-inventory' ),
				'copyFail'   => __( 'Copying was not possible. The text is selected below and can be copied with Ctrl+C.', 'lw-external-request-inventory' ),
				/* translators: 1: site name, 2: date. */
				'copyHead'   => __( 'External hosts not named in the privacy policy (%1$s, %2$s)', 'lw-external-request-inventory' ),
				/* translators: %s: resource types. */
				'copyB'      => __( 'Browser: %s', 'lw-external-request-inventory' ),
				/* translators: %s: pages. */
				'copyPages'  => __( 'on %s', 'lw-external-request-inventory' ),
				'today'      => wp_date( get_option( 'date_format' ) ),
				'site'       => get_bloginfo( 'name' ),
				'chNo'       => __( 'not named', 'lw-external-request-inventory' ),
				/* translators: %s: host name. */
				'chJump'     => __( 'Show %s in the list', 'lw-external-request-inventory' ),
				'types'      => array(
					'script'        => __( 'script', 'lw-external-request-inventory' ),
					'style'         => __( 'stylesheet', 'lw-external-request-inventory' ),
					'font'          => __( 'font', 'lw-external-request-inventory' ),
					'image'         => __( 'image', 'lw-external-request-inventory' ),
					'media'         => __( 'audio/video', 'lw-external-request-inventory' ),
					'iframe'        => __( 'iframe', 'lw-external-request-inventory' ),
					'embed'         => __( 'embed', 'lw-external-request-inventory' ),
					'form'          => __( 'form target', 'lw-external-request-inventory' ),
					'preconnect'    => __( 'preconnect', 'lw-external-request-inventory' ),
					'prefetch'      => __( 'prefetch', 'lw-external-request-inventory' ),
					'inline-script' => __( 'named in inline script', 'lw-external-request-inventory' ),
					'inline-style'  => __( 'inline style', 'lw-external-request-inventory' ),
					'css'           => __( 'from a stylesheet', 'lw-external-request-inventory' ),
					'deferred'      => __( 'deferred (data attribute)', 'lw-external-request-inventory' ),
				),
				'contexts'   => array(
					'cron'  => __( 'cron', 'lw-external-request-inventory' ),
					'cli'   => __( 'WP-CLI', 'lw-external-request-inventory' ),
					'ajax'  => __( 'AJAX', 'lw-external-request-inventory' ),
					'rest'  => __( 'REST API', 'lw-external-request-inventory' ),
					'admin' => __( 'admin', 'lw-external-request-inventory' ),
					'front' => __( 'front end', 'lw-external-request-inventory' ),
				),
				'csv'        => array( 'host', 'service', 'browser_types', 'browser_pages', 'server_requests', 'server_last', 'server_sources', 'server_contexts', 'first_seen', 'new', 'privacy_policy', 'reviewed', 'first_seen_utc', 'server_last_utc' ),
				'csvName'    => 'external-requests-' . sanitize_file_name( (string) wp_parse_url( home_url(), PHP_URL_HOST ) ) . '-' . wp_date( 'Y-m-d' ) . '.csv',
			),
		)
	);
}

/** Render the tools screen. */
function erinv_admin_page() {
	if ( ! current_user_can( 'manage_options' ) ) {
		return;
	}
	$page_count = count( erinv_scan_urls() );
	?>
	<div class="wrap erinv-wrap">
		<div class="erinv-head">
			<h1 class="erinv-title"><span class="dashicons dashicons-networking" aria-hidden="true"></span> <?php esc_html_e( 'LW External Request Inventory', 'lw-external-request-inventory' ); ?></h1>
			<button type="button" class="button erinv-head-scan" id="erinv-head-scan"><span class="dashicons dashicons-update" aria-hidden="true"></span><span><?php esc_html_e( 'Scan pages', 'lw-external-request-inventory' ); ?></span></button>
		</div>
		<hr class="wp-header-end">
		<p class="erinv-lead"><?php esc_html_e( 'Which external hosts does this site contact? The list combines two sources and checks each host against the privacy policy page.', 'lw-external-request-inventory' ); ?></p>
		<details class="erinv-how">
			<summary><?php esc_html_e( 'How the inventory works', 'lw-external-request-inventory' ); ?></summary>
			<ul class="erinv-list">
				<li><?php esc_html_e( 'Server: every request WordPress, a plugin or the theme makes through the WordPress HTTP API, with the component that made it. Recorded while the plugin is active and recording is not paused, starting on activation or when the log was last cleared.', 'lw-external-request-inventory' ); ?></li>
				<li><?php esc_html_e( 'Browser: scripts, stylesheets, fonts, images, iframes, forms and preconnects to other hosts in your public pages, loaded without cookies as a first-time visitor sees them before any consent.', 'lw-external-request-inventory' ); ?></li>
			</ul>
			<p><?php esc_html_e( 'Only host names, counts, dates, component names and page paths are stored. No full URLs, query strings or visitor data. The scan loads pages of this site only, does not follow redirects and never requests an external file.', 'lw-external-request-inventory' ); ?></p>
		</details>
		<div id="erinv-stale" class="notice notice-warning inline erinv-stale" hidden><p></p></div>

		<section class="erinv-overview" id="erinv-overview" aria-label="<?php esc_attr_e( 'Overview', 'lw-external-request-inventory' ); ?>" hidden></section>

		<section class="erinv-changes" id="erinv-changes" aria-labelledby="erinv-changes-title" hidden>
			<h2 id="erinv-changes-title" class="erinv-changes-title"></h2>
			<p class="erinv-changes-lead"><?php esc_html_e( 'A plugin, theme or embed added since then may load them. Each host leads to its row in the list.', 'lw-external-request-inventory' ); ?></p>
			<ul class="erinv-changes-list" id="erinv-changes-list"></ul>
		</section>

		<div class="erinv-panels">
			<section class="erinv-card" id="erinv-scan-card" aria-labelledby="erinv-scan-title">
				<h2 id="erinv-scan-title"><span class="dashicons dashicons-search" aria-hidden="true"></span> <?php esc_html_e( 'Browser scan', 'lw-external-request-inventory' ); ?></h2>
				<p>
					<?php
					/* translators: %d: number of pages. */
					echo esc_html( sprintf( _n( 'The scan loads %d page: the home page, the privacy policy and the latest posts and pages.', 'The scan loads %d pages: the home page, the privacy policy and the latest posts and pages.', $page_count, 'lw-external-request-inventory' ), $page_count ) );
					?>
				</p>
				<p>
					<label for="erinv-extra"><?php esc_html_e( 'Further pages of this site, one address per line (optional, up to 20):', 'lw-external-request-inventory' ); ?></label><br>
					<textarea id="erinv-extra" rows="3" class="large-text code" spellcheck="false" autocomplete="off" aria-describedby="erinv-extra-count" placeholder="<?php echo esc_attr( home_url( '/shop/' ) ); ?>"><?php echo esc_textarea( implode( "\n", erinv_further_pages() ) ); ?></textarea>
					<span class="erinv-extra-count erinv-muted" id="erinv-extra-count" aria-live="polite"></span>
				</p>
				<p class="erinv-actions">
					<button type="button" class="button button-primary" id="erinv-scan"><?php esc_html_e( 'Scan pages', 'lw-external-request-inventory' ); ?></button>
					<button type="button" class="button" id="erinv-stop" hidden><span class="dashicons dashicons-no" aria-hidden="true"></span><span><?php esc_html_e( 'Stop scan', 'lw-external-request-inventory' ); ?></span></button>
					<button type="button" class="button" id="erinv-csv" disabled><span class="dashicons dashicons-download" aria-hidden="true"></span><span><?php esc_html_e( 'Export as CSV', 'lw-external-request-inventory' ); ?></span></button>
					<span class="spinner" id="erinv-spinner"></span>
				</p>
				<div class="erinv-progress" id="erinv-progress-wrap" hidden>
					<progress id="erinv-progress" max="1" value="0" aria-labelledby="erinv-status"></progress>
				</div>
				<div id="erinv-status" class="erinv-status" role="status" aria-live="polite"></div>
				<ol class="erinv-steps" id="erinv-steps" tabindex="0" aria-label="<?php esc_attr_e( 'Pages of the last scan', 'lw-external-request-inventory' ); ?>" hidden></ol>
			</section>

			<section class="erinv-card" aria-labelledby="erinv-server-title">
				<h2 id="erinv-server-title"><span class="dashicons dashicons-cloud" aria-hidden="true"></span> <?php esc_html_e( 'Server requests', 'lw-external-request-inventory' ); ?></h2>
				<div id="erinv-recording" class="erinv-recording"></div>
				<p class="erinv-actions">
					<button type="button" class="button" id="erinv-toggle"></button>
					<button type="button" class="button erinv-button-delete" id="erinv-clear"><span class="dashicons dashicons-trash" aria-hidden="true"></span><span><?php esc_html_e( 'Clear server log', 'lw-external-request-inventory' ); ?></span></button>
				</p>
				<p id="erinv-server-status" class="erinv-server-status" role="status" aria-live="polite"></p>
			</section>
		</div>

		<section class="erinv-card erinv-flow-card" id="erinv-flow-card" aria-labelledby="erinv-flow-title" hidden>
			<h2 id="erinv-flow-title"><span class="dashicons dashicons-randomize" aria-hidden="true"></span> <?php esc_html_e( 'Where data flows', 'lw-external-request-inventory' ); ?></h2>
			<p class="erinv-muted"><?php esc_html_e( 'Each line connects a source with an external host. Red: the host is not named in the privacy policy, green: it is named. Selecting a host shows its row in the list.', 'lw-external-request-inventory' ); ?></p>
			<div class="erinv-flow" id="erinv-flow"></div>
			<svg id="erinv-flow-template" class="erinv-flow-lines" aria-hidden="true" focusable="false" hidden></svg>
		</section>

		<section class="erinv-card erinv-hosts" id="erinv-hosts" aria-labelledby="erinv-hosts-title">
			<h2 id="erinv-hosts-title"><span class="dashicons dashicons-admin-site-alt3" aria-hidden="true"></span> <?php esc_html_e( 'External hosts', 'lw-external-request-inventory' ); ?></h2>
			<div id="erinv-summary"></div>
			<div class="erinv-toolbar" id="erinv-toolbar" hidden>
				<div class="erinv-search">
					<label for="erinv-search"><?php esc_html_e( 'Filter hosts', 'lw-external-request-inventory' ); ?></label>
					<span class="erinv-search-field">
						<input type="search" id="erinv-search" class="regular-text" autocomplete="off" spellcheck="false" aria-describedby="erinv-search-key" aria-controls="erinv-results" placeholder="<?php esc_attr_e( 'Host or service', 'lw-external-request-inventory' ); ?>">
						<kbd id="erinv-search-key" title="<?php esc_attr_e( 'Press / to filter', 'lw-external-request-inventory' ); ?>"><span aria-hidden="true">/</span><span class="screen-reader-text"><?php esc_html_e( 'Press / to filter', 'lw-external-request-inventory' ); ?></span></kbd>
					</span>
				</div>
				<div class="erinv-filters" id="erinv-filters" role="group" aria-label="<?php esc_attr_e( 'Show', 'lw-external-request-inventory' ); ?>"></div>
			</div>
			<div class="erinv-table" id="erinv-table" role="region" tabindex="0" aria-labelledby="erinv-hosts-title">
				<table class="widefat striped">
					<caption class="screen-reader-text" id="erinv-caption"><?php esc_html_e( 'External hosts', 'lw-external-request-inventory' ); ?></caption>
					<thead><tr>
						<th scope="col" data-sort="host" aria-sort="none"><button type="button" class="erinv-sort"><?php esc_html_e( 'Host', 'lw-external-request-inventory' ); ?><span class="erinv-sort-icon" aria-hidden="true"></span></button></th>
						<th scope="col"><?php esc_html_e( 'Where', 'lw-external-request-inventory' ); ?></th>
						<th scope="col" data-sort="first" aria-sort="none"><button type="button" class="erinv-sort"><?php esc_html_e( 'First seen', 'lw-external-request-inventory' ); ?><span class="erinv-sort-icon" aria-hidden="true"></span></button></th>
						<th scope="col" data-sort="policy" aria-sort="none"><button type="button" class="erinv-sort"><?php esc_html_e( 'Privacy policy', 'lw-external-request-inventory' ); ?><span class="erinv-sort-icon" aria-hidden="true"></span></button></th>
					</tr></thead>
					<tbody id="erinv-results"></tbody>
				</table>
			</div>
			<div class="erinv-nomatch" id="erinv-nomatch" hidden>
				<p id="erinv-shown" class="erinv-shown" aria-live="polite"></p>
				<button type="button" class="button-link" id="erinv-show-all" hidden><?php esc_html_e( 'Show all hosts', 'lw-external-request-inventory' ); ?></button>
			</div>
			<div class="erinv-copy-box" id="erinv-copy-box" hidden>
				<button type="button" class="button" id="erinv-copy"><span class="dashicons dashicons-clipboard" aria-hidden="true"></span><span><?php esc_html_e( 'Copy hosts not named as text', 'lw-external-request-inventory' ); ?></span></button>
				<span class="erinv-muted"><?php esc_html_e( 'A list with service, resource types, pages and components, as a starting point for the privacy policy.', 'lw-external-request-inventory' ); ?></span>
				<p class="erinv-copy-status" id="erinv-copy-status" role="status" aria-live="polite"></p>
				<textarea class="erinv-copy-area" id="erinv-copy-area" readonly hidden aria-label="<?php esc_attr_e( 'Hosts not named as text', 'lw-external-request-inventory' ); ?>"></textarea>
			</div>
			<div id="erinv-empty" class="erinv-empty" hidden>
				<span class="dashicons dashicons-search" aria-hidden="true"></span>
				<p class="erinv-empty-title"><?php esc_html_e( 'No external hosts recorded yet.', 'lw-external-request-inventory' ); ?></p>
				<p><?php esc_html_e( 'Scan the public pages to list the hosts they load. Server requests appear here as WordPress, plugins and the theme make them, for example update checks after a day.', 'lw-external-request-inventory' ); ?></p>
				<p><button type="button" class="button button-primary" id="erinv-empty-scan"><?php esc_html_e( 'Scan pages', 'lw-external-request-inventory' ); ?></button></p>
			</div>
		</section>
		<p class="erinv-limits"><span class="dashicons dashicons-info-outline" aria-hidden="true"></span> <?php esc_html_e( 'Limits: resources that scripts add after the page has loaded are not visible to the scan; addresses that lazy loaders or consent tools keep in data attributes are listed as "deferred". Requests that bypass the WordPress HTTP API are not recorded. "Named" means the host, its domain or the service name appears in the policy text; it is a prompt for review, not legal advice.', 'lw-external-request-inventory' ); ?></p>
		<noscript><div class="notice notice-error inline"><p><?php esc_html_e( 'This screen needs JavaScript: the scan runs in the browser.', 'lw-external-request-inventory' ); ?></p></div></noscript>
	</div>
	<?php
}

/** Stop unless the user is an administrator. Nonces never substitute for permissions. */
function erinv_require_admin() {
	if ( ! current_user_can( 'manage_options' ) ) {
		wp_send_json_error( array( 'message' => __( 'Administrator permission required.', 'lw-external-request-inventory' ) ), 403 );
	}
}

/** The report for the screen, with a note when the last browser scan is old.
 * @return array
 */
function erinv_report() {
	$report = ERINV_Store::report();
	$days   = (int) $report['scanned_days'];
	/* translators: %d: number of days. */
	$report['stale'] = $days >= 30 ? sprintf( _n( 'The last browser scan is %d day old. Plugins, themes and embeds may have changed since then; scan again to update the list.', 'The last browser scan is %d days old. Plugins, themes and embeds may have changed since then; scan again to update the list.', $days, 'lw-external-request-inventory' ), $days ) : '';
	return $report;
}

/** Return the current report. */
function erinv_ajax_report() {
	erinv_require_admin();
	check_ajax_referer( 'erinv', 'nonce' );
	wp_send_json_success( erinv_report() );
}

/** Store a browser scan and return the report. */
function erinv_ajax_save() {
	erinv_require_admin();
	check_ajax_referer( 'erinv', 'nonce' );
	// JSON with host names, resource types and decoded page paths. After decoding, ERINV_Store sanitizes every
	// value again (sanitize_text_field, sanitize_key) and keeps only valid host names, known types and site paths.
	$raw   = isset( $_POST['hosts'] ) && is_string( $_POST['hosts'] ) ? json_decode( sanitize_textarea_field( wp_unslash( $_POST['hosts'] ) ), true ) : null;
	$pages = isset( $_POST['pages'] ) && is_string( $_POST['pages'] ) ? json_decode( sanitize_textarea_field( wp_unslash( $_POST['pages'] ) ), true ) : null;
	$more  = isset( $_POST['further'] ) && is_string( $_POST['further'] ) ? json_decode( sanitize_textarea_field( wp_unslash( $_POST['further'] ) ), true ) : array();
	if ( ! is_array( $raw ) || ! is_array( $pages ) ) {
		wp_send_json_error( array( 'message' => __( 'Invalid request.', 'lw-external-request-inventory' ) ), 400 );
	}
	$more = is_array( $more ) ? array_slice( ERINV_Store::clean_paths( $more ), 0, 20 ) : array();
	// With plain permalinks every page has the path of the home page, which is scanned anyway.
	$more = array_values( array_diff( $more, array( (string) wp_parse_url( home_url( '/' ), PHP_URL_PATH ) ) ) );
	ERINV_Store::save_scan( ERINV_Store::clean_scan( $raw ), array_slice( ERINV_Store::clean_paths( $pages ), 0, 40 ), $more, min( 40, count( $pages ) ) );
	wp_send_json_success( erinv_report() );
}

/** Pause or resume recording, clear the server log, or mark a host as reviewed. */
function erinv_ajax_action() {
	erinv_require_admin();
	check_ajax_referer( 'erinv', 'nonce' );
	$task = isset( $_POST['task'] ) && is_string( $_POST['task'] ) ? sanitize_key( wp_unslash( $_POST['task'] ) ) : '';
	$host = isset( $_POST['host'] ) && is_string( $_POST['host'] ) ? ERINV_Store::clean_host( sanitize_text_field( wp_unslash( $_POST['host'] ) ) ) : '';
	switch ( $task ) {
		case 'pause':
			ERINV_Store::set_recording( false );
			break;
		case 'resume':
			ERINV_Store::set_recording( true );
			break;
		case 'clear':
			ERINV_Store::clear_server();
			break;
		case 'review':
		case 'unreview':
			if ( '' === $host ) {
				wp_send_json_error( array( 'message' => __( 'Invalid request.', 'lw-external-request-inventory' ) ), 400 );
			}
			ERINV_Store::set_reviewed( $host, 'review' === $task );
			break;
		default:
			wp_send_json_error( array( 'message' => __( 'Invalid request.', 'lw-external-request-inventory' ) ), 400 );
	}
	wp_send_json_success( erinv_report() );
}

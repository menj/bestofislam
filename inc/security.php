<?php
/**
 * Security: remote-publishing lockdown, spam gate on new content, clean-up
 * tools and 410 Gone for removed spam. Ported from another of the seven themes after the
 * October 2026 attack on abrahamic-religions.com. Settings live in the
 * boi_settings option (sec_* keys, all on by default) and appear on the
 * Security tab of Appearance, Theme Options.
 *
 * The XML-RPC switch takes over the unconditional XML-RPC block that
 * inc/login.php carried before 1.78.0; with the default settings the
 * behaviour is the same. Pingback methods and the discovery links stay
 * removed in inc/login.php whatever the switch says.
 *
 * Emergency switch: define( 'BOI_SECURITY_LOCK', false ); in wp-config.php turns
 * the XML-RPC, application password and REST locks off without touching the options.
 *
 * @package BestOfIslam
 */

defined( 'ABSPATH' ) || exit;

require_once __DIR__ . '/security-detector.php';

define( 'BOI_SEC_LOG', 'boi_security_log' );
define( 'BOI_SEC_GONE', 'boi_security_gone' );
define( 'BOI_SEC_LOG_MAX', 200 );
define( 'BOI_SEC_GONE_MAX', 5000 );

/**
 * Whether a Security toggle is on.
 *
 * @param string $key Option key.
 * @return bool
 */
function boi_sec_on( $key ) {
	$locks = array( 'sec_xmlrpc_off', 'sec_app_passwords_off', 'sec_rest_lock' );
	if ( in_array( $key, $locks, true ) && defined( 'BOI_SECURITY_LOCK' ) && ! BOI_SECURITY_LOCK ) {
		return false;
	}
	$options = boi_get_options();
	return ! empty( $options[ $key ] );
}

/**
 * Address of the Security tab.
 *
 * @param array $args Extra query arguments.
 * @return string
 */
function boi_sec_url( $args = array() ) {
	return add_query_arg( array_merge( array( 'page' => 'boi-settings', 'tab' => 'security' ), $args ), admin_url( 'themes.php' ) );
}

/* -------------------------------------------------------------------------
 * 1. Remote-publishing lockdown
 * ---------------------------------------------------------------------- */

/**
 * XML-RPC off: no methods, no pingback header, xmlrpc.php answers 403.
 */
function boi_sec_xmlrpc() {
	if ( ! boi_sec_on( 'sec_xmlrpc_off' ) ) {
		return;
	}
	add_filter( 'xmlrpc_enabled', '__return_false' );
	add_filter( 'xmlrpc_methods', '__return_empty_array', 999 );
	add_filter( 'pings_open', '__return_false', 999 );
	add_filter(
		'wp_headers',
		function ( $headers ) {
			unset( $headers['X-Pingback'], $headers['x-pingback'] );
			return $headers;
		}
	);
	remove_action( 'wp_head', 'rsd_link' );
	if ( defined( 'XMLRPC_REQUEST' ) && XMLRPC_REQUEST ) {
		// Counted, not logged one by one: the October 2026 attack sent over
		// 17,000 requests in twelve days from 701 addresses.
		boi_sec_count( 'xmlrpc' );
		if ( boi_sec_fake_jetpack() ) {
			boi_sec_count( 'fake-jetpack' );
		}
		status_header( 403 );
		header( 'Content-Type: text/plain; charset=utf-8' );
		echo 'XML-RPC is disabled on this site.';
		exit;
	}
}
add_action( 'after_setup_theme', 'boi_sec_xmlrpc', 1 );

/**
 * Lines that deny xmlrpc.php at the web server, for Apache 2.4 and 2.2. The
 * marker name is shared by all seven themes, so switching between
 * them never writes the block twice.
 *
 * @return string[]
 */
function boi_sec_htaccess_lines() {
	return array(
		'<Files xmlrpc.php>',
		'<IfModule mod_authz_core.c>',
		'Require all denied',
		'</IfModule>',
		'<IfModule !mod_authz_core.c>',
		'Order Deny,Allow',
		'Deny from all',
		'</IfModule>',
		'</Files>',
	);
}

/**
 * The .htaccess marker for the direct-access block. It names this theme,
 * since the rules carry this theme's folder.
 */
define( 'BOI_SEC_FILES_MARKER', 'Best of Islam: block direct file access' );

/**
 * A filesystem path relative to the folder that holds .htaccess, as a
 * mod_rewrite pattern prefix ('' at the same folder, 'wp/' below it), or
 * null when the path lies outside that folder.
 *
 * @param string $path Absolute path of a folder.
 * @param string $home Absolute path of the folder that holds .htaccess.
 * @return string|null
 */
function boi_sec_rewrite_prefix( $path, $home ) {
	$path = trailingslashit( wp_normalize_path( $path ) );
	$home = trailingslashit( wp_normalize_path( $home ) );
	if ( 0 !== strpos( $path, $home ) ) {
		return null;
	}
	$rel = (string) substr( $path, strlen( $home ) );
	return '' === $rel ? '' : implode( '/', array_map( 'boi_sec_rewrite_quote', explode( '/', rtrim( $rel, '/' ) ) ) ) . '/';
}

/**
 * One path segment quoted for a mod_rewrite pattern.
 *
 * @param string $segment Folder name.
 * @return string
 */
function boi_sec_rewrite_quote( $segment ) {
	// '\\\\$0' is the PHP string \\$0: a literal backslash, then the match.
	return preg_replace( '/[^A-Za-z0-9_-]/', '\\\\$0', (string) $segment );
}

/**
 * mod_rewrite lines that refuse direct requests for files that never serve
 * a page: PHP files in wp-includes, wp-admin/includes and the themes
 * folder, core files that only reveal the version or run the installer, any
 * path segment that starts with .git or .claude, and this theme's tests, bin and docs
 * folders. Each answers 403.
 *
 * wp-includes/js/tinymce/wp-tinymce.php (the classic editor) and
 * wp-includes/ms-files.php (uploads on old multisite networks) stay open.
 * The admin, admin-ajax.php, wp-cron.php, wp-login.php, the REST API and
 * the editor's scripts and styles are outside these patterns.
 *
 * @param string $home Folder that holds .htaccess; get_home_path() if empty.
 * @return string[] Empty when no rule applies.
 */
function boi_sec_files_htaccess_lines( $home = '' ) {
	if ( '' === $home ) {
		if ( ! function_exists( 'get_home_path' ) ) {
			require_once ABSPATH . 'wp-admin/includes/file.php';
		}
		$home = get_home_path();
	}
	$core   = boi_sec_rewrite_prefix( ABSPATH, $home );
	$themes = boi_sec_rewrite_prefix( get_theme_root(), $home );
	$theme  = boi_sec_rewrite_prefix( BOI_DIR, $home );

	$rules = array( 'RewriteRule (^|/)\.(git|claude) - [F]' );
	if ( null !== $core ) {
		// The two exceptions are exact paths after the prefix; a PHP file
		// with either one appended as path info is still refused.
		$rules[] = 'RewriteRule ^' . $core . 'wp-includes/(?!(js/tinymce/wp-tinymce|ms-files)\.php$).+\.php(/|$) - [F]';
		$rules[] = 'RewriteRule ^' . $core . 'wp-admin/includes/.+\.php(/|$) - [F]';
		// WordPress also reads wp-config.php from the folder above its own.
		$parent = '' === $core ? null : boi_sec_rewrite_prefix( dirname( untrailingslashit( wp_normalize_path( ABSPATH ) ) ), $home );
		if ( null !== $parent ) {
			$rules[] = 'RewriteRule ^' . $parent . 'wp-config\.php(/|$) - [F]';
		}
		$rules[] = 'RewriteRule ^' . $core . '(wp-config\.php|wp-settings\.php|wp-config-sample\.php|wp-admin/install\.php|readme\.html|license\.txt)(/|$) - [F]';
	}
	if ( null !== $themes && '' !== $themes ) {
		$rules[] = 'RewriteRule ^' . $themes . '.+\.php(/|$) - [F]';
	}
	if ( null !== $theme && '' !== $theme ) {
		// The development folders and editor files the .git rule above does
		// not already cover (inc/dev-files.php), for a server where PHP cannot
		// delete them.
		$rules[] = 'RewriteRule ^' . $theme . '(tools|tests|bin|docs|dist|\.vscode|\.idea|\.editorconfig|\.DS_Store)(/|$) - [F]';
	}

	return array_merge( array( '<IfModule mod_rewrite.c>', 'RewriteEngine On' ), $rules, array( '</IfModule>' ) );
}

/**
 * The .htaccess marker for browser caching and compression.
 */
define( 'BOI_PERF_MARKER', 'Best of Islam: caching and compression' );

/**
 * Lines that compress text responses and give static files a long browser
 * cache lifetime (1.166.0, from a PageSpeed report of 2026-12-01 that found
 * neither). Pages, feeds and the REST API stay uncached by the browser and
 * are only compressed. Stylesheets and scripts carry a ?ver= that changes
 * with every release, so a year is safe for them; images and fonts keep
 * their names for life. Each block applies only where its Apache module is
 * loaded.
 *
 * @return string[]
 */
function boi_perf_htaccess_lines() {
	return array(
		'<IfModule mod_deflate.c>',
		'AddOutputFilterByType DEFLATE text/html text/plain text/css text/xml text/javascript application/javascript application/json application/ld+json application/xml application/rss+xml application/atom+xml image/svg+xml',
		'</IfModule>',
		'<IfModule mod_expires.c>',
		'ExpiresActive On',
		'ExpiresByType image/avif "access plus 1 year"',
		'ExpiresByType image/webp "access plus 1 year"',
		'ExpiresByType image/jpeg "access plus 1 year"',
		'ExpiresByType image/png "access plus 1 year"',
		'ExpiresByType image/gif "access plus 1 year"',
		'ExpiresByType image/svg+xml "access plus 1 year"',
		'ExpiresByType image/x-icon "access plus 1 year"',
		'ExpiresByType font/woff2 "access plus 1 year"',
		'ExpiresByType text/css "access plus 1 year"',
		'ExpiresByType text/javascript "access plus 1 year"',
		'ExpiresByType application/javascript "access plus 1 year"',
		'</IfModule>',
		'<IfModule mod_headers.c>',
		'<FilesMatch "\.(avif|webp|jpe?g|png|gif|svg|ico|woff2|css|js)$">',
		'Header set Cache-Control "public, max-age=31536000"',
		'</FilesMatch>',
		'</IfModule>',
	);
}

/**
 * Whether the caching and compression section is wanted. On by default;
 * defining BOI_BROWSER_CACHING false in wp-config.php leaves it out, for a
 * host whose own cache or CDN already sets these headers.
 *
 * @return bool
 */
function boi_perf_htaccess_on() {
	return ! ( defined( 'BOI_BROWSER_CACHING' ) && ! BOI_BROWSER_CACHING );
}

/**
 * Whether the direct-access block is wanted. On by default; defining
 * BOI_BLOCK_DIRECT_FILES false in wp-config.php leaves it out.
 *
 * @return bool
 */
function boi_sec_files_block_on() {
	return ! ( defined( 'BOI_BLOCK_DIRECT_FILES' ) && ! BOI_BLOCK_DIRECT_FILES );
}

/**
 * Path of the site's .htaccess, or '' when the server is not Apache or the
 * file cannot be written.
 *
 * @return string
 */
function boi_sec_htaccess_file() {
	if ( ! function_exists( 'get_home_path' ) ) {
		require_once ABSPATH . 'wp-admin/includes/file.php';
	}
	if ( ! function_exists( 'insert_with_markers' ) ) {
		require_once ABSPATH . 'wp-admin/includes/misc.php';
	}
	global $is_apache;
	if ( empty( $is_apache ) ) {
		return '';
	}
	$file = get_home_path() . '.htaccess';
	if ( file_exists( $file ) ? ! wp_is_writable( $file ) : ! wp_is_writable( dirname( $file ) ) ) {
		return '';
	}
	return $file;
}

/**
 * Keep the server-level block in step with the XML-RPC switch: written while
 * the switch is on, removed when it is off. Runs in the admin, at most once an
 * hour, so a lost or overwritten .htaccess is repaired without any action.
 *
 * @param bool $force Skip the hourly throttle.
 * @return bool Whether both sections are now as wanted.
 */
function boi_sec_sync_htaccess( $force = false ) {
	if ( ! $force && ( ! current_user_can( 'manage_options' ) || wp_doing_ajax() ) ) {
		return false;
	}
	if ( ! $force && get_transient( 'boi_sec_htaccess_checked' ) ) {
		return false;
	}
	set_transient( 'boi_sec_htaccess_checked', 1, HOUR_IN_SECONDS );
	$file = boi_sec_htaccess_file();
	if ( '' === $file ) {
		update_option( 'boi_security_htaccess', 'unavailable', false );
		return false;
	}
	$want    = boi_sec_on( 'sec_xmlrpc_off' );
	$current = function_exists( 'extract_from_markers' ) ? extract_from_markers( $file, 'Block xmlrpc.php' ) : array();
	$ok = true;
	if ( $want && $current !== boi_sec_htaccess_lines() ) {
		$ok = true === insert_with_markers( $file, 'Block xmlrpc.php', boi_sec_htaccess_lines() );
	} elseif ( ! $want && $current ) {
		$ok = true === insert_with_markers( $file, 'Block xmlrpc.php', array() );
	}
	update_option( 'boi_security_htaccess', $ok ? ( $want ? 'written' : 'off' ) : 'unavailable', false );

	$want_files    = boi_sec_files_block_on() ? boi_sec_files_htaccess_lines() : array();
	$current_files = function_exists( 'extract_from_markers' ) ? extract_from_markers( $file, BOI_SEC_FILES_MARKER ) : array();
	$ok_files      = true;
	if ( $current_files !== $want_files ) {
		$ok_files = true === insert_with_markers( $file, BOI_SEC_FILES_MARKER, $want_files );
	}
	update_option( 'boi_security_htaccess_files', $ok_files ? ( $want_files ? 'written' : 'off' ) : 'unavailable', false );

	$want_perf    = boi_perf_htaccess_on() ? boi_perf_htaccess_lines() : array();
	$current_perf = function_exists( 'extract_from_markers' ) ? extract_from_markers( $file, BOI_PERF_MARKER ) : array();
	$ok_perf      = true;
	if ( $current_perf !== $want_perf ) {
		$ok_perf = true === insert_with_markers( $file, BOI_PERF_MARKER, $want_perf );
	}
	update_option( 'boi_htaccess_perf', $ok_perf ? ( $want_perf ? 'written' : 'off' ) : 'unavailable', false );

	return $ok && $ok_files && $ok_perf;
}
add_action( 'admin_init', 'boi_sec_sync_htaccess' );

/**
 * Once per theme version, on whatever request comes first: the owner
 * updates the theme over FTP, which fires no switch hook, and the site may
 * see no admin visit for days. The .htaccess sections are written on the
 * first request after the new files arrive.
 */
function boi_sec_sync_htaccess_once() {
	// The key carries the BOI_BLOCK_DIRECT_FILES and BOI_BROWSER_CACHING
	// choices, so changing either constant takes effect on the next request too.
	$key = BOI_VERSION . ( boi_sec_files_block_on() ? '' : '-files-off' ) . ( boi_perf_htaccess_on() ? '' : '-cache-off' );
	if ( get_option( 'boi_sec_htaccess_version' ) === $key || get_transient( 'boi_sec_htaccess_retry' ) ) {
		return;
	}
	// One request at a time (inc/lock.php); a lock older than a minute is
	// from a request that died. (insert_with_markers() also locks the file
	// itself while it writes.)
	$token = defined( 'BOI_LOCK_READY' ) ? boi_lock_take( 'boi_sec_htaccess_lock', MINUTE_IN_SECONDS ) : '';
	if ( '' === $token ) {
		return;
	}
	// Recorded only once the sections are written, or where no .htaccess
	// applies (not Apache); a failed write is tried again a minute later.
	if ( boi_sec_sync_htaccess( true ) || empty( $GLOBALS['is_apache'] ) ) {
		update_option( 'boi_sec_htaccess_version', $key, true ); // Autoloaded: read on every request.
	} else {
		set_transient( 'boi_sec_htaccess_retry', 1, MINUTE_IN_SECONDS );
	}
	boi_lock_release( 'boi_sec_htaccess_lock', $token );
}
add_action( 'init', 'boi_sec_sync_htaccess_once', 99 );
add_action( 'after_switch_theme', function () { boi_sec_sync_htaccess( true ); } );
add_action( 'update_option_' . BOI_OPTION_KEY, function () { boi_sec_sync_htaccess( true ); } );

/**
 * Take the block out when the theme is switched to one outside the seven
 * themes. Another of the seven themes writes the same block back on its first admin load.
 */
function boi_sec_remove_htaccess() {
	$file = boi_sec_htaccess_file();
	if ( '' !== $file ) {
		insert_with_markers( $file, 'Block xmlrpc.php', array() );
		insert_with_markers( $file, BOI_SEC_FILES_MARKER, array() );
		insert_with_markers( $file, BOI_PERF_MARKER, array() );
	}
	delete_transient( 'boi_sec_htaccess_checked' );
}
add_action( 'switch_theme', 'boi_sec_remove_htaccess' );

/**
 * The user list is not for visitors (1.100.9). A visitor who is not logged
 * in gets no /wp/v2/users routes (the REST API answers rest_no_route, 404)
 * and a 404 for ?author=N, where WordPress would redirect to the author's
 * address and so name the account. Logged-in editors keep both, so the
 * block editor's author panel works.
 *
 * @param array $endpoints REST routes.
 * @return array
 */
function boi_sec_hide_user_routes( $endpoints ) {
	if ( is_user_logged_in() ) {
		return $endpoints;
	}
	foreach ( array_keys( (array) $endpoints ) as $route ) {
		if ( preg_match( '#^/wp/v2/users(/|$)#', (string) $route ) ) {
			unset( $endpoints[ $route ] );
		}
	}
	return $endpoints;
}
add_filter( 'rest_endpoints', 'boi_sec_hide_user_routes', 99 );

/**
 * ?author=N for a visitor who is not logged in: a 404.
 *
 * @param array $query_vars Parsed query variables.
 * @return array
 */
function boi_sec_block_author_query( $query_vars ) {
	// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only check of the raw query.
	if ( is_admin() || ! isset( $_GET['author'] ) || is_user_logged_in() ) {
		return $query_vars;
	}
	unset( $query_vars['author'], $query_vars['author_name'] );
	$query_vars['error'] = '404';
	return $query_vars;
}
add_filter( 'request', 'boi_sec_block_author_query', 99 );

/**
 * Application passwords off.
 *
 * @param bool $available Core value.
 * @return bool
 */
function boi_sec_app_passwords( $available ) {
	return boi_sec_on( 'sec_app_passwords_off' ) ? false : $available;
}
add_filter( 'wp_is_application_passwords_available', 'boi_sec_app_passwords', 99 );

/**
 * Whether this REST request comes from a logged-in browser session with a
 * valid wp_rest nonce. Core sets $wp_rest_auth_cookie when the logged-in cookie
 * validates, and rest_cookie_check_errors() has already logged the user out
 * if the cookie came without a valid nonce.
 *
 * @param WP_REST_Request $request Request.
 * @return bool
 */
function boi_sec_cookie_session( $request ) {
	if ( true !== ( isset( $GLOBALS['wp_rest_auth_cookie'] ) ? $GLOBALS['wp_rest_auth_cookie'] : null ) ) {
		return false;
	}
	if ( ! empty( $GLOBALS['wp_rest_application_password_uuid'] ) ) {
		return false;
	}
	$nonce = $request->get_header( 'X-WP-Nonce' );
	if ( ! $nonce && isset( $_REQUEST['_wpnonce'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- the nonce is checked here.
		$nonce = sanitize_text_field( wp_unslash( $_REQUEST['_wpnonce'] ) ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended
	}
	return $nonce && false !== wp_verify_nonce( $nonce, 'wp_rest' );
}

/**
 * REST lock: a request that writes (POST, PUT, PATCH, DELETE) as a logged-in
 * user must come from a cookie session with a valid nonce. Basic auth,
 * application passwords and any other header-based login are refused for
 * writes in every namespace. Reads and anonymous requests are unchanged, so
 * public GET output, contact forms and comment forms behave as before. The
 * block editor, Rank Math and the media modal send X-WP-Nonce with cookies
 * and pass.
 *
 * @param mixed           $result  Earlier result.
 * @param WP_REST_Server  $server  Server.
 * @param WP_REST_Request $request Request.
 * @return mixed
 */
function boi_sec_rest_guard( $result, $server, $request ) {
	if ( null !== $result || ! boi_sec_on( 'sec_rest_lock' ) || ! ( defined( 'REST_REQUEST' ) && REST_REQUEST ) ) {
		return $result;
	}
	if ( in_array( strtoupper( $request->get_method() ), array( 'GET', 'HEAD', 'OPTIONS' ), true ) ) {
		return $result;
	}
	$route = (string) $request->get_route();
	/**
	 * Route prefixes that may write with non-cookie authentication, for
	 * example '/jetpack/'. Empty by default.
	 */
	foreach ( (array) apply_filters( 'boi_sec_rest_allow', array() ) as $prefix ) {
		if ( $prefix && 0 === strpos( $route, $prefix ) ) {
			return $result;
		}
	}
	$core = (bool) preg_match( '#^/(wp/v2|batch/v1)(/|$)#', $route ) && 0 !== strpos( $route, '/wp/v2/comments' );
	if ( ! is_user_logged_in() && ! $core ) {
		return $result;
	}
	if ( ! is_user_logged_in() ) {
		// Core refuses anonymous writes to these routes itself; nothing to add.
		return $result;
	}
	if ( boi_sec_cookie_session( $request ) ) {
		return $result;
	}
	boi_sec_log(
		array(
			'event' => 'rest-blocked',
			'title' => $request->get_method() . ' ' . $route,
		)
	);
	return new WP_Error( 'boi_rest_locked', __( 'Changes through the REST API need a logged-in browser session on this site.', 'bestofislam' ), array( 'status' => 403 ) );
}
add_filter( 'rest_pre_dispatch', 'boi_sec_rest_guard', 5, 3 );

/* -------------------------------------------------------------------------
 * 1b. Signals from the October 2026 attack
 *
 * The access logs showed the pattern: password guessing through xmlrpc.php
 * from 15 October, sent with forged "Jetpack by WordPress.com" user agents;
 * the first correct password on 20 October; from 22 October a post every 18
 * to 20 minutes, each one a login, a read of the site and a wp.newPost call,
 * every request from a different address. The login page itself was never
 * reached. These checks answer each step.
 * ---------------------------------------------------------------------- */

define( 'BOI_SEC_COUNTS', 'boi_security_counts' );
define( 'BOI_SEC_FAILED', 'boi_security_failed' );

/**
 * Add one to today's counter for an event. One small row per key and day,
 * incremented in a single query, so a flood of blocked requests never
 * rewrites the whole counts option. boi_sec_counts() folds past rows.
 *
 * @param string $key Event key.
 */
function boi_sec_count( $key ) {
	global $wpdb;
	$name = 'boi_security_tally_' . sanitize_key( $key ) . '_' . gmdate( 'Ymd' );
	$wpdb->query( $wpdb->prepare( "INSERT INTO {$wpdb->options} (option_name, option_value, autoload) VALUES (%s, '1', 'off') ON DUPLICATE KEY UPDATE option_value = option_value + 1", $name ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
}

/**
 * Counts for display: BOI_SEC_COUNTS plus the tally rows. Rows from past days
 * are added to BOI_SEC_COUNTS and deleted; today's row stays in place.
 *
 * @return array date => array key => count, newest first.
 */
function boi_sec_counts() {
	global $wpdb;
	$counts = get_option( BOI_SEC_COUNTS, array() );
	$counts = is_array( $counts ) ? $counts : array();
	$rows   = $wpdb->get_results( "SELECT option_name, option_value FROM {$wpdb->options} WHERE option_name LIKE 'boi\\_security\\_tally\\_%'" ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
	$today  = gmdate( 'Ymd' );
	$live   = array();
	$done   = array();
	foreach ( (array) $rows as $row ) {
		if ( ! preg_match( '/^boi_security_tally_([a-z0-9_-]+)_(\d{8})$/', $row->option_name, $m ) ) {
			continue;
		}
		if ( $m[2] === $today ) {
			$live[ $m[1] ] = (int) $row->option_value;
			continue;
		}
		$day                     = substr( $m[2], 0, 4 ) . '-' . substr( $m[2], 4, 2 ) . '-' . substr( $m[2], 6, 2 );
		$counts[ $day ][ $m[1] ] = ( isset( $counts[ $day ][ $m[1] ] ) ? (int) $counts[ $day ][ $m[1] ] : 0 ) + (int) $row->option_value;
		$done[ $row->option_name ] = (int) $row->option_value;
	}
	krsort( $counts );
	// 29 past days are stored; with today that makes 30.
	$counts = array_slice( $counts, 0, 29, true );
	if ( $done ) {
		update_option( BOI_SEC_COUNTS, $counts, false );
		// Subtract what was read rather than delete the row, so an increment
		// that lands between the read and here is kept for the next fold.
		foreach ( $done as $name => $value ) {
			$wpdb->query( $wpdb->prepare( "UPDATE {$wpdb->options} SET option_value = option_value - %d WHERE option_name = %s", $value, $name ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
			$wpdb->query( $wpdb->prepare( "DELETE FROM {$wpdb->options} WHERE option_name = %s AND option_value <= 0", $name ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
			wp_cache_delete( $name, 'options' );
		}
	}
	$day = gmdate( 'Y-m-d' );
	foreach ( $live as $key => $n ) {
		$counts[ $day ][ $key ] = ( isset( $counts[ $day ][ $key ] ) ? (int) $counts[ $day ][ $key ] : 0 ) + $n;
	}
	krsort( $counts );
	return array_slice( $counts, 0, 30, true );
}

/**
 * Whether the request claims to come from Jetpack or WordPress.com while the
 * Jetpack plugin is not active. Real Jetpack traffic only reaches sites that
 * run Jetpack, so on this site the claim is forged.
 *
 * @return bool
 */
function boi_sec_fake_jetpack() {
	$agent = isset( $_SERVER['HTTP_USER_AGENT'] ) ? sanitize_text_field( wp_unslash( $_SERVER['HTTP_USER_AGENT'] ) ) : '';
	if ( ! preg_match( '/jetpack|wordpress\.com/i', $agent ) ) {
		return false;
	}
	return ! class_exists( 'Jetpack' ) && ! defined( 'JETPACK__VERSION' );
}

/**
 * Whether this request is a remote, non-browser call: XML-RPC, or REST with
 * an application password or other header login.
 *
 * @return bool
 */
function boi_sec_is_remote() {
	if ( defined( 'XMLRPC_REQUEST' ) && XMLRPC_REQUEST ) {
		return true;
	}
	if ( defined( 'REST_REQUEST' ) && REST_REQUEST && is_user_logged_in() ) {
		return true !== ( isset( $GLOBALS['wp_rest_auth_cookie'] ) ? $GLOBALS['wp_rest_auth_cookie'] : null );
	}
	return false;
}

/**
 * Password logins through XML-RPC are refused even when XML-RPC is switched
 * back on (for Jetpack, say). Jetpack signs its own requests and needs no
 * password, so it keeps working.
 *
 * @param WP_User|WP_Error|null $user Result so far.
 * @return WP_User|WP_Error|null
 */
function boi_sec_refuse_remote_password( $user ) {
	if ( ! ( defined( 'XMLRPC_REQUEST' ) && XMLRPC_REQUEST ) || ! boi_sec_on( 'sec_xmlrpc_off' ) && ! boi_sec_on( 'sec_rest_lock' ) ) {
		return $user;
	}
	if ( $user instanceof WP_User ) {
		boi_sec_count( 'remote-password' );
		boi_sec_log(
			array(
				'event' => 'remote-password-refused',
				'title' => $user->user_login . ': ' . __( 'the correct password was sent through XML-RPC. Change it now.', 'bestofislam' ),
				'user'  => $user->ID,
			)
		);
	}
	return new WP_Error( 'boi_remote_password', __( 'Password logins through XML-RPC are not accepted on this site.', 'bestofislam' ) );
}
add_filter( 'authenticate', 'boi_sec_refuse_remote_password', 100 );

/**
 * Count failed logins per account name over a rolling day. The attack came
 * from a different address every time, so counting by address shows nothing;
 * counting by account name shows which account is under attack.
 *
 * @param string $login Account name or email tried.
 */
function boi_sec_failed_login( $login ) {
	boi_sec_count( 'failed-login' );
	$login  = sanitize_user( (string) $login, true );
	$failed = get_option( BOI_SEC_FAILED, array() );
	$failed = is_array( $failed ) ? $failed : array();
	$now    = time();
	foreach ( $failed as $name => $row ) {
		if ( $now - (int) $row['last'] > DAY_IN_SECONDS ) {
			unset( $failed[ $name ] );
		}
	}
	if ( '' === $login ) {
		$login = '(empty)';
	}
	if ( ! isset( $failed[ $login ] ) && count( $failed ) >= 50 ) {
		return;
	}
	$row = isset( $failed[ $login ] ) && $now - (int) $failed[ $login ]['first'] <= DAY_IN_SECONDS ? $failed[ $login ] : array( 'n' => 0, 'first' => $now, 'last' => $now, 'ips' => array() );
	$row['n']++;
	$row['last'] = $now;
	$ip          = boi_sec_ip();
	if ( $ip && ! in_array( $ip, $row['ips'], true ) && count( $row['ips'] ) < 1000 ) {
		$row['ips'][] = $ip;
	}
	$failed[ $login ] = $row;
	update_option( BOI_SEC_FAILED, $failed, false );
}
add_action( 'wp_login_failed', 'boi_sec_failed_login' );

/**
 * Failed-login rows from the last 24 hours, for the notice and the report.
 * A row whose count started more than a day ago is left out too, since its
 * count covers more than the window.
 *
 * @return array
 */
function boi_sec_failed_recent() {
	$failed = get_option( BOI_SEC_FAILED, array() );
	$now    = time();
	$out    = array();
	foreach ( is_array( $failed ) ? $failed : array() as $name => $row ) {
		if ( is_array( $row ) && isset( $row['last'], $row['first'] ) && $now - (int) $row['last'] <= DAY_IN_SECONDS && $now - (int) $row['first'] <= DAY_IN_SECONDS ) {
			$out[ $name ] = $row;
		}
	}
	return $out;
}

/**
 * Admin notice when an existing account is being guessed at: ten or more
 * failures in a day, or a correct password refused on the remote route.
 */
function boi_sec_attack_notice() {
	if ( ! current_user_can( 'manage_options' ) ) {
		return;
	}
	$failed = boi_sec_failed_recent();
	$hit    = array();
	foreach ( $failed as $name => $row ) {
		if ( (int) $row['n'] >= 10 && ( username_exists( $name ) || email_exists( $name ) ) ) {
			$hit[] = sprintf( '%s (%d, %d)', $name, (int) $row['n'], count( (array) $row['ips'] ) );
		}
	}
	$counts = boi_sec_counts();
	$today  = isset( $counts[ gmdate( 'Y-m-d' ) ]['remote-password'] ) ? (int) $counts[ gmdate( 'Y-m-d' ) ]['remote-password'] : 0;
	if ( ! $hit && ! $today ) {
		return;
	}
	$url = boi_sec_url();
	echo '<div class="notice notice-error is-dismissible"><p><strong>' . esc_html__( 'Security:', 'bestofislam' ) . '</strong> ';
	if ( $today ) {
		esc_html_e( 'Someone sent a correct password through XML-RPC today. The login was refused, but the password is known: change it now.', 'bestofislam' );
		echo ' ';
	}
	if ( $hit ) {
		/* translators: %s: account names with failure and address counts. */
		echo esc_html( sprintf( __( 'Passwords are being guessed for these accounts in the last day (failures, addresses): %s.', 'bestofislam' ), implode( ', ', $hit ) ) ) . ' ';
	}
	echo '<a href="' . esc_url( $url ) . '">' . esc_html__( 'Open the Security tab', 'bestofislam' ) . '</a></p></div>';
}
add_action( 'admin_notices', 'boi_sec_attack_notice' );

/* -------------------------------------------------------------------------
 * 2. Spam gate
 * ---------------------------------------------------------------------- */

/**
 * How this request reached WordPress.
 *
 * @return string
 */
function boi_sec_request_type() {
	if ( defined( 'XMLRPC_REQUEST' ) && XMLRPC_REQUEST ) {
		return 'XML-RPC';
	}
	if ( defined( 'REST_REQUEST' ) && REST_REQUEST ) {
		return ! empty( $GLOBALS['wp_rest_application_password_uuid'] ) ? 'REST (application password)' : 'REST';
	}
	if ( defined( 'WP_CLI' ) && WP_CLI ) {
		return 'WP-CLI';
	}
	if ( wp_doing_cron() ) {
		return 'cron';
	}
	if ( wp_doing_ajax() ) {
		return 'admin AJAX';
	}
	return is_admin() ? 'admin' : 'front end';
}

/**
 * Visitor IP address, as the web server saw it.
 *
 * @return string
 */
function boi_sec_ip() {
	$ip = isset( $_SERVER['REMOTE_ADDR'] ) ? sanitize_text_field( wp_unslash( $_SERVER['REMOTE_ADDR'] ) ) : '';
	return filter_var( $ip, FILTER_VALIDATE_IP ) ? $ip : '';
}

/**
 * Add a line to the capped log.
 *
 * @param array $entry Fields: event, title, post_id, reasons.
 */
function boi_sec_log( $entry ) {
	$log   = get_option( BOI_SEC_LOG, array() );
	$log   = is_array( $log ) ? $log : array();
	$log[] = array_merge(
		array(
			'time'    => time(),
			'event'   => '',
			'title'   => '',
			'post_id' => 0,
			'reasons' => array(),
			'user'    => get_current_user_id(),
			'type'    => boi_sec_request_type(),
			'ip'      => boi_sec_ip(),
		),
		$entry
	);
	update_option( BOI_SEC_LOG, array_slice( $log, -BOI_SEC_LOG_MAX ), false );
}

/**
 * Slugs of everything the theme seeds: the articles in content/ (and their
 * earlier slugs), the seeded pages, the Glossary page and every Glossary
 * entry in inc/glossary-data/.
 *
 * @return array Slug => true.
 */
function boi_sec_seed_slugs() {
	static $index = null;
	if ( null !== $index ) {
		return $index;
	}
	$index = array( 'glossary' => true );
	if ( function_exists( 'boi_seed_listicles' ) ) {
		foreach ( boi_seed_listicles() as $item ) {
			$index[ $item['slug'] ] = true;
		}
	}
	if ( function_exists( 'boi_seed_renames' ) ) {
		foreach ( boi_seed_renames() as $old => $new ) {
			$index[ $old ] = true;
		}
	}
	if ( function_exists( 'boi_seed_pages' ) ) {
		foreach ( boi_seed_pages() as $page ) {
			$index[ isset( $page['slug'] ) ? $page['slug'] : sanitize_title( $page['title'] ) ] = true;
		}
	}
	if ( function_exists( 'boi_glossary_terms' ) ) {
		foreach ( boi_glossary_terms() as $term ) {
			$index[ $term['slug'] ] = true;
		}
	}
	return $index;
}

/**
 * Whether a post is content the theme seeded: a Glossary entry (it carries
 * the _boi_term_type meta the Glossary sync writes) or a post or page  carrying
 * the _boi_seeded marker that boi_insert_post() and boi_update_post() write,
 * or any post while the theme's own seeding run is saving. A title or slug
 * alone never counts: a deleted seeded slug is free for anyone to take.
 *
 * @param int    $post_id Post ID, 0 for a new post.
 * @param string $title   Title (unused, kept for the reference signature).
 * @param string $slug    Slug.
 * @return bool
 */
function boi_sec_is_seeded( $post_id, $title = '', $slug = '' ) {
	if ( ! empty( $GLOBALS['boi_seeding'] ) ) {
		return true;
	}
	if ( ! $post_id ) {
		return false;
	}
	return '' !== (string) get_post_meta( $post_id, '_boi_seeded', true ) || '' !== (string) get_post_meta( $post_id, '_boi_term_type', true );
}

/**
 * Once, for sites seeded before 1.87.1: give the _boi_seeded marker to the
 * existing posts and pages on a seeded slug that do not read as spam and were
 * never held by the gate. From then on only the seeding helpers add it.
 */
function boi_sec_backfill_seed_marker() {
	if ( get_option( 'boi_security_seed_marked' ) || ! current_user_can( 'manage_options' ) ) {
		return;
	}
	$slugs = array_map( 'strval', array_keys( boi_sec_seed_slugs() ) );
	if ( count( $slugs ) < 2 ) {
		return; // Seed list not readable yet; try again later.
	}
	$posts = get_posts(
		array(
			'post_type'        => boi_sec_types(),
			'post_status'      => array( 'publish', 'pending', 'draft', 'future', 'private' ),
			'post_name__in'    => $slugs,
			'posts_per_page'   => -1,
			'suppress_filters' => true,
		)
	);
	foreach ( $posts as $post ) {
		if ( get_post_meta( $post->ID, '_boi_spam_held', true ) ) {
			continue;
		}
		$verdict = boi_spam_score( $post->post_title, $post->post_name, $post->post_content );
		if ( ! $verdict['spam'] ) {
			update_post_meta( $post->ID, '_boi_seeded', 1 );
		}
	}
	update_option( 'boi_security_seed_marked', 1, false );
}
add_action( 'admin_init', 'boi_sec_backfill_seed_marker' );

/**
 * Post types the gate and the scan look at. The theme registers no post types
 * of its own (the Glossary entries are pages, exempt as seeded), so only posts
 * and pages, the two public types spam can use. Menus (wp_navigation),
 * attachments, templates and blocks are never touched.
 *
 * @return string[]
 */
function boi_sec_types() {
	return array( 'post', 'page' );
}

/**
 * Hold suspected spam: any post going public whose title, slug or content
 * scores as gambling spam is saved as Pending instead.
 *
 * @param array $data    Sanitised post data.
 * @param array $postarr Raw post data.
 * @return array
 */
function boi_sec_gate( $data, $postarr ) {
	if ( ! boi_sec_on( 'sec_spam_gate' ) || ! in_array( $data['post_type'], boi_sec_types(), true ) ) {
		return $data;
	}
	// Private posts are visible to no visitor, so they are flagged, not held.
	$public = in_array( $data['post_status'], array( 'publish', 'future' ), true );
	$id     = isset( $postarr['ID'] ) ? (int) $postarr['ID'] : 0;
	$title  = wp_unslash( $data['post_title'] );
	$slug   = $data['post_name'];
	if ( boi_sec_is_seeded( $id, $title, $slug ) ) {
		return $data;
	}
	$verdict = boi_spam_score( $title, $slug, wp_unslash( $data['post_content'] ) );
	if ( ! $verdict['spam'] && $public && ( boi_sec_is_remote() || ( defined( 'WP_CLI' ) && WP_CLI ) ) ) {
		// The spam arrived through wp.newPost: anything published from
		// outside the editor waits for review, whatever it says.
		$verdict = array( 'spam' => true, 'reasons' => array( __( 'published from outside the editor', 'bestofislam' ) . ' (' . boi_sec_request_type() . ')' ) );
	}
	if ( ! $verdict['spam'] ) {
		return $data;
	}
	if ( $public ) {
		$data['post_status'] = 'pending';
	}
	$GLOBALS['boi_sec_held'] = array(
		'event'   => $public ? 'held' : ( 'private' === $data['post_status'] ? 'flagged-private' : 'flagged-draft' ),
		'title'   => $title,
		'reasons' => $verdict['reasons'],
	);
	return $data;
}
add_filter( 'wp_insert_post_data', 'boi_sec_gate', 99, 2 );

/**
 * Log what the gate held, now that the post has an ID.
 *
 * @param int $post_id Post ID.
 */
function boi_sec_gate_log( $post_id ) {
	if ( empty( $GLOBALS['boi_sec_held'] ) ) {
		return;
	}
	$entry                   = $GLOBALS['boi_sec_held'];
	$GLOBALS['boi_sec_held'] = null;
	$entry['post_id']        = (int) $post_id;
	update_post_meta( $post_id, '_boi_spam_held', time() );
	boi_sec_log( $entry );
}
add_action( 'wp_insert_post', 'boi_sec_gate_log', 1 );

/**
 * Keep held posts away from search engines while they wait: Rank Math and the
 * core sitemap only list published items, and a held post is never published,
 * so Instant Indexing has nothing to submit.
 */

/* -------------------------------------------------------------------------
 * 3. 410 Gone for removed spam
 * ---------------------------------------------------------------------- */

/**
 * Path of a URL, without slashes at either end.
 *
 * @param string $url URL.
 * @return string
 */
function boi_sec_path( $url ) {
	$path = (string) wp_parse_url( $url, PHP_URL_PATH );
	return trim( strtolower( rawurldecode( $path ) ), '/' );
}

/**
 * Remember the address of a post moved to the trash as spam.
 *
 * @param WP_Post $post Post.
 */
function boi_sec_remember_gone( $post ) {
	$gone = get_option( BOI_SEC_GONE, array() );
	$gone = is_array( $gone ) ? $gone : array();
	foreach ( array( get_permalink( $post ), home_url( '/?p=' . $post->ID ) ) as $url ) {
		$path = boi_sec_path( $url );
		if ( '' !== $path ) {
			$gone[ $path ] = (int) $post->ID;
		}
	}
	$gone[ 'p=' . (int) $post->ID ] = (int) $post->ID;
	if ( $post->post_name ) {
		$gone[ strtolower( rawurldecode( $post->post_name ) ) ] = (int) $post->ID;
	}
	update_option( BOI_SEC_GONE, array_slice( $gone, -BOI_SEC_GONE_MAX, null, true ), false );
}

/**
 * Answer 410 Gone, in place of 404, on the address of removed spam. A post
 * restored from the trash and published again is served as normal, since the
 * request is then no longer a 404.
 */
function boi_sec_send_gone() {
	if ( ! is_404() || ! boi_sec_on( 'sec_gone' ) ) {
		return;
	}
	$gone = get_option( BOI_SEC_GONE, array() );
	if ( ! $gone || ! is_array( $gone ) ) {
		return;
	}
	$uri  = isset( $_SERVER['REQUEST_URI'] ) ? esc_url_raw( wp_unslash( $_SERVER['REQUEST_URI'] ) ) : '';
	$path = boi_sec_path( $uri );
	$last = basename( $path );
	$qp   = isset( $_GET['p'] ) ? absint( $_GET['p'] ) : 0; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
	if ( ( $qp && '' === $path && isset( $gone[ 'p=' . $qp ] ) ) || isset( $gone[ $path ] ) || ( '' !== $last && isset( $gone[ $last ] ) && false === strpos( $path, '/' ) ) ) {
		status_header( 410 );
		nocache_headers();
		header( 'X-Robots-Tag: noindex', true );
	}
}
add_action( 'template_redirect', 'boi_sec_send_gone', 0 );

/* -------------------------------------------------------------------------
 * 4. Login record for the report
 * ---------------------------------------------------------------------- */

/**
 * Last login time and IP, kept from this version on.
 *
 * @param string  $login Login name.
 * @param WP_User $user  User.
 */
function boi_sec_record_login( $login, $user ) {
	update_user_meta( $user->ID, '_boi_last_login', array( 'time' => time(), 'ip' => boi_sec_ip() ) );
}
add_action( 'wp_login', 'boi_sec_record_login', 10, 2 );

/* -------------------------------------------------------------------------
 * 5. Admin actions
 * ---------------------------------------------------------------------- */

/**
 * Stop unless the user may manage options and the nonce is valid.
 *
 * @param string $action Nonce action.
 */
function boi_sec_check( $action ) {
	if ( ! current_user_can( 'manage_options' ) ) {
		wp_die( esc_html__( 'You do not have permission to do that.', 'bestofislam' ), 403 );
	}
	check_admin_referer( $action );
}

/**
 * Back to the Security tab with a notice.
 *
 * @param string $notice Notice code.
 * @param int    $count  Count.
 */
function boi_sec_back( $notice, $count = 0 ) {
	wp_safe_redirect( boi_sec_url( array( 'boi-sec' => $notice, 'boi-count' => (int) $count ) ) );
	exit;
}

/**
 * Revoke every application password of every user.
 */
function boi_sec_handle_revoke() {
	boi_sec_check( 'boi_sec_revoke' );
	$count = 0;
	if ( class_exists( 'WP_Application_Passwords' ) ) {
		foreach ( get_users( array( 'fields' => 'ID' ) ) as $user_id ) {
			$deleted = WP_Application_Passwords::delete_all_application_passwords( (int) $user_id );
			if ( ! is_wp_error( $deleted ) ) {
				$count += (int) $deleted;
			}
		}
	}
	boi_sec_log( array( 'event' => 'app-passwords-revoked', 'title' => (string) $count ) );
	boi_sec_back( 'revoked', $count );
}
add_action( 'admin_post_boi_sec_revoke', 'boi_sec_handle_revoke' );

/**
 * End every login session of every user, this one included.
 */
function boi_sec_handle_logout() {
	boi_sec_check( 'boi_sec_logout' );
	boi_sec_log( array( 'event' => 'sessions-ended', 'title' => '' ) );
	foreach ( get_users( array( 'fields' => 'ID' ) ) as $user_id ) {
		WP_Session_Tokens::get_instance( (int) $user_id )->destroy_all();
	}
	wp_clear_auth_cookie();
	wp_safe_redirect( wp_login_url( boi_sec_url() ) );
	exit;
}
add_action( 'admin_post_boi_sec_logout', 'boi_sec_handle_logout' );

/**
 * Category slugs the theme seeds, from `categories` in inc/data/seed.json,
 * so the spam clean-up never offers them. The default category is protected
 * separately.
 *
 * @return string[]
 */
function boi_sec_seeded_terms() {
	return function_exists( 'boi_seed_categories' ) ? array_map( 'strval', array_keys( boi_seed_categories() ) ) : array();
}

/**
 * Categories spam created: a spam-scoring name or one of the names seen in the
 * incident, never a seeded or default category, and only when nothing but
 * trashed posts uses it.
 *
 * @return WP_Term[]
 */
function boi_sec_spam_categories() {
	$known   = array( 'casino', 'casinos', 'review', 'reviews', 'betting', 'gambling', 'bonus', 'slots', 'sportsbook', 'kasyno', 'kazino' );
	$seeded  = boi_sec_seeded_terms();
	$default = (int) get_option( 'default_category' );
	$out     = array();
	foreach ( get_terms( array( 'taxonomy' => 'category', 'hide_empty' => false ) ) as $term ) {
		if ( (int) $term->term_id === $default || in_array( $term->slug, $seeded, true ) || 'uncategorized' === $term->slug ) {
			continue;
		}
		$verdict = boi_spam_score( $term->name, $term->slug, '' );
		if ( ! in_array( $term->slug, $known, true ) && ! $verdict['spam'] ) {
			continue;
		}
		$used = get_posts(
			array(
				'post_type'      => 'any',
				'post_status'    => array( 'publish', 'pending', 'draft', 'future', 'private' ),
				'category'       => $term->term_id,
				'posts_per_page' => 1,
				'fields'         => 'ids',
				'no_found_rows'  => true,
			)
		);
		$term->boi_in_use = ! empty( $used );
		$out[]            = $term;
	}
	return $out;
}

/**
 * Delete spam categories that are empty.
 */
function boi_sec_handle_delete_categories() {
	boi_sec_check( 'boi_sec_categories' );
	$count = 0;
	foreach ( boi_sec_spam_categories() as $term ) {
		if ( ! $term->boi_in_use && ! is_wp_error( wp_delete_term( $term->term_id, 'category' ) ) ) {
			++$count;
		}
	}
	boi_sec_log( array( 'event' => 'categories-deleted', 'title' => (string) $count ) );
	boi_sec_back( 'categories', $count );
}
add_action( 'admin_post_boi_sec_categories', 'boi_sec_handle_delete_categories' );

/**
 * Clear the gate log.
 */
function boi_sec_handle_clear_log() {
	boi_sec_check( 'boi_sec_clear_log' );
	delete_option( BOI_SEC_LOG );
	boi_sec_back( 'log-cleared' );
}
add_action( 'admin_post_boi_sec_clear_log', 'boi_sec_handle_clear_log' );

/**
 * AJAX: one batch of the scan.
 */
function boi_sec_ajax_scan() {
	check_ajax_referer( 'boi_sec_ajax', 'nonce' );
	if ( ! current_user_can( 'manage_options' ) ) {
		wp_send_json_error( array( 'message' => __( 'You do not have permission to do that.', 'bestofislam' ) ), 403 );
	}
	$offset = isset( $_POST['offset'] ) ? absint( $_POST['offset'] ) : 0;
	$batch  = 100;
	$query  = new WP_Query(
		array(
			'post_type'              => boi_sec_types(),
			'post_status'            => array( 'publish', 'pending', 'draft', 'future', 'private' ),
			'posts_per_page'         => $batch,
			'offset'                 => $offset,
			'orderby'                => 'ID',
			'order'                  => 'DESC',
			'no_found_rows'          => false,
			'update_post_term_cache' => false,
			'suppress_filters'       => true,
		)
	);
	$rows = array();
	foreach ( $query->posts as $post ) {
		if ( boi_sec_is_seeded( $post->ID, $post->post_title, $post->post_name ) ) {
			continue;
		}
		$verdict = boi_spam_score( $post->post_title, $post->post_name, $post->post_content );
		if ( ! $verdict['spam'] ) {
			continue;
		}
		$author = get_userdata( (int) $post->post_author );
		$rows[] = array(
			'id'      => (int) $post->ID,
			'title'   => '' !== $post->post_title ? wp_strip_all_tags( $post->post_title ) : __( '(no title)', 'bestofislam' ),
			'date'    => get_the_date( 'Y-m-d H:i', $post ),
			'status'  => $post->post_status,
			'author'  => $author ? $author->user_login : '',
			'reasons' => $verdict['reasons'],
			'edit'    => (string) get_edit_post_link( $post->ID, 'raw' ),
			'view'    => 'publish' === $post->post_status ? (string) get_permalink( $post ) : '',
		);
	}
	$next = $offset + count( $query->posts );
	wp_send_json_success(
		array(
			'rows'  => $rows,
			'next'  => $next,
			'total' => (int) $query->found_posts,
			'done'  => count( $query->posts ) < $batch,
		)
	);
}
add_action( 'wp_ajax_boi_sec_scan', 'boi_sec_ajax_scan' );

/**
 * AJAX: move a batch of posts to the trash. Each one is scored again here, so
 * only posts that still read as spam and are not seeded content go.
 */
function boi_sec_ajax_trash() {
	check_ajax_referer( 'boi_sec_ajax', 'nonce' );
	if ( ! current_user_can( 'manage_options' ) ) {
		wp_send_json_error( array( 'message' => __( 'You do not have permission to do that.', 'bestofislam' ) ), 403 );
	}
	$ids     = isset( $_POST['ids'] ) ? array_slice( array_map( 'absint', (array) wp_unslash( $_POST['ids'] ) ), 0, 100 ) : array(); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- absint on each.
	$trashed = array();
	$skipped = array();
	foreach ( array_filter( $ids ) as $id ) {
		$post = get_post( $id );
		if ( ! $post || ! in_array( $post->post_type, boi_sec_types(), true ) || 'trash' === $post->post_status || ! current_user_can( 'delete_post', $id ) || boi_sec_is_seeded( $id, $post->post_title, $post->post_name ) ) {
			$skipped[] = $id;
			continue;
		}
		$verdict = boi_spam_score( $post->post_title, $post->post_name, $post->post_content );
		if ( ! $verdict['spam'] ) {
			$skipped[] = $id;
			continue;
		}
		if ( 'publish' === $post->post_status ) {
			boi_sec_remember_gone( $post );
		}
		if ( wp_trash_post( $id ) ) {
			$trashed[] = $id;
		} else {
			$skipped[] = $id;
		}
	}
	if ( $trashed ) {
		boi_sec_log( array( 'event' => 'trashed', 'title' => (string) count( $trashed ) ) );
	}
	wp_send_json_success( array( 'trashed' => $trashed, 'skipped' => $skipped ) );
}
add_action( 'wp_ajax_boi_sec_trash', 'boi_sec_ajax_trash' );

/* -------------------------------------------------------------------------
 * 6. Screen
 * ---------------------------------------------------------------------- */

/**
 * Assets for the Security tab.
 *
 * @param string $hook Screen hook.
 */
function boi_sec_assets( $hook ) {
	// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- screen choice only.
	$tab = isset( $_GET['tab'] ) ? sanitize_key( wp_unslash( $_GET['tab'] ) ) : '';
	if ( 'appearance_page_boi-settings' !== $hook || 'security' !== $tab || ! current_user_can( 'manage_options' ) ) {
		return;
	}
	wp_enqueue_style( 'boi-security', BOI_URI . '/assets/css/security.css', array( 'boi-admin-settings' ), BOI_VERSION );
	wp_enqueue_script( 'boi-security', BOI_URI . '/assets/js/security.js', array(), BOI_VERSION, true );
	wp_localize_script(
		'boi-security',
		'boiSecurity',
		array(
			'ajax'    => admin_url( 'admin-ajax.php' ),
			'nonce'   => wp_create_nonce( 'boi_sec_ajax' ),
			'i18n'    => array(
				'scanning'     => __( 'Scanning: %1$d of %2$d checked, %3$d found.', 'bestofislam' ),
				'done'         => __( 'Scan finished: %1$d checked, %2$d found.', 'bestofislam' ),
				'none'         => __( 'No suspected spam found.', 'bestofislam' ),
				'trashing'     => __( 'Moving to the trash: %1$d of %2$d.', 'bestofislam' ),
				'trashed'      => __( '%1$d moved to the trash, %2$d skipped. Posts > Trash can restore them.', 'bestofislam' ),
				'confirmTrash' => __( 'Move the selected posts to the trash? They can be restored from Posts > Trash.', 'bestofislam' ),
				'error'        => __( 'The request failed. Reload the page and try again.', 'bestofislam' ),
				'edit'         => __( 'Edit', 'bestofislam' ),
				'view'         => __( 'View', 'bestofislam' ),
				'select'       => __( 'Select', 'bestofislam' ),
			),
		)
	);
}
add_action( 'admin_enqueue_scripts', 'boi_sec_assets', 20 );

/**
 * Notices after Security actions.
 */
function boi_sec_notice() {
	// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- display only.
	$code = isset( $_GET['boi-sec'] ) ? sanitize_key( wp_unslash( $_GET['boi-sec'] ) ) : '';
	// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- display only.
	$n    = isset( $_GET['boi-count'] ) ? absint( $_GET['boi-count'] ) : 0;
	$map  = array(
		/* translators: %d: number of application passwords. */
		'revoked'     => sprintf( __( 'Application passwords revoked: %d.', 'bestofislam' ), $n ),
		/* translators: %d: number of categories. */
		'categories'  => sprintf( __( 'Empty spam categories deleted: %d.', 'bestofislam' ), $n ),
		'log-cleared' => __( 'Security log cleared.', 'bestofislam' ),
	);
	if ( isset( $map[ $code ] ) ) {
		printf( '<div class="notice notice-success is-dismissible"><p>%s</p></div>', esc_html( $map[ $code ] ) );
	}
}

/**
 * One switch row in the Theme Options card pattern.
 *
 * @param array  $opts  Current options.
 * @param string $key   Option key.
 * @param string $label Row label.
 * @param string $text  Switch text.
 * @param string $help  Description.
 */
function boi_sec_field( $opts, $key, $label, $text, $help ) {
	boi_opt_toggle(
		array(
			'key'     => $key,
			'label'   => $label,
			'text'    => $text,
			'help'    => $help,
			'checked' => ! empty( $opts[ $key ] ),
		)
	);
}

/**
 * Security tab fields, inside the Theme Options form.
 *
 * @param array $opts Current options.
 */
function boi_sec_render_settings( $opts ) {
	if ( defined( 'BOI_SECURITY_LOCK' ) && ! BOI_SECURITY_LOCK ) {
		echo '<div class="notice notice-warning inline"><p>' . esc_html__( 'BOI_SECURITY_LOCK is false in wp-config.php, so the three remote-publishing switches are off whatever they show.', 'bestofislam' ) . '</p></div>';
	}

	boi_opt_card_open( __( 'Remote publishing', 'bestofislam' ), __( 'Spam tools publish from outside the site with a stored password. These switches close the doors they use. Writing in the editor, the contact form and voting are not affected.', 'bestofislam' ) );
	boi_sec_field( $opts, 'sec_xmlrpc_off', __( 'XML-RPC', 'bestofislam' ), __( 'Turn off XML-RPC', 'bestofislam' ), __( 'xmlrpc.php answers 403 and the pingback header goes. On Apache the theme also blocks it in .htaccess, and removes that block when this is switched off. The Jetpack plugin and old mobile apps need XML-RPC. Password logins through XML-RPC stay refused even with this off.', 'bestofislam' ) );
	$state = get_option( 'boi_security_htaccess', '' );
	if ( 'written' === $state ) {
		echo '<p class="description boi-card__note">' . esc_html__( 'The web server also refuses xmlrpc.php: the theme keeps a "Block xmlrpc.php" section in .htaccess and repairs it if it goes missing.', 'bestofislam' ) . '</p>';
	} elseif ( 'unavailable' === $state ) {
		echo '<p class="description boi-card__note">' . esc_html__( 'The theme could not write .htaccess (the server is not Apache, or the file is read-only). WordPress still refuses xmlrpc.php; ask the host to deny it at the server as well.', 'bestofislam' ) . '</p>';
	}
	$files_state = get_option( 'boi_security_htaccess_files', '' );
	if ( 'written' === $files_state ) {
		echo '<p class="description boi-card__note">' . esc_html__( 'The web server also refuses direct requests for PHP files in wp-includes, wp-admin/includes and the themes folder, the installer and version files, .git and .claude, and the theme\'s tests, bin and docs folders: the theme keeps a "Best of Islam: block direct file access" section in .htaccess. Define BOI_BLOCK_DIRECT_FILES as false in wp-config.php to leave it out.', 'bestofislam' ) . '</p>';
	}
	boi_sec_field( $opts, 'sec_app_passwords_off', __( 'Application passwords', 'bestofislam' ), __( 'Turn off application passwords', 'bestofislam' ), __( 'Stored application passwords stop working at once. Revoke them as well, below, so they cannot return if this is switched off.', 'bestofislam' ) );
	boi_sec_field( $opts, 'sec_rest_lock', __( 'REST API changes', 'bestofislam' ), __( 'Allow REST API changes only from a logged-in browser', 'bestofislam' ), __( 'Any request that creates, changes or deletes content while logged in must come from a browser session on this site. Basic authentication and passwords sent in a header are refused. Reading through the API, and anything a visitor does without logging in, is unchanged.', 'bestofislam' ) );
	boi_opt_card_close();

	boi_opt_card_open( __( 'New content', 'bestofislam' ) );
	boi_sec_field( $opts, 'sec_spam_gate', __( 'Spam gate', 'bestofislam' ), __( 'Hold suspected gambling spam as Pending', 'bestofislam' ), __( 'A post or page whose title, address or text reads as casino or betting spam, or anything published from outside the editor, is saved as Pending, never published, and logged below. Seeded articles, pages and Glossary entries are exempt.', 'bestofislam' ) );
	boi_sec_field( $opts, 'sec_gone', __( 'Removed spam', 'bestofislam' ), __( 'Answer 410 Gone on the address of removed spam', 'bestofislam' ), __( 'Search engines drop a 410 address faster than a 404 one. Only addresses of spam moved to the trash from this tab are affected.', 'bestofislam' ) );
	boi_opt_card_close();
}

/**
 * Small action form posting to admin-post.php.
 *
 * @param string $action  Action and nonce name.
 * @param string $label   Button label.
 * @param string $confirm Confirmation text.
 * @param string $class   Button class.
 */
function boi_sec_button( $action, $label, $confirm, $class = 'secondary' ) {
	?>
	<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" class="boi-sec-form" data-boi-confirm="<?php echo esc_attr( $confirm ); ?>">
		<input type="hidden" name="action" value="<?php echo esc_attr( $action ); ?>">
		<input type="hidden" name="_wpnonce" value="<?php echo esc_attr( wp_create_nonce( $action ) ); ?>">
		<?php wp_referer_field(); ?>
		<?php submit_button( $label, $class, 'submit', false, array( 'id' => 'boi-' . str_replace( '_', '-', $action ) ) ); ?>
	</form>
	<?php
}

/**
 * Administrators with last login and application passwords.
 *
 * @return array
 */
function boi_sec_admin_rows() {
	$rows = array();
	foreach ( get_users( array( 'role' => 'administrator' ) ) as $user ) {
		$last     = get_user_meta( $user->ID, '_boi_last_login', true );
		$sessions = get_user_meta( $user->ID, 'session_tokens', true );
		$time     = is_array( $last ) && ! empty( $last['time'] ) ? (int) $last['time'] : 0;
		$ip       = is_array( $last ) && ! empty( $last['ip'] ) ? $last['ip'] : '';
		if ( is_array( $sessions ) ) {
			foreach ( $sessions as $session ) {
				if ( ! empty( $session['login'] ) && (int) $session['login'] > $time ) {
					$time = (int) $session['login'];
					$ip   = isset( $session['ip'] ) ? $session['ip'] : $ip;
				}
			}
		}
		$apps = class_exists( 'WP_Application_Passwords' ) ? WP_Application_Passwords::get_user_application_passwords( $user->ID ) : array();
		$used = 0;
		foreach ( $apps as $app ) {
			$used = max( $used, (int) $app['last_used'] );
		}
		$rows[] = array(
			'user'     => $user,
			'login'    => $time,
			'ip'       => $ip,
			'sessions' => is_array( $sessions ) ? count( $sessions ) : 0,
			'apps'     => $apps,
			'app_used' => $used,
		);
	}
	return $rows;
}

/**
 * Posts per day and author over the last 30 days, and hours with bursts.
 *
 * @return array { days: array date => array login => count, bursts: array }
 */
function boi_sec_activity() {
	global $wpdb;
	$since = gmdate( 'Y-m-d H:i:s', time() - 30 * DAY_IN_SECONDS );
	// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- report query, read only.
	$rows = $wpdb->get_results(
		$wpdb->prepare(
			"SELECT post_author, DATE(post_date) AS d, HOUR(post_date) AS h, COUNT(*) AS n FROM {$wpdb->posts} WHERE post_type = 'post' AND post_status NOT IN ('auto-draft','inherit') AND post_date_gmt >= %s GROUP BY post_author, d, h",
			$since
		)
	);
	$days   = array();
	$bursts = array();
	foreach ( (array) $rows as $row ) {
		$user  = get_userdata( (int) $row->post_author );
		$login = $user ? $user->user_login : '#' . (int) $row->post_author;
		$days[ $row->d ][ $login ] = ( isset( $days[ $row->d ][ $login ] ) ? $days[ $row->d ][ $login ] : 0 ) + (int) $row->n;
		if ( (int) $row->n > 2 ) {
			$bursts[] = array( 'login' => $login, 'when' => sprintf( '%s %02d:00', $row->d, (int) $row->h ), 'n' => (int) $row->n );
		}
	}
	krsort( $days );
	return array( 'days' => $days, 'bursts' => $bursts );
}

/**
 * Seeded items whose content now carries gambling links.
 *
 * @return WP_Post[]
 */
function boi_sec_tainted_seeds() {
	$out   = array();
	$posts = get_posts(
		array(
			'post_type'      => array( 'post', 'page' ),
			'post_status'    => 'any',
			'posts_per_page' => 2000,
			'post_name__in'  => array_map( 'strval', array_keys( boi_sec_seed_slugs() ) ),
			'no_found_rows'  => true,
		)
	);
	foreach ( $posts as $post ) {
		$hosts = boi_spam_links( $post->post_content );
		if ( $hosts ) {
			$post->boi_hosts = $hosts;
			$out[]           = $post;
		}
	}
	return $out;
}

/**
 * Whether Rank Math Instant Indexing is on.
 *
 * @return bool
 */
function boi_sec_instant_indexing() {
	if ( function_exists( 'boi_rank_math_active' ) && ! boi_rank_math_active() ) {
		return false;
	}
	return class_exists( '\RankMath\Helper' ) && method_exists( '\RankMath\Helper', 'is_module_active' ) && \RankMath\Helper::is_module_active( 'instant-indexing' );
}

/**
 * Tools and reports, shown under the form while the Security tab is open.
 */
function boi_sec_render_tools() {
	if ( ! current_user_can( 'manage_options' ) ) {
		return;
	}
	$format = get_option( 'date_format' ) . ' ' . get_option( 'time_format' );
	$admins = boi_sec_admin_rows();
	$total  = 0;
	foreach ( $admins as $a ) {
		$total += count( $a['apps'] );
	}
	?>
	<section class="boi-sec" id="boi-security-tools">
		<?php boi_sec_notice(); ?>

		<h2><?php esc_html_e( 'Clean up spam', 'bestofislam' ); ?></h2>
		<p class="description"><?php esc_html_e( 'The scan reads every post and page that is published, pending, scheduled, private or a draft, 100 at a time, and lists those that read as gambling spam. Seeded articles, pages and Glossary entries are never listed. Nothing changes until you move posts to the trash, and the trash can restore them.', 'bestofislam' ); ?></p>
		<div class="boi-sec-bar">
			<button type="button" class="button button-primary" id="boi-sec-scan"><?php esc_html_e( 'Scan for spam', 'bestofislam' ); ?></button>
			<button type="button" class="button" id="boi-sec-trash" disabled><?php esc_html_e( 'Move selected to Trash', 'bestofislam' ); ?></button>
			<span class="boi-sec-status" id="boi-sec-status" role="status" aria-live="polite"></span>
		</div>
		<div class="boi-sec-progress" hidden><span id="boi-sec-progress"></span></div>
		<div class="boi-sec-scroll" tabindex="0">
			<table class="widefat striped boi-sec-table" id="boi-sec-results" hidden>
				<thead>
					<tr>
						<td class="check-column"><input type="checkbox" id="boi-sec-all" aria-label="<?php esc_attr_e( 'Select all', 'bestofislam' ); ?>"></td>
						<th scope="col"><?php esc_html_e( 'Title', 'bestofislam' ); ?></th>
						<th scope="col"><?php esc_html_e( 'Date', 'bestofislam' ); ?></th>
						<th scope="col"><?php esc_html_e( 'Status', 'bestofislam' ); ?></th>
						<th scope="col"><?php esc_html_e( 'Author', 'bestofislam' ); ?></th>
						<th scope="col"><?php esc_html_e( 'Reasons', 'bestofislam' ); ?></th>
					</tr>
				</thead>
				<tbody></tbody>
			</table>
		</div>
		<p class="description">
			<?php
			esc_html_e( 'A trashed post answers 404, or 410 Gone when that switch is on. Resubmit the sitemap in Google Search Console afterwards.', 'bestofislam' );
			echo ' ';
			echo boi_sec_instant_indexing()
				? esc_html__( 'Rank Math Instant Indexing is on. Held spam is never published, so it is never submitted.', 'bestofislam' )
				: esc_html__( 'Rank Math Instant Indexing is off.', 'bestofislam' );
			?>
		</p>

		<h2><?php esc_html_e( 'Spam categories', 'bestofislam' ); ?></h2>
		<?php $cats = boi_sec_spam_categories(); ?>
		<?php if ( $cats ) : ?>
			<ul class="boi-sec-list">
				<?php foreach ( $cats as $term ) : ?>
					<li>
						<?php
						echo esc_html( $term->name . ' (' . $term->slug . ')' );
						echo ' ';
						echo $term->boi_in_use ? esc_html__( 'still used by posts outside the trash, kept', 'bestofislam' ) : esc_html__( 'empty, can be deleted', 'bestofislam' );
						?>
					</li>
				<?php endforeach; ?>
			</ul>
			<?php boi_sec_button( 'boi_sec_categories', __( 'Delete empty spam categories', 'bestofislam' ), __( 'Delete the empty spam categories listed? Categories the theme seeds are never deleted.', 'bestofislam' ) ); ?>
		<?php else : ?>
			<p class="description"><?php esc_html_e( 'No spam categories found.', 'bestofislam' ); ?></p>
		<?php endif; ?>

		<h2><?php esc_html_e( 'Passwords and sessions', 'bestofislam' ); ?></h2>
		<p class="description">
			<?php
			/* translators: %d: number of application passwords. */
			echo esc_html( sprintf( __( 'Application passwords stored on administrator accounts: %d.', 'bestofislam' ), $total ) );
			?>
		</p>
		<div class="boi-sec-bar">
			<?php
			boi_sec_button( 'boi_sec_revoke', __( 'Revoke all application passwords', 'bestofislam' ), __( 'Revoke every application password of every user? Tools that use them stop working.', 'bestofislam' ), 'delete' );
			boi_sec_button( 'boi_sec_logout', __( 'Log out all sessions', 'bestofislam' ), __( 'End every login session of every user, yours included? You will need to log in again.', 'bestofislam' ), 'delete' );
			?>
		</div>

		<h3><?php esc_html_e( 'Administrator accounts', 'bestofislam' ); ?></h3>
		<div class="boi-sec-scroll" tabindex="0">
			<table class="widefat striped boi-sec-table">
				<thead><tr><th scope="col"><?php esc_html_e( 'Account', 'bestofislam' ); ?></th><th scope="col"><?php esc_html_e( 'Last login', 'bestofislam' ); ?></th><th scope="col"><?php esc_html_e( 'Sessions', 'bestofislam' ); ?></th><th scope="col"><?php esc_html_e( 'Application passwords', 'bestofislam' ); ?></th></tr></thead>
				<tbody>
					<?php foreach ( $admins as $a ) : ?>
						<tr>
							<td><a href="<?php echo esc_url( get_edit_user_link( $a['user']->ID ) ); ?>"><?php echo esc_html( $a['user']->user_login ); ?></a><br><span class="description"><?php echo esc_html( $a['user']->user_email ); ?></span></td>
							<td><?php echo $a['login'] ? esc_html( wp_date( $format, $a['login'] ) . ( $a['ip'] ? ' (' . $a['ip'] . ')' : '' ) ) : esc_html__( 'Not recorded', 'bestofislam' ); ?></td>
							<td><?php echo esc_html( (string) $a['sessions'] ); ?></td>
							<td>
								<?php
								echo esc_html( (string) count( $a['apps'] ) );
								foreach ( $a['apps'] as $app ) {
									echo '<br><span class="description">' . esc_html( $app['name'] . ': ' . ( $app['last_used'] ? wp_date( $format, (int) $app['last_used'] ) . ( $app['last_ip'] ? ' (' . $app['last_ip'] . ')' : '' ) : __( 'never used', 'bestofislam' ) ) ) . '</span>';
								}
								?>
							</td>
						</tr>
					<?php endforeach; ?>
				</tbody>
			</table>
		</div>

		<h2><?php esc_html_e( 'Attacks seen', 'bestofislam' ); ?></h2>
		<?php
		$counts = boi_sec_counts();
		$counts = is_array( $counts ) ? $counts : array();
		krsort( $counts );
		$labels = array(
			'xmlrpc'          => __( 'XML-RPC requests refused', 'bestofislam' ),
			'fake-jetpack'    => __( 'of them posing as Jetpack', 'bestofislam' ),
			'remote-password' => __( 'correct passwords refused on XML-RPC', 'bestofislam' ),
			'failed-login'    => __( 'failed logins', 'bestofislam' ),
		);
		?>
		<p class="description"><?php esc_html_e( 'Counted per day, in UTC, for the last 30 days. A correct password refused on XML-RPC means the password is known to someone else: change it.', 'bestofislam' ); ?></p>
		<?php if ( $counts ) : ?>
			<div class="boi-sec-scroll" tabindex="0">
				<table class="widefat striped boi-sec-table">
					<thead><tr><th scope="col"><?php esc_html_e( 'Day', 'bestofislam' ); ?></th><?php foreach ( $labels as $label ) : ?><th scope="col"><?php echo esc_html( $label ); ?></th><?php endforeach; ?></tr></thead>
					<tbody>
						<?php foreach ( $counts as $day => $row ) : ?>
							<tr><td><?php echo esc_html( $day ); ?></td><?php foreach ( array_keys( $labels ) as $key ) : ?><td><?php echo esc_html( (string) ( isset( $row[ $key ] ) ? (int) $row[ $key ] : 0 ) ); ?></td><?php endforeach; ?></tr>
						<?php endforeach; ?>
					</tbody>
				</table>
			</div>
		<?php else : ?>
			<p class="description"><?php esc_html_e( 'Nothing counted yet.', 'bestofislam' ); ?></p>
		<?php endif; ?>
		<h3><?php esc_html_e( 'Accounts being guessed, last 24 hours', 'bestofislam' ); ?></h3>
		<p class="description"><?php esc_html_e( 'Attackers change address on every try, so failures are counted by account name. An account of yours in this list should get a new, long password, and ideally a new name that is not the site name.', 'bestofislam' ); ?></p>
		<?php
		$failed = boi_sec_failed_recent();
		uasort(
			$failed,
			function ( $x, $y ) {
				return (int) $y['n'] - (int) $x['n'];
			}
		);
		?>
		<?php if ( $failed ) : ?>
			<ul class="boi-sec-list">
				<?php foreach ( array_slice( $failed, 0, 20, true ) as $name => $row ) : ?>
					<li>
						<?php
						$real = username_exists( $name ) || email_exists( $name );
						/* translators: 1: account name, 2: failures, 3: addresses, 4: whether the account exists. */
						echo esc_html( sprintf( __( '%1$s: %2$d failures from %3$d addresses%4$s', 'bestofislam' ), $name, (int) $row['n'], count( (array) $row['ips'] ), $real ? __( ', a real account on this site', 'bestofislam' ) : '' ) );
						?>
					</li>
				<?php endforeach; ?>
			</ul>
		<?php else : ?>
			<p class="description"><?php esc_html_e( 'None.', 'bestofislam' ); ?></p>
		<?php endif; ?>

		<h2><?php esc_html_e( 'Activity', 'bestofislam' ); ?></h2>
		<?php $activity = boi_sec_activity(); ?>
		<h3><?php esc_html_e( 'Posts per day, last 30 days', 'bestofislam' ); ?></h3>
		<?php if ( $activity['days'] ) : ?>
			<div class="boi-sec-scroll" tabindex="0">
				<table class="widefat striped boi-sec-table boi-sec-days">
					<thead><tr><th scope="col"><?php esc_html_e( 'Day', 'bestofislam' ); ?></th><th scope="col"><?php esc_html_e( 'Account and count', 'bestofislam' ); ?></th></tr></thead>
					<tbody>
						<?php foreach ( $activity['days'] as $day => $counts ) : ?>
							<tr>
								<td><?php echo esc_html( $day ); ?></td>
								<td>
									<?php
									$parts = array();
									foreach ( $counts as $login => $n ) {
										$parts[] = $login . ': ' . $n;
									}
									echo esc_html( implode( ', ', $parts ) );
									?>
								</td>
							</tr>
						<?php endforeach; ?>
					</tbody>
				</table>
			</div>
		<?php else : ?>
			<p class="description"><?php esc_html_e( 'No posts in the last 30 days.', 'bestofislam' ); ?></p>
		<?php endif; ?>
		<h3><?php esc_html_e( 'Burst publishing', 'bestofislam' ); ?></h3>
		<p class="description"><?php esc_html_e( 'Hours in which one account added more than two posts. A report only: nothing is held or trashed for this.', 'bestofislam' ); ?></p>
		<?php if ( $activity['bursts'] ) : ?>
			<ul class="boi-sec-list">
				<?php foreach ( array_slice( $activity['bursts'], 0, 50 ) as $b ) : ?>
					<li><?php echo esc_html( sprintf( '%s, %s: %d', $b['login'], $b['when'], $b['n'] ) ); ?></li>
				<?php endforeach; ?>
			</ul>
		<?php else : ?>
			<p class="description"><?php esc_html_e( 'None.', 'bestofislam' ); ?></p>
		<?php endif; ?>

		<h3><?php esc_html_e( 'Seeded content with gambling links', 'bestofislam' ); ?></h3>
		<?php $tainted = boi_sec_tainted_seeds(); ?>
		<?php if ( $tainted ) : ?>
			<p class="description"><?php esc_html_e( 'These seeded items link to gambling sites. Nothing is changed here: open each one and remove the links by hand.', 'bestofislam' ); ?></p>
			<ul class="boi-sec-list">
				<?php foreach ( $tainted as $post ) : ?>
					<li><a href="<?php echo esc_url( (string) get_edit_post_link( $post->ID ) ); ?>"><?php echo esc_html( $post->post_title ); ?></a> <span class="description"><?php echo esc_html( implode( ', ', $post->boi_hosts ) ); ?></span></li>
				<?php endforeach; ?>
			</ul>
		<?php else : ?>
			<p class="description"><?php esc_html_e( 'None: no seeded item links to a gambling site.', 'bestofislam' ); ?></p>
		<?php endif; ?>

		<h2><?php esc_html_e( 'Security log', 'bestofislam' ); ?></h2>
		<?php
		$log = get_option( BOI_SEC_LOG, array() );
		$log = is_array( $log ) ? array_reverse( $log ) : array();
		?>
		<?php if ( $log ) : ?>
			<div class="boi-sec-scroll boi-sec-scroll--tall" tabindex="0">
				<table class="widefat striped boi-sec-table">
					<thead><tr><th scope="col"><?php esc_html_e( 'Time', 'bestofislam' ); ?></th><th scope="col"><?php esc_html_e( 'Event', 'bestofislam' ); ?></th><th scope="col"><?php esc_html_e( 'Detail', 'bestofislam' ); ?></th><th scope="col"><?php esc_html_e( 'Account', 'bestofislam' ); ?></th><th scope="col"><?php esc_html_e( 'Route', 'bestofislam' ); ?></th><th scope="col"><?php esc_html_e( 'IP', 'bestofislam' ); ?></th></tr></thead>
					<tbody>
						<?php foreach ( $log as $e ) : ?>
							<?php $u = ! empty( $e['user'] ) ? get_userdata( (int) $e['user'] ) : false; ?>
							<tr>
								<td><?php echo esc_html( wp_date( $format, (int) $e['time'] ) ); ?></td>
								<td><?php echo esc_html( $e['event'] ); ?></td>
								<td>
									<?php
									if ( ! empty( $e['post_id'] ) && get_post( (int) $e['post_id'] ) ) {
										echo '<a href="' . esc_url( (string) get_edit_post_link( (int) $e['post_id'] ) ) . '">' . esc_html( $e['title'] ) . '</a>';
									} else {
										echo esc_html( $e['title'] );
									}
									if ( ! empty( $e['reasons'] ) ) {
										echo '<br><span class="description">' . esc_html( implode( '; ', (array) $e['reasons'] ) ) . '</span>';
									}
									?>
								</td>
								<td><?php echo esc_html( $u ? $u->user_login : '' ); ?></td>
								<td><?php echo esc_html( $e['type'] ); ?></td>
								<td><?php echo esc_html( $e['ip'] ); ?></td>
							</tr>
						<?php endforeach; ?>
					</tbody>
				</table>
			</div>
			<?php boi_sec_button( 'boi_sec_clear_log', __( 'Clear the log', 'bestofislam' ), __( 'Clear the security log?', 'bestofislam' ) ); ?>
		<?php else : ?>
			<p class="description"><?php esc_html_e( 'Nothing logged yet.', 'bestofislam' ); ?></p>
		<?php endif; ?>
	</section>
	<?php
}

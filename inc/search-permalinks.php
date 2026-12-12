<?php
/**
 * Readable search addresses.
 *
 * Sends searches to /search/Paul/ in place of /?s=Paul, and lets the base
 * word be changed from the Search engines tab. WordPress already routes
 * /search/term/; the theme adds the configurable base and a small script that
 * sends the search form to the readable address. The theme makes no redirect:
 * redirects are Rank Math's alone (the owner's rule of 2026-12-09).
 *
 * The script carries the form's other fields (kind and section filters)
 * across as query arguments.
 *
 * @package BestOfIslam
 */

defined( 'ABSPATH' ) || exit;

/**
 * Whether readable search addresses are on. They stand aside while the
 * original plugin is active.
 *
 * @return bool
 */
function boi_search_permalinks_enabled() {
	if ( function_exists( 'wpseosearch_base' ) ) {
		return false;
	}

	$options = boi_get_options();

	return ! empty( $options['search_pretty'] );
}

/**
 * The search base word, importing the plugin's saved base on first use.
 *
 * @return string
 */
function boi_search_base() {
	// boi_get_options() always fills in a default, so read what is stored to
	// tell "never set" from "set": only then is the plugin's base imported.
	$stored = get_option( BOI_OPTION_KEY, array() );
	$base   = is_array( $stored ) && isset( $stored['search_base'] ) ? sanitize_key( $stored['search_base'] ) : '';

	if ( '' === $base ) {
		$base = sanitize_key( (string) get_option( 'wpseosearch_base', 'search' ) );
	}

	return '' !== $base ? $base : 'search';
}

/**
 * Applies the base to the rewrite rules.
 *
 * @return void
 */
function boi_apply_search_base() {
	global $wp_rewrite;

	if ( boi_search_permalinks_enabled() && $wp_rewrite instanceof WP_Rewrite ) {
		$wp_rewrite->search_base = boi_search_base();
	}
}
add_action( 'init', 'boi_apply_search_base', 1 );

/**
 * The readable address for a search: /base/term/, /base/term/page/N/, and
 * any other query arguments (the kind and section filters) carried across.
 *
 * @param string $term  Search words.
 * @param int    $paged Page number.
 * @param array  $args  Other query arguments.
 * @return string
 */
function boi_search_pretty_url( $term, $paged = 1, $args = array() ) {
	$path = boi_search_base() . '/' . rawurlencode( (string) $term );

	if ( (int) $paged > 1 ) {
		$path .= '/page/' . (int) $paged;
	}

	$url  = home_url( user_trailingslashit( $path ) );
	$args = boi_search_clean_args( $args );
	unset( $args['s'], $args['paged'] );

	if ( ! empty( $args ) ) {
		// Arrays such as post_type[] stay arrays.
		$url .= ( false === strpos( $url, '?' ) ? '?' : '&' ) . http_build_query( $args, '', '&', PHP_QUERY_RFC3986 );
	}

	return $url;
}

/**
 * Sends a search form straight to the readable address. The theme makes no
 * redirect (the owner's rule of 2026-12-09: redirects are Rank Math's
 * alone), so the browser goes to /base/term/ itself when the form is sent.
 * Without the script the form still works at /?s=term, which WordPress
 * answers in place and Rank Math keeps out of the index.
 *
 * @return void
 */
function boi_search_permalinks_assets() {
	global $wp_rewrite;

	if ( ! boi_search_permalinks_enabled() || ! ( $wp_rewrite instanceof WP_Rewrite ) || ! $wp_rewrite->using_permalinks() ) {
		return;
	}

	wp_enqueue_script( 'boi-search-permalinks', BOI_URI . '/assets/js/search-permalinks.js', array(), boi_asset_version( '/assets/js/search-permalinks.js' ), array( 'in_footer' => true, 'strategy' => 'defer' ) );
	wp_localize_script(
		'boi-search-permalinks',
		'boiSearchPermalinks',
		array(
			'home'  => trailingslashit( home_url( '/' ) ),
			'base'  => boi_search_base(),
			'slash' => '/' === substr( (string) $wp_rewrite->permalink_structure, -1 ),
		)
	);
}
add_action( 'wp_enqueue_scripts', 'boi_search_permalinks_assets', 20 );

/**
 * Keeps the robots rules in step with a changed base.
 *
 * @param string $output Robots.txt output.
 * @return string
 */
function boi_search_base_robots( $output ) {
	$base = boi_search_base();

	if ( boi_search_permalinks_enabled() && 'search' !== $base && false === strpos( $output, "Disallow: /{$base}/" ) ) {
		$output .= "Disallow: /{$base}/\n";
	}

	return $output;
}
add_filter( 'robots_txt', 'boi_search_base_robots', 20 );

/**
 * Saves the base word from Settings, Permalinks, as the plugin did. The
 * value is the same one the Search engines tab edits. WordPress flushes the
 * rewrite rules itself when that screen saves, so the base is applied first.
 *
 * @return void
 */
function boi_search_base_permalink_screen() {
	if ( function_exists( 'wpseosearch_base' ) || ! current_user_can( 'manage_options' ) ) {
		return;
	}

	if ( isset( $_POST['boi_search_base'] ) ) {
		check_admin_referer( 'update-permalink' );

		$base    = sanitize_key( wp_unslash( $_POST['boi_search_base'] ) );
		$base    = '' !== $base ? $base : 'search';
		$problem = boi_search_base_problem( $base );

		if ( '' !== $problem ) {
			add_settings_error( 'permalink', 'boi-search-base', $problem );
			$base = boi_search_base();
		}

		// boi_sanitize_options() merges this into the saved settings and
		// changes nothing else.
		$value = array(
			'_tab'        => 'permalink',
			'search_base' => $base,
		);

		if ( ! has_filter( 'sanitize_option_' . BOI_OPTION_KEY ) ) {
			$stored = get_option( BOI_OPTION_KEY, array() );
			$value  = array_merge( is_array( $stored ) ? $stored : array(), array( 'search_base' => $base ) );
		}

		update_option( BOI_OPTION_KEY, $value );

		global $wp_rewrite;

		if ( boi_search_permalinks_enabled() && $wp_rewrite instanceof WP_Rewrite ) {
			$wp_rewrite->search_base = $base;
		}
	}

	add_settings_field( 'boi_search_base', __( 'Search base', 'bestofislam' ), 'boi_search_base_permalink_field', 'permalink', 'optional', array( 'label_for' => 'boi_search_base' ) );
}
add_action( 'load-options-permalink.php', 'boi_search_base_permalink_screen' );

/**
 * The Search base field on Settings, Permalinks.
 *
 * @return void
 */
function boi_search_base_permalink_field() {
	printf(
		'<input type="text" name="boi_search_base" id="boi_search_base" class="regular-text code" value="%1$s" /><p class="description">%2$s</p>',
		esc_attr( boi_search_base() ),
		esc_html__( 'Lowercase letters, numbers, hyphens and underscores; anything else is removed. It cannot be an address the site already uses, such as topic or glossary. Searches open at this address, such as /search/Paul/. The switch for readable search addresses is in Theme Options, Search engines.', 'bestofislam' )
	);
}

/**
 * Query arguments safe to carry into a readable address: strings, and arrays of
 * strings (post_type[] and the like), nested as they came.
 *
 * @param array $args Raw arguments.
 * @return array
 */
function boi_search_clean_args( $args ) {
	$out = array();

	foreach ( (array) $args as $key => $value ) {
		if ( is_array( $value ) ) {
			$value = boi_search_clean_args( $value );

			if ( $value ) {
				$out[ $key ] = $value;
			}
		} elseif ( is_scalar( $value ) ) {
			$out[ $key ] = (string) $value;
		}
	}

	return $out;
}

/**
 * Words the search base may not take, because the theme or WordPress
 * already routes them: the theme's taxonomy, post type and page bases and
 * WordPress's own.
 *
 * @return string[]
 */
function boi_search_reserved_bases() {
	$reserved = array( 'topic', 'glossary', 'reflections', 'category', 'tag', 'author', 'page', 'feed', 'comments', 'embed', 'attachment', 'type', 'date', 'wp-admin', 'wp-json', 'wp-content', 'wp-includes', 'sitemap-images', 'wp-sitemap' );

	if ( function_exists( 'get_taxonomies' ) ) {
		foreach ( get_taxonomies( array(), 'objects' ) as $taxonomy ) {
			if ( ! empty( $taxonomy->rewrite['slug'] ) ) {
				$reserved[] = strtok( $taxonomy->rewrite['slug'], '/' );
			}
		}
	}

	if ( function_exists( 'get_post_types' ) ) {
		foreach ( get_post_types( array(), 'objects' ) as $type ) {
			if ( ! empty( $type->rewrite['slug'] ) ) {
				$reserved[] = strtok( $type->rewrite['slug'], '/' );
			}
		}
	}

	return array_values( array_unique( array_filter( $reserved ) ) );
}

/**
 * Why a base cannot be used, or '' when it can.
 *
 * @param string $base Cleaned base.
 * @return string
 */
function boi_search_base_problem( $base ) {
	if ( in_array( $base, boi_search_reserved_bases(), true ) ) {
		/* translators: %s: the refused base word. */
		return sprintf( __( 'The search base "%s" is already an address on this site, so the previous base is kept.', 'bestofislam' ), $base );
	}

	return '';
}

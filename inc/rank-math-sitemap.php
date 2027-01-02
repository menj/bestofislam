<?php
/**
 * Keeps Rank Math's XML sitemaps complete and current (1.246.0).
 *
 * Rank Math writes the sitemaps; the theme corrects three faults in how the
 * files are cut and cached, and one in the dates of the index. Each was
 * reproduced with Rank Math 1.0.285 (docs/SEO.md, "XML sitemaps").
 *
 * 1. Order. A sitemap page is cut with ORDER BY post_modified and an offset.
 *    The Glossary sync saves many entries in the same second, and a database
 *    may return equal rows in any order, so an entry could stand on two pages
 *    and another on none. The record ID now settles every tie.
 * 2. Cache register. Rank Math lists its cached files in one option, which
 *    each request reads, adds to and writes back. When a crawler asks for
 *    several sitemaps at once the additions overwrite each other, and a file
 *    missing from the list is never cleared. The whole store is now cleared
 *    once per request that changed something the sitemaps show.
 * 3. Listening. Rank Math watches for changes only in wp-admin and cron, so a
 *    save over the REST API or from the command line went unseen.
 * 4. Index dates. Rank Math gives each page of the index the date of every
 *    200th record counted from the oldest. It now gets the newest date on the
 *    page itself.
 *
 * Nothing here runs a query on an ordinary page view.
 *
 * @package BestOfIslam
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

const BOI_SITEMAP_ORDER  = 'ORDER BY p.post_modified DESC LIMIT';
const BOI_SITEMAP_STABLE = 'ORDER BY p.post_modified DESC, p.ID DESC LIMIT';

/**
 * Whether Rank Math writes the XML sitemap.
 *
 * @return bool
 */
function boi_rank_math_writes_sitemap() {
	return is_callable( array( '\RankMath\Helper', 'is_module_active' ) ) && \RankMath\Helper::is_module_active( 'sitemap' );
}

/**
 * Adds the record ID as the tie-break to the one query it was armed for.
 *
 * @param string $sql Query about to run.
 * @return string
 */
function boi_sitemap_stable_order( $sql ) {
	remove_filter( 'query', 'boi_sitemap_stable_order' );

	return str_replace( BOI_SITEMAP_ORDER, BOI_SITEMAP_STABLE, $sql );
}

/**
 * Arms the tie-break. Rank Math applies this filter while it builds the query
 * that fetches one page of a sitemap, and offers no filter for the order, so
 * core's own query filter carries the change, for that single query.
 *
 * @param string $where Rank Math's extra WHERE clause, passed through.
 * @return string
 */
function boi_sitemap_arm_order( $where ) {
	add_filter( 'query', 'boi_sitemap_stable_order' );

	return $where;
}
add_filter( 'rank_math/sitemap/get_posts/where', 'boi_sitemap_arm_order', 999 );

/**
 * The newest date on each page of a post type's sitemap.
 *
 * @param string[] $dates    Dates in sitemap order, newest change first.
 * @param int      $per_page Entries per page.
 * @return string[] One date per page.
 */
function boi_sitemap_page_dates( $dates, $per_page ) {
	$pages = array();

	foreach ( array_chunk( $dates, max( 1, (int) $per_page ) ) as $chunk ) {
		$pages[] = max( $chunk );
	}

	return $pages;
}

/**
 * Gives a page of the sitemap index the date of the newest entry on it.
 *
 * @param array|false $item      Index entry: loc and lastmod.
 * @param string      $kind      Kind of object ("post" for post types).
 * @param string      $post_type Post type.
 * @return array|false
 */
function boi_sitemap_index_entry( $item, $kind = '', $post_type = '' ) {
	static $pages = array();

	if ( 'post' !== $kind || 'attachment' === $post_type || ! is_array( $item ) || empty( $item['loc'] ) || ! is_callable( array( '\RankMath\Helper', 'get_settings' ) ) ) {
		return $item;
	}

	if ( ! isset( $pages[ $post_type ] ) ) {
		global $wpdb;

		// The conditions and the order of Rank Math's own page query.
		$dates = $wpdb->get_col( // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- Rank Math caches the index built from it.
			$wpdb->prepare(
				"SELECT GREATEST( p.post_modified_gmt, p.post_date_gmt ) FROM {$wpdb->posts} AS p
				LEFT JOIN {$wpdb->postmeta} AS pm ON ( p.ID = pm.post_id AND pm.meta_key = 'rank_math_robots' )
				WHERE ( pm.post_id IS NULL OR pm.meta_value NOT LIKE %s )
				AND p.post_type = %s AND p.post_status = 'publish' AND p.post_password = ''
				ORDER BY p.post_modified DESC, p.ID DESC",
				'%noindex%',
				$post_type
			)
		);

		$pages[ $post_type ] = boi_sitemap_page_dates( $dates, (int) \RankMath\Helper::get_settings( 'sitemap.items_per_page', 100 ) );
	}

	$page = preg_match( '/-sitemap(\d+)\.xml$/', $item['loc'], $m ) ? (int) $m[1] : 1;

	if ( ! empty( $pages[ $post_type ][ $page - 1 ] ) ) {
		$item['lastmod'] = $pages[ $post_type ][ $page - 1 ];
	}

	// The first page of articles also carries the front page, dated by the newest article.
	if ( 1 === $page && 'post' === $post_type && $pages[ $post_type ] && 'posts' === get_option( 'show_on_front' ) ) {
		$item['lastmod'] = max( $pages[ $post_type ] );
	}

	return $item;
}
add_filter( 'rank_math/sitemap/index/entry', 'boi_sitemap_index_entry', 10, 3 );

/**
 * Notes that the sitemaps are out of date, so they are cleared once when the
 * request ends, however many records it changed.
 *
 * @param bool|null $set True to mark, null to read and reset.
 * @return bool Whether the request had marked them.
 */
function boi_sitemap_stale( $set = null ) {
	static $stale = false;

	$was   = $stale;
	$stale = true === $set;

	return $was;
}

/**
 * A post entered, left or changed within the published set: a save, a
 * scheduled article going out, a draft, the Trash, a restore or a merge.
 *
 * @param string  $new  New status.
 * @param string  $old  Old status.
 * @param WP_Post $post Post.
 * @return void
 */
function boi_sitemap_on_status( $new, $old, $post ) {
	if ( ( 'publish' === $new || 'publish' === $old ) && is_post_type_viewable( $post->post_type ) ) {
		boi_sitemap_stale( true );
	}
}
add_action( 'transition_post_status', 'boi_sitemap_on_status', 10, 3 );

/**
 * A published post was deleted outright.
 *
 * @param int          $post_id Post ID.
 * @param WP_Post|null $post    Post.
 * @return void
 */
function boi_sitemap_on_delete( $post_id, $post = null ) {
	if ( $post instanceof WP_Post && 'publish' === $post->post_status && is_post_type_viewable( $post->post_type ) ) {
		boi_sitemap_stale( true );
	}
}
add_action( 'deleted_post', 'boi_sitemap_on_delete', 10, 2 );

/**
 * A field that decides eligibility changed: robots, canonical or unlisted.
 *
 * @param int|int[] $meta_id   Meta ID or IDs.
 * @param int       $object_id Post ID.
 * @param string    $key       Meta key.
 * @return void
 */
function boi_sitemap_on_meta( $meta_id, $object_id, $key ) {
	if ( in_array( $key, array( 'rank_math_robots', 'rank_math_canonical_url', '_boi_unlisted' ), true ) ) {
		boi_sitemap_stale( true );
	}
}
add_action( 'added_post_meta', 'boi_sitemap_on_meta', 10, 3 );
add_action( 'updated_post_meta', 'boi_sitemap_on_meta', 10, 3 );
add_action( 'deleted_post_meta', 'boi_sitemap_on_meta', 10, 3 );

/**
 * A term with a public address was added, edited or removed.
 *
 * @param int    $term_id  Term ID.
 * @param int    $tt_id    Term taxonomy ID.
 * @param string $taxonomy Taxonomy.
 * @return void
 */
function boi_sitemap_on_term( $term_id, $tt_id, $taxonomy ) {
	if ( is_taxonomy_viewable( $taxonomy ) ) {
		boi_sitemap_stale( true );
	}
}
add_action( 'created_term', 'boi_sitemap_on_term', 10, 3 );
add_action( 'edited_term', 'boi_sitemap_on_term', 10, 3 );
add_action( 'delete_term', 'boi_sitemap_on_term', 10, 3 );

/**
 * Empties Rank Math's sitemap store, every file of it, registered or not.
 *
 * @return bool Whether Rank Math was there to do it.
 */
function boi_sitemap_clear() {
	if ( ! is_callable( array( '\RankMath\Sitemap\Cache', 'invalidate_storage' ) ) ) {
		return false;
	}

	\RankMath\Sitemap\Cache::invalidate_storage();

	return true;
}

/**
 * Clears the store at the end of a request that changed something, and once
 * more two minutes later: a sitemap being built while the change was saved
 * can be stored just after the first clearing, with the old content.
 *
 * @return void
 */
function boi_sitemap_on_shutdown() {
	if ( ! boi_sitemap_stale() || ! boi_sitemap_clear() ) {
		return;
	}

	if ( ! wp_next_scheduled( 'boi_sitemap_settle' ) ) {
		wp_schedule_single_event( time() + 2 * MINUTE_IN_SECONDS, 'boi_sitemap_settle' );
	}
}
add_action( 'shutdown', 'boi_sitemap_on_shutdown', 20 ); // After Rank Math's own, at 10.
add_action( 'boi_sitemap_settle', 'boi_sitemap_clear' );

/**
 * Clears the store once after the theme changes version, so files cached by an
 * earlier release go. One autoloaded option is compared on other requests.
 *
 * @return void
 */
function boi_sitemap_on_release() {
	$version = (string) BOI_VERSION;

	if ( get_option( 'boi_sitemap_release' ) === $version || ! class_exists( '\RankMath\Sitemap\Cache' ) ) {
		return;
	}

	// Cleared only when the record was written, so it cannot repeat.
	if ( update_option( 'boi_sitemap_release', $version, true ) ) {
		boi_sitemap_stale( true );
	}
}
add_action( 'init', 'boi_sitemap_on_release', 99 );

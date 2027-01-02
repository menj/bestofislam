<?php
/**
 * The publishing schedule (SSOT D71).
 *
 * A seeded article may carry `publish_on` in inc/data/seed.json, an ISO 8601
 * time in UTC. When the theme creates the article before that time, it is
 * saved as Scheduled and WordPress publishes it on the day; the date stagger
 * in inc/reading.php leaves it alone. bin/check-content.py checks the dates.
 *
 * @package BestOfIslam
 */

defined( 'ABSPATH' ) || exit;

/**
 * The publishing schedule: slug to Unix time, from the `publish_on` field
 * (an ISO 8601 time in UTC) of the seeded articles that carry one (SSOT D71).
 *
 * @return int[]
 */
function boi_seed_schedule() {
	$schedule = array();
	foreach ( boi_seed_listicles() as $listicle ) {
		if ( ! empty( $listicle['publish_on'] ) ) {
			$time = strtotime( $listicle['publish_on'] );
			if ( false !== $time ) {
				$schedule[ $listicle['slug'] ] = $time;
			}
		}
	}
	return $schedule;
}

/**
 * Status and dates for a new seeded article. An article with a future
 * `publish_on` is created as Scheduled and WordPress publishes it on the day;
 * one whose date has passed is published with that date; one without a date
 * keeps its own status and takes the date it is created.
 *
 * @param array $listicle Seed entry.
 * @param int   $now      Current Unix time.
 * @return array Post fields.
 */
function boi_seed_post_timing( $listicle, $now ) {
	$status = isset( $listicle['status'] ) ? $listicle['status'] : 'publish';
	$time   = empty( $listicle['publish_on'] ) ? false : strtotime( $listicle['publish_on'] );
	if ( false === $time ) {
		return array( 'post_status' => $status );
	}
	$gmt = gmdate( 'Y-m-d H:i:s', $time );
	return array(
		'post_status'   => $time > $now ? 'future' : $status,
		'post_date'     => get_date_from_gmt( $gmt ),
		'post_date_gmt' => $gmt,
	);
}

/**
 * Takes the link off the name of an article that is still waiting for its
 * day, so a reader never follows one to a 404. The words stay, and the link
 * is back by itself once the article is out (1.246.0).
 *
 * @param string $content Rendered content.
 * @return string
 */
function boi_hide_scheduled_links( $content ) {
	$content = (string) $content;
	$now     = time();

	foreach ( boi_seed_schedule() as $slug => $when ) {
		if ( $when <= $now || false === strpos( $content, '/' . $slug . '/' ) ) {
			continue;
		}

		// The owner may have published it early.
		$post = get_page_by_path( $slug, OBJECT, 'post' );

		if ( $post && 'publish' === $post->post_status ) {
			continue;
		}

		$pattern = '~<a\b[^>]*\shref="(?:' . preg_quote( untrailingslashit( home_url() ), '~' ) . ')?/' . preg_quote( $slug, '~' ) . '/(?:#[^"]*)?"[^>]*>(.*?)</a>~s';
		$content = preg_replace( $pattern, '$1', $content ) ?? $content;
	}

	return $content;
}
add_filter( 'the_content', 'boi_hide_scheduled_links', 20 );

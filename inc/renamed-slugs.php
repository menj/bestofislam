<?php
/**
 * Permanent redirects for renamed addresses.
 *
 * Addresses carry the subject, never a verse number, a count, a year or a
 * collision suffix. When a seeded article or Glossary entry is renamed, its
 * old address is listed here. The theme sends no redirect of its own (the
 * owner's rule of 2026-12-09): inc/rank-math-redirects.php hands this map to
 * Rank Math's Redirections module, which answers the old address with a 301.
 * The map lives apart from the rename routines in inc/setup.php and
 * inc/glossary.php, which remove WordPress's old-slug note on every run.
 *
 * @package BestOfIslam
 */

defined( 'ABSPATH' ) || exit;

/**
 * Article slugs that have changed, old => current.
 *
 * @return array
 */
function boi_post_slug_renames() {
	return array(
		'sam-shamoun-on-the-pbd-podcast' => 'sam-shamoun-on-two-podcasts',
	'quran-4-34'                       => 'does-the-quran-allow-wife-beating',
		'deuteronomy-18-and-the-paraclete' => 'deuteronomy-prophecy-and-the-paraclete',
		'crusades-5-facts'                 => 'crusades-facts',
		'muslims-by-the-numbers-2020'      => 'muslims-by-the-numbers',
		'taqiyya-5-myths'                  => 'taqiyya-myths',
		'islamophobia-5-facts'             => 'islamophobia-facts',
		'end-of-the-world-1110-claim'      => 'end-of-the-world-prediction',
	);
}

/**
 * Every renamed path, old => new, without slashes at either end.
 *
 * @return array
 */
function boi_renamed_paths() {
	$paths = array();

	$posts = function_exists( 'boi_seed_renames' ) ? boi_seed_renames() : boi_post_slug_renames();
	foreach ( $posts as $old => $new ) {
		$paths[ $old ] = $new;
	}

	if ( function_exists( 'boi_glossary_retired_slugs' ) ) {
		foreach ( boi_glossary_retired_slugs() as $old => $new ) {
			$paths[ 'glossary/' . $old ] = 'glossary/' . $new;
		}
	}

	return (array) apply_filters( 'boi_renamed_paths', $paths );
}

/**
 * The new path for a request path, or '' when it was never renamed.
 *
 * @param string $path Request path.
 * @return string
 */
function boi_renamed_path_for( $path ) {
	$path  = strtolower( trim( (string) $path, '/' ) );
	$paths = boi_renamed_paths();

	return isset( $paths[ $path ] ) ? $paths[ $path ] : '';
}

/**
 * The post slug in an address from the old dated permalinks,
 * YYYY/MM/DD/<slug>, or '' for any other path. A renamed slug gives its
 * current one.
 *
 * @param string $path Request path.
 * @return string
 */
function boi_dated_slug_for( $path ) {
	if ( ! preg_match( '#^(\d{4})/(\d{2})/(\d{2})/([a-z0-9][a-z0-9_-]*)$#', strtolower( trim( (string) $path, '/' ) ), $m ) ) {
		return '';
	}

	$renamed = boi_post_slug_renames();

	return isset( $renamed[ $m[4] ] ) ? $renamed[ $m[4] ] : $m[4];
}

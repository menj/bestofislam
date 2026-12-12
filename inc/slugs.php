<?php
/**
 * Address length: every slug holds at most 60 characters.
 *
 * The owner's rule of 2026-12-09: no address slug runs past 60 characters,
 * and each one keeps the words a reader searches for. The bundled slugs are
 * held to it by bin/check-content.py; this file holds every slug WordPress
 * makes or an editor types, for posts, pages, Glossary entries and terms.
 *
 * A slug over the limit loses its small words first (a, the, of, and ...),
 * then its last words, and is cut only at a hyphen, so the subject words at
 * the front survive. A slug that is already stored and is not being changed
 * is left alone: a new address is never made behind the editor's back.
 *
 * Redirects for a changed address are Rank Math's alone (the owner's rule of
 * 2026-12-09); the theme sends none. See inc/rank-math-redirects.php.
 *
 * @package BestOfIslam
 */

defined( 'ABSPATH' ) || exit;

/** The longest slug the theme allows. */
const BOI_SLUG_MAX = 60;

/**
 * Small words dropped first when a slug must be shortened.
 *
 * @return string[]
 */
function boi_slug_stop_words() {
	$words = array( 'a', 'an', 'the', 'and', 'or', 'of', 'to', 'in', 'on', 'at', 'for', 'with', 'from', 'by', 'as', 'is', 'are', 'was', 'were', 'be', 'its', 'that', 'this', 'into', 'than' );

	return (array) apply_filters( 'boi_slug_stop_words', $words );
}

/**
 * A slug cut to at most $max characters, keeping whole words.
 *
 * @param string $slug A sanitized slug.
 * @param int    $max  Longest result allowed.
 * @return string
 */
function boi_slug_fit( $slug, $max = BOI_SLUG_MAX ) {
	$slug = trim( (string) preg_replace( '/-+/', '-', strtolower( (string) $slug ) ), '-' );
	$max  = max( 1, (int) $max );

	if ( strlen( $slug ) <= $max ) {
		return $slug;
	}

	$words = explode( '-', $slug );
	$stop  = boi_slug_stop_words();
	$kept  = array();

	foreach ( $words as $i => $word ) {
		// The first word stays, so "the-" titles keep their sense when nothing else is cut.
		if ( 0 === $i || ! in_array( $word, $stop, true ) ) {
			$kept[] = $word;
		}
	}

	$out = '';

	foreach ( $kept as $word ) {
		$try = '' === $out ? $word : $out . '-' . $word;
		if ( strlen( $try ) > $max ) {
			break;
		}
		$out = $try;
	}

	if ( '' === $out ) {
		// One word longer than the limit: cut it, never inside a %-escape.
		$out = (string) preg_replace( '/%[0-9a-f]?$/i', '', substr( $kept[0], 0, $max ) );
	}

	return trim( $out, '-' );
}

/**
 * Whether a stored slug is being kept as it is.
 *
 * @param string $stored The slug on record, or ''.
 * @param string $wanted The slug asked for, before uniqueness.
 * @return bool
 */
function boi_slug_unchanged( $stored, $wanted ) {
	return '' !== (string) $stored && (string) $stored === (string) $wanted;
}

/**
 * Holds a post's unique slug to the limit, suffix included.
 *
 * @param string $slug          The unique slug WordPress chose.
 * @param int    $post_id       Post ID.
 * @param string $post_status   Post status.
 * @param string $post_type     Post type.
 * @param int    $post_parent   Parent ID.
 * @param string $original_slug The slug asked for.
 * @return string
 */
function boi_slug_limit_post( $slug, $post_id, $post_status, $post_type, $post_parent, $original_slug ) {
	static $busy = false;

	if ( $busy || strlen( (string) $slug ) <= BOI_SLUG_MAX ) {
		return $slug;
	}

	$type = get_post_type_object( $post_type );
	if ( ! $type || ! is_post_type_viewable( $type ) ) {
		return $slug;
	}

	if ( $post_id && boi_slug_unchanged( get_post_field( 'post_name', $post_id, 'raw' ), $original_slug ) ) {
		return $slug;
	}

	$busy = true;
	$new  = wp_unique_post_slug( boi_slug_fit( $original_slug ), $post_id, $post_status, $post_type, $post_parent );

	if ( strlen( $new ) > BOI_SLUG_MAX ) {
		// The collision suffix pushed it over: leave room for it.
		$new = wp_unique_post_slug( boi_slug_fit( $original_slug, BOI_SLUG_MAX - 4 ), $post_id, $post_status, $post_type, $post_parent );
	}
	$busy = false;

	return $new;
}
add_filter( 'wp_unique_post_slug', 'boi_slug_limit_post', 20, 6 );

/**
 * Holds a term's unique slug to the limit, suffix included.
 *
 * @param string $slug          The unique slug WordPress chose.
 * @param object $term          The term being saved.
 * @param string $original_slug The slug asked for.
 * @return string
 */
function boi_slug_limit_term( $slug, $term, $original_slug ) {
	static $busy = false;

	if ( $busy || strlen( (string) $slug ) <= BOI_SLUG_MAX ) {
		return $slug;
	}

	if ( ! empty( $term->term_id ) ) {
		$stored = get_term_field( 'slug', (int) $term->term_id );
		if ( ! is_wp_error( $stored ) && boi_slug_unchanged( $stored, $original_slug ) ) {
			return $slug;
		}
	}

	$busy = true;
	$new  = wp_unique_term_slug( boi_slug_fit( $original_slug ), $term );

	if ( strlen( $new ) > BOI_SLUG_MAX ) {
		$new = wp_unique_term_slug( boi_slug_fit( $original_slug, BOI_SLUG_MAX - 4 ), $term );
	}
	$busy = false;

	return $new;
}
add_filter( 'wp_unique_term_slug', 'boi_slug_limit_term', 20, 3 );

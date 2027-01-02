<?php
/**
 * An article's primary category.
 *
 * An article can stand in several categories, and one of them is primary. The
 * seed list names it in "category" and the others in "also". The sections
 * (listicle-topic) follow: the primary category's section first, then the
 * section of each other category.
 *
 * WordPress sorts an article's terms by name and marks none of them. One
 * filter here puts the primary term first, so every part of the site that
 * shows a single category or section (breadcrumbs, cards, the lead list, the
 * page graph, the social tags) shows the primary one (SSOT D91).
 *
 * @package BestOfIslam
 */

defined( 'ABSPATH' ) || exit;

/**
 * The post meta that holds the primary category. It is Rank Math's own key,
 * so its "Make primary" link in the editor sets the same choice.
 */
const BOI_PRIMARY_CATEGORY_META = 'rank_math_primary_category';

/**
 * The category slugs of a seed entry, the primary one first.
 *
 * @param array $listicle Seed entry.
 * @return string[]
 */
function boi_listicle_categories( $listicle ) {
	$topic   = isset( $listicle['topic'] ) ? $listicle['topic'] : '';
	$primary = ! empty( $listicle['category'] ) ? $listicle['category'] : boi_category_for_topic( $topic );
	$also    = isset( $listicle['also'] ) ? (array) $listicle['also'] : array();

	return array_values( array_unique( array_filter( array_merge( array( $primary ), $also ) ) ) );
}

/**
 * The slug of the section a seeded category belongs to, or ''.
 *
 * @param string $slug Category slug.
 * @return string
 */
function boi_section_of_category( $slug ) {
	$cats = boi_seed_categories();

	if ( ! empty( $cats[ $slug ]['parent'] ) ) {
		$slug = $cats[ $slug ]['parent'];
	}

	return isset( $cats[ $slug ]['topic'] ) ? (string) $cats[ $slug ]['topic'] : '';
}

/**
 * The section slugs of a seed entry, the primary one first.
 *
 * @param array $listicle Seed entry.
 * @return string[]
 */
function boi_listicle_sections( $listicle ) {
	$topic = isset( $listicle['topic'] ) ? $listicle['topic'] : '';
	$all   = array_map( 'boi_section_of_category', boi_listicle_categories( $listicle ) );

	return array_values( array_unique( array_filter( array_merge( array( $topic ), $all ) ) ) );
}

/**
 * The primary category the seed gives an article, by the article's slug.
 *
 * @param string $slug Article slug.
 * @return string Category slug, or ''.
 */
function boi_seeded_primary_category( $slug ) {
	static $map = null;

	if ( null === $map ) {
		$map = array();

		foreach ( boi_seed_listicles() as $listicle ) {
			$cats                       = boi_listicle_categories( $listicle );
			$map[ $listicle['slug'] ] = $cats ? $cats[0] : '';
		}
	}

	return isset( $map[ $slug ] ) ? $map[ $slug ] : '';
}

/**
 * Moves one term to the front of a list.
 *
 * @param WP_Term[] $terms Terms.
 * @param callable  $is    Tells whether a term is the one.
 * @return WP_Term[]
 */
function boi_term_first( $terms, $is ) {
	foreach ( $terms as $key => $term ) {
		if ( $is( $term ) ) {
			unset( $terms[ $key ] );
			array_unshift( $terms, $term );
			break;
		}
	}

	return array_values( $terms );
}

/**
 * Puts an article's primary category, and the section it belongs to, first.
 *
 * The category chosen in the editor comes before the seed's. A choice the
 * article no longer stands in is passed over.
 *
 * @param WP_Term[]|WP_Error $terms    Terms.
 * @param int                $post_id  Post identifier.
 * @param string             $taxonomy Taxonomy name.
 * @return WP_Term[]|WP_Error
 */
function boi_primary_term_first( $terms, $post_id, $taxonomy ) {
	if ( ! is_array( $terms ) || count( $terms ) < 2 || ! in_array( $taxonomy, array( 'category', 'listicle-topic' ), true ) ) {
		return $terms;
	}

	if ( 'listicle-topic' === $taxonomy ) {
		$cats = get_the_terms( $post_id, 'category' );
		$slug = is_array( $cats ) && $cats ? boi_section_of_category( reset( $cats )->slug ) : '';

		return boi_term_first(
			$terms,
			static function ( $term ) use ( $slug ) {
				return $term->slug === $slug;
			}
		);
	}

	$chosen = (int) get_post_meta( $post_id, BOI_PRIMARY_CATEGORY_META, true );

	if ( ! in_array( $chosen, array_map( 'intval', wp_list_pluck( $terms, 'term_id' ) ), true ) ) {
		$chosen = 0;
	}

	$seeded = $chosen ? '' : boi_seeded_primary_category( (string) get_post_field( 'post_name', $post_id ) );

	return boi_term_first(
		$terms,
		static function ( $term ) use ( $chosen, $seeded ) {
			return $chosen ? (int) $term->term_id === $chosen : $term->slug === $seeded;
		}
	);
}
add_filter( 'get_the_terms', 'boi_primary_term_first', 10, 3 );

/**
 * Whether one of these sections is an article's primary section.
 *
 * @param WP_Post $post Article.
 * @param int[]   $ids  Section term identifiers.
 * @return bool
 */
function boi_is_primary_section( $post, $ids ) {
	$terms = get_the_terms( $post, 'listicle-topic' );

	return is_array( $terms ) && $terms && in_array( (int) reset( $terms )->term_id, array_map( 'intval', $ids ), true );
}

/**
 * Records the theme's primary category on a post it has just filed. A choice
 * the owner made in the editor since then stays.
 *
 * @param int   $post_id Post identifier.
 * @param int   $primary Category term identifier.
 * @param int[] $target  Every category of the post.
 * @return void
 */
function boi_record_primary_category( $post_id, $primary, $target ) {
	$stored = (int) get_post_meta( $post_id, BOI_PRIMARY_CATEGORY_META, true );
	$ours   = (int) get_post_meta( $post_id, '_boi_seed_primary', true );

	if ( ! $ours || $stored === $ours || ! in_array( $stored, $target, true ) ) {
		update_post_meta( $post_id, BOI_PRIMARY_CATEGORY_META, $primary );
	}

	update_post_meta( $post_id, '_boi_seed_primary', $primary );
}

/**
 * The section line over a title names the primary section alone.
 *
 * @param string[] $links Links to an article's sections, the primary first.
 * @return string[]
 */
function boi_primary_section_link( $links ) {
	return array_slice( (array) $links, 0, 1 );
}
add_filter( 'term_links-listicle-topic', 'boi_primary_section_link' );

/**
 * In the "Filed under" line, a category that mirrors a section links to the
 * section, which is the archive search engines index.
 *
 * @param string[] $links Links to an article's categories.
 * @return string[]
 */
function boi_category_links_to_sections( $links ) {
	foreach ( boi_seed_categories() as $slug => $cat ) {
		$term  = empty( $cat['parent'] ) ? get_term_by( 'slug', $slug, 'category' ) : false;
		$topic = $term ? boi_topic_for_category( $term ) : null;
		$from  = $topic ? get_term_link( $term ) : '';
		$to    = $topic ? get_term_link( $topic ) : '';

		if ( $from && $to && ! is_wp_error( $from ) && ! is_wp_error( $to ) ) {
			$links = str_replace( 'href="' . esc_url( $from ) . '"', 'href="' . esc_url( $to ) . '"', $links );
		}
	}

	return $links;
}
add_filter( 'term_links-category', 'boi_category_links_to_sections' );

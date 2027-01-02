<?php
/**
 * /llms.txt (1.166.0): a Markdown summary of the site for language models,
 * after the proposal at llmstxt.org: an H1 with the site's name, a quoted
 * summary, then its main pages and every published article, grouped by
 * category, as links. A PageSpeed report of 2026-12-01 found the address
 * timing out, since WordPress answered it with a full 404 page.
 *
 * The file is built from the database, cached for twelve hours and rebuilt
 * when a post is saved. Unlisted articles are left out. A physical llms.txt
 * at the site's root is served by the web server first and wins.
 *
 * @package BestOfIslam
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Whether this request is for /llms.txt at the site's root.
 *
 * @return bool
 */
function boi_llms_requested() {
	$path = (string) wp_parse_url( (string) ( $_SERVER['REQUEST_URI'] ?? '' ), PHP_URL_PATH ); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput
	$home = (string) wp_parse_url( home_url( '/' ), PHP_URL_PATH );

	return untrailingslashit( $home ) . '/llms.txt' === $path;
}

/**
 * The Markdown text of /llms.txt.
 *
 * @return string
 */
function boi_llms_text() {
	$cached = get_transient( 'boi_llms_txt' );
	if ( is_string( $cached ) && '' !== $cached ) {
		return $cached;
	}

	$clean = function ( $s ) {
		return trim( preg_replace( '/\s+/', ' ', wp_strip_all_tags( html_entity_decode( (string) $s, ENT_QUOTES, 'UTF-8' ) ) ) );
	};

	$out   = array( '# ' . $clean( get_bloginfo( 'name' ) ), '' );
	$about = $clean( get_bloginfo( 'description' ) );
	if ( '' !== $about ) {
		$out[] = '> ' . $about;
		$out[] = '';
	}
	$out[] = 'Articles that answer objections to Islam from the Quran, the hadith and the historical record, each with numbered notes to its sources, and a glossary of Islamic terms.';
	$out[] = '';

	$pages = array();
	$list = array();
	foreach ( array( 'about', 'frequently-asked-questions', 'sources-and-standards', 'glossary', 'sitemap' ) as $slug ) {
		$list[] = get_page_by_path( $slug );
	}
	foreach ( array_filter( $list ) as $page ) {
		if ( 'publish' === $page->post_status ) {
			$pages[] = '- [' . $clean( get_the_title( $page ) ) . '](' . get_permalink( $page ) . ')';
		}
	}
	if ( $pages ) {
		$out[] = '## Pages';
		$out[] = '';
		$out   = array_merge( $out, $pages );
		$out[] = '';
	}

	$hidden = function_exists( 'boi_unlisted_ids' ) ? array_map( 'intval', (array) boi_unlisted_ids() ) : array();
	foreach ( get_categories( array( 'hide_empty' => true ) ) as $cat ) {
		$posts = get_posts(
			array(
				'post_type'        => 'post',
				'post_status'      => 'publish',
				'cat'              => $cat->term_id,
				'numberposts'      => -1,
				'orderby'          => 'title',
				'order'            => 'ASC',
				'post__not_in'     => $hidden,
				'suppress_filters' => false,
			)
		);
		// Each article once, under its primary category.
		$posts = array_filter(
			$posts,
			static function ( $post ) use ( $cat ) {
				$cats = get_the_category( $post->ID );
				return $cats && (int) $cats[0]->term_id === (int) $cat->term_id;
			}
		);
		if ( ! $posts ) {
			continue;
		}
		$out[] = '## ' . $clean( $cat->name );
		$out[] = '';
		foreach ( $posts as $post ) {
			$line = '- [' . $clean( get_the_title( $post ) ) . '](' . get_permalink( $post ) . ')';
			$desc = $clean( has_excerpt( $post ) ? $post->post_excerpt : '' );
			$out[] = '' === $desc ? $line : $line . ': ' . $desc;
		}
		$out[] = '';
	}

	$text = implode( "\n", $out );
	set_transient( 'boi_llms_txt', $text, 12 * HOUR_IN_SECONDS );

	return $text;
}

/**
 * Answers /llms.txt before WordPress looks for a post.
 *
 * @return void
 */
function boi_llms_serve() {
	if ( is_admin() || ! boi_llms_requested() ) {
		return;
	}

	// The AI Discovery Files plugin has its own /llms.txt. Until 1.246.0 this
	// one answered whenever the plugin's cache was empty, so the address gave
	// two different files by turns.
	if ( function_exists( 'boi_ai_plugin_serves_llms' ) && boi_ai_plugin_serves_llms() ) {
		return;
	}

	status_header( 200 );
	header( 'Content-Type: text/markdown; charset=utf-8' );
	header( 'X-Robots-Tag: noindex' );
	header( 'Cache-Control: public, max-age=3600' );
	echo boi_llms_text(); // phpcs:ignore WordPress.Security.EscapeOutput -- Markdown built from escaped titles and URLs.
	exit;
}
add_action( 'init', 'boi_llms_serve', 1 );

/**
 * Rebuilds the file after any post is saved or deleted.
 *
 * @return void
 */
function boi_llms_flush() {
	delete_transient( 'boi_llms_txt' );
}
add_action( 'save_post', 'boi_llms_flush' );
add_action( 'deleted_post', 'boi_llms_flush' );

<?php
/**
 * Article features.
 *
 * Reading time, related pieces, share links, an author card, and a featured
 * lead for the front page. All render server-side; none needs JavaScript.
 *
 * @package BestOfIslam
 */

defined( 'ABSPATH' ) || exit;

/**
 * Registers the feature blocks.
 *
 * @return void
 */
function boi_register_feature_blocks() {
	$blocks = array(
		'reading-time'  => 'boi_render_reading_time',
		'related'       => 'boi_render_related',
		'share'         => 'boi_render_share',
		'author-card'   => 'boi_render_author_card',
		'featured-lead' => 'boi_render_featured_lead',
	);

	foreach ( $blocks as $name => $callback ) {
		register_block_type( 'bestofislam/' . $name, array( 'render_callback' => $callback ) );
	}
}
add_action( 'init', 'boi_register_feature_blocks' );

/**
 * Estimates reading time at 220 words a minute.
 *
 * @return string
 */
function boi_render_reading_time() {
	$post = get_post();

	if ( ! $post ) {
		return '';
	}

	$words   = str_word_count( wp_strip_all_tags( strip_shortcodes( $post->post_content ) ) );
	$minutes = max( 1, (int) round( $words / 220 ) );

	return sprintf(
		'<span class="boi-reading-time">%s</span>',
		esc_html( sprintf( /* translators: %d: minutes. */ _n( '%d min read', '%d min read', $minutes, 'bestofislam' ), $minutes ) )
	);
}

/**
 * The related-articles map, slug to slugs, from inc/related-articles.json.
 *
 * @return array
 */
function boi_related_map() {
	static $map = null;

	if ( null === $map ) {
		$path = BOI_DIR . '/inc/related-articles.json';
		$raw  = file_exists( $path ) ? file_get_contents( $path ) : ''; // phpcs:ignore WordPress.WP.AlternativeFunctions
		$map  = json_decode( (string) $raw, true );
		$map  = is_array( $map ) ? $map : array();
	}

	return $map;
}

/**
 * Renders the Keep reading list: up to six related articles, each linked by
 * its title. The grid sets three to a row, so the list is cut to a multiple
 * of three; a list shortened by an unlisted article never leaves a row with a
 * gap in it.
 *
 * @return string
 */
function boi_render_related() {
	$post_id = get_the_ID();
	$post    = get_post( $post_id );
	$related = array();

	// The curated list: articles that share glossary terms, then the section
	// (bin/build-related.py). A new article not in it falls back to its section.
	$map = boi_related_map();

	if ( $post && isset( $map[ $post->post_name ] ) ) {
		foreach ( $map[ $post->post_name ] as $slug ) {
			$item = get_page_by_path( $slug, OBJECT, 'post' );

			if ( $item && 'publish' === $item->post_status && ( ! function_exists( 'boi_is_unlisted' ) || ! boi_is_unlisted( $item ) ) ) {
				$related[] = $item;
			}
		}
	}

	if ( empty( $related ) ) {
		$terms = get_the_terms( $post_id, 'listicle-topic' );

		if ( ! $terms || is_wp_error( $terms ) ) {
			return '';
		}

		$related = get_posts(
			array(
				'post_type'      => 'post',
				'posts_per_page' => 6,
				'post__not_in'   => array( $post_id ),
				'tax_query'      => array(
					array(
						'taxonomy' => 'listicle-topic',
						'field'    => 'term_id',
						'terms'    => wp_list_pluck( $terms, 'term_id' ),
					),
				),
			)
		);
	}

	if ( empty( $related ) ) {
		return '';
	}

	$related = array_slice( $related, 0, 6 );

	if ( count( $related ) > 3 ) {
		$related = array_slice( $related, 0, count( $related ) - count( $related ) % 3 );
	}

	$items = '';

	foreach ( $related as $item ) {
		$thumb = boi_list_thumbnail( $item );

		$items .= sprintf(
			'<li class="boi-related__item">%1$s<a class="boi-related__link" href="%2$s">%3$s</a></li>',
			$thumb,
			esc_url( get_permalink( $item ) ),
			esc_html( get_the_title( $item ) )
		);
	}

	return sprintf(
		'<section class="boi-related" aria-labelledby="boi-related-heading"><h2 id="boi-related-heading" class="boi-related__heading">%1$s</h2><ul class="boi-related__list">%2$s</ul></section>',
		esc_html__( 'Keep reading', 'bestofislam' ),
		$items
	);
}

/**
 * The address of Google's source preferences tool for this site: the
 * deeplink Google offers publishers, which takes a reader straight to the
 * site in "Preferred sources" (https://www.google.com/preferences/source).
 * Only a whole domain or subdomain can be chosen there, so a site installed
 * in a subfolder gets no link.
 *
 * @return string The address, or '' when the site is not eligible.
 */
function boi_preferred_source_url() {
	$home = wp_parse_url( home_url( '/' ) );
	$host = isset( $home['host'] ) ? strtolower( $home['host'] ) : '';
	$path = isset( $home['path'] ) ? trim( $home['path'], '/' ) : '';

	if ( '' === $host || '' !== $path || 'localhost' === $host || false === strpos( $host, '.' )
		|| false !== filter_var( trim( $host, '[]' ), FILTER_VALIDATE_IP ) ) {
		return '';
	}

	$host = preg_replace( '/^www\./', '', $host );

	return 'https://www.google.com/preferences/source?q=' . rawurlencode( $host );
}

/**
 * Google's G, as an inline SVG: four paths, no file and no remote request.
 * It marks the preferred-source link as Google's, at the owner's request.
 *
 * @return string The mark, hidden from screen readers.
 */
function boi_google_g() {
	return '<span class="boi-psource__g" aria-hidden="true"><svg viewBox="0 0 48 48" width="18" height="18" focusable="false">'
		. '<path fill="#EA4335" d="M24 9.5c3.54 0 6.71 1.22 9.21 3.6l6.85-6.85C35.9 2.38 30.47 0 24 0 14.62 0 6.51 5.38 2.56 13.22l7.98 6.19C12.43 13.72 17.74 9.5 24 9.5z"/>'
		. '<path fill="#4285F4" d="M46.98 24.55c0-1.57-.15-3.09-.38-4.55H24v9.02h12.94c-.58 2.96-2.26 5.48-4.78 7.18l7.73 6c4.51-4.18 7.09-10.36 7.09-17.65z"/>'
		. '<path fill="#FBBC05" d="M10.53 28.59c-.48-1.45-.76-2.99-.76-4.59s.27-3.14.76-4.59l-7.98-6.19C.92 16.46 0 20.12 0 24c0 3.88.92 7.54 2.56 10.78l7.97-6.19z"/>'
		. '<path fill="#34A853" d="M24 48c6.48 0 11.93-2.13 15.89-5.81l-7.73-6c-2.15 1.45-4.92 2.3-8.16 2.3-6.26 0-11.57-4.22-13.47-9.91l-7.98 6.19C6.51 42.62 14.62 48 24 48z"/>'
		. '</svg></span>';
}

/**
 * The invitation to add the site as a preferred source on Google: a short
 * link in the theme's own style, led by Google's G, with no Google script
 * and no tracking. It follows Google's deeplink method; the theme loads no
 * remote assets. The full wording is in the title and for screen readers.
 *
 * @param string $class Extra class for the wrapper.
 * @return string Empty when the switch is off or the site is not eligible.
 */
function boi_render_preferred_source( $class = '' ) {
	$options = boi_get_options();
	$url     = boi_preferred_source_url();

	if ( '' === $url || ( isset( $options['preferred_source'] ) && empty( $options['preferred_source'] ) ) ) {
		return '';
	}

	return sprintf(
		'<p class="boi-psource%1$s"><a class="boi-psource__link" href="%2$s" rel="noopener" target="_blank" title="%3$s">%4$s<span>%5$s</span><span class="screen-reader-text"> %6$s</span></a></p>',
		'' !== $class ? ' ' . esc_attr( $class ) : '',
		esc_url( $url ),
		esc_attr(
			sprintf(
				/* translators: %s: site name. */
				__( 'Add %s as a preferred source on Google', 'bestofislam' ),
				wp_strip_all_tags( get_bloginfo( 'name', 'display' ) )
			)
		),
		boi_google_g(),
		esc_html__( 'Add as preferred source', 'bestofislam' ),
		esc_html__( 'on Google', 'bestofislam' )
	);
}

/**
 * Renders plain share links. No scripts, no tracking.
 *
 * @return string
 */
function boi_render_share() {
	$url   = rawurlencode( get_permalink() );
	$title = rawurlencode( wp_strip_all_tags( get_the_title() ) );

	$links = array(
		array( 'x', 'X', 'https://x.com/intent/post?url=' . $url . '&text=' . $title ),
		array( 'facebook', 'Facebook', 'https://www.facebook.com/sharer/sharer.php?u=' . $url ),
		array( 'whatsapp', 'WhatsApp', 'https://wa.me/?text=' . $title . '%20' . $url ),
		array( 'telegram', 'Telegram', 'https://t.me/share/url?url=' . $url . '&text=' . $title ),
		array( 'email', __( 'Email', 'bestofislam' ), 'mailto:?subject=' . $title . '&body=' . $url ),
	);

	$items = '';

	foreach ( $links as $link ) {
		$items .= sprintf(
			'<a class="boi-share__link" href="%1$s" rel="noopener nofollow" target="_blank" aria-label="%2$s" title="%2$s">%3$s</a>',
			esc_url( $link[2] ),
			esc_attr( 'email' === $link[0] ? __( 'Share by email', 'bestofislam' ) : sprintf( /* translators: %s: network name. */ __( 'Share on %s', 'bestofislam' ), $link[1] ) ),
			boi_icon( $link[0] )
		);
	}

	// On a post the preferred-source link closes the same row, so the two
	// ways of following the site sit together; on a narrow screen it wraps.
	return sprintf(
		'<div class="boi-share"><span class="boi-share__label">%1$s</span>%2$s%3$s</div>',
		esc_html__( 'Share', 'bestofislam' ),
		$items,
		is_singular( 'post' ) ? boi_render_preferred_source( 'boi-psource--share' ) : ''
	);
}

/**
 * Renders the author card beneath a post.
 *
 * @return string
 */
function boi_render_author_card() {
	$post = get_post();

	if ( ! $post ) {
		return '';
	}

	$id   = (int) $post->post_author;
	$bio  = get_the_author_meta( 'description', $id );
	$name = get_the_author_meta( 'display_name', $id );

	return sprintf(
		'<aside class="boi-author"><div class="boi-author__avatar">%1$s</div><div class="boi-author__body"><p class="boi-author__label">%2$s</p><p class="boi-author__name"><a href="%3$s">%4$s</a></p>%5$s</div></aside>',
		get_avatar( $id, 72 ),
		esc_html__( 'Written by', 'bestofislam' ),
		esc_url( get_author_posts_url( $id ) ),
		esc_html( $name ),
		'' !== $bio ? '<p class="boi-author__bio">' . esc_html( $bio ) . '</p>' : ''
	);
}

/**
 * A lead image: the featured image at the large size, or the bundled
 * fallback. The lead image is the largest thing above the fold, whether it is
 * an attachment or the bundled fallback: never lazy, fetched first. The front
 * page's featured lead and the lead and list (inc/lead-list.php) share it.
 *
 * @param WP_Post $post  Post.
 * @param string  $sizes The sizes attribute for the layout the image sits in.
 * @param array   $attr  Further image attributes.
 * @return string
 */
function boi_lead_image( $post, $sizes, $attr = array() ) {
	$attr  = array_merge( $attr, array( 'sizes' => $sizes ) );
	$thumb = get_the_post_thumbnail( $post, 'large', $attr );

	if ( '' === $thumb ) {
		$thumb = boi_featured_image_fallback( '', $post->ID, 0, 'large', $attr );
	}

	if ( false !== strpos( $thumb, ' loading="lazy"' ) ) {
		$thumb = str_replace( ' loading="lazy"', '', $thumb );
	}
	if ( false === strpos( $thumb, 'fetchpriority=' ) ) {
		$thumb = preg_replace( '/<img\b/', '<img fetchpriority="high"', $thumb, 1 );
	}

	return $thumb;
}

/**
 * A list thumbnail: the featured image at the medium-large size, lazy, or the
 * bundled fallback. "Keep reading" and the lead and list share it.
 *
 * @param WP_Post $item Post.
 * @param array   $attr Further image attributes.
 * @return string
 */
function boi_list_thumbnail( $item, $attr = array() ) {
	$thumb = get_the_post_thumbnail( $item, 'medium_large', array_merge( array( 'loading' => 'lazy' ), $attr ) );

	if ( '' === $thumb ) {
		$thumb = boi_featured_image_fallback( '', $item->ID, 0, '', $attr );
	}

	return $thumb;
}

/**
 * Lazy-loads the card below the homepage hero. When both show the same photo,
 * the card requests the exact rendition the hero already uses at that width.
 *
 * @param WP_Post $post  Post.
 * @param string  $sizes Sizes for a card with its own image.
 * @return string
 */
function boi_home_featured_image( $post, $sizes ) {
	$attr = array( 'loading' => 'lazy', 'fetchpriority' => false );
	$hero = boi_hero_image();

	if ( ! $hero || (int) $post->ID !== $hero['post_id'] ) {
		$attr['sizes'] = $sizes;
		return get_the_post_thumbnail( $post, 'large', $attr );
	}

	$attr['srcset'] = $hero['large'];
	$thumb = get_the_post_thumbnail( $post, 'full', $attr );

	if ( $hero['small'] === $hero['large'] ) {
		return $thumb;
	}

	return sprintf( '<picture><source media="(max-width: 781px)" srcset="%s">%s</picture>', esc_url( $hero['small'] ), $thumb );
}

/**
 * Renders the most recent piece as a wide lead card on the front page.
 *
 * @return string
 */
function boi_render_featured_lead() {
	$posts = get_posts(
		array(
			'post_type'      => 'post',
			'posts_per_page' => 1,
		)
	);

	if ( empty( $posts ) ) {
		return '';
	}

	$post  = $posts[0];
	$terms = get_the_terms( $post->ID, 'listicle-topic' );
	$term  = ( $terms && ! is_wp_error( $terms ) ) ? $terms[0] : null;
	$sizes = '(max-width: 781px) calc(100vw - 4rem), (max-width: 1280px) calc(50vw - 3rem), 610px';
	$thumb = is_front_page() ? boi_home_featured_image( $post, $sizes ) : boi_lead_image( $post, $sizes );

	return sprintf(
		'<article class="boi-lead alignwide">
			<div class="boi-lead__media">%1$s</div>
			<div class="boi-lead__body">
				%2$s
				<h2 class="boi-lead__title"><a href="%3$s">%4$s</a></h2>
				<p class="boi-lead__excerpt">%5$s</p>
				<a class="boi-lead__cta" href="%3$s">%6$s<span class="screen-reader-text">: %4$s</span></a>
			</div>
		</article>',
		$thumb,
		$term ? sprintf( '<a class="boi-lead__kicker" href="%1$s">%2$s</a>', esc_url( get_term_link( $term ) ), esc_html( $term->name ) ) : '',
		esc_url( get_permalink( $post ) ),
		esc_html( get_the_title( $post ) ),
		esc_html( wp_strip_all_tags( get_the_excerpt( $post ) ) ),
		esc_html__( 'Read the argument', 'bestofislam' )
	);
}

/**
 * Registers the front-page modules that do not depend on post count.
 *
 * @return void
 */
function boi_register_front_modules() {
	register_block_type( 'bestofislam/reflections-strip', array( 'render_callback' => 'boi_render_reflections_strip' ) );
	register_block_type( 'bestofislam/mission', array( 'render_callback' => 'boi_render_mission' ) );
	register_block_type( 'bestofislam/follow', array( 'render_callback' => 'boi_render_follow' ) );
}
add_action( 'init', 'boi_register_front_modules' );

/**
 * Renders the three most recent Reflections, or nothing if there are none.
 *
 * @return string
 */
function boi_render_reflections_strip() {
	$posts = get_posts(
		array(
			'post_type'      => 'post',
			'posts_per_page' => 3,
			'meta_query'     => array(
				array(
					'key'     => BOI_LISTICLE_META,
					'compare' => 'NOT EXISTS',
				),
			),
		)
	);

	if ( empty( $posts ) ) {
		return '';
	}

	$items = '';

	foreach ( $posts as $post ) {
		$items .= sprintf(
			'<li class="boi-strip__item"><a href="%1$s"><span class="boi-strip__title">%2$s</span><span class="boi-strip__date">%3$s</span></a></li>',
			esc_url( get_permalink( $post ) ),
			esc_html( get_the_title( $post ) ),
			esc_html( get_the_date( '', $post ) )
		);
	}

	return boi_add_heading_icon( sprintf(
		'<section class="boi-strip alignwide"><div class="boi-strip__head"><h2 class="boi-eyebrow">%1$s</h2><a class="boi-strip__more" href="%2$s">%3$s</a></div><ul class="boi-strip__list">%4$s</ul></section>',
		esc_html__( 'Reflections', 'bestofislam' ),
		esc_url( get_permalink( get_option( 'page_for_posts' ) ) ),
		esc_html__( 'All reflections', 'bestofislam' ),
		$items
	) );
}

/**
 * Renders the mission band.
 *
 * @return string
 */
function boi_render_mission() {
	$about = get_page_by_path( 'about', OBJECT, 'page' );

	return sprintf(
		'<section class="boi-mission alignwide">
			<div class="boi-mission__inner">
				<p class="boi-mission__label">%1$s</p>
				<h2 class="boi-mission__title">%2$s</h2>
				<p class="boi-mission__text">%3$s</p>
				%4$s
			</div>
		</section>',
		esc_html__( 'What this site is for', 'bestofislam' ),
		esc_html__( 'Every objection stated in its own terms, then answered from the sources.', 'bestofislam' ),
		esc_html__( 'Best of Islam takes the arguments made against Islam seriously enough to quote them accurately, and answers them from the Quran, the hadith, the historical record and the scholarly tradition. Each piece is a ranked list: one objection per entry, one answer per objection, with the sources named.', 'bestofislam' ),
		$about ? sprintf( '<a class="boi-mission__cta" href="%1$s">%2$s</a>', esc_url( get_permalink( $about ) ), esc_html__( 'About the site', 'bestofislam' ) ) : ''
	);
}

/**
 * Renders follow links: RSS, plus any channels set in the theme options.
 *
 * @return string
 */
function boi_render_follow() {
	$items = '';

	foreach ( boi_follow_links() as $link ) {
		$items .= sprintf(
			'<a class="boi-follow__link" href="%1$s" rel="%2$s">%3$s<span>%4$s</span></a>',
			esc_url( $link[2] ),
			'mastodon' === $link[0] ? 'me noopener' : 'noopener',
			boi_icon( $link[0] ),
			esc_html( $link[1] )
		);
	}

	return boi_add_heading_icon( sprintf(
		'<section class="boi-follow alignwide"><h2 class="boi-eyebrow">%1$s</h2><p class="boi-follow__text">%2$s</p><div class="boi-follow__links">%3$s</div>%4$s</section>',
		esc_html__( 'Follow', 'bestofislam' ),
		esc_html__( 'New pieces are published as they are finished. Follow wherever suits you.', 'bestofislam' ),
		$items,
		boi_icon_credit() . boi_render_preferred_source( 'boi-psource--follow' )
	) );
}

/**
 * Registers the footer notice.
 *
 * @return void
 */
function boi_register_footer_notice() {
	register_block_type( 'bestofislam/footer-notice', array( 'render_callback' => 'boi_render_footer_notice' ) );
}
add_action( 'init', 'boi_register_footer_notice' );

/**
 * The notice at the foot of every page: the current year and site name, the
 * terms on which articles may be quoted, the source of the images, and a
 * link back to the top. The year is rendered at request time, so it never
 * goes stale.
 *
 * @return string
 */
function boi_render_footer_notice() {
	$sources = get_page_by_path( 'sources-and-standards', OBJECT, 'page' );

	$images = $sources
		? sprintf(
			/* translators: %s: link to the Sources and standards page. */
			esc_html__( 'Images are free to use, credited on each page and in %s.', 'bestofislam' ),
			'<a href="' . esc_url( get_permalink( $sources ) ) . '">' . esc_html__( 'Sources and standards', 'bestofislam' ) . '</a>'
		)
		: esc_html__( 'Images are free to use and credited on each page.', 'bestofislam' );

	return sprintf(
		'<div class="boi-notice"><p class="boi-notice__text">%1$s %2$s %3$s</p><a class="boi-notice__top" href="#top">%4$s</a></div>',
		esc_html( sprintf( /* translators: 1: year, 2: site name. */ __( '© %1$s %2$s.', 'bestofislam' ), wp_date( 'Y' ), get_bloginfo( 'name' ) ) ),
		esc_html__( 'Articles may be quoted with attribution and a link.', 'bestofislam' ),
		$images,
		esc_html__( 'Back to top', 'bestofislam' )
	);
}

/**
 * Gives the page an anchor for the Back to top link.
 *
 * @return void
 */
function boi_top_anchor() {
	echo '<span id="top" class="screen-reader-text"></span>';
}
add_action( 'wp_body_open', 'boi_top_anchor' );

/**
 * The floating Back to top button. It stays hidden until assets/js/back-to-top.js
 * shows it on a long page, so without the script nothing is shown.
 *
 * @return void
 */
function boi_render_back_to_top() {
	printf(
		'<a class="boi-totop" href="#top" hidden aria-label="%1$s"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M12 19V5M5 12l7-7 7 7"/></svg></a>',
		esc_attr__( 'Back to top', 'bestofislam' )
	);
}
add_action( 'wp_footer', 'boi_render_back_to_top' );

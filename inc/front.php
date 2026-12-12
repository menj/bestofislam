<?php
/**
 * Front-page modules.
 *
 * The front page is a sequence of full-bleed bands, each with one job, in the
 * manner of the Abrahamic theme. Every module here renders from live data, so
 * the page fills as the archive grows and never shows a hard-coded count.
 *
 * @package BestOfIslam
 */

defined( 'ABSPATH' ) || exit;

/**
 * Registers the front-page blocks.
 *
 * @return void
 */
function boi_register_front_blocks() {
	$blocks = array(
		'hero-stack'   => 'boi_render_hero_stack',
		'stats'        => 'boi_render_stats',
		'picks'        => 'boi_render_picks',
		'objections'   => 'boi_render_objections',
		'start-here'   => 'boi_render_start_here',
		'html-sitemap' => 'boi_render_html_sitemap',
	);

	foreach ( $blocks as $name => $callback ) {
		register_block_type( 'bestofislam/' . $name, array( 'render_callback' => $callback ) );
	}
}
add_action( 'init', 'boi_register_front_blocks' );

/**
 * The first three entries of a listicle, as hero cards.
 *
 * @param WP_Post $post Listicle.
 * @return array{title: string, url: string, cards: array}|null
 */
function boi_hero_stack_set( $post ) {
	$entries = array();

	foreach ( boi_find_listicles( parse_blocks( $post->post_content ) ) as $listicle ) {
		foreach ( $listicle['innerBlocks'] as $inner ) {
			if ( 'bestofislam/entry' === $inner['blockName'] && ! empty( $inner['attrs']['title'] ) ) {
				$entries[] = $inner['attrs'];
			}

			if ( count( $entries ) >= 3 ) {
				break 2;
			}
		}
	}

	if ( count( $entries ) < 3 ) {
		return null;
	}

	$url   = get_permalink( $post );
	$cards = array();

	foreach ( $entries as $entry ) {
		$cards[] = array(
			'href'  => $url . '#' . boi_entry_anchor( $entry ),
			'title' => wp_strip_all_tags( $entry['title'] ),
		);
	}

	$set = array(
		'title' => get_the_title( $post ),
		'url'   => $url,
		'cards' => $cards,
	);

	// The background changes with the cards, to the article's own image.
	$image = boi_hero_image_for( $post );

	if ( $image && '' !== $image['source'] ) {
		$set['img'] = array(
			'large'  => $image['large'],
			'small'  => $image['small'],
			'credit' => sprintf( /* translators: 1: artist, 2: licence. */ __( 'Background: %1$s. %2$s,', 'bestofislam' ), $image['artist'], $image['licence'] ),
			'source' => $image['source'],
		);
	}

	return $set;
}

/**
 * The listicles the hero cycles through: the opening of the reading order,
 * then a changing selection of other published listicles. Cached for an hour,
 * so the selection changes through the day.
 *
 * @return array[] Sets from boi_hero_stack_set().
 */
function boi_hero_stack_sets() {
	$cached = get_transient( 'boi_hero_sets' );

	if ( is_array( $cached ) && $cached ) {
		return $cached;
	}

	$posts = array();

	if ( function_exists( 'boi_reading_positions' ) ) {
		foreach ( array_keys( boi_reading_positions() ) as $slug ) {
			$candidate = get_page_by_path( $slug, OBJECT, 'post' );

			if ( $candidate && 'publish' === $candidate->post_status && ! boi_is_unlisted( $candidate ) ) {
				$posts[ $candidate->ID ] = $candidate;
				break;
			}
		}
	}

	$more = get_posts(
		array(
			'post_type'      => 'post',
			'post_status'    => 'publish',
			'posts_per_page' => 12,
			'orderby'        => 'rand',
			'meta_query'     => array(
				array(
					'key'     => BOI_LISTICLE_META,
					'compare' => 'EXISTS',
				),
			),
		)
	);

	foreach ( $more as $candidate ) {
		if ( ! isset( $posts[ $candidate->ID ] ) && ! boi_is_unlisted( $candidate ) ) {
			$posts[ $candidate->ID ] = $candidate;
		}
	}

	$sets = array();

	foreach ( $posts as $post ) {
		$set = boi_hero_stack_set( $post );

		if ( $set ) {
			$sets[] = $set;
		}

		if ( count( $sets ) >= 8 ) {
			break;
		}
	}

	if ( $sets ) {
		set_transient( 'boi_hero_sets', $sets, HOUR_IN_SECONDS );
	}

	return $sets;
}

/**
 * Hero visual: the first three entries of a listicle, stacked as numbered
 * cards, so the format shows before the reader has scrolled. The first set
 * is rendered here; assets/js/hero-stack.js cycles through the others, which
 * travel in a data attribute.
 *
 * @return string
 */
function boi_render_hero_stack() {
	$sets = boi_hero_stack_sets();

	if ( ! $sets ) {
		return '';
	}

	$cards = '';

	foreach ( $sets[0]['cards'] as $i => $card ) {
		$cards .= sprintf(
			'<a class="boi-stack__card" href="%1$s" style="--i:%2$d"><span class="boi-stack__num">%3$s</span><span class="boi-stack__title">%4$s</span></a>',
			esc_url( $card['href'] ),
			(int) $i,
			esc_html( number_format_i18n( $i + 1 ) ),
			esc_html( $card['title'] )
		);
	}

	return sprintf(
		'<div class="boi-stack" data-sets="%5$s" aria-live="polite"><p class="boi-stack__from">%1$s <a href="%2$s">%3$s</a></p>%4$s</div>',
		esc_html__( 'From', 'bestofislam' ),
		esc_url( $sets[0]['url'] ),
		esc_html( $sets[0]['title'] ),
		$cards,
		esc_attr( wp_json_encode( $sets ) )
	);
}

/**
 * Counts published listicles, entries and sections. Cached for twelve hours
 * and cleared whenever a post is saved.
 *
 * @return array
 */
function boi_site_counts() {
	$cached = get_transient( 'boi_site_counts' );

	if ( is_array( $cached ) ) {
		return $cached;
	}

	$ids = get_posts(
		array(
			'post_type'      => 'post',
			'post_status'    => 'publish',
			'posts_per_page' => -1,
			'fields'         => 'ids',
		)
	);

	$entries   = 0;
	$listicles = 0;

	foreach ( $ids as $id ) {
		$n = substr_count( (string) get_post_field( 'post_content', $id ), '<!-- wp:bestofislam/entry ' );

		if ( $n > 0 ) {
			++$listicles;
			$entries += $n;
		}
	}

	$sections = get_terms(
		array(
			'taxonomy'   => 'listicle-topic',
			'hide_empty' => false,
			'parent'     => 0,
			'fields'     => 'count',
		)
	);

	$counts = array(
		'pieces'   => count( $ids ),
		'lists'    => $listicles,
		'entries'  => $entries,
		'sections' => is_wp_error( $sections ) ? 0 : (int) $sections,
	);

	set_transient( 'boi_site_counts', $counts, 12 * HOUR_IN_SECONDS );

	return $counts;
}

/**
 * Clears the counts cache.
 *
 * @return void
 */
function boi_flush_site_counts() {
	delete_transient( 'boi_site_counts' );
	delete_transient( 'boi_auto_picks' );
	delete_transient( 'boi_hero_sets' );
	delete_transient( 'boi_reading_urls' );
}
add_action( 'save_post_post', 'boi_flush_site_counts' );
add_action( 'deleted_post', 'boi_flush_site_counts' );
// The section total counts top-level terms, so changing the terms changes it.
add_action( 'created_listicle-topic', 'boi_flush_site_counts' );
add_action( 'edited_listicle-topic', 'boi_flush_site_counts' );
add_action( 'delete_listicle-topic', 'boi_flush_site_counts' );

/**
 * Renders the strip under the hero: four facts of the faith, each linked to
 * the page that explains it. A link whose page is not published is left
 * plain.
 *
 * @return string
 */
function boi_render_stats() {
	$items = array(
		array( 114, __( 'surahs in the Quran', 'bestofislam' ), 'glossary/quran' ),
		array( 6236, __( 'verses, in the Kufan count', 'bestofislam' ), 'glossary/aya' ),
		array( 25, __( 'prophets named in the Quran', 'bestofislam' ), 'shared-prophets' ),
		array( 5, __( 'pillars of Islam', 'bestofislam' ), 'five-pillars-explained' ),
	);

	$html = '';

	foreach ( $items as $item ) {
		$num   = '<span class="boi-stats__num">' . esc_html( number_format_i18n( $item[0] ) ) . '</span><span class="boi-stats__label">' . esc_html( $item[1] ) . '</span>';
		$type  = 0 === strpos( $item[2], 'glossary/' ) ? 'page' : 'post';
		$found = get_page_by_path( $item[2], OBJECT, $type );

		if ( $found && 'publish' === $found->post_status ) {
			$num = '<a class="boi-stats__link" href="' . esc_url( get_permalink( $found ) ) . '">' . $num . '</a>';
		}

		$html .= '<li class="boi-stats__item">' . $num . '</li>';
	}

	return '<ul class="boi-stats">' . $html . '</ul>';
}

/**
 * Editor's picks. Slugs are set on the Display tab; without them the three
 * listicles with the most entries stand in.
 *
 * @return string
 */
function boi_render_picks() {
	$options = boi_get_options();
	$slugs   = array_filter( array_map( 'sanitize_title', explode( ',', (string) $options['picks'] ) ) );
	$posts   = array();

	foreach ( $slugs as $slug ) {
		$post = get_page_by_path( $slug, OBJECT, 'post' );

		if ( $post && 'publish' === $post->post_status && ! boi_is_unlisted( $post ) ) {
			$posts[] = $post;
		}
	}

	if ( empty( $posts ) ) {
		$top = get_transient( 'boi_auto_picks' );

		if ( ! is_array( $top ) ) {
			// The entry count is kept as post meta on save, so the largest lists
			// come from one ordered query over every listicle, not a sample.
			$ranked = get_posts(
				array(
					'post_type'      => 'post',
					'posts_per_page' => 3,
					'no_found_rows'  => true,
					'meta_key'       => '_boi_entry_count', // phpcs:ignore WordPress.DB.SlowDBQuery
					'orderby'        => 'meta_value_num',
					'order'          => 'DESC',
				)
			);

			$all = get_posts(
				array(
					'post_type'      => 'post',
					'posts_per_page' => 200,
					'no_found_rows'  => true,
					'meta_query'     => array(
						array(
							'key'     => BOI_LISTICLE_META,
							'compare' => 'EXISTS',
						),
					),
				)
			);

			if ( count( $ranked ) >= 3 ) {
				$top = array_map( 'intval', wp_list_pluck( $ranked, 'ID' ) );
			} else {
				// Posts saved before the count was kept: count the entries directly.
				usort(
					$all,
					function ( $a, $b ) {
						return substr_count( $b->post_content, '<!-- wp:bestofislam/entry ' ) <=> substr_count( $a->post_content, '<!-- wp:bestofislam/entry ' );
					}
				);

				$top = array_map( 'intval', wp_list_pluck( array_slice( $all, 0, 3 ), 'ID' ) );
			}
			set_transient( 'boi_auto_picks', $top, 12 * HOUR_IN_SECONDS );
		}

		$posts = array_filter( array_map( 'get_post', $top ) );
	}

	if ( empty( $posts ) ) {
		return '';
	}

	$items = '';

	foreach ( array_slice( $posts, 0, 3 ) as $i => $post ) {
		$terms = get_the_terms( $post->ID, 'listicle-topic' );
		$term  = ( $terms && ! is_wp_error( $terms ) ) ? $terms[0]->name : '';
		$n     = substr_count( $post->post_content, '<!-- wp:bestofislam/entry ' );

		$items .= sprintf(
			'<li class="boi-picks__item"><span class="boi-picks__rank">%1$s</span><div class="boi-picks__body"><p class="boi-picks__term">%2$s</p><a class="boi-picks__title" href="%3$s">%4$s</a><p class="boi-picks__meta">%5$s</p></div></li>',
			esc_html( '0' . ( $i + 1 ) ),
			esc_html( $term ),
			esc_url( get_permalink( $post ) ),
			esc_html( get_the_title( $post ) ),
			esc_html( sprintf( /* translators: %d: entries. */ _n( '%d entry', '%d entries', $n, 'bestofislam' ), $n ) )
		);
	}

	return '<ol class="boi-picks">' . $items . '</ol>';
}

/**
 * A three-step path for a first visit: the opening articles of the first
 * three parts of the reading order, where the rest of each part follows by
 * way of the Read next card. The steps tell the start of the site's story:
 * that God is, who He is, and the man who brought His word.
 *
 * @return string
 */
function boi_render_start_here() {
	$steps = array(
		array( __( 'Start with whether there is a God', 'bestofislam' ), __( 'Every answer here rests on one claim, that God is one. First, the case that the claim stands on reason.', 'bestofislam' ) ),
		array( __( 'Then meet the God Islam describes', 'bestofislam' ), __( 'Who He is, what He asks, and the worship and the life that follow from His oneness.', 'bestofislam' ) ),
		array( __( 'Then test the man who brought the message', 'bestofislam' ), __( 'The charges against the Prophet, set against the sources one by one.', 'bestofislam' ) ),
	);

	$order = function_exists( 'boi_reading_order' ) ? boi_reading_order() : array();
	$items = '';

	foreach ( $steps as $i => $step ) {
		$url   = home_url( '/' );
		$first = '';

		if ( isset( $order[ $i ] ) ) {
			foreach ( $order[ $i ]['slugs'] as $slug ) {
				$post = get_page_by_path( $slug, OBJECT, 'post' );

				if ( $post && 'publish' === $post->post_status && ! boi_is_unlisted( $post ) ) {
					$url   = get_permalink( $post );
					$first = get_the_title( $post );
					break;
				}
			}
		}

		$items .= sprintf(
			'<li class="boi-path__step"><span class="boi-path__num">%1$s</span><h3 class="boi-path__title"><a href="%2$s">%3$s</a></h3><p class="boi-path__text">%4$s</p>%5$s</li>',
			esc_html( number_format_i18n( $i + 1 ) ),
			esc_url( $url ),
			esc_html( $step[0] ),
			esc_html( $step[1] ),
			'' !== $first ? '<p class="boi-path__first">' . esc_html( sprintf( /* translators: %s: article title. */ __( 'Begins with: %s', 'bestofislam' ), $first ) ) . '</p>' : ''
		);
	}

	return '<ol class="boi-path">' . $items . '</ol>';
}

/**
 * HTML sitemap, as the Search Engine Optimization Starter Guide recommends:
 * every section with its pieces, then the standing pages.
 *
 * @return string
 */
function boi_render_html_sitemap() {
	$terms = get_terms(
		array(
			'taxonomy'   => 'listicle-topic',
			'hide_empty' => false,
			'parent'     => 0,
			'orderby'    => 'term_id',
		)
	);

	$html = '';

	if ( ! is_wp_error( $terms ) ) {
		$terms = function_exists( 'boi_sort_sections' ) ? boi_sort_sections( $terms ) : $terms;

		foreach ( $terms as $term ) {
			$posts = get_posts(
				array(
					'post_type'      => 'post',
					'posts_per_page' => -1,
					'tax_query'      => array(
						array(
							'taxonomy'         => 'listicle-topic',
							'field'            => 'term_id',
							'terms'            => $term->term_id,
							'include_children' => true,
						),
					),
				)
			);

			$list = '';

			foreach ( $posts as $post ) {
				$list .= sprintf( '<li><a href="%1$s">%2$s</a></li>', esc_url( get_permalink( $post ) ), esc_html( get_the_title( $post ) ) );
			}

			$html .= sprintf(
				'<section class="boi-sitemap__group"><h2><a href="%1$s">%2$s</a></h2>%3$s</section>',
				esc_url( get_term_link( $term ) ),
				esc_html( $term->name ),
				'' !== $list ? '<ul>' . $list . '</ul>' : '<p>' . esc_html__( 'First pieces coming.', 'bestofislam' ) . '</p>'
			);
		}
	}

	// get_pages() does not run the page-list exclusion filter, so pass the
	// unlisted identifiers directly.
	$pages = get_pages(
		array(
			'sort_column' => 'menu_order,post_title',
			'exclude'     => function_exists( 'boi_unlist_enabled' ) && boi_unlist_enabled() ? boi_unlisted_ids() : array(),
		)
	);
	$list  = '';

	// Glossary entries have their own index on the Glossary page; listing
	// several hundred of them here would bury the standing pages.
	$glossary = function_exists( 'boi_glossary_parent' ) ? boi_glossary_parent() : null;

	foreach ( $pages as $page ) {
		if ( $glossary && in_array( $glossary->ID, get_post_ancestors( $page ), true ) ) {
			continue;
		}

		$list .= sprintf( '<li><a href="%1$s">%2$s</a></li>', esc_url( get_permalink( $page ) ), esc_html( get_the_title( $page ) ) );
	}

	$html .= sprintf( '<section class="boi-sitemap__group"><h2>%1$s</h2><ul>%2$s</ul></section>', esc_html__( 'Pages', 'bestofislam' ), $list );

	return '<div class="boi-sitemap">' . $html . '</div>';
}

/**
 * The article whose image sits behind the hero, or null for none.
 *
 * The Display tab chooses the source: a named article's featured image, the
 * newest article's, or none. The default is the Birmingham Quran leaves from
 * "Manuscript transmission", chosen because the script sits quietly under the
 * overlay and keeps the headline legible.
 *
 * @return WP_Post|null
 */
function boi_hero_post() {
	$options = boi_get_options();
	$choice  = isset( $options['hero_image'] ) ? (string) $options['hero_image'] : '';

	if ( 'none' === $choice ) {
		return null;
	}

	if ( 'newest' === $choice ) {
		$posts = get_posts( array( 'post_type' => 'post', 'posts_per_page' => 1 ) );

		return $posts ? $posts[0] : null;
	}

	$post = get_page_by_path( '' !== $choice ? $choice : 'manuscript-transmission', OBJECT, 'post' );

	// The query hook cannot filter this direct lookup, so check it here: an
	// unlisted article must not supply the front page's image.
	return ( $post && 'publish' === $post->post_status && ! boi_is_unlisted( $post ) ) ? $post : null;
}

/**
 * The hero background: image URLs for wide and narrow screens, and a credit.
 * Uses the attached featured image when there is one, and the image bundled
 * with the theme when there is not yet.
 *
 * @return array|null Image URLs, post ID and credit, or null.
 */
function boi_hero_image() {
	static $hero = false;

	if ( false === $hero ) {
		$post = boi_hero_post();
		$hero = $post ? boi_hero_image_for( $post ) : null;
	}

	return $hero;
}

/**
 * An article's featured image as a hero background, with its credit, or the
 * image bundled with the theme when none is attached yet.
 *
 * @param WP_Post $post Article.
 * @return array|null Image URLs, post ID and credit, or null.
 */
function boi_hero_image_for( $post ) {
	$id    = (int) get_post_thumbnail_id( $post );
	$large = $id ? wp_get_attachment_image_url( $id, 'full' ) : false;

	if ( $large ) {
		$credit = get_post_meta( $id, '_boi_credit', true );

		return array(
			'post_id' => (int) $post->ID,
			'large'   => $large,
			'small'   => wp_get_attachment_image_url( $id, 'medium_large' ) ?: $large,
			'artist'  => is_array( $credit ) && ! empty( $credit['artist'] ) ? $credit['artist'] : '',
			'licence' => is_array( $credit ) && ! empty( $credit['licence'] ) ? $credit['licence'] : '',
			'source'  => is_array( $credit ) && ! empty( $credit['source'] ) ? $credit['source'] : '',
		);
	}

	$bundled = function_exists( 'boi_bundled_image' ) ? boi_bundled_image( $post ) : null;

	if ( $bundled ) {
		return array(
			'post_id' => (int) $post->ID,
			'large'   => $bundled['url'],
			'small'   => $bundled['url'],
			'artist'  => $bundled['artist'],
			'licence' => $bundled['licence'],
			'source'  => $bundled['source'],
		);
	}

	return null;
}

/**
 * Sets the hero background as a custom property on the front page, with a
 * smaller file for narrow screens where one exists.
 *
 * @return void
 */
function boi_print_hero_background() {
	if ( ! is_front_page() ) {
		return;
	}

	$hero = boi_hero_image();

	if ( ! $hero ) {
		return;
	}

	printf(
		"<style id=\"boi-hero-bg\">:root{--boi-hero-img:url(%1\$s)}@media (max-width:781px){:root{--boi-hero-img:url(%2\$s)}}</style>\n",
		esc_url( $hero['large'] ),
		esc_url( $hero['small'] )
	);
}
add_action( 'wp_head', 'boi_print_hero_background', 20 );

/**
 * Preloads the hero background, the front page's largest paint. As a CSS
 * custom property it is found only once the stylesheets have loaded; the
 * preload, with the same media split as boi_print_hero_background(), lets the
 * browser fetch it at once.
 *
 * @return void
 */
function boi_preload_hero_background() {
	if ( ! is_front_page() ) {
		return;
	}

	$hero = boi_hero_image();

	if ( ! $hero ) {
		return;
	}

	$small = $hero['small'];

	if ( $small === $hero['large'] ) {
		printf( "<link rel=\"preload\" as=\"image\" href=\"%s\" fetchpriority=\"high\">\n", esc_url( $hero['large'] ) );
		return;
	}

	printf( "<link rel=\"preload\" as=\"image\" href=\"%s\" media=\"not all and (max-width: 781px)\" fetchpriority=\"high\">\n", esc_url( $hero['large'] ) );
	printf( "<link rel=\"preload\" as=\"image\" href=\"%s\" media=\"(max-width: 781px)\" fetchpriority=\"high\">\n", esc_url( $small ) );
}
add_action( 'wp_head', 'boi_preload_hero_background', 1 );

/**
 * Preloads the three font files every page paints first: the header menu face
 * (Ysabeau Office), the body face (EB Garamond Regular) and the headings face
 * (Platypi). Without it the menu is measured in the fallback face, then again
 * in the real one, and on wide screens the header changes height and moves the
 * page. The files are the ones theme.json declares; the crossorigin attribute
 * is required for font preloads.
 *
 * @return void
 */
function boi_preload_fonts() {
	if ( is_admin() ) {
		return;
	}
	$files = array(
		'ysabeau-office/YsabeauOffice-VariableFont_wght.woff2',
		'eb-garamond/EBGaramond-Regular.woff2',
		'platypi/Platypi-VariableFont_wght.woff2',
	);
	foreach ( $files as $file ) {
		printf(
			"<link rel=\"preload\" as=\"font\" type=\"font/woff2\" href=\"%s\" crossorigin>\n",
			esc_url( BOI_URI . '/assets/fonts/' . $file )
		);
	}
}
add_action( 'wp_head', 'boi_preload_fonts', 1 );

/**
 * Flags the front page when the hero has an image.
 *
 * @param array $classes Body classes.
 * @return array
 */
function boi_hero_body_class( $classes ) {
	if ( is_front_page() && boi_hero_image() ) {
		$classes[] = 'boi-has-hero-image';
	}

	return $classes;
}
add_filter( 'body_class', 'boi_hero_body_class' );

/**
 * Registers the hero credit block.
 *
 * @return void
 */
function boi_register_hero_credit() {
	register_block_type( 'bestofislam/hero-credit', array( 'render_callback' => 'boi_render_hero_credit' ) );
}
add_action( 'init', 'boi_register_hero_credit' );

/**
 * A small credit for the hero image, in the band's lower corner, taken from
 * the same record as the credit beneath the image on its article.
 *
 * @return string
 */
function boi_render_hero_credit() {
	$hero = boi_hero_image();

	if ( ! $hero || '' === $hero['source'] ) {
		return '';
	}

	return sprintf(
		'<p class="boi-hero__credit">%1$s <a href="%2$s" rel="noopener">%3$s</a></p>',
		esc_html( sprintf( /* translators: 1: artist, 2: licence. */ __( 'Background: %1$s. %2$s,', 'bestofislam' ), $hero['artist'], $hero['licence'] ) ),
		esc_url( $hero['source'] ),
		esc_html__( 'Wikimedia Commons', 'bestofislam' )
	);
}

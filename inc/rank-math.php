<?php
/**
 * Rank Math compatibility.
 *
 * With Rank Math active the theme does not repeat what it does: titles,
 * descriptions, canonical links, robots directives, the XML sitemap and the
 * site-wide structured data belong to the plugin. The theme keeps only what
 * Rank Math has no way to know, and supplies it through the plugin's own
 * hooks:
 *
 *  - the licence and credit of each image, added to Rank Math's graph;
 *  - the images set in the text of an article, as ImageObjects;
 *  - a description for views where Rank Math has none;
 *  - noindex for search results and paginated archives;
 *  - the exclusion of unlisted articles from its sitemap;
 *  - the title rule: "<page> | <site name>", under 60 characters.
 *
 * The rest of the theme's page graph (inc/schema-graph.php: the lists, the
 * questions, the Glossary, the citations, the header and footer) goes into
 * Rank Math's graph through the same filter, merged by @id, and the theme
 * prints no JSON-LD of its own. Every hook below is registered only when
 * Rank Math is present and touches nothing otherwise.
 *
 * @package BestOfIslam
 */

defined( 'ABSPATH' ) || exit;

/**
 * Whether Rank Math is active.
 *
 * @return bool
 */
function boi_rank_math_active() {
	return defined( 'RANK_MATH_VERSION' );
}

/**
 * Whether Rank Math is active and printing structured data. Its Schema module
 * can be switched off, and then the theme's own graph is needed.
 *
 * @return bool
 */
function boi_rank_math_schema_active() {
	if ( ! boi_rank_math_active() ) {
		return false;
	}

	if ( class_exists( '\RankMath\Helper' ) && method_exists( '\RankMath\Helper', 'is_module_active' ) ) {
		return (bool) \RankMath\Helper::is_module_active( 'rich-snippet' );
	}

	return true;
}

/**
 * Whether Rank Math will print a BreadcrumbList of its own.
 *
 * @return bool
 */
function boi_rank_math_breadcrumb_schema() {
	return boi_rank_math_schema_active()
		&& class_exists( '\RankMath\Helper' )
		&& method_exists( '\RankMath\Helper', 'is_breadcrumbs_enabled' )
		&& \RankMath\Helper::is_breadcrumbs_enabled();
}

/**
 * Adds the image licence data to Rank Math's graph on an article, then the
 * theme's page graph on every page.
 *
 * @param array $data   Rank Math's entities, keyed by name.
 * @param mixed $jsonld The plugin's JSON-LD object.
 * @return array
 */
function boi_rank_math_json_ld( $data, $jsonld = null ) {
	if ( ! is_array( $data ) ) {
		return $data;
	}

	// The front page is the site's door, not an article: a static front page
	// can inherit Rank Math's Article default, which types the homepage as an
	// Article. Leave the WebPage, WebSite and Organization nodes alone.
	if ( is_front_page() ) {
		$data = boi_rank_math_drop_articles( $data );
	} elseif ( boi_rank_math_is_standing_page() ) {
		$data = boi_rank_math_page_not_article( $data );
	}

	$post = is_singular( 'post' ) ? get_post() : null;

	if ( ! $post ) {
		return boi_schema_one_author( boi_schema_merge_into_rank_math( $data, boi_schema_graph_nodes( true ) ) );
	}

	$data  = boi_rank_math_fold_article( $data, $post );
	$image = boi_article_image_object( $post );

	if ( $image ) {
		$fields = array_diff_key( $image, array_flip( array( '@type', '@id', 'url', 'contentUrl', 'width', 'height' ) ) );

		foreach ( $data as $key => $node ) {
			// Plugins spell the id #primaryImage or #primaryimage; match either.
			if ( is_array( $node ) && isset( $node['@type'], $node['@id'] ) && 'ImageObject' === $node['@type'] && '#primaryimage' === strtolower( substr( (string) $node['@id'], -13 ) ) ) {
				$data[ $key ] = array_merge( $node, $fields );
			}
		}
	}

	$refs = array();

	foreach ( boi_inline_image_objects( $post ) as $i => $node ) {
		$data[ 'boi_inline_image_' . ( $i + 1 ) ] = $node;
		$refs[]                                   = array( '@id' => $node['@id'] );
	}

	// Tie the in-text images to the article, as the theme's own graph does.
	if ( $refs ) {
		foreach ( $data as $key => $node ) {
			if ( ! is_array( $node ) || ! isset( $node['@type'] ) || ! array_intersect( (array) $node['@type'], array( 'Article', 'BlogPosting', 'NewsArticle' ) ) ) {
				continue;
			}

			$existing = isset( $node['image'] ) ? $node['image'] : array();

			if ( ! is_array( $existing ) || isset( $existing['@id'] ) || isset( $existing['url'] ) ) {
				$existing = array( $existing );
			}

			$data[ $key ]['image'] = array_values( array_filter( array_merge( $existing, $refs ) ) );
		}
	}

	// Then every other node of the theme's page graph, merged by @id, so the
	// page still has one graph, and one author.
	return boi_schema_one_author( boi_schema_merge_into_rank_math( $data, boi_schema_graph_nodes( true ) ) );
}

/**
 * Removes the article nodes (Article, BlogPosting, NewsArticle) from Rank
 * Math's entities.
 *
 * @param array $data Rank Math's entities, keyed by name.
 * @return array
 */
function boi_rank_math_drop_articles( $data ) {
	foreach ( $data as $key => $node ) {
		if ( is_array( $node ) && isset( $node['@type'] ) && array_intersect( (array) $node['@type'], array( 'Article', 'BlogPosting', 'NewsArticle' ) ) ) {
			unset( $data[ $key ] );
		}
	}

	return $data;
}

/**
 * Whether this is one of the theme's standing pages (About, Contact, FAQ,
 * Memes, Privacy, Sitemap, Sources and Standards) or the Glossary's index.
 * None of them is an article.
 *
 * @return bool
 */
function boi_rank_math_is_standing_page() {
	$page = is_singular( 'page' ) ? get_queried_object() : null;

	if ( ! $page instanceof WP_Post || (int) $page->post_parent ) {
		return false;
	}

	if ( 'glossary' === $page->post_name ) {
		return true;
	}

	foreach ( boi_seed_data( 'pages' ) as $standing ) {
		if ( $page->post_name === ( isset( $standing['slug'] ) ? $standing['slug'] : sanitize_title( $standing['title'] ) ) ) {
			return true;
		}
	}

	return false;
}

/**
 * Takes the article node off a standing page. Rank Math types every page as
 * an Article unless told otherwise; the description, the one thing that node
 * says and the page's own node does not, moves to the page.
 *
 * @param array $data Rank Math's entities, keyed by name.
 * @return array
 */
function boi_rank_math_page_not_article( $data ) {
	$text = '';

	foreach ( array_diff_key( $data, boi_rank_math_drop_articles( $data ) ) as $node ) {
		$text = '' !== $text || empty( $node['description'] ) ? $text : $node['description'];
	}

	$data = boi_rank_math_drop_articles( $data );

	if ( '' !== $text && isset( $data['WebPage'] ) && is_array( $data['WebPage'] ) && empty( $data['WebPage']['description'] ) ) {
		$data['WebPage']['description'] = $text;
	}

	return $data;
}

/**
 * Gives Rank Math's article node the identity the theme's own has, so the two
 * descriptions of one article become one entity. The theme's "#article" is
 * kept, since other pages already refer to it, and every reference to Rank
 * Math's "#richSnippet" follows. Where both state a property the theme's value
 * stands: its headline is the one readers see, and Rank Math's, the search
 * title, remains the name of the page node. Whatever only Rank Math states
 * stays on the article.
 *
 * @param array   $data Rank Math's entities, keyed by name.
 * @param WP_Post $post Article.
 * @return array
 */
function boi_rank_math_fold_article( $data, $post ) {
	$ours = boi_article_entities( $post )[0];
	$old  = array();

	foreach ( array_diff_key( $data, boi_rank_math_drop_articles( $data ) ) as $key => $node ) {
		if ( $old ) {
			unset( $data[ $key ] ); // A second article node, from a template or another plugin.
		} else {
			$hero  = array_slice( $ours['image'] ?? array(), 0, isset( $ours['image'][0]['url'] ) ? 1 : 0 );
			$their = $node['image'] ?? array();

			$data[ $key ] = array_diff_key( $node, $ours );
			// Both pictures stand: the theme's carries the licence, Rank Math's is
			// the page's primary image. The pictures in the text are added later.
			$data[ $key ]['image'] = array_merge( $hero, isset( $their[0] ) || ! $their ? (array) $their : array( $their ) );
			$data[ $key ]['@id']   = $ours['@id'];
			$data[ $key ]['name']  = $ours['headline'];
			$data[ $key ]          = array( '@type' => $ours['@type'] ) + $data[ $key ];
		}

		if ( ! empty( $node['@id'] ) ) {
			$old[] = $node['@id'];
		}
	}

	$follow = function ( $value ) use ( &$follow, $old, $ours ) {
		foreach ( $value as $k => $v ) {
			if ( is_array( $v ) ) {
				$value[ $k ] = $follow( $v );
			} elseif ( '@id' === $k && in_array( $v, $old, true ) ) {
				$value[ $k ] = $ours['@id'];
			}
		}

		return $value;
	};

	return $follow( $data );
}

/**
 * Offers the theme's description where Rank Math has none.
 *
 * @param string $description Rank Math's description.
 * @return string
 */
function boi_rank_math_description( $description ) {
	$owner = boi_rank_math_owner_description();

	// A description the owner typed in Rank Math is Rank Math's to print.
	if ( true === $owner || ( null === $owner && '' !== trim( (string) $description ) ) ) {
		return $description;
	}

	// Otherwise Rank Math's text is its template output (the excerpt, often
	// too long or too short), and the theme's description takes its place.
	$ours = boi_fit_description( boi_meta_description() );

	return '' !== $ours ? $ours : $description;
}

/**
 * Whether the owner filled in Rank Math's description field for this view.
 *
 * @return bool|null True when filled, false when empty, null where the view
 *                   has no field of its own (the front page and the other
 *                   archives take theirs from Rank Math's settings).
 */
function boi_rank_math_owner_description() {
	if ( is_front_page() || is_home() ) {
		return null;
	}

	// The Glossary's letter pages share the Glossary page's fields, so its
	// description would repeat on every letter: each takes the theme's own.
	if ( function_exists( 'boi_glossary_current_letter' ) && '' !== boi_glossary_current_letter() ) {
		return false;
	}

	if ( is_singular() ) {
		return '' !== trim( (string) get_post_meta( get_queried_object_id(), 'rank_math_description', true ) );
	}

	if ( is_category() || is_tag() || is_tax() ) {
		return '' !== trim( (string) get_term_meta( get_queried_object_id(), 'rank_math_description', true ) );
	}

	return null;
}

/**
 * Keeps one title tag on the page. Rank Math moves the title into its own
 * block by hooking core's _wp_render_title_tag() to rank_math/head, but a
 * block theme prints the title through _block_template_render_title_tag(),
 * which Rank Math leaves in place, so every page carried two title tags.
 *
 * @return void
 */
function boi_rank_math_single_title() {
	if ( has_action( 'rank_math/head', '_wp_render_title_tag' ) ) {
		remove_action( 'wp_head', '_block_template_render_title_tag', 1 );
		remove_action( 'wp_head', '_wp_render_title_tag', 1 );
	}
}

/**
 * Keeps search results and paginated archives out of the index.
 *
 * @param array $robots Rank Math's robots directives.
 * @return array
 */
function boi_rank_math_robots( $robots ) {
	$unlisted = is_singular() && function_exists( 'boi_is_unlisted' ) && boi_is_unlisted( get_queried_object_id() );

	$duplicate = function_exists( 'boi_is_duplicate_archive' ) && boi_is_duplicate_archive();

	if ( $unlisted || $duplicate || is_search() || is_404() || ( is_paged() && ( is_home() || is_archive() ) ) ) {
		$robots['index']  = 'noindex';
		$robots['follow'] = 'follow';
	}

	return $robots;
}

/**
 * Points a seeded category's canonical link at the section it mirrors.
 *
 * @param string $canonical Rank Math's canonical URL.
 * @return string
 */
function boi_rank_math_canonical( $canonical ) {
	$topic = function_exists( 'boi_category_canonical_topic' ) ? boi_category_canonical_topic() : null;

	if ( ! $topic ) {
		return $canonical;
	}

	$link = get_term_link( $topic );

	return is_wp_error( $link ) ? $canonical : $link;
}

/**
 * Leaves unlisted articles out of Rank Math's sitemap.
 *
 * @param array|false $url    Sitemap entry.
 * @param string      $type   Entry type.
 * @param mixed       $object The post, term or user behind the entry.
 * @return array|false
 */
function boi_rank_math_sitemap_entry( $url, $type = '', $object = null ) {
	// Rank Math hands over a plain database row, never a WP_Post.
	if ( 'post' === $type && is_object( $object ) && ! empty( $object->ID ) && function_exists( 'boi_is_unlisted_anywhere' ) && boi_is_unlisted_anywhere( (int) $object->ID ) ) {
		return false;
	}

	// A seeded category repeats its section, and a one-article tag is thin.
	if ( 'term' === $type && $object instanceof WP_Term ) {
		if ( 'category' === $object->taxonomy && function_exists( 'boi_topic_for_category' ) && boi_topic_for_category( $object ) ) {
			return false;
		}

		if ( 'post_tag' === $object->taxonomy && (int) $object->count < 2 ) {
			return false;
		}
	}

	return $url;
}

/**
 * Holds Rank Math's title tag to the site's rule, "<page> | <site name>" under
 * 60 characters. A title the owner set in Rank Math for one post keeps its
 * wording as the page part; everything else is built by boi_title_parts(), as
 * it is without the plugin.
 *
 * @param string $title Title from Rank Math.
 * @return string
 */
function boi_rank_math_title( $title ) {
	$site  = wp_strip_all_tags( get_bloginfo( 'name', 'display' ) );
	$parts = array( 'title' => '' );

	if ( is_singular() ) {
		$post   = get_queried_object();
		$custom = $post instanceof WP_Post ? (string) get_post_meta( $post->ID, 'rank_math_title', true ) : '';

		if ( '' !== trim( $custom ) ) {
			$page = trim( html_entity_decode( wp_strip_all_tags( (string) $title ), ENT_QUOTES, 'UTF-8' ) );
			$tail = ' ' . boi_title_separator() . ' ' . $site;

			if ( '' !== $site && substr( $page, -strlen( $tail ) ) === $tail ) {
				$page = substr( $page, 0, -strlen( $tail ) );
			}

			$parts['title']      = $page;
			$parts['boi_custom'] = true;
		} else {
			$parts['title'] = single_post_title( '', false );
		}
	} elseif ( is_category() || is_tag() || is_tax() ) {
		$parts['title'] = single_term_title( '', false );
	} elseif ( is_post_type_archive() ) {
		$parts['title'] = post_type_archive_title( '', false );
	} elseif ( is_day() ) {
		$parts['title'] = get_the_date();
	} elseif ( is_month() ) {
		$parts['title'] = get_the_date( 'F Y' );
	} elseif ( is_year() ) {
		$parts['title'] = get_the_date( 'Y' );
	} elseif ( is_author() && get_queried_object() instanceof WP_User ) {
		$parts['title'] = get_queried_object()->display_name;
	} elseif ( is_search() ) {
		/* translators: %s: search phrase. */
		$parts['title'] = sprintf( __( 'Search results for "%s"', 'bestofislam' ), get_search_query() );
	} elseif ( is_404() ) {
		$parts['title'] = __( 'Page not found', 'bestofislam' );
	} elseif ( is_home() && ! is_front_page() ) {
		$parts['title'] = single_post_title( '', false );
	}

	$paged = max( (int) get_query_var( 'paged' ), (int) get_query_var( 'page' ) );

	if ( $paged > 1 && ! is_404() ) {
		/* translators: %s: page number. */
		$parts['page'] = sprintf( __( 'Page %s', 'bestofislam' ), $paged );
	}

	$parts = boi_title_parts( $parts );

	return $parts['title'] . ' ' . boi_title_separator() . ' ' . $parts['site'];
}

if ( boi_rank_math_active() ) {
	add_filter( 'rank_math/frontend/title', 'boi_rank_math_title', 99 );
	// After Rank Math's own pass at 99, which gives each node its @id. Until
	// 1.246.0 both ran at 99, the theme's first, so its article found no @id to
	// fold into and every article was described twice.
	add_filter( 'rank_math/json_ld', 'boi_rank_math_json_ld', 100, 2 );
	add_filter( 'rank_math/frontend/description', 'boi_rank_math_description' );
	add_filter( 'rank_math/frontend/robots', 'boi_rank_math_robots' );
	add_filter( 'rank_math/sitemap/entry', 'boi_rank_math_sitemap_entry', 10, 3 );
	add_filter( 'rank_math/frontend/canonical', 'boi_rank_math_canonical' );
	add_action( 'wp_head', 'boi_rank_math_single_title', 0 );
}

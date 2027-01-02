<?php
/**
 * Content auto-population.
 *
 * Runs once on activation and creates the topic taxonomy terms, four listicles
 * built from the block set, a front page, and the primary navigation menu. The
 * listicle bodies are structural skeletons: titles and objections are in place
 * so the layout is populated, while the responses are left for the author.
 *
 * @package BestOfIslam
 */

defined( 'ABSPATH' ) || exit;


/**
 * Saves a new post. WordPress removes one level of backslashes from what it
 * is given, so the data is slashed first; without this, escaped quotation
 * marks inside block settings were stripped and the settings became
 * unreadable.
 *
 * @param array $postarr Post data.
 * @param bool  $wp_error Whether to return a WP_Error on failure.
 * @return int|WP_Error
 */
function boi_insert_post( $postarr, $wp_error = false ) {
	return boi_seed_write( 'wp_insert_post', $postarr, $wp_error );
}

/**
 * Runs one of the theme's own seed writes. The flag lets the spam gate in
 * inc/security.php tell the seeding run from any other request, WP-CLI
 * included, and the _boi_seeded meta marks the post as seeded for later
 * edits. Only these two helpers write it.
 *
 * @param callable $writer   wp_insert_post or wp_update_post.
 * @param array    $postarr  Post data.
 * @param bool     $wp_error Whether to return a WP_Error on failure.
 * @return int|WP_Error
 */
function boi_seed_write( $writer, $postarr, $wp_error = false ) {
	$previous               = ! empty( $GLOBALS['boi_seeding'] );
	$GLOBALS['boi_seeding'] = true;
	$postarr['meta_input']  = array_merge( isset( $postarr['meta_input'] ) ? (array) $postarr['meta_input'] : array(), array( '_boi_seeded' => 1 ) );
	$result                 = call_user_func( $writer, wp_slash( $postarr ), $wp_error );
	$GLOBALS['boi_seeding'] = $previous;
	return $result;
}

/**
 * Updates a post, slashing the data for the same reason.
 *
 * @param array $postarr Post data, including ID.
 * @return int|WP_Error
 */
function boi_update_post( $postarr ) {
	return boi_seed_write( 'wp_update_post', $postarr );
}

/**
 * A fingerprint of block content in the form WordPress stores it.
 * WordPress rewrites the formatting of block settings on saving, so the
 * content is passed through its own parser and serialiser before hashing,
 * and a file and its saved copy produce the same fingerprint.
 *
 * @param string $content Block content.
 * @return string
 */
function boi_content_fingerprint( $content ) {
	return md5( serialize_blocks( parse_blocks( (string) $content ) ) );
}

/**
 * Reads one JSON data file from inc/data/, once per request.
 *
 * Seed data is JSON, read and decoded, never executed. A file that is
 * missing (briefly, while an update unpacks) or not valid JSON reads as an
 * empty array, so the seeder creates nothing from it instead of failing.
 *
 * @param string $name File name without extension.
 * @return array
 */
function boi_read_data( $name ) {
	static $cache = array();
	if ( ! isset( $cache[ $name ] ) ) {
		$file = BOI_DIR . '/inc/data/' . $name . '.json';
		$data = is_readable( $file ) ? json_decode( (string) file_get_contents( $file ), true ) : null; // phpcs:ignore WordPress.WP.AlternativeFunctions
		$cache[ $name ] = is_array( $data ) ? $data : array();
	}
	return $cache[ $name ];
}

/**
 * One part of the seed list in inc/data/seed.json: topics, listicles or pages.
 *
 * @param string $part Key in the file.
 * @return array
 */
function boi_seed_data( $part ) {
	$data = boi_read_data( 'seed' );
	return isset( $data[ $part ] ) && is_array( $data[ $part ] ) ? $data[ $part ] : array();
}

/**
 * Whether the seed list could be read: topics, listicles and pages all
 * present. While it cannot (an update still unpacking, a damaged file),
 * population does nothing and the version is not recorded, so the next
 * request tries again.
 *
 * @return bool
 */
function boi_seed_ready() {
	// The newest standing page (Memes, 1.215.0) must be in the seed too: a
	// file-by-file upload can run new code against the old seed.json, and the
	// migration would record the version without making the page.
	return boi_seed_data( 'topics' ) && boi_seed_data( 'listicles' ) && isset( boi_seed_data( 'pages' )['memes'] );
}

/**
 * Returns the topic terms created on activation, from `topics` in
 * inc/data/seed.json.
 *
 * @return array
 */
function boi_seed_topics() {
	return boi_seed_data( 'topics' );
}

/**
 * Returns the listicles created on activation.
 *
 * Each entry (slug, title, excerpt, topic) is in `listicles` in
 * inc/data/seed.json, and names a file in /content/, which holds the
 * finished article as block markup inside a JSON file. Keeping seed data
 * out of PHP means an editor can revise it without touching code.
 *
 * @return array
 */
function boi_seed_listicles() {
	return boi_seed_data( 'listicles' );
}

/**
 * Loads an article's block markup from the content directory.
 *
 * Articles are stored as JSON, each holding its block markup under a
 * "content" key, rather than as raw .html files.
 *
 * @param string $slug Article slug.
 * @return string Block markup, or an empty string when the file is missing
 *                or malformed.
 */
function boi_load_article( $slug ) {
	$path = BOI_DIR . '/content/' . sanitize_file_name( $slug ) . '.json';

	if ( ! file_exists( $path ) ) {
		return '';
	}

	$raw  = (string) file_get_contents( $path ); // phpcs:ignore WordPress.WP.AlternativeFunctions
	$data = json_decode( $raw, true );

	if ( ! is_array( $data ) || ! isset( $data['content'] ) || ! is_string( $data['content'] ) ) {
		return '';
	}

	return $data['content'];
}

/**
 * Creates the topic terms.
 *
 * @return array Map of slug to term identifier.
 */
function boi_create_topics() {
	$map = array();

	if ( isset( $pages['blog'] ) ) {
		wp_update_nav_menu_item(
			$menu_id,
			0,
			array(
				'menu-item-title'     => __( 'Reflections', 'bestofislam' ),
				'menu-item-object'    => 'page',
				'menu-item-object-id' => $pages['blog'],
				'menu-item-type'      => 'post_type',
				'menu-item-status'    => 'publish',
			)
		);
	}

	foreach ( boi_seed_topics() as $slug => $topic ) {
		$existing = term_exists( $slug, 'listicle-topic' );

		if ( $existing ) {
			$map[ $slug ] = (int) $existing['term_id'];

			// A section that was once nested under another is promoted when the seed says so.
			$current = get_term( $map[ $slug ], 'listicle-topic' );
			$parent  = ( '' !== $topic['parent'] && isset( $map[ $topic['parent'] ] ) ) ? $map[ $topic['parent'] ] : 0;

			if ( $current && ! is_wp_error( $current ) && (int) $current->parent !== $parent && '' === $topic['parent'] ) {
				wp_update_term( $map[ $slug ], 'listicle-topic', array( 'parent' => 0 ) );
			}
			continue;
		}

		$args = array(
			'slug'        => $slug,
			'description' => $topic['description'],
		);

		// Parents are declared before their children in the seed array, so the
		// parent identifier is always present by the time a child is reached.
		if ( '' !== $topic['parent'] && isset( $map[ $topic['parent'] ] ) ) {
			$args['parent'] = $map[ $topic['parent'] ];
		}

		$term = wp_insert_term( $topic['name'], 'listicle-topic', $args );

		if ( ! is_wp_error( $term ) ) {
			$map[ $slug ] = (int) $term['term_id'];
		}
	}

	return $map;
}

/**
 * Seeded article slugs that have changed, old => current. Addresses carry
 * the subject, never a verse number or a collision suffix.
 *
 * @return array
 */
function boi_seed_renames() {
	return (array) apply_filters(
		'boi_seed_renames',
		boi_post_slug_renames()
	);
}

/**
 * Renames a published article's slug in place when the seed list has moved
 * on, so the post keeps its identity, comments and attachments. The old
 * address answers with a 301 from Rank Math, which takes the map in inc/renamed-slugs.php, so the
 * note WordPress keeps of the old slug is removed; the fingerprint that
 * tells an untouched article from an edited one moves with the post.
 *
 * @return void
 */
function boi_rename_seeded_posts() {
	foreach ( boi_seed_renames() as $old => $new ) {
		$post    = get_page_by_path( $old, OBJECT, 'post' );
		$renamed = get_page_by_path( $new, OBJECT, 'post' );

		// A post renamed by an earlier release still carries the old-slug note
		// WordPress keeps for its own redirect; inc/renamed-slugs.php redirects.
		if ( $renamed ) {
			delete_post_meta( $renamed->ID, '_wp_old_slug', $old );
		}

		if ( ! $post || $renamed ) {
			continue;
		}

		boi_update_post(
			array(
				'ID'        => $post->ID,
				'post_name' => $new,
			)
		);
		delete_post_meta( $post->ID, '_wp_old_slug' );
		if ( get_post_meta( $post->ID, '_boi_sync_key', true ) ) {
			update_post_meta( $post->ID, '_boi_sync_key', $new ); // The record moves with the post.
		}

		$hashes = (array) get_option( 'boi_article_hashes', array() );

		if ( isset( $hashes[ $old ] ) ) {
			$hashes[ $new ] = $hashes[ $old ];
			unset( $hashes[ $old ] );
			update_option( 'boi_article_hashes', $hashes, false );
		}

		// The text record moves too, or a renamed article whose text also changed would count as edited.
		$text_hashes = (array) get_option( 'boi_article_text_hashes', array() );
		if ( isset( $text_hashes[ $old ] ) ) {
			$text_hashes[ $new ] = $text_hashes[ $old ];
			unset( $text_hashes[ $old ] );
			update_option( 'boi_article_text_hashes', $text_hashes, false );
		}
	}
}

/**
 * Creates the seed listicles.
 *
 * @param array $topics Map of topic slug to term identifier.
 * @return array Created post identifiers.
 */
function boi_create_listicles( $topics ) {
	$created = array();

	boi_rename_seeded_posts();

	foreach ( boi_seed_listicles() as $listicle ) {
		if ( get_page_by_path( $listicle['slug'], OBJECT, 'post' ) ) {
			continue;
		}

		$content = boi_load_article( $listicle['slug'] );

		if ( '' === $content ) {
			continue;
		}

		$post_id = boi_insert_post(
			array_merge(
				array(
					'post_title'   => $listicle['title'],
					'post_name'    => $listicle['slug'],
					'post_excerpt' => $listicle['excerpt'],
					'post_content' => $content,
					'post_author'  => boi_seed_author(),
					'post_type'    => 'post',
				),
				boi_seed_post_timing( $listicle, time() )
			)
		);

		if ( is_wp_error( $post_id ) || ! $post_id ) {
			continue;
		}

		$sections = array_values( array_intersect_key( $topics, array_flip( boi_listicle_sections( $listicle ) ) ) );
		if ( $sections ) {
			wp_set_object_terms( $post_id, $sections, 'listicle-topic' );
		}

		// A new post holds only the default category, so it takes its own.
		boi_assign_seed_terms( $post_id, $listicle );

		// The text the theme wrote is recorded, so a later edit is proven and never guessed.
		if ( function_exists( 'boi_sync_bundle' ) && isset( boi_sync_bundle()[ $listicle['slug'] ] ) ) {
			boi_sync_record( $post_id, boi_sync_bundle()[ $listicle['slug'] ] );
		}

		// The fingerprint too, so the date stagger counts the new article as unedited.
		$saved = get_post( $post_id );

		if ( $saved ) {
			$hashes                      = (array) get_option( 'boi_article_hashes', array() );
			$hashes[ $listicle['slug'] ] = boi_content_fingerprint( $saved->post_content );
			update_option( 'boi_article_hashes', $hashes, false );
		}

		$created[] = $post_id;
	}

	return $created;
}

/**
 * The WordPress categories the theme seeds, from `categories` in
 * inc/data/seed.json. A top-level category mirrors one section (a
 * listicle-topic term), named by its "topic" key; the section archive is the
 * canonical page of the two. A subcategory names its "parent" instead and
 * has no section of its own: its archive is the canonical page of its
 * narrower set, and articles are filed in it rather than in the parent.
 * Parents come before their children.
 *
 * @return array Slug => name, topic and description.
 */
function boi_seed_categories() {
	return boi_seed_data( 'categories' );
}

/**
 * The tag vocabulary, from `tags` in inc/data/seed.json: name => description.
 * Every seeded article lists its tags by name; the slug is the name run
 * through sanitize_title().
 *
 * @return array
 */
function boi_seed_tags() {
	return boi_seed_data( 'tags' );
}

/**
 * The category slug that mirrors a section, or '' when none does.
 *
 * @param string $topic Listicle-topic slug.
 * @return string
 */
function boi_category_for_topic( $topic ) {
	foreach ( boi_seed_categories() as $slug => $cat ) {
		if ( empty( $cat['parent'] ) && isset( $cat['topic'] ) && $cat['topic'] === $topic ) {
			return $slug;
		}
	}
	return '';
}

/**
 * The section a category mirrors, or null.
 *
 * @param WP_Term $term Category term.
 * @return WP_Term|null
 */
function boi_topic_for_category( $term ) {
	$cats = boi_seed_categories();

	// Only a top-level category mirrors a section; a subcategory does not.
	if ( ! $term || empty( $cats[ $term->slug ]['topic'] ) || ! empty( $cats[ $term->slug ]['parent'] ) ) {
		return null;
	}

	$topic = get_term_by( 'slug', $cats[ $term->slug ]['topic'], 'listicle-topic' );

	return $topic && ! is_wp_error( $topic ) ? $topic : null;
}

/**
 * Creates the seeded categories and tags that are missing, with their
 * descriptions, and writes a description only where the term has none or still
 * has the theme's earlier one ("description_v1"), so a description the owner
 * wrote stays. Nothing is ever deleted. Runs under
 * the seeding flag, so the spam gate in inc/security.php treats it as the
 * theme's own write.
 *
 * A subcategory is created under its parent. One that exists already keeps
 * whatever parent the owner gave it.
 *
 * @return array{categories: array, tags: array, failed: int} Slug => term identifier, tag name => term identifier, and the number of terms that could not be created.
 */
function boi_ensure_seed_terms() {
	static $maps = null;

	if ( null !== $maps ) {
		return $maps;
	}

	$previous               = ! empty( $GLOBALS['boi_seeding'] );
	$GLOBALS['boi_seeding'] = true;
	$maps                   = array(
		'categories' => array(),
		'tags'       => array(),
		'failed'     => 0,
	);

	$wanted = array( 'category' => array(), 'post_tag' => array() );

	foreach ( boi_seed_categories() as $slug => $cat ) {
		$wanted['category'][ $slug ] = array( $cat['name'], isset( $cat['description'] ) ? $cat['description'] : '', $slug, isset( $cat['parent'] ) ? (string) $cat['parent'] : '', isset( $cat['description_v1'] ) ? (string) $cat['description_v1'] : '' );
	}

	foreach ( boi_seed_tags() as $name => $description ) {
		$wanted['post_tag'][ $name ] = array( $name, (string) $description, sanitize_title( $name ), '', '' );
	}

	foreach ( $wanted as $taxonomy => $terms ) {
		foreach ( $terms as $key => $term ) {
			list( $name, $description, $slug, $parent_slug, $former ) = $term;

			// A subcategory waits for its parent; without it, it is a failure.
			$parent_id = 0;
			if ( '' !== $parent_slug ) {
				if ( empty( $maps['categories'][ $parent_slug ] ) ) {
					++$maps['failed'];
					continue;
				}
				$parent_id = (int) $maps['categories'][ $parent_slug ];
			}

			$existing                          = get_term_by( 'slug', $slug, $taxonomy );

			if ( $existing && ! is_wp_error( $existing ) ) {
				$stored = trim( html_entity_decode( $existing->description, ENT_QUOTES, 'UTF-8' ) );
				if ( '' !== $description && ( '' === $stored || ( '' !== $former && $stored === $former ) ) ) {
					wp_update_term( $existing->term_id, $taxonomy, array( 'description' => $description ) );
				}
				// Tag names are lowercase (owner's rule of 2026-12-19); a tag made
				// under its old capitalised name takes the new one.
				if ( 'post_tag' === $taxonomy && $existing->name !== $name && strtolower( $existing->name ) === $name ) {
					wp_update_term( $existing->term_id, $taxonomy, array( 'name' => $name ) );
				}
				$id = (int) $existing->term_id;
			} else {
				$made = wp_insert_term(
					$name,
					$taxonomy,
					array(
						'slug'        => $slug,
						'description' => $description,
						'parent'      => $parent_id,
					)
				);
				$id   = is_wp_error( $made ) ? 0 : (int) $made['term_id'];
			}

			if ( $id ) {
				$maps[ 'category' === $taxonomy ? 'categories' : 'tags' ][ $key ] = $id;
			} else {
				++$maps['failed'];
			}
		}
	}

	$GLOBALS['boi_seeding'] = $previous;

	return $maps;
}

/**
 * The categories the theme gave a post before it recorded them, for sites
 * seeded by 1.89.0: the top-level category of the article's leaf, or the
 * one named by "category_v1" in the seed where the article has since moved
 * to another branch.
 *
 * @param array $listicle Seed entry.
 * @param array $maps     From boi_ensure_seed_terms().
 * @return int[]
 */
function boi_seed_terms_v1_categories( $listicle, $maps ) {
	$cats = boi_seed_categories();
	$slug = ! empty( $listicle['category_v1'] ) ? $listicle['category_v1'] : ( isset( $listicle['category'] ) ? $listicle['category'] : '' );

	while ( '' !== $slug && ! empty( $cats[ $slug ]['parent'] ) ) {
		$slug = $cats[ $slug ]['parent'];
	}

	return isset( $maps['categories'][ $slug ] ) ? array( (int) $maps['categories'][ $slug ] ) : array();
}

/**
 * Gives a seeded post its categories and tags, respecting the owner's edits.
 * The categories are set, and the primary one recorded, while the post sits in the default category
 * (Uncategorized) alone, or while its categories are still exactly the set
 * the theme last gave it (post meta _boi_seed_categories; for a post seeded
 * by 1.89.0, which kept no record, the flat category of that release). A
 * post the owner has filed anywhere else keeps the owner's choice. Tags are
 * set only while the post has none.
 *
 * @param int   $post_id  Post identifier.
 * @param array $listicle Seed entry.
 * @return bool False when a term the post should get could not be found or
 *              an assignment failed, so the migration tries again.
 */
function boi_assign_seed_terms( $post_id, $listicle ) {
	$maps     = boi_ensure_seed_terms();
	$slugs    = boi_listicle_categories( $listicle );
	$target   = array_map( 'intval', array_values( array_intersect_key( $maps['categories'], array_flip( $slugs ) ) ) );
	$previous = ! empty( $GLOBALS['boi_seeding'] );
	$ok       = true;

	$GLOBALS['boi_seeding'] = true;

	if ( count( $target ) < count( $slugs ) ) {
		$ok = false;
	}

	if ( $slugs && count( $target ) === count( $slugs ) ) {
		$primary  = (int) $maps['categories'][ $slugs[0] ];
		$current  = array_map( 'intval', wp_get_post_categories( $post_id ) );
		$default  = (int) get_option( 'default_category' );
		$plain    = get_term_by( 'slug', 'uncategorized', 'category' );
		$fallback = array_filter( array( $default, $plain ? (int) $plain->term_id : 0 ) );
		$recorded = get_post_meta( $post_id, '_boi_seed_categories', true );
		$seeded   = is_array( $recorded ) ? array_map( 'intval', $recorded ) : boi_seed_terms_v1_categories( $listicle, $maps );

		sort( $current );
		sort( $seeded );
		sort( $target );

		if ( $current === $target ) {
			update_post_meta( $post_id, '_boi_seed_categories', $target );
			boi_record_primary_category( $post_id, $primary, $target );
		} elseif ( ! $current || ! array_diff( $current, $fallback ) || ( $seeded && $current === $seeded ) ) {
			$set = wp_set_post_categories( $post_id, $target, false );

			if ( is_array( $set ) ) {
				update_post_meta( $post_id, '_boi_seed_categories', $target );
				boi_record_primary_category( $post_id, $primary, $target );
			} else {
				$ok = false;
			}
		}
	}

	// The sections (listicle-topic) follow the same rule: they are set while the
	// post has none, or still holds exactly the sections the theme gave it
	// (post meta _boi_seed_topic, one identifier until 1.246.0 and a list since;
	// before that record existed, the "topic_v1" of an article that has since
	// moved, or its current "topic").
	$sections = boi_listicle_sections( $listicle );

	if ( $sections ) {
		$target = array();

		foreach ( $sections as $slug ) {
			$term = get_term_by( 'slug', $slug, 'listicle-topic' );

			if ( $term ) {
				$target[] = (int) $term->term_id;
			}
		}

		if ( count( $target ) === count( $sections ) ) {
			$current  = wp_get_object_terms( $post_id, 'listicle-topic', array( 'fields' => 'ids' ) );
			$current  = is_wp_error( $current ) ? array() : array_map( 'intval', $current );
			$recorded = array_filter( array_map( 'intval', (array) get_post_meta( $post_id, '_boi_seed_topic', true ) ) );

			if ( ! $recorded ) {
				$previous_slug = ! empty( $listicle['topic_v1'] ) ? $listicle['topic_v1'] : $listicle['topic'];
				$previous_term = get_term_by( 'slug', $previous_slug, 'listicle-topic' );
				$recorded      = $previous_term ? array( (int) $previous_term->term_id ) : array();
			}

			sort( $target );
			sort( $current );
			sort( $recorded );

			if ( $current === $target ) {
				update_post_meta( $post_id, '_boi_seed_topic', $target );
			} elseif ( ! $current || $current === $recorded ) {
				$set = wp_set_object_terms( $post_id, $target, 'listicle-topic', false );

				if ( is_wp_error( $set ) ) {
					$ok = false;
				} else {
					update_post_meta( $post_id, '_boi_seed_topic', $target );
				}
			}
		} else {
			$ok = false;
		}
	}

	$tags = array();

	foreach ( isset( $listicle['tags'] ) ? (array) $listicle['tags'] : array() as $name ) {
		if ( isset( $maps['tags'][ $name ] ) ) {
			$tags[] = $maps['tags'][ $name ];
		} else {
			$ok = false;
		}
	}

	if ( $tags && ! wp_get_post_tags( $post_id, array( 'fields' => 'ids' ) ) ) {
		$set = wp_set_object_terms( $post_id, $tags, 'post_tag', false );

		if ( is_wp_error( $set ) ) {
			$ok = false;
		}
	}

	$GLOBALS['boi_seeding'] = $previous;

	return $ok;
}

/**
 * Version of the category and tag map. Raise it when the seed's categories
 * or tags change, and the migration below runs once more. 2: the
 * subcategories of 1.90.0. 3: the rebalanced sections and categories of
 * 1.141.0, with the section now migrated as well. 4: the lowercase tag
 * names of 1.219.0. 5: one primary category and any number of others, from the
 * review of every article for 1.247.0.
 */
const BOI_TERMS_VERSION = 5;

/**
 * Once per term-map version: gives every seeded post that a site already
 * holds its category and tags, under the same rules as a new post, so a post
 * the owner has filed or tagged keeps what the owner chose. Uncategorized is
 * left in place even when it ends up empty: it is the WordPress default.
 *
 * The version is recorded only when every term exists and every assignment
 * succeeded; otherwise the next admin request tries again.
 *
 * @return void
 */
function boi_migrate_seed_terms() {
	if ( (int) get_option( 'boi_terms_version' ) >= BOI_TERMS_VERSION || ! boi_seed_ready() ) {
		return;
	}

	// The seed must carry this term map. During a file-by-file upload an older
	// seed.json can still be in place; migrating against it would record the
	// version and the right map would never be applied.
	$seed = boi_read_data( 'seed' );
	if ( ! isset( $seed['terms_version'] ) || (int) $seed['terms_version'] !== BOI_TERMS_VERSION ) {
		return;
	}

	$maps = boi_ensure_seed_terms();
	$ok   = empty( $maps['failed'] );

	foreach ( boi_seed_listicles() as $listicle ) {
		$post = get_page_by_path( $listicle['slug'], OBJECT, 'post' );

		if ( $post && ! boi_assign_seed_terms( $post->ID, $listicle ) ) {
			$ok = false;
		}
	}

	if ( $ok ) {
		update_option( 'boi_terms_version', BOI_TERMS_VERSION, false );
	}
}
add_action( 'admin_init', 'boi_migrate_seed_terms', 20 );

/**
 * Standing page definitions: title and content, keyed by role.
 *
 * Built from `pages` in inc/data/seed.json. Each page lists its blocks in
 * order: ["p", text] and ["h", text] are escaped here into a paragraph or a
 * heading; ["html", markup] is block markup used as it stands.
 *
 * @return array
 */
function boi_seed_pages() {
	$p = function ( $text ) {
		return "<!-- wp:paragraph -->\n<p>" . esc_html( $text ) . "</p>\n<!-- /wp:paragraph -->\n\n";
	};
	$h = function ( $text ) {
		return "<!-- wp:heading -->\n<h2 class=\"wp-block-heading\">" . esc_html( $text ) . "</h2>\n<!-- /wp:heading -->\n\n";
	};

	$build = function ( $blocks ) use ( $p, $h ) {
		$content = '';
		foreach ( (array) $blocks as $block ) {
			list( $type, $value ) = array_pad( (array) $block, 2, '' );
			if ( 'p' === $type ) {
				$content .= $p( (string) $value );
			} elseif ( 'h' === $type ) {
				$content .= $h( (string) $value );
			} else {
				$content .= (string) $value;
			}
		}
		return $content;
	};

	$pages = array();
	foreach ( boi_seed_data( 'pages' ) as $key => $page ) {
		$page['content'] = $build( $page['blocks'] ?? array() );
		// Earlier versions of the theme's text (1.172.0), so a page still holding
		// one counts as unedited and can be brought up to date.
		$page['previous'] = array_map( $build, (array) ( $page['previous'] ?? array() ) );
		unset( $page['blocks'] );
		$pages[ $key ] = $page;
	}

	return $pages;
}

/**
 * Content the theme would seed for one standing page.
 *
 * @param string $key Page key.
 * @return string
 */
function boi_seed_page_content( $key ) {
	$pages = boi_seed_pages();

	return isset( $pages[ $key ] ) ? (string) $pages[ $key ]['content'] : '';
}

/**
 * Creates the front page and the about page.
 *
 * @return array Map of key to post identifier.
 */
function boi_create_pages() {
	$pages = boi_seed_pages();

	$map = array();

	foreach ( $pages as $key => $page ) {
		$title_slug = sanitize_title( $page['title'] );
		$slug       = isset( $page['slug'] ) ? $page['slug'] : $title_slug;
		$existing   = get_page_by_path( $slug, OBJECT, 'page' );

		// A page the theme made under an earlier name (Site map at /site-map/) is
		// deleted outright, without a redirect, and the page is made again at the
		// address the seed now names. A page already at the new address that still
		// carries the earlier title is renamed.
		if ( ! empty( $page['legacy']['slug'] ) && $page['legacy']['slug'] !== $slug ) {
			$old = get_page_by_path( $page['legacy']['slug'], OBJECT, 'page' );

			if ( $old ) {
				wp_delete_post( $old->ID, true );
			}
		}

		if ( $existing && ! empty( $page['legacy']['title'] ) && $existing->post_title === $page['legacy']['title'] ) {
			boi_update_post(
				array(
					'ID'         => $existing->ID,
					'post_title' => $page['title'],
				)
			);
		}

		if ( $existing ) {
			$map[ $key ] = (int) $existing->ID;
			continue;
		}

		$post_id = boi_insert_post(
			array(
				'post_title'   => $page['title'],
				'post_name'    => $slug,
				'post_content' => (string) $page['content'],
				'post_status'  => 'publish',
				'post_author'  => boi_seed_author(),
				'post_type'    => 'page',
			)
		);

		if ( ! is_wp_error( $post_id ) && $post_id ) {
			$map[ $key ] = (int) $post_id;
		}
	}

	return $map;
}

/**
 * Creates the navigation as a wp_navigation post.
 *
 * Block themes read navigation from this post type, not from classic menus,
 * so this is what the header's navigation block resolves to when an editor
 * picks it in the Site Editor. The header part ships static links as well,
 * so the menu is present on activation with no selection required.
 *
 * @param array $topics Map of topic slug to term identifier.
 * @param array $pages  Map of page key to post identifier.
 * @return int Navigation post identifier, or 0.
 */
function boi_create_navigation( $topics, $pages ) {
	$existing = get_posts(
		array(
			'post_type'      => 'wp_navigation',
			'name'           => 'primary',
			'post_status'    => 'publish',
			'posts_per_page' => 1,
			'fields'         => 'ids',
		)
	);

	if ( $existing ) {
		return (int) $existing[0];
	}

	$links = '';

	if ( isset( $pages['blog'] ) ) {
		$links .= boi_nav_link_block( __( 'Reflections', 'bestofislam' ), get_permalink( $pages['blog'] ), $pages['blog'], 'page' );
	}

	foreach ( boi_seed_topics() as $slug => $topic ) {
		if ( ! isset( $topics[ $slug ] ) || '' !== $topic['parent'] ) {
			continue;
		}

		$links .= boi_nav_link_block( $topic['name'], get_term_link( (int) $topics[ $slug ], 'listicle-topic' ), $topics[ $slug ], 'listicle-topic' );
	}

	foreach ( array( 'about' => __( 'About', 'bestofislam' ), 'faq' => __( 'FAQ', 'bestofislam' ), 'contact' => __( 'Contact', 'bestofislam' ) ) as $key => $label ) {
		if ( isset( $pages[ $key ] ) ) {
			$links .= boi_nav_link_block( $label, get_permalink( $pages[ $key ] ), $pages[ $key ], 'page' );
		}
	}

	$id = boi_insert_post(
		array(
			'post_type'    => 'wp_navigation',
			'post_title'   => __( 'Primary', 'bestofislam' ),
			'post_name'    => 'primary',
			'post_status'  => 'publish',
			'post_author'  => boi_seed_author(),
			'post_content' => $links,
		)
	);

	return is_wp_error( $id ) ? 0 : (int) $id;
}

/**
 * Builds one navigation-link block.
 *
 * @param string     $label Link text.
 * @param string     $url   Destination.
 * @param int        $id    Object identifier.
 * @param string     $kind  page or taxonomy slug.
 * @return string
 */
function boi_nav_link_block( $label, $url, $id, $kind ) {
	$attrs = array(
		'label' => $label,
		'url'   => $url,
		'id'    => (int) $id,
		'kind'  => 'page' === $kind ? 'post-type' : 'taxonomy',
		'type'  => $kind,
	);

	return '<!-- wp:navigation-link ' . wp_json_encode( $attrs, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE ) . ' /-->' . "\n";
}

/**
 * Removes the WordPress sample content.
 *
 * @return void
 */
function boi_remove_sample_content() {
	$hello = get_page_by_path( 'hello-world', OBJECT, 'post' );

	if ( $hello ) {
		wp_trash_post( $hello->ID );
	}

	$sample = get_page_by_path( 'sample-page', OBJECT, 'page' );

	if ( $sample ) {
		wp_trash_post( $sample->ID );
	}
}

/**
 * Populates the site. Idempotent: nothing is duplicated on a second run.
 *
 * @return array Summary counts.
 */
function boi_populate_content() {
	if ( ! boi_seed_ready() ) {
		return array(
			'topics'    => 0,
			'listicles' => 0,
			'pages'     => 0,
		);
	}

	$topics    = boi_create_topics();
	$pages     = boi_create_pages();
	$listicles = boi_create_listicles( $topics );

	boi_create_navigation( $topics, $pages );
	boi_remove_sample_content();

	// Set the front page and posts page only when the site has not chosen
	// its own: population runs again on updates, and must not undo a choice
	// the owner made after activation.
	// "Chosen" means a published page: a draft or trashed one is as good as none.
	$usable = function ( $id ) {
		$page = $id ? get_post( $id ) : null;
		return $page && 'page' === $page->post_type && 'publish' === $page->post_status;
	};

	$front = (int) get_option( 'page_on_front' );
	$first = ! get_option( 'boi_content_populated' );

	// The first run turns the site's default "latest posts" into the seeded
	// front page. Later runs respect Settings, Reading: a site that has since
	// chosen "Your latest posts" keeps it, and only a static front page that
	// points at a missing page is repaired.
	$set_front = $first
		? ( 'page' !== get_option( 'show_on_front' ) || ! $usable( $front ) )
		: ( 'page' === get_option( 'show_on_front' ) && ! $usable( $front ) );

	if ( isset( $pages['home'] ) && $set_front ) {
		update_option( 'show_on_front', 'page' );
		update_option( 'page_on_front', $pages['home'] );
	}

	$posts_page = (int) get_option( 'page_for_posts' );

	if ( isset( $pages['blog'] ) && ! $usable( $posts_page ) ) {
		update_option( 'page_for_posts', $pages['blog'] );
	}

	boi_backfill_listicle_flags();
	boi_migrate_seed( $topics );
	boi_migrate_seed_terms();

	// The same atomic lock the front-end image import uses, so the two cannot
	// sideload an image at once.
	if ( function_exists( 'boi_attach_featured_images' ) && boi_images_lock_take() ) {
		boi_attach_featured_images();
		boi_images_lock_release();
	}

	boi_migrate_pages( $pages );
	boi_retire_questions_page();
	boi_repair_seed_authors();

	if ( function_exists( 'boi_stagger_seed_dates' ) ) {
		boi_stagger_seed_dates();
	}

	update_option( 'boi_content_populated', gmdate( 'c' ) );

	return array(
		'topics'    => count( $topics ),
		'listicles' => count( $listicles ),
		'pages'     => count( $pages ),
	);
}

/**
 * Runs population once, on first activation.
 *
 * @return void
 */
function boi_populate_on_activation() {
	if ( get_option( 'boi_content_populated' ) ) {
		return;
	}

	boi_register_taxonomy();
	boi_populate_content();
}
add_action( 'after_switch_theme', 'boi_populate_on_activation', 20 );

/**
 * Handles a manual re-run from the settings screen.
 *
 * @return void
 */
function boi_handle_populate_request() {
	if ( ! current_user_can( 'manage_options' ) ) {
		wp_die( esc_html__( 'You are not permitted to do that.', 'bestofislam' ) );
	}

	check_admin_referer( 'boi_populate' );

	$summary = boi_populate_content();

	wp_safe_redirect(
		add_query_arg(
			array(
				'page'          => 'boi-settings',
				'tab'           => 'content',
				'boi_populated' => (int) $summary['listicles'],
			),
			admin_url( 'themes.php' )
		)
	);
	exit;
}
add_action( 'admin_post_boi_populate', 'boi_handle_populate_request' );

/**
 * Corrects records left by earlier versions of the seed.
 *
 * Population never overwrites, so a term created at the top level by an old
 * seed stays there, and a post created with an old title keeps it. This pass
 * moves terms to the parent the current seed declares, and updates the title
 * and excerpt of any seeded post that still carries an earlier version.
 *
 * @param array $topics Map of topic slug to term identifier.
 * @return void
 */
function boi_migrate_seed( $topics ) {
	foreach ( boi_seed_topics() as $slug => $topic ) {
		if ( ! isset( $topics[ $slug ] ) ) {
			continue;
		}

		$term = get_term( $topics[ $slug ], 'listicle-topic' );

		if ( ! $term || is_wp_error( $term ) ) {
			continue;
		}

		$parent = '' !== $topic['parent'] && isset( $topics[ $topic['parent'] ] ) ? (int) $topics[ $topic['parent'] ] : 0;
		$args   = array();

		if ( (int) $term->parent !== $parent ) {
			$args['parent'] = $parent;
		}

		if ( $term->description !== $topic['description'] ) {
			$args['description'] = $topic['description'];
		}

		if ( $args ) {
			wp_update_term( $term->term_id, 'listicle-topic', $args );
		}
	}

	foreach ( boi_seed_listicles() as $listicle ) {
		$post = get_page_by_path( $listicle['slug'], OBJECT, 'post' );

		if ( ! $post ) {
			continue;
		}

		$args = array();
		$slug = $listicle['slug'];

		// The text follows the bundle only while the owner has not edited it, and "not edited" is proven by
		// the fingerprint the theme recorded when it wrote the article (inc/content-sync.php). An article with
		// no record counts as edited and is left for the owner to decide from the Content tab.
		if ( function_exists( 'boi_sync_bundle' ) && ! boi_sync_disabled() && get_post_meta( $post->ID, '_boi_seeded', true ) ) {
			$item = boi_sync_bundle()[ $slug ] ?? null;
			if ( $item ) {
				$sync = boi_sync_state( $post, $slug );
				$act  = boi_sync_decide( $item['fp'], $sync['stored'], $sync['recorded'], $sync['bfp'], $sync['ack'] );
				if ( 'update' === $act ) {
					$args['post_content'] = $item['content'];
					$args['post_title']   = $item['title'];
					$args['post_excerpt'] = $item['excerpt'];
					boi_sync_log( $slug, 'updated to the bundled text' );
				} elseif ( 'newer' === $act && boi_content_fingerprint( $post->post_content ) === boi_content_fingerprint( wp_unslash( $item['content'] ) ) && boi_content_fingerprint( $post->post_content ) !== boi_content_fingerprint( $item['content'] ) ) {
					$args['post_content'] = $item['content']; // Damaged by the old unslashed save and otherwise as written: repaired.
					if ( function_exists( 'boi_sync_replace_edited' ) && boi_sync_replace_edited() && $post->post_title . "\n" . $post->post_excerpt !== $item['title'] . "\n" . $item['excerpt'] ) {
						$saved_as = boi_sync_keep_previous( $post );
						if ( '' !== $saved_as ) { // The edited title and excerpt follow the bundle too, once the owner's text is kept.
							$args['post_title']   = $item['title'];
							$args['post_excerpt'] = $item['excerpt'];
							boi_sync_log( $slug, boi_sync_replaced_note( $saved_as ) );
						}
					}
				} elseif ( 'current' === $act && $sync['stored'] === $item['fp'] && '' === (string) get_post_meta( $post->ID, '_boi_sync_fp', true ) ) {
					boi_sync_record( $post->ID, $item ); // Ours and equal to the bundle: record it.
				}
			}
		}

		$sections = array_values( array_intersect_key( $topics, array_flip( boi_listicle_sections( $listicle ) ) ) );
		if ( $sections ) {
			wp_set_object_terms( $post->ID, $sections, 'listicle-topic' );
		}

		if ( $args ) {
			$args['ID'] = $post->ID;
			boi_update_post( $args );

			// Recorded only when the stored text now equals the bundle: a repaired body under an edited title or
			// excerpt stays edited, so the sync still lists it (or replaces it, with the switch on).
			if ( isset( $args['post_content'] ) && function_exists( 'boi_sync_bundle' ) && isset( boi_sync_bundle()[ $slug ] ) && boi_sync_state( get_post( $post->ID ), $slug )['stored'] === boi_sync_bundle()[ $slug ]['fp'] ) {
				boi_sync_record( $post->ID, boi_sync_bundle()[ $slug ] ); // After the write, so the record is the stored text.
				$saved           = get_post( $post->ID );
				$hashes          = (array) get_option( 'boi_article_hashes', array() );
				$hashes[ $slug ] = boi_content_fingerprint( $saved->post_content );
				update_option( 'boi_article_hashes', $hashes, false );
				$text_hashes          = (array) get_option( 'boi_article_text_hashes', array() );
				$text_hashes[ $slug ] = md5( $saved->post_title . "\n" . $saved->post_excerpt );
				update_option( 'boi_article_text_hashes', $text_hashes, false );
			}
		}
	}
}

/**
 * Brings the content of seeded standing pages up to date, but only while the
 * owner has not edited them, so a customised page is never overwritten.
 *
 * @param array $pages Map of page key to post identifier.
 * @return void
 */
function boi_migrate_pages( $pages ) {
	$hashes = (array) get_option( 'boi_page_hashes', array() );

	$seed = boi_seed_pages();

	foreach ( array( 'about', 'faq', 'contact', 'sources', 'sitemap', 'privacy', 'memes' ) as $key ) {
		if ( empty( $pages[ $key ] ) ) {
			continue;
		}

		$post = get_post( $pages[ $key ] );

		if ( ! $post ) {
			continue;
		}

		$current = boi_content_fingerprint( $post->post_content );
		$fresh   = boi_seed_page_content( $key );

		// Unedited means the stored content still matches what the theme last
		// wrote. With no record, the page counts as unedited only if it holds
		// the theme's text, current or one of its earlier versions; otherwise
		// an edit cannot be ruled out and the page is left as it is.
		if ( isset( $hashes[ $key ] ) ) {
			if ( $hashes[ $key ] !== $current ) {
				continue;
			}
		} else {
			$known = array( $fresh );
			foreach ( (array) ( $seed[ $key ]['previous'] ?? array() ) as $earlier ) {
				$known[] = $earlier;
			}
			$known = array_map( 'boi_content_fingerprint', array_filter( $known ) );
			if ( '' === $fresh || ! in_array( $current, $known, true ) ) {
				continue;
			}
		}

		if ( '' !== $fresh && boi_content_fingerprint( $fresh ) !== $current ) {
			boi_update_post( array( 'ID' => $post->ID, 'post_content' => $fresh ) );
			$current = boi_content_fingerprint( get_post( $post->ID )->post_content );
		}

		$hashes[ $key ] = $current;
	}

	update_option( 'boi_page_hashes', $hashes, false );
}

/**
 * Removes the Questions answered page seeded in 1.34.0, now that the answers
 * live on the front page. The page is moved to the bin, so it can be
 * restored, and only while its content is still what the theme wrote.
 *
 * @return void
 */
function boi_retire_questions_page() {
	$page = get_page_by_path( 'questions-answered', OBJECT, 'page' );

	if ( ! $page || 'trash' === $page->post_status ) {
		return;
	}

	if ( false === strpos( $page->post_content, '<!-- wp:bestofislam/questions /-->' ) ) {
		return;
	}

	$hashes = (array) get_option( 'boi_page_hashes', array() );

	// Trash it only when the record proves the owner has not edited it.
	if ( ! isset( $hashes['questions'] ) || ( md5( $page->post_content ) !== $hashes['questions'] && boi_content_fingerprint( $page->post_content ) !== $hashes['questions'] ) ) {
		return;
	}

	wp_trash_post( $page->ID );
	unset( $hashes['questions'] );
	update_option( 'boi_page_hashes', $hashes, false );
}

/**
 * The user seeded content belongs to: the site's first administrator.
 *
 * Population can run on a front-end request, where nobody is logged in, and
 * WordPress assigns new posts to the current user. Without an explicit author
 * the seeded articles belonged to no one: no author card, an empty author
 * archive, and no author in the Article structured data.
 *
 * @return int User identifier, or 0 when the site has no administrator.
 */
function boi_seed_author() {
	static $id = null;

	if ( null === $id ) {
		$admins = get_users(
			array(
				'role'    => 'administrator',
				'orderby' => 'ID',
				'order'   => 'ASC',
				'number'  => 1,
				'fields'  => 'ID',
			)
		);

		$id = $admins ? (int) $admins[0] : 0;
	}

	return $id;
}

/**
 * Gives an author to seeded articles and pages that were created without
 * one. Posts that already have an author, including any the owner has
 * reassigned, are left alone.
 *
 * @return int Number of posts repaired.
 */
function boi_repair_seed_authors() {
	$author = boi_seed_author();

	if ( ! $author ) {
		return 0;
	}

	$slugs = array();

	foreach ( boi_seed_listicles() as $listicle ) {
		$slugs[] = $listicle['slug'];
	}

	$fixed = 0;

	foreach ( get_posts(
		array(
			'post_type'      => array( 'post', 'page' ),
			'post_status'    => 'any',
			'posts_per_page' => -1,
			'author'         => 0,
		)
	) as $post ) {
		if ( 0 !== (int) $post->post_author ) {
			continue;
		}

		if ( 'post' === $post->post_type && ! in_array( $post->post_name, $slugs, true ) ) {
			continue;
		}

		boi_update_post(
			array(
				'ID'          => $post->ID,
				'post_author' => $author,
			)
		);
		++$fixed;
	}

	return $fixed;
}

/**
 * Seeded articles whose text differs from this release's, and which the
 * update therefore left alone because it cannot tell whether the owner
 * edited them.
 *
 * @return WP_Post[] Keyed by slug.
 */
function boi_differing_articles() {
	$out = array();

	foreach ( boi_seed_listicles() as $listicle ) {
		$post  = get_page_by_path( $listicle['slug'], OBJECT, 'post' );
		$fresh = boi_load_article( $listicle['slug'] );

		if ( ! $post || '' === $fresh ) {
			continue;
		}

		if ( boi_content_fingerprint( $post->post_content ) !== boi_content_fingerprint( $fresh ) ) {
			$out[ $listicle['slug'] ] = $post;
		}
	}

	return $out;
}

/**
 * Lets Settings, Reading decide the front page. A block theme's
 * front-page.html wins over the Reading choice, so a site set to "Your
 * latest posts" would still get the designed front page; in that case the
 * template is dropped and the posts index (home.html) is used.
 *
 * @param string[] $templates Candidate templates.
 * @return string[]
 */
function boi_front_page_follows_reading( $templates ) {
	return 'page' === get_option( 'show_on_front' ) ? $templates : array();
}
add_filter( 'frontpage_template_hierarchy', 'boi_front_page_follows_reading' );

/**
 * Brings the articles the owner selects on the Content tab up to this
 * release's text, replacing whatever they currently hold.
 *
 * @return void
 */
function boi_handle_refresh_articles() {
	if ( ! current_user_can( 'manage_options' ) ) {
		wp_die( esc_html__( 'You are not allowed to do this.', 'bestofislam' ) );
	}

	check_admin_referer( 'boi_refresh_articles' );

	if ( function_exists( 'boi_sync_disabled' ) && boi_sync_disabled() ) {
		wp_safe_redirect( add_query_arg( array( 'page' => 'boi-settings', 'tab' => 'content' ), admin_url( 'themes.php' ) ) ); // The switch comes first: nothing is written.
		exit;
	}

	$chosen  = isset( $_POST['boi_articles'] ) ? array_map( 'sanitize_title', (array) wp_unslash( $_POST['boi_articles'] ) ) : array();
	$allowed = boi_differing_articles();
	$hashes  = (array) get_option( 'boi_article_hashes', array() );
	$done    = 0;

	foreach ( $chosen as $slug ) {
		if ( ! isset( $allowed[ $slug ] ) ) {
			continue;
		}

		if ( function_exists( 'boi_sync_bundle' ) && isset( boi_sync_bundle()[ $slug ] ) && boi_sync_post( $slug ) ) {
			boi_sync_write( $allowed[ $slug ], boi_sync_bundle()[ $slug ] ); // Records the fingerprints too.
			boi_sync_log( $slug, 'took the bundled text' );
		} else {
			boi_update_post(
				array(
					'ID'           => $allowed[ $slug ]->ID,
					'post_content' => boi_load_article( $slug ),
				)
			);
		}

		$hashes[ $slug ] = boi_content_fingerprint( get_post( $allowed[ $slug ]->ID )->post_content );
		++$done;
	}

	update_option( 'boi_article_hashes', $hashes, false );

	wp_safe_redirect( add_query_arg( array( 'page' => 'boi-settings', 'tab' => 'content', 'boi_refreshed' => $done ), admin_url( 'themes.php' ) ) );
	exit;
}
add_action( 'admin_post_boi_refresh_articles', 'boi_handle_refresh_articles' );

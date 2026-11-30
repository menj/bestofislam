<?php
/**
 * Featured images.
 *
 * Every seeded article ships with an image drawn from Wikimedia Commons.
 * Each file was checked against its own Commons metadata and is in the
 * public domain or dedicated under CC0. None depicts a prophet: pieces about
 * Jesus, Abraham, Moses and Muhammad are illustrated with manuscripts, places
 * and objects. Credit is shown beneath each image regardless of licence.
 *
 * @package BestOfIslam
 */

defined( 'ABSPATH' ) || exit;

/**
 * The image manifest, keyed by article slug.
 *
 * @return array
 */
function boi_image_manifest() {
	return array_merge( boi_image_manifest_base(), boi_images_data_featured() );
}

/**
 * The hand-listed manifest entries, from Wikimedia Commons, kept as data in
 * inc/data/image-credits.json.
 *
 * @return array
 */
function boi_image_manifest_base() {
	return boi_read_data( 'image-credits' );
}

/**
 * Sideloads bundled images into the media library and sets each as the
 * featured image of its article. Idempotent: an article that already has a
 * featured image, whether ours or one the owner chose, is left alone.
 *
 * Works in small batches. WordPress generates several resized copies of each
 * image, so loading all of them in one request can outrun a host's time
 * limit. Each call attaches at most $limit images and records its progress
 * after every one, and the theme keeps calling it on later requests until
 * nothing is left to attach.
 *
 * @param int $limit Most images to attach in this call.
 * @return int Number of images attached.
 */
function boi_attach_featured_images( $limit = 3 ) {
	require_once ABSPATH . 'wp-admin/includes/file.php';
	require_once ABSPATH . 'wp-admin/includes/media.php';
	require_once ABSPATH . 'wp-admin/includes/image.php';

	$attached = 0;
	$map      = (array) get_option( 'boi_image_attachments', array() );

	$pending = false;

	foreach ( boi_image_manifest() as $slug => $image ) {
		$post = get_page_by_path( $slug, OBJECT, 'post' );

		if ( ! $post || has_post_thumbnail( $post ) ) {
			continue;
		}

		if ( $attached >= $limit ) {
			$pending = true;
			break;
		}

		// An attachment made before the article was renamed is stored under
		// its old slug. Move it to the current one so it is reused, never
		// sideloaded a second time.
		if ( empty( $map[ $slug ] ) && function_exists( 'boi_post_slug_renames' ) ) {
			foreach ( array_keys( boi_post_slug_renames(), $slug, true ) as $old ) {
				if ( ! empty( $map[ $old ] ) && get_post( (int) $map[ $old ] ) ) {
					$map[ $slug ] = (int) $map[ $old ];
					unset( $map[ $old ] );
					update_option( 'boi_image_attachments', $map, false );
					break;
				}
			}
		}

		// Reuse an attachment created on an earlier run.
		if ( ! empty( $map[ $slug ] ) && get_post( (int) $map[ $slug ] ) ) {
			set_post_thumbnail( $post, (int) $map[ $slug ] );
			++$attached;
			continue;
		}

		$source = BOI_DIR . '/assets/images/featured/' . $image['file'];

		if ( ! file_exists( $source ) ) {
			continue;
		}

		$tmp = wp_tempnam( $image['file'] );

		if ( ! $tmp ) {
			continue;
		}

		if ( ! copy( $source, $tmp ) ) {
			// wp_tempnam() already created the file, so remove it.
			wp_delete_file( $tmp );
			continue;
		}

		$id = media_handle_sideload(
			array(
				'name'     => $image['file'],
				'tmp_name' => $tmp,
			),
			$post->ID,
			$image['alt']
		);

		if ( is_wp_error( $id ) ) {
			wp_delete_file( $tmp );
			continue;
		}

		update_post_meta( $id, '_wp_attachment_image_alt', $image['alt'] );
		update_post_meta( $id, '_boi_credit', array( 'artist' => $image['artist'], 'licence' => $image['licence'], 'source' => $image['source'], 'caption' => isset( $image['caption'] ) ? $image['caption'] : '' ) );
		wp_update_post(
			array(
				'ID'           => $id,
				'post_excerpt' => boi_credit_text( $image ),
			)
		);

		set_post_thumbnail( $post, $id );
		$map[ $slug ] = $id;
		++$attached;
		update_option( 'boi_image_attachments', $map, false );
	}

	update_option( 'boi_images_pending', $pending ? 1 : 0, false );

	return $attached;
}

/**
 * Continues attaching images on later requests while any remain, one small
 * batch per request, then stops checking.
 *
 * @return void
 */
function boi_continue_featured_images() {
	if ( ! get_option( 'boi_images_pending' ) || wp_doing_ajax() || wp_doing_cron() ) {
		return;
	}

	// One request at a time, across both this and the population routine.
	if ( ! boi_images_lock_take() ) {
		return;
	}

	boi_attach_featured_images();
	boi_images_lock_release();
}

/**
 * Takes the image-import lock. add_option() fails if the option exists, which
 * makes taking it a single atomic insert; a transient would let two requests
 * both see "unlocked" and sideload the same image twice. A lock older than a
 * minute is treated as left behind by a request that died.
 *
 * @return bool Whether the lock is now held.
 */
function boi_images_lock_take() {
	if ( add_option( 'boi_images_lock', time(), '', false ) ) {
		return true;
	}

	wp_cache_delete( 'boi_images_lock', 'options' );

	if ( time() - (int) get_option( 'boi_images_lock' ) <= MINUTE_IN_SECONDS ) {
		return false;
	}

	delete_option( 'boi_images_lock' );

	return (bool) add_option( 'boi_images_lock', time(), '', false );
}

/**
 * Releases the image-import lock.
 *
 * @return void
 */
function boi_images_lock_release() {
	delete_option( 'boi_images_lock' );
}
add_action( 'init', 'boi_continue_featured_images', 30 );

/**
 * Plain-text credit line.
 *
 * @param array $image Manifest entry.
 * @return string
 */
function boi_credit_text( $image ) {
	if ( '' === boi_image_source_url( isset( $image['source'] ) ? $image['source'] : '' ) ) {
		/* translators: 1: artist, 2: licence. */
		return sprintf( __( 'Image: %1$s. %2$s.', 'bestofislam' ), $image['artist'], $image['licence'] );
	}

	return sprintf(
		/* translators: 1: artist, 2: licence, 3: source site. */
		__( 'Image: %1$s. %2$s, via %3$s.', 'bestofislam' ),
		$image['artist'],
		$image['licence'],
		boi_image_source_name( isset( $image['source'] ) ? $image['source'] : '' )
	);
}

/**
 * Registers the credit blocks.
 *
 * @return void
 */
function boi_register_image_blocks() {
	register_block_type( 'bestofislam/image-credit', array( 'render_callback' => 'boi_render_image_credit' ) );
	register_block_type( 'bestofislam/image-credits', array( 'render_callback' => 'boi_render_image_credits' ) );
}
add_action( 'init', 'boi_register_image_blocks' );

/**
 * An image's source when it is a web address, else ''. The theme's own
 * artwork records the script that drew it ("bin/make-original-graphics.py"),
 * which is no page to link to and no site to credit.
 *
 * @param string $source Source recorded in the manifest.
 * @return string
 */
function boi_image_source_url( $source ) {
	$source = trim( (string) $source );
	return preg_match( '#^https?://#i', $source ) ? $source : '';
}

/**
 * A credit line: the lead ("Image: Artist. Licence,") and a link to the
 * source site, or the lead closed with a full stop when there is none.
 *
 * @param string $lead   Translated lead, ending in a comma.
 * @param string $source Source recorded in the manifest.
 * @return string Escaped HTML.
 */
function boi_credit_html( $lead, $source ) {
	$url = boi_image_source_url( $source );

	if ( '' === $url ) {
		// A pattern, not rtrim(): rtrim() strips single bytes, and would cut a
		// multibyte letter whose last byte matches one of the Arabic comma's.
		return esc_html( preg_replace( '/[\s,\x{060C}]+$/u', '', $lead ) . '.' );
	}

	return esc_html( $lead ) . ' <a href="' . esc_url( $url ) . '" rel="noopener">' . esc_html( boi_image_source_name( $url ) ) . '</a>';
}

/**
 * The name of the site an image comes from, for its credit line.
 *
 * @param string $url Source page of the image.
 * @return string
 */
function boi_image_source_name( $url ) {
	$host  = strtolower( (string) wp_parse_url( (string) $url, PHP_URL_HOST ) );
	$names = array(
		'pexels.com'             => 'Pexels',
		'pixabay.com'            => 'Pixabay',
		'archive.org'            => 'Internet Archive',
		'wellcomecollection.org' => 'Wellcome Collection',
		'clevelandart.org'       => 'Cleveland Museum of Art',
		'flickr.com'             => 'Flickr',
		'staticflickr.com'       => 'Flickr',
		'loc.gov'                => 'Library of Congress',
	);

	foreach ( $names as $domain => $name ) {
		// The host itself or a subdomain of it, never a look-alike suffix.
		if ( $host === $domain || substr( $host, -strlen( '.' . $domain ) ) === '.' . $domain ) {
			return $name;
		}
	}

	return 'Wikimedia Commons';
}

/**
 * Credit beneath the featured image on a single post.
 *
 * @return string
 */
function boi_render_image_credit() {
	return boi_image_credit_markup( get_post() );
}

/**
 * The credit line of a post's featured image, or of its bundled image when it
 * has none. The image-credit block and the lead and list share it.
 *
 * @param WP_Post|int|null $post Post.
 * @return string
 */
function boi_image_credit_markup( $post ) {
	$post = get_post( $post );

	if ( ! $post ) {
		return '';
	}

	$id = get_post_thumbnail_id( $post );

	if ( ! $id ) {
		$bundled = boi_bundled_image( $post );

		if ( ! $bundled ) {
			return '';
		}

		$caption = ! empty( $bundled['caption'] ) ? '<span class="boi-caption">' . esc_html( $bundled['caption'] ) . '</span> ' : '';

		return '<p class="boi-credit">' . $caption . boi_credit_html( sprintf( /* translators: 1: artist, 2: licence. */ __( 'Image: %1$s. %2$s,', 'bestofislam' ), $bundled['artist'], $bundled['licence'] ), $bundled['source'] ) . '</p>';
	}

	$credit = get_post_meta( $id, '_boi_credit', true );

	if ( ! is_array( $credit ) || empty( $credit['source'] ) ) {
		$caption = wp_get_attachment_caption( $id );
		return '' !== (string) $caption ? '<p class="boi-credit">' . esc_html( $caption ) . '</p>' : '';
	}

	$caption = ! empty( $credit['caption'] ) ? '<span class="boi-caption">' . esc_html( $credit['caption'] ) . '</span> ' : '';

	return '<p class="boi-credit">' . $caption . boi_credit_html( sprintf( /* translators: 1: artist, 2: licence. */ __( 'Image: %1$s. %2$s,', 'bestofislam' ), $credit['artist'], $credit['licence'] ), $credit['source'] ) . '</p>';
}

/**
 * " Source" link for the credits list, or nothing for the theme's own artwork.
 *
 * @param array $image Manifest entry.
 * @return string Escaped HTML.
 */
function boi_credit_source_link( $image ) {
	$url = boi_image_source_url( isset( $image['source'] ) ? $image['source'] : '' );
	return '' === $url ? '' : ' <a href="' . esc_url( $url ) . '" rel="noopener">' . esc_html__( 'Source', 'bestofislam' ) . '</a>';
}

/**
 * Full credits list, for the Sources and standards page.
 *
 * @return string
 */
function boi_render_image_credits() {
	$items = '';

	foreach ( boi_image_manifest() as $slug => $image ) {
		$post = get_page_by_path( $slug, OBJECT, 'post' );

		$items .= sprintf(
			'<li><strong>%1$s</strong>: %2$s. %3$s.%4$s</li>',
			esc_html( $post ? get_the_title( $post ) : $slug ),
			esc_html( $image['artist'] ),
			esc_html( $image['licence'] ),
			boi_credit_source_link( $image )
		);
	}

	foreach ( boi_images_data() as $slug => $entry ) {
		$post = get_page_by_path( $slug, OBJECT, 'post' );

		foreach ( (array) $entry['inline'] as $image ) {
			$items .= sprintf(
				'<li><strong>%1$s</strong>: %2$s. %3$s.%4$s</li>',
				esc_html( $post ? get_the_title( $post ) : $slug ),
				esc_html( $image['artist'] ),
				esc_html( $image['licence'] ),
				boi_credit_source_link( $image )
			);
		}
	}

	if ( function_exists( 'boi_glossary_images' ) ) {
		$all   = boi_glossary_images();
		$group = array();

		if ( ! empty( $all['hero'] ) ) {
			$group[ __( 'Glossary', 'bestofislam' ) ] = array( $all['hero'] );
		}

		foreach ( (array) ( isset( $all['kinds'] ) ? $all['kinds'] : array() ) as $kind => $pool ) {
			$group[ sprintf( /* translators: %s: kind of entry. */ __( 'Glossary, %s entries', 'bestofislam' ), $kind ) ] = $pool;
		}

		foreach ( $group as $label => $images ) {
			foreach ( $images as $image ) {
				$items .= sprintf(
					'<li><strong>%1$s</strong>: %2$s. %3$s.%4$s</li>',
					esc_html( $label ),
					esc_html( $image['artist'] ),
					esc_html( $image['licence'] ),
					boi_credit_source_link( $image )
				);
			}
		}
	}

	// An entry's own photograph, under the entry's title.
	if ( function_exists( 'boi_glossary_terms' ) ) {
		foreach ( boi_glossary_terms() as $term ) {
			if ( empty( $term['portrait']['file'] ) ) {
				continue;
			}
			$items .= sprintf(
				'<li><strong>%1$s</strong>: %2$s. %3$s.%4$s</li>',
				esc_html( sprintf( /* translators: %s: glossary entry title. */ __( 'Glossary, %s', 'bestofislam' ), $term['title'] ) ),
				esc_html( $term['portrait']['artist'] ),
				esc_html( $term['portrait']['licence'] ),
				boi_credit_source_link( $term['portrait'] )
			);
		}
	}

	return '<ul class="boi-credits">' . $items . '</ul>';
}

/**
 * The image bundled with the theme for a seeded article, whether or not it
 * has been copied into the media library yet.
 *
 * Every seeded article ships with its image in assets/images/featured/. The
 * media library copy is made in the background and can lag, or fail on hosts
 * that restrict uploads. Wherever an attached image is missing, this bundled
 * file stands in, so no seeded article is ever shown without its picture.
 *
 * @param int|WP_Post $post Post or identifier.
 * @return array|null Manifest entry plus url, width and height, or null.
 */
function boi_bundled_image( $post ) {
	static $cache = array();

	$post = get_post( $post );

	if ( ! $post ) {
		return null;
	}

	if ( array_key_exists( $post->ID, $cache ) ) {
		return $cache[ $post->ID ];
	}

	$manifest = boi_image_manifest();
	$entry    = isset( $manifest[ $post->post_name ] ) ? $manifest[ $post->post_name ] : null;
	$file     = $entry ? BOI_DIR . '/assets/images/featured/' . $entry['file'] : '';

	if ( ! $entry || ! file_exists( $file ) ) {
		$cache[ $post->ID ] = null;
		return null;
	}

	$size = function_exists( 'wp_getimagesize' ) ? wp_getimagesize( $file ) : getimagesize( $file );

	$entry['url']    = BOI_URI . '/assets/images/featured/' . $entry['file'];
	$entry['width']  = $size ? (int) $size[0] : 0;
	$entry['height'] = $size ? (int) $size[1] : 0;

	$cache[ $post->ID ] = $entry;

	return $entry;
}

/**
 * The bundled image as an img element, carrying the class and inline style
 * the requesting block passed, so it sits in the block's frame exactly as an
 * attached image would.
 *
 * @param array $image Entry from boi_bundled_image().
 * @param array $attr  Attributes requested by the caller.
 * @return string
 */
function boi_bundled_image_html( $image, $attr = array() ) {
	$attr  = is_array( $attr ) ? $attr : wp_parse_args( $attr );
	$class = 'wp-post-image boi-bundled-image' . ( ! empty( $attr['class'] ) ? ' ' . $attr['class'] : '' );

	return sprintf(
		'<img src="%1$s" alt="%2$s" class="%3$s"%4$s%5$s loading="lazy" decoding="async"%6$s />',
		esc_url( $image['url'] ),
		esc_attr( $image['alt'] ),
		esc_attr( $class ),
		$image['width'] ? ' width="' . (int) $image['width'] . '"' : '',
		$image['height'] ? ' height="' . (int) $image['height'] . '"' : '',
		! empty( $attr['style'] ) ? ' style="' . esc_attr( $attr['style'] ) . '"' : ''
	);
}

/**
 * Counts seeded articles whose image is attached in the media library, for
 * the Content tab.
 *
 * @return array Array( attached, total ).
 */
function boi_image_status() {
	$total    = 0;
	$attached = 0;

	foreach ( array_keys( boi_image_manifest() ) as $slug ) {
		$post = get_page_by_path( $slug, OBJECT, 'post' );

		if ( ! $post ) {
			continue;
		}

		++$total;

		if ( has_post_thumbnail( $post ) ) {
			++$attached;
		}
	}

	return array( $attached, $total );
}

/**
 * Quality for the AVIF renditions WordPress makes of an upload (1.166.0).
 * At WordPress's default a 768-wide card weighed about 210 KB on the front
 * page; at 50 the same picture is under a third of that with no visible
 * loss at the sizes it is shown. Filterable as boi_avif_quality.
 *
 * @param int    $quality   Quality WordPress would use.
 * @param string $mime_type Output type.
 * @return int
 */
function boi_avif_quality( $quality, $mime_type = '' ) {
	return 'image/avif' === $mime_type ? (int) apply_filters( 'boi_avif_quality', 50 ) : $quality;
}
add_filter( 'wp_editor_set_quality', 'boi_avif_quality', 10, 2 );

/**
 * The quality the theme's featured images were last rendered at, as stored
 * in boi_subsizes_quality. When it differs from boi_avif_quality(), the
 * renditions of every featured image the theme added are made again, a few
 * at a time by WP-Cron, so a site that took its images under an earlier
 * release gets the smaller files (and the boi-lead size) without any action.
 *
 * @return bool Whether work remains.
 */
function boi_regenerate_subsizes() {
	$want = (string) boi_avif_quality( 0, 'image/avif' );

	if ( get_option( 'boi_subsizes_quality' ) === $want ) {
		return false;
	}

	if ( ! boi_images_lock_take() ) {
		return true;
	}

	require_once ABSPATH . 'wp-admin/includes/image.php';

	$map  = array_values( array_unique( array_map( 'intval', (array) get_option( 'boi_image_attachments', array() ) ) ) );
	$done = array_map( 'intval', (array) get_option( 'boi_subsizes_done', array() ) );
	$left = array_values( array_diff( $map, $done ) );

	foreach ( array_slice( $left, 0, (int) apply_filters( 'boi_subsizes_batch', 4 ) ) as $id ) {
		$file = function_exists( 'wp_get_original_image_path' ) ? wp_get_original_image_path( $id ) : '';
		$file = $file ? $file : get_attached_file( $id );

		if ( $file && file_exists( $file ) ) {
			$meta = wp_generate_attachment_metadata( $id, $file );
			if ( $meta && ! is_wp_error( $meta ) ) {
				wp_update_attachment_metadata( $id, $meta );
			}
		}

		$done[] = $id;
	}

	$remaining = count( array_diff( $map, $done ) );

	if ( $remaining ) {
		update_option( 'boi_subsizes_done', $done, false );
	} else {
		update_option( 'boi_subsizes_quality', $want, true ); // Autoloaded: read on every request.
		delete_option( 'boi_subsizes_done' );
	}

	boi_images_lock_release();

	return $remaining > 0;
}

/**
 * Runs a batch on the cron event and books the next one a minute later
 * while work remains.
 *
 * @return void
 */
function boi_regenerate_subsizes_cron() {
	if ( boi_regenerate_subsizes() && ! wp_next_scheduled( 'boi_regenerate_subsizes' ) ) {
		wp_schedule_single_event( time() + MINUTE_IN_SECONDS, 'boi_regenerate_subsizes' );
	}
}
add_action( 'boi_regenerate_subsizes', 'boi_regenerate_subsizes_cron' );

/**
 * Books the first batch once the featured images are all in the library and
 * the renditions are out of date.
 *
 * @return void
 */
function boi_schedule_subsizes() {
	if ( get_option( 'boi_images_pending' ) || get_option( 'boi_subsizes_quality' ) === (string) boi_avif_quality( 0, 'image/avif' ) ) {
		return;
	}

	if ( ! wp_next_scheduled( 'boi_regenerate_subsizes' ) ) {
		wp_schedule_single_event( time() + MINUTE_IN_SECONDS, 'boi_regenerate_subsizes' );
	}
}
add_action( 'init', 'boi_schedule_subsizes', 40 );

/**
 * The card images in the query grids (front page, archives, search, 404)
 * are shown at most about 600 pixels wide, yet WordPress gives them the
 * sizes hint of a full-width 1400-pixel image, so phones fetched the 1024
 * or 1400 file. The hint is set to the card's real width, and the first card
 * loses the fetchpriority="high" WordPress gives it, which competed with the
 * hero image, the front page's largest paint (1.166.0).
 *
 * The grids have a 17rem minimum column inside the 76rem wide size, so a
 * card image is at most about 530 pixels wide in one column, 380 in two,
 * 330 in three and 250 in four. The hint follows those steps, and a desktop
 * at one pixel per point takes the 300 rendition (1.168.0).
 *
 * @param string $html  Block output.
 * @param array  $block Parsed block.
 * @return string
 */
function boi_card_image_sizes( $html, $block ) {
	if ( empty( $block['attrs']['isLink'] ) || false === strpos( $html, '<img' ) ) {
		return $html;
	}

	$sizes = (string) apply_filters( 'boi_card_image_sizes', '(max-width: 600px) calc(100vw - 4.5rem), (max-width: 900px) calc(50vw - 3rem), (max-width: 1280px) calc(33vw - 2.5rem), 270px' );
	// A lazy image keeps the "auto" WordPress 6.7 puts first, so browsers that
	// support it can use the laid-out width.
	if ( false !== strpos( $html, 'loading="lazy"' ) ) {
		$sizes = 'auto, ' . $sizes;
	}
	$html  = preg_replace( '/\ssizes="[^"]*"/', ' sizes="' . esc_attr( $sizes ) . '"', $html, 1 );

	return preg_replace( '/\sfetchpriority="high"/', '', $html, 1 );
}
add_filter( 'render_block_core/post-featured-image', 'boi_card_image_sizes', 10, 2 );

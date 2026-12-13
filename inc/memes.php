<?php
/**
 * Memes readers may download and share (1.215.0).
 *
 * The Memes page holds the bestofislam/memes block, which lists every meme in
 * inc/data/memes.json. Each one shows as an AVIF preview and carries a link
 * that downloads the full-size JPEG, since the apps people share memes on
 * take JPEG everywhere and AVIF only in some places. Both files sit in
 * assets/images/memes, outside the media library, so the AVIF-only rule for
 * uploads (inc/avif-only.php) does not touch them.
 *
 * @package BestOfIslam
 */

defined( 'ABSPATH' ) || exit;

/**
 * The memes, in the order the page shows them.
 *
 * @return array[] Each with slug, title, alt and caption.
 */
function boi_memes() {
	static $memes = null;

	if ( null === $memes ) {
		$raw   = is_readable( BOI_DIR . '/inc/data/memes.json' ) ? file_get_contents( BOI_DIR . '/inc/data/memes.json' ) : ''; // phpcs:ignore WordPress.WP.AlternativeFunctions
		$memes = json_decode( (string) $raw, true );
		$memes = is_array( $memes ) ? $memes : array();
	}

	return $memes;
}

/**
 * Registers the memes block.
 *
 * @return void
 */
function boi_register_memes_block() {
	register_block_type( 'bestofislam/memes', array( 'render_callback' => 'boi_render_memes' ) );
}
add_action( 'init', 'boi_register_memes_block' );

/**
 * Renders the grid of memes, each with its download link.
 *
 * @return string
 */
function boi_render_memes() {
	$items = '';
	$shown = 0;

	foreach ( boi_memes() as $meme ) {
		$slug = sanitize_title( $meme['slug'] ?? '' );
		$avif = '/assets/images/memes/' . $slug . '.avif';
		$jpeg = '/assets/images/memes/' . $slug . '.jpg';

		if ( '' === $slug || ! is_readable( BOI_DIR . $avif ) || ! is_readable( BOI_DIR . $jpeg ) ) {
			continue;
		}

		$size = size_format( (int) filesize( BOI_DIR . $jpeg ), 0 );

		$items .= sprintf(
			'<li class="boi-memes__card"><a class="boi-memes__media" href="%1$s"><img src="%2$s" width="800" height="800" alt="%3$s" loading="%11$s" decoding="async"></a><div class="boi-memes__body"><p class="boi-memes__kicker">%4$s</p><h2 class="boi-memes__title">%5$s</h2><p class="boi-memes__caption">%6$s</p><a class="boi-memes__download" href="%1$s" download="%7$s">%8$s<span>%9$s</span><span class="boi-memes__size">%10$s</span></a></div></li>',
			esc_url( BOI_URI . $jpeg ),
			esc_url( BOI_URI . $avif ),
			esc_attr( $meme['alt'] ?? '' ),
			esc_html( $meme['topic'] ?? '' ),
			esc_html( $meme['title'] ?? '' ),
			wp_kses( $meme['caption'] ?? '', array( 'a' => array( 'href' => true ) ) ),
			esc_attr( 'best-of-islam-' . $slug . '.jpg' ),
			function_exists( 'boi_ui_icon' ) ? boi_ui_icon( 'download' ) : '',
			esc_html__( 'Download JPEG', 'bestofislam' ),
			esc_html( $size ),
			// The first row is above the fold on a wide screen; the rest load as they near it.
			$shown++ < 3 ? 'eager' : 'lazy'
		);
	}

	if ( '' === $items ) {
		return '';
	}

	return '<ul class="boi-memes">' . $items . '</ul>';
}

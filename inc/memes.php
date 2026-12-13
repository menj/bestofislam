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

	foreach ( boi_memes() as $meme ) {
		$slug = sanitize_title( $meme['slug'] ?? '' );
		$avif = '/assets/images/memes/' . $slug . '.avif';
		$jpeg = '/assets/images/memes/' . $slug . '.jpg';

		if ( '' === $slug || ! is_readable( BOI_DIR . $avif ) || ! is_readable( BOI_DIR . $jpeg ) ) {
			continue;
		}

		$size = size_format( (int) filesize( BOI_DIR . $jpeg ), 0 );

		$items .= sprintf(
			'<li class="boi-memes__item"><figure class="boi-memes__figure"><a class="boi-memes__open" href="%1$s"><img src="%2$s" width="800" height="800" alt="%3$s" loading="lazy" decoding="async"></a><figcaption class="boi-memes__caption"><strong class="boi-memes__title">%4$s</strong> %5$s</figcaption></figure><a class="boi-memes__download" href="%1$s" download="%6$s">%7$s</a></li>',
			esc_url( BOI_URI . $jpeg ),
			esc_url( BOI_URI . $avif ),
			esc_attr( $meme['alt'] ?? '' ),
			esc_html( $meme['title'] ?? '' ),
			wp_kses( $meme['caption'] ?? '', array( 'a' => array( 'href' => true ) ) ),
			esc_attr( 'best-of-islam-' . $slug . '.jpg' ),
			/* translators: %s: file size, such as 510 KB. */
			esc_html( sprintf( __( 'Download (JPEG, %s)', 'bestofislam' ), $size ) )
		);
	}

	if ( '' === $items ) {
		return '';
	}

	return '<ul class="boi-memes alignwide">' . $items . '</ul>';
}

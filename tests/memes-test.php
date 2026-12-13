<?php
/**
 * The Memes block (inc/memes.php): every meme in inc/data/memes.json shows
 * its AVIF preview, a caption, and a link that downloads its JPEG under a
 * Best of Islam file name.
 * WordPress is replaced by stubs.
 *
 * Run: php tests/memes-test.php
 *
 * @package BestOfIslam
 */

if ( 'cli' !== PHP_SAPI ) {
	exit;
}

define( 'ABSPATH', __DIR__ . '/' );
define( 'BOI_DIR', dirname( __DIR__ ) );
define( 'BOI_URI', 'https://x.test/wp-content/themes/bestofislam' );

function add_action() {}
function register_block_type() {}
function __( $s ) { return $s; }
function esc_url( $s ) { return $s; }
function esc_attr( $s ) { return htmlspecialchars( (string) $s, ENT_QUOTES, 'UTF-8' ); }
function esc_html( $s ) { return htmlspecialchars( (string) $s, ENT_QUOTES, 'UTF-8' ); }
function wp_kses( $s ) { return $s; }
function sanitize_title( $s ) { return strtolower( preg_replace( '/[^A-Za-z0-9-]+/', '-', (string) $s ) ); }
function size_format( $b ) { return round( $b / 1024 ) . ' KB'; }

require BOI_DIR . '/inc/memes.php';

$fails = 0;
$count = 0;
function check( $ok, $label ) {
	global $fails, $count;
	++$count;
	if ( ! $ok ) {
		++$fails;
		echo "FAIL: $label\n";
	}
}

$memes = boi_memes();
check( count( $memes ) >= 1, 'the data file lists memes' );

$out = boi_render_memes();
check( 0 === strpos( $out, '<ul class="boi-memes alignwide">' ), 'the block is a list' );
check( count( $memes ) === substr_count( $out, '<li class="boi-memes__item">' ), 'every meme is shown' );

foreach ( $memes as $m ) {
	$slug = $m['slug'];
	check( false !== strpos( $out, 'src="' . BOI_URI . '/assets/images/memes/' . $slug . '.avif"' ), "$slug: AVIF preview" );
	check( false !== strpos( $out, 'href="' . BOI_URI . '/assets/images/memes/' . $slug . '.jpg" download="best-of-islam-' . $slug . '.jpg"' ), "$slug: JPEG download under a Best of Islam name" );
	$jpg = file_get_contents( BOI_DIR . '/assets/images/memes/' . $slug . '.jpg', false, null, 0, 3 );
	check( "\xFF\xD8\xFF" === $jpg, "$slug: the download is a JPEG file" );
	$avif = file_get_contents( BOI_DIR . '/assets/images/memes/' . $slug . '.avif', false, null, 4, 8 );
	check( 'ftypavif' === $avif, "$slug: the preview is an AVIF file" );
}
check( false !== strpos( $out, 'Download (JPEG, ' ), 'the link names the format and size' );

echo $fails ? "$fails of $count checks failed\n" : "OK: $count checks\n";
exit( $fails ? 1 : 0 );

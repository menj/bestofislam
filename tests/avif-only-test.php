<?php
/**
 * AVIF only (1.212.0): a JPEG upload becomes AVIF, a JPEG attachment is
 * converted in place with its JPEG files deleted, and the hero picks the
 * largest AVIF rendition within its width.
 *
 * WordPress and the image editor are stubbed; the editor "writes" AVIF by
 * creating the file. Run: php tests/avif-only-test.php
 *
 * @package BestOfIslam
 */

if ( 'cli' !== PHP_SAPI ) {
	exit;
}

define( 'ABSPATH', sys_get_temp_dir() . '/boi-avif-' . getmypid() . '/' );
define( 'BOI_VERSION', '9.9.9' );
@mkdir( ABSPATH . 'wp-admin/includes', 0777, true );
file_put_contents( ABSPATH . 'wp-admin/includes/image.php', '<?php' );

$GLOBALS['opt']   = array();
$GLOBALS['meta']  = array();
$GLOBALS['file']  = array();
$GLOBALS['mime']  = array();

function add_filter() {}
function add_action() {}
function apply_filters( $h, $v ) { return $v; }
function wp_image_editor_supports() { return true; }
function is_wp_error( $x ) { return $x instanceof WP_Error; }
class WP_Error {}
function trailingslashit( $s ) { return rtrim( $s, '/' ) . '/'; }
function wp_unique_filename( $dir, $name ) { return $name; }
function wp_delete_file( $f ) { @unlink( $f ); }
function get_attached_file( $id ) { return $GLOBALS['file'][ $id ] ?? false; }
function update_attached_file( $id, $f ) { $GLOBALS['file'][ $id ] = $f; }
function wp_get_original_image_path( $id ) {
	$m = $GLOBALS['meta'][ $id ] ?? array();
	return ! empty( $m['original_image'] ) ? dirname( $GLOBALS['file'][ $id ] ) . '/' . $m['original_image'] : $GLOBALS['file'][ $id ];
}
function wp_get_attachment_metadata( $id ) { return $GLOBALS['meta'][ $id ] ?? false; }
function wp_update_attachment_metadata( $id, $m ) { $GLOBALS['meta'][ $id ] = $m; }
function wp_update_post( $a ) { $GLOBALS['mime'][ $a['ID'] ] = $a['post_mime_type']; }
function delete_transient() {}
function get_option( $k, $d = false ) { return $GLOBALS['opt'][ $k ] ?? $d; }
function update_option( $k, $v ) { $GLOBALS['opt'][ $k ] = $v; }

/** Stub editor: "saves" by writing a marker file of the requested type. */
class Stub_Editor {
	public function save( $path, $mime ) {
		file_put_contents( $path, $mime );
		return array( 'path' => $path );
	}
}
function wp_get_image_editor( $file ) { return file_exists( $file ) ? new Stub_Editor() : new WP_Error(); }

/** Stub metadata: makes 300, 768 and 1536 sizes beside the file, in its type. */
function wp_generate_attachment_metadata( $id, $file ) {
	if ( ! empty( $GLOBALS['meta_fails'] ) ) {
		return false;
	}
	$ext   = pathinfo( $file, PATHINFO_EXTENSION );
	$base  = pathinfo( $file, PATHINFO_FILENAME );
	$sizes = array();
	foreach ( array( 'medium' => 300, 'medium_large' => 768, '1536x1536' => 1536 ) as $name => $w ) {
		$f = $base . '-' . $w . 'x' . $w . '.' . $ext;
		file_put_contents( dirname( $file ) . '/' . $f, 'x' );
		$sizes[ $name ] = array( 'file' => $f, 'width' => $w, 'mime-type' => 'avif' === $ext ? 'image/avif' : 'image/jpeg' );
	}
	return array( 'file' => basename( $file ), 'sizes' => $sizes );
}

require dirname( __DIR__ ) . '/inc/avif-only.php';

$fail = 0;
function check( $ok, $what ) {
	global $fail;
	if ( ! $ok ) {
		++$fail;
		echo "FAIL: $what\n";
	}
}

$dir = ABSPATH . 'uploads';
@mkdir( $dir, 0777, true );

// 1. An upload: the JPEG is replaced by an AVIF before the attachment exists.
file_put_contents( "$dir/new.jpg", 'jpeg' );
$up = boi_upload_as_avif( array( 'file' => "$dir/new.jpg", 'url' => 'https://x.test/uploads/new.jpg', 'type' => 'image/jpeg' ) );
check( 'image/avif' === $up['type'], 'upload type is AVIF' );
check( "$dir/new.avif" === $up['file'] && file_exists( $up['file'] ), 'upload file is the AVIF' );
check( 'https://x.test/uploads/new.avif' === $up['url'], 'upload URL is the AVIF' );
check( ! file_exists( "$dir/new.jpg" ), 'uploaded JPEG deleted' );
$png = boi_upload_as_avif( array( 'file' => "$dir/a.png", 'url' => 'u', 'type' => 'image/png' ) );
check( 'image/png' === $png['type'], 'a PNG upload is left alone' );

// 2. An attachment in the library: a scaled JPEG, its original and three
// sizes. After conversion only AVIF files remain.
file_put_contents( "$dir/old.jpg", 'jpeg' );
file_put_contents( "$dir/old-scaled.jpg", 'jpeg' );
$GLOBALS['file'][7] = "$dir/old-scaled.jpg";
$GLOBALS['meta'][7] = array( 'original_image' => 'old.jpg' ) + wp_generate_attachment_metadata( 7, "$dir/old-scaled.jpg" );
check( boi_convert_jpeg_attachment( 7 ), 'attachment converted' );
check( 'image/avif' === $GLOBALS['mime'][7], 'attachment type is AVIF' );
check( "$dir/old.avif" === get_attached_file( 7 ), 'attachment points at the AVIF made from the original' );
check( array() === glob( "$dir/old*.jp*g" ), 'every JPEG of the attachment deleted: ' . implode( ', ', glob( "$dir/old*.jp*g" ) ) );
check( 4 === count( glob( "$dir/old*.avif" ) ), 'AVIF original and three AVIF sizes on disk' );

// 2b. Metadata fails: the attachment is put back and keeps its JPEGs.
file_put_contents( "$dir/keep.jpg", 'jpeg' );
$GLOBALS['file'][5] = "$dir/keep.jpg";
$GLOBALS['meta'][5] = array( 'file' => 'keep.jpg', 'sizes' => array() );
$GLOBALS['meta_fails'] = true;
check( ! boi_convert_jpeg_attachment( 5 ), 'failed metadata reports failure' );
$GLOBALS['meta_fails'] = false;
check( "$dir/keep.jpg" === get_attached_file( 5 ) && file_exists( "$dir/keep.jpg" ), 'failed conversion keeps the JPEG' );
check( 'image/jpeg' === $GLOBALS['mime'][5], 'failed conversion restores the type' );
check( ! file_exists( "$dir/keep.avif" ), 'failed conversion removes its AVIF' );

// 3. The hero rendition: the widest AVIF within the width, never the original.
// boi_hero_rendition() is lifted out of inc/front.php, which needs WordPress.
$src = (string) file_get_contents( dirname( __DIR__ ) . '/inc/front.php' );
if ( ! preg_match( '/^function boi_hero_rendition\(.*?^}$/ms', $src, $m ) ) {
	echo "FAIL: boi_hero_rendition() not found\n";
	exit( 1 );
}
eval( $m[0] ); // phpcs:ignore
function wp_get_attachment_image_url( $id, $size ) {
	if ( 'full' === $size ) {
		return 'full:' . basename( $GLOBALS['file'][ $id ] );
	}
	return 'size:' . $GLOBALS['meta'][ $id ]['sizes'][ $size ]['file'];
}

check( 'size:old-1536x1536.avif' === boi_hero_rendition( 7, 1536 ), 'hero wide: 1536 AVIF' );
check( 'size:old-768x768.avif' === boi_hero_rendition( 7, 768 ), 'hero phone: 768 AVIF' );

// An AVIF rendition wins over a wider JPEG one left from before.
$GLOBALS['file'][8] = "$dir/mix.jpg";
$GLOBALS['meta'][8] = array(
	'sizes' => array(
		'a' => array( 'file' => 'mix-1024.jpg', 'width' => 1024, 'mime-type' => 'image/jpeg' ),
		'b' => array( 'file' => 'mix-768.avif', 'width' => 768, 'mime-type' => 'image/avif' ),
		'c' => array( 'file' => 'mix-2048.avif', 'width' => 2048, 'mime-type' => 'image/avif' ),
	),
);
check( 'size:mix-768.avif' === boi_hero_rendition( 8, 1536 ), 'AVIF preferred over a wider JPEG, too-wide sizes skipped' );

// No rendition at all: the original.
$GLOBALS['file'][9] = "$dir/tiny.avif";
$GLOBALS['meta'][9] = array( 'sizes' => array() );
check( 'full:tiny.avif' === boi_hero_rendition( 9, 1536 ), 'no rendition: the original' );

array_map( 'unlink', glob( "$dir/*" ) );
@rmdir( $dir );

echo $fail ? "FAIL: $fail\n" : "OK: AVIF upload, in-place conversion and hero rendition\n";
exit( $fail ? 1 : 0 );

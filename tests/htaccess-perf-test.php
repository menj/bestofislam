<?php
/**
 * Self-test for the "caching and compression" lines that inc/security.php
 * writes into .htaccess (1.166.0). Run: php tests/htaccess-perf-test.php
 *
 * Takes boi_perf_htaccess_lines() and boi_perf_htaccess_on() out of
 * inc/security.php and checks that every IfModule and FilesMatch block is
 * closed, that text responses are compressed, that each static type the
 * pages load has a lifetime of a year, that HTML is never given one, and
 * that BOI_BROWSER_CACHING false turns the section off.
 *
 * @package BestOfIslam
 */

if ( 'cli' !== PHP_SAPI ) {
	exit;
}

$boi_src = (string) file_get_contents( dirname( __DIR__ ) . '/inc/security.php' );
foreach ( array( 'boi_perf_htaccess_lines', 'boi_perf_htaccess_on' ) as $boi_fn ) {
	if ( ! preg_match( '/^function ' . $boi_fn . '\(.*?^}$/ms', $boi_src, $boi_m ) ) {
		echo "FAIL $boi_fn not found in inc/security.php\n";
		exit( 1 );
	}
	eval( $boi_m[0] ); // phpcs:ignore Squiz.PHP.Eval.Discouraged -- test only.
}

$boi_fail = 0;
function boi_check( $ok, $label ) {
	global $boi_fail;
	echo ( $ok ? 'ok   ' : 'FAIL ' ) . $label . "\n";
	$boi_fail += $ok ? 0 : 1;
}

$lines = boi_perf_htaccess_lines();
$text  = implode( "\n", $lines );

$depth = 0;
$ok    = true;
foreach ( $lines as $line ) {
	if ( preg_match( '/^<(IfModule|FilesMatch)\b/', $line ) ) {
		++$depth;
	} elseif ( preg_match( '/^<\/(IfModule|FilesMatch)>/', $line ) ) {
		--$depth;
		$ok = $ok && $depth >= 0;
	}
}
boi_check( $ok && 0 === $depth, 'every IfModule and FilesMatch block is closed' );

boi_check( 1 === preg_match( '/AddOutputFilterByType DEFLATE[^\n]*\btext\/html\b[^\n]*\btext\/css\b[^\n]*\bapplication\/javascript\b/', $text ), 'HTML, CSS and JavaScript are compressed' );

$all = true;
foreach ( array( 'image/avif', 'image/webp', 'image/jpeg', 'image/png', 'font/woff2', 'text/css', 'application/javascript' ) as $type ) {
	$all = $all && false !== strpos( $text, 'ExpiresByType ' . $type . ' "access plus 1 year"' );
}
boi_check( $all, 'images, fonts, CSS and JavaScript get a year in the browser cache' );

boi_check( false === strpos( $text, 'ExpiresByType text/html' ) && false === strpos( $text, 'ExpiresDefault' ), 'pages get no browser lifetime' );

preg_match( '/<FilesMatch "([^"]+)">/', $text, $m );
$rx = '/' . str_replace( '/', '\/', $m[1] ?? '' ) . '/';
boi_check( 1 === preg_match( $rx, 'a.avif' ) && 1 === preg_match( $rx, 'x.woff2' ) && 1 === preg_match( $rx, 'front.css' ) && 0 === preg_match( $rx, 'index.php' ) && 0 === preg_match( $rx, 'page.html' ), 'the Cache-Control header matches static files and no page' );

boi_check( true === boi_perf_htaccess_on(), 'on by default' );
define( 'BOI_BROWSER_CACHING', false );
boi_check( false === boi_perf_htaccess_on(), 'BOI_BROWSER_CACHING false turns it off' );

echo $boi_fail ? "$boi_fail failed\n" : "all passed\n";
exit( $boi_fail ? 1 : 0 );

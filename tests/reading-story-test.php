<?php
/**
 * The reading order tells one story: every seeded article sits in it once,
 * every part carries a lead that ties it to the part before, the path opens
 * with the case for God and ends with the call to worship one God, and the
 * sections sort into the same arc.
 *
 * Run: php tests/reading-story-test.php
 *
 * @package BestOfIslam
 */

if ( 'cli' !== PHP_SAPI ) {
	exit;
}

define( 'ABSPATH', __DIR__ . '/' );
define( 'BOI_DIR', dirname( __DIR__ ) );

function __( $s ) { return $s; }
function add_action() {}
function add_filter() {}
function apply_filters( $hook, $value ) { return $value; }

require BOI_DIR . '/inc/reading.php';

$fail = 0;
function check( $ok, $msg ) {
	global $fail;
	if ( ! $ok ) {
		echo "FAIL: $msg\n";
		++$fail;
	}
}

$seed  = json_decode( (string) file_get_contents( BOI_DIR . '/inc/data/seed.json' ), true );
$seeds = array_column( $seed['listicles'], 'slug' );
$order = boi_reading_order();
$all   = array();

foreach ( $order as $i => $part ) {
	check( ! empty( $part['label'] ), "part $i has a label" );
	check( ! empty( $part['lead'] ) && strlen( $part['lead'] ) <= 220, "part $i has a lead of one or two sentences" );
	check( ! empty( $part['slugs'] ), "part $i has articles" );
	$all = array_merge( $all, $part['slugs'] );
}

check( count( $all ) === count( array_unique( $all ) ), 'no article appears twice' );
foreach ( array_diff( $all, $seeds ) as $s ) {
	check( false, "$s is in the order but not seeded" );
}
foreach ( array_diff( $seeds, $all ) as $s ) {
	check( false, "$s is seeded but not placed in the reading order" );
}

check( 'Whether belief is reasonable' === $order[0]['label'], 'the story opens with the case for God' );
check( 'universe-demands-creator' === $order[0]['slugs'][0], 'the first article is the case for a Creator' );
check( 'principles-of-dawah-in-the-quran' === end( $all ), 'the story ends with the call to worship one God' );
check( false !== stripos( $order[0]['lead'], 'one God' ), 'the first lead states the premise' );
check( false !== stripos( end( $order )['lead'], 'one God' ), 'the last lead returns to the premise' );

// Sections sort into the same arc; every seeded section is named.
$sections = boi_section_order();
foreach ( array_keys( $seed['topics'] ) as $slug ) {
	check( in_array( $slug, $sections, true ), "section $slug is placed in the story" );
}
$terms = array();
foreach ( array_reverse( array_keys( $seed['topics'] ) ) as $i => $slug ) {
	$terms[] = (object) array( 'slug' => $slug, 'term_id' => $i + 1 );
}
$terms[] = (object) array( 'slug' => 'unnamed', 'term_id' => 99 );
$sorted  = array_column( boi_sort_sections( $terms ), 'slug' );
check( array_merge( $sections, array( 'unnamed' ) ) === $sorted, 'sections sort into story order, unnamed last' );

echo $fail ? "$fail failure(s)\n" : "reading-story: all checks passed\n";
exit( $fail ? 1 : 0 );

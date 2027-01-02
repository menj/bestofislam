<?php
/**
 * Descriptions, Glossary titles and the single title tag, with WordPress
 * stubbed.
 *
 * Checks that a description is cut at a word boundary within 160
 * characters, that a short Glossary definition gains a line naming the
 * term, that a description the owner typed in Rank Math is left alone while
 * Rank Math's template output gives way to the theme's, that a Glossary entry
 * named like a section says it is the definition, and that the block theme's
 * title tag is dropped once Rank Math prints its own.
 *
 * Run: php tests/seo-description-test.php
 *
 * @package BestOfIslam
 */

if ( 'cli' !== PHP_SAPI ) {
	exit;
}

define( 'BOI_DIR', dirname( __DIR__ ) );

$GLOBALS['ctx']     = array();
$GLOBALS['actions'] = array();
function ctx( $k ) { return ! empty( $GLOBALS['ctx'][ $k ] ); }
function __( $s ) { return $s; }
function apply_filters( $h, $v ) { return $v; }
function wp_strip_all_tags( $s ) { return strip_tags( (string) $s ); }
function get_bloginfo() { return 'Best of Islam'; }
function is_front_page() { return false; }
function is_home() { return false; }
function is_tax() { return false; }
function is_category() { return false; }
function is_tag() { return false; }
function is_author() { return false; }
function is_singular( $t = '' ) { return ctx( 'singular' ); }
function get_queried_object() { return $GLOBALS['ctx']['post'] ?? null; }
function get_queried_object_id() { return 1; }
function get_post_meta() { return $GLOBALS['ctx']['rm_desc'] ?? ''; }
function get_term_meta() { return ''; }
function get_the_title() { return 'Sawm'; }
function boi_meta_description() { return $GLOBALS['ctx']['ours'] ?? ''; }
function boi_is_glossary_page() { return ctx( 'glossary' ); }
function boi_glossary_term_by_slug( $slug ) { return $GLOBALS['ctx']['term'] ?? null; }
function taxonomy_exists() { return true; }
function get_term_by( $f, $name, $tax ) { return 'listicle-topic' === $tax && 'Islamophobia' === $name ? (object) array() : false; }
function boi_seed_seo_title() { return ''; }
function boi_fit_title( $t, $b ) { return mb_substr( $t, 0, $b ); }
function boi_title_max_length() { return 59; }
function has_action( $hook, $fn ) { return isset( $GLOBALS['actions'][ $hook ][ $fn ] ); }
function remove_action( $hook, $fn ) { unset( $GLOBALS['actions'][ $hook ][ $fn ] ); return true; }
function sanitize_title( $s ) { return strtolower( str_replace( ' ', '-', $s ) ); }
function boi_seed_data( $k ) { return json_decode( (string) file_get_contents( BOI_DIR . '/inc/data/seed.json' ), true )[ $k ]; }
class WP_Post { public $ID = 1; public $post_name = 'sawm'; public $post_type = 'page'; public $post_parent = 0; }

foreach ( array(
	'inc/seo.php'       => array( 'boi_fit_description', 'boi_standing_description', 'boi_content_description', 'boi_glossary_description', 'boi_glossary_title_collides', 'boi_glossary_title_tag', 'boi_title_parts' ),
	'inc/rank-math.php' => array( 'boi_rank_math_description', 'boi_rank_math_owner_description', 'boi_rank_math_single_title' ),
) as $file => $fns ) {
	$src = (string) file_get_contents( BOI_DIR . '/' . $file );
	foreach ( $fns as $fn ) {
		if ( ! preg_match( '/^function ' . $fn . '\(.*?^}$/ms', $src, $m ) ) {
			fwrite( STDERR, "Cannot find $fn\n" );
			exit( 1 );
		}
		eval( $m[0] ); // phpcs:ignore
	}
}

$fail = 0;
function check( $name, $got, $want ) {
	global $fail;
	if ( $got !== $want ) {
		$fail++;
		echo "FAIL $name: got " . var_export( $got, true ) . ', want ' . var_export( $want, true ) . "\n";
	} else {
		echo "ok   $name\n";
	}
}

// Length.
$long = str_repeat( 'word ', 60 );
$fit  = boi_fit_description( $long );
check( 'long description within 160', mb_strlen( $fit ) <= 160, true );
check( 'long description cut at a word', (bool) preg_match( '/word…$/u', $fit ), true );
check( 'short description untouched', boi_fit_description( "  A  short\n line. " ), 'A short line.' );

// Glossary descriptions.
$GLOBALS['ctx'] = array( 'post' => new WP_Post(), 'term' => array( 'title' => 'Sawm', 'def' => 'Fasting from dawn to sunset in Ramadan, one of the five pillars' ) );
check( 'definition led by the term', boi_glossary_description(), 'Sawm in Islam: fasting from dawn to sunset in Ramadan, one of the five pillars.' );
$GLOBALS['ctx']['term']['def'] = 'Mecca, the city of the Kaaba';
check( 'short definition keeps a capital name', boi_glossary_description(), 'Sawm in Islam: Mecca, the city of the Kaaba. From the Best of Islam glossary.' );
$GLOBALS['ctx']['term']['meta_desc'] = 'Typed for this entry.';
check( 'entry description kept', boi_glossary_description(), 'Typed for this entry.' );
unset( $GLOBALS['ctx']['term']['meta_desc'] );
$full = 'A definition long enough to stand on its own in a results page without any further line added to it.';
$GLOBALS['ctx']['term']['def'] = $full;
check( 'full definition led by the term', boi_glossary_description(), 'Sawm in Islam: a definition long enough to stand on its own in a results page without any further line added to it.' );
$GLOBALS['ctx']['term']['def'] = str_repeat( 'Long definition words ', 7 );
check( 'too long to lead stands alone', boi_glossary_description(), rtrim( trim( str_repeat( 'Long definition words ', 7 ) ), '.' ) . '.' );
$index            = new WP_Post();
$index->post_name = 'glossary';
$GLOBALS['ctx']['post'] = $index;
check( 'index keeps its excerpt', boi_glossary_description(), '' );

// The standing pages have whole descriptions of their own.
foreach ( array( 'about', 'contact', 'frequently-asked-questions', 'privacy', 'sources-and-standards', 'memes' ) as $slug ) {
	$page            = new WP_Post();
	$page->post_name = $slug;
	$text            = boi_standing_description( $page );
	check( "$slug has a description of a sentence or more", (bool) preg_match( '/^\p{Lu}.{60,159}\.$/u', $text ) && mb_strlen( $text ) <= 160, true );
	$page->post_parent = 9;
	check( "$slug under another page does not take it", boi_standing_description( $page ), '' );
}

// A page with none gives its first whole sentences.
check( 'whole sentences', boi_content_description( '<nav><p>Skip this.</p></nav><p>One short sentence. ' . str_repeat( 'Word ', 40 ) . 'end.</p>' ), 'One short sentence.' );
check( 'two that fit', boi_content_description( '<p>First one.</p><p>Second &amp; last.</p>' ), 'First one. Second & last.' );

// Rank Math deference.
$GLOBALS['ctx'] = array( 'singular' => true, 'rm_desc' => 'Typed by the owner.', 'ours' => 'Theme text.' );
check( 'owner description kept', boi_rank_math_description( 'Typed by the owner.' ), 'Typed by the owner.' );
$GLOBALS['ctx'] = array( 'singular' => true, 'ours' => 'Theme text.' );
check( 'template output gives way', boi_rank_math_description( 'Excerpt from the template' ), 'Theme text.' );
check( 'empty field filled', boi_rank_math_description( '' ), 'Theme text.' );
$GLOBALS['ctx'] = array( 'singular' => true );
check( 'nothing to offer keeps Rank Math', boi_rank_math_description( 'Excerpt' ), 'Excerpt' );

// Glossary title against a section of the same name.
$GLOBALS['ctx'] = array( 'glossary' => true, 'post' => new WP_Post(), 'term' => array( 'title' => 'Islamophobia' ) );
$parts          = boi_title_parts( array( 'title' => 'Islamophobia' ) );
check( 'entry title as searched', $parts['title'], 'Islamophobia: meaning in Islam' );
$parts = boi_title_parts( array( 'title' => 'Sawm' ) );
check( 'unique entry title', $parts['title'], 'Sawm: meaning in Islam' );
$parts = boi_title_parts( array( 'title' => 'Islamophobia and the long name of a section' ) );
check( 'long colliding name stands alone', $parts['title'], 'Islamophobia and the long name of a section' );
$GLOBALS['ctx']['term']['title_tag'] = 'Islamophobia: what the word means';
$parts = boi_title_parts( array( 'title' => 'Islamophobia' ) );
check( 'entry title tag kept', $parts['title'], 'Islamophobia: what the word means' );
unset( $GLOBALS['ctx']['term']['title_tag'] );
$parts = boi_title_parts( array( 'title' => 'Islamophobia', 'boi_custom' => true ) );
check( 'owner title kept', $parts['title'], 'Islamophobia' );

// One title tag.
$GLOBALS['actions'] = array(
	'wp_head'        => array( '_block_template_render_title_tag' => 1 ),
	'rank_math/head' => array( '_wp_render_title_tag' => 1 ),
);
boi_rank_math_single_title();
check( 'block title dropped under Rank Math', has_action( 'wp_head', '_block_template_render_title_tag' ), false );
$GLOBALS['actions'] = array( 'wp_head' => array( '_block_template_render_title_tag' => 1 ) );
boi_rank_math_single_title();
check( 'block title kept without Rank Math title', has_action( 'wp_head', '_block_template_render_title_tag' ), true );

echo $fail ? "$fail failed\n" : "all passed\n";
exit( $fail ? 1 : 0 );

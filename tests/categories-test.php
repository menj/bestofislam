<?php
/**
 * The primary category comes first, and so does its section.
 *
 * Run: php tests/categories-test.php
 *
 * @package BestOfIslam
 */

if ( 'cli' !== PHP_SAPI ) {
	exit;
}

define( 'ABSPATH', __DIR__ . '/' );

class WP_Term {
	public $term_id;
	public $slug;
	public function __construct( $id, $slug ) { $this->term_id = $id; $this->slug = $slug; }
}

$seed = json_decode( file_get_contents( dirname( __DIR__ ) . '/inc/data/seed.json' ), true );
$meta = array();
$held = array();
$name = '';

function add_filter() {}
function boi_seed_categories() { return $GLOBALS['seed']['categories']; }
function boi_seed_listicles() { return $GLOBALS['seed']['listicles']; }
function boi_category_for_topic( $topic ) { return 'science' === $topic ? 'science' : ''; }
function wp_list_pluck( $list, $key ) { return array_map( static function ( $item ) use ( $key ) { return $item->$key; }, $list ); }
function get_post_meta( $id, $key, $single ) { return $GLOBALS['meta'][ $key ] ?? ''; }
function update_post_meta( $id, $key, $value ) { $GLOBALS['meta'][ $key ] = $value; }
function get_post_field( $field, $id ) { return $GLOBALS['name']; }
function get_the_terms( $post, $tax ) { return boi_primary_term_first( $GLOBALS['held'][ $tax ], 1, $tax ); }

require dirname( __DIR__ ) . '/inc/categories.php';

$fails = 0;
function check( $ok, $what ) {
	if ( ! $ok ) {
		++$GLOBALS['fails'];
		echo "FAIL $what\n";
	}
}
function slugs( $terms ) { return implode( ',', wp_list_pluck( $terms, 'slug' ) ); }

// Every article: one primary category, whose section is the article's own.
foreach ( $seed['listicles'] as $item ) {
	$cats     = boi_listicle_categories( $item );
	$sections = boi_listicle_sections( $item );
	check( $cats && $cats[0] === $item['category'], $item['slug'] . ' has its primary category first' );
	check( $sections && $sections[0] === $item['topic'] && boi_section_of_category( $cats[0] ) === $item['topic'], $item['slug'] . ' has its primary section first' );
}

// WordPress gives terms by name; the seed's primary category moves to the front.
$name = 'jihad-meaning-quran-hadith-jurists';
$held = array(
	'category'       => array( new WP_Term( 1, 'islamophobia' ), new WP_Term( 2, 'law-ethics' ) ),
	'listicle-topic' => array( new WP_Term( 11, 'islamophobia' ), new WP_Term( 12, 'belief-and-practices' ) ),
);
check( 'law-ethics,islamophobia' === slugs( get_the_terms( 1, 'category' ) ), 'the seed names the primary category' );
check( 'belief-and-practices,islamophobia' === slugs( get_the_terms( 1, 'listicle-topic' ) ), 'its section comes first' );
check( boi_is_primary_section( 1, array( 12 ) ) && ! boi_is_primary_section( 1, array( 11 ) ), 'one section is primary' );

// A choice made in the editor wins, and one the article has left is passed over.
$meta[ BOI_PRIMARY_CATEGORY_META ] = 1;
check( 'islamophobia,law-ethics' === slugs( get_the_terms( 1, 'category' ) ), 'the editor\'s choice wins' );
check( 'islamophobia,belief-and-practices' === slugs( get_the_terms( 1, 'listicle-topic' ) ), 'the section follows the editor\'s choice' );
$meta[ BOI_PRIMARY_CATEGORY_META ] = 99;
check( 'law-ethics,islamophobia' === slugs( get_the_terms( 1, 'category' ) ), 'a category the article has left is passed over' );

// Recording: the first time always, later only where the owner changed nothing.
$meta = array( BOI_PRIMARY_CATEGORY_META => 1 );
boi_record_primary_category( 1, 2, array( 1, 2 ) );
check( 2 === $meta[ BOI_PRIMARY_CATEGORY_META ], 'the first record replaces the old single category' );
$meta[ BOI_PRIMARY_CATEGORY_META ] = 1;
boi_record_primary_category( 1, 2, array( 1, 2 ) );
check( 1 === $meta[ BOI_PRIMARY_CATEGORY_META ], 'the owner\'s later choice stays' );

// An article the theme did not seed keeps the order WordPress gives.
$name = 'an-article-of-the-owner';
$meta = array();
check( 'islamophobia,law-ethics' === slugs( get_the_terms( 1, 'category' ) ), 'an unknown article is left alone' );

check( array( 'a' ) === boi_primary_section_link( array( 'a', 'b' ) ), 'one section stands over a title' );

echo $fails ? "$fails failed\n" : 'OK: primary categories, ' . count( $seed['listicles'] ) . " articles\n";
exit( $fails ? 1 : 0 );

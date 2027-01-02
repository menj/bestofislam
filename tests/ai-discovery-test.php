<?php
/**
 * The data given to the AI Discovery Files plugin: pages, questions and the
 * description are the site's own, business fields are gone, the licence is that
 * of the FAQ page, and the training and crawler settings are untouched.
 *
 * Run: php tests/ai-discovery-test.php
 *
 * @package BestOfIslam
 */

if ( 'cli' !== PHP_SAPI ) {
	exit;
}

define( 'ABSPATH', __DIR__ . '/' );
define( 'BOI_DIR', dirname( __DIR__ ) );
define( 'BOI_VERSION', '9.9.9' );

$options = array();

function add_filter() {}
function add_action() {}
function __( $s ) { return $s; }
function get_option( $n ) { return $GLOBALS['options'][ $n ] ?? false; }
function update_option( $n, $v ) { $GLOBALS['options'][ $n ] = $v; return true; }
function get_bloginfo() { return 'Objections to Islam, answered'; }
function home_url( $p = '' ) { return 'https://example.test' . $p; }
function user_trailingslashit( $u ) { return rtrim( $u, '/' ) . '/'; }
function wp_strip_all_tags( $s ) { return strip_tags( (string) $s ); }
function is_wp_error() { return false; }
function get_the_title( $p ) { return ucfirst( $p->post_name ); }
function get_permalink( $p ) { return home_url( '/' . $p->post_name . '/' ); }
function get_page_by_path( $slug ) { return 'contact' === $slug ? null : new WP_Post( $slug ); }
function get_term_by( $f, $slug ) { return (object) array( 'slug' => $slug, 'name' => 'belief-and-practices' === $slug ? 'Belief &amp; Practices' : $slug, 'description' => 'About ' . $slug . '.' ); }
function get_term_link( $t ) { return home_url( '/topic/' . $t->slug . '/' ); }
class WP_Post { public $post_status = 'publish'; public $post_name; public function __construct( $n ) { $this->post_name = $n; } }

$seed = json_decode( (string) file_get_contents( BOI_DIR . '/inc/data/seed.json' ), true );
$faq  = json_decode( (string) file_get_contents( BOI_DIR . '/inc/data/questions.json' ), true );
function boi_seed_topics() { return $GLOBALS['seed']['topics']; }
function boi_questions() { return $GLOBALS['faq']; }
function boi_question_post( $item ) { return 'uthman-copies' === $item['slug'] ? null : new WP_Post( $item['slug'] ); }

function boi_rank_math_writes_sitemap() { return $GLOBALS['rm']; }
class AIDF_Plugin { public static $files = array( 'llms-txt' ); public static function get_settings() { return array( 'active_files' => self::$files ); } }
class AIDF_File_Cache { public static $n = 0; public static function on_option_change() { ++self::$n; } }

require BOI_DIR . '/inc/ai-discovery.php';

$fail = 0;
function check( $label, $ok ) {
	if ( ! $ok ) {
		echo "FAIL: $label\n";
		++$GLOBALS['fail'];
	}
}

$in  = array(
	'identity'    => array( 'name' => 'Best of Islam', 'tagline' => 'Objections to Islam, answered', 'business_type' => 'Sole Trader', 'employees' => 'Solo', 'services' => array( array( 'name' => 'X' ) ), 'contact_url' => 'https://example.test/contact', 'terms_url' => 'https://elsewhere.test/terms', 'email' => 'a@example.test' ),
	'content'     => array( 'brand_alternates' => array( 'BOI' ), 'faqs' => array( array( 'q' => 'Mine?', 'a' => 'Yes.' ) ) ),
	'permissions' => array( 'ai_usage' => 'allow', 'ai_training' => 'allow', 'crawler_policy' => 'allow_all', 'content_licence' => 'cc_by' ),
	'pages'       => array(),
	'settings'    => array( 'x' => 1 ),
);
$out = boi_ai_template_data( $in );

check( 'the description', boi_ai_description() === $out['identity']['tagline'] );
check( 'business fields', '' === $out['identity']['business_type'] && '' === $out['identity']['employees'] && array() === $out['identity']['services'] );
check( 'contact details kept', 'a@example.test' === $out['identity']['email'] && 'https://example.test/contact/' === $out['identity']['contact_url'] );
check( 'an outside address left alone', 'https://elsewhere.test/terms' === $out['identity']['terms_url'] );
check( 'the licence of the FAQ page', 'all_rights_reserved' === $out['permissions']['content_licence'] && 'allow_with_attribution' === $out['permissions']['ai_usage'] );
check( 'training, crawlers and settings untouched', 'allow' === $out['permissions']['ai_training'] && 'allow_all' === $out['permissions']['crawler_policy'] && $in['settings'] === $out['settings'] );
$strict                            = $in;
$strict['permissions']['ai_usage'] = 'prohibit';
check( 'a stricter choice stays', 'prohibit' === boi_ai_template_data( $strict )['permissions']['ai_usage'] );

$terms = boi_ai_licence_terms( "Licence: All Rights Reserved\n", 'ai-txt' );
$said  = 'Quotation with credit and a link is welcome. Republishing a whole article needs our agreement first; use the contact page.';
check( 'ai.txt says what the FAQ page says', false !== strpos( $terms, $said ) && false !== strpos( (string) json_encode( $seed['pages']['faq'], JSON_UNESCAPED_UNICODE ), $said ) );

$mine            = $in;
$mine['identity']['tagline'] = 'My own words.';
check( 'an owner\'s description kept', 'My own words.' === boi_ai_template_data( $mine )['identity']['tagline'] );

$expect = array();
foreach ( $faq as $group ) {
	foreach ( $group['items'] as $item ) {
		if ( 'uthman-copies' !== $item['slug'] ) {
			$expect[] = array( $item['q'], $item['a'] );
		}
	}
}
$got = array_map( function ( $f ) { return array( $f['q'], $f['a'] ); }, $out['content']['faqs'] );
check( 'the owner\'s question comes last', array( 'Mine?', 'Yes.' ) === array_pop( $got ) );
check( 'every published question, word for word', $expect === $got );

$urls = array_column( $out['pages'], 'url' );
check( 'home first', 'https://example.test/' === $urls[0] );
check( 'a missing page left out', ! in_array( 'https://example.test/contact/', $urls, true ) );
check( 'eight sections', 8 === count( preg_grep( '#/topic/#', $urls ) ) );
check( 'a section name is plain text', in_array( 'Belief & Practices', array_column( $out['pages'], 'title' ), true ) );

$text = "- [Belief & Practices](https://example.test/topic/belief-and-practices/)\n";
check( 'page notes in llms.txt', false !== strpos( boi_ai_page_notes( $text, 'llms-txt' ), '/): About belief-and-practices.' ) );
check( 'no notes elsewhere', $text === boi_ai_page_notes( $text, 'brand-txt' ) );

check( 'the plugin serves llms.txt', true === boi_ai_plugin_serves_llms() );
AIDF_Plugin::$files = array( 'ai-txt' );
check( 'the theme serves it when the plugin does not', false === boi_ai_plugin_serves_llms() );

$rm = true;
check( 'Rank Math\'s sitemap named', 'https://example.test/sitemap_index.xml' === boi_ai_sitemap_url( 'https://example.test/wp-sitemap.xml' ) );
$rm = false;
check( 'core\'s sitemap named', 'https://example.test/wp-sitemap.xml' === boi_ai_sitemap_url( 'https://example.test/wp-sitemap.xml' ) );

boi_ai_on_release();
boi_ai_on_release();
check( 'one rewrite per release', 1 === AIDF_File_Cache::$n );

echo $fail ? "$fail failed\n" : "OK: AI discovery data\n";
exit( $fail ? 1 : 0 );

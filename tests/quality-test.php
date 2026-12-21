<?php
/** Run with php tests/quality-test.php. */
if ( 'cli' !== PHP_SAPI ) {
	exit;
}
define( 'ABSPATH', __DIR__ . '/' );
define( 'BOI_DIR', dirname( __DIR__ ) );
define( 'OBJECT', 'OBJECT' );
class WP_Post {
	public $post_status = 'publish';
	public $post_content = 'original';
	public $post_excerpt = '';
	public function __construct( public $ID, public $post_title ) {}
}
function add_action() {}
function add_filter() {}
function apply_filters( $hook, $value ) { return $value; }
function get_option( $key, $default = false ) { return $GLOBALS['options'][ $key ] ?? $default; }
function update_option( $key, $value ) { $GLOBALS['options'][ $key ] = $value; }
function boi_read_data( $name ) { return json_decode( file_get_contents( BOI_DIR . "/inc/data/$name.json" ), true ); }
function boi_seed_data( $part ) { return boi_read_data( 'seed' )[ $part ]; }
function boi_content_fingerprint( $content ) { return md5( $content ); }
function boi_is_unlisted( $post ) { return false; }
function get_page_by_path( $path ) { return $GLOBALS['pages'][ $path ] ?? null; }
function boi_update_post( $fields ) {
	foreach ( $GLOBALS['pages'] as $post ) {
		if ( $fields['ID'] === $post->ID ) {
			$post->post_status = $fields['post_status'];
			return $post->ID;
		}
	}
	return 0;
}
function is_wp_error() { return false; }
function current_user_can() { return true; }
function wp_json_encode( $value ) { return json_encode( $value ); }
function boi_rank_math_active() { return true; }
function home_url( $path ) { return 'https://example.org' . $path; }
function get_permalink( $page ) { return home_url( '/frequently-asked-questions/' ); }
class TestRedirection {
	public static function from( $data ) { return new self(); }
	public function save() { return $GLOBALS['save_ok']; }
}
class_alias( TestRedirection::class, 'RankMath\\Redirections\\Redirection' );
require BOI_DIR . '/inc/glossary.php';
require BOI_DIR . '/inc/questions.php';
require BOI_DIR . '/inc/glossary-links.php';
require BOI_DIR . '/inc/rank-math-redirects.php';
function check( $ok, $message ) {
	if ( ! $ok ) {
		throw new RuntimeException( $message );
	}
}
$pages = array();
check( home_url( '/#objections' ) === boi_questions_url(), 'Missing FAQ should use the front page' );
$pages['frequently-asked-questions'] = new WP_Post( 1, 'Frequently asked questions' );
check( home_url( '/frequently-asked-questions/#objections' ) === boi_questions_url(), 'FAQ landing link' );
check( home_url( '/frequently-asked-questions/#q-example' ) === boi_questions_url( 'q-example' ), 'Question fragment' );
check( in_array( 'trust', boi_gl_stoplist(), true ), 'Trust is an ambiguous alias' );
$old = $pages['glossary/amanah'] = new WP_Post( 2, 'Amanah' );
$new = $pages['glossary/amana'] = new WP_Post( 3, 'Amana' );
$options['boi_glossary_hashes'] = array( 'amanah' => boi_glossary_fingerprint( $old ), 'amana' => boi_glossary_fingerprint( $new ) );
check( ! boi_glossary_merge_rules(), 'Wait for the sync' );
$options['boi_glossary_progress'] = array( 'version' => BOI_GLOSSARY_VERSION, 'complete' => 1 );
$new->post_status = 'draft';
check( ! boi_glossary_merge_rules(), 'No redirect to a draft' );
$new->post_status = 'publish';
$old->post_content = 'edited';
check( ! boi_glossary_merge_rules(), 'Do not retire local edits' );
$old->post_content = 'original';
check( 1 === count( boi_glossary_merge_rules() ), 'Only the ready pair' );
$save_ok = false;
boi_rank_math_push_redirects();
check( 'publish' === $old->post_status, 'Failed redirect save must leave the source published' );
$save_ok = true;
boi_rank_math_push_redirects();
check( 'draft' === $old->post_status && 'publish' === $new->post_status, 'Keep a recoverable original' );
check( 0 === boi_rank_math_push_redirects(), 'Do not repeat a successful update' );
echo "OK: FAQ links and reversible glossary merges\n";

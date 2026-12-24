<?php
/**
 * Address length and redirects.
 *
 * Every slug holds at most 60 characters, cut at a hyphen with the small
 * words dropped first; a stored slug that is not being changed is kept; a
 * collision suffix stays inside the limit. The theme sends no redirect: the
 * moved addresses go to Rank Math as rules, once per change of the list.
 *
 * Run: php tests/slugs-test.php
 *
 * @package BestOfIslam
 */

if ( 'cli' !== PHP_SAPI ) {
	exit;
}

define( 'ABSPATH', __DIR__ . '/' );
define( 'BOI_DIR', dirname( __DIR__ ) );
define( 'RANK_MATH_VERSION', '1.0' );

$GLOBALS['t_hooks']   = array();
$GLOBALS['t_options'] = array();
$GLOBALS['t_taken']   = array();
$GLOBALS['t_stored']  = array();
$GLOBALS['t_saved']   = array();

function add_action( $h, $f ) { $GLOBALS['t_hooks'][] = array( $h, $f ); }
function add_filter( $h, $f ) { $GLOBALS['t_hooks'][] = array( $h, $f ); }
function apply_filters( $hook, $value ) { return $value; }
function get_post_type_object( $t ) { return 'post' === $t ? (object) array( 'name' => 'post' ) : null; }
function is_post_type_viewable( $t ) { return true; }
function get_post_field( $f, $id ) { return isset( $GLOBALS['t_stored'][ $id ] ) ? $GLOBALS['t_stored'][ $id ] : ''; }
function wp_unique_post_slug( $slug, $id, $status, $type, $parent ) {
	$out = $slug;
	$n   = 2;
	while ( in_array( $out, $GLOBALS['t_taken'], true ) ) {
		$out = $slug . '-' . $n++;
	}
	return boi_slug_limit_post( $out, $id, $status, $type, $parent, $slug );
}
function wp_unique_term_slug( $slug, $term ) { return $slug; }
function get_term_field( $f, $id ) { return ''; }
function is_wp_error( $x ) { return false; }
function get_option( $k, $d = false ) { return array_key_exists( $k, $GLOBALS['t_options'] ) ? $GLOBALS['t_options'][ $k ] : $d; }
function update_option( $k, $v ) { $GLOBALS['t_options'][ $k ] = $v; return true; }
function current_user_can() { return true; }
function wp_json_encode( $v ) { return json_encode( $v ); }
function boi_rank_math_active() { return defined( 'RANK_MATH_VERSION' ); }
function boi_renamed_paths() { return array( 'quran-4-34' => 'does-the-quran-allow-wife-beating', 'glossary/abd-2' => 'glossary/abd' ); }
function boi_supersedes() { return array( 'old-piece' => 'new-piece' ); }
function boi_sync_disabled() { return false; }

eval( 'namespace RankMath\Redirections; class Redirection { private $d; public static function from( $d ) { $o = new self(); $o->d = $d; return $o; } public function save() { if ( ! empty( $GLOBALS["t_fail_save"] ) ) { return false; } $GLOBALS["t_saved"][] = $this->d; return count( $GLOBALS["t_saved"] ); } }' ); // phpcs:ignore

require BOI_DIR . '/inc/slugs.php';
require BOI_DIR . '/inc/rank-math-redirects.php';

$fail = 0;
function check( $ok, $msg ) {
	global $fail;
	if ( ! $ok ) {
		echo "FAIL: $msg\n";
		++$fail;
	}
}

// Fitting.
$short = 'paradise-in-islam-and-christianity';
check( $short === boi_slug_fit( $short ), 'a short slug is untouched' );
$long = 'what-the-early-church-fathers-said-about-the-trinity-and-the-divinity-of-jesus-in-the-second-century';
$fit  = boi_slug_fit( $long );
check( strlen( $fit ) <= 60, 'fitted slug within 60 (' . strlen( $fit ) . ')' );
check( 'what-early-church-fathers-said-about-trinity-divinity-jesus' === $fit, 'small words dropped first, whole words kept: ' . $fit );
check( '-' !== substr( $fit, -1 ) && '-' !== $fit[0], 'no stray hyphen' );
check( 60 === strlen( boi_slug_fit( str_repeat( 'x', 80 ) ) ), 'one long word is cut to 60' );
check( false === strpos( boi_slug_fit( str_repeat( 'a', 58 ) . '%d8%a7' ), '%d' ), 'no half %-escape left' );

// The post filter.
$got = wp_unique_post_slug( $long, 0, 'publish', 'post', 0 );
check( strlen( $got ) <= 60 && $got === $fit, 'new post slug held to 60' );
$GLOBALS['t_taken'] = array( $fit );
$got = wp_unique_post_slug( $long, 0, 'publish', 'post', 0 );
check( strlen( $got ) <= 60 && $got !== $fit, 'collision suffix stays inside 60: ' . $got );
$GLOBALS['t_taken']     = array();
$GLOBALS['t_stored'][7] = $long;
check( $long === wp_unique_post_slug( $long, 7, 'publish', 'post', 0 ), 'a stored slug that is not changing is kept' );

// Term slugs: the same limit through the term filter.
$tlong = 'the-history-of-the-early-muslim-community-in-the-city-of-medina-and-its-neighbours';
$tgot  = boi_slug_limit_term( $tlong, (object) array( 'term_id' => 0 ), $tlong );
check( strlen( $tgot ) <= 60 && 0 === strpos( $tgot, 'the-history-early-muslim' ), 'new term slug held to 60: ' . $tgot );

// Redirects: none from the theme, rules to Rank Math.
foreach ( array( 'inc/slugs.php', 'inc/rank-math-redirects.php', 'inc/renamed-slugs.php', 'inc/search-permalinks.php', 'inc/content-sync.php' ) as $f ) {
	$src = (string) file_get_contents( BOI_DIR . '/' . $f );
	check( ! preg_match( '/wp_(safe_)?redirect\([^;]*30[12]/', $src ), "$f sends no 301 or 302" );
}
foreach ( $GLOBALS['t_hooks'] as $h ) {
	check( 'template_redirect' !== $h[0], 'nothing hooked on template_redirect: ' . $h[1] );
}

check( boi_rank_math_redirections_active(), 'Rank Math redirections seen' );
$rules = boi_theme_redirect_rules();
check( 4 === count( $rules ), 'renamed, dated and superseded rules: ' . count( $rules ) );
check( 'quran-4-34' === $rules[0]['from'] && '/does-the-quran-allow-wife-beating/' === $rules[0]['to'], 'renamed article rule' );
check( 'regex' === $rules[2]['comparison'] && false !== @preg_match( '@' . $rules[2]['from'] . '@', '' ), 'dated rule is a valid regex' );
// Rank Math matches against '@' . stripslashes( $pattern ) . '@'.
$dated = '@' . stripslashes( $rules[2]['from'] ) . '@';
check( '/my-slug/' === preg_replace( $dated, $rules[2]['to'], '2019/05/01/my-slug' ), 'dated rule maps to the slug once Rank Math strips its backslashes' );
check( 0 === preg_match( $dated, 'glossary/my-slug' ) && 0 === preg_match( $dated, '2019/05/01' ), 'dated rule leaves other addresses alone' );
$GLOBALS['t_fail_save'] = true;
check( 0 === boi_rank_math_push_redirects() && false === get_option( BOI_RM_REDIRECTS_OPTION ), 'a failed save leaves the list unrecorded' );
$GLOBALS['t_fail_save'] = false;
check( 4 === boi_rank_math_push_redirects(), 'all rules handed to Rank Math' );
check( 301 === $GLOBALS['t_saved'][0]['header_code'] && 'exact' === $GLOBALS['t_saved'][0]['sources'][0]['comparison'], 'rules are exact 301s' );
check( 0 === boi_rank_math_push_redirects(), 'unchanged list is not handed over again' );

echo $fail ? "$fail failure(s)\n" : "slugs: all checks passed\n";
exit( $fail ? 1 : 0 );

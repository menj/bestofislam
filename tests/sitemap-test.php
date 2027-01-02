<?php
/**
 * Rank Math sitemap corrections: the stable order, the index dates and the
 * single clearing at the end of a request.
 *
 * Run: php tests/sitemap-test.php
 *
 * @package BestOfIslam
 */

namespace RankMath\Sitemap {
	class Cache {
		public static $cleared = array();
		public static function invalidate_storage( $type = null ) {
			self::$cleared[] = $type;
		}
	}
}

namespace {
	if ( 'cli' !== PHP_SAPI ) {
		exit;
	}

	define( 'ABSPATH', __DIR__ . '/' );
	define( 'BOI_VERSION', '9.9.9' );
	define( 'MINUTE_IN_SECONDS', 60 );

	$hooks   = array();
	$options = array();
	$events  = array();

	function add_filter( $hook, $fn, $priority = 10, $args = 1 ) { $GLOBALS['hooks'][ $hook ][ is_string( $fn ) ? $fn : 'closure' ] = $fn; }
	function add_action( $hook, $fn, $priority = 10, $args = 1 ) { add_filter( $hook, $fn, $priority, $args ); }
	function remove_filter( $hook, $fn, $priority = 10 ) { unset( $GLOBALS['hooks'][ $hook ][ $fn ] ); }
	function run( $hook, $value ) { foreach ( $GLOBALS['hooks'][ $hook ] ?? array() as $fn ) { $value = $fn( $value ); } return $value; }
	function is_post_type_viewable( $type ) { return in_array( $type, array( 'post', 'page' ), true ); }
	function is_taxonomy_viewable( $tax ) { return 'category' === $tax; }
	function get_option( $name, $default = false ) { return $GLOBALS['options'][ $name ] ?? $default; }
	function update_option( $name, $value ) { $GLOBALS['options'][ $name ] = $value; return true; }
	function wp_next_scheduled( $hook ) { return isset( $GLOBALS['events'][ $hook ] ); }
	function wp_schedule_single_event( $time, $hook ) { $GLOBALS['events'][ $hook ] = $time; }
	class WP_Post { public $post_type = 'page'; public $post_status = 'publish'; }

	require dirname( __DIR__ ) . '/inc/rank-math-sitemap.php';

	$fail = 0;
	function check( $label, $got, $want ) {
		if ( $got !== $want ) {
			echo "FAIL: $label gave " . var_export( $got, true ) . ', expected ' . var_export( $want, true ) . "\n";
			++$GLOBALS['fail'];
		}
	}

	// The order changes for Rank Math's query and for no other.
	$sql = 'SELECT DISTINCT p.ID FROM wp_posts as p WHERE 1=1 ORDER BY p.post_modified DESC LIMIT 200 OFFSET 400';
	check( 'an unarmed query', run( 'query', $sql ), $sql );
	check( 'the WHERE clause', run( 'rank_math/sitemap/get_posts/where', ' AND 1=1' ), ' AND 1=1' );
	check( 'the armed query', run( 'query', $sql ), str_replace( 'post_modified DESC', 'post_modified DESC, p.ID DESC', $sql ) );
	check( 'the query after it', run( 'query', $sql ), $sql );

	// Each page takes its own newest date.
	check( 'page dates', boi_sitemap_page_dates( array( '2026-12-31', '2026-12-30', '2026-12-29', '2027-01-01', '2026-12-01' ), 2 ), array( '2026-12-31', '2027-01-01', '2026-12-01' ) );
	check( 'no pages', boi_sitemap_page_dates( array(), 200 ), array() );

	// Many changes, one clearing, and one later for a build already under way.
	$post = new WP_Post();
	for ( $i = 0; $i < 300; $i++ ) {
		boi_sitemap_on_status( 'publish', 'publish', $post );
	}
	boi_sitemap_on_shutdown();
	boi_sitemap_on_shutdown();
	check( 'clearings after a bulk save', \RankMath\Sitemap\Cache::$cleared, array( null ) );
	check( 'the later clearing', isset( $events['boi_sitemap_settle'] ), true );

	// What does and does not count as a change.
	$type            = new WP_Post();
	$type->post_type = 'wp_navigation';
	$cases           = array(
		array( 'draft to draft', 'boi_sitemap_on_status', array( 'draft', 'draft', $post ), false ),
		array( 'draft to published', 'boi_sitemap_on_status', array( 'publish', 'draft', $post ), true ),
		array( 'published to trash', 'boi_sitemap_on_status', array( 'trash', 'publish', $post ), true ),
		array( 'scheduled to published', 'boi_sitemap_on_status', array( 'publish', 'future', $post ), true ),
		array( 'a menu saved', 'boi_sitemap_on_status', array( 'publish', 'publish', $type ), false ),
		array( 'a deletion', 'boi_sitemap_on_delete', array( 1, $post ), true ),
		array( 'the robots field', 'boi_sitemap_on_meta', array( 1, 1, 'rank_math_robots' ), true ),
		array( 'the edit lock', 'boi_sitemap_on_meta', array( 1, 1, '_edit_lock' ), false ),
		array( 'a category', 'boi_sitemap_on_term', array( 1, 1, 'category' ), true ),
		array( 'a hidden taxonomy', 'boi_sitemap_on_term', array( 1, 1, 'nav_menu' ), false ),
	);
	foreach ( $cases as $case ) {
		$case[1]( ...$case[2] );
		check( $case[0], boi_sitemap_stale(), $case[3] );
	}

	// One clearing per release.
	boi_sitemap_on_release();
	check( 'a new release', boi_sitemap_stale(), true );
	boi_sitemap_on_release();
	check( 'the same release again', boi_sitemap_stale(), false );

	// Rank Math hands the exclusion filters a plain row, so neither may ask for a WP_Post.
	foreach ( array( 'rank-math.php', 'content-sync.php' ) as $file ) {
		check( "$file asks for a WP_Post", preg_match( "/'post' === \\\$type && \\\$object instanceof WP_Post/", (string) file_get_contents( dirname( __DIR__ ) . '/inc/' . $file ) ), 0 );
	}

	echo $fail ? "$fail failed\n" : "OK: sitemap order, dates and clearing\n";
	exit( $fail ? 1 : 0 );
}

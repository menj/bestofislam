<?php
/**
 * Glossary links: ordinary English words must not link to an unrelated entry.
 *
 * Two checks on the real Glossary data and the seeded articles:
 *  1. The words that linked to the wrong entry on the live site (the verb
 *     "dates", "works", "burden", "John Leslie") are not in the link map.
 *  2. Every single-word English name left in the map that appears in
 *     lowercase eight or more times across the articles has been reviewed
 *     and sits in the list below. A new Glossary alias that behaves like an
 *     ordinary word fails here until someone adds it to the stoplist in
 *     inc/glossary-links.php or, after reading how it is used, to this list.
 *
 * Run: php tests/glossary-ambiguity-test.php
 *
 * @package BestOfIslam
 */

if ( 'cli' !== PHP_SAPI ) {
	exit;
}

define( 'ABSPATH', __DIR__ . '/' );
define( 'BOI_DIR', dirname( __DIR__ ) );
define( 'BOI_URI', 'https://bestofislam.org/wp-content/themes/bestofislam' );
define( 'HOUR_IN_SECONDS', 3600 );

function add_action() {}
function add_filter() {}
function apply_filters( $hook, $value ) { return $value; }
function esc_url( $u ) { return htmlspecialchars( (string) $u, ENT_QUOTES, 'UTF-8' ); }
function esc_attr( $s ) { return htmlspecialchars( (string) $s, ENT_QUOTES, 'UTF-8' ); }
function esc_html( $s ) { return htmlspecialchars( (string) $s, ENT_QUOTES, 'UTF-8' ); }

require BOI_DIR . '/inc/glossary-data.php';
require BOI_DIR . '/inc/glossary-links.php';

/** Names reviewed on 2026-12-24 and kept: each is a term of the subject, not an everyday word. */
$reviewed = array(
	'prayer', 'hadith', 'marriage', 'prophets', 'messenger', 'messengers', 'mosque', 'mosques', 'angels', 'jihad', 'jizya', 'sharia',
	'caliph', 'caliphate', 'jinn', 'circumcision', 'adultery', 'apostle', 'martyr', 'slaves', 'slavery', 'unbelievers', 'prostration',
	'fatwa', 'intercession', 'abrogation', 'terrorism', 'begotten', 'crucifixion', 'sunna', 'apostasy', 'rasul', 'qibla', 'adoption',
	'astronomy', 'salah', 'funeral', 'consensus', 'prophethood', 'bismillah', 'hypocrites', 'predestination', 'taqiyya', 'fate',
	'blasphemy', 'archaeology', 'makr', 'nabi', 'hudud', 'deception', 'idolatry', 'commandments', 'zakat', 'prisoners', 'muhaymin',
	'eclipse', 'fitna', 'idolaters', 'debates', 'unlettered', 'disbelievers', 'naskh', 'rahim', 'crescent', 'evolution', 'orphans',
	'mursal', 'armour', 'shirk', 'olive', 'arbitration', 'philosophy', 'dowry', 'beget', 'apologetics', 'akbar', 'fitra', 'dhikr',
	'bible', 'companions', 'hajj', 'imam', 'quran', 'sahih', 'tawhid',
	'dogs', 'forbidden', 'creed', 'sunnah', 'waiting', 'compulsion', 'virgin', 'night', 'free', 'no',
	'hijab', 'homosexuality', 'houris', 'hypocrisy',
	'kafir', // Reviewed on 2026-12-26: the article on the word itself.
	'curses', // Reviewed on 2026-12-26: the entry on cursing is the sense the articles use.
);

$stop = boi_gl_stoplist();
$map  = array(); // lowercase phrase => slug of the first entry that owns it.
foreach ( boi_glossary_terms() as $t ) {
	$names = array_merge( array( $t['title'] ), isset( $t['aliases'] ) ? (array) $t['aliases'] : array() );
	foreach ( $names as $name ) {
		$low = mb_strtolower( trim( (string) $name ) );
		if ( strlen( $low ) >= 4 && ! in_array( $low, $stop, true ) && ! isset( $map[ $low ] ) ) {
			$map[ $low ] = $t['slug'];
		}
	}
}

$fail = 0;

// boi_glossary_epithet_html() and boi_glossary_term_by_slug() from inc/glossary.php.
$src = (string) file_get_contents( BOI_DIR . '/inc/glossary.php' );
foreach ( array( 'boi_glossary_term_by_slug', 'boi_glossary_epithet_html' ) as $fn ) {
	if ( preg_match( '/^function ' . $fn . '\(.*?^}$/ms', $src, $m ) ) {
		eval( $m[0] ); // phpcs:ignore
	}
}

// 1. Words that linked wrongly on the live site.
$wrong = array( 'dates', 'works', 'burden', 'right', 'john', 'universe', 'analogy', 'earth', 'arguments', 'danger', 'palm', 'fall', 'home', 'fire', 'food', 'good', 'father', 'spirit', 'soul', 'truth', 'birth' );
foreach ( $wrong as $w ) {
	if ( isset( $map[ $w ] ) ) {
		echo "FAIL: \"$w\" would link to {$map[$w]}\n";
		++$fail;
	}
}

// 2. Single English words that still link and have not been reviewed.
$text = '';
foreach ( glob( BOI_DIR . '/content/*.json' ) as $file ) {
	$c     = (string) ( json_decode( (string) file_get_contents( $file ), true )['content'] ?? '' );
	$c     = preg_replace( '/<!--.*?-->/s', '', $c );
	$c     = preg_replace( '/<a\s[^>]*>.*?<\/a>/s', '', $c );
	$text .= ' ' . html_entity_decode( strip_tags( $c ), ENT_QUOTES, 'UTF-8' );
}
$new = array();
foreach ( $map as $phrase => $slug ) {
	if ( ! preg_match( '/^[a-z]{4,}$/', $phrase ) || in_array( $phrase, $reviewed, true ) ) {
		continue;
	}
	$n = preg_match_all( '/(?<![\p{L}\p{N}])' . preg_quote( $phrase, '/' ) . '(?![\p{L}\p{N}\'’])/u', $text );
	if ( $n >= 8 ) {
		$new[ $phrase ] = array( $n, $slug );
	}
}
foreach ( $new as $phrase => $info ) {
	echo "FAIL: \"$phrase\" ($info[0] lowercase uses) links to {$info[1]} and has not been reviewed\n";
	++$fail;
}

// 3. The sentences from the live site render without a wrong link.
$items = array();
$id    = 0;
foreach ( boi_glossary_terms() as $term ) {
	++$id;
	foreach ( array_merge( array( $term['title'] ), isset( $term['aliases'] ) ? (array) $term['aliases'] : array() ) as $name ) {
		$name = trim( (string) $name );
		$low  = mb_strtolower( $name );
		if ( strlen( $name ) < 4 || in_array( $low, $stop, true ) || isset( $seen_names[ $low ] ) ) {
			continue;
		}
		$seen_names[ $low ] = true;
		$items[]            = array(
			'phrase'  => $name,
			'url'     => 'https://bestofislam.org/glossary/' . $term['slug'] . '/',
			'id'      => $id,
			'always'  => in_array( $term['slug'], boi_gl_always(), true ),
			'name'    => boi_gl_is_name( $term['slug'] ),
			'epithet' => '',
		);
	}
}
usort( $items, function ( $a, $b ) {
	return strlen( $b['phrase'] ) - strlen( $a['phrase'] );
} );
$compiled = boi_gl_compiled( $items );
$cases    = array(
	'The test dates the animal skin to the seventh century.'      => array( '/glossary/dates/' ),
	'Their works and the burden they carry are weighed.'          => array( '/glossary/deeds/', '/glossary/adversity/' ),
	'John Leslie, Universes (London: Routledge, 1989).'           => array( '/glossary/yahya/', '/glossary/creation/' ),
	'It is a fair analogy, and the argument over the right home.' => array( '/glossary/qiyas/', '/glossary/haqq/', '/glossary/houses-and-homes/' ),
	'The danger of the future is not fire.'                       => array( '/glossary/self-defence/', '/glossary/divination-and-the-unseen/', '/glossary/fire/' ),
);
foreach ( $cases as $sentence => $banned ) {
	$out = boi_gl_apply( '<p>' . $sentence . '</p>', $compiled, 100 );
	foreach ( $banned as $path ) {
		if ( false !== strpos( $out, $path ) ) {
			echo "FAIL: \"$sentence\" links to $path\n";
			++$fail;
		}
	}
}
$kept = boi_gl_apply( '<p>The jizya and the hadith are explained.</p>', $compiled, 100 );
if ( false === strpos( $kept, '/glossary/jizya/' ) || false === strpos( $kept, '/glossary/hadith/' ) ) {
	echo "FAIL: a Glossary term stopped linking\n";
	++$fail;
}

echo $fail ? "$fail problem(s)\n" : "all passed\n";
exit( $fail ? 1 : 0 );

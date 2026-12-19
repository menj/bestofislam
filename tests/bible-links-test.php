<?php
/**
 * Bible links (.claude/VOICE.md section 7): the Bible site's domain may appear
 * only as a link destination, never as visible text in anything the theme
 * publishes or ships, and every link to it has a well-formed address. This
 * is the mandatory compliance check to run before finalising content.
 *
 * Run: php tests/bible-links-test.php
 *
 * @package BestOfIslam
 */

if ( 'cli' !== PHP_SAPI ) {
	exit;
}

$root   = dirname( __DIR__ );
$domain = 'thebible.exposed';
$fails  = 0;
$links  = 0;
$count  = 0;
$refs   = 0;

// The chapters and verses the Bible site has, built from its theme's source
// (menj/TBE) by bin/tbe-verse-map.py: per book, each chapter's last verse, or
// [last, missing...] where its text skips verses. The site anchors only the
// verses it has, so a link to any other is broken.
$tbe = json_decode( (string) file_get_contents( __DIR__ . '/tbe-verses.json' ), true );

// Book names as they are written in the text, mapped to the site's slugs.
$book_names = array();
foreach ( array_keys( $tbe ) as $slug ) {
	$book_names[ str_replace( '-', ' ', $slug ) ] = $slug;
}
$book_names += array(
	'psalm'             => 'psalms',
	'song of songs'     => 'song-of-solomon',
	'ecclesiasticus'    => 'sirach',
	'wisdom of solomon' => 'wisdom',
);
uksort(
	$book_names,
	function ( $a, $b ) {
		return strlen( $b ) - strlen( $a );
	}
);
$book_re = implode( '|', array_map( fn( $n ) => str_replace( ' ', '\\s', preg_quote( $n, '#' ) ), array_keys( $book_names ) ) );

// References left unlinked on purpose, by file and the reference as written.
// Each is outside the site or not a citation of a verse.
$unlinked_ok = array(
	'content/early-christians-yahweh-evil-gnosticism-marcion.json' => array( 'Isaiah 1:8–11' ), // the Ascension of Isaiah, a pseudepigraphon the site does not carry.
	'content/ezra-and-mary.json'                                   => array( 'Enoch 12:5' ), // 3 Enoch, not on the site.
	'content/jeremiah-new-covenant-hebrews-and-the-quran.json'     => array( 'Jeremiah 38:32' ), // the Septuagint's numbering; the Hebrew 31:32 beside it is linked.
	'inc/glossary-data/b.json'                                     => array( '1 Chronicles 9:27' ), // a plain-text image caption.
);

/**
 * Records one failure.
 *
 * @param string $where File and place.
 * @param string $what  Problem.
 * @return void
 */
function fail( $where, $what ) {
	global $fails;
	++$fails;
	echo "FAIL: $where: $what\n";
}

/**
 * Checks one piece of publishable text.
 *
 * @param string $where Label.
 * @param string $text  HTML or plain text.
 * @return void
 */
function check_text( $where, $text ) {
	global $domain, $links, $count;
	++$count;
	// Each link to the site must have a well-formed address.
	if ( preg_match_all( '#href="(https?://[^"]*' . preg_quote( $domain, '#' ) . '[^"]*)"#i', $text, $m ) ) {
		foreach ( $m[1] as $url ) {
			++$links;
			if ( ! preg_match( '#^https://thebible\.exposed/(bible/[a-z0-9-]+/\d+/(\#v\d+)?|commentary/[a-z0-9-]+/|glossary/[a-z0-9-]+/|section/[a-z0-9-]+/)$#', $url ) ) {
				fail( $where, "malformed link $url" );
			} elseif ( preg_match( '#/bible/([a-z0-9-]+)/(\d+)/(?:\#v(\d+))?$#', $url, $p ) && ! verse_exists( $p[1], (int) $p[2], isset( $p[3] ) ? (int) $p[3] : 0 ) ) {
				fail( $where, "link to a chapter or verse the Bible site does not have: $url" );
			}
		}
	}
	// With every href removed, the domain must not remain anywhere: not as
	// visible text, anchor text, a source description or another attribute.
	$visible = preg_replace( '#\shref="[^"]*"#i', '', $text );
	if ( false !== stripos( $visible, $domain ) ) {
		$at = stripos( $visible, $domain );
		fail( $where, 'domain visible near "' . trim( substr( strip_tags( substr( $visible, max( 0, $at - 80 ), 160 ) ), 0, 160 ) ) . '"' );
	}
}

/**
 * Whether the Bible site has a chapter, or a verse in it.
 *
 * @param string $slug    Book slug.
 * @param int    $chapter Chapter.
 * @param int    $verse   Verse, or 0 for the chapter.
 * @return bool
 */
function verse_exists( $slug, $chapter, $verse ) {
	global $tbe;
	if ( ! isset( $tbe[ $slug ][ $chapter - 1 ] ) ) {
		return false;
	}
	$entry   = (array) $tbe[ $slug ][ $chapter - 1 ];
	$last    = (int) array_shift( $entry );
	return 0 === $verse || ( $verse >= 1 && $verse <= $last && ! in_array( $verse, $entry, true ) );
}

/**
 * Fails every Bible reference in an article or glossary text that has no link:
 * "Book 3:16" outside a link, and "; 6:6" or "and 21:6" straight after a link
 * to the Bible site (.claude/VOICE.md section 7).
 *
 * @param string $where Label.
 * @param string $text  HTML.
 * @return void
 */
function check_unlinked( $where, $text ) {
	global $book_re, $unlinked_ok, $refs;
	$marked = preg_replace( '#<a\b[^>]*>.*?</a>#s', "\x01$0\x02", $text );
	$plain  = preg_replace_callback( '#\x01.*?\x02|<[^>]*>#s', fn( $m ) => str_repeat( ' ', strlen( $m[0] ) ), $marked );
	if ( preg_match_all( '#(?<![\w/\#-])((?i:' . $book_re . '))\.?\s(\d{1,3}):(\d{1,3})(?:[\x{2013}-]\d{1,3})?#u', $plain, $m ) ) {
		foreach ( $m[0] as $ref ) {
			++$refs;
			if ( ! in_array( $ref, $unlinked_ok[ $where ] ?? array(), true ) ) {
				fail( $where, "Bible reference with no link: $ref" );
			}
		}
	}
	// A reference that continues a linked one: the link, then "; 6:6".
	if ( preg_match_all( '#thebible\.exposed/bible/[^"]*">[^<]*</a>((?:\s*(?:[;,]|and)\s*\d{1,3}:\d{1,3})+)#', $text, $m ) ) {
		foreach ( $m[1] as $tail ) {
			fail( $where, 'Bible reference with no link after a linked one: ' . trim( $tail, " ;," ) );
		}
	}
}

foreach ( glob( $root . '/content/*.json' ) as $file ) {
	$data = json_decode( file_get_contents( $file ), true );
	check_text( 'content/' . basename( $file ), (string) $data['content'] );
	check_unlinked( 'content/' . basename( $file ), (string) $data['content'] );
}

foreach ( glob( $root . '/inc/glossary-data/*.json' ) as $file ) {
	$text = '';
	$data = json_decode( file_get_contents( $file ), true );
	array_walk_recursive(
		$data,
		function ( $v ) use ( &$text ) {
			$text .= is_string( $v ) ? $v . "\n" : '';
		}
	);
	check_text( 'inc/glossary-data/' . basename( $file ), $text );
	check_unlinked( 'inc/glossary-data/' . basename( $file ), $text );
}

// Everything the theme ships, except the private .claude folder and the
// development folders, as plain text: titles, excerpts, abstracts, pages,
// patterns, templates, the readme and the changelog.
$skip = array( '.git', '.claude', 'tests', 'bin', 'node_modules', 'content', 'glossary-data' );
$it   = new RecursiveIteratorIterator(
	new RecursiveCallbackFilterIterator(
		new RecursiveDirectoryIterator( $root, FilesystemIterator::SKIP_DOTS ),
		function ( $f ) use ( $skip ) {
			return ! ( $f->isDir() && in_array( $f->getFilename(), $skip, true ) );
		}
	)
);
foreach ( $it as $f ) {
	if ( preg_match( '/\.(json|txt|md|php|html|js|css)$/', $f->getFilename() ) ) {
		$raw  = file_get_contents( $f->getPathname() );
		$json = '.json' === substr( $f->getFilename(), -5 ) ? json_decode( $raw, true ) : null;
		if ( is_array( $json ) ) {
			// Decoded, so an escaped href=\"...\" reads as the link it is.
			$raw = '';
			array_walk_recursive(
				$json,
				function ( $v ) use ( &$raw ) {
					$raw .= is_string( $v ) ? $v . "\n" : '';
				}
			);
		}
		check_text( substr( $f->getPathname(), strlen( $root ) + 1 ), $raw );
	}
}

echo $fails ? "$fails problem(s) in $count files\n" : "OK: $count files, $links links to the Bible site, each to a chapter or verse it has, no Bible reference unlinked, the domain visible nowhere\n";
exit( $fails ? 1 : 0 );

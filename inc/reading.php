<?php
/**
 * Reading order.
 *
 * The site's articles, arranged as one story in seven parts that keeps
 * returning to the site's premise, that God is one (al-tawhid): whether
 * belief is reasonable, what Islam teaches, the Prophet and the hard
 * questions, how scripture was transmitted, the Bible and the Quran, history,
 * and the Muslim world now, which ends with the call to worship one God. Each
 * part carries a lead, one sentence that ties it to the part before and to
 * the premise; the Read next card shows it where a part begins. The order drives four things: the "Read next" card at the
 * foot of each article, the Start here path, the hero on the front page, and
 * the publish dates the seed assigns, so that the archive reads in sequence.
 *
 * An article missing from the order simply has no "Read next" card.
 *
 * @package BestOfIslam
 */

defined( 'ABSPATH' ) || exit;

/**
 * The reading order, by part: label, lead and slugs.
 *
 * @return array
 */
function boi_reading_order() {
	return array(
		array(
			'label' => __( 'Whether belief is reasonable', 'bestofislam' ),
			'lead'  => __( 'Every answer on this site rests on one claim: there is one God. We begin by showing that the claim stands on reason.', 'bestofislam' ),
			'slugs' => array( 'universe-demands-creator', 'from-atheism-to-islam', 'why-does-god-allow-suffering', 'morality-without-god', 'who-saw-gabriel', 'quran-science-claims-graded', 'quran-backbone-and-ribs', 'islam-and-evolution', 'sun-muddy-spring-and-fixed-earth', 'natural-world-verses' ),
		),
		array(
			'label' => __( 'What Islam teaches', 'bestofislam' ),
			'lead'  => __( 'If there is a Creator, reason asks who He is and what He asks of us. Islam answers with al-tawhid: one God, worshipped alone, and a life ordered by that one truth.', 'bestofislam' ),
			'slugs' => array( 'who-is-allah', 'what-is-shirk-in-islam', 'what-the-pagans-of-mecca-said-about-allah', 'is-allah-baal-or-hubal', 'gods-attributes-and-anthropomorphism', 'is-allah-a-deceiver-makr', 'uncreated-quran-and-the-logos', 'quran-intercedes-on-judgement-day', 'relationship-with-god', 'six-articles-of-faith', 'prophets-you-may-not-know', 'fate-and-free-will', 'what-does-inshallah-mean', 'end-of-time', 'is-the-mahdi-the-antichrist', 'five-pillars-explained', 'what-is-the-shahada', 'why-five-prayers', 'what-does-allahu-akbar-mean', 'asr-prayer', 'before-your-first-friday-prayer', 'ramadan-last-ten-nights', 'hajj-rites-explained', 'what-is-eid-al-adha', 'black-stone-and-kissing', 'bismillah', 'funeral-dhikr-dua', 'do-muslims-worship-muhammad', 'did-the-quran-say-muhammad-sinned', 'authority-of-the-sunnah-quran-alone', 'quranic-ethics', 'sadness-and-depression-in-islam', 'temporary-marriage-mutah', 'before-you-convert-to-islam' ),
		),
		array(
			'label' => __( 'The Prophet and the hard questions', 'bestofislam' ),
			'lead'  => __( 'A God who asks to be known must speak, and He spoke through a man. Here the charges against that man are tested, and each one fails.', 'bestofislam' ),
			'slugs' => array( 'muhammad-false-prophet-claim', 'was-muhammad-illiterate-ummi', 'first-revelation-demonic-claim', 'satanic-verses-report', 'did-muhammad-perform-miracles', 'hanif-poets-and-musaylima', 'islamic-rites-before-islam', 'first-muslims-kept-the-faith', 'companions-who-started-with-nothing', 'was-muhammad-a-narcissist', 'david-wood-islam-beheaded', 'questions-about-aisha', 'aisha-fatima-and-the-moral-model', 'women-in-the-prophets-life', 'prophets-marriages-zaynab-and-others', 'safiyya-and-the-women-captured-in-war', 'child-marriage-in-islam', 'does-the-quran-allow-wife-beating', 'wives-are-a-tilth-verse', 'a-father-says-this-is-islam', 'honour-killing-and-islamic-law', 'a-god-who-hates', 'women-in-hell-and-deficient-intelligence-hadith', 'three-divorces-and-the-one-night-marriage', 'women-in-islamic-law-testimony-inheritance', 'polygamy-in-the-bible-and-the-quran', 'women-leading-prayer', 'before-you-convert-women-and-marriage', 'slavery-in-islam', 'abrogation-and-the-sword-verse', 'will-every-non-muslim-go-to-hell', 'religious-pluralism-and-islam', 'houris-and-paradise', 'camel-urine-hadith', 'fly-hadith-and-adult-suckling', 'black-seed-hadith', 'magic-jinn-and-satan-hadiths', 'al-zutt-allegation', 'end-of-the-world-prediction', 'prophet-died-poisoning', 'i-read-the-entire-quran-reply' ),
		),
		array(
			'label' => __( 'How scripture was transmitted', 'bestofislam' ),
			'lead'  => __( 'A true messenger is half the case; the message must also reach us intact. Here the Quran\'s keeping is set beside the Bible\'s.', 'bestofislam' ),
			'slugs' => array( 'muhammad-never-wrote-it-down', 'uthman-copies', 'seven-ahruf-cairo-edition-stoning-verse', 'hafs-warsh-one-quran', 'aisha-sheep-report-stoning-and-suckling-verses', 'quran-preservation-reddit', 'who-wrote-the-quran', 'quran-grammar-errors-claim', 'quran-pronoun-shifts-iltifat', 'oaths-in-the-quran', 'quran-challenge-met-claim', 'quran-contradictions-claims', 'revisionist-case-weighed', 'sira-ibn-ishaq-hisham-tabari', 'schacht-isnads-dating-hadith', 'preservation-and-truth', 'manuscript-transmission', 'septuagint', 'old-testament-variant-readings', 'kings-and-chronicles-numbers', 'oldest-bible-codices', 'comma-johanneum', 'jamnia-and-the-hebrew-canon', 'earliest-new-testament-lists', 'disputed-books-of-the-new-testament', 'second-peter', 'revelation-warning-and-the-canon', 'bible-alteration-claim-before-islam', 'who-changed-the-bible' ),
		),
		array(
			'label' => __( 'The Bible and the Quran', 'bestofislam' ),
			'lead'  => __( 'The Quran calls itself the last word of the God who spoke to the prophets before. Here it is read beside the Bible, prophet by prophet and claim by claim.', 'bestofislam' ),
			'slugs' => array( 'same-god', 'deuteronomy-prophecy-and-the-paraclete', 'prophet-like-moses-from-israel', 'test-of-a-prophet-in-deuteronomy', 'shared-prophets', 'adam-and-eve-in-genesis-and-the-quran', 'slander-against-mary', 'birth-of-jesus-in-surah-maryam', 'christmas-quran-jesus-birth', 'nabi-and-rasul', 'messenger-to-every-nation', 'muhammad-and-the-hebrew-prophets', 'david-and-the-ninety-nine-ewes', 'song-of-solomon-mahamaddim-muhammad', 'ishmael-in-the-quran-and-genesis', 'isaac-ishmael-and-the-covenant', 'who-sold-joseph-ishmaelites-or-midianites', 'scrolls-of-abraham', 'jesus-not-god', 'did-jesus-know-the-hour', 'where-did-jesus-say-he-is-god', 'things-jesus-shared-with-his-disciples', 'was-jesus-worshipped-in-the-gospels', 'did-jesus-pray-to-whom', 'jesus-prostrated-in-prayer', 'jesus-prayed-at-night-and-before-dawn', 'did-jesus-fast', 'jesus-and-the-sabbath', 'religious-practices-of-jesus-muslims-recognise', 'jesus-the-word-of-god-in-the-quran', 'does-the-virgin-birth-make-jesus-divine', 'jesus-sign-of-the-hour', 'sons-of-god-in-the-bible', 'monogenes-only-begotten', 'crucifixion-quran', 'is-the-cross-a-pagan-symbol', 'can-god-die', 'can-god-become-a-man', 'first-and-the-last', 'islam-arian-heresy-claim', 'ransom-bible-quran', 'original-sin', 'are-children-born-sinful', 'does-god-require-blood-to-forgive', 'altar-in-islam', 'islamic-repentance-and-christian-atonement', 'verses-read-differently', 'genealogies-of-jesus', 'was-jesus-born-on-christmas-day', 'holy-war-in-the-bible', 'deuteronomy-marry-her-rapist', 'saul-of-tarsus-before-conversion', 'paul-damascus-road-contradictions', 'paul-and-the-law', 'paul-and-circumcision', 'paul-and-food-offered-to-idols', 'paul-claim-to-apostleship', 'did-paul-receive-his-gospel-from-jesus', 'paul-peter-antioch-confrontation', 'paul-james-faith-and-works', 'salvation-in-islam-by-works-claim', 'who-is-the-saviour-in-islam', 'pauline-letters-authorship', 'pauline-teachings-that-shaped-christian-theology', 'epimenides-paradox-in-titus', 'where-is-the-injil', 'islamic-dilemma', 'does-islam-teach-the-bible-was-corrupted', 'christian-twin-of-the-islamic-dilemma', 'nine-questions-from-the-floor-islamic-dilemma-debate', 'revelatory-exegesis', 'seal-of-the-prophets', 'quran-verses-on-torah-and-gospel', 'covenant-of-the-prophets', 'jeremiah-new-covenant-hebrews-and-the-quran', 'ask-those-who-read-the-scripture', 'camel-method', 'quran-passages-in-christian-missions', 'torah-on-the-cushion-hadith', 'did-muhammad-say-the-torah-was-uncorrupted', 'early-christians-charged-others-with-corrupting-scripture', 'justin-martyr-missing-verses', 'quran-word-kitab-meanings', 'trinity-in-the-hebrew-bible-tested', 'echad-and-the-shema', 'did-jews-before-jesus-believe-in-the-trinity', 'who-is-the-holy-spirit', 'matthew-fulfilment-quotations-checked', 'isaiah-virgin-birth-double-fulfilment', 'ezekiel-twenty-three-allegory', 'ezekiel-twenty-three-in-malay-and-indonesian-bibles', 'ezra-and-mary', 'haman-anachronism', 'quranic-stories-and-history', 'quran-mysteries-in-the-stories', 'buraq-and-miracle-stories', 'apes-and-pigs-and-the-jews', 'jews-behind-the-stone-hadith', 'quran-on-christians', 'can-a-muslim-befriend-a-non-muslim', 'can-muslims-greet-non-muslims', 'can-muslims-say-merry-christmas', 'what-is-chrislam', 'quran-anachronism-claims', 'talmud-midrash-apocrypha-borrowing', 'name-on-the-forehead-borrowing-claim', 'cain-and-abel-in-the-quran', 'what-the-talmud-says-about-jesus', 'quran-iblis-fallen-angels-borrowing', 'iblis-and-the-command-to-prostrate', 'is-yahweh-satan', 'who-was-yahweh-archaeological-origins', 'was-yahweh-one-of-many-gods', 'early-christians-yahweh-evil-gnosticism-marcion', 'is-yahweh-the-same-as-allah', 'biblical-anthropomorphism', 'paradise-in-islam-and-christianity' ),
		),
		array(
			'label' => __( 'History and civilisation', 'bestofislam' ),
			'lead'  => __( 'A message is known by what it builds. Here is what belief in one God made of the people who carried it.', 'bestofislam' ),
			'slugs' => array( 'raids-badr-and-the-conquest-of-mecca', 'medina-jewish-tribes-and-qurayza', 'synagogues-in-the-quran-and-islamic-history', 'kaab-ibn-al-ashraf-and-the-poets', 'ridda-wars-abu-bakr-fadak', 'what-is-a-caliphate', 'qibla-change', 'did-abraham-build-the-kaaba', 'kaaba-witnesses', 'dome-inscriptions', 'jizya', 'kafir-meaning-in-islam', 'library-of-alexandria', 'seven-libraries', 'instruments-islamic-world', 'arabic-words-science', 'moon-craters', 'crusades-facts', 'kharijites-and-takfir', 'sects-in-islam-hadith-of-the-sects', 'scholars-who-shaped-islamic-study', 'western-scholars-of-islam', 'islamic-art-and-the-one-god', 'mosques-adapt-to-place', 'christmas-traditions-historical-origins', 'maria-hertogh-natrah-case' ),
		),
		array(
			'label' => __( 'The Muslim world today', 'bestofislam' ),
			'lead'  => __( 'The same message lives in nearly two billion people now. Here the charges against them are answered, and the path ends where it began: the call to worship one God.', 'bestofislam' ),
			'slugs' => array( 'muslims-by-the-numbers', 'fastest-growing-religion', 'indonesia', 'islam-in-china', 'islamophobia-facts', 'milwaukee-mosque-shooting', 'opposition-to-islam-to-conversion', 'islamisation-of-the-west', 'charlie-kirk-six-charges-against-islam', 'jihad-killed-millions-claim', 'is-islam-political-islam-percentage', 'bill-warner-political-islam-claims', 'things-i-dont-like-about-the-quran', 'curses-in-the-quran', 'worst-of-creatures-verse', 'charges-against-muhammad-answered', 'muslim-societies-backwardness-claim', 'taqiyya-myths', 'terrorism-and-muslims-the-data', 'islam-religion-of-peace', 'jihad-meaning-quran-hadith-jurists', 'fighting-verses-in-context', 'war-and-killing-in-islam', 'sharia-and-hudud', 'mischief-in-the-land-verse', 'what-is-a-fatwa', 'sharia-and-the-us-constitution', 'blasphemy-and-insults-to-the-prophet', 'apostasy-in-islam', 'before-you-convert-apostates-and-lgbt-friends', 'hijab-and-modesty', 'homosexuality-in-islam', 'why-no-interest', 'race-in-quran-and-hadith', 'when-a-stranger-online-calls-islam-a-cult', 'sam-shamoun-on-two-podcasts', 'sam-shamoun-against-himself', 'sam-shamoun-under-oath', 'ex-muslim-blog-study', 'what-former-muslims-testimonies-show', 'former-terrorist-testimonies', 'former-christian-ministers-who-embraced-islam', 'indonesian-conversion-stories', 'why-people-convert-to-islam', 'no-compulsion-in-religion', 'principles-of-dawah-in-the-quran' ),
		),
	);
}

/**
 * The order flattened: slug => array( position, part index, part label ).
 *
 * @return array
 */
function boi_reading_positions() {
	static $map = null;

	if ( null !== $map ) {
		return $map;
	}

	$map = array();
	$i   = 0;

	foreach ( boi_reading_order() as $p => $part ) {
		foreach ( $part['slugs'] as $slug ) {
			$map[ $slug ] = array( $i++, $p, $part['label'] );
		}
	}

	return $map;
}

/**
 * The published article that follows a slug in the reading order, skipping
 * any that are not published.
 *
 * @param string $slug Current article slug.
 * @return array|null Array( post, part label, part number ) or null.
 */
function boi_next_in_order( $slug ) {
	$map = boi_reading_positions();

	if ( ! isset( $map[ $slug ] ) ) {
		return null;
	}

	$slugs = array_keys( $map );

	for ( $i = $map[ $slug ][0] + 1; $i < count( $slugs ); $i++ ) {
		$post = get_page_by_path( $slugs[ $i ], OBJECT, 'post' );

		if ( $post && 'publish' === $post->post_status && ! boi_is_unlisted( $post ) ) {
			return array( $post, $map[ $slugs[ $i ] ][2], $map[ $slugs[ $i ] ][1] + 1 );
		}
	}

	return null;
}

/**
 * Registers the Read next block.
 *
 * @return void
 */
function boi_register_reading_blocks() {
	register_block_type( 'bestofislam/read-next', array( 'render_callback' => 'boi_render_read_next' ) );
}
add_action( 'init', 'boi_register_reading_blocks' );

/**
 * The Read next card at the foot of an article. At the end of the order it
 * points the reader to the questions answered on the front page instead.
 *
 * @return string
 */
function boi_render_read_next() {
	$post = get_post();

	if ( ! $post || ! isset( boi_reading_positions()[ $post->post_name ] ) ) {
		return '';
	}

	$next = boi_next_in_order( $post->post_name );

	if ( ! $next ) {
		return sprintf(
			'<nav class="boi-next is-end" aria-label="%1$s"><p class="boi-next__label">%2$s</p><a class="boi-next__title" href="%3$s">%4$s</a></nav>',
			esc_attr__( 'Reading order', 'bestofislam' ),
			esc_html__( 'You have reached the end of the reading order', 'bestofislam' ),
			esc_url( function_exists( 'boi_questions_url' ) ? boi_questions_url() : home_url( '/#objections' ) ),
			esc_html__( 'See every question answered', 'bestofislam' )
		);
	}

	list( $next_post, $part_label, $part_number ) = $next;

	// Where the next article opens a new part, its lead ties that part to
	// the one just read and to the premise.
	$lead  = '';
	$order = boi_reading_order();
	$here  = boi_reading_positions()[ $post->post_name ][1];

	if ( $part_number - 1 !== $here && ! empty( $order[ $part_number - 1 ]['lead'] ) ) {
		$lead = '<p class="boi-next__lead">' . esc_html( $order[ $part_number - 1 ]['lead'] ) . '</p>';
	}

	return sprintf(
		'<nav class="boi-next" aria-label="%1$s"><p class="boi-next__label">%2$s</p><a class="boi-next__title" href="%3$s">%4$s</a><p class="boi-next__part">%5$s</p>%6$s</nav>',
		esc_attr__( 'Reading order', 'bestofislam' ),
		esc_html__( 'Read next', 'bestofislam' ),
		esc_url( get_permalink( $next_post ) ),
		esc_html( get_the_title( $next_post ) ),
		esc_html( sprintf( /* translators: 1: part number, 2: part name. */ __( 'Part %1$d: %2$s', 'bestofislam' ), $part_number, $part_label ) ),
		$lead
	);
}

/**
 * The articles added since 1.125.0 that an earlier version dated by their
 * place in the reading order, months back. On a site upgraded from such a
 * version they are moved to today, once, so they lead the front page.
 *
 * @return string[]
 */
function boi_dates_recent_slugs() {
	return array( 'before-you-convert-to-islam', 'before-you-convert-women-and-marriage', 'before-you-convert-apostates-and-lgbt-friends', 'scrolls-of-abraham', 'is-the-cross-a-pagan-symbol' );
}

/**
 * A seeded article the theme may redate: published, and with content still
 * exactly what the theme wrote, so anything the owner has edited keeps its
 * date.
 *
 * @param string $slug   Article slug.
 * @param array  $hashes Stored fingerprints, by slug.
 * @return WP_Post|null
 */
function boi_dates_article( $slug, $hashes ) {
	$post = get_page_by_path( $slug, OBJECT, 'post' );
	if ( ! $post || 'publish' !== $post->post_status ) {
		return null;
	}
	// The content sync's own record (inc/content-sync.php), which a refresh
	// keeps current; the older option record where the sync is absent.
	if ( function_exists( 'boi_sync_state' ) ) {
		$state = boi_sync_state( $post, $slug );
		return '' !== $state['recorded'] && $state['stored'] === $state['recorded'] ? $post : null;
	}
	if ( ! isset( $hashes[ $slug ] ) || boi_content_fingerprint( $post->post_content ) !== $hashes[ $slug ] ) {
		return null;
	}
	return $post;
}

/**
 * Sets an article's publish date.
 *
 * @param int $id        Post ID.
 * @param int $timestamp Unix time.
 * @return void
 */
function boi_dates_set( $id, $timestamp ) {
	$gmt = gmdate( 'Y-m-d H:i:s', $timestamp );
	boi_update_post(
		array(
			'ID'            => $id,
			'post_date'     => get_date_from_gmt( $gmt ),
			'post_date_gmt' => $gmt,
		)
	);
}

/**
 * Dates the seeded articles once, then leaves them alone.
 *
 * On a new site every article arrives at once, so their dates follow the
 * reading order, one day apart, ending now: the archive, the featured lead
 * and the Latest grid then read in that order. The dates are then frozen
 * (`boi_dates_frozen`): an article added by a later release keeps the date
 * it was created, so the newest article leads the front page.
 *
 * A site whose dates an earlier version staggered (`boi_dates_signature`,
 * redone on every change to the reading order, which put each new article
 * months back) keeps the dates it has, except the articles in
 * boi_dates_recent_slugs(), which move to today in the order they were
 * created. Only articles still exactly as the theme wrote them are redated.
 *
 * @return void
 */
function boi_stagger_seed_dates() {
	if ( false !== get_option( 'boi_dates_frozen' ) ) {
		return;
	}

	$hashes = (array) get_option( 'boi_article_hashes', array() );
	$slugs  = array_keys( boi_reading_positions() );
	$now    = time();

	if ( false === get_option( 'boi_dates_signature' ) ) {
		// A scheduled article keeps its own date (SSOT D71).
		$scheduled = function_exists( 'boi_seed_schedule' ) ? boi_seed_schedule() : array();
		$slugs     = array_values( array_diff( $slugs, array_keys( $scheduled ) ) );
		$total     = count( $slugs );
		foreach ( $slugs as $i => $slug ) {
			$post = boi_dates_article( $slug, $hashes );
			if ( $post ) {
				boi_dates_set( $post->ID, $now - ( $total - 1 - $i ) * DAY_IN_SECONDS );
			}
		}
	} else {
		$recent = array();
		foreach ( boi_dates_recent_slugs() as $slug ) {
			$post = boi_dates_article( $slug, $hashes );
			if ( $post ) {
				$recent[] = $post;
			}
		}
		// Oldest first, by ID, a minute apart, the newest ending now.
		usort(
			$recent,
			function ( $a, $b ) {
				return $a->ID <=> $b->ID;
			}
		);
		$n = count( $recent );
		foreach ( $recent as $k => $post ) {
			boi_dates_set( $post->ID, $now - ( $n - 1 - $k ) * MINUTE_IN_SECONDS );
		}
		delete_option( 'boi_dates_signature' );
	}

	update_option( 'boi_dates_frozen', gmdate( 'c', $now ), false );
}

/**
 * Registers the reading-order list used in the footer.
 *
 * @return void
 */
function boi_register_reading_parts() {
	register_block_type( 'bestofislam/reading-parts', array( 'render_callback' => 'boi_render_reading_parts' ) );
}
add_action( 'init', 'boi_register_reading_parts' );

/**
 * The seven parts of the reading order as a numbered list, each linking to
 * the first published article of its part. The numbering is the site's
 * countdown motif; the first numeral is gold, as on the mark.
 *
 * @return string
 */
function boi_render_reading_parts() {
	$items = '';
	$urls  = get_transient( 'boi_reading_urls' );

	// One lookup per part would run seven queries on every render, so the
	// resolved addresses are kept until an article is saved or unlisted.
	if ( ! is_array( $urls ) ) {
		$urls = array();

		foreach ( boi_reading_order() as $i => $part ) {
			$urls[ $i ] = '';

			foreach ( $part['slugs'] as $slug ) {
				$post = get_page_by_path( $slug, OBJECT, 'post' );

				if ( $post && 'publish' === $post->post_status && ! boi_is_unlisted( $post ) ) {
					$urls[ $i ] = get_permalink( $post );
					break;
				}
			}
		}

		set_transient( 'boi_reading_urls', $urls, 12 * HOUR_IN_SECONDS );
	}

	foreach ( boi_reading_order() as $i => $part ) {
		$url = isset( $urls[ $i ] ) ? $urls[ $i ] : '';

		if ( '' === $url ) {
			continue;
		}

		$items .= sprintf(
			'<li><a href="%1$s"><span class="boi-parts__num">%2$s</span><span class="boi-parts__label">%3$s</span></a></li>',
			esc_url( $url ),
			esc_html( number_format_i18n( $i + 1 ) ),
			esc_html( $part['label'] )
		);
	}

	return '' === $items ? '' : '<ol class="boi-parts">' . $items . '</ol>';
}

/**
 * The top-level sections in story order, the same arc as the reading order:
 * the case for God and for the Quran, what the Quran says of the world, what
 * Islam teaches, the earlier scriptures, history, art, then the charges
 * against Muslims today and the Muslim world itself.
 *
 * @return string[] Section slugs.
 */
function boi_section_order() {
	return (array) apply_filters( 'boi_section_order', array( 'faith-and-reason', 'science', 'belief-and-practices', 'comparative-religion', 'history', 'arts-and-culture', 'islamophobia', 'the-muslim-world' ) );
}

/**
 * Sorts section terms into story order. A section the list does not name
 * keeps its place after the named ones, oldest first.
 *
 * @param WP_Term[] $terms Section terms.
 * @return WP_Term[]
 */
function boi_sort_sections( $terms ) {
	if ( ! is_array( $terms ) ) {
		return $terms;
	}

	$rank = array_flip( boi_section_order() );

	usort(
		$terms,
		function ( $a, $b ) use ( $rank ) {
			$ra = isset( $rank[ $a->slug ] ) ? $rank[ $a->slug ] : PHP_INT_MAX;
			$rb = isset( $rank[ $b->slug ] ) ? $rank[ $b->slug ] : PHP_INT_MAX;

			return $ra === $rb ? $a->term_id - $b->term_id : ( $ra < $rb ? -1 : 1 );
		}
	);

	return $terms;
}

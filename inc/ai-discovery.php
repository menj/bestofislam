<?php
/**
 * Accurate data for the AI Discovery Files plugin (1.246.0).
 *
 * The plugin writes /llms.txt, /faq-ai.txt, /identity.json and seven more
 * files from its own settings, which are made for a business: services,
 * customers, staff and opening hours. Best of Islam is a publication. The
 * plugin lets a theme correct the data before a file is written, and this
 * module does so, at the moment of writing, so the corrections outlast an
 * update of either and nothing in the plugin's settings is changed.
 *
 * - Pages: the plugin asks for the first 200 pages by title, which the
 *   Glossary's entries under A fill, so only About was listed. The main pages
 *   and the eight sections are listed instead.
 * - Questions: taken from inc/data/questions.json, which also feeds the FAQ
 *   page and its structured data, so the three cannot drift apart.
 * - Description: one sentence on what the site publishes, where the plugin
 *   would use the tagline.
 *
 * - Licence: the files state the terms of the FAQ page, as the owner decided
 *   on 2027-01-02: quotation with credit and a link, and agreement before a
 *   whole article is republished.
 *
 * Whether the text may train AI models, and which crawlers may come in, is set
 * in the plugin's Permissions tab. This module never changes either.
 *
 * @package BestOfIslam
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Whether the plugin serves /llms.txt, so the theme's own must not.
 *
 * @return bool
 */
function boi_ai_plugin_serves_llms() {
	if ( ! is_callable( array( 'AIDF_Plugin', 'get_settings' ) ) ) {
		return false;
	}

	$settings = AIDF_Plugin::get_settings();

	return in_array( 'llms-txt', (array) ( $settings['active_files'] ?? array() ), true );
}

/**
 * What the publication is, in one sentence.
 *
 * @return string
 */
function boi_ai_description() {
	return __( 'Best of Islam examines objections to Islam through numbered arguments, source references and a glossary of terms and people.', 'bestofislam' );
}

/**
 * The pages worth an AI system's attention, each with its address and a line
 * on what it holds: the standing pages, then the sections.
 *
 * @return array[] Each with title, url and text.
 */
function boi_ai_pages() {
	$pages = array(
		array(
			'title' => __( 'Home', 'bestofislam' ),
			'url'   => home_url( '/' ),
			'text'  => __( 'The latest articles and the questions most often asked.', 'bestofislam' ),
		),
	);

	foreach ( array(
		'about'                      => __( 'Who writes the site and how it answers an objection.', 'bestofislam' ),
		'frequently-asked-questions' => __( 'Short answers to common questions, each linked to the article that argues it.', 'bestofislam' ),
		'sitemap'                    => __( 'Every section and every article, in reading order.', 'bestofislam' ),
		'glossary'                   => __( 'Islamic terms, people and places, each defined with its sources.', 'bestofislam' ),
		'sources-and-standards'      => __( 'How the Quran, hadith and critics are cited and how errors are corrected.', 'bestofislam' ),
		'reflections'                => __( 'Essays and shorter pieces.', 'bestofislam' ),
		'contact'                    => __( 'Where to send a correction or an objection.', 'bestofislam' ),
	) as $slug => $text ) {
		$page = get_page_by_path( $slug );

		if ( $page instanceof WP_Post && 'publish' === $page->post_status ) {
			$pages[] = array(
				'title' => html_entity_decode( wp_strip_all_tags( get_the_title( $page ) ), ENT_QUOTES, 'UTF-8' ),
				'url'   => get_permalink( $page ),
				'text'  => $text,
			);
		}
	}

	foreach ( boi_seed_topics() as $slug => $topic ) {
		$term = '' === (string) $topic['parent'] ? get_term_by( 'slug', $slug, 'listicle-topic' ) : false;
		$link = $term ? get_term_link( $term ) : '';

		if ( $term && ! is_wp_error( $link ) ) {
			$pages[] = array(
				'title' => html_entity_decode( wp_strip_all_tags( $term->name ), ENT_QUOTES, 'UTF-8' ),
				'url'   => $link,
				'text'  => trim( wp_strip_all_tags( $term->description ) ),
			);
		}
	}

	return $pages;
}

/**
 * The published questions and answers, as the FAQ page words them.
 *
 * @return array[] Each with q, a and url.
 */
function boi_ai_faqs() {
	$faqs = array();

	foreach ( boi_questions() as $group ) {
		foreach ( $group['items'] as $item ) {
			$post = boi_question_post( $item );

			if ( $post ) {
				$faqs[] = array(
					'q'   => $item['q'],
					'a'   => $item['a'],
					'url' => get_permalink( $post ),
				);
			}
		}
	}

	return $faqs;
}

/**
 * Corrects the plugin's data before it writes a file.
 *
 * @param array $data The plugin's collected data.
 * @return array
 */
function boi_ai_template_data( $data ) {
	if ( ! is_array( $data ) || ! isset( $data['identity'], $data['content'] ) ) {
		return $data;
	}

	$identity = $data['identity'];

	// A description the owner wrote in the plugin stays.
	if ( '' === (string) ( $identity['tagline'] ?? '' ) || get_bloginfo( 'description' ) === $identity['tagline'] ) {
		$identity['tagline'] = boi_ai_description();
	}

	// A publication has readers and no opening hours.
	foreach ( array( 'business_type', 'employees', 'customer_type', 'offering_type', 'operating_hours', 'products_url' ) as $field ) {
		$identity[ $field ] = '';
	}

	$identity['is_ecommerce'] = false;
	$identity['services']     = array();
	$identity['industry']     = __( 'Religious and educational publishing', 'bestofislam' );

	// The plugin trims the closing slash, and the address without it redirects.
	foreach ( array( 'contact_url', 'privacy_policy_url', 'terms_url' ) as $field ) {
		if ( ! empty( $identity[ $field ] ) && 0 === strpos( $identity[ $field ], home_url() ) ) {
			$identity[ $field ] = user_trailingslashit( $identity[ $field ] );
		}
	}

	$data['identity'] = $identity;
	$data['pages']    = boi_ai_pages();

	// Ours first, then any the owner added in the plugin that are not there yet.
	$faqs  = boi_ai_faqs();
	$asked = array_column( $faqs, 'q' );

	foreach ( (array) ( $data['content']['faqs'] ?? array() ) as $faq ) {
		if ( ! empty( $faq['q'] ) && ! in_array( $faq['q'], $asked, true ) ) {
			$faqs[] = $faq;
		}
	}

	$data['content']['faqs'] = $faqs;

	// The terms of the FAQ page. A stricter choice in the plugin stays.
	if ( isset( $data['permissions'] ) ) {
		$data['permissions']['content_licence'] = 'all_rights_reserved';

		if ( 'allow' === ( $data['permissions']['ai_usage'] ?? '' ) ) {
			$data['permissions']['ai_usage'] = 'allow_with_attribution';
		}
	}

	return $data;
}
add_filter( 'aidf_template_data', 'boi_ai_template_data' );

/**
 * Adds to each page in /llms.txt the line on what it holds, after the link,
 * which is where the llms.txt proposal puts it. The plugin prints links only.
 *
 * @param string $content Generated file.
 * @param string $slug    The plugin's name for the file.
 * @return string
 */
function boi_ai_page_notes( $content, $slug = '' ) {
	if ( 'llms-txt' !== $slug || ! is_string( $content ) ) {
		return $content;
	}

	foreach ( boi_ai_pages() as $page ) {
		$link = '- [' . $page['title'] . '](' . $page['url'] . ')';

		if ( '' !== $page['text'] ) {
			$content = str_replace( $link . "\n", $link . ': ' . $page['text'] . "\n", $content );
		}
	}

	return $content;
}
add_filter( 'aidf_generated_content', 'boi_ai_page_notes', 10, 2 );

/**
 * Spells out the licence in /ai.txt, in the words of the FAQ page.
 *
 * @param string $content Generated file.
 * @param string $slug    The plugin's name for the file.
 * @return string
 */
function boi_ai_licence_terms( $content, $slug = '' ) {
	if ( 'ai-txt' !== $slug || ! is_string( $content ) ) {
		return $content;
	}

	$label = "Licence: All Rights Reserved\n";
	$terms = __( 'Quotation with credit and a link is welcome. Republishing a whole article needs our agreement first; use the contact page. Photographs carry the licence named beneath each one.', 'bestofislam' );

	return str_replace( $label, $label . "\n" . $terms . "\n", $content );
}
add_filter( 'aidf_generated_content', 'boi_ai_licence_terms', 10, 2 );

/**
 * The sitemap robots-ai.txt names: Rank Math's where it writes the sitemap.
 * The plugin names the core one, which Rank Math turns off.
 *
 * @param string $url Sitemap address.
 * @return string
 */
function boi_ai_sitemap_url( $url ) {
	return boi_rank_math_writes_sitemap() ? home_url( '/sitemap_index.xml' ) : $url;
}
add_filter( 'aidf_sitemap_url', 'boi_ai_sitemap_url' );

/**
 * Has the plugin write its files again after the theme changes version, since
 * the questions and the texts above arrive with the theme. The plugin does the
 * same by itself when a post, a page or its own settings are saved.
 *
 * @return void
 */
function boi_ai_on_release() {
	if ( get_option( 'boi_ai_release' ) === BOI_VERSION || ! is_callable( array( 'AIDF_File_Cache', 'on_option_change' ) ) ) {
		return;
	}

	if ( update_option( 'boi_ai_release', BOI_VERSION, true ) ) {
		AIDF_File_Cache::on_option_change();
	}
}
add_action( 'init', 'boi_ai_on_release', 99 );

<?php
/**
 * Schema.org JSON-LD Graph generator with 2026 E-E-A-T enhancements.
 */

defined( 'ABSPATH' ) || exit;

class Opinikoe_SEO_Schema {

	/**
	 * Constructor.
	 */
	public function __construct() {
		add_action( 'wp_head', [ $this, 'render_json_ld' ], 20 );
	}

	/**
	 * Render JSON-LD @graph in wp_head.
	 */
	public function render_json_ld() {
		if ( is_admin() || is_feed() || is_404() ) {
			return;
		}

		$graph    = [];
		$home_url = trailingslashit( home_url() );
		$settings = get_option( 'opinikoe_seo_settings', [] );
		$site_name = ! empty( $settings['site_name'] ) ? $settings['site_name'] : get_bloginfo( 'name' );
		$alt_name  = ! empty( $settings['website_alternate_name'] ) ? $settings['website_alternate_name'] : '';
		$kg_type   = ( ! empty( $settings['knowledgegraph_type'] ) && 'Person' === $settings['knowledgegraph_type'] ) ? 'Person' : 'Organization';
		$kg_name   = ! empty( $settings['knowledgegraph_name'] ) ? $settings['knowledgegraph_name'] : $site_name;
		$kg_logo   = ! empty( $settings['knowledgegraph_logo'] ) ? $settings['knowledgegraph_logo'] : '';

		$org_id     = $home_url . ( 'Person' === $kg_type ? '#person-publisher' : '#organization' );
		$website_id = $home_url . '#website';

		// 1. Knowledge Graph Entity (Organization or Person).
		$kg_entity = [
			'@type' => $kg_type,
			'@id'   => $org_id,
			'name'  => $kg_name,
			'url'   => $home_url,
		];
		if ( ! empty( $kg_logo ) ) {
			$kg_entity[ 'Person' === $kg_type ? 'image' : 'logo' ] = [
				'@type' => 'ImageObject',
				'url'   => esc_url_raw( $kg_logo ),
			];
		}
		$graph[] = $kg_entity;

		// 2. WebSite + SearchAction + AlternateName.
		$website_entity = [
			'@type'           => 'WebSite',
			'@id'             => $website_id,
			'url'             => $home_url,
			'name'            => $site_name,
			'publisher'       => [ '@id' => $org_id ],
			'potentialAction' => [
				'@type'       => 'SearchAction',
				'target'      => $home_url . '?s={search_term_string}',
				'query-input' => 'required name=search_term_string',
			],
		];
		if ( ! empty( $alt_name ) ) {
			$website_entity['alternateName'] = $alt_name;
		}
		$graph[] = $website_entity;

		// 3. Singular Post / Page / Opinion Article.
		if ( is_singular() ) {
			$post = get_queried_object();
			if ( $post instanceof WP_Post ) {
				$permalink  = get_permalink( $post );
				$webpage_id = $permalink . '#webpage';

				$graph[] = [
					'@type'    => 'WebPage',
					'@id'      => $webpage_id,
					'url'      => $permalink,
					'name'     => wp_get_document_title(),
					'isPartOf' => [ '@id' => $website_id ],
				];

				if ( 'post' === $post->post_type ) {
					$author_id     = (int) $post->post_author;
					$author_url    = get_author_posts_url( $author_id );
					$author_entity = $this->build_author_entity( $author_id, $author_url );
					$graph[]       = $author_entity;

					$schema_type = get_post_meta( $post->ID, '_opinikoe_schema_type', true );
					if ( empty( $schema_type ) ) {
						$schema_type = ! empty( $settings['default_schema_type'] ) ? $settings['default_schema_type'] : 'Article';
					}

					$categories = get_the_category( $post->ID );
					$sections   = ! empty( $categories ) ? wp_list_pluck( $categories, 'name' ) : [];
					$keywords   = Opinikoe_SEO_Migrator::get_meta( $post->ID, '_opinikoe_focus_keyword' );

					$article = [
						'@type'            => $schema_type,
						'@id'              => $permalink . '#article',
						'isPartOf'         => [ '@id' => $webpage_id ],
						'mainEntityOfPage' => [ '@id' => $webpage_id ],
						'headline'         => get_the_title( $post ),
						'datePublished'    => get_the_date( DATE_W3C, $post ),
						'dateModified'     => get_the_modified_date( DATE_W3C, $post ),
						'author'           => [ '@id' => $author_entity['@id'] ],
						'publisher'        => [ '@id' => $org_id ],
						'wordCount'        => str_word_count( wp_strip_all_tags( strip_shortcodes( $post->post_content ) ) ),
						'inLanguage'       => get_bloginfo( 'language' ),
					];

					if ( ! empty( $sections ) ) {
						$article['articleSection'] = $sections;
					}
					if ( ! empty( $keywords ) ) {
						$article['keywords'] = $keywords;
					}
					if ( has_post_thumbnail( $post->ID ) ) {
						$article['image'] = get_the_post_thumbnail_url( $post->ID, 'full' );
					}

					$graph[] = $article;

					// Optional FAQPage Schema generated from AI / Editor.
					$faq_json = get_post_meta( $post->ID, '_opinikoe_faq_schema', true );
					if ( ! empty( $faq_json ) ) {
						$faqs = json_decode( $faq_json, true );
						if ( is_array( $faqs ) && ! empty( $faqs ) ) {
							$main_entity = [];
							foreach ( $faqs as $f ) {
								if ( ! empty( $f['question'] ) && ! empty( $f['answer'] ) ) {
									$main_entity[] = [
										'@type'          => 'Question',
										'name'           => wp_strip_all_tags( $f['question'] ),
										'acceptedAnswer' => [
											'@type' => 'Answer',
											'text'  => wp_strip_all_tags( $f['answer'] ),
										],
									];
								}
							}
							if ( ! empty( $main_entity ) ) {
								$graph[] = [
									'@type'      => 'FAQPage',
									'@id'        => $permalink . '#faq',
									'mainEntity' => $main_entity,
								];
							}
						}
					}
				}
			}
		}

		// 4. BreadcrumbList.
		$breadcrumbs = $this->build_breadcrumbs_schema();
		if ( ! empty( $breadcrumbs ) ) {
			$graph[] = $breadcrumbs;
		}

		$payload = [
			'@context' => 'https://schema.org',
			'@graph'   => apply_filters( 'opinikoe_seo_schema_graph', $graph ),
		];

		echo '<script type="application/ld+json">' . wp_json_encode( $payload, JSON_HEX_TAG | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE ) . "</script>\n";
	}

	/**
	 * Build E-E-A-T enriched Person schema for the post author.
	 *
	 * @param int    $author_id  User ID.
	 * @param string $author_url Author archive URL.
	 * @return array
	 */
	private function build_author_entity( $author_id, $author_url ) {
		$user = get_userdata( $author_id );
		$name = $user ? $user->display_name : 'Admin';

		$person = [
			'@type' => 'Person',
			'@id'   => $author_url . '#person',
			'name'  => $name,
			'url'   => $author_url,
		];

		$job_title   = get_user_meta( $author_id, 'opinikoe_job_title', true );
		$knows_about = get_user_meta( $author_id, 'opinikoe_knows_about', true );
		$same_as_raw = get_user_meta( $author_id, 'opinikoe_same_as', true );

		if ( ! empty( $job_title ) ) {
			$person['jobTitle'] = sanitize_text_field( $job_title );
		}
		if ( ! empty( $knows_about ) ) {
			$person['knowsAbout'] = array_values( array_filter( array_map( 'trim', explode( ',', $knows_about ) ) ) );
		}
		if ( ! empty( $same_as_raw ) ) {
			$urls = array_values( array_filter( array_map( 'esc_url_raw', preg_split( '/\r\n|\r|\n/', $same_as_raw ) ) ) );
			if ( ! empty( $urls ) ) {
				$person['sameAs'] = $urls;
			}
		}

		return $person;
	}

	/**
	 * Build BreadcrumbList schema for current view.
	 *
	 * @return array|null
	 */
	private function build_breadcrumbs_schema() {
		if ( is_front_page() ) {
			return null;
		}

		$items = [
			[
				'@type'    => 'ListItem',
				'position' => 1,
				'name'     => __( 'Beranda', 'opinikoe-seo' ),
				'item'     => home_url( '/' ),
			],
		];

		$pos = 2;
		if ( is_singular( 'post' ) ) {
			$categories = get_the_category();
			if ( ! empty( $categories ) ) {
				$cat     = $categories[0];
				$items[] = [
					'@type'    => 'ListItem',
					'position' => $pos++,
					'name'     => $cat->name,
					'item'     => get_category_link( $cat->term_id ),
				];
			}
			$items[] = [
				'@type'    => 'ListItem',
				'position' => $pos,
				'name'     => get_the_title(),
				'item'     => get_permalink(),
			];
		} elseif ( is_singular() ) {
			$items[] = [
				'@type'    => 'ListItem',
				'position' => $pos,
				'name'     => get_the_title(),
				'item'     => get_permalink(),
			];
		} elseif ( is_category() || is_tag() ) {
			$term    = get_queried_object();
			$items[] = [
				'@type'    => 'ListItem',
				'position' => $pos,
				'name'     => $term ? $term->name : '',
			];
		}

		return [
			'@type'           => 'BreadcrumbList',
			'itemListElement' => $items,
		];
	}
}

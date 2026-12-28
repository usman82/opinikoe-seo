<?php
/**
 * Frontend <head> SEO Meta, Template Variables, Canonical, Robots, Open Graph & Twitter Cards.
 * Zero-bloat output: pure HTML meta tags without extra CSS/JS.
 */

defined( 'ABSPATH' ) || exit;

class Opinikoe_SEO_Head {

	/**
	 * Constructor.
	 */
	public function __construct() {
		add_filter( 'pre_get_document_title', [ $this, 'filter_title' ], 15 );
		add_filter( 'wp_title', [ $this, 'filter_title' ], 15 );
		add_filter( 'document_title_separator', [ $this, 'filter_title_separator' ], 15 );

		// Disable core wp_robots, rel_canonical, and Jetpack Open Graph so we avoid duplicate meta tags.
		if ( ! is_embed() ) {
			remove_all_filters( 'wp_robots' );
		}
		remove_action( 'wp_head', 'rel_canonical' );
		add_filter( 'jetpack_enable_open_graph', '__return_false' );

		add_action( 'wp_head', [ $this, 'start_head_buffer' ], 0 );
		add_action( 'wp_head', [ $this, 'render_head_tags' ], 1 );
		add_action( 'wp_head', [ $this, 'end_head_buffer' ], PHP_INT_MAX );
		add_action( 'wp_footer', [ $this, 'maybe_render_optin_credit' ], 99 );
	}

	/**
	 * Start output buffering on wp_head to strip duplicate theme meta descriptions.
	 */
	public function start_head_buffer() {
		if ( ! is_admin() && ! is_feed() ) {
			ob_start();
		}
	}

	/**
	 * Flush wp_head buffer while keeping only Opinikoe SEO's meta description.
	 */
	public function end_head_buffer() {
		if ( is_admin() || is_feed() || 0 === ob_get_level() ) {
			return;
		}
		$html  = (string) ob_get_clean();
		$seen  = false;
		$clean = preg_replace_callback(
			'/<meta\s+name=["\']description["\'][^>]*>/i',
			function ( $match ) use ( &$seen ) {
				if ( ! $seen ) {
					$seen = true;
					return $match[0];
				}
				return '';
			},
			$html
		);
		echo null !== $clean ? $clean : $html; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
	}

	/**
	 * Replace Rank Math-compatible template variables (%sitename%, %sep%, %title%, %term%, etc.).
	 *
	 * @param string $template Template string.
	 * @param array  $context  Context values.
	 * @return string
	 */
	public static function replace_vars( $template, $context = [] ) {
		if ( empty( $template ) ) {
			return '';
		}

		global $wpdb;
		if ( $wpdb instanceof wpdb && method_exists( $wpdb, 'remove_placeholder_escape' ) ) {
			$template = $wpdb->remove_placeholder_escape( $template );
		}
		// Also decode any persisted 64-char WP SQL placeholder hashes back to %.
		$template = preg_replace( '/\{[a-f0-9]{64}\}/', '%', (string) $template );

		$settings = get_option( 'opinikoe_seo_settings', [] );
		$sitename = ! empty( $settings['site_name'] ) ? $settings['site_name'] : get_bloginfo( 'name' );
		$sep      = ! empty( $settings['title_separator'] ) ? $settings['title_separator'] : '–';

		$map = [
			'%sitename%'         => $sitename,
			'%sitedesc%'         => get_bloginfo( 'description' ),
			'%sep%'              => $sep,
			'%currentyear%'      => wp_date( 'Y' ),
			'%title%'            => $context['title'] ?? '',
			'%seo_title%'        => $context['seo_title'] ?? ( $context['title'] ?? '' ),
			'%seo_description%'  => $context['seo_description'] ?? '',
			'%term%'             => $context['term'] ?? '',
			'%term_description%' => $context['term_description'] ?? '',
		];

		$resolved = strtr( $template, $map );
		return trim( preg_replace( '/\s+/', ' ', wp_strip_all_tags( $resolved ) ) );
	}

	/**
	 * Filter document title using templates and per-post overrides.
	 *
	 * @param string $title Current title.
	 * @return string
	 */
	public function filter_title( $title ) {
		$settings = get_option( 'opinikoe_seo_settings', [] );

		if ( is_front_page() || is_home() ) {
			if ( ! empty( $settings['homepage_title'] ) ) {
				return self::replace_vars( $settings['homepage_title'] );
			}
		}

		if ( is_singular() ) {
			$post_id      = get_queried_object_id();
			$post         = get_post( $post_id );
			$custom_title = Opinikoe_SEO_Migrator::get_meta( $post_id, '_opinikoe_seo_title' );
			if ( ! empty( $custom_title ) ) {
				return self::replace_vars( $custom_title, [ 'title' => get_the_title( $post_id ) ] );
			}

			$tpl_key = ( $post && 'page' === $post->post_type ) ? 'page_title_template' : 'post_title_template';
			if ( ! empty( $settings[ $tpl_key ] ) ) {
				return self::replace_vars(
					$settings[ $tpl_key ],
					[ 'title' => get_the_title( $post_id ) ]
				);
			}
		}

		if ( is_category() || is_tag() || is_tax() ) {
			$term = get_queried_object();
			if ( $term instanceof WP_Term ) {
				$custom_title = Opinikoe_SEO_Migrator::get_term_meta( $term->term_id, '_opinikoe_seo_title' );
				if ( ! empty( $custom_title ) ) {
					return self::replace_vars( $custom_title, [ 'term' => $term->name ] );
				}
				if ( is_category() && ! empty( $settings['category_title_template'] ) ) {
					return self::replace_vars(
						$settings['category_title_template'],
						[ 'term' => $term->name ]
					);
				}
			}
		}

		return $title;
	}

	/**
	 * Filter document title separator.
	 *
	 * @param string $sep Default separator.
	 * @return string
	 */
	public function filter_title_separator( $sep ) {
		$settings = get_option( 'opinikoe_seo_settings', [] );
		return ! empty( $settings['title_separator'] ) ? sanitize_text_field( $settings['title_separator'] ) : $sep;
	}

	/**
	 * Render all head meta tags cleanly.
	 */
	public function render_head_tags() {
		if ( is_admin() || is_feed() ) {
			return;
		}

		echo "\n<!-- Opinikoe SEO v" . esc_html( OPINIKOE_SEO_VERSION ) . " -->\n";

		$meta = $this->resolve_current_meta();

		if ( ! empty( $meta['description'] ) ) {
			printf( "<meta name=\"description\" content=\"%s\" />\n", esc_attr( $meta['description'] ) );
		}

		if ( ! empty( $meta['robots'] ) ) {
			printf( "<meta name=\"robots\" content=\"%s\" />\n", esc_attr( $meta['robots'] ) );
		}

		if ( ! empty( $meta['canonical'] ) ) {
			printf( "<link rel=\"canonical\" href=\"%s\" />\n", esc_url( $meta['canonical'] ) );
		}

		// Open Graph tags.
		printf( "<meta property=\"og:locale\" content=\"%s\" />\n", esc_attr( get_locale() ) );
		printf( "<meta property=\"og:type\" content=\"%s\" />\n", esc_attr( $meta['og_type'] ) );
		printf( "<meta property=\"og:title\" content=\"%s\" />\n", esc_attr( $meta['og_title'] ) );
		if ( ! empty( $meta['description'] ) ) {
			printf( "<meta property=\"og:description\" content=\"%s\" />\n", esc_attr( $meta['description'] ) );
		}
		if ( ! empty( $meta['canonical'] ) ) {
			printf( "<meta property=\"og:url\" content=\"%s\" />\n", esc_url( $meta['canonical'] ) );
		}
		$settings = get_option( 'opinikoe_seo_settings', [] );
		$sitename = ! empty( $settings['site_name'] ) ? $settings['site_name'] : get_bloginfo( 'name' );
		printf( "<meta property=\"og:site_name\" content=\"%s\" />\n", esc_attr( $sitename ) );

		if ( ! empty( $meta['image'] ) ) {
			printf( "<meta property=\"og:image\" content=\"%s\" />\n", esc_url( $meta['image'] ) );
			if ( ! empty( $meta['image_width'] ) && ! empty( $meta['image_height'] ) ) {
				printf( "<meta property=\"og:image:width\" content=\"%d\" />\n", absint( $meta['image_width'] ) );
				printf( "<meta property=\"og:image:height\" content=\"%d\" />\n", absint( $meta['image_height'] ) );
			}
		}

		if ( is_singular( 'post' ) ) {
			$post = get_queried_object();
			if ( $post instanceof WP_Post ) {
				printf( "<meta property=\"article:published_time\" content=\"%s\" />\n", esc_attr( get_the_date( DATE_W3C, $post ) ) );
				printf( "<meta property=\"article:modified_time\" content=\"%s\" />\n", esc_attr( get_the_modified_date( DATE_W3C, $post ) ) );
			}
		}

		// Twitter Card.
		echo "<meta name=\"twitter:card\" content=\"summary_large_image\" />\n";
		printf( "<meta name=\"twitter:title\" content=\"%s\" />\n", esc_attr( $meta['og_title'] ) );
		if ( ! empty( $meta['description'] ) ) {
			printf( "<meta name=\"twitter:description\" content=\"%s\" />\n", esc_attr( $meta['description'] ) );
		}
		if ( ! empty( $meta['image'] ) ) {
			printf( "<meta name=\"twitter:image\" content=\"%s\" />\n", esc_url( $meta['image'] ) );
		}

		if ( is_front_page() ) {
			$webmaster_tools = [
				'google_verify' => 'google-site-verification',
				'bing_verify'   => 'msvalidate.01',
				'baidu_verify'  => 'baidu-site-verification',
				'yandex_verify' => 'yandex-verification',
			];
			foreach ( $webmaster_tools as $opt_key => $meta_name ) {
				if ( ! empty( $settings[ $opt_key ] ) ) {
					printf( "<meta name=\"%s\" content=\"%s\" />\n", esc_attr( $meta_name ), esc_attr( trim( $settings[ $opt_key ] ) ) );
				}
			}
		}

		echo "<!-- /Opinikoe SEO -->\n\n";
	}

	/**
	 * Resolve meta values for the current request.
	 *
	 * @return array
	 */
	private function resolve_current_meta() {
		$settings  = get_option( 'opinikoe_seo_settings', [] );
		$title     = wp_get_document_title();
		$og_title  = $title;
		$desc      = get_bloginfo( 'description' );
		$og_type   = 'website';
		$image        = ! empty( $settings['default_og_image'] ) ? $settings['default_og_image'] : '';
		$image_width  = 0;
		$image_height = 0;
		$canonical    = '';

		// Build global robots directives from Global Meta settings.
		$base_robots = isset( $settings['global_robots'] ) && is_array( $settings['global_robots'] ) ? $settings['global_robots'] : [ 'index' ];
		if ( ! in_array( 'nofollow', $base_robots, true ) ) {
			$base_robots[] = 'follow';
		}
		$max_snippet = isset( $settings['max_snippet'] ) ? (string) intval( $settings['max_snippet'] ) : '-1';
		$max_video   = isset( $settings['max_video_preview'] ) ? (string) intval( $settings['max_video_preview'] ) : '-1';
		$max_image   = ! empty( $settings['max_image_preview'] ) ? $settings['max_image_preview'] : 'large';

		$robots_parts = array_merge(
			$base_robots,
			[
				'max-snippet:' . $max_snippet,
				'max-image-preview:' . $max_image,
				'max-video-preview:' . $max_video,
			]
		);
		$robots       = implode( ', ', array_unique( array_map( 'sanitize_text_field', $robots_parts ) ) );

		if ( is_singular() ) {
			$post_id = get_queried_object_id();
			$post    = get_post( $post_id );
			$is_page = ( $post && 'page' === $post->post_type );
			$og_type = ( $post && 'post' === $post->post_type ) ? 'article' : 'website';

			$custom_desc = Opinikoe_SEO_Migrator::get_meta( $post_id, '_opinikoe_seo_description' );
			$auto_desc   = '';
			if ( $post ) {
				$raw_text  = has_excerpt( $post ) ? $post->post_excerpt : wp_strip_all_tags( strip_shortcodes( $post->post_content ) );
				$auto_desc = wp_trim_words( $raw_text, 25, '...' );
			}
			$resolved_desc = ! empty( $custom_desc ) ? $custom_desc : $auto_desc;
			$desc_tpl_key  = $is_page ? 'page_description_template' : 'post_description_template';
			if ( ! empty( $settings[ $desc_tpl_key ] ) ) {
				$desc = self::replace_vars(
					$settings[ $desc_tpl_key ],
					[
						'title'           => get_the_title( $post_id ),
						'seo_description' => $resolved_desc,
					]
				);
			} else {
				$desc = wp_strip_all_tags( $resolved_desc );
			}

			$custom_robots = Opinikoe_SEO_Migrator::get_meta( $post_id, '_opinikoe_seo_robots' );
			if ( ! empty( $custom_robots ) && is_array( $custom_robots ) ) {
				$merged = array_merge(
					$custom_robots,
					[
						'max-snippet:' . $max_snippet,
						'max-image-preview:' . $max_image,
						'max-video-preview:' . $max_video,
					]
				);
				$robots = implode( ', ', array_unique( array_map( 'sanitize_text_field', $merged ) ) );
			} elseif ( $is_page && ! empty( $settings['page_robots_noindex'] ) ) {
				$robots = 'noindex, follow';
			}

			$custom_canonical = Opinikoe_SEO_Migrator::get_meta( $post_id, '_opinikoe_seo_canonical' );
			$canonical        = ! empty( $custom_canonical ) ? $custom_canonical : get_permalink( $post_id );

			if ( has_post_thumbnail( $post_id ) ) {
				$thumb_id = get_post_thumbnail_id( $post_id );
				$img_data = wp_get_attachment_image_src( $thumb_id, 'large' );
				if ( is_array( $img_data ) ) {
					$image        = $img_data[0];
					$image_width  = (int) $img_data[1];
					$image_height = (int) $img_data[2];
				} else {
					$image = get_the_post_thumbnail_url( $post_id, 'large' );
				}
			}
		} elseif ( is_home() || is_front_page() ) {
			$canonical = home_url( '/' );
			if ( ! empty( $settings['homepage_description'] ) ) {
				$desc = self::replace_vars( $settings['homepage_description'] );
			}
			if ( ! empty( $settings['homepage_og_title'] ) ) {
				$og_title = self::replace_vars( $settings['homepage_og_title'] );
			}
			if ( ! empty( $settings['homepage_robots_noindex'] ) ) {
				$robots = 'noindex, follow';
			}
		} elseif ( is_category() || is_tag() || is_tax() ) {
			$term = get_queried_object();
			if ( $term instanceof WP_Term ) {
				$custom_canonical = Opinikoe_SEO_Migrator::get_term_meta( $term->term_id, '_opinikoe_seo_canonical' );
				$canonical        = ! empty( $custom_canonical ) ? $custom_canonical : get_term_link( $term );

				$custom_desc = Opinikoe_SEO_Migrator::get_term_meta( $term->term_id, '_opinikoe_seo_description' );
				if ( ! empty( $custom_desc ) ) {
					$desc = self::replace_vars(
						$custom_desc,
						[
							'term'             => $term->name,
							'term_description' => $term->description,
						]
					);
				} elseif ( is_category() && ! empty( $settings['category_description_template'] ) ) {
					$desc = self::replace_vars(
						$settings['category_description_template'],
						[
							'term'             => $term->name,
							'term_description' => $term->description,
						]
					);
				} elseif ( ! empty( $term->description ) ) {
					$desc = wp_strip_all_tags( $term->description );
				}

				$custom_robots = Opinikoe_SEO_Migrator::get_term_meta( $term->term_id, '_opinikoe_seo_robots' );
				if ( ! empty( $custom_robots ) && is_array( $custom_robots ) ) {
					$robots = implode( ', ', array_map( 'sanitize_text_field', $custom_robots ) );
				} elseif ( is_category() && ! empty( $settings['category_robots_noindex'] ) ) {
					$robots = 'noindex, follow';
				} elseif ( ! empty( $settings['noindex_empty_archives'] ) && ( is_tag() || 0 === (int) $term->count ) ) {
					// Crawl-budget optimization: noindex thin tag/empty archives if enabled.
					$robots = 'noindex, follow';
				}
			}
		} elseif ( is_author() ) {
			if ( ! empty( $settings['noindex_author_archives'] ) ) {
				$robots = 'noindex, follow';
			}
		} elseif ( is_date() ) {
			if ( ! empty( $settings['noindex_date_archives'] ) ) {
				$robots = 'noindex, follow';
			}
		} elseif ( is_search() || is_404() ) {
			$robots = 'noindex, follow';
		}

		return [
			'title'        => $title,
			'og_title'     => $og_title,
			'description'  => $desc,
			'robots'       => $robots,
			'canonical'    => is_wp_error( $canonical ) ? '' : $canonical,
			'og_type'      => $og_type,
			'image'        => $image,
			'image_width'  => $image_width,
			'image_height' => $image_height,
		];
	}

	/**
	 * Render voluntary opt-in credit link in footer (default disabled).
	 */
	public function maybe_render_optin_credit() {
		if ( is_admin() || is_feed() ) {
			return;
		}
		$settings = get_option( 'opinikoe_seo_settings', [] );
		if ( empty( $settings['optin_credit_link'] ) ) {
			return;
		}
		echo '<div class="opinikoe-seo-credit" style="text-align:center;font-size:11px;opacity:0.75;padding:6px 12px;">'
			. esc_html__( 'SEO by', 'opinikoe-seo' ) . ' '
			. '<a href="' . esc_url( 'https://www.opinikoe.id/' ) . '" target="_blank" rel="nofollow noopener noreferrer">Opinikoe.id</a>'
			. "</div>\n";
	}
}

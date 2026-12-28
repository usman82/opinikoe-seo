<?php
/**
 * XML Sitemap Index & Sub-sitemaps (Posts, Pages, Categories, Tags, Images),
 * HTML Sitemap shortcode ([opinikoe_html_sitemap]), and AI-ready Robots.txt.
 */

defined( 'ABSPATH' ) || exit;

class Opinikoe_SEO_Sitemap {

	/**
	 * Constructor.
	 */
	public function __construct() {
		add_action( 'init', [ __CLASS__, 'register_rewrites' ] );
		add_action( 'wp_loaded', [ $this, 'disable_canonical_redirect' ] );
		add_action( 'template_redirect', [ $this, 'maybe_serve_sitemap' ] );
		add_filter( 'robots_txt', [ $this, 'filter_robots_txt' ], 20, 2 );
		add_shortcode( 'opinikoe_html_sitemap', [ $this, 'render_html_sitemap' ] );
		// Disable WP core sitemap to avoid duplicate endpoints.
		add_filter( 'wp_sitemaps_enabled', '__return_false' );
	}

	/**
	 * Register rewrite rules for /sitemap_index.xml and sub-sitemaps.
	 */
	public static function register_rewrites() {
		add_rewrite_rule( '^(?:sitemap_index|opinikoe-sitemap)\.xml$', 'index.php?opinikoe_sitemap=index', 'top' );
		add_rewrite_rule( '^(post|page|category|post_tag)-sitemap([0-9]*)\.xml$', 'index.php?opinikoe_sitemap=$matches[1]&opinikoe_sitemap_page=$matches[2]', 'top' );
		add_rewrite_tag( '%opinikoe_sitemap%', '([a-z_]+)' );
		add_rewrite_tag( '%opinikoe_sitemap_page%', '([0-9]*)' );
	}

	/**
	 * Prevent WordPress from adding a trailing slash (301 redirect) to XML sitemap URLs.
	 */
	public function disable_canonical_redirect() {
		if ( isset( $_SERVER['REQUEST_URI'] ) ) {
			$uri = sanitize_text_field( wp_unslash( $_SERVER['REQUEST_URI'] ) );
			if ( preg_match( '/\/(?:sitemap_index|opinikoe-sitemap|(?:post|page|category|post_tag)-sitemap[0-9]*)\.xml/i', $uri ) ) {
				remove_filter( 'template_redirect', 'redirect_canonical' );
			}
		}
	}

	/**
	 * Serve dynamic XML Sitemap Index or sub-sitemap.
	 */
	public function maybe_serve_sitemap() {
		$type = get_query_var( 'opinikoe_sitemap' );
		if ( empty( $type ) ) {
			return;
		}

		if ( ! headers_sent() ) {
			header( 'Content-Type: application/xml; charset=utf-8' );
			header( 'X-Robots-Tag: noindex, follow', true );
		}

		$settings = get_option( 'opinikoe_seo_settings', [] );
		$per_page = ! empty( $settings['sitemap_links_per_page'] ) ? max( 10, absint( $settings['sitemap_links_per_page'] ) ) : 200;
		$page     = max( 1, absint( get_query_var( 'opinikoe_sitemap_page' ) ) );

		if ( 'index' === $type ) {
			$this->output_sitemap_index( $settings, $per_page );
		} elseif ( in_array( $type, [ 'post', 'page' ], true ) ) {
			$this->output_post_sitemap( $type, $settings, $per_page, $page );
		} elseif ( in_array( $type, [ 'category', 'post_tag' ], true ) ) {
			$this->output_taxonomy_sitemap( $type, $settings, $per_page, $page );
		}
		exit;
	}

	/**
	 * Output <sitemapindex> XML.
	 *
	 * @param array $settings Plugin settings.
	 * @param int   $per_page Links per sitemap.
	 */
	private function output_sitemap_index( $settings, $per_page ) {
		echo '<?xml version="1.0" encoding="UTF-8"?>' . "\n";
		echo '<sitemapindex xmlns="http://www.sitemaps.org/schemas/sitemap/0.9">' . "\n";

		$sources = [];
		if ( ! isset( $settings['sitemap_include_posts'] ) || ! empty( $settings['sitemap_include_posts'] ) ) {
			$sources['post'] = (int) wp_count_posts( 'post' )->publish;
		}
		if ( ! isset( $settings['sitemap_include_pages'] ) || ! empty( $settings['sitemap_include_pages'] ) ) {
			$sources['page'] = (int) wp_count_posts( 'page' )->publish;
		}
		if ( ! isset( $settings['sitemap_include_categories'] ) || ! empty( $settings['sitemap_include_categories'] ) ) {
			$cat_count           = wp_count_terms( [ 'taxonomy' => 'category', 'hide_empty' => empty( $settings['sitemap_include_empty_terms'] ) ] );
			$sources['category'] = is_wp_error( $cat_count ) ? 0 : (int) $cat_count;
		}
		if ( ! empty( $settings['sitemap_include_tags'] ) ) {
			$tag_count           = wp_count_terms( [ 'taxonomy' => 'post_tag', 'hide_empty' => empty( $settings['sitemap_include_empty_terms'] ) ] );
			$sources['post_tag'] = is_wp_error( $tag_count ) ? 0 : (int) $tag_count;
		}

		foreach ( $sources as $slug => $total ) {
			if ( $total <= 0 ) {
				continue;
			}
			$pages = (int) ceil( $total / $per_page );
			for ( $i = 1; $i <= $pages; $i++ ) {
				$suffix = ( $i > 1 ) ? $i : '';
				echo "<sitemap>\n";
				echo '  <loc>' . esc_url( home_url( "/{$slug}-sitemap{$suffix}.xml" ) ) . "</loc>\n";
				echo "</sitemap>\n";
			}
		}

		echo '</sitemapindex>';
	}

	/**
	 * Output post/page sub-sitemap with optional <image:image> tags.
	 *
	 * @param string $post_type Post type.
	 * @param array  $settings  Plugin settings.
	 * @param int    $per_page  Links per sitemap.
	 * @param int    $page      Page number.
	 */
	private function output_post_sitemap( $post_type, $settings, $per_page, $page ) {
		$exclude_ids    = $this->parse_id_list( $settings['sitemap_exclude_posts'] ?? '' );
		$include_images = ! isset( $settings['sitemap_images'] ) || ! empty( $settings['sitemap_images'] );
		$include_thumb  = ! isset( $settings['sitemap_featured_images'] ) || ! empty( $settings['sitemap_featured_images'] );

		$args = [
			'post_type'      => $post_type,
			'post_status'    => 'publish',
			'posts_per_page' => $per_page,
			'paged'          => $page,
			'orderby'        => 'modified',
			'order'          => 'DESC',
			'no_found_rows'  => true,
		];
		if ( ! empty( $exclude_ids ) ) {
			$args['post__not_in'] = $exclude_ids;
		}

		$posts = get_posts( $args );

		echo '<?xml version="1.0" encoding="UTF-8"?>' . "\n";
		echo '<urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9" xmlns:image="http://www.google.com/schemas/sitemap-image/1.1">' . "\n";

		if ( 'post' === $post_type && 1 === $page ) {
			echo "<url>\n  <loc>" . esc_url( home_url( '/' ) ) . "</loc>\n  <changefreq>daily</changefreq>\n  <priority>1.0</priority>\n</url>\n";
		}

		foreach ( $posts as $post ) {
			$robots = Opinikoe_SEO_Migrator::get_meta( $post->ID, '_opinikoe_seo_robots' );
			if ( is_array( $robots ) && in_array( 'noindex', $robots, true ) ) {
				continue;
			}
			$is_pillar = (bool) Opinikoe_SEO_Migrator::get_meta( $post->ID, '_opinikoe_pillar_content' );
			$priority  = $is_pillar ? '0.9' : ( 'post' === $post_type ? '0.8' : '0.6' );

			echo "<url>\n";
			echo '  <loc>' . esc_url( get_permalink( $post ) ) . "</loc>\n";
			echo '  <lastmod>' . esc_html( get_the_modified_date( 'c', $post ) ) . "</lastmod>\n";
			echo '  <priority>' . esc_html( $priority ) . "</priority>\n";

			if ( $include_images ) {
				$imgs = [];
				if ( $include_thumb && has_post_thumbnail( $post->ID ) ) {
					$imgs[] = get_the_post_thumbnail_url( $post->ID, 'full' );
				}
				if ( preg_match_all( '/<img[^>]+src=["\']([^"\']+)["\']/i', $post->post_content, $m ) ) {
					foreach ( $m[1] as $src ) {
						$imgs[] = ( 0 === strpos( $src, '/' ) && 0 !== strpos( $src, '//' ) ) ? home_url( $src ) : $src;
					}
				}
				foreach ( array_unique( array_filter( $imgs ) ) as $img_url ) {
					echo '  <image:image><image:loc>' . esc_url( $img_url ) . "</image:loc></image:image>\n";
				}
			}

			echo "</url>\n";
		}

		echo '</urlset>';
	}

	/**
	 * Output taxonomy (category/tag) sub-sitemap.
	 *
	 * @param string $taxonomy Taxonomy slug.
	 * @param array  $settings Plugin settings.
	 * @param int    $per_page Links per sitemap.
	 * @param int    $page     Page number.
	 */
	private function output_taxonomy_sitemap( $taxonomy, $settings, $per_page, $page ) {
		$exclude_ids = $this->parse_id_list( $settings['sitemap_exclude_terms'] ?? '' );
		$terms       = get_terms(
			[
				'taxonomy'   => $taxonomy,
				'hide_empty' => empty( $settings['sitemap_include_empty_terms'] ),
				'number'     => $per_page,
				'offset'     => ( $page - 1 ) * $per_page,
				'exclude'    => $exclude_ids,
			]
		);

		echo '<?xml version="1.0" encoding="UTF-8"?>' . "\n";
		echo '<urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9">' . "\n";

		if ( ! is_wp_error( $terms ) && ! empty( $terms ) ) {
			foreach ( $terms as $term ) {
				$link = get_term_link( $term );
				if ( is_wp_error( $link ) ) {
					continue;
				}
				echo "<url>\n";
				echo '  <loc>' . esc_url( $link ) . "</loc>\n";
				echo "  <priority>0.6</priority>\n";
				echo "</url>\n";
			}
		}

		echo '</urlset>';
	}

	/**
	 * Render [opinikoe_html_sitemap] shortcode.
	 *
	 * @return string
	 */
	public function render_html_sitemap() {
		$settings = get_option( 'opinikoe_seo_settings', [] );
		if ( isset( $settings['html_sitemap_enabled'] ) && empty( $settings['html_sitemap_enabled'] ) ) {
			return '';
		}

		$show_dates = ! isset( $settings['html_sitemap_show_dates'] ) || ! empty( $settings['html_sitemap_show_dates'] );
		$out        = '<div class="opinikoe-html-sitemap">';

		if ( ! isset( $settings['sitemap_include_categories'] ) || ! empty( $settings['sitemap_include_categories'] ) ) {
			$cats = get_categories( [ 'hide_empty' => true ] );
			if ( ! empty( $cats ) ) {
				$out .= '<h3>' . esc_html__( 'Kategori', 'opinikoe-seo' ) . '</h3><ul>';
				foreach ( $cats as $cat ) {
					$out .= '<li><a href="' . esc_url( get_category_link( $cat->term_id ) ) . '">' . esc_html( $cat->name ) . '</a></li>';
				}
				$out .= '</ul>';
			}
		}

		if ( ! isset( $settings['sitemap_include_posts'] ) || ! empty( $settings['sitemap_include_posts'] ) ) {
			$posts = get_posts( [ 'post_type' => 'post', 'post_status' => 'publish', 'posts_per_page' => 200, 'orderby' => 'date', 'order' => 'DESC' ] );
			if ( ! empty( $posts ) ) {
				$out .= '<h3>' . esc_html__( 'Artikel', 'opinikoe-seo' ) . '</h3><ul>';
				foreach ( $posts as $p ) {
					$date = $show_dates ? ' <small>(' . esc_html( get_the_date( '', $p ) ) . ')</small>' : '';
					$out .= '<li><a href="' . esc_url( get_permalink( $p ) ) . '">' . esc_html( get_the_title( $p ) ) . '</a>' . $date . '</li>';
				}
				$out .= '</ul>';
			}
		}

		if ( ! isset( $settings['sitemap_include_pages'] ) || ! empty( $settings['sitemap_include_pages'] ) ) {
			$pages = get_posts( [ 'post_type' => 'page', 'post_status' => 'publish', 'posts_per_page' => 100, 'orderby' => 'title', 'order' => 'ASC' ] );
			if ( ! empty( $pages ) ) {
				$out .= '<h3>' . esc_html__( 'Halaman', 'opinikoe-seo' ) . '</h3><ul>';
				foreach ( $pages as $pg ) {
					$out .= '<li><a href="' . esc_url( get_permalink( $pg ) ) . '">' . esc_html( get_the_title( $pg ) ) . '</a></li>';
				}
				$out .= '</ul>';
			}
		}

		return $out . '</div>';
	}

	/**
	 * Parse comma-separated IDs into integer array.
	 *
	 * @param string $raw Raw comma-separated IDs.
	 * @return array
	 */
	private function parse_id_list( $raw ) {
		if ( empty( $raw ) ) {
			return [];
		}
		return array_values( array_filter( array_map( 'absint', explode( ',', $raw ) ) ) );
	}

	/**
	 * Customize robots.txt with AI crawler policies and sitemap link.
	 *
	 * @param string $output Default robots.txt.
	 * @param bool   $public Site visibility.
	 * @return string
	 */
	public function filter_robots_txt( $output, $public ) {
		if ( ! $public ) {
			return $output;
		}

		$settings = get_option( 'opinikoe_seo_settings', [] );
		if ( ! empty( $settings['custom_robots_txt'] ) ) {
			return sanitize_textarea_field( $settings['custom_robots_txt'] ) . "\n";
		}

		$policy = ! empty( $settings['ai_crawler_policy'] ) ? $settings['ai_crawler_policy'] : 'allow_google_block_scrapers';

		$lines = [
			'User-agent: *',
			'Disallow: /wp-admin/',
			'Allow: /wp-admin/admin-ajax.php',
			'',
		];

		if ( 'allow_google_block_scrapers' === $policy ) {
			$lines[] = '# Izinkan Google Search & AI Overviews, blokir scraper AI pihak ketiga';
			$lines[] = 'User-agent: Googlebot';
			$lines[] = 'Allow: /';
			$lines[] = '';
			$lines[] = 'User-agent: GPTBot';
			$lines[] = 'Disallow: /';
			$lines[] = '';
			$lines[] = 'User-agent: CCBot';
			$lines[] = 'Disallow: /';
			$lines[] = '';
		} elseif ( 'block_all_ai' === $policy ) {
			$lines[] = '# Blokir semua AI training crawlers termasuk Google-Extended';
			$lines[] = 'User-agent: Google-Extended';
			$lines[] = 'Disallow: /';
			$lines[] = '';
			$lines[] = 'User-agent: GPTBot';
			$lines[] = 'Disallow: /';
			$lines[] = '';
			$lines[] = 'User-agent: CCBot';
			$lines[] = 'Disallow: /';
			$lines[] = '';
		}

		$lines[] = 'Sitemap: ' . esc_url_raw( home_url( '/sitemap_index.xml' ) );

		return implode( "\n", $lines ) . "\n";
	}
}

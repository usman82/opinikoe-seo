<?php
/**
 * LLMs.txt Markdown endpoint (/llms.txt) modeled after Rank Math's llms module,
 * enhanced to prioritize Pillar Content for AI retrieval engines.
 */

defined( 'ABSPATH' ) || exit;

class Opinikoe_SEO_LLMS_Txt {

	/**
	 * Constructor.
	 */
	public function __construct() {
		add_action( 'init', [ __CLASS__, 'register_rewrites' ] );
		add_action( 'wp_loaded', [ $this, 'disable_canonical_redirect' ] );
		add_action( 'template_redirect', [ $this, 'maybe_serve_llms_txt' ] );
	}

	/**
	 * Register /llms.txt rewrite rule.
	 */
	public static function register_rewrites() {
		add_rewrite_rule( '^llms\.txt$', 'index.php?opinikoe_llms_txt=1', 'top' );
		add_rewrite_tag( '%opinikoe_llms_txt%', '1' );
	}

	/**
	 * Prevent WordPress from adding a trailing slash to /llms.txt.
	 */
	public function disable_canonical_redirect() {
		if ( isset( $_SERVER['REQUEST_URI'] ) && false !== strpos( sanitize_text_field( wp_unslash( $_SERVER['REQUEST_URI'] ) ), '/llms.txt' ) ) {
			remove_filter( 'template_redirect', 'redirect_canonical' );
		}
	}

	/**
	 * Output Markdown /llms.txt index.
	 */
	public function maybe_serve_llms_txt() {
		if ( 1 !== (int) get_query_var( 'opinikoe_llms_txt' ) ) {
			return;
		}

		if ( ! headers_sent() ) {
			header( 'Content-Type: text/plain; charset=utf-8' );
			header( 'X-Robots-Tag: noindex, nofollow', true );
		}

		$settings = get_option( 'opinikoe_seo_settings', [] );
		$name     = ! empty( $settings['site_name'] ) ? $settings['site_name'] : get_bloginfo( 'name' );
		$summary  = ! empty( $settings['llms_summary'] ) ? $settings['llms_summary'] : get_bloginfo( 'description' );
		$limit    = ! empty( $settings['llms_limit'] ) ? absint( $settings['llms_limit'] ) : 50;

		echo '# ' . esc_html( $name ) . "\n\n";
		if ( ! empty( $summary ) ) {
			echo '> ' . esc_html( wp_strip_all_tags( $summary ) ) . "\n\n";
		}

		echo "## Sitemaps\n";
		echo '- [XML Sitemap](' . esc_url_raw( home_url( '/sitemap_index.xml' ) ) . "): Semua halaman dan artikel yang dapat diindeks.\n\n";

		// Pillar Content section first (GEO/Topical Authority boost).
		$pillars = get_posts(
			[
				'post_type'      => 'post',
				'post_status'    => 'publish',
				'posts_per_page' => 20,
				'meta_key'       => '_opinikoe_pillar_content',
				'meta_value'     => '1',
				'no_found_rows'  => true,
			]
		);

		if ( ! empty( $pillars ) ) {
			$pillar_lines = [];
			foreach ( $pillars as $p ) {
				$robots = Opinikoe_SEO_Migrator::get_meta( $p->ID, '_opinikoe_seo_robots' );
				if ( is_array( $robots ) && in_array( 'noindex', $robots, true ) ) {
					continue;
				}
				$title = preg_replace( '/[\r\n]+/', ' ', wp_strip_all_tags( html_entity_decode( get_the_title( $p ), ENT_QUOTES, 'UTF-8' ) ) );
				$desc  = Opinikoe_SEO_Migrator::get_meta( $p->ID, '_opinikoe_seo_description' );
				$line  = '- [' . $title . '](' . esc_url_raw( get_permalink( $p ) ) . ')';
				if ( ! empty( $desc ) ) {
					$line .= ': ' . preg_replace( '/[\r\n]+/', ' ', wp_strip_all_tags( $desc ) );
				}
				$pillar_lines[] = $line;
			}
			if ( ! empty( $pillar_lines ) ) {
				echo "## Pillar Content\n" . implode( "\n", $pillar_lines ) . "\n\n"; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
			}
		}

		// Recent Articles.
		$recent = get_posts(
			[
				'post_type'      => 'post',
				'post_status'    => 'publish',
				'posts_per_page' => $limit,
				'no_found_rows'  => true,
			]
		);

		if ( ! empty( $recent ) ) {
			echo "## Artikel Terbaru\n";
			foreach ( $recent as $p ) {
				$robots = Opinikoe_SEO_Migrator::get_meta( $p->ID, '_opinikoe_seo_robots' );
				if ( is_array( $robots ) && in_array( 'noindex', $robots, true ) ) {
					continue;
				}
				$title = preg_replace( '/[\r\n]+/', ' ', wp_strip_all_tags( html_entity_decode( get_the_title( $p ), ENT_QUOTES, 'UTF-8' ) ) );
				echo '- [' . $title . '](' . esc_url_raw( get_permalink( $p ) ) . ")\n"; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
			}
		}

		exit;
	}
}

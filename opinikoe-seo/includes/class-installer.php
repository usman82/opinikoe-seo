<?php
/**
 * Plugin installer: creates custom tables for Redirections & 404 Monitor.
 */

defined( 'ABSPATH' ) || exit;

class Opinikoe_SEO_Installer {

	/**
	 * Run on plugin activation.
	 */
	public static function activate() {
		global $wpdb;

		require_once ABSPATH . 'wp-admin/includes/upgrade.php';
		$charset_collate = $wpdb->get_charset_collate();

		$redirections_table = $wpdb->prefix . 'opinikoe_redirections';
		$logs_404_table     = $wpdb->prefix . 'opinikoe_404_logs';

		$sql_redirections = "CREATE TABLE {$redirections_table} (
			id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
			source_url varchar(500) NOT NULL,
			target_url varchar(500) NOT NULL DEFAULT '',
			status_code smallint(4) unsigned NOT NULL DEFAULT 301,
			hits bigint(20) unsigned NOT NULL DEFAULT 0,
			status varchar(20) NOT NULL DEFAULT 'active',
			created_at datetime NOT NULL DEFAULT CURRENT_TIMESTAMP,
			PRIMARY KEY  (id),
			KEY source_url (source_url(191)),
			KEY status (status)
		) {$charset_collate};";

		$sql_404 = "CREATE TABLE {$logs_404_table} (
			id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
			uri varchar(500) NOT NULL,
			user_agent varchar(255) NOT NULL DEFAULT '',
			referer varchar(500) NOT NULL DEFAULT '',
			hits bigint(20) unsigned NOT NULL DEFAULT 1,
			last_accessed datetime NOT NULL DEFAULT CURRENT_TIMESTAMP,
			PRIMARY KEY  (id),
			KEY uri (uri(191))
		) {$charset_collate};";

		dbDelta( $sql_redirections );
		dbDelta( $sql_404 );

		if ( false === get_option( 'opinikoe_seo_modules' ) ) {
			add_option( 'opinikoe_seo_modules', Opinikoe_SEO::default_modules() );
		}

		if ( false === get_option( 'opinikoe_seo_settings' ) ) {
			add_option(
				'opinikoe_seo_settings',
				[
					'site_name'                     => get_bloginfo( 'name' ),
					'website_alternate_name'        => '',
					'knowledgegraph_type'           => 'Organization',
					'knowledgegraph_name'           => get_bloginfo( 'name' ),
					'knowledgegraph_logo'           => '',
					'title_separator'               => '–',
					'default_schema_type'           => 'Article',
					'page_schema_type'              => 'none',
					'global_robots'                 => [ 'index' ],
					'max_snippet'                   => '-1',
					'max_video_preview'             => '-1',
					'max_image_preview'             => 'large',
					'noindex_empty_archives'        => 1,
					'noindex_author_archives'       => 0,
					'noindex_date_archives'         => 1,
					'homepage_title'                => '%sitename% %sep% %sitedesc%',
					'homepage_description'          => get_bloginfo( 'description' ),
					'homepage_og_title'             => '',
					'homepage_robots_noindex'       => 0,
					'post_title_template'           => '%title% %sep% %sitename%',
					'post_description_template'     => '%seo_description%',
					'page_title_template'           => '%title% %sep% %sitename%',
					'page_description_template'     => '%seo_description%',
					'page_robots_noindex'           => 0,
					'category_title_template'       => '%term% %sep% %sitename%',
					'category_description_template' => '%term_description%',
					'category_robots_noindex'       => 0,
					'default_og_image'              => '',
					'llms_summary'                  => get_bloginfo( 'description' ),
					'llms_limit'                    => 50,
					'ai_crawler_policy'             => 'allow_google_block_scrapers',
					'custom_robots_txt'             => '',
					'auto_image_alt'                => 1,
					'strip_category_base'           => 0,
					'redirect_attachments'          => 1,
					'redirect_orphan_attachments'   => home_url( '/' ),
					'auto_post_redirect'            => 1,
					'block_404_scanners'            => 1,
					'indexnow_enabled'              => 1,
					'optin_credit_link'             => 0,
					'nofollow_external_links'       => 0,
					'google_verify'                 => '',
					'bing_verify'                   => '',
					'baidu_verify'                  => '',
					'yandex_verify'                 => '',
					'sitemap_links_per_page'        => 200,
					'sitemap_images'                => 1,
					'sitemap_featured_images'       => 1,
					'sitemap_include_posts'         => 1,
					'sitemap_include_pages'         => 1,
					'sitemap_include_categories'    => 1,
					'sitemap_include_tags'          => 0,
					'sitemap_include_empty_terms'   => 0,
					'sitemap_exclude_posts'         => '',
					'sitemap_exclude_terms'         => '',
					'html_sitemap_enabled'          => 1,
					'html_sitemap_show_dates'       => 1,
					'social_share_auto'             => 1,
					'social_share_platforms'        => [ 'whatsapp', 'telegram', 'facebook', 'linkedin', 'x' ],
					'ai_enabled'                    => 0,
					'ai_provider'                   => 'gemini',
					'ai_model'                      => 'gemini-2.5-flash',
					'ai_custom_model'               => '',
					'ai_api_key'                    => '',
					'ai_cf_account_id'              => '',
				]
			);
		}

		// Auto-import existing Rank Math data non-destructively on first activation.
		if ( false === get_option( 'opinikoe_seo_migrated_rankmath' ) ) {
			$stats = Opinikoe_SEO_Migrator::import_from_rank_math();
			update_option( 'opinikoe_seo_migrated_rankmath', $stats );
		}

		// Register rewrite rules and flush once.
		Opinikoe_SEO_Sitemap::register_rewrites();
		Opinikoe_SEO_LLMS_Txt::register_rewrites();
		flush_rewrite_rules();
	}

	/**
	 * Run on plugin deactivation.
	 */
	public static function deactivate() {
		flush_rewrite_rules();
	}
}

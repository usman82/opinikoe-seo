<?php
/**
 * Migrator & Fallback Reader for Rank Math SEO (and Yoast SEO) data.
 * Non-destructive: copies existing post meta & redirections without deleting source data.
 */

defined( 'ABSPATH' ) || exit;

class Opinikoe_SEO_Migrator {

	/**
	 * Mapping of Opinikoe meta keys => Rank Math meta keys.
	 *
	 * @var array
	 */
	public static $meta_map = [
		'_opinikoe_seo_title'       => 'rank_math_title',
		'_opinikoe_seo_description' => 'rank_math_description',
		'_opinikoe_focus_keyword'   => 'rank_math_focus_keyword',
		'_opinikoe_seo_robots'      => 'rank_math_robots',
		'_opinikoe_seo_canonical'   => 'rank_math_canonical_url',
		'_opinikoe_pillar_content'  => 'rank_math_pillar_content',
	];

	/**
	 * Read Opinikoe post meta with automatic fallback to Rank Math meta if not yet migrated.
	 *
	 * @param int    $post_id      Post ID.
	 * @param string $opinikoe_key Opinikoe meta key.
	 * @return mixed
	 */
	public static function get_meta( $post_id, $opinikoe_key ) {
		$val = get_post_meta( $post_id, $opinikoe_key, true );
		if ( ! empty( $val ) ) {
			return $val;
		}

		if ( isset( self::$meta_map[ $opinikoe_key ] ) ) {
			$rm_val = get_post_meta( $post_id, self::$meta_map[ $opinikoe_key ], true );
			if ( ! empty( $rm_val ) ) {
				return $rm_val;
			}
		}

		return '';
	}

	/**
	 * Read Opinikoe term meta with automatic fallback to Rank Math term meta.
	 *
	 * @param int    $term_id      Term ID.
	 * @param string $opinikoe_key Opinikoe meta key.
	 * @return mixed
	 */
	public static function get_term_meta( $term_id, $opinikoe_key ) {
		$val = get_term_meta( $term_id, $opinikoe_key, true );
		if ( ! empty( $val ) ) {
			return $val;
		}

		if ( isset( self::$meta_map[ $opinikoe_key ] ) ) {
			$rm_val = get_term_meta( $term_id, self::$meta_map[ $opinikoe_key ], true );
			if ( ! empty( $rm_val ) ) {
				return $rm_val;
			}
		}

		return '';
	}

	/**
	 * Detect how many Rank Math records exist in the database.
	 *
	 * @return array
	 */
	public static function detect_rank_math_data() {
		global $wpdb;

		$postmeta_count = (int) $wpdb->get_var(
			"SELECT COUNT(DISTINCT post_id) FROM {$wpdb->postmeta} WHERE meta_key LIKE 'rank_math_%'"
		);

		$rm_redirects_table = $wpdb->prefix . 'rank_math_redirections';
		$redirects_count    = 0;
		if ( $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $rm_redirects_table ) ) === $rm_redirects_table ) {
			$redirects_count = (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$rm_redirects_table} WHERE status = 'active'" ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		}

		return [
			'posts_with_meta' => $postmeta_count,
			'redirections'    => $redirects_count,
		];
	}

	/**
	 * Run idempotent import from Rank Math postmeta and redirections table.
	 *
	 * @return array Import summary counts.
	 */
	public static function import_from_rank_math() {
		global $wpdb;

		$posts_migrated     = 0;
		$redirects_migrated = 0;

		// 1. Migrate postmeta.
		$post_ids = $wpdb->get_col(
			"SELECT DISTINCT post_id FROM {$wpdb->postmeta} WHERE meta_key IN ('rank_math_title','rank_math_description','rank_math_focus_keyword','rank_math_robots','rank_math_canonical_url','rank_math_pillar_content')"
		);

		foreach ( $post_ids as $post_id ) {
			$post_id = (int) $post_id;
			$updated = false;

			foreach ( self::$meta_map as $opinikoe_key => $rm_key ) {
				$existing = get_post_meta( $post_id, $opinikoe_key, true );
				if ( ! empty( $existing ) ) {
					continue;
				}
				$rm_val = get_post_meta( $post_id, $rm_key, true );
				if ( ! empty( $rm_val ) ) {
					update_post_meta( $post_id, $opinikoe_key, $rm_val );
					$updated = true;
				}
			}

			if ( $updated ) {
				$posts_migrated++;
			}
		}

		// 1b. Migrate termmeta (categories & tags).
		$term_ids = $wpdb->get_col(
			"SELECT DISTINCT term_id FROM {$wpdb->termmeta} WHERE meta_key IN ('rank_math_title','rank_math_description','rank_math_focus_keyword','rank_math_robots','rank_math_canonical_url')"
		);
		foreach ( $term_ids as $term_id ) {
			$term_id = (int) $term_id;
			foreach ( self::$meta_map as $opinikoe_key => $rm_key ) {
				if ( ! empty( get_term_meta( $term_id, $opinikoe_key, true ) ) ) {
					continue;
				}
				$rm_val = get_term_meta( $term_id, $rm_key, true );
				if ( ! empty( $rm_val ) ) {
					update_term_meta( $term_id, $opinikoe_key, $rm_val );
				}
			}
		}

		// 2. Migrate redirections.
		$rm_table       = $wpdb->prefix . 'rank_math_redirections';
		$opinikoe_table = $wpdb->prefix . 'opinikoe_redirections';

		if ( $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $rm_table ) ) === $rm_table ) {
			$rows = $wpdb->get_results( "SELECT sources, url_to, header_code, hits FROM {$rm_table} WHERE status = 'active'" ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
			foreach ( $rows as $row ) {
				$sources = is_serialized( $row->sources )
					? unserialize( trim( $row->sources ), [ 'allowed_classes' => false ] ) // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.serialize_unserialize
					: $row->sources;
				if ( ! is_array( $sources ) ) {
					continue;
				}
				foreach ( $sources as $src ) {
					$pattern = isset( $src['pattern'] ) ? '/' . ltrim( sanitize_text_field( $src['pattern'] ), '/' ) : '';
					if ( empty( $pattern ) ) {
						continue;
					}
					$exists = $wpdb->get_var(
						$wpdb->prepare( "SELECT id FROM {$opinikoe_table} WHERE source_url = %s LIMIT 1", $pattern ) // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
					);
					if ( $exists ) {
						continue;
					}
					$wpdb->insert(
						$opinikoe_table,
						[
							'source_url'  => $pattern,
							'target_url'  => esc_url_raw( $row->url_to ),
							'status_code' => absint( $row->header_code ) ?: 301,
							'hits'        => absint( $row->hits ),
							'status'      => 'active',
						],
						[ '%s', '%s', '%d', '%d', '%s' ]
					);
					$redirects_migrated++;
				}
			}
		}

		$options_migrated = self::import_global_options();

		return [
			'posts_migrated'     => $posts_migrated,
			'redirects_migrated' => $redirects_migrated,
			'options_migrated'   => $options_migrated,
		];
	}

	/**
	 * Import global Titles, Meta, and Knowledge Graph settings from Rank Math wp_options.
	 *
	 * @return int Number of global options imported.
	 */
	public static function import_global_options() {
		$rm_titles = get_option( 'rank-math-options-titles', [] );
		if ( empty( $rm_titles ) || ! is_array( $rm_titles ) ) {
			return 0;
		}

		$settings = get_option( 'opinikoe_seo_settings', [] );
		$count    = 0;

		$string_map = [
			'website_name'           => 'site_name',
			'website_alternate_name' => 'website_alternate_name',
			'knowledgegraph_name'    => 'knowledgegraph_name',
			'homepage_title'         => 'homepage_title',
			'homepage_description'   => 'homepage_description',
			'homepage_facebook_title'=> 'homepage_og_title',
			'pt_post_title'          => 'post_title_template',
			'pt_post_description'    => 'post_description_template',
			'pt_page_title'          => 'page_title_template',
			'pt_page_description'    => 'page_description_template',
			'tax_category_title'     => 'category_title_template',
			'tax_category_description'=> 'category_description_template',
		];

		foreach ( $string_map as $rm_key => $our_key ) {
			if ( ! empty( $rm_titles[ $rm_key ] ) ) {
				$clean_val            = preg_replace( '/\{[a-f0-9]{64}\}/', '%', (string) $rm_titles[ $rm_key ] );
				$settings[ $our_key ] = sanitize_text_field( $clean_val );
				$count++;
			}
		}

		if ( ! empty( $rm_titles['knowledgegraph_logo'] ) ) {
			$settings['knowledgegraph_logo'] = esc_url_raw( $rm_titles['knowledgegraph_logo'], [ 'http', 'https' ] );
			$count++;
		}

		if ( ! empty( $rm_titles['knowledgegraph_type'] ) ) {
			$settings['knowledgegraph_type'] = ( 'person' === $rm_titles['knowledgegraph_type'] ) ? 'Person' : 'Organization';
			$count++;
		}

		if ( ! empty( $rm_titles['title_separator'] ) ) {
			$allowed_seps = [ '–', '-', '|', '•', '»', '/' ];
			$sep          = sanitize_text_field( $rm_titles['title_separator'] );
			if ( in_array( $sep, $allowed_seps, true ) ) {
				$settings['title_separator'] = $sep;
				$count++;
			}
		}

		if ( isset( $rm_titles['noindex_empty_taxonomies'] ) ) {
			$settings['noindex_empty_archives'] = ( 'on' === $rm_titles['noindex_empty_taxonomies'] || true === $rm_titles['noindex_empty_taxonomies'] ) ? 1 : 0;
			$count++;
		}

		update_option( 'opinikoe_seo_settings', $settings );

		// Also import General options (Links, Attachments, Webmaster Tools).
		$rm_general = get_option( 'rank-math-options-general', [] );
		if ( ! empty( $rm_general ) && is_array( $rm_general ) ) {
			$bool_map = [
				'strip_category_base'     => 'strip_category_base',
				'attachment_redirect_urls'=> 'redirect_attachments',
				'nofollow_external_links' => 'nofollow_external_links',
			];
			foreach ( $bool_map as $rm_key => $our_key ) {
				if ( isset( $rm_general[ $rm_key ] ) ) {
					$settings[ $our_key ] = ( 'on' === $rm_general[ $rm_key ] || true === $rm_general[ $rm_key ] ) ? 1 : 0;
					$count++;
				}
			}

			if ( ! empty( $rm_general['attachment_redirect_default'] ) ) {
				$settings['redirect_orphan_attachments'] = esc_url_raw( $rm_general['attachment_redirect_default'], [ 'http', 'https' ] );
				$count++;
			}

			foreach ( [ 'google_verify', 'bing_verify', 'baidu_verify', 'yandex_verify' ] as $wm_key ) {
				if ( ! empty( $rm_general[ $wm_key ] ) ) {
					$settings[ $wm_key ] = sanitize_text_field( $rm_general[ $wm_key ] );
					$count++;
				}
			}

			update_option( 'opinikoe_seo_settings', $settings );
		}

		// Also import Sitemap options from Rank Math.
		$rm_sitemap = get_option( 'rank-math-options-sitemap', [] );
		if ( ! empty( $rm_sitemap ) && is_array( $rm_sitemap ) ) {
			if ( ! empty( $rm_sitemap['items_per_page'] ) ) {
				$settings['sitemap_links_per_page'] = max( 10, min( 1000, absint( $rm_sitemap['items_per_page'] ) ) );
				$count++;
			}
			$sitemap_bools = [
				'include_images'          => 'sitemap_images',
				'include_featured_image'  => 'sitemap_featured_images',
				'pt_post_sitemap'         => 'sitemap_include_posts',
				'pt_page_sitemap'         => 'sitemap_include_pages',
				'tax_category_sitemap'    => 'sitemap_include_categories',
				'tax_post_tag_sitemap'    => 'sitemap_include_tags',
				'tax_category_empty_terms'=> 'sitemap_include_empty_terms',
				'html_sitemap'            => 'html_sitemap_enabled',
				'html_sitemap_show_dates' => 'html_sitemap_show_dates',
			];
			foreach ( $sitemap_bools as $rm_key => $our_key ) {
				if ( isset( $rm_sitemap[ $rm_key ] ) ) {
					$settings[ $our_key ] = ( 'on' === $rm_sitemap[ $rm_key ] || true === $rm_sitemap[ $rm_key ] ) ? 1 : 0;
					$count++;
				}
			}
			if ( ! empty( $rm_sitemap['exclude_posts'] ) ) {
				$settings['sitemap_exclude_posts'] = sanitize_text_field( $rm_sitemap['exclude_posts'] );
				$count++;
			}
			if ( ! empty( $rm_sitemap['exclude_terms'] ) ) {
				$settings['sitemap_exclude_terms'] = sanitize_text_field( $rm_sitemap['exclude_terms'] );
				$count++;
			}
			update_option( 'opinikoe_seo_settings', $settings );
		}

		return $count;
	}

	/**
	 * Supported external SEO/Redirection sources metadata.
	 *
	 * @return array
	 */
	public static function get_supported_sources() {
		return [
			'rankmath'    => 'Rank Math SEO',
			'yoast'       => 'Yoast SEO',
			'aioseo'      => 'All in One SEO (AIOSEO)',
			'seopress'    => 'SEOPress',
			'tsf'         => 'The SEO Framework',
			'slimseo'     => 'Slim SEO',
			'redirection' => 'Redirection (John Godley)',
		];
	}

	/**
	 * Detect all external SEO plugins & database footprints.
	 *
	 * @return array
	 */
	public static function detect_all_sources() {
		global $wpdb;

		$sources = [];

		// 1. Rank Math.
		$rm                    = self::detect_rank_math_data();
		$rm_opt                = ! empty( get_option( 'rank-math-options-titles', [] ) ) ? 1 : 0;
		$sources['rankmath']   = [
			'label'        => 'Rank Math SEO',
			'posts'        => $rm['posts_with_meta'],
			'redirections' => $rm['redirections'],
			'has_options'  => $rm_opt,
		];

		// 2. Yoast SEO.
		$yoast_posts  = (int) $wpdb->get_var( "SELECT COUNT(DISTINCT post_id) FROM {$wpdb->postmeta} WHERE meta_key LIKE '_yoast_wpseo_%'" );
		$yoast_redir  = get_option( 'wpseo-premium-redirects-base', [] );
		$yoast_opt    = ! empty( get_option( 'wpseo_titles', [] ) ) ? 1 : 0;
		$sources['yoast'] = [
			'label'        => 'Yoast SEO',
			'posts'        => $yoast_posts,
			'redirections' => is_array( $yoast_redir ) ? count( $yoast_redir ) : 0,
			'has_options'  => $yoast_opt,
		];

		// 3. All in One SEO (v4+ custom table & v3 postmeta).
		$aio_table = $wpdb->prefix . 'aioseo_posts';
		$aio_posts = 0;
		if ( $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $aio_table ) ) === $aio_table ) {
			$aio_posts = (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$aio_table}" ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		} else {
			$aio_posts = (int) $wpdb->get_var( "SELECT COUNT(DISTINCT post_id) FROM {$wpdb->postmeta} WHERE meta_key IN ('_aioseop_title','_aioseop_description','_aioseop_keywords')" );
		}
		$aio_redir_tbl = $wpdb->prefix . 'aioseo_redirects';
		$aio_redir     = 0;
		if ( $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $aio_redir_tbl ) ) === $aio_redir_tbl ) {
			$aio_redir = (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$aio_redir_tbl} WHERE enabled = 1" ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		}
		$sources['aioseo'] = [
			'label'        => 'All in One SEO (AIOSEO)',
			'posts'        => $aio_posts,
			'redirections' => $aio_redir,
			'has_options'  => ! empty( get_option( 'aioseo_options', '' ) ) ? 1 : 0,
		];

		// 4. SEOPress.
		$sp_posts  = (int) $wpdb->get_var( "SELECT COUNT(DISTINCT post_id) FROM {$wpdb->postmeta} WHERE meta_key LIKE '_seopress_%'" );
		$sp_redir  = (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$wpdb->posts} WHERE post_type = 'seopress_404' AND post_status = 'publish'" );
		$sources['seopress'] = [
			'label'        => 'SEOPress',
			'posts'        => $sp_posts,
			'redirections' => $sp_redir,
			'has_options'  => ! empty( get_option( 'seopress_titles_option_name', [] ) ) ? 1 : 0,
		];

		// 5. The SEO Framework.
		$tsf_posts = (int) $wpdb->get_var( "SELECT COUNT(DISTINCT post_id) FROM {$wpdb->postmeta} WHERE meta_key IN ('_genesis_title','_genesis_description','_genesis_canonical_uri','_genesis_noindex')" );
		$sources['tsf'] = [
			'label'        => 'The SEO Framework',
			'posts'        => $tsf_posts,
			'redirections' => 0,
			'has_options'  => ! empty( get_option( 'autodescription-site-settings', [] ) ) ? 1 : 0,
		];

		// 6. Slim SEO.
		$slim_posts = (int) $wpdb->get_var( "SELECT COUNT(DISTINCT post_id) FROM {$wpdb->postmeta} WHERE meta_key = 'slim_seo'" );
		$slim_redir = get_option( 'slim_seo_redirects', [] );
		$sources['slimseo'] = [
			'label'        => 'Slim SEO',
			'posts'        => $slim_posts,
			'redirections' => is_array( $slim_redir ) ? count( $slim_redir ) : 0,
			'has_options'  => ! empty( get_option( 'slim_seo', [] ) ) ? 1 : 0,
		];

		// 7. Redirection (John Godley).
		$red_tbl = $wpdb->prefix . 'redirection_items';
		$red_cnt = 0;
		if ( $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $red_tbl ) ) === $red_tbl ) {
			$red_cnt = (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$red_tbl} WHERE status = 'enabled'" ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		}
		$sources['redirection'] = [
			'label'        => 'Redirection (John Godley)',
			'posts'        => 0,
			'redirections' => $red_cnt,
			'has_options'  => 0,
		];

		return $sources;
	}

	/**
	 * Import from a specific supported SEO plugin source.
	 *
	 * @param string $source Source slug.
	 * @return array
	 */
	public static function import_from_source( $source ) {
		switch ( $source ) {
			case 'rankmath':
				return self::import_from_rank_math();
			case 'yoast':
				return self::import_from_yoast();
			case 'aioseo':
				return self::import_from_aioseo();
			case 'seopress':
				return self::import_from_seopress();
			case 'tsf':
				return self::import_from_tsf();
			case 'slimseo':
				return self::import_from_slimseo();
			case 'redirection':
				return self::import_from_redirection_plugin();
			default:
				return [ 'posts_migrated' => 0, 'redirects_migrated' => 0, 'options_migrated' => 0 ];
		}
	}

	/**
	 * Import from all detected external SEO plugins (used by Instant Setup).
	 *
	 * @return array Combined totals.
	 */
	public static function import_all_detected() {
		$totals  = [ 'posts_migrated' => 0, 'redirects_migrated' => 0, 'options_migrated' => 0 ];
		$sources = self::detect_all_sources();
		foreach ( $sources as $slug => $info ) {
			if ( $info['posts'] > 0 || $info['redirections'] > 0 || $info['has_options'] > 0 ) {
				$res = self::import_from_source( $slug );
				$totals['posts_migrated']     += (int) ( $res['posts_migrated'] ?? 0 );
				$totals['redirects_migrated'] += (int) ( $res['redirects_migrated'] ?? 0 );
				$totals['options_migrated']   += (int) ( $res['options_migrated'] ?? 0 );
			}
		}
		return $totals;
	}

	/**
	 * Normalize external SEO template tags into Opinikoe SEO %var% syntax.
	 *
	 * @param string $val Raw template string.
	 * @return string
	 */
	private static function normalize_template_vars( $val ) {
		$val = (string) $val;
		$map = [
			'%%title%%'         => '%title%',
			'%%sitename%%'      => '%sitename%',
			'%%sitedesc%%'      => '%sitedesc%',
			'%%sep%%'           => '%sep%',
			'%%term_title%%'    => '%term%',
			'%%term_description%%' => '%term_description%',
			'%%excerpt%%'       => '%seo_description%',
			'%%post_title%%'    => '%title%',
			'%%tagline%%'       => '%sitedesc%',
			'#post_title'       => '%title%',
			'#site_title'       => '%sitename%',
			'#tagline'          => '%sitedesc%',
			'#separator_sa'     => '%sep%',
			'#taxonomy_title'   => '%term%',
			'#taxonomy_description' => '%term_description%',
			'#post_excerpt'     => '%seo_description%',
		];
		$val = str_ireplace( array_keys( $map ), array_values( $map ), $val );
		return sanitize_text_field( $val );
	}

	/**
	 * Save post meta keys only if target Opinikoe key is currently empty.
	 *
	 * @param int   $post_id Post ID.
	 * @param array $fields  [ opinikoe_key => value ].
	 * @return bool True if at least one field was saved.
	 */
	private static function save_post_meta_if_empty( $post_id, $fields ) {
		$saved = false;
		foreach ( $fields as $k => $v ) {
			if ( '' === $v || null === $v || [] === $v ) {
				continue;
			}
			if ( empty( get_post_meta( $post_id, $k, true ) ) ) {
				update_post_meta( $post_id, $k, $v );
				$saved = true;
			}
		}
		return $saved;
	}

	/**
	 * Save term meta keys only if target Opinikoe key is currently empty.
	 *
	 * @param int   $term_id Term ID.
	 * @param array $fields  [ opinikoe_key => value ].
	 */
	private static function save_term_meta_if_empty( $term_id, $fields ) {
		foreach ( $fields as $k => $v ) {
			if ( '' === $v || null === $v || [] === $v ) {
				continue;
			}
			if ( empty( get_term_meta( $term_id, $k, true ) ) ) {
				update_term_meta( $term_id, $k, $v );
			}
		}
	}

	/**
	 * Insert redirect rule if source_url does not already exist.
	 *
	 * @param string $source_url Source path.
	 * @param string $target_url Target URL.
	 * @param int    $code       HTTP status code.
	 * @param int    $hits       Hit count.
	 * @return bool
	 */
	private static function insert_redirect_if_new( $source_url, $target_url, $code = 301, $hits = 0 ) {
		global $wpdb;
		$table   = $wpdb->prefix . 'opinikoe_redirections';
		$pattern = '/' . ltrim( sanitize_text_field( (string) $source_url ), '/' );
		if ( '/' === $pattern || '' === $pattern ) {
			return false;
		}
		$exists = $wpdb->get_var(
			$wpdb->prepare( "SELECT id FROM {$table} WHERE source_url = %s LIMIT 1", $pattern ) // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		);
		if ( $exists ) {
			return false;
		}
		$clean_code   = in_array( (int) $code, [ 301, 302, 307, 410 ], true ) ? (int) $code : 301;
		$clean_target = esc_url_raw( (string) $target_url, [ 'http', 'https' ] );
		if ( 410 !== $clean_code && '' === $clean_target ) {
			return false;
		}
		$wpdb->insert(
			$table,
			[
				'source_url'  => $pattern,
				'target_url'  => $clean_target,
				'status_code' => $clean_code,
				'hits'        => absint( $hits ),
				'status'      => 'active',
			],
			[ '%s', '%s', '%d', '%d', '%s' ]
		);
		return true;
	}

	/**
	 * Import from Yoast SEO (Free & Premium).
	 *
	 * @return array
	 */
	public static function import_from_yoast() {
		global $wpdb;
		$posts_migrated     = 0;
		$redirects_migrated = 0;
		$options_migrated   = 0;

		$post_ids = $wpdb->get_col(
			"SELECT DISTINCT post_id FROM {$wpdb->postmeta} WHERE meta_key IN ('_yoast_wpseo_title','_yoast_wpseo_metadesc','_yoast_wpseo_focuskw','_yoast_wpseo_canonical','_yoast_wpseo_meta-robots-noindex','_yoast_wpseo_meta-robots-nofollow','_yoast_wpseo_is_cornerstone')"
		);
		foreach ( $post_ids as $post_id ) {
			$post_id = (int) $post_id;
			$robots  = [];
			if ( '1' === (string) get_post_meta( $post_id, '_yoast_wpseo_meta-robots-noindex', true ) ) {
				$robots[] = 'noindex';
			}
			if ( '1' === (string) get_post_meta( $post_id, '_yoast_wpseo_meta-robots-nofollow', true ) ) {
				$robots[] = 'nofollow';
			}
			$fields = [
				'_opinikoe_seo_title'       => self::normalize_template_vars( get_post_meta( $post_id, '_yoast_wpseo_title', true ) ),
				'_opinikoe_seo_description' => self::normalize_template_vars( get_post_meta( $post_id, '_yoast_wpseo_metadesc', true ) ),
				'_opinikoe_focus_keyword'   => sanitize_text_field( (string) get_post_meta( $post_id, '_yoast_wpseo_focuskw', true ) ),
				'_opinikoe_seo_canonical'   => esc_url_raw( (string) get_post_meta( $post_id, '_yoast_wpseo_canonical', true ), [ 'http', 'https' ] ),
				'_opinikoe_seo_robots'      => $robots,
				'_opinikoe_pillar_content'  => ( '1' === (string) get_post_meta( $post_id, '_yoast_wpseo_is_cornerstone', true ) ) ? 'on' : '',
			];
			if ( self::save_post_meta_if_empty( $post_id, $fields ) ) {
				$posts_migrated++;
			}
		}

		// Term meta (Yoast stores taxonomy SEO in wpseo_taxonomy_meta option).
		$tax_meta = get_option( 'wpseo_taxonomy_meta', [] );
		if ( is_array( $tax_meta ) ) {
			foreach ( $tax_meta as $terms ) {
				if ( ! is_array( $terms ) ) {
					continue;
				}
				foreach ( $terms as $term_id => $meta ) {
					if ( ! is_array( $meta ) ) {
						continue;
					}
					$t_robots = ( ! empty( $meta['wpseo_noindex'] ) && 'noindex' === $meta['wpseo_noindex'] ) ? [ 'noindex' ] : [];
					self::save_term_meta_if_empty(
						(int) $term_id,
						[
							'_opinikoe_seo_title'       => self::normalize_template_vars( $meta['wpseo_title'] ?? '' ),
							'_opinikoe_seo_description' => self::normalize_template_vars( $meta['wpseo_desc'] ?? '' ),
							'_opinikoe_focus_keyword'   => sanitize_text_field( (string) ( $meta['wpseo_focuskw'] ?? '' ) ),
							'_opinikoe_seo_canonical'   => esc_url_raw( (string) ( $meta['wpseo_canonical'] ?? '' ), [ 'http', 'https' ] ),
							'_opinikoe_seo_robots'      => $t_robots,
						]
					);
				}
			}
		}

		// Yoast Premium redirects.
		$yoast_redirs = get_option( 'wpseo-premium-redirects-base', [] );
		if ( is_array( $yoast_redirs ) ) {
			foreach ( $yoast_redirs as $r ) {
				if ( ! empty( $r['origin'] ) && isset( $r['url'] ) ) {
					if ( self::insert_redirect_if_new( $r['origin'], $r['url'], (int) ( $r['type'] ?? 301 ) ) ) {
						$redirects_migrated++;
					}
				}
			}
		}

		// Global options.
		$yoast_titles = get_option( 'wpseo_titles', [] );
		$yoast_social = get_option( 'wpseo_social', [] );
		$settings     = get_option( 'opinikoe_seo_settings', [] );
		if ( is_array( $yoast_titles ) && ! empty( $yoast_titles ) ) {
			$map = [
				'website_name'                  => 'site_name',
				'company_name'                  => 'knowledgegraph_name',
				'title-home-wpseo'              => 'homepage_title',
				'metadesc-home-wpseo'           => 'homepage_description',
				'title-post'                    => 'post_title_template',
				'metadesc-post'                 => 'post_description_template',
				'title-page'                    => 'page_title_template',
				'metadesc-page'                 => 'page_description_template',
				'title-tax-category'            => 'category_title_template',
				'metadesc-tax-category'         => 'category_description_template',
			];
			foreach ( $map as $yk => $ok ) {
				if ( ! empty( $yoast_titles[ $yk ] ) ) {
					$settings[ $ok ] = self::normalize_template_vars( $yoast_titles[ $yk ] );
					$options_migrated++;
				}
			}
			if ( ! empty( $yoast_titles['company_logo'] ) ) {
				$settings['knowledgegraph_logo'] = esc_url_raw( $yoast_titles['company_logo'], [ 'http', 'https' ] );
				$options_migrated++;
			}
			if ( ! empty( $yoast_titles['company_or_person'] ) ) {
				$settings['knowledgegraph_type'] = ( 'person' === $yoast_titles['company_or_person'] ) ? 'Person' : 'Organization';
				$options_migrated++;
			}
		}
		if ( is_array( $yoast_social ) && ! empty( $yoast_social['og_default_image'] ) ) {
			$settings['default_og_image'] = esc_url_raw( $yoast_social['og_default_image'], [ 'http', 'https' ] );
			$options_migrated++;
		}
		if ( $options_migrated > 0 ) {
			update_option( 'opinikoe_seo_settings', $settings );
		}

		return compact( 'posts_migrated', 'redirects_migrated', 'options_migrated' );
	}

	/**
	 * Import from All in One SEO (AIOSEO v4+ custom tables & legacy v3 postmeta).
	 *
	 * @return array
	 */
	public static function import_from_aioseo() {
		global $wpdb;
		$posts_migrated     = 0;
		$redirects_migrated = 0;
		$options_migrated   = 0;

		$aio_table = $wpdb->prefix . 'aioseo_posts';
		if ( $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $aio_table ) ) === $aio_table ) {
			$rows = $wpdb->get_results( "SELECT post_id, title, description, canonical_url, keyphrases, robots_noindex, robots_nofollow, pillar_content FROM {$aio_table}" ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
			foreach ( $rows as $row ) {
				$kw = '';
				if ( ! empty( $row->keyphrases ) ) {
					$kp = json_decode( $row->keyphrases, true );
					if ( ! empty( $kp['focus']['keyphrase'] ) ) {
						$kw = sanitize_text_field( $kp['focus']['keyphrase'] );
					}
				}
				$robots = [];
				if ( ! empty( $row->robots_noindex ) ) {
					$robots[] = 'noindex';
				}
				if ( ! empty( $row->robots_nofollow ) ) {
					$robots[] = 'nofollow';
				}
				$fields = [
					'_opinikoe_seo_title'       => self::normalize_template_vars( (string) $row->title ),
					'_opinikoe_seo_description' => self::normalize_template_vars( (string) $row->description ),
					'_opinikoe_focus_keyword'   => $kw,
					'_opinikoe_seo_canonical'   => esc_url_raw( (string) $row->canonical_url, [ 'http', 'https' ] ),
					'_opinikoe_seo_robots'      => $robots,
					'_opinikoe_pillar_content'  => ! empty( $row->pillar_content ) ? 'on' : '',
				];
				if ( self::save_post_meta_if_empty( (int) $row->post_id, $fields ) ) {
					$posts_migrated++;
				}
			}
		} else {
			// Legacy AIOSEO v3 fallback.
			$post_ids = $wpdb->get_col( "SELECT DISTINCT post_id FROM {$wpdb->postmeta} WHERE meta_key IN ('_aioseop_title','_aioseop_description','_aioseop_keywords')" );
			foreach ( $post_ids as $post_id ) {
				$post_id = (int) $post_id;
				$fields  = [
					'_opinikoe_seo_title'       => sanitize_text_field( (string) get_post_meta( $post_id, '_aioseop_title', true ) ),
					'_opinikoe_seo_description' => sanitize_text_field( (string) get_post_meta( $post_id, '_aioseop_description', true ) ),
					'_opinikoe_focus_keyword'   => sanitize_text_field( (string) get_post_meta( $post_id, '_aioseop_keywords', true ) ),
				];
				if ( self::save_post_meta_if_empty( $post_id, $fields ) ) {
					$posts_migrated++;
				}
			}
		}

		// AIOSEO Redirections table (if Pro).
		$aio_redir = $wpdb->prefix . 'aioseo_redirects';
		if ( $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $aio_redir ) ) === $aio_redir ) {
			$r_rows = $wpdb->get_results( "SELECT source_url, target_url, type FROM {$aio_redir} WHERE enabled = 1" ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
			foreach ( $r_rows as $r ) {
				if ( self::insert_redirect_if_new( $r->source_url, $r->target_url, (int) $r->type ?: 301 ) ) {
					$redirects_migrated++;
				}
			}
		}

		// AIOSEO Global JSON options.
		$raw_opt = get_option( 'aioseo_options', '' );
		if ( is_string( $raw_opt ) && '' !== $raw_opt ) {
			$aio_opt  = json_decode( $raw_opt, true );
			$settings = get_option( 'opinikoe_seo_settings', [] );
			if ( is_array( $aio_opt ) ) {
				$sa = $aio_opt['searchAppearance'] ?? [];
				if ( ! empty( $sa['global']['siteTitle'] ) ) {
					$settings['homepage_title'] = self::normalize_template_vars( $sa['global']['siteTitle'] );
					$options_migrated++;
				}
				if ( ! empty( $sa['global']['metaDescription'] ) ) {
					$settings['homepage_description'] = self::normalize_template_vars( $sa['global']['metaDescription'] );
					$options_migrated++;
				}
				if ( ! empty( $sa['global']['schema']['organizationName'] ) ) {
					$settings['knowledgegraph_name'] = sanitize_text_field( $sa['global']['schema']['organizationName'] );
					$options_migrated++;
				}
				if ( ! empty( $sa['global']['schema']['organizationLogo'] ) ) {
					$settings['knowledgegraph_logo'] = esc_url_raw( $sa['global']['schema']['organizationLogo'], [ 'http', 'https' ] );
					$options_migrated++;
				}
				if ( ! empty( $aio_opt['social']['facebook']['general']['defaultImagePosts'] ) ) {
					$settings['default_og_image'] = esc_url_raw( $aio_opt['social']['facebook']['general']['defaultImagePosts'], [ 'http', 'https' ] );
					$options_migrated++;
				}
				if ( $options_migrated > 0 ) {
					update_option( 'opinikoe_seo_settings', $settings );
				}
			}
		}

		return compact( 'posts_migrated', 'redirects_migrated', 'options_migrated' );
	}

	/**
	 * Import from SEOPress.
	 *
	 * @return array
	 */
	public static function import_from_seopress() {
		global $wpdb;
		$posts_migrated     = 0;
		$redirects_migrated = 0;
		$options_migrated   = 0;

		$post_ids = $wpdb->get_col(
			"SELECT DISTINCT post_id FROM {$wpdb->postmeta} WHERE meta_key IN ('_seopress_titles_title','_seopress_titles_desc','_seopress_analysis_target_kw','_seopress_robots_canonical','_seopress_robots_index','_seopress_robots_follow')"
		);
		foreach ( $post_ids as $post_id ) {
			$post_id = (int) $post_id;
			$robots  = [];
			if ( 'yes' === get_post_meta( $post_id, '_seopress_robots_index', true ) ) {
				$robots[] = 'noindex';
			}
			if ( 'yes' === get_post_meta( $post_id, '_seopress_robots_follow', true ) ) {
				$robots[] = 'nofollow';
			}
			$fields = [
				'_opinikoe_seo_title'       => self::normalize_template_vars( get_post_meta( $post_id, '_seopress_titles_title', true ) ),
				'_opinikoe_seo_description' => self::normalize_template_vars( get_post_meta( $post_id, '_seopress_titles_desc', true ) ),
				'_opinikoe_focus_keyword'   => sanitize_text_field( (string) get_post_meta( $post_id, '_seopress_analysis_target_kw', true ) ),
				'_opinikoe_seo_canonical'   => esc_url_raw( (string) get_post_meta( $post_id, '_seopress_robots_canonical', true ), [ 'http', 'https' ] ),
				'_opinikoe_seo_robots'      => $robots,
			];
			if ( self::save_post_meta_if_empty( $post_id, $fields ) ) {
				$posts_migrated++;
			}
		}

		// Term meta.
		$term_ids = $wpdb->get_col(
			"SELECT DISTINCT term_id FROM {$wpdb->termmeta} WHERE meta_key IN ('_seopress_titles_title','_seopress_titles_desc','_seopress_robots_canonical')"
		);
		foreach ( $term_ids as $term_id ) {
			$term_id = (int) $term_id;
			self::save_term_meta_if_empty(
				$term_id,
				[
					'_opinikoe_seo_title'       => self::normalize_template_vars( get_term_meta( $term_id, '_seopress_titles_title', true ) ),
					'_opinikoe_seo_description' => self::normalize_template_vars( get_term_meta( $term_id, '_seopress_titles_desc', true ) ),
					'_opinikoe_seo_canonical'   => esc_url_raw( (string) get_term_meta( $term_id, '_seopress_robots_canonical', true ), [ 'http', 'https' ] ),
				]
			);
		}

		// SEOPress Redirects (CPT seopress_404).
		$sp_redirs = get_posts(
			[
				'post_type'      => 'seopress_404',
				'post_status'    => 'publish',
				'posts_per_page' => 500,
				'no_found_rows'  => true,
			]
		);
		foreach ( $sp_redirs as $sr ) {
			$target = get_post_meta( $sr->ID, '_seopress_redirections_value', true );
			$code   = (int) get_post_meta( $sr->ID, '_seopress_redirections_type', true ) ?: 301;
			if ( ! empty( $sr->post_title ) && ! empty( $target ) ) {
				if ( self::insert_redirect_if_new( $sr->post_title, $target, $code ) ) {
					$redirects_migrated++;
				}
			}
		}

		// Global options.
		$sp_titles = get_option( 'seopress_titles_option_name', [] );
		$settings  = get_option( 'opinikoe_seo_settings', [] );
		if ( is_array( $sp_titles ) && ! empty( $sp_titles ) ) {
			if ( ! empty( $sp_titles['seopress_titles_home_site_title'] ) ) {
				$settings['homepage_title'] = self::normalize_template_vars( $sp_titles['seopress_titles_home_site_title'] );
				$options_migrated++;
			}
			if ( ! empty( $sp_titles['seopress_titles_home_site_desc'] ) ) {
				$settings['homepage_description'] = self::normalize_template_vars( $sp_titles['seopress_titles_home_site_desc'] );
				$options_migrated++;
			}
			if ( $options_migrated > 0 ) {
				update_option( 'opinikoe_seo_settings', $settings );
			}
		}

		return compact( 'posts_migrated', 'redirects_migrated', 'options_migrated' );
	}

	/**
	 * Import from The SEO Framework (TSF).
	 *
	 * @return array
	 */
	public static function import_from_tsf() {
		global $wpdb;
		$posts_migrated     = 0;
		$redirects_migrated = 0;
		$options_migrated   = 0;

		$post_ids = $wpdb->get_col(
			"SELECT DISTINCT post_id FROM {$wpdb->postmeta} WHERE meta_key IN ('_genesis_title','_genesis_description','_genesis_canonical_uri','_genesis_noindex','_genesis_nofollow')"
		);
		foreach ( $post_ids as $post_id ) {
			$post_id = (int) $post_id;
			$robots  = [];
			if ( ! empty( get_post_meta( $post_id, '_genesis_noindex', true ) ) ) {
				$robots[] = 'noindex';
			}
			if ( ! empty( get_post_meta( $post_id, '_genesis_nofollow', true ) ) ) {
				$robots[] = 'nofollow';
			}
			$fields = [
				'_opinikoe_seo_title'       => sanitize_text_field( (string) get_post_meta( $post_id, '_genesis_title', true ) ),
				'_opinikoe_seo_description' => sanitize_text_field( (string) get_post_meta( $post_id, '_genesis_description', true ) ),
				'_opinikoe_seo_canonical'   => esc_url_raw( (string) get_post_meta( $post_id, '_genesis_canonical_uri', true ), [ 'http', 'https' ] ),
				'_opinikoe_seo_robots'      => $robots,
			];
			if ( self::save_post_meta_if_empty( $post_id, $fields ) ) {
				$posts_migrated++;
			}
		}

		$term_ids = $wpdb->get_col( "SELECT DISTINCT term_id FROM {$wpdb->termmeta} WHERE meta_key = 'autodescription-term-settings'" );
		foreach ( $term_ids as $term_id ) {
			$t_meta = get_term_meta( (int) $term_id, 'autodescription-term-settings', true );
			if ( is_array( $t_meta ) ) {
				$t_robots = ! empty( $t_meta['noindex'] ) ? [ 'noindex' ] : [];
				self::save_term_meta_if_empty(
					(int) $term_id,
					[
						'_opinikoe_seo_title'       => sanitize_text_field( (string) ( $t_meta['doctitle'] ?? '' ) ),
						'_opinikoe_seo_description' => sanitize_text_field( (string) ( $t_meta['description'] ?? '' ) ),
						'_opinikoe_seo_robots'      => $t_robots,
					]
				);
			}
		}

		$tsf_opt  = get_option( 'autodescription-site-settings', [] );
		$settings = get_option( 'opinikoe_seo_settings', [] );
		if ( is_array( $tsf_opt ) && ! empty( $tsf_opt ) ) {
			if ( ! empty( $tsf_opt['homepage_title'] ) ) {
				$settings['homepage_title'] = sanitize_text_field( $tsf_opt['homepage_title'] );
				$options_migrated++;
			}
			if ( ! empty( $tsf_opt['homepage_description'] ) ) {
				$settings['homepage_description'] = sanitize_text_field( $tsf_opt['homepage_description'] );
				$options_migrated++;
			}
			if ( ! empty( $tsf_opt['knowledge_name'] ) ) {
				$settings['knowledgegraph_name'] = sanitize_text_field( $tsf_opt['knowledge_name'] );
				$options_migrated++;
			}
			if ( ! empty( $tsf_opt['social_image_fb_url'] ) ) {
				$settings['default_og_image'] = esc_url_raw( $tsf_opt['social_image_fb_url'], [ 'http', 'https' ] );
				$options_migrated++;
			}
			if ( $options_migrated > 0 ) {
				update_option( 'opinikoe_seo_settings', $settings );
			}
		}

		return compact( 'posts_migrated', 'redirects_migrated', 'options_migrated' );
	}

	/**
	 * Import from Slim SEO.
	 *
	 * @return array
	 */
	public static function import_from_slimseo() {
		global $wpdb;
		$posts_migrated     = 0;
		$redirects_migrated = 0;
		$options_migrated   = 0;

		$post_ids = $wpdb->get_col( "SELECT DISTINCT post_id FROM {$wpdb->postmeta} WHERE meta_key = 'slim_seo'" );
		foreach ( $post_ids as $post_id ) {
			$post_id = (int) $post_id;
			$data    = get_post_meta( $post_id, 'slim_seo', true );
			if ( ! is_array( $data ) ) {
				continue;
			}
			$robots = ! empty( $data['noindex'] ) ? [ 'noindex' ] : [];
			$fields = [
				'_opinikoe_seo_title'       => self::normalize_template_vars( $data['title'] ?? '' ),
				'_opinikoe_seo_description' => self::normalize_template_vars( $data['description'] ?? '' ),
				'_opinikoe_seo_canonical'   => esc_url_raw( (string) ( $data['canonical'] ?? '' ), [ 'http', 'https' ] ),
				'_opinikoe_seo_robots'      => $robots,
			];
			if ( self::save_post_meta_if_empty( $post_id, $fields ) ) {
				$posts_migrated++;
			}
		}

		$term_ids = $wpdb->get_col( "SELECT DISTINCT term_id FROM {$wpdb->termmeta} WHERE meta_key = 'slim_seo'" );
		foreach ( $term_ids as $term_id ) {
			$data = get_term_meta( (int) $term_id, 'slim_seo', true );
			if ( is_array( $data ) ) {
				self::save_term_meta_if_empty(
					(int) $term_id,
					[
						'_opinikoe_seo_title'       => self::normalize_template_vars( $data['title'] ?? '' ),
						'_opinikoe_seo_description' => self::normalize_template_vars( $data['description'] ?? '' ),
						'_opinikoe_seo_robots'      => ! empty( $data['noindex'] ) ? [ 'noindex' ] : [],
					]
				);
			}
		}

		$slim_redirs = get_option( 'slim_seo_redirects', [] );
		if ( is_array( $slim_redirs ) ) {
			foreach ( $slim_redirs as $r ) {
				if ( ! empty( $r['from'] ) && ! empty( $r['to'] ) ) {
					if ( self::insert_redirect_if_new( $r['from'], $r['to'], (int) ( $r['type'] ?? 301 ) ) ) {
						$redirects_migrated++;
					}
				}
			}
		}

		return compact( 'posts_migrated', 'redirects_migrated', 'options_migrated' );
	}

	/**
	 * Import rules from Redirection plugin (by John Godley).
	 *
	 * @return array
	 */
	public static function import_from_redirection_plugin() {
		global $wpdb;
		$redirects_migrated = 0;
		$table              = $wpdb->prefix . 'redirection_items';

		if ( $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $table ) ) === $table ) {
			$rows = $wpdb->get_results( "SELECT url, action_data, action_code, last_count FROM {$table} WHERE status = 'enabled' AND action_type = 'url'" ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
			foreach ( $rows as $row ) {
				if ( self::insert_redirect_if_new( $row->url, $row->action_data, (int) $row->action_code ?: 301, (int) $row->last_count ) ) {
					$redirects_migrated++;
				}
			}
		}

		return [
			'posts_migrated'     => 0,
			'redirects_migrated' => $redirects_migrated,
			'options_migrated'   => 0,
		];
	}
}

<?php
/**
 * Admin Dashboard: Organized into 3 user-friendly groups:
 * 1. Setup Awal (Isi Sekali)
 * 2. Core SEO & AI
 * 3. Fitur Otomatis (Auto-SEO)
 * Plus Sitemap, Redirections, 404 Monitor, and Rank Math Migrator.
 */

defined( 'ABSPATH' ) || exit;

class Opinikoe_SEO_Admin {

	/**
	 * Constructor.
	 */
	public function __construct() {
		add_action( 'admin_menu', [ $this, 'register_menu' ] );
		add_action( 'admin_init', [ $this, 'handle_actions' ] );
		add_action( 'admin_notices', [ $this, 'render_setup_and_conflict_notice' ] );
		add_action( 'admin_enqueue_scripts', [ $this, 'enqueue_media_assets' ] );
		add_filter( 'plugin_action_links_' . plugin_basename( OPINIKOE_SEO_FILE ), [ $this, 'add_plugin_action_links' ] );
	}

	/**
	 * Add Settings & Official Links on Plugins list table.
	 *
	 * @param array $links Existing links.
	 * @return array
	 */
	public function add_plugin_action_links( $links ) {
		$custom = [
			'<a href="' . esc_url( admin_url( 'admin.php?page=opinikoe-seo' ) ) . '">' . esc_html__( 'Pengaturan', 'opinikoe-seo' ) . '</a>',
			'<a href="' . esc_url( 'https://www.opinikoe.id/' ) . '" target="_blank" rel="noopener noreferrer">' . esc_html__( 'Opinikoe.id', 'opinikoe-seo' ) . '</a>',
		];
		return array_merge( $custom, $links );
	}

	/**
	 * Enqueue WordPress Media Library uploader on Opinikoe SEO settings pages.
	 *
	 * @param string $hook Current admin hook.
	 */
	public function enqueue_media_assets( $hook ) {
		if ( false !== strpos( (string) $hook, 'opinikoe-seo' ) ) {
			wp_enqueue_media();
		}
	}

	/**
	 * Detect other active SEO plugins to prevent duplicate meta/sitemap output.
	 *
	 * @return array Associative array of plugin_file => plugin_name.
	 */
	public static function detect_other_seo_plugins() {
		if ( ! function_exists( 'is_plugin_active' ) ) {
			require_once ABSPATH . 'wp-admin/includes/plugin.php';
		}

		$known = [
			'seo-by-rank-math/rank-math.php'             => 'Rank Math SEO',
			'seo-by-rank-math-pro/rank-math-pro.php'     => 'Rank Math SEO PRO',
			'wordpress-seo/wp-seo.php'                   => 'Yoast SEO',
			'wordpress-seo-premium/wp-seo-premium.php'   => 'Yoast SEO Premium',
			'all-in-one-seo-pack/all_in_one_seo_pack.php'=> 'All in One SEO',
			'all-in-one-seo-pack-pro/all_in_one_seo_pack.php' => 'All in One SEO Pro',
			'wp-seopress/seopress.php'                   => 'SEOPress',
			'wp-seopress-pro/seopress-pro.php'           => 'SEOPress PRO',
			'autodescription/autodescription.php'        => 'The SEO Framework',
			'slim-seo/slim-seo.php'                      => 'Slim SEO',
		];

		$active = [];
		foreach ( $known as $file => $name ) {
			if ( is_plugin_active( $file ) ) {
				$active[ $file ] = $name;
			}
		}
		return $active;
	}

	/**
	 * Register Opinikoe SEO admin menu.
	 */
	public function register_menu() {
		add_menu_page(
			__( 'Opinikoe SEO', 'opinikoe-seo' ),
			__( 'Opinikoe SEO', 'opinikoe-seo' ),
			'manage_options',
			'opinikoe-seo',
			[ $this, 'render_page' ],
			'dashicons-chart-line',
			80
		);
	}

	/**
	 * Handle form submissions.
	 */
	public function handle_actions() {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}

		// 1. Save Setup Awal (Isi Sekali).
		if ( isset( $_POST['opinikoe_save_setup_awal'] ) && check_admin_referer( 'opinikoe_setup_awal_nonce' ) ) {
			$existing = get_option( 'opinikoe_seo_settings', [] );
			$kg_type  = isset( $_POST['knowledgegraph_type'] ) && 'Person' === $_POST['knowledgegraph_type'] ? 'Person' : 'Organization';

			$settings = array_merge(
				$existing,
				[
					'knowledgegraph_type'    => $kg_type,
					'site_name'              => isset( $_POST['site_name'] ) ? sanitize_text_field( wp_unslash( $_POST['site_name'] ) ) : get_bloginfo( 'name' ),
					'website_alternate_name' => isset( $_POST['website_alternate_name'] ) ? sanitize_text_field( wp_unslash( $_POST['website_alternate_name'] ) ) : '',
					'knowledgegraph_name'    => isset( $_POST['knowledgegraph_name'] ) ? sanitize_text_field( wp_unslash( $_POST['knowledgegraph_name'] ) ) : '',
					'knowledgegraph_logo'    => isset( $_POST['knowledgegraph_logo'] ) ? esc_url_raw( wp_unslash( $_POST['knowledgegraph_logo'] ), [ 'http', 'https' ] ) : '',
					'homepage_title'         => isset( $_POST['homepage_title'] ) ? sanitize_text_field( wp_unslash( $_POST['homepage_title'] ) ) : '',
					'homepage_description'   => isset( $_POST['homepage_description'] ) ? sanitize_textarea_field( wp_unslash( $_POST['homepage_description'] ) ) : '',
					'homepage_og_title'      => isset( $_POST['homepage_og_title'] ) ? sanitize_text_field( wp_unslash( $_POST['homepage_og_title'] ) ) : '',
					'default_og_image'       => isset( $_POST['default_og_image'] ) ? esc_url_raw( wp_unslash( $_POST['default_og_image'] ), [ 'http', 'https' ] ) : '',
					'strip_category_base'    => ! empty( $_POST['strip_category_base'] ) ? 1 : 0,
					'google_verify'          => isset( $_POST['google_verify'] ) ? sanitize_text_field( wp_unslash( $_POST['google_verify'] ) ) : '',
					'bing_verify'            => isset( $_POST['bing_verify'] ) ? sanitize_text_field( wp_unslash( $_POST['bing_verify'] ) ) : '',
					'yandex_verify'          => isset( $_POST['yandex_verify'] ) ? sanitize_text_field( wp_unslash( $_POST['yandex_verify'] ) ) : '',
					'baidu_verify'           => isset( $_POST['baidu_verify'] ) ? sanitize_text_field( wp_unslash( $_POST['baidu_verify'] ) ) : '',
				]
			);
			update_option( 'opinikoe_seo_settings', $settings );
			flush_rewrite_rules();
			add_settings_error( 'opinikoe_seo', 'saved_setup', __( 'Setup Awal berhasil disimpan.', 'opinikoe-seo' ), 'updated' );
		}

		// 2. Save Core SEO & AI.
		if ( isset( $_POST['opinikoe_save_core_seo'] ) && check_admin_referer( 'opinikoe_core_seo_nonce' ) ) {
			$existing    = get_option( 'opinikoe_seo_settings', [] );
			$defaults    = Opinikoe_SEO::default_modules();
			$posted_mods = isset( $_POST['modules'] ) && is_array( $_POST['modules'] ) ? wp_unslash( $_POST['modules'] ) : [];
			$new_modules = [];
			foreach ( array_keys( $defaults ) as $slug ) {
				$new_modules[ $slug ] = ! empty( $posted_mods[ $slug ] );
			}
			update_option( 'opinikoe_seo_modules', $new_modules );

			$allowed_robots = [ 'index', 'noindex', 'nofollow', 'noarchive', 'noimageindex', 'nosnippet' ];
			$raw_robots     = isset( $_POST['global_robots'] ) && is_array( $_POST['global_robots'] )
				? array_map( 'sanitize_text_field', wp_unslash( $_POST['global_robots'] ) )
				: [ 'index' ];
			$global_robots  = array_values( array_intersect( $raw_robots, $allowed_robots ) );
			if ( in_array( 'noindex', $global_robots, true ) ) {
				$global_robots = array_values( array_diff( $global_robots, [ 'index' ] ) );
			} elseif ( empty( $global_robots ) ) {
				$global_robots = [ 'index' ];
			}

			$img_prev = isset( $_POST['max_image_preview'] ) ? sanitize_text_field( wp_unslash( $_POST['max_image_preview'] ) ) : 'large';
			$img_prev = in_array( $img_prev, [ 'large', 'standard', 'none' ], true ) ? $img_prev : 'large';

			$sep = isset( $_POST['title_separator'] ) ? sanitize_text_field( wp_unslash( $_POST['title_separator'] ) ) : '–';
			$sep = in_array( $sep, [ '–', '-', '|', '•', '»', '/' ], true ) ? $sep : '–';

			$post_schema = isset( $_POST['default_schema_type'] ) ? sanitize_text_field( wp_unslash( $_POST['default_schema_type'] ) ) : 'Article';
			$post_schema = in_array( $post_schema, [ 'Article', 'BlogPosting', 'OpinionNewsArticle', 'NewsArticle' ], true ) ? $post_schema : 'Article';

			$page_schema = isset( $_POST['page_schema_type'] ) ? sanitize_text_field( wp_unslash( $_POST['page_schema_type'] ) ) : 'none';
			$page_schema = in_array( $page_schema, [ 'none', 'WebPage', 'Article' ], true ) ? $page_schema : 'none';

			$settings = array_merge(
				$existing,
				[
					'global_robots'                 => $global_robots,
					'max_snippet'                   => isset( $_POST['max_snippet'] ) ? (string) intval( $_POST['max_snippet'] ) : '-1',
					'max_video_preview'             => isset( $_POST['max_video_preview'] ) ? (string) intval( $_POST['max_video_preview'] ) : '-1',
					'max_image_preview'             => $img_prev,
					'title_separator'               => $sep,
					'post_title_template'           => isset( $_POST['post_title_template'] ) ? sanitize_text_field( wp_unslash( $_POST['post_title_template'] ) ) : '%title% %sep% %sitename%',
					'post_description_template'     => isset( $_POST['post_description_template'] ) ? sanitize_text_field( wp_unslash( $_POST['post_description_template'] ) ) : '%seo_description%',
					'default_schema_type'           => $post_schema,
					'page_title_template'           => isset( $_POST['page_title_template'] ) ? sanitize_text_field( wp_unslash( $_POST['page_title_template'] ) ) : '%title% %sep% %sitename%',
					'page_description_template'     => isset( $_POST['page_description_template'] ) ? sanitize_text_field( wp_unslash( $_POST['page_description_template'] ) ) : '%seo_description%',
					'page_schema_type'              => $page_schema,
					'page_robots_noindex'           => ! empty( $_POST['page_robots_noindex'] ) ? 1 : 0,
					'category_title_template'       => isset( $_POST['category_title_template'] ) ? sanitize_text_field( wp_unslash( $_POST['category_title_template'] ) ) : '%term% %sep% %sitename%',
					'category_description_template' => isset( $_POST['category_description_template'] ) ? sanitize_text_field( wp_unslash( $_POST['category_description_template'] ) ) : '%term_description%',
					'category_robots_noindex'       => ! empty( $_POST['category_robots_noindex'] ) ? 1 : 0,
					'llms_summary'                  => isset( $_POST['llms_summary'] ) ? sanitize_textarea_field( wp_unslash( $_POST['llms_summary'] ) ) : '',
					'llms_limit'                    => isset( $_POST['llms_limit'] ) ? max( 5, absint( $_POST['llms_limit'] ) ) : 50,
					'ai_crawler_policy'             => isset( $_POST['ai_crawler_policy'] ) ? sanitize_text_field( wp_unslash( $_POST['ai_crawler_policy'] ) ) : 'allow_google_block_scrapers',
					'custom_robots_txt'             => isset( $_POST['custom_robots_txt'] ) ? sanitize_textarea_field( wp_unslash( $_POST['custom_robots_txt'] ) ) : '',
					'social_share_auto'             => ! empty( $_POST['social_share_auto'] ) ? 1 : 0,
					'social_share_platforms'        => isset( $_POST['social_share_platforms'] ) && is_array( $_POST['social_share_platforms'] )
						? array_values( array_intersect( array_map( 'sanitize_key', wp_unslash( $_POST['social_share_platforms'] ) ), [ 'whatsapp', 'telegram', 'facebook', 'linkedin', 'x' ] ) )
						: [],
				]
			);
			update_option( 'opinikoe_seo_settings', $settings );
			Opinikoe_SEO_Sitemap::register_rewrites();
			Opinikoe_SEO_LLMS_Txt::register_rewrites();
			flush_rewrite_rules();
			add_settings_error( 'opinikoe_seo', 'saved_core', __( 'Pengaturan Core SEO & AI berhasil disimpan.', 'opinikoe-seo' ), 'updated' );
		}

		// 3. Save Fitur Otomatis (Auto-SEO).
		if ( isset( $_POST['opinikoe_save_auto_seo'] ) && check_admin_referer( 'opinikoe_auto_seo_nonce' ) ) {
			$existing = get_option( 'opinikoe_seo_settings', [] );
			$settings = array_merge(
				$existing,
				[
					'noindex_empty_archives'      => ! empty( $_POST['noindex_empty_archives'] ) ? 1 : 0,
					'noindex_author_archives'     => ! empty( $_POST['noindex_author_archives'] ) ? 1 : 0,
					'noindex_date_archives'       => ! empty( $_POST['noindex_date_archives'] ) ? 1 : 0,
					'redirect_attachments'        => ! empty( $_POST['redirect_attachments'] ) ? 1 : 0,
					'redirect_orphan_attachments' => isset( $_POST['redirect_orphan_attachments'] ) ? esc_url_raw( wp_unslash( $_POST['redirect_orphan_attachments'] ), [ 'http', 'https' ] ) : home_url( '/' ),
					'auto_post_redirect'          => ! empty( $_POST['auto_post_redirect'] ) ? 1 : 0,
					'block_404_scanners'          => ! empty( $_POST['block_404_scanners'] ) ? 1 : 0,
					'indexnow_enabled'            => ! empty( $_POST['indexnow_enabled'] ) ? 1 : 0,
					'optin_credit_link'           => ! empty( $_POST['optin_credit_link'] ) ? 1 : 0,
					'nofollow_external_links'     => ! empty( $_POST['nofollow_external_links'] ) ? 1 : 0,
				]
			);
			update_option( 'opinikoe_seo_settings', $settings );
			add_settings_error( 'opinikoe_seo', 'saved_auto', __( 'Pengaturan Fitur Otomatis (Auto-SEO) berhasil disimpan.', 'opinikoe-seo' ), 'updated' );
		}

		// Manual IndexNow Ping.
		if ( isset( $_POST['opinikoe_ping_indexnow'] ) && check_admin_referer( 'opinikoe_auto_seo_nonce' ) ) {
			$recent = get_posts( [ 'post_type' => 'post', 'post_status' => 'publish', 'posts_per_page' => 5, 'fields' => 'ids', 'no_found_rows' => true ] );
			$urls   = [ home_url( '/' ) ];
			foreach ( $recent as $pid ) {
				$u = get_permalink( $pid );
				if ( $u ) {
					$urls[] = $u;
				}
			}
			$res = Opinikoe_SEO_IndexNow::ping_urls( $urls, true );
			if ( is_wp_error( $res ) ) {
				add_settings_error( 'opinikoe_seo', 'indexnow_err', $res->get_error_message(), 'error' );
			} else {
				$code = wp_remote_retrieve_response_code( $res );
				add_settings_error( 'opinikoe_seo', 'indexnow_ok', sprintf( __( 'IndexNow Ping terkirim untuk %1$d URL (HTTP %2$d).', 'opinikoe-seo' ), count( $urls ), (int) $code ), 'updated' );
			}
		}

		// Save Sitemap settings.
		if ( isset( $_POST['opinikoe_seo_save_sitemap'] ) && check_admin_referer( 'opinikoe_seo_sitemap_nonce' ) ) {
			$existing = get_option( 'opinikoe_seo_settings', [] );
			$settings = array_merge(
				$existing,
				[
					'sitemap_links_per_page'      => isset( $_POST['sitemap_links_per_page'] ) ? max( 10, min( 1000, absint( $_POST['sitemap_links_per_page'] ) ) ) : 200,
					'sitemap_images'              => ! empty( $_POST['sitemap_images'] ) ? 1 : 0,
					'sitemap_featured_images'     => ! empty( $_POST['sitemap_featured_images'] ) ? 1 : 0,
					'sitemap_include_posts'       => ! empty( $_POST['sitemap_include_posts'] ) ? 1 : 0,
					'sitemap_include_pages'       => ! empty( $_POST['sitemap_include_pages'] ) ? 1 : 0,
					'sitemap_include_categories'  => ! empty( $_POST['sitemap_include_categories'] ) ? 1 : 0,
					'sitemap_include_tags'        => ! empty( $_POST['sitemap_include_tags'] ) ? 1 : 0,
					'sitemap_include_empty_terms' => ! empty( $_POST['sitemap_include_empty_terms'] ) ? 1 : 0,
					'sitemap_exclude_posts'       => isset( $_POST['sitemap_exclude_posts'] ) ? sanitize_text_field( wp_unslash( $_POST['sitemap_exclude_posts'] ) ) : '',
					'sitemap_exclude_terms'       => isset( $_POST['sitemap_exclude_terms'] ) ? sanitize_text_field( wp_unslash( $_POST['sitemap_exclude_terms'] ) ) : '',
					'html_sitemap_enabled'        => ! empty( $_POST['html_sitemap_enabled'] ) ? 1 : 0,
					'html_sitemap_show_dates'     => ! empty( $_POST['html_sitemap_show_dates'] ) ? 1 : 0,
				]
			);
			update_option( 'opinikoe_seo_settings', $settings );
			Opinikoe_SEO_Sitemap::register_rewrites();
			flush_rewrite_rules();
			add_settings_error( 'opinikoe_seo', 'saved_sitemap', __( 'Pengaturan Sitemap berhasil disimpan.', 'opinikoe-seo' ), 'updated' );
		}

		// Add redirection rule.
		if ( isset( $_POST['opinikoe_add_redirect'] ) && check_admin_referer( 'opinikoe_redirect_nonce' ) ) {
			global $wpdb;
			$source   = isset( $_POST['source_url'] ) ? '/' . trim( sanitize_text_field( wp_unslash( $_POST['source_url'] ) ), '/' ) : '';
			$target   = isset( $_POST['target_url'] ) ? esc_url_raw( wp_unslash( $_POST['target_url'] ), [ 'http', 'https' ] ) : '';
			$raw_code = isset( $_POST['status_code'] ) ? absint( $_POST['status_code'] ) : 301;
			$code     = in_array( $raw_code, [ 301, 302, 307, 410 ], true ) ? $raw_code : 301;

			if ( ! empty( $source ) && ( ! empty( $target ) || 410 === $code ) ) {
				$wpdb->insert(
					$wpdb->prefix . 'opinikoe_redirections',
					[
						'source_url'  => $source,
						'target_url'  => $target,
						'status_code' => $code,
						'status'      => 'active',
					],
					[ '%s', '%s', '%d', '%s' ]
				);
			}
		}

		// Delete redirection rule.
		if ( isset( $_GET['delete_redirect'] ) && check_admin_referer( 'opinikoe_del_redirect' ) ) {
			global $wpdb;
			$wpdb->delete( $wpdb->prefix . 'opinikoe_redirections', [ 'id' => absint( $_GET['delete_redirect'] ) ], [ '%d' ] );
		}

		// Clear 404 logs.
		if ( isset( $_POST['opinikoe_clear_404'] ) && check_admin_referer( 'opinikoe_404_nonce' ) ) {
			global $wpdb;
			$wpdb->query( "TRUNCATE TABLE {$wpdb->prefix}opinikoe_404_logs" ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		}

		// Clean only bot scanner entries from existing 404 logs.
		if ( isset( $_POST['opinikoe_clean_404_bots'] ) && check_admin_referer( 'opinikoe_404_nonce' ) ) {
			global $wpdb;
			$table = $wpdb->prefix . 'opinikoe_404_logs';
			$rows  = $wpdb->get_results( "SELECT id, uri FROM {$table}" ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
			foreach ( $rows as $r ) {
				if ( Opinikoe_SEO_Redirections::is_bot_scanner_path( $r->uri ) ) {
					$wpdb->delete( $table, [ 'id' => (int) $r->id ], [ '%d' ] );
				}
			}
			add_settings_error( 'opinikoe_seo', 'cleaned_404_bots', __( 'Log URL bot scanner berhasil dibersihkan.', 'opinikoe-seo' ), 'updated' );
		}

		// Delete single 404 log entry.
		if ( isset( $_GET['delete_404'] ) && check_admin_referer( 'opinikoe_del_404' ) ) {
			global $wpdb;
			$wpdb->delete( $wpdb->prefix . 'opinikoe_404_logs', [ 'id' => absint( $_GET['delete_404'] ) ], [ '%d' ] );
		}

		// Mark single 404 URI as 410 Gone and remove from 404 logs.
		if ( isset( $_GET['gone_404'] ) && check_admin_referer( 'opinikoe_gone_404' ) ) {
			global $wpdb;
			$log_id = absint( $_GET['gone_404'] );
			$row    = $wpdb->get_row( $wpdb->prepare( "SELECT uri FROM {$wpdb->prefix}opinikoe_404_logs WHERE id = %d LIMIT 1", $log_id ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
			if ( $row && ! empty( $row->uri ) ) {
				$path   = '/' . trim( (string) wp_parse_url( $row->uri, PHP_URL_PATH ), '/' );
				$exists = $wpdb->get_var( $wpdb->prepare( "SELECT id FROM {$wpdb->prefix}opinikoe_redirections WHERE source_url = %s LIMIT 1", $path ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
				if ( ! $exists && '/' !== $path ) {
					$wpdb->insert(
						$wpdb->prefix . 'opinikoe_redirections',
						[
							'source_url'  => $path,
							'target_url'  => '',
							'status_code' => 410,
							'status'      => 'active',
						],
						[ '%s', '%s', '%d', '%s' ]
					);
				}
				$wpdb->delete( $wpdb->prefix . 'opinikoe_404_logs', [ 'id' => $log_id ], [ '%d' ] );
			}
		}

		// Run 1-Click Multi-Plugin Migration.
		if ( isset( $_POST['opinikoe_run_migration'] ) && check_admin_referer( 'opinikoe_migrator_nonce' ) ) {
			$source = isset( $_POST['opinikoe_migration_source'] ) ? sanitize_key( wp_unslash( $_POST['opinikoe_migration_source'] ) ) : 'all';
			$stats  = ( 'all' === $source )
				? Opinikoe_SEO_Migrator::import_all_detected()
				: Opinikoe_SEO_Migrator::import_from_source( $source );

			$labels      = Opinikoe_SEO_Migrator::get_supported_sources();
			$source_name = ( 'all' === $source ) ? __( 'Semua Plugin Terdeteksi', 'opinikoe-seo' ) : ( $labels[ $source ] ?? $source );
			$stats['source'] = $source_name;
			update_option( 'opinikoe_seo_migrated_rankmath', $stats );

			add_settings_error(
				'opinikoe_seo',
				'migrated',
				sprintf(
					/* translators: 1: posts count, 2: redirects count, 3: options count, 4: source name */
					__( 'Migrasi dari %4$s selesai: %1$d artikel/halaman, %2$d redirect, dan %3$d opsi global berhasil diimpor.', 'opinikoe-seo' ),
					(int) $stats['posts_migrated'],
					(int) $stats['redirects_migrated'],
					(int) ( $stats['options_migrated'] ?? 0 ),
					esc_html( $source_name )
				),
				'updated'
			);
		}

		// Instant Setup: Auto-import all detected SEO plugins + Deactivate other active SEO plugins.
		if ( isset( $_POST['opinikoe_instant_setup'] ) && check_admin_referer( 'opinikoe_instant_setup_nonce' ) ) {
			$stats = Opinikoe_SEO_Migrator::import_all_detected();
			$stats['source'] = __( 'Instan Setup (Auto-Deteksi)', 'opinikoe-seo' );
			update_option( 'opinikoe_seo_migrated_rankmath', $stats );
			update_option( 'opinikoe_seo_notice_dismissed', 1 );

			$others = self::detect_other_seo_plugins();
			if ( ! empty( $others ) ) {
				deactivate_plugins( array_keys( $others ) );
			}

			Opinikoe_SEO_Sitemap::register_rewrites();
			Opinikoe_SEO_LLMS_Txt::register_rewrites();
			flush_rewrite_rules();

			wp_safe_redirect( admin_url( 'admin.php?page=opinikoe-seo&tab=setup_awal&opinikoe_msg=instant_ok' ) );
			exit;
		}

		// Deactivate other SEO plugins only.
		if ( isset( $_POST['opinikoe_deactivate_others'] ) && check_admin_referer( 'opinikoe_instant_setup_nonce' ) ) {
			$others = self::detect_other_seo_plugins();
			if ( ! empty( $others ) ) {
				deactivate_plugins( array_keys( $others ) );
			}
			flush_rewrite_rules();
			wp_safe_redirect( admin_url( 'admin.php?page=opinikoe-seo&tab=setup_awal&opinikoe_msg=deactivated' ) );
			exit;
		}

		// Dismiss instant setup notice.
		if ( isset( $_POST['opinikoe_dismiss_notice'] ) && check_admin_referer( 'opinikoe_instant_setup_nonce' ) ) {
			update_option( 'opinikoe_seo_notice_dismissed', 1 );
		}

		// Save AI Assistant toggle.
		if ( isset( $_POST['opinikoe_save_ai_settings'] ) && check_admin_referer( 'opinikoe_ai_settings_nonce' ) ) {
			$existing               = get_option( 'opinikoe_seo_settings', [] );
			$existing['ai_enabled'] = ! empty( $_POST['ai_enabled'] ) ? 1 : 0;
			update_option( 'opinikoe_seo_settings', $existing );
			add_settings_error( 'opinikoe_seo', 'saved_ai', __( 'Pengaturan Asisten AI berhasil disimpan.', 'opinikoe-seo' ), 'updated' );
		}

		// Add new AI API profile to the list table.
		if ( isset( $_POST['opinikoe_add_ai_profile'] ) && check_admin_referer( 'opinikoe_ai_profile_nonce' ) ) {
			$profiles     = Opinikoe_SEO_AI::get_profiles();
			$raw_provider = isset( $_POST['new_ai_provider'] ) ? sanitize_key( wp_unslash( $_POST['new_ai_provider'] ) ) : 'gemini';
			$provider     = array_key_exists( $raw_provider, Opinikoe_SEO_AI::get_provider_presets() ) ? $raw_provider : 'gemini';
			$custom_model = isset( $_POST['new_ai_custom_model'] ) ? sanitize_text_field( wp_unslash( $_POST['new_ai_custom_model'] ) ) : '';
			$model        = ! empty( $custom_model ) ? $custom_model : ( isset( $_POST['new_ai_model'] ) ? sanitize_text_field( wp_unslash( $_POST['new_ai_model'] ) ) : '' );
			$api_key      = isset( $_POST['new_ai_api_key'] ) ? trim( sanitize_text_field( wp_unslash( $_POST['new_ai_api_key'] ) ) ) : '';
			$cf_account   = isset( $_POST['new_ai_cf_account_id'] ) ? trim( sanitize_text_field( wp_unslash( $_POST['new_ai_cf_account_id'] ) ) ) : '';
			$label        = isset( $_POST['new_ai_label'] ) ? sanitize_text_field( wp_unslash( $_POST['new_ai_label'] ) ) : '';
			$raw_status   = isset( $_POST['new_ai_status'] ) ? sanitize_key( wp_unslash( $_POST['new_ai_status'] ) ) : 'backup';
			$status       = in_array( $raw_status, [ 'primary', 'backup', 'inactive' ], true ) ? $raw_status : 'backup';

			if ( ! empty( $api_key ) && ! empty( $model ) ) {
				if ( 'primary' === $status ) {
					foreach ( $profiles as &$p ) {
						if ( 'primary' === ( $p['status'] ?? '' ) ) {
							$p['status'] = 'backup';
						}
					}
					unset( $p );
				}
				$profiles[] = [
					'id'            => 'prof_' . wp_generate_password( 8, false, false ),
					'label'         => $label ?: ( ucfirst( $provider ) . ' — ' . $model ),
					'provider'      => $provider,
					'model'         => $model,
					'api_key'       => $api_key,
					'cf_account_id' => $cf_account,
					'status'        => empty( $profiles ) ? 'primary' : $status,
				];
				update_option( 'opinikoe_seo_ai_profiles', $profiles );

				$settings               = get_option( 'opinikoe_seo_settings', [] );
				$settings['ai_enabled'] = 1;
				update_option( 'opinikoe_seo_settings', $settings );
				add_settings_error( 'opinikoe_seo', 'ai_added', __( 'Profil API AI berhasil ditambahkan ke daftar.', 'opinikoe-seo' ), 'updated' );
			}
		}

		// Manage AI API profile status / delete.
		if ( isset( $_GET['ai_action'], $_GET['profile_id'] ) && check_admin_referer( 'opinikoe_ai_profile_action' ) ) {
			$action     = sanitize_key( wp_unslash( $_GET['ai_action'] ) );
			$profile_id = sanitize_key( wp_unslash( $_GET['profile_id'] ) );
			$profiles   = Opinikoe_SEO_AI::get_profiles();
			$updated    = [];

			foreach ( $profiles as $p ) {
				if ( 'delete' === $action && $p['id'] === $profile_id ) {
					continue;
				}
				if ( 'primary' === $action ) {
					if ( $p['id'] === $profile_id ) {
						$p['status'] = 'primary';
					} elseif ( 'primary' === ( $p['status'] ?? '' ) ) {
						$p['status'] = 'backup';
					}
				} elseif ( in_array( $action, [ 'backup', 'inactive' ], true ) && $p['id'] === $profile_id ) {
					$p['status'] = $action;
				}
				$updated[] = $p;
			}
			update_option( 'opinikoe_seo_ai_profiles', $updated );
			wp_safe_redirect( admin_url( 'admin.php?page=opinikoe-seo&tab=ai_assistant' ) );
			exit;
		}

		// Apply AI Setup Audit recommendations to Setup 1 & 2.
		if ( isset( $_POST['opinikoe_apply_ai_audit'] ) && check_admin_referer( 'opinikoe_apply_audit_nonce' ) ) {
			$settings = get_option( 'opinikoe_seo_settings', [] );
			if ( ! empty( $_POST['audit_homepage_title'] ) ) {
				$settings['homepage_title'] = sanitize_text_field( wp_unslash( $_POST['audit_homepage_title'] ) );
			}
			if ( ! empty( $_POST['audit_homepage_desc'] ) ) {
				$settings['homepage_description'] = sanitize_textarea_field( wp_unslash( $_POST['audit_homepage_desc'] ) );
			}
			if ( ! empty( $_POST['audit_llms_summary'] ) ) {
				$settings['llms_summary'] = sanitize_textarea_field( wp_unslash( $_POST['audit_llms_summary'] ) );
			}
			update_option( 'opinikoe_seo_settings', $settings );
			add_settings_error( 'opinikoe_seo', 'audit_applied', __( 'Rekomendasi AI berhasil diterapkan ke Setup 1 & Setup 2!', 'opinikoe-seo' ), 'updated' );
		}
	}

	/**
	 * Show Instant Setup & SEO Plugin Conflict Admin Notice.
	 */
	public function render_setup_and_conflict_notice() {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}

		if ( isset( $_GET['opinikoe_msg'] ) ) {
			$msg = sanitize_key( wp_unslash( $_GET['opinikoe_msg'] ) );
			if ( 'instant_ok' === $msg ) {
				echo '<div class="notice notice-success is-dismissible"><p><strong>Opinikoe SEO:</strong> Instan Setup selesai! Pengaturan &amp; meta Rank Math berhasil diimpor dan plugin SEO lain telah dinonaktifkan.</p></div>';
			} elseif ( 'deactivated' === $msg ) {
				echo '<div class="notice notice-success is-dismissible"><p><strong>Opinikoe SEO:</strong> Plugin SEO lain berhasil dinonaktifkan agar tidak terjadi dobel meta tag.</p></div>';
			}
		}

		$others    = self::detect_other_seo_plugins();
		$dismissed = (bool) get_option( 'opinikoe_seo_notice_dismissed', false );

		if ( empty( $others ) && $dismissed ) {
			return;
		}

		$all_sources   = Opinikoe_SEO_Migrator::detect_all_sources();
		$total_posts   = 0;
		$total_redirs  = 0;
		$found_labels  = [];
		foreach ( $all_sources as $info ) {
			if ( $info['posts'] > 0 || $info['redirections'] > 0 ) {
				$total_posts  += (int) $info['posts'];
				$total_redirs += (int) $info['redirections'];
				$found_labels[] = $info['label'];
			}
		}
		?>
		<div class="notice <?php echo ! empty( $others ) ? 'notice-warning' : 'notice-info'; ?>" style="padding:12px 16px;">
			<?php if ( ! empty( $others ) ) : ?>
				<p style="margin:0 0 8px;">
					<strong><?php esc_html_e( 'Opinikoe SEO — Terdeteksi Plugin SEO Lain Aktif:', 'opinikoe-seo' ); ?></strong>
					<?php echo esc_html( implode( ', ', $others ) ); ?>.
					<?php esc_html_e( 'Menjalankan dua plugin SEO bersamaan dapat menyebabkan dobel meta tag & sitemap.', 'opinikoe-seo' ); ?>
				</p>
			<?php else : ?>
				<p style="margin:0 0 8px;">
					<strong><?php esc_html_e( 'Selamat datang di Opinikoe SEO!', 'opinikoe-seo' ); ?></strong>
					<?php if ( $total_posts > 0 || $total_redirs > 0 ) : ?>
						<?php echo esc_html( sprintf( 'Terdeteksi %d artikel/halaman & %d redirect (%s) siap diimpor.', $total_posts, $total_redirs, implode( ', ', $found_labels ) ) ); ?>
					<?php endif; ?>
				</p>
			<?php endif; ?>

			<form method="post" style="display:flex;flex-wrap:wrap;gap:8px;align-items:center;margin:0;">
				<?php wp_nonce_field( 'opinikoe_instant_setup_nonce' ); ?>
				<button type="submit" name="opinikoe_instant_setup" class="button button-primary">
					<?php echo ! empty( $others ) ? esc_html__( 'Instan Setup: Auto-Import & Nonaktifkan Plugin SEO Lain', 'opinikoe-seo' ) : esc_html__( 'Instan Setup & Auto-Import Data SEO', 'opinikoe-seo' ); ?>
				</button>
				<?php if ( ! empty( $others ) ) : ?>
					<button type="submit" name="opinikoe_deactivate_others" class="button">
						<?php esc_html_e( 'Nonaktifkan Plugin SEO Lain Saja', 'opinikoe-seo' ); ?>
					</button>
				<?php endif; ?>
				<a href="<?php echo esc_url( admin_url( 'admin.php?page=opinikoe-seo&tab=setup_awal' ) ); ?>" class="button">
					<?php esc_html_e( 'Buka Pengaturan Setup Awal', 'opinikoe-seo' ); ?>
				</a>
				<?php if ( empty( $others ) ) : ?>
					<button type="submit" name="opinikoe_dismiss_notice" class="button-link" style="margin-left:6px;"><?php esc_html_e( 'Tutup', 'opinikoe-seo' ); ?></button>
				<?php endif; ?>
			</form>
		</div>
		<?php
	}

	/**
	 * Render Admin Page with 3 main user-friendly groups + utility tabs.
	 */
	public function render_page() {
		$tab = isset( $_GET['tab'] ) ? sanitize_key( wp_unslash( $_GET['tab'] ) ) : 'setup_awal';
		?>
		<div class="wrap">
			<h1><?php esc_html_e( 'Opinikoe SEO — Ringan, Modular & Siap Google AI (2026)', 'opinikoe-seo' ); ?></h1>
			<?php settings_errors( 'opinikoe_seo' ); ?>

			<h2 class="nav-tab-wrapper">
				<a href="?page=opinikoe-seo&tab=setup_awal" class="nav-tab <?php echo 'setup_awal' === $tab ? 'nav-tab-active' : ''; ?>"><?php esc_html_e( '1. Setup Awal', 'opinikoe-seo' ); ?></a>
				<a href="?page=opinikoe-seo&tab=core_seo" class="nav-tab <?php echo 'core_seo' === $tab ? 'nav-tab-active' : ''; ?>"><?php esc_html_e( '2. Core SEO', 'opinikoe-seo' ); ?></a>
				<a href="?page=opinikoe-seo&tab=auto_seo" class="nav-tab <?php echo 'auto_seo' === $tab ? 'nav-tab-active' : ''; ?>"><?php esc_html_e( '3. Auto SEO', 'opinikoe-seo' ); ?></a>
				<a href="?page=opinikoe-seo&tab=ai_assistant" class="nav-tab <?php echo 'ai_assistant' === $tab ? 'nav-tab-active' : ''; ?>"><?php esc_html_e( '4. Asisten AI', 'opinikoe-seo' ); ?></a>
				<a href="?page=opinikoe-seo&tab=sitemap" class="nav-tab <?php echo 'sitemap' === $tab ? 'nav-tab-active' : ''; ?>"><?php esc_html_e( 'Sitemap', 'opinikoe-seo' ); ?></a>
				<a href="?page=opinikoe-seo&tab=redirections" class="nav-tab <?php echo 'redirections' === $tab ? 'nav-tab-active' : ''; ?>"><?php esc_html_e( 'Redirections', 'opinikoe-seo' ); ?></a>
				<a href="?page=opinikoe-seo&tab=404" class="nav-tab <?php echo '404' === $tab ? 'nav-tab-active' : ''; ?>"><?php esc_html_e( '404 Monitor', 'opinikoe-seo' ); ?></a>
				<a href="?page=opinikoe-seo&tab=migrator" class="nav-tab <?php echo 'migrator' === $tab ? 'nav-tab-active' : ''; ?>"><?php esc_html_e( 'Migrasi Tools', 'opinikoe-seo' ); ?></a>
				<a href="?page=opinikoe-seo&tab=about" class="nav-tab <?php echo 'about' === $tab ? 'nav-tab-active' : ''; ?>"><?php esc_html_e( 'About', 'opinikoe-seo' ); ?></a>
			</h2>

			<?php
			if ( in_array( $tab, [ 'setup_awal', 'core_seo', 'auto_seo' ], true ) ) {
				$this->render_ai_setup_audit_box();
			}

			if ( 'core_seo' === $tab ) {
				$this->render_core_seo_tab();
			} elseif ( 'auto_seo' === $tab ) {
				$this->render_auto_seo_tab();
			} elseif ( 'ai_assistant' === $tab ) {
				$this->render_ai_assistant_tab();
			} elseif ( 'sitemap' === $tab ) {
				$this->render_sitemap_tab();
			} elseif ( 'redirections' === $tab ) {
				$this->render_redirections_tab();
			} elseif ( '404' === $tab ) {
				$this->render_404_tab();
			} elseif ( 'migrator' === $tab ) {
				$this->render_migrator_tab();
			} elseif ( 'about' === $tab ) {
				$this->render_about_tab();
			} else {
				$this->render_setup_awal_tab();
			}
			?>
			<div style="margin-top:24px;padding-top:12px;border-top:1px solid #dcdcde;font-size:12px;color:#64748b;display:flex;justify-content:space-between;flex-wrap:wrap;gap:8px;">
				<span><?php echo esc_html( sprintf( 'Opinikoe SEO v%s — Dikembangkan oleh Opinikoe.id', OPINIKOE_SEO_VERSION ) ); ?></span>
				<span>
					<a href="<?php echo esc_url( 'https://www.opinikoe.id/' ); ?>" target="_blank" rel="noopener noreferrer"><?php esc_html_e( 'Situs Resmi Opinikoe.id', 'opinikoe-seo' ); ?></a>
					&bull;
					<a href="<?php echo esc_url( admin_url( 'admin.php?page=opinikoe-seo&tab=about' ) ); ?>"><?php esc_html_e( 'Tentang & Dokumentasi', 'opinikoe-seo' ); ?></a>
				</span>
			</div>
		</div>
		<?php
	}

	/**
	 * Tab 1: Setup Awal (Isi Sekali).
	 */
	private function render_setup_awal_tab() {
		$settings = get_option( 'opinikoe_seo_settings', [] );
		$kg_type  = $settings['knowledgegraph_type'] ?? 'Organization';
		?>
		<form method="post">
			<?php wp_nonce_field( 'opinikoe_setup_awal_nonce' ); ?>
			<p class="description" style="margin-top:12px;">Bagian ini berisi identitas unik website Anda. Cukup diisi <strong>1 kali saat setup awal</strong> (atau gunakan tab <em>Migrasi Rank Math</em> untuk mengisi otomatis dari pengaturan lama).</p>

			<h3><?php esc_html_e( 'A. Identitas Website & Google Knowledge Graph', 'opinikoe-seo' ); ?></h3>
			<table class="form-table">
				<tr>
					<th><?php esc_html_e( 'Tipe Pemilik Situs', 'opinikoe-seo' ); ?></th>
					<td>
						<label style="margin-right:16px;"><input type="radio" name="knowledgegraph_type" value="Organization" <?php checked( $kg_type, 'Organization' ); ?> /> Organization / Media</label>
						<label><input type="radio" name="knowledgegraph_type" value="Person" <?php checked( $kg_type, 'Person' ); ?> /> Person / Blog Pribadi</label>
					</td>
				</tr>
				<tr>
					<th><label for="site_name"><?php esc_html_e( 'Website Name', 'opinikoe-seo' ); ?></label></th>
					<td><input type="text" id="site_name" name="site_name" value="<?php echo esc_attr( $settings['site_name'] ?? get_bloginfo( 'name' ) ); ?>" class="regular-text" /></td>
				</tr>
				<tr>
					<th><label for="website_alternate_name"><?php esc_html_e( 'Website Alternate Name', 'opinikoe-seo' ); ?></label></th>
					<td><input type="text" id="website_alternate_name" name="website_alternate_name" value="<?php echo esc_attr( $settings['website_alternate_name'] ?? '' ); ?>" class="regular-text" placeholder="contoh: opinikoe" /></td>
				</tr>
				<tr>
					<th><label for="knowledgegraph_name"><?php esc_html_e( 'Organization / Person Name', 'opinikoe-seo' ); ?></label></th>
					<td><input type="text" id="knowledgegraph_name" name="knowledgegraph_name" value="<?php echo esc_attr( $settings['knowledgegraph_name'] ?? get_bloginfo( 'name' ) ); ?>" class="regular-text" placeholder="contoh: OpiniKoe" /></td>
				</tr>
				<tr>
					<th><label for="knowledgegraph_logo"><?php esc_html_e( 'Logo URL', 'opinikoe-seo' ); ?></label></th>
					<td><?php $this->render_image_picker_field( 'knowledgegraph_logo', 'knowledgegraph_logo', $settings['knowledgegraph_logo'] ?? '', 'https://.../logo.png' ); ?></td>
				</tr>
			</table>

			<hr/>
			<h3><?php esc_html_e( 'B. Beranda (Homepage) & Gambar Share Default', 'opinikoe-seo' ); ?></h3>
			<table class="form-table">
				<tr>
					<th><label for="homepage_title"><?php esc_html_e( 'Homepage Title', 'opinikoe-seo' ); ?></label></th>
					<td>
						<input type="text" id="homepage_title" name="homepage_title" value="<?php echo esc_attr( $settings['homepage_title'] ?? '%sitename% %sep% %sitedesc%' ); ?>" class="large-text" />
						<p class="description">Variabel: <code>%sitename%</code>, <code>%sitedesc%</code>, <code>%sep%</code>, <code>%currentyear%</code></p>
					</td>
				</tr>
				<tr>
					<th><label for="homepage_description"><?php esc_html_e( 'Homepage Meta Description', 'opinikoe-seo' ); ?></label></th>
					<td><textarea id="homepage_description" name="homepage_description" rows="2" class="large-text"><?php echo esc_textarea( $settings['homepage_description'] ?? '' ); ?></textarea></td>
				</tr>
				<tr>
					<th><label for="homepage_og_title"><?php esc_html_e( 'Homepage Social Title (WA/FB/LinkedIn)', 'opinikoe-seo' ); ?></label></th>
					<td><input type="text" id="homepage_og_title" name="homepage_og_title" value="<?php echo esc_attr( $settings['homepage_og_title'] ?? '' ); ?>" class="large-text" placeholder="Kosongkan untuk mengikuti Homepage Title" /></td>
				</tr>
				<tr>
					<th><label for="default_og_image"><?php esc_html_e( 'Default Social Image (OG Image URL)', 'opinikoe-seo' ); ?></label></th>
					<td><?php $this->render_image_picker_field( 'default_og_image', 'default_og_image', $settings['default_og_image'] ?? '', 'https://.../default-og.jpg' ); ?></td>
				</tr>
			</table>

			<hr/>
			<h3><?php esc_html_e( 'C. Struktur URL & Verifikasi Webmaster Tools', 'opinikoe-seo' ); ?></h3>
			<table class="form-table">
				<tr>
					<th><?php esc_html_e( 'Strip Category Base', 'opinikoe-seo' ); ?></th>
					<td><label><input type="checkbox" name="strip_category_base" value="1" <?php checked( ! empty( $settings['strip_category_base'] ) ); ?> /> <?php esc_html_e( 'Hapus /category/ dari URL kategori (misal: opinikoe.id/opini/)', 'opinikoe-seo' ); ?></label></td>
				</tr>
				<tr>
					<th><?php esc_html_e( 'Webmaster Verification IDs', 'opinikoe-seo' ); ?></th>
					<td>
						<p style="margin:0 0 6px;"><label>Google Search Console: <input type="text" name="google_verify" value="<?php echo esc_attr( $settings['google_verify'] ?? '' ); ?>" class="regular-text" /></label></p>
						<p style="margin:0 0 6px;"><label>Bing Webmaster: <input type="text" name="bing_verify" value="<?php echo esc_attr( $settings['bing_verify'] ?? '' ); ?>" class="regular-text" /></label></p>
						<p style="margin:0 0 6px;"><label>Yandex: <input type="text" name="yandex_verify" value="<?php echo esc_attr( $settings['yandex_verify'] ?? '' ); ?>" class="regular-text" /></label></p>
						<p style="margin:0;"><label>Baidu: <input type="text" name="baidu_verify" value="<?php echo esc_attr( $settings['baidu_verify'] ?? '' ); ?>" class="regular-text" /></label></p>
					</td>
				</tr>
			</table>
			<p><button type="submit" name="opinikoe_save_setup_awal" class="button button-primary"><?php esc_html_e( 'Simpan Setup Awal', 'opinikoe-seo' ); ?></button></p>
		</form>
		<script>
		(function($){
			$('.opinikoe-media-upload').on('click', function(e){
				e.preventDefault();
				var wrap = $(this).closest('.opinikoe-image-field');
				var input = wrap.find('input[type="url"]');
				var prev = wrap.find('.opinikoe-image-preview');
				var frame = wp.media({ title: 'Pilih atau Upload Gambar', button: { text: 'Gunakan Gambar Ini' }, library: { type: 'image' }, multiple: false });
				frame.on('select', function(){
					var att = frame.state().get('selection').first().toJSON();
					if (att && att.url) {
						input.val(att.url).trigger('input');
						prev.find('img').attr('src', att.url);
						prev.show();
					}
				});
				frame.open();
			});
			$('.opinikoe-media-clear').on('click', function(e){
				e.preventDefault();
				var wrap = $(this).closest('.opinikoe-image-field');
				wrap.find('input[type="url"]').val('');
				wrap.find('.opinikoe-image-preview').hide().find('img').attr('src', '');
			});
			$('.opinikoe-image-field input[type="url"]').on('input change', function(){
				var wrap = $(this).closest('.opinikoe-image-field');
				var val = $.trim($(this).val());
				var prev = wrap.find('.opinikoe-image-preview');
				if (/^https?:\/\//i.test(val)) {
					prev.find('img').attr('src', val);
					prev.show();
				} else {
					prev.hide();
				}
			});
		})(jQuery);
		</script>
		<?php
	}

	/**
	 * Render reusable image URL input + Media Library Upload button + small preview.
	 *
	 * @param string $id          Input ID.
	 * @param string $name        Input name.
	 * @param string $value       Current URL.
	 * @param string $placeholder Placeholder URL.
	 */
	private function render_image_picker_field( $id, $name, $value, $placeholder ) {
		$has_img = ! empty( $value ) && preg_match( '/^https?:\/\//i', $value );
		?>
		<div class="opinikoe-image-field">
			<div style="display:flex;flex-wrap:wrap;gap:6px;align-items:center;">
				<input type="url" id="<?php echo esc_attr( $id ); ?>" name="<?php echo esc_attr( $name ); ?>" value="<?php echo esc_attr( $value ); ?>" class="regular-text" style="flex:1;min-width:260px;" placeholder="<?php echo esc_attr( $placeholder ); ?>" />
				<button type="button" class="button opinikoe-media-upload"><?php esc_html_e( 'Pilih / Upload Gambar', 'opinikoe-seo' ); ?></button>
				<button type="button" class="button opinikoe-media-clear"><?php esc_html_e( 'Hapus', 'opinikoe-seo' ); ?></button>
			</div>
			<div class="opinikoe-image-preview" style="margin-top:8px;<?php echo $has_img ? '' : 'display:none;'; ?>">
				<img src="<?php echo $has_img ? esc_url( $value ) : ''; ?>" alt="Preview" style="max-height:64px;max-width:160px;object-fit:contain;border:1px solid #dcdcde;border-radius:4px;padding:3px;background:#fff;" />
			</div>
		</div>
		<?php
	}

	/**
	 * Tab 2: Core SEO & AI (Kontrol Utama).
	 */
	private function render_core_seo_tab() {
		$modules  = get_option( 'opinikoe_seo_modules', Opinikoe_SEO::default_modules() );
		$settings = get_option( 'opinikoe_seo_settings', [] );

		$global_robots = isset( $settings['global_robots'] ) && is_array( $settings['global_robots'] ) ? $settings['global_robots'] : [ 'index' ];
		$max_snippet   = $settings['max_snippet'] ?? '-1';
		$max_video     = $settings['max_video_preview'] ?? '-1';
		$max_image     = $settings['max_image_preview'] ?? 'large';
		$sep           = $settings['title_separator'] ?? '–';

		$module_labels = [
			'head_meta'    => 'Head Meta, Canonical, Open Graph (WA/FB/Telegram/LinkedIn) & Twitter Card',
			'schema'       => 'Schema JSON-LD (Article / OpinionNewsArticle + E-E-A-T Author)',
			'sitemap'      => 'XML Sitemap Index (/sitemap_index.xml) & AI Robots.txt',
			'llms_txt'     => 'LLMs.txt Markdown Endpoint (/llms.txt)',
			'redirections' => 'Redirection Manager (301/302/410) & Auto Post Redirect',
			'404_monitor'  => '404 Error Monitor',
			'image_seo'    => 'Image SEO (Auto Alt) & Social Share Buttons',
			'breadcrumbs'  => 'Breadcrumbs Shortcode ([opinikoe_breadcrumbs])',
		];
		?>
		<form method="post">
			<?php wp_nonce_field( 'opinikoe_core_seo_nonce' ); ?>
			<h3><?php esc_html_e( 'A. Modul Core Aktif (Zero-Bloat Modular Loader)', 'opinikoe-seo' ); ?></h3>
			<table class="form-table">
				<tr>
					<th><?php esc_html_e( 'Aktifkan Modul', 'opinikoe-seo' ); ?></th>
					<td>
						<?php foreach ( $module_labels as $slug => $label ) : ?>
							<label style="display:block;margin-bottom:6px;"><input type="checkbox" name="modules[<?php echo esc_attr( $slug ); ?>]" value="1" <?php checked( ! empty( $modules[ $slug ] ) ); ?> /> <?php echo esc_html( $label ); ?></label>
						<?php endforeach; ?>
					</td>
				</tr>
				<tr>
					<th><?php esc_html_e( 'Tombol Share Sosial Media', 'opinikoe-seo' ); ?></th>
					<td>
						<label style="display:block;margin-bottom:8px;"><input type="checkbox" name="social_share_auto" value="1" <?php checked( ! isset( $settings['social_share_auto'] ) || ! empty( $settings['social_share_auto'] ) ); ?> /> <?php esc_html_e( 'Tampilkan tombol share ringan otomatis di bawah artikel', 'opinikoe-seo' ); ?></label>
						<?php
						$enabled_socials = isset( $settings['social_share_platforms'] ) && is_array( $settings['social_share_platforms'] )
							? $settings['social_share_platforms']
							: [ 'whatsapp', 'telegram', 'facebook', 'linkedin', 'x' ];
						$social_opts     = [
							'whatsapp' => 'WhatsApp',
							'telegram' => 'Telegram',
							'facebook' => 'Facebook',
							'linkedin' => 'LinkedIn',
							'x'        => 'X (Twitter)',
						];
						foreach ( $social_opts as $s_slug => $s_label ) :
							?>
							<label style="display:inline-block;margin-right:14px;"><input type="checkbox" name="social_share_platforms[]" value="<?php echo esc_attr( $s_slug ); ?>" <?php checked( in_array( $s_slug, $enabled_socials, true ) ); ?> /> <?php echo esc_html( $s_label ); ?></label>
						<?php endforeach; ?>
						<p class="description">Centang/hapus centang platform yang ingin ditampilkan. Shortcode manual: <code>[opinikoe_share]</code>.</p>
					</td>
				</tr>
			</table>

			<hr/>
			<h3><?php esc_html_e( 'B. Robots Meta, Separator & Template (Posts, Pages, Categories)', 'opinikoe-seo' ); ?></h3>
			<table class="form-table">
				<tr>
					<th><?php esc_html_e( 'Global Robots Meta', 'opinikoe-seo' ); ?></th>
					<td>
						<?php
						foreach ( [ 'index' => 'Index', 'noindex' => 'No Index', 'nofollow' => 'No Follow', 'noarchive' => 'No Archive', 'noimageindex' => 'No Image Index', 'nosnippet' => 'No Snippet' ] as $val => $label ) :
							?>
							<label style="display:inline-block;min-width:130px;margin-bottom:6px;"><input type="checkbox" name="global_robots[]" value="<?php echo esc_attr( $val ); ?>" <?php checked( in_array( $val, $global_robots, true ) ); ?> /> <?php echo esc_html( $label ); ?></label>
						<?php endforeach; ?>
					</td>
				</tr>
				<tr>
					<th><?php esc_html_e( 'Advanced Robots Meta', 'opinikoe-seo' ); ?></th>
					<td>
						<label style="margin-right:16px;">Snippet: <input type="number" name="max_snippet" value="<?php echo esc_attr( $max_snippet ); ?>" style="width:75px;" /></label>
						<label style="margin-right:16px;">Video: <input type="number" name="max_video_preview" value="<?php echo esc_attr( $max_video ); ?>" style="width:75px;" /></label>
						<label>Image:
							<select name="max_image_preview">
								<option value="large" <?php selected( $max_image, 'large' ); ?>>Large</option>
								<option value="standard" <?php selected( $max_image, 'standard' ); ?>>Standard</option>
								<option value="none" <?php selected( $max_image, 'none' ); ?>>None</option>
							</select>
						</label>
					</td>
				</tr>
				<tr>
					<th><?php esc_html_e( 'Separator Character', 'opinikoe-seo' ); ?></th>
					<td>
						<?php foreach ( [ '–', '-', '|', '•', '»', '/' ] as $char ) : ?>
							<label style="display:inline-block;margin-right:10px;padding:3px 9px;border:1px solid #ccc;border-radius:4px;"><input type="radio" name="title_separator" value="<?php echo esc_attr( $char ); ?>" <?php checked( $sep, $char ); ?> /> <strong><?php echo esc_html( $char ); ?></strong></label>
						<?php endforeach; ?>
					</td>
				</tr>
				<tr>
					<th><label for="post_title_template"><?php esc_html_e( 'Single Post Title & Schema', 'opinikoe-seo' ); ?></label></th>
					<td>
						<input type="text" id="post_title_template" name="post_title_template" value="<?php echo esc_attr( $settings['post_title_template'] ?? '%title% %sep% %sitename%' ); ?>" class="regular-text" />
						<?php $ps = $settings['default_schema_type'] ?? 'Article'; ?>
						<select name="default_schema_type">
							<option value="Article" <?php selected( $ps, 'Article' ); ?>>Article</option>
							<option value="BlogPosting" <?php selected( $ps, 'BlogPosting' ); ?>>BlogPosting</option>
							<option value="OpinionNewsArticle" <?php selected( $ps, 'OpinionNewsArticle' ); ?>>OpinionNewsArticle</option>
							<option value="NewsArticle" <?php selected( $ps, 'NewsArticle' ); ?>>NewsArticle</option>
						</select>
						<br/><input type="text" name="post_description_template" value="<?php echo esc_attr( $settings['post_description_template'] ?? '%seo_description%' ); ?>" class="regular-text" style="margin-top:6px;" placeholder="Single Post Description Template" />
					</td>
				</tr>
				<tr>
					<th><label for="page_title_template"><?php esc_html_e( 'Single Page Title & Schema', 'opinikoe-seo' ); ?></label></th>
					<td>
						<input type="text" id="page_title_template" name="page_title_template" value="<?php echo esc_attr( $settings['page_title_template'] ?? '%title% %sep% %sitename%' ); ?>" class="regular-text" />
						<?php $pgs = $settings['page_schema_type'] ?? 'none'; ?>
						<select name="page_schema_type">
							<option value="none" <?php selected( $pgs, 'none' ); ?>>None</option>
							<option value="WebPage" <?php selected( $pgs, 'WebPage' ); ?>>WebPage</option>
							<option value="Article" <?php selected( $pgs, 'Article' ); ?>>Article</option>
						</select>
						<label style="margin-left:10px;"><input type="checkbox" name="page_robots_noindex" value="1" <?php checked( ! empty( $settings['page_robots_noindex'] ) ); ?> /> Noindex Pages</label>
						<br/><input type="text" name="page_description_template" value="<?php echo esc_attr( $settings['page_description_template'] ?? '%seo_description%' ); ?>" class="regular-text" style="margin-top:6px;" placeholder="Single Page Description Template" />
					</td>
				</tr>
				<tr>
					<th><label for="category_title_template"><?php esc_html_e( 'Category Archive Templates', 'opinikoe-seo' ); ?></label></th>
					<td>
						<input type="text" id="category_title_template" name="category_title_template" value="<?php echo esc_attr( $settings['category_title_template'] ?? '%term% %sep% %sitename%' ); ?>" class="regular-text" />
						<label style="margin-left:10px;"><input type="checkbox" name="category_robots_noindex" value="1" <?php checked( ! empty( $settings['category_robots_noindex'] ) ); ?> /> Noindex Categories</label>
						<br/><input type="text" name="category_description_template" value="<?php echo esc_attr( $settings['category_description_template'] ?? '%term_description%' ); ?>" class="regular-text" style="margin-top:6px;" placeholder="Category Description Template" />
					</td>
				</tr>
			</table>

			<hr/>
			<h3><?php esc_html_e( 'C. AI Crawlers (robots.txt) & /llms.txt', 'opinikoe-seo' ); ?></h3>
			<table class="form-table">
				<tr>
					<th><label for="ai_crawler_policy"><?php esc_html_e( 'Kebijakan AI Crawler', 'opinikoe-seo' ); ?></label></th>
					<td>
						<?php $pol = $settings['ai_crawler_policy'] ?? 'allow_google_block_scrapers'; ?>
						<select id="ai_crawler_policy" name="ai_crawler_policy">
							<option value="allow_google_block_scrapers" <?php selected( $pol, 'allow_google_block_scrapers' ); ?>>Izinkan Googlebot & AI Overviews, Blokir GPTBot/CCBot</option>
							<option value="allow_all" <?php selected( $pol, 'allow_all' ); ?>>Izinkan Semua Crawler</option>
							<option value="block_all_ai" <?php selected( $pol, 'block_all_ai' ); ?>>Blokir Semua AI Training Crawlers</option>
						</select>
					</td>
				</tr>
				<tr>
					<th><label for="llms_summary"><?php esc_html_e( 'Ringkasan /llms.txt', 'opinikoe-seo' ); ?></label></th>
					<td>
						<textarea id="llms_summary" name="llms_summary" rows="2" class="large-text"><?php echo esc_textarea( $settings['llms_summary'] ?? get_bloginfo( 'description' ) ); ?></textarea>
						<p class="description">Endpoint: <a href="<?php echo esc_url( home_url( '/llms.txt' ) ); ?>" target="_blank"><?php echo esc_html( home_url( '/llms.txt' ) ); ?></a> | Batas artikel: <input type="number" name="llms_limit" value="<?php echo esc_attr( $settings['llms_limit'] ?? 50 ); ?>" min="5" max="500" style="width:75px;" /></p>
					</td>
				</tr>
				<tr>
					<th><label for="custom_robots_txt"><?php esc_html_e( 'Custom robots.txt (Opsional)', 'opinikoe-seo' ); ?></label></th>
					<td><textarea id="custom_robots_txt" name="custom_robots_txt" rows="3" class="large-text" placeholder="Kosongkan untuk menggunakan generator otomatis di atas..."><?php echo esc_textarea( $settings['custom_robots_txt'] ?? '' ); ?></textarea></td>
				</tr>
			</table>
			<p><button type="submit" name="opinikoe_save_core_seo" class="button button-primary"><?php esc_html_e( 'Simpan Core SEO & AI', 'opinikoe-seo' ); ?></button></p>
		</form>
		<?php
	}

	/**
	 * Tab 4: Asisten AI & Daftar Profil API.
	 */
	private function render_ai_assistant_tab() {
		$settings = get_option( 'opinikoe_seo_settings', [] );
		?>
		<form method="post">
			<?php wp_nonce_field( 'opinikoe_ai_settings_nonce' ); ?>
			<h3><?php esc_html_e( 'Pengaturan Asisten AI (Aktifkan & Pilih Model)', 'opinikoe-seo' ); ?></h3>
			<table class="form-table">
				<tr>
					<th><?php esc_html_e( 'Aktifkan Asisten AI', 'opinikoe-seo' ); ?></th>
					<td><label><input type="checkbox" name="ai_enabled" value="1" <?php checked( ! empty( $settings['ai_enabled'] ) ); ?> /> <?php esc_html_e( 'Aktifkan Optimasi Artikel, Review Paragraf & Audit Setup AI', 'opinikoe-seo' ); ?></label></td>
				</tr>
			</table>
			<p><button type="submit" name="opinikoe_save_ai_settings" class="button button-primary"><?php esc_html_e( 'Simpan Status AI', 'opinikoe-seo' ); ?></button></p>
		</form>

		<hr/>
		<h3><?php esc_html_e( 'Daftar Profil API AI (Utama & Auto-Fallback Cadangan)', 'opinikoe-seo' ); ?></h3>
		<p class="description"><?php esc_html_e( 'Menambahkan API baru tidak akan menghapus API lama. Jika profil Utama kehabisan kuota gratis, sistem otomatis beralih ke profil Cadangan.', 'opinikoe-seo' ); ?></p>
		<?php
		$profiles = Opinikoe_SEO_AI::get_profiles();
		$presets  = Opinikoe_SEO_AI::get_provider_presets();
		?>
		<table class="wp-list-table widefat fixed striped" style="margin:10px 0 18px;">
			<thead>
				<tr>
					<th>Nama Profil</th>
					<th>Provider</th>
					<th>Model</th>
					<th>API Key</th>
					<th>Status</th>
					<th style="width:290px;">Aksi</th>
				</tr>
			</thead>
			<tbody>
			<?php if ( empty( $profiles ) ) : ?>
				<tr><td colspan="6"><?php esc_html_e( 'Belum ada profil API AI. Tambahkan satu di form di bawah.', 'opinikoe-seo' ); ?></td></tr>
			<?php else : ?>
				<?php foreach ( $profiles as $p ) : ?>
					<?php
					$st         = $p['status'] ?? 'inactive';
					$badge_bg   = 'primary' === $st ? '#16a34a' : ( 'backup' === $st ? '#2563eb' : '#6b7280' );
					$badge_text = 'primary' === $st ? 'Utama (Aktif)' : ( 'backup' === $st ? 'Cadangan (Fallback)' : 'Nonaktif' );
					$masked_key = ! empty( $p['api_key'] ) ? '••••' . substr( $p['api_key'], -4 ) : '-';
					?>
					<tr>
						<td><strong><?php echo esc_html( $p['label'] ); ?></strong></td>
						<td><?php echo esc_html( $presets[ $p['provider'] ]['label'] ?? $p['provider'] ); ?></td>
						<td><code><?php echo esc_html( $p['model'] ); ?></code></td>
						<td><code><?php echo esc_html( $masked_key ); ?></code></td>
						<td><span style="background:<?php echo esc_attr( $badge_bg ); ?>;color:#fff;padding:2px 8px;border-radius:10px;font-size:11px;font-weight:600;"><?php echo esc_html( $badge_text ); ?></span></td>
						<td>
							<?php if ( 'primary' !== $st ) : ?>
								<a href="<?php echo esc_url( wp_nonce_url( admin_url( 'admin.php?page=opinikoe-seo&tab=ai_assistant&ai_action=primary&profile_id=' . $p['id'] ), 'opinikoe_ai_profile_action' ) ); ?>" class="button button-small button-primary">Jadikan Utama</a>
							<?php endif; ?>
							<?php if ( 'backup' !== $st ) : ?>
								<a href="<?php echo esc_url( wp_nonce_url( admin_url( 'admin.php?page=opinikoe-seo&tab=ai_assistant&ai_action=backup&profile_id=' . $p['id'] ), 'opinikoe_ai_profile_action' ) ); ?>" class="button button-small">Cadangan</a>
							<?php endif; ?>
							<?php if ( 'inactive' !== $st ) : ?>
								<a href="<?php echo esc_url( wp_nonce_url( admin_url( 'admin.php?page=opinikoe-seo&tab=ai_assistant&ai_action=inactive&profile_id=' . $p['id'] ), 'opinikoe_ai_profile_action' ) ); ?>" class="button button-small">Nonaktif</a>
							<?php endif; ?>
							<button type="button" class="button button-small opinikoe-test-profile-btn" data-id="<?php echo esc_attr( $p['id'] ); ?>">Test</button>
							<a href="<?php echo esc_url( wp_nonce_url( admin_url( 'admin.php?page=opinikoe-seo&tab=ai_assistant&ai_action=delete&profile_id=' . $p['id'] ), 'opinikoe_ai_profile_action' ) ); ?>" class="button button-small" style="color:#b91c1c;">Hapus</a>
							<div class="opinikoe-prof-test-res" style="font-size:11px;margin-top:4px;"></div>
						</td>
					</tr>
				<?php endforeach; ?>
			<?php endif; ?>
			</tbody>
		</table>

		<h4><?php esc_html_e( '+ Tambah Profil API AI Baru', 'opinikoe-seo' ); ?></h4>
		<form method="post" style="background:#fff;border:1px solid #dcdcde;border-radius:6px;padding:14px;max-width:760px;">
			<?php wp_nonce_field( 'opinikoe_ai_profile_nonce' ); ?>
			<table class="form-table" style="margin:0;">
				<tr>
					<th><label for="new_ai_label"><?php esc_html_e( 'Nama Profil', 'opinikoe-seo' ); ?></label></th>
					<td><input type="text" id="new_ai_label" name="new_ai_label" class="regular-text" placeholder="contoh: Gemini Flash Utama" /></td>
				</tr>
				<tr>
					<th><label for="opinikoe_ai_provider"><?php esc_html_e( 'Provider AI (Free Tier)', 'opinikoe-seo' ); ?></label></th>
					<td>
						<select id="opinikoe_ai_provider" name="new_ai_provider">
							<?php foreach ( $presets as $slug => $info ) : ?>
								<option value="<?php echo esc_attr( $slug ); ?>"><?php echo esc_html( $info['label'] ); ?></option>
							<?php endforeach; ?>
						</select>
						<a id="opinikoe_ai_key_link" href="<?php echo esc_url( $presets['gemini']['url'] ); ?>" target="_blank" rel="noopener" class="button button-small" style="margin-left:8px;"><?php esc_html_e( 'Ambil API Key Gratis', 'opinikoe-seo' ); ?></a>
					</td>
				</tr>
				<tr>
					<th><label for="opinikoe_ai_model"><?php esc_html_e( 'Pilih Model Free', 'opinikoe-seo' ); ?></label></th>
					<td>
						<select id="opinikoe_ai_model" name="new_ai_model" class="regular-text">
							<?php foreach ( $presets['gemini']['models'] as $m_id => $m_label ) : ?>
								<option value="<?php echo esc_attr( $m_id ); ?>"><?php echo esc_html( $m_label ); ?></option>
							<?php endforeach; ?>
						</select>
						<p class="description">Atau Model ID custom: <input type="text" name="new_ai_custom_model" class="regular-text" placeholder="opsional" /></p>
					</td>
				</tr>
				<tr>
					<th><label for="new_ai_api_key"><?php esc_html_e( 'API Key / Token', 'opinikoe-seo' ); ?></label></th>
					<td><input type="password" id="new_ai_api_key" name="new_ai_api_key" class="regular-text" required autocomplete="new-password" /></td>
				</tr>
				<tr id="opinikoe_cf_account_row" style="display:none;">
					<th><label for="new_ai_cf_account_id"><?php esc_html_e( 'Cloudflare Account ID', 'opinikoe-seo' ); ?></label></th>
					<td><input type="text" id="new_ai_cf_account_id" name="new_ai_cf_account_id" class="regular-text" /></td>
				</tr>
				<tr>
					<th><label for="new_ai_status"><?php esc_html_e( 'Peran Awal', 'opinikoe-seo' ); ?></label></th>
					<td>
						<select id="new_ai_status" name="new_ai_status">
							<option value="primary">Utama (Aktif Dipakai)</option>
							<option value="backup" selected>Cadangan (Auto-Fallback)</option>
							<option value="inactive">Nonaktif</option>
						</select>
					</td>
				</tr>
			</table>
			<p style="margin-bottom:0;"><button type="submit" name="opinikoe_add_ai_profile" class="button button-primary"><?php esc_html_e( 'Simpan & Tambah ke Daftar API', 'opinikoe-seo' ); ?></button></p>
		</form>
		<script>
		(function($){
			var presets = <?php echo wp_json_encode( $presets ); ?>;
			$('#opinikoe_ai_provider').on('change', function(){
				var p = $(this).val(), info = presets[p] || {};
				var sel = $('#opinikoe_ai_model').empty();
				if (info.models) {
					$.each(info.models, function(k, lbl){ sel.append($('<option></option>').val(k).text(lbl)); });
				}
				if (info.url) $('#opinikoe_ai_key_link').attr('href', info.url);
				$('#opinikoe_cf_account_row').toggle(p === 'cloudflare');
			});
			$('.opinikoe-test-profile-btn').on('click', function(){
				var btn = $(this), res = btn.siblings('.opinikoe-prof-test-res').text('Menguji...');
				$.post(ajaxurl, {
					action: 'opinikoe_ai_test',
					nonce: '<?php echo esc_js( wp_create_nonce( 'opinikoe_ai_nonce' ) ); ?>',
					profile_id: btn.data('id')
				}).done(function(r){
					res.css('color', r.success ? '#16a34a' : '#dc2626').text((r.data && r.data.message) || 'Selesai');
				}).fail(function(){
					res.css('color', '#dc2626').text('Gagal menghubungi server.');
				});
			});
		})(jQuery);
		</script>
		<?php
	}

	/**
	 * Render AI Setup Audit & Recommendations box for Setup 1, 2, and 3.
	 */
	private function render_ai_setup_audit_box() {
		?>
		<div style="background:#f0f6fc;border:1px solid #9ec5fe;border-radius:6px;padding:12px 16px;margin:12px 0;">
			<div style="display:flex;flex-wrap:wrap;justify-content:space-between;align-items:center;gap:10px;">
				<div>
					<strong><?php esc_html_e( '✨ Audit & Rekomendasi AI untuk Pengaturan SEO (Setup 1, 2, 3)', 'opinikoe-seo' ); ?></strong>
					<div style="font-size:12px;color:#50575e;"><?php esc_html_e( 'AI akan mengevaluasi identitas situs, kategori utama, dan setelan Anda saat ini lalu memberi saran optimasi siap pakai.', 'opinikoe-seo' ); ?></div>
				</div>
				<button type="button" id="opinikoe_audit_setup_btn" class="button button-primary"><?php esc_html_e( '✨ Audit & Beri Rekomendasi AI', 'opinikoe-seo' ); ?></button>
			</div>
			<div id="opinikoe_audit_setup_result" style="margin-top:10px;"></div>
		</div>
		<script>
		(function($){
			$('#opinikoe_audit_setup_btn').on('click', function(){
				var btn = $(this).prop('disabled', true).text('Menganalisis Setup 1, 2, 3...');
				var out = $('#opinikoe_audit_setup_result').html('<em>Menghubungi AI aktif...</em>');
				$.post(ajaxurl, {
					action: 'opinikoe_ai_audit_settings',
					nonce: '<?php echo esc_js( wp_create_nonce( 'opinikoe_ai_nonce' ) ); ?>'
				}).done(function(r){
					if (!r || !r.success || !r.data) {
						out.html('<div style="color:#b91c1c;">' + $('<div>').text((r && r.data && r.data.message) || 'Gagal mengaudit setup.').html() + '</div>');
						return;
					}
					var d = r.data;
					var form = $('<form method="post" style="background:#fff;border:1px solid #dcdcde;border-radius:4px;padding:12px;"></form>');
					form.append(<?php echo wp_json_encode( wp_nonce_field( 'opinikoe_apply_audit_nonce', '_wpnonce', true, false ) ); ?>);
					if (d.setup1_tips) form.append($('<p style="margin:0 0 6px;"><strong>Saran Setup 1 (Setup Awal):</strong> <span></span></p>').find('span').text(d.setup1_tips).end());
					if (d.setup2_tips) form.append($('<p style="margin:0 0 6px;"><strong>Saran Setup 2 (Core SEO &amp; AI):</strong> <span></span></p>').find('span').text(d.setup2_tips).end());
					if (d.setup3_tips) form.append($('<p style="margin:0 0 10px;"><strong>Saran Setup 3 (Auto-SEO):</strong> <span></span></p>').find('span').text(d.setup3_tips).end());
					if (d.homepage_title) {
						form.append($('<p style="margin:0 0 6px;font-size:12px;"><strong>Rekomendasi Homepage Title:</strong> <code></code></p>').find('code').text(d.homepage_title).end());
						form.append($('<input type="hidden" name="audit_homepage_title" />').val(d.homepage_title));
					}
					if (d.homepage_desc) {
						form.append($('<p style="margin:0 0 6px;font-size:12px;"><strong>Rekomendasi Homepage Description:</strong> <span></span></p>').find('span').text(d.homepage_desc).end());
						form.append($('<input type="hidden" name="audit_homepage_desc" />').val(d.homepage_desc));
					}
					if (d.llms_summary) {
						form.append($('<p style="margin:0 0 10px;font-size:12px;"><strong>Rekomendasi Ringkasan /llms.txt:</strong> <span></span></p>').find('span').text(d.llms_summary).end());
						form.append($('<input type="hidden" name="audit_llms_summary" />').val(d.llms_summary));
					}
					form.append('<button type="submit" name="opinikoe_apply_ai_audit" class="button button-primary button-small">Terapkan Rekomendasi ke Setup 1 &amp; 2</button>');
					out.empty().append(form);
				}).fail(function(){
					out.html('<div style="color:#b91c1c;">Gagal menghubungi server WordPress.</div>');
				}).always(function(){
					btn.prop('disabled', false).text('✨ Audit & Beri Rekomendasi AI');
				});
			});
		})(jQuery);
		</script>
		<?php
	}

	/**
	 * Tab 3: Fitur Otomatis (Auto-SEO).
	 */
	private function render_auto_seo_tab() {
		$settings = get_option( 'opinikoe_seo_settings', [] );
		?>
		<form method="post">
			<?php wp_nonce_field( 'opinikoe_auto_seo_nonce' ); ?>
			<p class="description" style="margin-top:12px;">Fitur di bawah ini mengikuti <strong>standar terbaik Google SEO</strong> secara otomatis tanpa perlu konfigurasi rumit per artikel.</p>

			<h3><?php esc_html_e( 'Otomatisasi yang Selalu Aktif (Zero-Config)', 'opinikoe-seo' ); ?></h3>
			<ul style="list-style:disc;padding-left:20px;line-height:1.8;">
				<li><strong>Auto Canonical URL</strong> — Mencegah duplicate content di seluruh halaman & artikel.</li>
				<li><strong>Auto Open Graph + Dimensi Gambar (`og:image:width/height`)</strong> — Memastikan preview WA, Telegram, FB, dan LinkedIn langsung muncul dengan gambar.</li>
				<li><strong>Auto Image `alt`</strong> — Mengisi atribut `alt` otomatis dari judul artikel jika gambar kosong.</li>
				<li><strong>Auto-Prune 404 Monitor</strong> — Membatasi tabel 404 maksimal 5.000 baris agar database tetap ringan.</li>
			</ul>

			<h3><?php esc_html_e( 'Otomatisasi dengan Kontrol Cepat', 'opinikoe-seo' ); ?></h3>
			<table class="form-table">
				<tr>
					<th><?php esc_html_e( 'Noindex Thin Content', 'opinikoe-seo' ); ?></th>
					<td>
						<label style="display:block;margin-bottom:6px;"><input type="checkbox" name="noindex_empty_archives" value="1" <?php checked( ! empty( $settings['noindex_empty_archives'] ) ); ?> /> <?php esc_html_e( 'Otomatis noindex Tag & Kategori kosong', 'opinikoe-seo' ); ?></label>
						<label style="display:block;margin-bottom:6px;"><input type="checkbox" name="noindex_author_archives" value="1" <?php checked( ! empty( $settings['noindex_author_archives'] ) ); ?> /> <?php esc_html_e( 'Otomatis noindex Author Archives', 'opinikoe-seo' ); ?></label>
						<label style="display:block;"><input type="checkbox" name="noindex_date_archives" value="1" <?php checked( ! empty( $settings['noindex_date_archives'] ) ); ?> /> <?php esc_html_e( 'Otomatis noindex Date Archives', 'opinikoe-seo' ); ?></label>
					</td>
				</tr>
				<tr>
					<th><?php esc_html_e( 'Redirect & Link Hygiene', 'opinikoe-seo' ); ?></th>
					<td>
						<label style="display:block;margin-bottom:6px;"><input type="checkbox" name="redirect_attachments" value="1" <?php checked( ! isset( $settings['redirect_attachments'] ) || ! empty( $settings['redirect_attachments'] ) ); ?> /> <?php esc_html_e( 'Otomatis Redirect Attachments ke artikel induk', 'opinikoe-seo' ); ?></label>
						<label style="display:block;margin-bottom:6px;"><input type="checkbox" name="auto_post_redirect" value="1" <?php checked( ! isset( $settings['auto_post_redirect'] ) || ! empty( $settings['auto_post_redirect'] ) ); ?> /> <?php esc_html_e( 'Auto Post Redirect (buat 301 otomatis saat slug berubah)', 'opinikoe-seo' ); ?></label>
						<label style="display:block;margin-bottom:6px;"><input type="checkbox" name="block_404_scanners" value="1" <?php checked( ! isset( $settings['block_404_scanners'] ) || ! empty( $settings['block_404_scanners'] ) ); ?> /> <?php esc_html_e( 'Auto-Block Bot Scanner 404 (.env, .git, up.php, db.php) dengan 410 Gone ringan tanpa beban tema', 'opinikoe-seo' ); ?></label>
						<label style="display:block;margin-bottom:6px;"><input type="checkbox" name="indexnow_enabled" value="1" <?php checked( ! isset( $settings['indexnow_enabled'] ) || ! empty( $settings['indexnow_enabled'] ) ); ?> /> <?php esc_html_e( 'IndexNow Instant Indexing (ping otomatis ke Bing/Yandex/Naver saat artikel terbit atau diperbarui)', 'opinikoe-seo' ); ?></label>
						<label style="display:block;margin-bottom:6px;"><input type="checkbox" name="optin_credit_link" value="1" <?php checked( ! empty( $settings['optin_credit_link'] ) ); ?> /> <?php esc_html_e( 'Dukung Opinikoe SEO: tampilkan kredit kecil "SEO by Opinikoe.id" di footer situs (opsional, default mati)', 'opinikoe-seo' ); ?></label>
						<label style="display:block;margin-bottom:8px;"><input type="checkbox" name="nofollow_external_links" value="1" <?php checked( ! empty( $settings['nofollow_external_links'] ) ); ?> /> <?php esc_html_e( 'Otomatis tambahkan rel="nofollow" ke link keluar', 'opinikoe-seo' ); ?></label>
						<label for="redirect_orphan_attachments"><?php esc_html_e( 'Target Orphan Attachments:', 'opinikoe-seo' ); ?></label>
						<input type="url" id="redirect_orphan_attachments" name="redirect_orphan_attachments" value="<?php echo esc_attr( $settings['redirect_orphan_attachments'] ?? home_url( '/' ) ); ?>" class="regular-text" />
					</td>
				</tr>
				<tr>
					<th><?php esc_html_e( 'Status IndexNow', 'opinikoe-seo' ); ?></th>
					<td>
						<?php
						$in_key  = Opinikoe_SEO_IndexNow::get_key();
						$in_last = get_option( 'opinikoe_seo_indexnow_last', [] );
						?>
						<code><?php echo esc_html( trailingslashit( home_url() ) . $in_key . '.txt' ); ?></code>
						<button type="submit" name="opinikoe_ping_indexnow" class="button button-small" style="margin-left:8px;"><?php esc_html_e( 'Ping 5 Artikel Terbaru Sekarang', 'opinikoe-seo' ); ?></button>
						<?php if ( ! empty( $in_last['time'] ) ) : ?>
							<p class="description" style="margin:6px 0 0;"><?php echo esc_html( sprintf( 'Ping terakhir: %s — %s (%s)', $in_last['time'], $in_last['status'] ?? '', $in_last['url'] ?? '' ) ); ?></p>
						<?php endif; ?>
					</td>
				</tr>
			</table>
			<p><button type="submit" name="opinikoe_save_auto_seo" class="button button-primary"><?php esc_html_e( 'Simpan Pengaturan Auto-SEO', 'opinikoe-seo' ); ?></button></p>
		</form>
		<?php
	}

	/**
	 * Tab 4: Sitemap Settings.
	 */
	private function render_sitemap_tab() {
		$settings = get_option( 'opinikoe_seo_settings', [] );
		?>
		<form method="post">
			<?php wp_nonce_field( 'opinikoe_seo_sitemap_nonce' ); ?>
			<h3><?php esc_html_e( 'XML Sitemap Index & Sub-Sitemaps', 'opinikoe-seo' ); ?></h3>
			<p>Sitemap Index: <a href="<?php echo esc_url( home_url( '/sitemap_index.xml' ) ); ?>" target="_blank"><?php echo esc_html( home_url( '/sitemap_index.xml' ) ); ?></a></p>
			<table class="form-table">
				<tr>
					<th><label for="sitemap_links_per_page"><?php esc_html_e( 'Links Per Sitemap', 'opinikoe-seo' ); ?></label></th>
					<td><input type="number" id="sitemap_links_per_page" name="sitemap_links_per_page" value="<?php echo esc_attr( $settings['sitemap_links_per_page'] ?? 200 ); ?>" min="10" max="1000" /></td>
				</tr>
				<tr>
					<th><?php esc_html_e( 'Images in Sitemaps', 'opinikoe-seo' ); ?></th>
					<td>
						<label style="display:block;margin-bottom:6px;"><input type="checkbox" name="sitemap_images" value="1" <?php checked( ! isset( $settings['sitemap_images'] ) || ! empty( $settings['sitemap_images'] ) ); ?> /> <?php esc_html_e( 'Sertakan gambar dari konten artikel di XML Sitemap', 'opinikoe-seo' ); ?></label>
						<label style="display:block;"><input type="checkbox" name="sitemap_featured_images" value="1" <?php checked( ! isset( $settings['sitemap_featured_images'] ) || ! empty( $settings['sitemap_featured_images'] ) ); ?> /> <?php esc_html_e( 'Include Featured Images', 'opinikoe-seo' ); ?></label>
					</td>
				</tr>
				<tr>
					<th><?php esc_html_e( 'Post Types & Taxonomies', 'opinikoe-seo' ); ?></th>
					<td>
						<label style="display:block;margin-bottom:6px;"><input type="checkbox" name="sitemap_include_posts" value="1" <?php checked( ! isset( $settings['sitemap_include_posts'] ) || ! empty( $settings['sitemap_include_posts'] ) ); ?> /> Posts (<code>/post-sitemap.xml</code>)</label>
						<label style="display:block;margin-bottom:6px;"><input type="checkbox" name="sitemap_include_pages" value="1" <?php checked( ! isset( $settings['sitemap_include_pages'] ) || ! empty( $settings['sitemap_include_pages'] ) ); ?> /> Pages (<code>/page-sitemap.xml</code>)</label>
						<label style="display:block;margin-bottom:6px;"><input type="checkbox" name="sitemap_include_categories" value="1" <?php checked( ! isset( $settings['sitemap_include_categories'] ) || ! empty( $settings['sitemap_include_categories'] ) ); ?> /> Categories (<code>/category-sitemap.xml</code>)</label>
						<label style="display:block;margin-bottom:6px;"><input type="checkbox" name="sitemap_include_tags" value="1" <?php checked( ! empty( $settings['sitemap_include_tags'] ) ); ?> /> Tags (<code>/post_tag-sitemap.xml</code>)</label>
						<label style="display:block;"><input type="checkbox" name="sitemap_include_empty_terms" value="1" <?php checked( ! empty( $settings['sitemap_include_empty_terms'] ) ); ?> /> <?php esc_html_e( 'Include Empty Terms', 'opinikoe-seo' ); ?></label>
					</td>
				</tr>
				<tr>
					<th><label for="sitemap_exclude_posts"><?php esc_html_e( 'Exclude Post IDs', 'opinikoe-seo' ); ?></label></th>
					<td><input type="text" id="sitemap_exclude_posts" name="sitemap_exclude_posts" value="<?php echo esc_attr( $settings['sitemap_exclude_posts'] ?? '' ); ?>" class="regular-text" placeholder="contoh: 12, 45, 98" /></td>
				</tr>
				<tr>
					<th><label for="sitemap_exclude_terms"><?php esc_html_e( 'Exclude Term IDs', 'opinikoe-seo' ); ?></label></th>
					<td><input type="text" id="sitemap_exclude_terms" name="sitemap_exclude_terms" value="<?php echo esc_attr( $settings['sitemap_exclude_terms'] ?? '' ); ?>" class="regular-text" placeholder="contoh: 3, 7" /></td>
				</tr>
			</table>

			<hr/>
			<h3><?php esc_html_e( 'HTML Sitemap', 'opinikoe-seo' ); ?></h3>
			<table class="form-table">
				<tr>
					<th><?php esc_html_e( 'Aktifkan HTML Sitemap', 'opinikoe-seo' ); ?></th>
					<td>
						<label style="display:block;margin-bottom:6px;"><input type="checkbox" name="html_sitemap_enabled" value="1" <?php checked( ! isset( $settings['html_sitemap_enabled'] ) || ! empty( $settings['html_sitemap_enabled'] ) ); ?> /> <?php esc_html_e( 'Aktifkan shortcode', 'opinikoe-seo' ); ?> <code>[opinikoe_html_sitemap]</code></label>
						<label style="display:block;"><input type="checkbox" name="html_sitemap_show_dates" value="1" <?php checked( ! isset( $settings['html_sitemap_show_dates'] ) || ! empty( $settings['html_sitemap_show_dates'] ) ); ?> /> <?php esc_html_e( 'Tampilkan tanggal terbit artikel', 'opinikoe-seo' ); ?></label>
					</td>
				</tr>
			</table>
			<p><button type="submit" name="opinikoe_seo_save_sitemap" class="button button-primary"><?php esc_html_e( 'Simpan Pengaturan Sitemap', 'opinikoe-seo' ); ?></button></p>
		</form>
		<?php
	}

	/**
	 * Tab 5: Redirections Manager.
	 */
	private function render_redirections_tab() {
		global $wpdb;
		$table        = $wpdb->prefix . 'opinikoe_redirections';
		$prefill_src  = isset( $_GET['source'] ) ? sanitize_text_field( wp_unslash( $_GET['source'] ) ) : '';
		$redirections = $wpdb->get_results( "SELECT * FROM {$table} ORDER BY id DESC LIMIT 100" ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		?>
		<h3><?php esc_html_e( 'Tambah Aturan Redirect Baru', 'opinikoe-seo' ); ?></h3>
		<form method="post" style="margin-bottom:20px;display:flex;gap:10px;align-items:center;">
			<?php wp_nonce_field( 'opinikoe_redirect_nonce' ); ?>
			<input type="text" name="source_url" value="<?php echo esc_attr( $prefill_src ); ?>" placeholder="/url-lama" required style="width:260px;" />
			<input type="url" name="target_url" placeholder="https://opinikoe.id/url-baru" style="width:320px;" />
			<select name="status_code">
				<option value="301">301 Permanent</option>
				<option value="302">302 Temporary</option>
				<option value="410">410 Content Deleted</option>
			</select>
			<button type="submit" name="opinikoe_add_redirect" class="button button-primary"><?php esc_html_e( 'Tambah Redirect', 'opinikoe-seo' ); ?></button>
		</form>

		<table class="wp-list-table widefat fixed striped">
			<thead><tr><th>Source</th><th>Target</th><th>Kode</th><th>Hits</th><th>Aksi</th></tr></thead>
			<tbody>
			<?php if ( empty( $redirections ) ) : ?>
				<tr><td colspan="5"><?php esc_html_e( 'Belum ada aturan redirect.', 'opinikoe-seo' ); ?></td></tr>
			<?php else : ?>
				<?php foreach ( $redirections as $r ) : ?>
					<tr>
						<td><code><?php echo esc_html( $r->source_url ); ?></code></td>
						<td><?php echo esc_html( $r->target_url ); ?></td>
						<td><?php echo esc_html( $r->status_code ); ?></td>
						<td><?php echo esc_html( $r->hits ); ?></td>
						<td><a href="<?php echo esc_url( wp_nonce_url( admin_url( 'admin.php?page=opinikoe-seo&tab=redirections&delete_redirect=' . $r->id ), 'opinikoe_del_redirect' ) ); ?>" class="button button-small">Hapus</a></td>
					</tr>
				<?php endforeach; ?>
			<?php endif; ?>
			</tbody>
		</table>
		<?php
	}

	/**
	 * Tab 6: 404 Monitor.
	 */
	private function render_404_tab() {
		global $wpdb;
		$table = $wpdb->prefix . 'opinikoe_404_logs';
		$logs  = $wpdb->get_results( "SELECT * FROM {$table} ORDER BY hits DESC, last_accessed DESC LIMIT 100" ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		?>
		<form method="post" style="margin:12px 0;display:flex;gap:8px;flex-wrap:wrap;">
			<?php wp_nonce_field( 'opinikoe_404_nonce' ); ?>
			<button type="submit" name="opinikoe_clean_404_bots" class="button button-primary"><?php esc_html_e( 'Hapus Log Bot Scanner (.env/.git/.php)', 'opinikoe-seo' ); ?></button>
			<button type="submit" name="opinikoe_clear_404" class="button"><?php esc_html_e( 'Bersihkan Semua Log 404', 'opinikoe-seo' ); ?></button>
		</form>
		<table class="wp-list-table widefat fixed striped">
			<thead><tr><th>URI</th><th>Hits</th><th>Terakhir Diakses</th><th>Aksi</th></tr></thead>
			<tbody>
			<?php if ( empty( $logs ) ) : ?>
				<tr><td colspan="4"><?php esc_html_e( 'Tidak ada log 404 tercatat.', 'opinikoe-seo' ); ?></td></tr>
			<?php else : ?>
				<?php foreach ( $logs as $l ) : ?>
					<tr>
						<td><code><?php echo esc_html( $l->uri ); ?></code></td>
						<td><?php echo esc_html( $l->hits ); ?></td>
						<td><?php echo esc_html( $l->last_accessed ); ?></td>
						<td style="display:flex;gap:6px;flex-wrap:wrap;">
							<a href="<?php echo esc_url( admin_url( 'admin.php?page=opinikoe-seo&tab=redirections&source=' . rawurlencode( $l->uri ) ) ); ?>" class="button button-small button-primary">Redirect 301</a>
							<a href="<?php echo esc_url( wp_nonce_url( admin_url( 'admin.php?page=opinikoe-seo&tab=404&gone_404=' . (int) $l->id ), 'opinikoe_gone_404' ) ); ?>" class="button button-small" title="Tandai 410 Gone (konten dihapus)">410 Gone</a>
							<a href="<?php echo esc_url( wp_nonce_url( admin_url( 'admin.php?page=opinikoe-seo&tab=404&delete_404=' . (int) $l->id ), 'opinikoe_del_404' ) ); ?>" class="button button-small">Hapus</a>
						</td>
					</tr>
				<?php endforeach; ?>
			<?php endif; ?>
			</tbody>
		</table>
		<?php
	}

	/**
	 * Tab 7: Hybrid Multi-Plugin SEO Migrator (Auto-Detect + Manual Selection).
	 */
	private function render_migrator_tab() {
		$sources  = Opinikoe_SEO_Migrator::detect_all_sources();
		$last_run = get_option( 'opinikoe_seo_migrated_rankmath', [] );
		?>
		<h3><?php esc_html_e( 'Multi-Plugin SEO Importer (Auto-Deteksi & Pilihan Manual)', 'opinikoe-seo' ); ?></h3>
		<p><?php esc_html_e( 'Impor data SEO (Judul, Meta Description, Focus Keyword, Robots, Canonical, Opsi Global, dan Redirect) dari plugin SEO sebelumnya ke struktur Opinikoe SEO. Aman & non-destruktif (data plugin lama tidak dihapus dan editan Opinikoe SEO yang sudah ada tidak ditimpa).', 'opinikoe-seo' ); ?></p>

		<table class="widefat striped" style="max-width:760px;margin:14px 0;">
			<thead>
				<tr>
					<th><?php esc_html_e( 'Plugin Sumber', 'opinikoe-seo' ); ?></th>
					<th><?php esc_html_e( 'Artikel / Halaman', 'opinikoe-seo' ); ?></th>
					<th><?php esc_html_e( 'Aturan Redirect', 'opinikoe-seo' ); ?></th>
					<th><?php esc_html_e( 'Opsi Global', 'opinikoe-seo' ); ?></th>
					<th><?php esc_html_e( 'Aksi', 'opinikoe-seo' ); ?></th>
				</tr>
			</thead>
			<tbody>
				<?php foreach ( $sources as $slug => $info ) : ?>
					<?php $has_data = ( $info['posts'] > 0 || $info['redirections'] > 0 || $info['has_options'] > 0 ); ?>
					<tr>
						<td>
							<strong><?php echo esc_html( $info['label'] ); ?></strong>
							<?php if ( $has_data ) : ?>
								<span style="display:inline-block;margin-left:6px;padding:1px 6px;border-radius:3px;background:#dcfce7;color:#166534;font-size:11px;font-weight:600;">Terdeteksi</span>
							<?php endif; ?>
						</td>
						<td><strong><?php echo esc_html( (int) $info['posts'] ); ?></strong></td>
						<td><strong><?php echo esc_html( (int) $info['redirections'] ); ?></strong></td>
						<td><?php echo $info['has_options'] ? '<span style="color:#16a34a;">✓ Ada</span>' : '<span style="color:#9ca3af;">—</span>'; ?></td>
						<td>
							<form method="post" style="margin:0;">
								<?php wp_nonce_field( 'opinikoe_migrator_nonce' ); ?>
								<input type="hidden" name="opinikoe_migration_source" value="<?php echo esc_attr( $slug ); ?>" />
								<button type="submit" name="opinikoe_run_migration" class="button button-small <?php echo $has_data ? 'button-primary' : ''; ?>">
									<?php esc_html_e( 'Import', 'opinikoe-seo' ); ?>
								</button>
							</form>
						</td>
					</tr>
				<?php endforeach; ?>
			</tbody>
		</table>

		<form method="post" style="background:#f9fafb;border:1px solid #dcdcde;border-radius:6px;padding:12px 14px;max-width:730px;display:flex;flex-wrap:wrap;gap:10px;align-items:center;">
			<?php wp_nonce_field( 'opinikoe_migrator_nonce' ); ?>
			<label for="opinikoe_migration_source"><strong><?php esc_html_e( 'Pilihan Manual / Impor Massal:', 'opinikoe-seo' ); ?></strong></label>
			<select id="opinikoe_migration_source" name="opinikoe_migration_source">
				<option value="all"><?php esc_html_e( 'Semua Plugin yang Terdeteksi (Auto)', 'opinikoe-seo' ); ?></option>
				<?php foreach ( $sources as $slug => $info ) : ?>
					<option value="<?php echo esc_attr( $slug ); ?>">
						<?php echo esc_html( $info['label'] . ' (' . (int) $info['posts'] . ' post, ' . (int) $info['redirections'] . ' redirect)' ); ?>
					</option>
				<?php endforeach; ?>
			</select>
			<button type="submit" name="opinikoe_run_migration" class="button button-primary"><?php esc_html_e( 'Jalankan Impor Sekarang', 'opinikoe-seo' ); ?></button>
		</form>

		<?php if ( ! empty( $last_run ) ) : ?>
			<p class="description" style="margin-top:10px;">
				<?php
				echo esc_html(
					sprintf(
						'Hasil impor terakhir (%s): %d post/page, %d redirect, %d opsi global.',
						$last_run['source'] ?? 'Auto',
						(int) ( $last_run['posts_migrated'] ?? 0 ),
						(int) ( $last_run['redirects_migrated'] ?? 0 ),
						(int) ( $last_run['options_migrated'] ?? 0 )
					)
				);
				?>
			</p>
		<?php endif; ?>
		<?php
	}

	/**
	 * Tab 9: About Opinikoe SEO.
	 */
	private function render_about_tab() {
		?>
		<div style="max-width:920px;margin-top:16px;display:grid;gap:16px;">
			<div style="background:#fff;border:1px solid #dcdcde;border-radius:8px;padding:18px 20px;">
				<h2 style="margin-top:0;"><?php esc_html_e( 'Tentang Opinikoe SEO', 'opinikoe-seo' ); ?> <span style="font-size:12px;background:#e0f2fe;color:#0369a1;padding:2px 8px;border-radius:12px;vertical-align:middle;">v<?php echo esc_html( OPINIKOE_SEO_VERSION ); ?></span></h2>
				<p style="font-size:14px;line-height:1.6;margin-bottom:8px;">
					<?php esc_html_e( 'Opinikoe SEO adalah plugin SEO WordPress modular yang dibangun melalui pendekatan clean-room engineering — memadukan praktik terbaik dari ekosistem plugin SEO populer (Rank Math, Yoast SEO, All in One SEO, dan SEOPress) yang dirancang ulang dari nol khusus untuk kebutuhan Google Search, Google AI Overviews (GEO), dan mesin pencari AI modern (2026).', 'opinikoe-seo' ); ?>
				</p>
				<p style="font-size:13px;color:#4b5563;margin:0;">
					<?php esc_html_e( 'Fokus utamanya adalah memberikan kontrol SEO teknis yang lengkap dan kecerdasan AI praktis tanpa iklan, tanpa upsell Pro, dan tanpa membebani kecepatan halaman pengunjung.', 'opinikoe-seo' ); ?>
				</p>
			</div>

			<div style="background:#fff;border:1px solid #dcdcde;border-radius:8px;padding:18px 20px;">
				<h3 style="margin-top:0;"><?php esc_html_e( 'Kekuatan Utama Dibanding Plugin SEO Lainnya', 'opinikoe-seo' ); ?></h3>
				<table class="widefat striped">
					<thead>
						<tr>
							<th style="width:28%;"><?php esc_html_e( 'Keunggulan', 'opinikoe-seo' ); ?></th>
							<th><?php esc_html_e( 'Penjelasan & Manfaat', 'opinikoe-seo' ); ?></th>
						</tr>
					</thead>
					<tbody>
						<tr>
							<td><strong><?php esc_html_e( '1. Zero-Bloat Frontend (Core Web Vitals)', 'opinikoe-seo' ); ?></strong></td>
							<td><?php esc_html_e( 'Tidak memuat script atau stylesheet berat di sisi pengunjung. Modul hanya aktif sesuai kebutuhan, menjaga LCP cepat, CLS = 0, dan Total Blocking Time = 0 ms.', 'opinikoe-seo' ); ?></td>
						</tr>
						<tr>
							<td><strong><?php esc_html_e( '2. Asisten AI Gratis Multi-Provider', 'opinikoe-seo' ); ?></strong></td>
							<td><?php esc_html_e( 'Mendukung Gemini, Groq, OpenRouter, dan Cloudflare Workers AI dengan manajemen multi-profil & fallback otomatis. Fitur AI SEO Optimizer, Answer-First (GEO), FAQ Schema, dan Auto-Embed Internal Link tersedia penuh tanpa biaya langganan Pro.', 'opinikoe-seo' ); ?></td>
						</tr>
						<tr>
							<td><strong><?php esc_html_e( '3. Editor Paragraf EYD V & Humanizer', 'opinikoe-seo' ); ?></strong></td>
							<td><?php esc_html_e( 'Tombol Review AI langsung di toolbar atas Gutenberg (sejajar B/I/Link) untuk memoles paragraf agar sesuai kaidah EYD V, bebas gaya robot AI, dan ramah AI Overviews dengan 1-klik Replace.', 'opinikoe-seo' ); ?></td>
						</tr>
						<tr>
							<td><strong><?php esc_html_e( '4. Siap AI Era (llms.txt & Crawler Policy)', 'opinikoe-seo' ); ?></strong></td>
							<td><?php esc_html_e( 'Menyediakan /llms.txt otomatis untuk sitasi LLM modern serta kontrol granular crawler AI (Google-Extended, GPTBot, CCBot) melalui robots.txt virtual.', 'opinikoe-seo' ); ?></td>
						</tr>
						<tr>
							<td><strong><?php esc_html_e( '5. IndexNow & 404 Monitor Terintegrasi', 'opinikoe-seo' ); ?></strong></td>
							<td><?php esc_html_e( 'Otomatis ping ke IndexNow saat artikel terbit/diperbarui agar cepat terindeks, disertai 404 Monitor & Redirect Manager (301/302/410) dengan 1-klik buat redirect.', 'opinikoe-seo' ); ?></td>
						</tr>
						<tr>
							<td><strong><?php esc_html_e( '6. Deteksi Orphan Content & Link Counter', 'opinikoe-seo' ); ?></strong></td>
							<td><?php esc_html_e( 'Kolom SEO & Links di daftar Posts/Pages menampilkan jumlah internal link keluar/masuk serta penanda artikel Orphan secara ringan tanpa query N+1.', 'opinikoe-seo' ); ?></td>
						</tr>
						<tr>
							<td><strong><?php esc_html_e( '7. Migrasi Lintas Plugin (Non-Destruktif)', 'opinikoe-seo' ); ?></strong></td>
							<td><?php esc_html_e( 'Dapat mendeteksi dan mengimpor data SEO & redirect dari 7 sumber sekaligus (Rank Math, Yoast SEO, AIOSEO, SEOPress, The SEO Framework, Slim SEO, dan plugin Redirection) tanpa menghapus data lama.', 'opinikoe-seo' ); ?></td>
						</tr>
					</tbody>
				</table>
			</div>

			<div style="background:#f9fafb;border:1px solid #dcdcde;border-radius:8px;padding:14px 20px;font-size:13px;">
				<strong><?php esc_html_e( 'Shortcode Bawaan:', 'opinikoe-seo' ); ?></strong>
				<code style="margin:0 6px;">[opinikoe_breadcrumb]</code>
				<code style="margin:0 6px;">[opinikoe_html_sitemap]</code>
				<code style="margin:0 6px;">[opinikoe_share]</code>
			</div>
		</div>
		<?php
	}
}

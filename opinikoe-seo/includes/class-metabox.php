<?php
/**
 * Post Editor Meta Box (SERP Preview, Edit Snippet, Keyword Pills, 4-Group SEO + 2026 AIO Analyzer)
 * and User E-E-A-T Profile fields.
 */

defined( 'ABSPATH' ) || exit;

class Opinikoe_SEO_Metabox {

	/**
	 * Constructor.
	 */
	public function __construct() {
		add_action( 'add_meta_boxes', [ $this, 'register_meta_box' ] );
		add_action( 'save_post', [ $this, 'save_meta_box' ] );
		add_action( 'admin_enqueue_scripts', [ $this, 'enqueue_analyzer_assets' ] );

		// User E-E-A-T Profile fields.
		add_action( 'show_user_profile', [ $this, 'render_user_eeat_fields' ] );
		add_action( 'edit_user_profile', [ $this, 'render_user_eeat_fields' ] );
		add_action( 'personal_options_update', [ $this, 'save_user_eeat_fields' ] );
		add_action( 'edit_user_profile_update', [ $this, 'save_user_eeat_fields' ] );

		// Category & Tag Term SEO fields.
		add_action( 'category_edit_form_fields', [ $this, 'render_term_seo_fields' ], 10, 1 );
		add_action( 'post_tag_edit_form_fields', [ $this, 'render_term_seo_fields' ], 10, 1 );
		add_action( 'edited_category', [ $this, 'save_term_seo_fields' ], 10, 1 );
		add_action( 'edited_post_tag', [ $this, 'save_term_seo_fields' ], 10, 1 );

		// Internal Link Counter & Orphan Detection column in Posts / Pages list.
		add_action( 'save_post', [ $this, 'update_internal_link_counts' ], 20, 2 );
		add_filter( 'manage_post_posts_columns', [ $this, 'add_seo_list_column' ] );
		add_filter( 'manage_page_posts_columns', [ $this, 'add_seo_list_column' ] );
		add_action( 'manage_post_posts_custom_column', [ $this, 'render_seo_list_column' ], 10, 2 );
		add_action( 'manage_page_posts_custom_column', [ $this, 'render_seo_list_column' ], 10, 2 );
	}

	/**
	 * Register SEO Meta Box on posts & pages.
	 */
	public function register_meta_box() {
		add_meta_box(
			'opinikoe_seo_metabox',
			__( 'Opinikoe SEO & AI Overview Analyzer', 'opinikoe-seo' ),
			[ $this, 'render_meta_box' ],
			[ 'post', 'page' ],
			'normal',
			'high'
		);
	}

	/**
	 * Enqueue real-time JS analyzer on post editor screens.
	 *
	 * @param string $hook Current admin page hook.
	 */
	public function enqueue_analyzer_assets( $hook ) {
		if ( ! in_array( $hook, [ 'post.php', 'post-new.php', 'term.php' ], true ) ) {
			return;
		}
		$js_path = OPINIKOE_SEO_DIR . 'assets/admin-analyzer.js';
		$js_ver  = file_exists( $js_path ) ? (string) filemtime( $js_path ) : OPINIKOE_SEO_VERSION;
		$deps    = [ 'jquery' ];
		$screen  = function_exists( 'get_current_screen' ) ? get_current_screen() : null;
		if ( $screen && method_exists( $screen, 'is_block_editor' ) && $screen->is_block_editor() ) {
			$deps = array_merge( $deps, [ 'wp-rich-text', 'wp-block-editor', 'wp-element', 'wp-components', 'wp-data', 'wp-plugins', 'wp-edit-post', 'wp-hooks', 'wp-compose' ] );
		}
		wp_enqueue_script(
			'opinikoe-seo-analyzer',
			OPINIKOE_SEO_URL . 'assets/admin-analyzer.js',
			$deps,
			$js_ver,
			true
		);
		$settings = get_option( 'opinikoe_seo_settings', [] );
		wp_localize_script(
			'opinikoe-seo-analyzer',
			'opinikoeSeoEditor',
			[
				'siteName'  => ! empty( $settings['site_name'] ) ? $settings['site_name'] : get_bloginfo( 'name' ),
				'separator' => ! empty( $settings['title_separator'] ) ? $settings['title_separator'] : '–',
				'homeUrl'   => trailingslashit( home_url() ),
				'ajaxUrl'   => admin_url( 'admin-ajax.php' ),
				'aiNonce'   => wp_create_nonce( 'opinikoe_ai_nonce' ),
				'aiEnabled' => ! empty( $settings['ai_enabled'] ) ? 1 : 0,
				'postId'    => isset( $_GET['post'] ) ? absint( $_GET['post'] ) : 0,
			]
		);
	}

	/**
	 * Render Meta Box HTML.
	 *
	 * @param WP_Post $post Current post.
	 */
	public function render_meta_box( $post ) {
		wp_nonce_field( 'opinikoe_seo_save_meta', 'opinikoe_seo_nonce' );

		$title       = Opinikoe_SEO_Migrator::get_meta( $post->ID, '_opinikoe_seo_title' );
		$desc        = Opinikoe_SEO_Migrator::get_meta( $post->ID, '_opinikoe_seo_description' );
		$keyword     = Opinikoe_SEO_Migrator::get_meta( $post->ID, '_opinikoe_focus_keyword' );
		$canonical   = Opinikoe_SEO_Migrator::get_meta( $post->ID, '_opinikoe_seo_canonical' );
		$schema_type = get_post_meta( $post->ID, '_opinikoe_schema_type', true );
		$pillar      = Opinikoe_SEO_Migrator::get_meta( $post->ID, '_opinikoe_pillar_content' );
		$robots      = Opinikoe_SEO_Migrator::get_meta( $post->ID, '_opinikoe_seo_robots' );
		$robots      = is_array( $robots ) ? $robots : [];
		?>
		<style>
			.opinikoe-seo-grid{display:grid;grid-template-columns:repeat(auto-fit,minmax(320px,1fr));gap:20px}
			.opinikoe-serp-card{background:#fff;border:1px solid #dcdcde;border-radius:6px;padding:14px;margin-bottom:12px}
			.opinikoe-serp-card.is-mobile{max-width:360px}
			.opinikoe-serp-url{color:#202124;font-size:12px;margin-bottom:2px;word-break:break-all}
			.opinikoe-serp-title{color:#1a0dab;font-size:18px;line-height:1.3;font-weight:500;margin:2px 0 4px}
			.opinikoe-serp-desc{color:#4d5156;font-size:13px;line-height:1.45}
			.opinikoe-bar{height:5px;background:#e5e7eb;border-radius:3px;overflow:hidden;margin:4px 0 10px}
			.opinikoe-bar > span{display:block;height:100%;transition:width .2s}
			.opinikoe-kw-pills{display:flex;flex-wrap:wrap;gap:6px;margin:6px 0}
			.opinikoe-kw-pill{display:inline-flex;align-items:center;gap:6px;padding:3px 10px;border-radius:14px;font-size:12px;font-weight:600;background:#fde68a;color:#92400e}
			.opinikoe-kw-pill.is-primary{background:#22c55e;color:#fff}
			.opinikoe-kw-pill button{background:none;border:none;color:inherit;cursor:pointer;font-weight:bold;padding:0;line-height:1}
			.opinikoe-group{background:#f9fafb;border:1px solid #dcdcde;border-radius:6px;margin-bottom:10px;overflow:hidden}
			.opinikoe-group summary{padding:10px 12px;font-weight:600;cursor:pointer;display:flex;justify-content:space-between;align-items:center;background:#fff}
			.opinikoe-group ul{margin:0;padding:8px 14px 12px 26px;line-height:1.65;border-top:1px solid #e5e7eb}
			.opinikoe-pill-badge{padding:2px 8px;border-radius:10px;font-size:11px;color:#fff;font-weight:600}
		</style>

		<div class="opinikoe-seo-grid">
			<div>
				<div class="opinikoe-serp-card" id="opinikoe-serp-card">
					<div style="display:flex;justify-content:space-between;align-items:center;margin-bottom:8px;">
						<strong><?php esc_html_e( 'Preview Google SERP', 'opinikoe-seo' ); ?></strong>
						<div>
							<button type="button" class="button button-small opinikoe-preview-mode is-active" data-mode="desktop">Desktop</button>
							<button type="button" class="button button-small opinikoe-preview-mode" data-mode="mobile">Mobile</button>
							<button type="button" class="button button-small button-primary" id="opinikoe-toggle-snippet" style="margin-left:4px;">Edit Snippet</button>
						</div>
					</div>
					<div class="opinikoe-serp-url" id="opinikoe-serp-url"><?php echo esc_html( get_permalink( $post ) ); ?></div>
					<div class="opinikoe-serp-title" id="opinikoe-serp-title"><?php echo esc_html( $title ?: get_the_title( $post ) ); ?></div>
					<div class="opinikoe-serp-desc" id="opinikoe-serp-desc"><?php echo esc_html( $desc ?: __( 'Cuplikan meta description akan tampil di sini...', 'opinikoe-seo' ) ); ?></div>
				</div>

				<div id="opinikoe-snippet-editor" style="display:none;background:#f9fafb;border:1px solid #dcdcde;border-radius:6px;padding:12px;margin-bottom:12px;">
					<p style="margin-top:0;">
						<label for="opinikoe_seo_title"><strong><?php esc_html_e( 'SEO Title', 'opinikoe-seo' ); ?></strong> <span id="opinikoe-title-count" style="float:right;font-size:12px;">0 / 60</span></label>
						<input type="text" id="opinikoe_seo_title" name="opinikoe_seo_title" value="<?php echo esc_attr( $title ); ?>" class="widefat" placeholder="%title% %sep% %sitename%" />
						<span class="opinikoe-bar"><span id="opinikoe-title-bar" style="width:0%;background:#22c55e;"></span></span>
					</p>
					<p>
						<label for="opinikoe_seo_slug"><strong><?php esc_html_e( 'Permalink (Slug URL)', 'opinikoe-seo' ); ?></strong> <span id="opinikoe-slug-count" style="float:right;font-size:12px;">0 / 75</span></label>
						<input type="text" id="opinikoe_seo_slug" value="<?php echo esc_attr( $post->post_name ); ?>" class="widefat" placeholder="contoh-slug-artikel" />
						<span class="opinikoe-bar"><span id="opinikoe-slug-bar" style="width:0%;background:#22c55e;"></span></span>
					</p>
					<p style="margin-bottom:0;">
						<label for="opinikoe_seo_description"><strong><?php esc_html_e( 'Meta Description', 'opinikoe-seo' ); ?></strong> <span id="opinikoe-desc-count" style="float:right;font-size:12px;">0 / 160</span></label>
						<textarea id="opinikoe_seo_description" name="opinikoe_seo_description" rows="3" class="widefat" placeholder="Ringkasan padat 120–160 karakter..."><?php echo esc_textarea( $desc ); ?></textarea>
						<span class="opinikoe-bar"><span id="opinikoe-desc-bar" style="width:0%;background:#22c55e;"></span></span>
					</p>
				</div>

				<p>
					<label for="opinikoe_kw_input"><strong><?php esc_html_e( 'Focus Keyword (Maks 5 — Enter atau Koma)', 'opinikoe-seo' ); ?></strong></label>
					<div class="opinikoe-kw-pills" id="opinikoe-kw-pills">
						<?php
						if ( ! empty( $keyword ) ) {
							$kw_list = array_slice( array_filter( array_map( 'trim', explode( ',', $keyword ) ) ), 0, 5 );
							foreach ( $kw_list as $idx => $kw_item ) {
								$cls = 0 === $idx ? 'opinikoe-kw-pill is-primary' : 'opinikoe-kw-pill';
								echo '<span class="' . esc_attr( $cls ) . '">' . ( 0 === $idx ? '&#9733; ' : '' ) . esc_html( $kw_item ) . '</span>';
							}
						}
						?>
					</div>
					<input type="text" id="opinikoe_kw_input" class="widefat" placeholder="Ketik focus keyword lalu tekan Enter..." />
					<input type="hidden" id="opinikoe_focus_keyword" name="opinikoe_focus_keyword" value="<?php echo esc_attr( $keyword ); ?>" />
					<div style="margin-top:6px;">
						<small style="color:#50575e;"><strong><?php esc_html_e( 'Rekomendasi Otomatis (klik untuk tambah):', 'opinikoe-seo' ); ?></strong></small>
						<div id="opinikoe-kw-suggestions" style="display:flex;flex-wrap:wrap;gap:5px;margin-top:4px;"></div>
					</div>
				</p>

				<p>
					<label for="opinikoe_schema_type"><strong><?php esc_html_e( 'Schema Type (JSON-LD)', 'opinikoe-seo' ); ?></strong></label><br/>
					<select id="opinikoe_schema_type" name="opinikoe_schema_type" class="widefat">
						<option value=""><?php esc_html_e( 'Default Global', 'opinikoe-seo' ); ?></option>
						<option value="Article" <?php selected( $schema_type, 'Article' ); ?>>Article</option>
						<option value="BlogPosting" <?php selected( $schema_type, 'BlogPosting' ); ?>>BlogPosting</option>
						<option value="OpinionNewsArticle" <?php selected( $schema_type, 'OpinionNewsArticle' ); ?>>OpinionNewsArticle (Cocok untuk Opinikoe.id)</option>
						<option value="NewsArticle" <?php selected( $schema_type, 'NewsArticle' ); ?>>NewsArticle</option>
					</select>
				</p>
				<p>
					<label for="opinikoe_seo_canonical"><strong><?php esc_html_e( 'Canonical URL (Opsional)', 'opinikoe-seo' ); ?></strong></label><br/>
					<input type="url" id="opinikoe_seo_canonical" name="opinikoe_seo_canonical" value="<?php echo esc_attr( $canonical ); ?>" class="widefat" />
				</p>
				<p>
					<label><input type="checkbox" name="opinikoe_pillar_content" value="1" <?php checked( $pillar, '1' ); ?> /> <strong><?php esc_html_e( 'Tandai sebagai Pillar Content (Prioritas Sitemap & llms.txt)', 'opinikoe-seo' ); ?></strong></label>
				</p>
				<p>
					<strong><?php esc_html_e( 'Robots Meta:', 'opinikoe-seo' ); ?></strong>
					<label style="margin-left:8px;"><input type="checkbox" name="opinikoe_seo_robots[]" value="noindex" <?php checked( in_array( 'noindex', $robots, true ) ); ?> /> noindex</label>
					<label style="margin-left:8px;"><input type="checkbox" name="opinikoe_seo_robots[]" value="nofollow" <?php checked( in_array( 'nofollow', $robots, true ) ); ?> /> nofollow</label>
					<label style="margin-left:8px;"><input type="checkbox" name="opinikoe_seo_robots[]" value="noarchive" <?php checked( in_array( 'noarchive', $robots, true ) ); ?> /> noarchive</label>
					<label style="margin-left:8px;"><input type="checkbox" name="opinikoe_seo_robots[]" value="noimageindex" <?php checked( in_array( 'noimageindex', $robots, true ) ); ?> /> noimageindex</label>
					<label style="margin-left:8px;"><input type="checkbox" name="opinikoe_seo_robots[]" value="nosnippet" <?php checked( in_array( 'nosnippet', $robots, true ) ); ?> /> nosnippet</label>
				</p>
			</div>

			<div>
				<div style="display:flex;justify-content:space-between;align-items:center;margin-bottom:10px;">
					<h4 style="margin:0;"><?php esc_html_e( 'Analisis SEO & AI Overviews (2026)', 'opinikoe-seo' ); ?></h4>
					<span id="opinikoe-seo-score-badge" style="padding:4px 12px;border-radius:14px;background:#2271b1;color:#fff;font-weight:700;">0 / 100</span>
				</div>

				<details class="opinikoe-group" open>
					<summary>Basic SEO <span id="opinikoe-badge-basic" class="opinikoe-pill-badge" style="background:#2271b1;">0/0</span></summary>
					<ul id="opinikoe-list-basic"></ul>
				</details>

				<details class="opinikoe-group" open>
					<summary>Additional &amp; AI Overviews (2026) <span id="opinikoe-badge-additional" class="opinikoe-pill-badge" style="background:#2271b1;">0/0</span></summary>
					<ul id="opinikoe-list-additional"></ul>
				</details>

				<details class="opinikoe-group">
					<summary>Title Readability <span id="opinikoe-badge-title" class="opinikoe-pill-badge" style="background:#2271b1;">0/0</span></summary>
					<ul id="opinikoe-list-title"></ul>
				</details>

				<details class="opinikoe-group">
					<summary>Content Readability <span id="opinikoe-badge-content" class="opinikoe-pill-badge" style="background:#2271b1;">0/0</span></summary>
					<ul id="opinikoe-list-content"></ul>
				</details>

				<div style="background:#f0f6fc;border:1px solid #9ec5fe;border-radius:6px;padding:12px;margin-top:12px;">
					<div style="display:flex;flex-wrap:wrap;gap:8px;align-items:center;justify-content:space-between;">
						<strong><?php esc_html_e( '✨ Asisten AI SEO & Review Paragraf', 'opinikoe-seo' ); ?></strong>
						<div style="display:flex;flex-wrap:wrap;gap:6px;">
							<button type="button" id="opinikoe-ai-optimize-btn" class="button button-primary button-small"><?php esc_html_e( 'Optimasi Artikel (AI)', 'opinikoe-seo' ); ?></button>
							<button type="button" id="opinikoe-ai-review-para-btn" class="button button-small"><?php esc_html_e( 'Review Paragraf Terpilih', 'opinikoe-seo' ); ?></button>
						</div>
					</div>
					<p class="description" style="margin:6px 0 0;"><?php esc_html_e( 'Klik salah satu paragraf/blok di editor (atau sorot teksnya) lalu klik "Review Paragraf Terpilih" untuk melihat 3 opsi perbaikan & tombol Replace.', 'opinikoe-seo' ); ?></p>
					<div id="opinikoe-ai-output" style="margin-top:10px;"></div>
					<input type="hidden" id="opinikoe_faq_schema" name="opinikoe_faq_schema" value="<?php echo esc_attr( get_post_meta( $post->ID, '_opinikoe_faq_schema', true ) ); ?>" />
				</div>
			</div>
		</div>
		<?php
	}

	/**
	 * Save Meta Box values.
	 *
	 * @param int $post_id Post ID.
	 */
	public function save_meta_box( $post_id ) {
		if ( ! isset( $_POST['opinikoe_seo_nonce'] ) || ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['opinikoe_seo_nonce'] ) ), 'opinikoe_seo_save_meta' ) ) {
			return;
		}
		if ( defined( 'DOING_AUTOSAVE' ) && DOING_AUTOSAVE ) {
			return;
		}
		if ( ! current_user_can( 'edit_post', $post_id ) ) {
			return;
		}

		$fields = [
			'opinikoe_seo_title'       => '_opinikoe_seo_title',
			'opinikoe_seo_description' => '_opinikoe_seo_description',
			'opinikoe_focus_keyword'   => '_opinikoe_focus_keyword',
		];

		foreach ( $fields as $post_key => $meta_key ) {
			if ( isset( $_POST[ $post_key ] ) ) {
				update_post_meta( $post_id, $meta_key, sanitize_text_field( wp_unslash( $_POST[ $post_key ] ) ) );
			}
		}

		if ( isset( $_POST['opinikoe_schema_type'] ) ) {
			$schema_type     = sanitize_text_field( wp_unslash( $_POST['opinikoe_schema_type'] ) );
			$allowed_schemas = [ '', 'Article', 'BlogPosting', 'OpinionNewsArticle', 'NewsArticle' ];
			if ( in_array( $schema_type, $allowed_schemas, true ) ) {
				update_post_meta( $post_id, '_opinikoe_schema_type', $schema_type );
			}
		}

		if ( isset( $_POST['opinikoe_seo_canonical'] ) ) {
			update_post_meta( $post_id, '_opinikoe_seo_canonical', esc_url_raw( wp_unslash( $_POST['opinikoe_seo_canonical'] ), [ 'http', 'https' ] ) );
		}

		update_post_meta( $post_id, '_opinikoe_pillar_content', isset( $_POST['opinikoe_pillar_content'] ) ? '1' : '0' );

		$raw_robots = isset( $_POST['opinikoe_seo_robots'] ) && is_array( $_POST['opinikoe_seo_robots'] )
			? array_map( 'sanitize_text_field', wp_unslash( $_POST['opinikoe_seo_robots'] ) )
			: [];
		$robots     = array_values( array_intersect( $raw_robots, [ 'noindex', 'nofollow', 'noarchive', 'noimageindex', 'nosnippet' ] ) );
		update_post_meta( $post_id, '_opinikoe_seo_robots', $robots );

		if ( isset( $_POST['opinikoe_faq_schema'] ) ) {
			$raw_faq = wp_unslash( $_POST['opinikoe_faq_schema'] );
			$decoded = json_decode( $raw_faq, true );
			if ( is_array( $decoded ) ) {
				$clean_faq = [];
				foreach ( array_slice( $decoded, 0, 10 ) as $item ) {
					if ( ! empty( $item['question'] ) && ! empty( $item['answer'] ) ) {
						$clean_faq[] = [
							'question' => sanitize_text_field( $item['question'] ),
							'answer'   => sanitize_textarea_field( $item['answer'] ),
						];
					}
				}
				update_post_meta( $post_id, '_opinikoe_faq_schema', wp_json_encode( $clean_faq, JSON_UNESCAPED_UNICODE ) );
			} else {
				delete_post_meta( $post_id, '_opinikoe_faq_schema' );
			}
		}
	}

	/**
	 * Render E-E-A-T Author fields on User Profile page.
	 *
	 * @param WP_User $user User object.
	 */
	public function render_user_eeat_fields( $user ) {
		?>
		<h3><?php esc_html_e( 'Opinikoe SEO — Kredensial Penulis (E-E-A-T Schema)', 'opinikoe-seo' ); ?></h3>
		<table class="form-table">
			<tr>
				<th><label for="opinikoe_job_title"><?php esc_html_e( 'Jabatan / Profesi', 'opinikoe-seo' ); ?></label></th>
				<td><input type="text" name="opinikoe_job_title" id="opinikoe_job_title" value="<?php echo esc_attr( get_user_meta( $user->ID, 'opinikoe_job_title', true ) ); ?>" class="regular-text" placeholder="contoh: Analis Kebijakan Publik" /></td>
			</tr>
			<tr>
				<th><label for="opinikoe_knows_about"><?php esc_html_e( 'Keahlian Topik (pisahkan koma)', 'opinikoe-seo' ); ?></label></th>
				<td><input type="text" name="opinikoe_knows_about" id="opinikoe_knows_about" value="<?php echo esc_attr( get_user_meta( $user->ID, 'opinikoe_knows_about', true ) ); ?>" class="regular-text" placeholder="contoh: Ekonomi Digital, Politik, Teknologi AI" /></td>
			</tr>
			<tr>
				<th><label for="opinikoe_same_as"><?php esc_html_e( 'Profil Terverifikasi (1 URL per baris)', 'opinikoe-seo' ); ?></label></th>
				<td><textarea name="opinikoe_same_as" id="opinikoe_same_as" rows="3" class="regular-text" placeholder="https://www.linkedin.com/in/username&#10;https://x.com/username"><?php echo esc_textarea( get_user_meta( $user->ID, 'opinikoe_same_as', true ) ); ?></textarea></td>
			</tr>
		</table>
		<?php
	}

	/**
	 * Save E-E-A-T Author fields.
	 *
	 * @param int $user_id User ID.
	 */
	public function save_user_eeat_fields( $user_id ) {
		if ( ! current_user_can( 'edit_user', $user_id ) ) {
			return;
		}
		if ( isset( $_POST['opinikoe_job_title'] ) ) {
			update_user_meta( $user_id, 'opinikoe_job_title', sanitize_text_field( wp_unslash( $_POST['opinikoe_job_title'] ) ) );
		}
		if ( isset( $_POST['opinikoe_knows_about'] ) ) {
			update_user_meta( $user_id, 'opinikoe_knows_about', sanitize_text_field( wp_unslash( $_POST['opinikoe_knows_about'] ) ) );
		}
		if ( isset( $_POST['opinikoe_same_as'] ) ) {
			update_user_meta( $user_id, 'opinikoe_same_as', sanitize_textarea_field( wp_unslash( $_POST['opinikoe_same_as'] ) ) );
		}
	}

	/**
	 * Render Rank Math-style SEO box on Category / Tag edit screen.
	 *
	 * @param WP_Term $term Term object.
	 */
	public function render_term_seo_fields( $term ) {
		wp_nonce_field( 'opinikoe_seo_save_term', 'opinikoe_term_nonce' );

		$title     = Opinikoe_SEO_Migrator::get_term_meta( $term->term_id, '_opinikoe_seo_title' );
		$desc      = Opinikoe_SEO_Migrator::get_term_meta( $term->term_id, '_opinikoe_seo_description' );
		$keyword   = Opinikoe_SEO_Migrator::get_term_meta( $term->term_id, '_opinikoe_focus_keyword' );
		$canonical = Opinikoe_SEO_Migrator::get_term_meta( $term->term_id, '_opinikoe_seo_canonical' );
		$robots    = Opinikoe_SEO_Migrator::get_term_meta( $term->term_id, '_opinikoe_seo_robots' );
		$robots    = is_array( $robots ) ? $robots : [];
		$term_link = get_term_link( $term );
		?>
		<tr class="form-field">
			<th scope="row"><label><?php esc_html_e( 'Opinikoe SEO (Kategori / Tag)', 'opinikoe-seo' ); ?></label></th>
			<td>
				<div id="opinikoe_term_seo_box" style="background:#fff;border:1px solid #dcdcde;border-radius:6px;padding:16px;max-width:780px;">
					<div style="background:#f9fafb;border:1px solid #dcdcde;border-radius:6px;padding:12px;margin-bottom:12px;" id="opinikoe-serp-card">
						<div style="display:flex;justify-content:space-between;align-items:center;margin-bottom:6px;">
							<strong><?php esc_html_e( 'Preview Google SERP', 'opinikoe-seo' ); ?></strong>
							<div>
								<button type="button" class="button button-small opinikoe-preview-mode is-active" data-mode="desktop">Desktop</button>
								<button type="button" class="button button-small opinikoe-preview-mode" data-mode="mobile">Mobile</button>
								<button type="button" class="button button-small button-primary" id="opinikoe-toggle-snippet" style="margin-left:4px;">Edit Snippet</button>
							</div>
						</div>
						<div id="opinikoe-serp-url" style="color:#202124;font-size:12px;"><?php echo esc_url( is_wp_error( $term_link ) ? home_url( '/' ) : $term_link ); ?></div>
						<div id="opinikoe-serp-title" style="color:#1a0dab;font-size:18px;font-weight:500;margin:2px 0;"><?php echo esc_html( $title ?: $term->name ); ?></div>
						<div id="opinikoe-serp-desc" style="color:#4d5156;font-size:13px;"><?php echo esc_html( $desc ?: ( $term->description ?: __( 'Deskripsi kategori akan tampil di sini...', 'opinikoe-seo' ) ) ); ?></div>
					</div>

					<div id="opinikoe-snippet-editor" style="display:none;background:#f9fafb;border:1px solid #dcdcde;border-radius:6px;padding:12px;margin-bottom:12px;">
						<p style="margin-top:0;">
							<label for="opinikoe_seo_title"><strong><?php esc_html_e( 'SEO Title', 'opinikoe-seo' ); ?></strong> <span id="opinikoe-title-count" style="float:right;font-size:12px;">0 / 60</span></label>
							<input type="text" id="opinikoe_seo_title" name="opinikoe_seo_title" value="<?php echo esc_attr( $title ); ?>" class="widefat" placeholder="%term% %sep% %sitename%" />
						</p>
						<p style="margin-bottom:0;">
							<label for="opinikoe_seo_description"><strong><?php esc_html_e( 'Meta Description', 'opinikoe-seo' ); ?></strong> <span id="opinikoe-desc-count" style="float:right;font-size:12px;">0 / 160</span></label>
							<textarea id="opinikoe_seo_description" name="opinikoe_seo_description" rows="3" class="widefat" placeholder="Deskripsi kategori 120–160 karakter..."><?php echo esc_textarea( $desc ); ?></textarea>
						</p>
					</div>

					<p>
						<label for="opinikoe_kw_input"><strong><?php esc_html_e( 'Focus Keyword (Enter atau Koma)', 'opinikoe-seo' ); ?></strong></label>
						<div id="opinikoe-kw-pills" style="display:flex;flex-wrap:wrap;gap:6px;margin:6px 0;"></div>
						<input type="text" id="opinikoe_kw_input" class="widefat" placeholder="Ketik focus keyword lalu tekan Enter..." />
						<input type="hidden" id="opinikoe_focus_keyword" name="opinikoe_focus_keyword" value="<?php echo esc_attr( $keyword ); ?>" />
					</p>

					<p>
						<label for="opinikoe_seo_canonical"><strong><?php esc_html_e( 'Canonical URL (Opsional)', 'opinikoe-seo' ); ?></strong></label><br/>
						<input type="url" id="opinikoe_seo_canonical" name="opinikoe_seo_canonical" value="<?php echo esc_attr( $canonical ); ?>" class="widefat" />
					</p>
					<p>
						<strong><?php esc_html_e( 'Robots Meta:', 'opinikoe-seo' ); ?></strong>
						<label style="margin-left:8px;"><input type="checkbox" name="opinikoe_seo_robots[]" value="noindex" <?php checked( in_array( 'noindex', $robots, true ) ); ?> /> noindex</label>
						<label style="margin-left:8px;"><input type="checkbox" name="opinikoe_seo_robots[]" value="nofollow" <?php checked( in_array( 'nofollow', $robots, true ) ); ?> /> nofollow</label>
					</p>

					<div style="background:#f9fafb;border:1px solid #dcdcde;border-radius:6px;padding:10px 12px;">
						<strong>Basic SEO <span id="opinikoe-badge-basic" style="float:right;padding:2px 8px;border-radius:10px;font-size:11px;color:#fff;background:#2271b1;">0/3</span></strong>
						<ul id="opinikoe-list-basic" style="margin:8px 0 0;padding-left:18px;line-height:1.65;"></ul>
					</div>
				</div>
			</td>
		</tr>
		<?php
	}

	/**
	 * Save Category / Tag Term SEO fields.
	 *
	 * @param int $term_id Term ID.
	 */
	public function save_term_seo_fields( $term_id ) {
		if ( ! isset( $_POST['opinikoe_term_nonce'] ) || ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['opinikoe_term_nonce'] ) ), 'opinikoe_seo_save_term' ) ) {
			return;
		}
		if ( ! current_user_can( 'manage_categories' ) ) {
			return;
		}

		if ( isset( $_POST['opinikoe_seo_title'] ) ) {
			update_term_meta( $term_id, '_opinikoe_seo_title', sanitize_text_field( wp_unslash( $_POST['opinikoe_seo_title'] ) ) );
		}
		if ( isset( $_POST['opinikoe_seo_description'] ) ) {
			update_term_meta( $term_id, '_opinikoe_seo_description', sanitize_textarea_field( wp_unslash( $_POST['opinikoe_seo_description'] ) ) );
		}
		if ( isset( $_POST['opinikoe_focus_keyword'] ) ) {
			update_term_meta( $term_id, '_opinikoe_focus_keyword', sanitize_text_field( wp_unslash( $_POST['opinikoe_focus_keyword'] ) ) );
		}
		if ( isset( $_POST['opinikoe_seo_canonical'] ) ) {
			update_term_meta( $term_id, '_opinikoe_seo_canonical', esc_url_raw( wp_unslash( $_POST['opinikoe_seo_canonical'] ), [ 'http', 'https' ] ) );
		}

		$raw_robots = isset( $_POST['opinikoe_seo_robots'] ) && is_array( $_POST['opinikoe_seo_robots'] )
			? array_map( 'sanitize_text_field', wp_unslash( $_POST['opinikoe_seo_robots'] ) )
			: [];
		$robots     = array_values( array_intersect( $raw_robots, [ 'noindex', 'nofollow' ] ) );
		update_term_meta( $term_id, '_opinikoe_seo_robots', $robots );
	}

	/**
	 * Check whether an href points to the current site (blocks //protocol-relative & external host spoofing).
	 *
	 * @param string $href Link href.
	 * @param string $host Current site host.
	 * @return bool
	 */
	private function is_internal_href( $href, $host ) {
		$href = trim( (string) $href );
		if ( '' === $href ) {
			return false;
		}
		if ( 0 === strpos( $href, '/' ) && 0 !== strpos( $href, '//' ) ) {
			return true;
		}
		$link_host = (string) wp_parse_url( $href, PHP_URL_HOST );
		return '' !== $host && '' !== $link_host && strtolower( $link_host ) === strtolower( $host );
	}

	/**
	 * Count outgoing internal links inside HTML content.
	 *
	 * @param string $content Post HTML content.
	 * @return int
	 */
	private function count_outgoing_internal_links( $content ) {
		$host = (string) wp_parse_url( home_url(), PHP_URL_HOST );
		$out  = 0;
		if ( preg_match_all( '/<a\b[^>]*href=["\']([^"\']+)["\']/i', (string) $content, $m ) ) {
			foreach ( $m[1] as $href ) {
				if ( $this->is_internal_href( $href, $host ) ) {
					$out++;
				}
			}
		}
		return $out;
	}

	/**
	 * Count outgoing internal links on post save and invalidate incoming link map cache.
	 *
	 * @param int     $post_id Post ID.
	 * @param WP_Post $post    Post object.
	 */
	public function update_internal_link_counts( $post_id, $post ) {
		if ( wp_is_post_revision( $post_id ) || wp_is_post_autosave( $post_id ) || ! ( $post instanceof WP_Post ) ) {
			return;
		}
		if ( ! in_array( $post->post_type, [ 'post', 'page' ], true ) ) {
			return;
		}

		update_post_meta( $post_id, '_opinikoe_internal_links_out', $this->count_outgoing_internal_links( $post->post_content ) );
		delete_transient( 'opinikoe_incoming_links_map' );
	}

	/**
	 * Build or read cached incoming internal link counts for published posts/pages (0 N+1 queries).
	 *
	 * @return array [ post_id => incoming_count ]
	 */
	private function get_incoming_links_map() {
		$cached = get_transient( 'opinikoe_incoming_links_map' );
		if ( is_array( $cached ) ) {
			return $cached;
		}

		global $wpdb;
		$rows = $wpdb->get_results(
			"SELECT ID, post_name, post_content FROM {$wpdb->posts} WHERE post_status = 'publish' AND post_type IN ('post','page') LIMIT 1000"
		);

		$slug_to_id = [];
		foreach ( $rows as $r ) {
			if ( ! empty( $r->post_name ) ) {
				$slug_to_id[ $r->post_name ] = (int) $r->ID;
			}
		}

		$host     = (string) wp_parse_url( home_url(), PHP_URL_HOST );
		$incoming = [];
		foreach ( $rows as $r ) {
			if ( empty( $r->post_content ) || false === strpos( $r->post_content, '<a' ) ) {
				continue;
			}
			if ( preg_match_all( '/<a\b[^>]*href=["\']([^"\']+)["\']/i', $r->post_content, $m ) ) {
				$seen_in_post = [];
				foreach ( $m[1] as $href ) {
					if ( ! $this->is_internal_href( $href, $host ) ) {
						continue;
					}
					$path = trim( (string) wp_parse_url( $href, PHP_URL_PATH ), '/' );
					if ( '' === $path ) {
						continue;
					}
					$parts = explode( '/', $path );
					$slug  = end( $parts );
					if ( isset( $slug_to_id[ $slug ] ) && $slug_to_id[ $slug ] !== (int) $r->ID ) {
						$tid = $slug_to_id[ $slug ];
						if ( ! isset( $seen_in_post[ $tid ] ) ) {
							$incoming[ $tid ]     = ( $incoming[ $tid ] ?? 0 ) + 1;
							$seen_in_post[ $tid ] = true;
						}
					}
				}
			}
		}

		set_transient( 'opinikoe_incoming_links_map', $incoming, 10 * MINUTE_IN_SECONDS );
		return $incoming;
	}

	/**
	 * Add "SEO & Links" column to Posts & Pages list table.
	 *
	 * @param array $columns Existing columns.
	 * @return array
	 */
	public function add_seo_list_column( $columns ) {
		$columns['opinikoe_seo_col'] = __( 'SEO & Links', 'opinikoe-seo' );
		return $columns;
	}

	/**
	 * Render "SEO & Links" column cell.
	 *
	 * @param string $column  Column key.
	 * @param int    $post_id Post ID.
	 */
	public function render_seo_list_column( $column, $post_id ) {
		if ( 'opinikoe_seo_col' !== $column ) {
			return;
		}
		$kw       = Opinikoe_SEO_Migrator::get_meta( $post_id, '_opinikoe_focus_keyword' );
		$out      = get_post_meta( $post_id, '_opinikoe_internal_links_out', true );
		if ( '' === $out ) {
			$post = get_post( $post_id );
			$out  = $post ? $this->count_outgoing_internal_links( $post->post_content ) : 0;
		}
		$in_map   = $this->get_incoming_links_map();
		$in_count = (int) ( $in_map[ $post_id ] ?? 0 );
		$status   = get_post_status( $post_id );

		echo '<div style="font-size:12px;line-height:1.5;">';
		echo '<div><strong>KW:</strong> ' . ( ! empty( $kw ) ? esc_html( wp_trim_words( $kw, 5 ) ) : '<span style="color:#9ca3af;">—</span>' ) . '</div>';
		echo '<div>';
		echo '<span title="Internal Link Keluar" style="margin-right:8px;">↗ ' . (int) $out . '</span>';
		echo '<span title="Internal Link Masuk">↙ ' . $in_count . '</span>';
		if ( 'publish' === $status && 0 === $in_count ) {
			echo ' <span style="background:#fef3c7;color:#92400e;border:1px solid #f59e0b;border-radius:3px;padding:0 5px;font-size:10px;font-weight:600;">Orphan</span>';
		}
		echo '</div></div>';
	}
}

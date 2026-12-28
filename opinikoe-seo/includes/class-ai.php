<?php
/**
 * AI SEO Optimizer & Paragraph Reviewer supporting multiple Free-Tier AI APIs:
 * Google Gemini (AI Studio), Groq Cloud, OpenRouter (:free), and Cloudflare Workers AI.
 */

defined( 'ABSPATH' ) || exit;

class Opinikoe_SEO_AI {

	/**
	 * Preset free-tier models per provider.
	 *
	 * @return array
	 */
	public static function get_provider_presets() {
		return [
			'gemini'     => [
				'label'  => 'Google Gemini (AI Studio Free)',
				'url'    => 'https://aistudio.google.com/apikey',
				'models' => [
					'gemini-2.5-flash'      => 'Gemini 2.5 Flash (Cepat, 1M Context, Terbaik untuk Bahasa Indonesia)',
					'gemini-2.5-flash-lite' => 'Gemini 2.5 Flash-Lite (Super Ringan & Kuota Lebih Besar)',
				],
			],
			'groq'       => [
				'label'  => 'Groq Cloud API (Free Tier)',
				'url'    => 'https://console.groq.com/keys',
				'models' => [
					'llama-3.3-70b-versatile' => 'Llama 3.3 70B Versatile (Kualitas Tinggi)',
					'llama-3.1-8b-instant'    => 'Llama 3.1 8B Instant (Ultra Cepat)',
					'qwen/qwen3-32b'          => 'Qwen 3 32B (Multilingual)',
				],
			],
			'openrouter' => [
				'label'  => 'OpenRouter (:free Models)',
				'url'    => 'https://openrouter.ai/keys',
				'models' => [
					'openrouter/free'                              => 'OpenRouter Auto Free Router (otomatis pilih model :free aktif)',
					'meta-llama/llama-3.3-70b-instruct:free'       => 'Meta Llama 3.3 70B Instruct (:free)',
					'google/gemma-3-27b-it:free'                   => 'Google Gemma 3 27B (:free)',
					'mistralai/mistral-small-3.1-24b-instruct:free'=> 'Mistral Small 3.1 24B (:free)',
				],
			],
			'cloudflare' => [
				'label'  => 'Cloudflare Workers AI (10.000 Neurons/hari Gratis)',
				'url'    => 'https://dash.cloudflare.com/profile/api-tokens',
				'models' => [
					'@cf/meta/llama-3.3-70b-instruct-fp8-fast' => 'Llama 3.3 70B Fast',
					'@cf/meta/llama-3.1-8b-instruct'           => 'Llama 3.1 8B Instruct',
				],
			],
		];
	}

	/**
	 * Constructor.
	 */
	public function __construct() {
		add_action( 'wp_ajax_opinikoe_ai_test', [ $this, 'ajax_test_connection' ] );
		add_action( 'wp_ajax_opinikoe_ai_optimize_post', [ $this, 'ajax_optimize_post' ] );
		add_action( 'wp_ajax_opinikoe_ai_review_paragraph', [ $this, 'ajax_review_paragraph' ] );
		add_action( 'wp_ajax_opinikoe_ai_snippet', [ $this, 'ajax_recommend_snippet' ] );
		add_action( 'wp_ajax_opinikoe_ai_audit_settings', [ $this, 'ajax_audit_settings' ] );
	}

	/**
	 * Get saved AI API profiles (auto-migrates legacy single key on first read).
	 *
	 * @return array
	 */
	public static function get_profiles() {
		$profiles = get_option( 'opinikoe_seo_ai_profiles', null );
		if ( is_array( $profiles ) ) {
			return $profiles;
		}

		$settings = get_option( 'opinikoe_seo_settings', [] );
		$migrated = [];
		if ( ! empty( $settings['ai_api_key'] ) ) {
			$provider   = $settings['ai_provider'] ?? 'gemini';
			$model      = ! empty( $settings['ai_custom_model'] ) ? $settings['ai_custom_model'] : ( $settings['ai_model'] ?? 'gemini-2.5-flash' );
			$migrated[] = [
				'id'            => 'profile_' . substr( md5( $provider . $model ), 0, 8 ),
				'label'         => ucfirst( $provider ) . ' (' . $model . ')',
				'provider'      => $provider,
				'model'         => $model,
				'api_key'       => $settings['ai_api_key'],
				'cf_account_id' => $settings['ai_cf_account_id'] ?? '',
				'status'        => 'primary',
			];
		}
		update_option( 'opinikoe_seo_ai_profiles', $migrated );
		return $migrated;
	}

	/**
	 * AJAX: Test AI connection from Admin settings.
	 */
	public function ajax_test_connection() {
		check_ajax_referer( 'opinikoe_ai_nonce', 'nonce' );
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_send_json_error( [ 'message' => __( 'Izin ditolak.', 'opinikoe-seo' ) ], 403 );
		}

		$raw_provider = isset( $_POST['provider'] ) ? sanitize_key( wp_unslash( $_POST['provider'] ) ) : 'gemini';
		$provider     = array_key_exists( $raw_provider, self::get_provider_presets() ) ? $raw_provider : 'gemini';
		$model        = isset( $_POST['model'] ) ? sanitize_text_field( wp_unslash( $_POST['model'] ) ) : '';
		$api_key      = isset( $_POST['api_key'] ) ? trim( sanitize_text_field( wp_unslash( $_POST['api_key'] ) ) ) : '';
		$cf_account   = isset( $_POST['cf_account_id'] ) ? trim( sanitize_text_field( wp_unslash( $_POST['cf_account_id'] ) ) ) : '';
		$profile_id   = isset( $_POST['profile_id'] ) ? sanitize_key( wp_unslash( $_POST['profile_id'] ) ) : '';

		if ( ! empty( $profile_id ) ) {
			foreach ( self::get_profiles() as $p ) {
				if ( $p['id'] === $profile_id ) {
					$provider   = $p['provider'];
					$model      = $p['model'];
					$api_key    = $p['api_key'];
					$cf_account = $p['cf_account_id'] ?? '';
					break;
				}
			}
		} elseif ( empty( $api_key ) ) {
			$settings = get_option( 'opinikoe_seo_settings', [] );
			$api_key  = $settings['ai_api_key'] ?? '';
		}

		$result = $this->call_llm( $provider, $model, $api_key, $cf_account, 'Balas hanya dengan satu kata: OK' );
		if ( is_wp_error( $result ) ) {
			wp_send_json_error( [ 'message' => $result->get_error_message() ] );
		}

		wp_send_json_success( [ 'message' => __( 'Koneksi berhasil! Model merespons: ', 'opinikoe-seo' ) . wp_trim_words( $result, 10 ) ] );
	}

	/**
	 * AJAX: Optimize full article (SEO Titles, Meta Desc, Keywords, Answer-First, FAQs, Internal Links).
	 */
	public function ajax_optimize_post() {
		check_ajax_referer( 'opinikoe_ai_nonce', 'nonce' );
		if ( ! current_user_can( 'edit_posts' ) ) {
			wp_send_json_error( [ 'message' => __( 'Izin ditolak.', 'opinikoe-seo' ) ], 403 );
		}

		$title   = isset( $_POST['title'] ) ? sanitize_text_field( wp_unslash( $_POST['title'] ) ) : '';
		$content = isset( $_POST['content'] ) ? wp_strip_all_tags( wp_unslash( $_POST['content'] ) ) : '';
		$post_id = isset( $_POST['post_id'] ) ? absint( $_POST['post_id'] ) : 0;

		if ( mb_strlen( $content ) < 50 ) {
			wp_send_json_error( [ 'message' => __( 'Isi artikel masih terlalu pendek untuk dianalisis AI (minimal 50 karakter).', 'opinikoe-seo' ) ] );
		}

		// Gather up to 25 recent/pillar posts for contextual internal linking.
		$candidates = get_posts(
			[
				'post_type'      => 'post',
				'post_status'    => 'publish',
				'posts_per_page' => 25,
				'post__not_in'   => $post_id ? [ $post_id ] : [],
				'no_found_rows'  => true,
			]
		);
		$link_list  = [];
		foreach ( $candidates as $c ) {
			$link_list[] = '- ' . wp_strip_all_tags( get_the_title( $c ) ) . ' | ' . get_permalink( $c );
		}

		$site_name    = get_bloginfo( 'name' );
		$excerpt_text = mb_substr( preg_replace( '/\s+/', ' ', $content ), 0, 4500 );
		$prompt       = "Kamu adalah pakar SEO, Copywriter, & Editor Bahasa Indonesia (EYD V + Humanizer) untuk situs {$site_name}.\n"
			. "ATURAN: Hindari klise AI ('Di era digital...', 'tidak dapat dipungkiri', 'merupakan bukti nyata'). Gunakan EYD V baku & intent pembaca.\n\n"
			. "Analisis artikel berikut dan balas PERSIS dengan tag XML di bawah ini (isi di dalam tag, jangan tambah komentar di luar tag):\n"
			. "<titles>\njudul SEO 1 (maks 60 karakter)\njudul SEO 2 (maks 60 karakter)\njudul SEO 3 (maks 60 karakter)\n</titles>\n"
			. "<meta>1 kalimat meta description 135-155 karakter</meta>\n"
			. "<keywords>keyword1, keyword2, keyword3</keywords>\n"
			. "<aio_heading>1 subheading H2 singkat berbentuk pertanyaan/ringkasan yang mengandung topik utama</aio_heading>\n"
			. "<answer_first>1 paragraf jawaban padat 40-65 kata (WAJIB 35-75 kata) untuk ditaruh tepat di bawah H2 agar dikutip Google AI Overviews</answer_first>\n"
			. "<geo_list>\nPoin ringkasan penting 1\nPoin ringkasan penting 2\nPoin ringkasan penting 3\nPoin ringkasan penting 4\n</geo_list>\n"
			. "<faqs>\nPertanyaan 1? | Jawaban singkat 1\nPertanyaan 2? | Jawaban singkat 2\n</faqs>\n"
			. "<links>\nfrasa kata dari isi artikel | URL dari daftar | Judul artikel\n</links>\n"
			. "Catatan untuk <links>: pilih 2-3 artikel paling relevan dari daftar, tulis frasa anchor alami yang ada di isi artikel (JANGAN tulis 'Anchor text 1').\n\n"
			. "Judul Artikel: {$title}\n"
			. "Isi Artikel:\n{$excerpt_text}\n\n"
			. "Daftar Artikel untuk Internal Link:\n"
			. implode( "\n", $link_list );

		$raw = $this->run_configured_llm( $prompt );
		if ( is_wp_error( $raw ) ) {
			wp_send_json_error( [ 'message' => $raw->get_error_message() ] );
		}

		$parsed = $this->parse_article_tags( $raw );
		if ( ! is_array( $parsed ) ) {
			$parsed = $this->extract_json( $raw );
		}
		if ( ! is_array( $parsed ) ) {
			wp_send_json_error( [ 'message' => __( 'Format respons AI tidak terbaca: ', 'opinikoe-seo' ) . wp_trim_words( wp_strip_all_tags( $raw ), 25 ) ] );
		}

		wp_send_json_success( $parsed );
	}

	/**
	 * AJAX: Recommend SEO Permalink (slug) & Meta Description options for Edit Snippet modal.
	 */
	public function ajax_recommend_snippet() {
		check_ajax_referer( 'opinikoe_ai_nonce', 'nonce' );
		if ( ! current_user_can( 'edit_posts' ) ) {
			wp_send_json_error( [ 'message' => __( 'Izin ditolak.', 'opinikoe-seo' ) ], 403 );
		}

		$title   = isset( $_POST['title'] ) ? sanitize_text_field( wp_unslash( $_POST['title'] ) ) : '';
		$content = isset( $_POST['content'] ) ? wp_strip_all_tags( wp_unslash( $_POST['content'] ) ) : '';
		$keyword = isset( $_POST['keyword'] ) ? sanitize_text_field( wp_unslash( $_POST['keyword'] ) ) : '';

		if ( mb_strlen( trim( $title ) ) < 3 && mb_strlen( trim( $content ) ) < 20 ) {
			wp_send_json_error( [ 'message' => __( 'Isi judul atau konten artikel terlebih dahulu agar AI bisa memberi rekomendasi.', 'opinikoe-seo' ) ] );
		}

		$excerpt = mb_substr( preg_replace( '/\s+/', ' ', $content ), 0, 5500 );
		$prompt  = "Kamu adalah Pakar SEO Google (2026) & Copywriter Bahasa Indonesia (EYD V).\n"
			. "Baca dan pahami ISI ARTIKEL secara utuh di bawah ini, lalu buatkan 3 rekomendasi SEO Title, 3 Permalink (slug), dan 3 Meta Description yang saling selaras, akurat sesuai isi artikel, dan memikat klik (CTR tinggi).\n"
			. "ATURAN KETAT:\n"
			. "- SEO Title WAJIB 40-58 karakter (maksimal 60 karakter) dan selaras dengan permalink.\n"
			. "- Permalink huruf kecil dipisah tanda hubung (-), singkat 3-6 kata.\n"
			. "- Meta Description WAJIB 125-155 karakter (DILARANG lebih dari 155 karakter), langsung tulis kalimat deskripsinya TANPA label/judul.\n"
			. "Focus Keyword: \"{$keyword}\"\n"
			. "Judul Saat Ini: \"{$title}\"\n"
			. "Isi Artikel Lengkap:\n{$excerpt}\n\n"
			. "Balas PERSIS dengan tag XML berikut:\n"
			. "<title1>judul SEO 1 maksimal 60 karakter</title1>\n"
			. "<title2>judul SEO 2 maksimal 60 karakter</title2>\n"
			. "<title3>judul SEO 3 maksimal 60 karakter</title3>\n"
			. "<slug1>slug-ramah-seo-1</slug1>\n"
			. "<slug2>slug-ramah-seo-2</slug2>\n"
			. "<slug3>slug-ramah-seo-3</slug3>\n"
			. "<meta1>kalimat meta description pertama 125-155 karakter</meta1>\n"
			. "<meta2>kalimat meta description kedua 125-155 karakter</meta2>\n"
			. "<meta3>kalimat meta description ketiga 125-155 karakter</meta3>";

		$raw = $this->run_configured_llm( $prompt );
		if ( is_wp_error( $raw ) ) {
			wp_send_json_error( [ 'message' => $raw->get_error_message() ] );
		}

		$parsed = $this->parse_snippet_tags( $raw );
		if ( ! is_array( $parsed ) || ( empty( $parsed['titles'] ) && empty( $parsed['slugs'] ) && empty( $parsed['metas'] ) ) ) {
			$parsed = $this->extract_json( $raw );
		}
		if ( ! is_array( $parsed ) || ( empty( $parsed['titles'] ) && empty( $parsed['slugs'] ) && empty( $parsed['metas'] ) ) ) {
			wp_send_json_error( [ 'message' => __( 'Gagal memproses rekomendasi snippet dari AI. Silakan coba lagi.', 'opinikoe-seo' ) ] );
		}

		wp_send_json_success( $parsed );
	}

	/**
	 * Trim text cleanly at word boundary to fit SEO character limits.
	 *
	 * @param string $text Input text.
	 * @param int    $max  Max character length.
	 * @return string
	 */
	private function trim_seo_length( $text, $max ) {
		$text = trim( preg_replace( '/\s+/', ' ', (string) $text ) );
		if ( mb_strlen( $text ) <= $max ) {
			return $text;
		}
		$cut   = mb_substr( $text, 0, $max );
		$space = mb_strrpos( $cut, ' ' );
		if ( false !== $space && $space >= (int) ( $max * 0.6 ) ) {
			$cut = mb_substr( $cut, 0, $space );
		}
		return rtrim( $cut, " \t\n\r\0\x0B.,;:-" );
	}

	/**
	 * Parse XML tags for Edit Snippet AI recommendations.
	 *
	 * @param string $raw Raw LLM output.
	 * @return array|null
	 */
	private function parse_snippet_tags( $raw ) {
		$clean  = preg_replace( '/<think>[\s\S]*?<\/think>/i', '', (string) $raw );
		$titles = [];
		$slugs  = [];
		$metas  = [];

		foreach ( [ 'title1', 'title2', 'title3' ] as $tag ) {
			if ( preg_match( '/<' . $tag . '>([\s\S]*?)<\/' . $tag . '>/i', $clean, $m ) ) {
				$t = sanitize_text_field( trim( preg_replace( '/^(?:seo\s*title\s*\d*\s*[:.-]?\s*|[\d\.\-\*]+\s*)/i', '', $m[1] ), " \t\n\r\0\x0B\"'" ) );
				if ( mb_strlen( $t ) >= 10 ) {
					$titles[] = $this->trim_seo_length( $t, 60 );
				}
			}
		}

		foreach ( [ 'slug1', 'slug2', 'slug3' ] as $tag ) {
			if ( preg_match( '/<' . $tag . '>([\s\S]*?)<\/' . $tag . '>/i', $clean, $m ) ) {
				$s = sanitize_title( trim( $m[1] ) );
				if ( '' !== $s ) {
					$slugs[] = $s;
				}
			}
		}

		foreach ( [ 'meta1', 'meta2', 'meta3' ] as $tag ) {
			if ( preg_match( '/<' . $tag . '>([\s\S]*?)<\/' . $tag . '>/i', $clean, $m ) ) {
				$txt = trim( preg_replace( '/^(?:meta\s*description\s*\d*\s*(?:\([^)]*\))?\s*[:.-]?\s*|[\d\.\-\*]+\s*)/i', '', $m[1] ), " \t\n\r\0\x0B\"'" );
				if ( mb_strlen( $txt ) >= 35 ) {
					$metas[] = $this->trim_seo_length( sanitize_text_field( $txt ), 155 );
				}
			}
		}

		// Legacy block fallback if model returned <slugs> or <metas>.
		if ( empty( $slugs ) && preg_match( '/<slugs>([\s\S]*?)<\/slugs>/i', $clean, $m ) ) {
			$lines = array_filter( array_map( 'trim', preg_split( '/\r\n|\r|\n/', $m[1] ) ) );
			foreach ( $lines as $line ) {
				$s = sanitize_title( preg_replace( '/^[\d\.\-\*\s]+/', '', $line ) );
				if ( '' !== $s ) {
					$slugs[] = $s;
				}
			}
		}
		if ( empty( $metas ) && preg_match( '/<metas>([\s\S]*?)<\/metas>/i', $clean, $m ) ) {
			$lines = array_filter( array_map( 'trim', preg_split( '/\r\n|\r|\n/', $m[1] ) ) );
			foreach ( $lines as $line ) {
				if ( preg_match( '/^meta\s*description\s*\d*[^:]*:\s*$/i', $line ) ) {
					continue;
				}
				$txt = trim( preg_replace( '/^(?:meta\s*description\s*\d*\s*(?:\([^)]*\))?\s*[:.-]?\s*|[\d\.\-\*]+\s*)/i', '', $line ), " \t\n\r\0\x0B\"'" );
				if ( mb_strlen( $txt ) >= 35 ) {
					$metas[] = $this->trim_seo_length( sanitize_text_field( $txt ), 155 );
				}
			}
		}

		if ( empty( $titles ) && empty( $slugs ) && empty( $metas ) ) {
			return null;
		}
		return [
			'titles' => array_slice( array_values( array_unique( $titles ) ), 0, 3 ),
			'slugs'  => array_slice( array_values( array_unique( $slugs ) ), 0, 3 ),
			'metas'  => array_slice( array_values( array_unique( $metas ) ), 0, 3 ),
		];
	}

	/**
	 * AJAX: Review a selected paragraph and return 3 rewrite styles for 1-click Replace.
	 */
	public function ajax_review_paragraph() {
		check_ajax_referer( 'opinikoe_ai_nonce', 'nonce' );
		if ( ! current_user_can( 'edit_posts' ) ) {
			wp_send_json_error( [ 'message' => __( 'Izin ditolak.', 'opinikoe-seo' ) ], 403 );
		}

		$paragraph = isset( $_POST['paragraph'] ) ? sanitize_textarea_field( wp_unslash( $_POST['paragraph'] ) ) : '';
		$title     = isset( $_POST['title'] ) ? sanitize_text_field( wp_unslash( $_POST['title'] ) ) : '';
		$keyword   = isset( $_POST['keyword'] ) ? sanitize_text_field( wp_unslash( $_POST['keyword'] ) ) : '';

		if ( mb_strlen( trim( $paragraph ) ) < 15 ) {
			wp_send_json_error( [ 'message' => __( 'Pilih/blok paragraf minimal 15 karakter di editor terlebih dahulu.', 'opinikoe-seo' ) ] );
		}

		$prompt = "Kamu adalah Editor Senior Bahasa Indonesia (EYD V + Humanizer) & Copywriter SEO.\n"
			. "Tinjau paragraf berikut dalam konteks artikel berjudul \"{$title}\" (focus keyword: \"{$keyword}\").\n"
			. "ATURAN: Koreksi tata bahasa EYD V, hapus gaya robot AI ('Di era digital...', 'tidak dapat dipungkiri', 'selain itu' berulang), pertahankan fakta asli.\n\n"
			. "Balas PERSIS menggunakan tag XML berikut (isi langsung di dalam tag):\n"
			. "<catatan>ringkasan 1-2 kalimat koreksi EYD & gaya bahasa yang ditemukan</catatan>\n"
			. "<opsi1>tulis ulang paragraf versi Koreksi EYD & Humanizer (alami)</opsi1>\n"
			. "<opsi2>tulis ulang paragraf versi Ramah AI Overviews (padat 40-60 kata)</opsi2>\n"
			. "<opsi3>tulis ulang paragraf versi Copywriting Persuasif & Kaya Entitas SEO</opsi3>\n\n"
			. "Paragraf Asli:\n{$paragraph}";

		$raw = $this->run_configured_llm( $prompt );
		if ( is_wp_error( $raw ) ) {
			wp_send_json_error( [ 'message' => $raw->get_error_message() ] );
		}

		$parsed = $this->parse_paragraph_tags( $raw );
		if ( ! is_array( $parsed ) || empty( $parsed['variants'] ) ) {
			$parsed = $this->extract_json( $raw );
		}
		if ( ! is_array( $parsed ) || empty( $parsed['variants'] ) ) {
			wp_send_json_error( [ 'message' => __( 'Gagal memproses variasi paragraf: ', 'opinikoe-seo' ) . wp_trim_words( wp_strip_all_tags( $raw ), 25 ) ] );
		}

		wp_send_json_success( $parsed );
	}

	/**
	 * AJAX: Audit & recommend SEO settings for Setup 1, 2, and 3.
	 */
	public function ajax_audit_settings() {
		check_ajax_referer( 'opinikoe_ai_nonce', 'nonce' );
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_send_json_error( [ 'message' => __( 'Izin ditolak.', 'opinikoe-seo' ) ], 403 );
		}

		$settings   = get_option( 'opinikoe_seo_settings', [] );
		$site_name  = ! empty( $settings['site_name'] ) ? $settings['site_name'] : get_bloginfo( 'name' );
		$site_desc  = get_bloginfo( 'description' );
		$cats       = get_categories( [ 'number' => 6, 'orderby' => 'count', 'order' => 'DESC', 'hide_empty' => false ] );
		$cat_names  = ! empty( $cats ) ? implode( ', ', wp_list_pluck( $cats, 'name' ) ) : 'Umum';
		$post_count = (int) wp_count_posts( 'post' )->publish;

		$prompt = "Kamu adalah konsultan Technical SEO & Google AI Overviews (2026).\n"
			. "Audit pengaturan SEO website berikut dan berikan rekomendasi konkret untuk Setup 1 (Identitas & Beranda), Setup 2 (Core SEO & AI), dan Setup 3 (Auto-SEO).\n"
			. "Data Situs:\n"
			. "- Nama Situs: {$site_name}\n"
			. "- Tagline: {$site_desc}\n"
			. "- Kategori Utama: {$cat_names}\n"
			. "- Jumlah Artikel: {$post_count}\n"
			. "- Homepage Title Saat Ini: " . ( $settings['homepage_title'] ?? '' ) . "\n"
			. "- Homepage Desc Saat Ini: " . ( $settings['homepage_description'] ?? '' ) . "\n"
			. "- Default Schema: " . ( $settings['default_schema_type'] ?? 'Article' ) . "\n"
			. "- AI Crawler Policy: " . ( $settings['ai_crawler_policy'] ?? 'allow_google_block_scrapers' ) . "\n"
			. "- Noindex Empty/Tag Archives: " . ( ! empty( $settings['noindex_empty_archives'] ) ? 'Aktif' : 'Mati' ) . "\n"
			. "- Redirect Attachments: " . ( ! empty( $settings['redirect_attachments'] ) ? 'Aktif' : 'Mati' ) . "\n\n"
			. "Balas PERSIS menggunakan tag XML berikut:\n"
			. "<homepage_title>rekomendasi Homepage Title optimal <= 60 karakter (boleh pakai %sitename% %sep% ...)</homepage_title>\n"
			. "<homepage_desc>rekomendasi Homepage Meta Description 135-155 karakter</homepage_desc>\n"
			. "<llms_summary>rekomendasi ringkasan 1-2 kalimat untuk /llms.txt</llms_summary>\n"
			. "<setup1_tips>1-2 kalimat saran untuk Setup 1 (Setup Awal)</setup1_tips>\n"
			. "<setup2_tips>1-2 kalimat saran untuk Setup 2 (Core SEO & AI, schema & crawler)</setup2_tips>\n"
			. "<setup3_tips>1-2 kalimat saran untuk Setup 3 (Fitur Otomatis / Crawl Budget)</setup3_tips>";

		$raw = $this->run_configured_llm( $prompt );
		if ( is_wp_error( $raw ) ) {
			wp_send_json_error( [ 'message' => $raw->get_error_message() ] );
		}

		$clean = preg_replace( '/<think>[\s\S]*?<\/think>/i', '', (string) $raw );
		$out   = [];
		foreach ( [ 'homepage_title', 'homepage_desc', 'llms_summary', 'setup1_tips', 'setup2_tips', 'setup3_tips' ] as $tag ) {
			if ( preg_match( '/<' . $tag . '>([\s\S]*?)<\/' . $tag . '>/i', $clean, $m ) ) {
				$out[ $tag ] = trim( $m[1] );
			}
		}

		if ( empty( $out ) ) {
			wp_send_json_error( [ 'message' => __( 'Gagal memproses audit AI: ', 'opinikoe-seo' ) . wp_trim_words( wp_strip_all_tags( $raw ), 25 ) ] );
		}

		wp_send_json_success( $out );
	}

	/**
	 * Execute prompt using Primary AI profile with automatic fallback to Backup profiles.
	 *
	 * @param string $prompt Prompt text.
	 * @return string|WP_Error
	 */
	private function run_configured_llm( $prompt ) {
		$settings = get_option( 'opinikoe_seo_settings', [] );
		if ( empty( $settings['ai_enabled'] ) ) {
			return new WP_Error( 'ai_disabled', __( 'AI Optimizer belum diaktifkan. Aktifkan di menu SEO > 2. Core SEO & AI.', 'opinikoe-seo' ) );
		}

		$profiles = self::get_profiles();
		$queue    = [];

		foreach ( $profiles as $p ) {
			if ( ( $p['status'] ?? '' ) === 'primary' ) {
				array_unshift( $queue, $p );
			} elseif ( ( $p['status'] ?? '' ) === 'backup' ) {
				$queue[] = $p;
			}
		}

		if ( empty( $queue ) ) {
			$provider   = $settings['ai_provider'] ?? 'gemini';
			$model      = ! empty( $settings['ai_custom_model'] ) ? $settings['ai_custom_model'] : ( $settings['ai_model'] ?? 'gemini-2.5-flash' );
			$api_key    = $settings['ai_api_key'] ?? '';
			$cf_account = $settings['ai_cf_account_id'] ?? '';
			return $this->call_llm( $provider, $model, $api_key, $cf_account, $prompt );
		}

		$last_err = new WP_Error( 'no_active_ai', __( 'Tidak ada profil API AI yang aktif.', 'opinikoe-seo' ) );
		foreach ( $queue as $prof ) {
			$res = $this->call_llm(
				$prof['provider'] ?? 'gemini',
				$prof['model'] ?? '',
				$prof['api_key'] ?? '',
				$prof['cf_account_id'] ?? '',
				$prompt
			);
			if ( ! is_wp_error( $res ) ) {
				return $res;
			}
			$last_err = $res;
		}

		return $last_err;
	}

	/**
	 * Dispatch HTTP request to the chosen free-tier provider.
	 *
	 * @param string $provider   Provider slug.
	 * @param string $model      Model ID.
	 * @param string $api_key    API key / token.
	 * @param string $cf_account Cloudflare Account ID (if cloudflare).
	 * @param string $prompt     Prompt text.
	 * @return string|WP_Error
	 */
	private function call_llm( $provider, $model, $api_key, $cf_account, $prompt ) {
		if ( empty( $api_key ) ) {
			return new WP_Error( 'missing_key', __( 'API Key AI belum diisi di pengaturan Opinikoe SEO.', 'opinikoe-seo' ) );
		}

		if ( 'gemini' === $provider ) {
			$model = $model ?: 'gemini-2.5-flash';
			$url   = 'https://generativelanguage.googleapis.com/v1beta/models/' . rawurlencode( $model ) . ':generateContent';
			$res   = wp_remote_post(
				$url,
				[
					'timeout' => 45,
					'headers' => [
						'Content-Type'   => 'application/json',
						'x-goog-api-key' => $api_key,
					],
					'body'    => wp_json_encode(
						[
							'contents' => [
								[ 'parts' => [ [ 'text' => $prompt ] ] ],
							],
						]
					),
				]
			);
			return $this->parse_gemini_response( $res );
		}

		if ( 'cloudflare' === $provider ) {
			if ( empty( $cf_account ) ) {
				return new WP_Error( 'missing_cf_account', __( 'Cloudflare Account ID wajib diisi untuk Workers AI.', 'opinikoe-seo' ) );
			}
			$model = $model ?: '@cf/meta/llama-3.3-70b-instruct-fp8-fast';
			if ( ! preg_match( '/^[a-zA-Z0-9._\/@-]+$/', $model ) || false !== strpos( $model, '..' ) ) {
				return new WP_Error( 'invalid_model', __( 'Format nama model Cloudflare tidak valid.', 'opinikoe-seo' ) );
			}
			$url = 'https://api.cloudflare.com/client/v4/accounts/' . rawurlencode( $cf_account ) . '/ai/run/' . ltrim( $model, '/' );
			$res = wp_remote_post(
				$url,
				[
					'timeout' => 45,
					'headers' => [
						'Content-Type'  => 'application/json',
						'Authorization' => 'Bearer ' . $api_key,
					],
					'body'    => wp_json_encode(
						[
							'max_tokens' => 1500,
							'messages'   => [
								[ 'role' => 'user', 'content' => $prompt ],
							],
						]
					),
				]
			);
			if ( is_wp_error( $res ) ) {
				return $res;
			}
			$body = json_decode( wp_remote_retrieve_body( $res ), true );
			if ( ! empty( $body['result']['response'] ) ) {
				return (string) $body['result']['response'];
			}
			return new WP_Error( 'cf_error', $body['errors'][0]['message'] ?? __( 'Gagal memanggil Cloudflare Workers AI.', 'opinikoe-seo' ) );
		}

		// Groq & OpenRouter use OpenAI-compatible chat/completions.
		$endpoint = ( 'openrouter' === $provider )
			? 'https://openrouter.ai/api/v1/chat/completions'
			: 'https://api.groq.com/openai/v1/chat/completions';

		$headers = [
			'Content-Type'  => 'application/json',
			'Authorization' => 'Bearer ' . $api_key,
		];
		if ( 'openrouter' === $provider ) {
			$headers['HTTP-Referer'] = home_url( '/' );
			$headers['X-Title']      = get_bloginfo( 'name' );
		}

		$payload = [
			'model'    => $model ?: ( 'openrouter' === $provider ? 'openrouter/free' : 'llama-3.3-70b-versatile' ),
			'messages' => [
				[ 'role' => 'user', 'content' => $prompt ],
			],
		];
		if ( 'groq' === $provider && false !== strpos( $prompt, '"seo_titles"' ) ) {
			$payload['response_format'] = [ 'type' => 'json_object' ];
		}

		$res = wp_remote_post(
			$endpoint,
			[
				'timeout' => 45,
				'headers' => $headers,
				'body'    => wp_json_encode( $payload ),
			]
		);

		if ( is_wp_error( $res ) ) {
			return $res;
		}
		$code = wp_remote_retrieve_response_code( $res );
		$body = json_decode( wp_remote_retrieve_body( $res ), true );
		if ( $code >= 400 ) {
			return new WP_Error( 'api_error', $body['error']['message'] ?? ( 'HTTP ' . $code ) );
		}
		if ( ! empty( $body['choices'][0]['message']['content'] ) ) {
			return (string) $body['choices'][0]['message']['content'];
		}
		return new WP_Error( 'empty_response', __( 'Respons kosong dari API AI.', 'opinikoe-seo' ) );
	}

	/**
	 * Parse Gemini API HTTP response.
	 *
	 * @param array|WP_Error $res HTTP response.
	 * @return string|WP_Error
	 */
	private function parse_gemini_response( $res ) {
		if ( is_wp_error( $res ) ) {
			return $res;
		}
		$code = wp_remote_retrieve_response_code( $res );
		$body = json_decode( wp_remote_retrieve_body( $res ), true );
		if ( $code >= 400 ) {
			return new WP_Error( 'gemini_error', $body['error']['message'] ?? ( 'Gemini HTTP ' . $code ) );
		}
		if ( ! empty( $body['candidates'][0]['content']['parts'][0]['text'] ) ) {
			return (string) $body['candidates'][0]['content']['parts'][0]['text'];
		}
		return new WP_Error( 'gemini_empty', __( 'Respons kosong dari Google Gemini API.', 'opinikoe-seo' ) );
	}

	/**
	 * Parse XML-like tags from AI Article Optimization response.
	 *
	 * @param string $raw Raw AI response.
	 * @return array|null
	 */
	private function parse_article_tags( $raw ) {
		$clean = preg_replace( '/<think>[\s\S]*?<\/think>/i', '', (string) $raw );
		$res   = [];

		if ( preg_match( '/<titles>([\s\S]*?)<\/titles>/i', $clean, $m ) ) {
			$lines = array_values( array_filter( array_map( 'trim', preg_split( '/\r\n|\r|\n/', $m[1] ) ) ) );
			if ( ! empty( $lines ) ) {
				$res['seo_titles'] = array_slice( $lines, 0, 3 );
			}
		}
		if ( preg_match( '/<meta>([\s\S]*?)<\/meta>/i', $clean, $m ) ) {
			$res['meta_description'] = trim( $m[1] );
		}
		if ( preg_match( '/<keywords>([\s\S]*?)<\/keywords>/i', $clean, $m ) ) {
			$res['focus_keywords'] = array_values( array_filter( array_map( 'trim', explode( ',', $m[1] ) ) ) );
		}
		if ( preg_match( '/<aio_heading>([\s\S]*?)<\/aio_heading>/i', $clean, $m ) ) {
			$res['aio_heading'] = sanitize_text_field( trim( $m[1] ) );
		}
		if ( preg_match( '/<answer_first>([\s\S]*?)<\/answer_first>/i', $clean, $m ) ) {
			$res['answer_first'] = trim( $m[1] );
		}
		if ( preg_match( '/<geo_list>([\s\S]*?)<\/geo_list>/i', $clean, $m ) ) {
			$items = [];
			foreach ( preg_split( '/\r\n|\r|\n/', trim( $m[1] ) ) as $line ) {
				$it = sanitize_text_field( trim( preg_replace( '/^[\d\.\-\*\x{2022}\s]+/u', '', $line ) ) );
				if ( '' !== $it ) {
					$items[] = $it;
				}
			}
			if ( ! empty( $items ) ) {
				$res['geo_list'] = array_slice( $items, 0, 6 );
			}
		}
		if ( preg_match( '/<faqs>([\s\S]*?)<\/faqs>/i', $clean, $m ) ) {
			$faqs = [];
			foreach ( preg_split( '/\r\n|\r|\n/', trim( $m[1] ) ) as $line ) {
				$parts = array_map( 'trim', explode( '|', $line, 2 ) );
				if ( 2 === count( $parts ) && ! empty( $parts[0] ) && ! empty( $parts[1] ) ) {
					$faqs[] = [ 'question' => $parts[0], 'answer' => $parts[1] ];
				}
			}
			if ( ! empty( $faqs ) ) {
				$res['faqs'] = $faqs;
			}
		}
		if ( preg_match( '/<links>([\s\S]*?)<\/links>/i', $clean, $m ) ) {
			$links = [];
			foreach ( preg_split( '/\r\n|\r|\n/', trim( $m[1] ) ) as $line ) {
				$parts = array_map( 'trim', explode( '|', $line, 3 ) );
				if ( count( $parts ) >= 2 && preg_match( '/^https?:\/\//i', $parts[1] ) ) {
					$links[] = [
						'anchor' => $parts[0],
						'url'    => $parts[1],
						'title'  => $parts[2] ?? $parts[1],
					];
				}
			}
			if ( ! empty( $links ) ) {
				$res['internal_links'] = $links;
			}
		}

		return ( ! empty( $res['seo_titles'] ) || ! empty( $res['meta_description'] ) || ! empty( $res['answer_first'] ) ) ? $res : null;
	}

	/**
	 * Parse XML-like tags from AI Paragraph Review response.
	 *
	 * @param string $raw Raw AI response.
	 * @return array|null
	 */
	private function parse_paragraph_tags( $raw ) {
		$clean    = preg_replace( '/<think>[\s\S]*?<\/think>/i', '', (string) $raw );
		$notes    = '';
		$variants = [];

		if ( preg_match( '/<catatan>([\s\S]*?)<\/catatan>/i', $clean, $m ) ) {
			$notes = trim( $m[1] );
		}
		$styles = [
			'opsi1' => 'Koreksi EYD & Humanizer (Alami)',
			'opsi2' => 'Ramah AI Overviews (Answer-First 40–60 kata)',
			'opsi3' => 'Copywriting Persuasif (Marketing & SEO)',
		];
		foreach ( $styles as $tag => $label ) {
			if ( preg_match( '/<' . $tag . '>([\s\S]*?)<\/' . $tag . '>/i', $clean, $m ) ) {
				$txt = trim( $m[1] );
				if ( ! empty( $txt ) ) {
					$variants[] = [ 'style' => $label, 'text' => $txt ];
				}
			}
		}

		// Fallback if smaller model dropped XML tags and used "Opsi 1:" or "1." format.
		if ( empty( $variants ) ) {
			if ( preg_match_all( '/(?:^|\n)\s*(?:\*{0,2}(?:opsi|variasi)\s*[1-3]\*{0,2}\s*[:.-]?|[1-3]\.)\s*([^\n]+(?:\n(?!(?:\*{0,2}(?:opsi|variasi)\s*[1-3]|[1-3]\.))[^\n]+)*)/i', $clean, $matches ) ) {
				$labels = array_values( $styles );
				foreach ( array_slice( $matches[1], 0, 3 ) as $idx => $txt ) {
					$t = trim( $txt );
					if ( mb_strlen( $t ) >= 15 ) {
						$variants[] = [ 'style' => $labels[ $idx ] ?? ( 'Variasi ' . ( $idx + 1 ) ), 'text' => $t ];
					}
				}
			}
		}

		return ! empty( $variants ) ? [ 'grammar_notes' => $notes, 'variants' => $variants ] : null;
	}

	/**
	 * Extract JSON object from LLM text response (handles accidental markdown fences).
	 *
	 * @param string $raw Raw text.
	 * @return array|null
	 */
	private function extract_json( $raw ) {
		// Strip <think>...</think> reasoning blocks (e.g. Qwen/DeepSeek) and markdown fences.
		$clean = preg_replace( '/<think>[\s\S]*?<\/think>/i', '', (string) $raw );
		$clean = trim( preg_replace( '/^```(?:json)?\s*|\s*```$/m', '', trim( $clean ) ) );
		$data  = json_decode( $clean, true );
		if ( is_array( $data ) ) {
			return $data;
		}
		if ( preg_match( '/\{[\s\S]*\}/', $clean, $m ) ) {
			$json_str = $m[0];
			$data     = json_decode( $json_str, true );
			if ( is_array( $data ) ) {
				return $data;
			}
			// Fallback: remove trailing commas and control chars inside strings.
			$json_str = preg_replace( '/,\s*([\}\]])/', '$1', $json_str );
			$json_str = preg_replace( '/[\x00-\x08\x0B\x0C\x0E-\x1F]+/', ' ', $json_str );
			$data     = json_decode( $json_str, true, 512, JSON_INVALID_UTF8_IGNORE );
			if ( is_array( $data ) ) {
				return $data;
			}
		}
		return null;
	}
}

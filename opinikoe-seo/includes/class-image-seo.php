<?php
/**
 * Image SEO (Auto Alt/Title) & Breadcrumbs shortcode module.
 */

defined( 'ABSPATH' ) || exit;

class Opinikoe_SEO_Image_And_Breadcrumbs {

	/**
	 * Constructor.
	 *
	 * @param bool $enable_image_seo   Enable auto alt tags.
	 * @param bool $enable_breadcrumbs Enable breadcrumbs shortcode.
	 */
	public function __construct( $enable_image_seo = true, $enable_breadcrumbs = true ) {
		if ( $enable_image_seo ) {
			add_filter( 'wp_get_attachment_image_attributes', [ $this, 'filter_attachment_alt' ], 10, 2 );
			add_filter( 'the_content', [ $this, 'inject_missing_content_alt' ], 20 );
		}

		if ( $enable_breadcrumbs ) {
			add_shortcode( 'opinikoe_breadcrumbs', [ $this, 'render_breadcrumbs' ] );
			add_shortcode( 'opinikoe_breadcrumb', [ $this, 'render_breadcrumbs' ] );
		}

		$settings = get_option( 'opinikoe_seo_settings', [] );
		if ( ! empty( $settings['strip_category_base'] ) ) {
			add_filter( 'category_link', [ $this, 'strip_category_base_link' ], 10, 2 );
			add_filter( 'category_rewrite_rules', [ $this, 'strip_category_rewrite_rules' ] );
			add_filter( 'query_vars', [ $this, 'add_category_redirect_var' ] );
			add_filter( 'request', [ $this, 'redirect_old_category_base' ] );
		}

		if ( ! empty( $settings['nofollow_external_links'] ) ) {
			add_filter( 'the_content', [ $this, 'add_nofollow_external_links' ], 25 );
		}

		add_shortcode( 'opinikoe_share', [ $this, 'render_social_share' ] );
		if ( ! isset( $settings['social_share_auto'] ) || ! empty( $settings['social_share_auto'] ) ) {
			add_filter( 'the_content', [ $this, 'append_social_share' ], 30 );
		}
	}

	/**
	 * Fill empty alt attribute on WP attachment images.
	 *
	 * @param array   $attr       Attributes.
	 * @param WP_Post $attachment Attachment post.
	 * @return array
	 */
	public function filter_attachment_alt( $attr, $attachment ) {
		if ( empty( $attr['alt'] ) ) {
			$post_title  = get_the_title();
			$attr['alt'] = ! empty( $post_title ) ? wp_strip_all_tags( $post_title ) : wp_strip_all_tags( $attachment->post_title );
		}
		return $attr;
	}

	/**
	 * Inject missing alt attributes on <img> tags inside post content.
	 *
	 * @param string $content Post content.
	 * @return string
	 */
	public function inject_missing_content_alt( $content ) {
		if ( is_admin() || false === strpos( $content, '<img' ) ) {
			return $content;
		}

		$fallback_alt = esc_attr( wp_strip_all_tags( get_the_title() ) );
		if ( empty( $fallback_alt ) ) {
			return $content;
		}

		return preg_replace_callback(
			'/<img\s+([^>]+)>/i',
			function ( $matches ) use ( $fallback_alt ) {
				$attrs = $matches[1];
				if ( preg_match( '/\balt\s*=\s*["\'][^"\']+["\']/i', $attrs ) ) {
					return $matches[0];
				}
				if ( preg_match( '/\balt\s*=\s*["\']["\']/i', $attrs ) ) {
					return '<img ' . preg_replace( '/\balt\s*=\s*["\']["\']/i', 'alt="' . $fallback_alt . '"', $attrs ) . '>';
				}
				return '<img alt="' . $fallback_alt . '" ' . $attrs . '>';
			},
			$content
		);
	}

	/**
	 * Render [opinikoe_breadcrumbs] shortcode.
	 *
	 * @return string
	 */
	public function render_breadcrumbs() {
		if ( is_front_page() ) {
			return '';
		}

		$crumbs   = [];
		$crumbs[] = '<a href="' . esc_url( home_url( '/' ) ) . '">' . esc_html__( 'Beranda', 'opinikoe-seo' ) . '</a>';

		if ( is_singular( 'post' ) ) {
			$cats = get_the_category();
			if ( ! empty( $cats ) ) {
				$crumbs[] = '<a href="' . esc_url( get_category_link( $cats[0]->term_id ) ) . '">' . esc_html( $cats[0]->name ) . '</a>';
			}
			$crumbs[] = '<span>' . esc_html( get_the_title() ) . '</span>';
		} elseif ( is_singular() ) {
			$crumbs[] = '<span>' . esc_html( get_the_title() ) . '</span>';
		} elseif ( is_category() || is_tag() ) {
			$term     = get_queried_object();
			$crumbs[] = '<span>' . esc_html( $term ? $term->name : '' ) . '</span>';
		}

		return '<nav class="opinikoe-breadcrumbs" aria-label="Breadcrumb">' . implode( ' &raquo; ', $crumbs ) . '</nav>';
	}

	/**
	 * Remove /category/ base from category permalink.
	 *
	 * @param string $termlink Term link.
	 * @return string
	 */
	public function strip_category_base_link( $termlink ) {
		$base = get_option( 'category_base' );
		$base = ! empty( $base ) ? trim( $base, '/' ) : 'category';
		return str_replace( '/' . $base . '/', '/', $termlink );
	}

	/**
	 * Rewrite rules without /category/ base.
	 *
	 * @return array
	 */
	public function strip_category_rewrite_rules() {
		$rules      = [];
		$categories = get_categories( [ 'hide_empty' => false ] );
		$base       = get_option( 'category_base' );
		$base       = ! empty( $base ) ? trim( $base, '/' ) : 'category';

		foreach ( $categories as $cat ) {
			$slug = $cat->slug;
			if ( $cat->parent ) {
				$parents = get_category_parents( $cat->parent, false, '/', true );
				if ( ! is_wp_error( $parents ) ) {
					$slug = $parents . $slug;
				}
			}
			$rules[ '(' . $slug . ')/(?:feed/)?(feed|rdf|rss|rss2|atom)/?$' ] = 'index.php?category_name=$matches[1]&feed=$matches[2]';
			$rules[ '(' . $slug . ')/page/?([0-9]{1,})/?$' ]                  = 'index.php?category_name=$matches[1]&paged=$matches[2]';
			$rules[ '(' . $slug . ')/?$' ]                                     = 'index.php?category_name=$matches[1]';
		}

		$rules[ $base . '/(.*)$' ] = 'index.php?opinikoe_cat_redirect=$matches[1]';
		return $rules;
	}

	/**
	 * Register query var for old category base redirect.
	 *
	 * @param array $vars Query vars.
	 * @return array
	 */
	public function add_category_redirect_var( $vars ) {
		$vars[] = 'opinikoe_cat_redirect';
		return $vars;
	}

	/**
	 * 301 redirect old /category/slug URLs to /slug/.
	 *
	 * @param array $query_vars Query vars.
	 * @return array
	 */
	public function redirect_old_category_base( $query_vars ) {
		if ( ! empty( $query_vars['opinikoe_cat_redirect'] ) ) {
			$target = home_url( '/' . ltrim( sanitize_text_field( $query_vars['opinikoe_cat_redirect'] ), '/' ) );
			wp_safe_redirect( esc_url_raw( $target ), 301 );
			exit;
		}
		return $query_vars;
	}

	/**
	 * Add rel="nofollow noopener" to external links in post content.
	 *
	 * @param string $content Post content.
	 * @return string
	 */
	public function add_nofollow_external_links( $content ) {
		if ( is_admin() || false === strpos( $content, '<a ' ) ) {
			return $content;
		}

		$site_host = wp_parse_url( home_url(), PHP_URL_HOST );

		return preg_replace_callback(
			'/<a\s+([^>]*href=["\'](https?:\/\/[^"\']+)["\'][^>]*)>/i',
			function ( $matches ) use ( $site_host ) {
				$attrs     = $matches[1];
				$link_host = wp_parse_url( $matches[2], PHP_URL_HOST );

				if ( empty( $link_host ) || $link_host === $site_host ) {
					return $matches[0];
				}
				if ( preg_match( '/\brel\s*=\s*["\']([^"\']*)["\']/i', $attrs, $rel_match ) ) {
					if ( false !== stripos( $rel_match[1], 'nofollow' ) ) {
						return $matches[0];
					}
					$new_rel = trim( $rel_match[1] . ' nofollow noopener' );
					return '<a ' . preg_replace( '/\brel\s*=\s*["\'][^"\']*["\']/i', 'rel="' . esc_attr( $new_rel ) . '"', $attrs ) . '>';
				}
				return '<a rel="nofollow noopener" ' . $attrs . '>';
			},
			$content
		);
	}

	/**
	 * Append lightweight social share buttons after single post content.
	 *
	 * @param string $content Post content.
	 * @return string
	 */
	public function append_social_share( $content ) {
		if ( ! is_singular( 'post' ) || ! in_the_loop() || ! is_main_query() ) {
			return $content;
		}
		return $content . $this->render_social_share();
	}

	/**
	 * Render [opinikoe_share] zero-JS social share buttons with official SVG icons (WA, Telegram, FB, LinkedIn, X).
	 *
	 * @return string
	 */
	public function render_social_share() {
		$settings = get_option( 'opinikoe_seo_settings', [] );
		$enabled  = isset( $settings['social_share_platforms'] ) && is_array( $settings['social_share_platforms'] )
			? $settings['social_share_platforms']
			: [ 'whatsapp', 'telegram', 'facebook', 'linkedin', 'x' ];

		if ( empty( $enabled ) ) {
			return '';
		}

		$url   = rawurlencode( get_permalink() );
		$title = rawurlencode( html_entity_decode( get_the_title(), ENT_QUOTES, 'UTF-8' ) );

		$links = [
			'whatsapp' => [
				'title' => 'WhatsApp',
				'url'   => "https://api.whatsapp.com/send?text={$title}%20{$url}",
				'bg'    => '#25D366',
				'svg'   => '<svg viewBox="0 0 24 24" width="15" height="15" fill="currentColor" aria-hidden="true"><path d="M12.04 2C6.58 2 2.13 6.45 2.13 11.91c0 1.75.46 3.45 1.32 4.95L2.05 22l5.25-1.38c1.45.79 3.08 1.21 4.74 1.21 5.46 0 9.91-4.45 9.91-9.91C21.95 6.45 17.5 2 12.04 2zm5.82 14.01c-.24.68-1.41 1.3-1.96 1.38-.52.08-1.18.11-1.9-.12-.44-.14-1-.33-1.72-.64-3.03-1.31-5-4.37-5.15-4.57-.15-.2-1.23-1.64-1.23-3.13 0-1.49.78-2.22 1.06-2.52.28-.3.61-.38.81-.38.2 0 .41.01.59.01.19 0 .44-.07.69.53.26.62.88 2.14.96 2.3.08.16.13.35.03.55-.1.2-.15.33-.3.51-.15.18-.32.4-.45.54-.15.15-.31.32-.13.62.18.3.79 1.3 1.7 2.11 1.17 1.04 2.15 1.37 2.46 1.52.31.15.49.13.67-.08.18-.21.77-.9.98-1.21.21-.31.41-.26.69-.16.28.1 1.78.84 2.09.99.31.15.51.23.59.35.08.12.08.71-.16 1.39z"/></svg>',
			],
			'telegram' => [
				'title' => 'Telegram',
				'url'   => "https://t.me/share/url?url={$url}&text={$title}",
				'bg'    => '#0088CC',
				'svg'   => '<svg viewBox="0 0 24 24" width="15" height="15" fill="currentColor" aria-hidden="true"><path d="M9.78 18.65l.28-4.23 7.68-6.92c.34-.31-.07-.46-.52-.19L7.74 13.3 3.64 12c-.88-.25-.89-.86.2-1.3l15.97-6.16c.73-.33 1.43.18 1.15 1.3l-2.72 12.81c-.19.91-.74 1.13-1.5.71L12.6 16.3l-1.99 1.93c-.23.23-.42.42-.83.42z"/></svg>',
			],
			'facebook' => [
				'title' => 'Facebook',
				'url'   => "https://www.facebook.com/sharer/sharer.php?u={$url}",
				'bg'    => '#1877F2',
				'svg'   => '<svg viewBox="0 0 24 24" width="15" height="15" fill="currentColor" aria-hidden="true"><path d="M14 13.5h2.5l1-4H14v-2c0-1.03 0-2 2-2h1.5V2.14c-.326-.043-1.557-.14-2.857-.14C11.928 2 10 3.657 10 6.7v2.8H7v4h3V22h4v-8.5z"/></svg>',
			],
			'linkedin' => [
				'title' => 'LinkedIn',
				'url'   => "https://www.linkedin.com/sharing/share-offsite/?url={$url}",
				'bg'    => '#0A66C2',
				'svg'   => '<svg viewBox="0 0 24 24" width="15" height="15" fill="currentColor" aria-hidden="true"><path d="M6.94 5a2 2 0 1 1-4-.002 2 2 0 0 1 4 .002zM7 8.48H3V21h4V8.48zm6.32 0H9.34V21h3.94v-6.57c0-3.66 4.77-4 4.77 0V21H22v-7.93c0-6.17-7.06-5.94-8.72-2.91l.04-1.68z"/></svg>',
			],
			'x'        => [
				'title' => 'X (Twitter)',
				'url'   => "https://twitter.com/intent/tweet?url={$url}&text={$title}",
				'bg'    => '#111111',
				'svg'   => '<svg viewBox="0 0 24 24" width="14" height="14" fill="currentColor" aria-hidden="true"><path d="M18.244 2.25h3.308l-7.227 8.26 8.502 11.24H16.17l-5.214-6.817L4.99 21.75H1.68l7.73-8.835L1.254 2.25H8.08l4.713 6.231zm-1.161 17.52h1.833L7.084 4.126H5.117z"/></svg>',
			],
		];

		$items_html = '';
		foreach ( $links as $slug => $info ) {
			if ( ! in_array( $slug, $enabled, true ) ) {
				continue;
			}
			$items_html .= '<a class="opinikoe-share-btn" href="' . esc_url( $info['url'] ) . '" title="' . esc_attr( $info['title'] ) . '" aria-label="' . esc_attr( sprintf( 'Bagikan ke %s', $info['title'] ) ) . '" target="_blank" rel="nofollow noopener noreferrer" style="background:' . esc_attr( $info['bg'] ) . ';">' . $info['svg'] . '</a>';
		}

		if ( empty( $items_html ) ) {
			return '';
		}

		static $css_printed = false;
		$style              = '';
		if ( ! $css_printed ) {
			$css_printed = true;
			$style       = '<style>.opinikoe-social-share{margin:16px 0;padding:10px 0;border-top:1px solid #e5e7eb;display:flex;flex-wrap:nowrap;align-items:center;gap:6px;overflow-x:auto}.opinikoe-social-share .opinikoe-share-label{font-size:12px;font-weight:700;margin-right:2px;white-space:nowrap}.opinikoe-social-share .opinikoe-share-btn{width:30px;height:30px;border-radius:6px;color:#fff!important;display:inline-flex;align-items:center;justify-content:center;text-decoration:none!important;flex:0 0 auto;transition:opacity .15s}.opinikoe-social-share .opinikoe-share-btn:hover{opacity:.86}@media(max-width:768px){.opinikoe-social-share{gap:5px;padding:8px 0}.opinikoe-social-share .opinikoe-share-btn{width:27px;height:27px;border-radius:5px}.opinikoe-social-share .opinikoe-share-btn svg{width:13px;height:13px}}</style>';
		}

		return $style
			. '<div class="opinikoe-social-share">'
			. '<span class="opinikoe-share-label">' . esc_html__( 'Bagikan:', 'opinikoe-seo' ) . '</span>'
			. $items_html
			. '</div>';
	}
}

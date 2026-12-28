<?php
/**
 * Redirections (301/302/410) & 404 Monitor module using dedicated custom tables.
 */

defined( 'ABSPATH' ) || exit;

class Opinikoe_SEO_Redirections {

	/**
	 * @var bool
	 */
	private $enable_redirects;

	/**
	 * @var bool
	 */
	private $enable_404;

	/**
	 * Constructor.
	 *
	 * @param bool $enable_redirects Enable redirections.
	 * @param bool $enable_404       Enable 404 monitor.
	 */
	public function __construct( $enable_redirects = true, $enable_404 = true ) {
		$this->enable_redirects = $enable_redirects;
		$this->enable_404       = $enable_404;

		add_action( 'init', [ $this, 'maybe_block_bot_scanner' ], 0 );
		add_action( 'template_redirect', [ $this, 'handle_request' ], 1 );
		add_action( 'post_updated', [ $this, 'maybe_auto_post_redirect' ], 10, 3 );
	}

	/**
	 * Check if a request URI matches known automated bot/exploit scanner probes.
	 *
	 * @param string $uri Request URI.
	 * @return bool
	 */
	public static function is_bot_scanner_path( $uri ) {
		$path = (string) wp_parse_url( (string) $uri, PHP_URL_PATH );
		if ( '' === $path || '/' === $path ) {
			return false;
		}
		// Never block Google AdSense / AdMob ads.txt or app-ads.txt.
		if ( preg_match( '/^\/(?:app-)?ads\.txt$/i', $path ) ) {
			return false;
		}
		$patterns = [
			'/(?:^|\/)\.(?:env|git|git-credentials|gitmodules|svn|hg|bzr|DS_Store|htaccess|htpasswd|aws|chef|codex|chalice|config|continue|anthropic|m2|gem|kube|docker|dockercfg|netrc|pypirc|npmrc|composer-auth|my\.cnf|pgpass|s3cfg|msmtprc|esmtprc)(?:$|\/|\.|-)/i',
			'/\.(?:bak|old|sql|7z|log|ini|swp|tfstate)$/i',
			'/^\/(?:backup|website|database|db|site|www|wwwroot|htdocs|dump|web)(?:\.sql)?\.zip$/i',
			'/(?:^|\/)(?:credentials\.json|aws-exports\.js|google-services\.json|settings\.xml|auth\.json|docker-compose[^\/]*\.yml|redis\.conf|robomongo\.json|appsettings[^\/]*\.json|web\.config|wp-config\.txt|parameters\.yml|aws\.env|env(?:\.production)?\.js|_netrc)$/i',
			'/(?:^|\/)(?:app\/(?:etc|config)\/|config\/(?:database\.yml|aws\.yml|mail\.php|secrets\.yml|env\.js)|sites\/default\/|admin\/controller\/extension\/|actuator\/|_profiler\/|CVS\/)/i',
			'/^\/(?:files|images|uploads)\/?$/i',
			'/(?:^|\/)wp-content\/(?:plugins|themes|uploads)\/.*\.php$/i',
			'/(?:^|\/)(?:info|phpinfo|php_info|up|db|shell|c99|r57|eval-stdin|wso|alfa|xleet)\.php$/i',
			'/(?:^|\/)wlwmanifest\.xml$/i',
		];
		foreach ( $patterns as $rx ) {
			if ( preg_match( $rx, $path ) ) {
				return true;
			}
		}
		return false;
	}

	/**
	 * Immediately reject known bot/exploit scanner probes with lightweight 410 Gone before theme/query loads.
	 */
	public function maybe_block_bot_scanner() {
		if ( is_admin() || wp_doing_ajax() || wp_doing_cron() ) {
			return;
		}
		$settings = get_option( 'opinikoe_seo_settings', [] );
		if ( isset( $settings['block_404_scanners'] ) && empty( $settings['block_404_scanners'] ) ) {
			return;
		}
		$request_uri = isset( $_SERVER['REQUEST_URI'] ) ? sanitize_text_field( wp_unslash( $_SERVER['REQUEST_URI'] ) ) : '';
		if ( '' !== $request_uri && self::is_bot_scanner_path( $request_uri ) ) {
			status_header( 410 );
			header( 'X-Robots-Tag: noindex, nofollow' );
			exit;
		}
	}

	/**
	 * Automatically create a 301 redirect when a published post/page slug changes.
	 *
	 * @param int     $post_id     Post ID.
	 * @param WP_Post $post_after  Post object after update.
	 * @param WP_Post $post_before Post object before update.
	 */
	public function maybe_auto_post_redirect( $post_id, $post_after, $post_before ) {
		if ( ! $this->enable_redirects || wp_is_post_revision( $post_id ) || wp_is_post_autosave( $post_id ) ) {
			return;
		}
		if ( 'publish' !== $post_before->post_status || 'publish' !== $post_after->post_status ) {
			return;
		}
		if ( $post_before->post_name === $post_after->post_name || empty( $post_before->post_name ) ) {
			return;
		}

		$settings = get_option( 'opinikoe_seo_settings', [] );
		if ( isset( $settings['auto_post_redirect'] ) && empty( $settings['auto_post_redirect'] ) ) {
			return;
		}

		$new_url = get_permalink( $post_after );
		$old_url = preg_replace( '/' . preg_quote( $post_after->post_name, '/' ) . '(\/?)$/', $post_before->post_name . '$1', $new_url, 1 );
		$source  = '/' . trim( (string) wp_parse_url( (string) $old_url, PHP_URL_PATH ), '/' );

		if ( empty( $source ) || '/' === $source || $old_url === $new_url ) {
			return;
		}

		global $wpdb;
		$table  = $wpdb->prefix . 'opinikoe_redirections';
		$exists = $wpdb->get_var(
			$wpdb->prepare( "SELECT id FROM {$table} WHERE source_url = %s LIMIT 1", $source ) // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		);
		if ( ! $exists ) {
			$wpdb->insert(
				$table,
				[
					'source_url'  => $source,
					'target_url'  => esc_url_raw( $new_url, [ 'http', 'https' ] ),
					'status_code' => 301,
					'status'      => 'active',
				],
				[ '%s', '%s', '%d', '%s' ]
			);
		}
	}

	/**
	 * Check for matching redirect rule or log 404 error.
	 */
	public function handle_request() {
		if ( is_admin() ) {
			return;
		}

		$request_uri = isset( $_SERVER['REQUEST_URI'] ) ? sanitize_text_field( wp_unslash( $_SERVER['REQUEST_URI'] ) ) : '/';
		$parsed_path = (string) wp_parse_url( $request_uri, PHP_URL_PATH );
		$path        = '/' . trim( $parsed_path, '/' );

		// Redirect attachment pages to parent post or orphan target URL.
		if ( is_attachment() ) {
			$settings = get_option( 'opinikoe_seo_settings', [] );
			if ( ! isset( $settings['redirect_attachments'] ) || ! empty( $settings['redirect_attachments'] ) ) {
				global $post;
				$target = ( $post && $post->post_parent > 0 )
					? get_permalink( $post->post_parent )
					: ( ! empty( $settings['redirect_orphan_attachments'] ) ? $settings['redirect_orphan_attachments'] : home_url( '/' ) );
				$target = esc_url_raw( $target, [ 'http', 'https' ] );
				if ( ! empty( $target ) ) {
					wp_redirect( $target, 301 ); // phpcs:ignore WordPress.Security.SafeRedirect.wp_redirect_wp_redirect -- Redirecting attachment to configured URL.
					exit;
				}
			}
		}

		if ( $this->enable_redirects ) {
			$rule = $this->find_redirect( $path );
			if ( $rule ) {
				$this->increment_redirect_hit( (int) $rule->id );
				$code = in_array( (int) $rule->status_code, [ 301, 302, 307, 410 ], true ) ? (int) $rule->status_code : 301;
				if ( 410 === $code ) {
					status_header( 410 );
					exit;
				}
				$target = esc_url_raw( $rule->target_url, [ 'http', 'https' ] );
				if ( ! empty( $target ) ) {
					wp_redirect( $target, $code ); // phpcs:ignore WordPress.Security.SafeRedirect.wp_redirect_wp_redirect -- Admin-configured redirect rules may target external domains.
					exit;
				}
			}
		}

		if ( $this->enable_404 && is_404() ) {
			$this->log_404( $request_uri );
		}
	}

	/**
	 * Lookup active redirect rule by normalized source path.
	 *
	 * @param string $path Normalized request path.
	 * @return object|null
	 */
	private function find_redirect( $path ) {
		global $wpdb;
		$table = $wpdb->prefix . 'opinikoe_redirections';

		return $wpdb->get_row(
			$wpdb->prepare(
				"SELECT id, target_url, status_code FROM {$table} WHERE status = 'active' AND ( source_url = %s OR source_url = %s ) LIMIT 1", // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
				$path,
				ltrim( $path, '/' )
			)
		);
	}

	/**
	 * Increment hit counter for a redirect rule.
	 *
	 * @param int $id Rule ID.
	 */
	private function increment_redirect_hit( $id ) {
		global $wpdb;
		$table = $wpdb->prefix . 'opinikoe_redirections';
		$wpdb->query( $wpdb->prepare( "UPDATE {$table} SET hits = hits + 1 WHERE id = %d", $id ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
	}

	/**
	 * Log or increment a 404 URI hit.
	 *
	 * @param string $uri Request URI.
	 */
	private function log_404( $uri ) {
		if ( self::is_bot_scanner_path( $uri ) ) {
			return;
		}
		global $wpdb;
		$table      = $wpdb->prefix . 'opinikoe_404_logs';
		$user_agent = isset( $_SERVER['HTTP_USER_AGENT'] ) ? substr( sanitize_text_field( wp_unslash( $_SERVER['HTTP_USER_AGENT'] ) ), 0, 250 ) : '';
		$referer    = isset( $_SERVER['HTTP_REFERER'] ) ? substr( esc_url_raw( wp_unslash( $_SERVER['HTTP_REFERER'] ) ), 0, 490 ) : '';
		$clean_uri  = substr( $uri, 0, 490 );

		$existing_id = $wpdb->get_var(
			$wpdb->prepare( "SELECT id FROM {$table} WHERE uri = %s LIMIT 1", $clean_uri ) // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		);

		if ( $existing_id ) {
			$wpdb->query(
				$wpdb->prepare(
					"UPDATE {$table} SET hits = hits + 1, last_accessed = %s, user_agent = %s WHERE id = %d", // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
					current_time( 'mysql' ),
					$user_agent,
					(int) $existing_id
				)
			);
		} else {
			// Cap 404 table at 5,000 rows to prevent unbounded growth from bot scans.
			$total_rows = (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$table}" ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
			if ( $total_rows >= 5000 ) {
				$wpdb->query( "DELETE FROM {$table} ORDER BY last_accessed ASC LIMIT 500" ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
			}

			$wpdb->insert(
				$table,
				[
					'uri'           => $clean_uri,
					'user_agent'    => $user_agent,
					'referer'       => $referer,
					'hits'          => 1,
					'last_accessed' => current_time( 'mysql' ),
				],
				[ '%s', '%s', '%s', '%d', '%s' ]
			);
		}
	}
}

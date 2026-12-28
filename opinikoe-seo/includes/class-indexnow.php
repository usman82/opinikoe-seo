<?php
/**
 * IndexNow Instant Indexing module.
 * Auto-generates an IndexNow key, serves /{key}.txt virtually, and pings api.indexnow.org on post publish/update.
 */

defined( 'ABSPATH' ) || exit;

class Opinikoe_SEO_IndexNow {

	/**
	 * Constructor.
	 */
	public function __construct() {
		add_action( 'template_redirect', [ $this, 'maybe_serve_key_file' ], 0 );
		add_action( 'transition_post_status', [ $this, 'on_post_publish' ], 10, 3 );
	}

	/**
	 * Get or generate the 32-char hex IndexNow API key.
	 *
	 * @return string
	 */
	public static function get_key() {
		$key = get_option( 'opinikoe_seo_indexnow_key', '' );
		if ( empty( $key ) || ! preg_match( '/^[a-f0-9]{32}$/', $key ) ) {
			$key = bin2hex( random_bytes( 16 ) );
			update_option( 'opinikoe_seo_indexnow_key', $key );
		}
		return $key;
	}

	/**
	 * Serve /{key}.txt as plain text for IndexNow ownership verification.
	 */
	public function maybe_serve_key_file() {
		if ( is_admin() ) {
			return;
		}
		$key = get_option( 'opinikoe_seo_indexnow_key', '' );
		if ( empty( $key ) ) {
			return;
		}
		$request_uri = isset( $_SERVER['REQUEST_URI'] ) ? sanitize_text_field( wp_unslash( $_SERVER['REQUEST_URI'] ) ) : '';
		$path        = trim( (string) wp_parse_url( $request_uri, PHP_URL_PATH ), '/' );
		if ( $path === $key . '.txt' ) {
			status_header( 200 );
			header( 'Content-Type: text/plain; charset=utf-8' );
			header( 'X-Robots-Tag: noindex' );
			echo esc_html( $key );
			exit;
		}
	}

	/**
	 * Ping IndexNow when a post or page is published or updated.
	 *
	 * @param string  $new_status New post status.
	 * @param string  $old_status Old post status.
	 * @param WP_Post $post       Post object.
	 */
	public function on_post_publish( $new_status, $old_status, $post ) {
		if ( 'publish' !== $new_status || ! ( $post instanceof WP_Post ) ) {
			return;
		}
		if ( ! in_array( $post->post_type, [ 'post', 'page' ], true ) ) {
			return;
		}
		if ( wp_is_post_revision( $post->ID ) || wp_is_post_autosave( $post->ID ) ) {
			return;
		}
		$settings = get_option( 'opinikoe_seo_settings', [] );
		if ( isset( $settings['indexnow_enabled'] ) && empty( $settings['indexnow_enabled'] ) ) {
			return;
		}

		$url = get_permalink( $post );
		if ( $url ) {
			self::ping_urls( [ $url ], false );
		}
	}

	/**
	 * Send URLs to IndexNow API.
	 *
	 * @param array $urls     List of URLs to submit.
	 * @param bool  $blocking Whether to wait for HTTP response (for manual admin test).
	 * @return array|WP_Error
	 */
	public static function ping_urls( $urls, $blocking = true ) {
		$urls = array_values( array_filter( array_map( 'esc_url_raw', (array) $urls ) ) );
		if ( empty( $urls ) ) {
			return new WP_Error( 'empty_urls', __( 'Tidak ada URL untuk dikirim ke IndexNow.', 'opinikoe-seo' ) );
		}

		$key      = self::get_key();
		$home     = home_url( '/' );
		$host     = (string) wp_parse_url( $home, PHP_URL_HOST );
		$payload  = [
			'host'        => $host,
			'key'         => $key,
			'keyLocation' => trailingslashit( $home ) . $key . '.txt',
			'urlList'     => array_slice( $urls, 0, 100 ),
		];

		$res = wp_remote_post(
			'https://api.indexnow.org/indexnow',
			[
				'timeout'  => $blocking ? 10 : 3,
				'blocking' => $blocking,
				'headers'  => [ 'Content-Type' => 'application/json; charset=utf-8' ],
				'body'     => wp_json_encode( $payload ),
			]
		);

		$status_text = is_wp_error( $res )
			? $res->get_error_message()
			: ( $blocking ? 'HTTP ' . wp_remote_retrieve_response_code( $res ) : 'Queued (Async)' );

		update_option(
			'opinikoe_seo_indexnow_last',
			[
				'time'   => current_time( 'mysql' ),
				'url'    => $urls[0],
				'status' => $status_text,
			]
		);

		return $res;
	}
}

<?php
/**
 * Plugin Name:       Opinikoe SEO
 * Plugin URI:        https://www.opinikoe.id/
 * Description:       Plugin SEO ringan hasil clean-room REA dari Rank Math Free, disempurnakan untuk tren Google SEO 2026 (AI Overviews / GEO, E-E-A-T, llms.txt, Zero-Bloat Frontend).
 * Version:           1.2.0
 * Author:            Opinikoe.id
 * Author URI:        https://www.opinikoe.id/
 * Text Domain:       opinikoe-seo
 * Requires at least: 6.0
 * Requires PHP:      7.4
 * License:           MIT
 * License URI:       https://opensource.org/licenses/MIT
 */

defined( 'ABSPATH' ) || exit;

define( 'OPINIKOE_SEO_VERSION', '1.2.0' );
define( 'OPINIKOE_SEO_FILE', __FILE__ );
define( 'OPINIKOE_SEO_DIR', plugin_dir_path( __FILE__ ) );
define( 'OPINIKOE_SEO_URL', plugin_dir_url( __FILE__ ) );

require_once OPINIKOE_SEO_DIR . 'includes/class-installer.php';
require_once OPINIKOE_SEO_DIR . 'includes/class-migrator.php';
require_once OPINIKOE_SEO_DIR . 'includes/class-admin.php';
require_once OPINIKOE_SEO_DIR . 'includes/class-metabox.php';
require_once OPINIKOE_SEO_DIR . 'includes/class-head.php';
require_once OPINIKOE_SEO_DIR . 'includes/class-schema.php';
require_once OPINIKOE_SEO_DIR . 'includes/class-sitemap.php';
require_once OPINIKOE_SEO_DIR . 'includes/class-llms-txt.php';
require_once OPINIKOE_SEO_DIR . 'includes/class-redirections.php';
require_once OPINIKOE_SEO_DIR . 'includes/class-image-seo.php';
require_once OPINIKOE_SEO_DIR . 'includes/class-indexnow.php';
require_once OPINIKOE_SEO_DIR . 'includes/class-ai.php';

register_activation_hook( __FILE__, [ 'Opinikoe_SEO_Installer', 'activate' ] );
register_deactivation_hook( __FILE__, [ 'Opinikoe_SEO_Installer', 'deactivate' ] );

/**
 * Main Opinikoe_SEO class with conditional modular loader.
 */
final class Opinikoe_SEO {

	/**
	 * Singleton instance.
	 *
	 * @var Opinikoe_SEO|null
	 */
	private static $instance = null;

	/**
	 * Active modules cache.
	 *
	 * @var array
	 */
	private $active_modules = [];

	/**
	 * Get singleton instance.
	 *
	 * @return Opinikoe_SEO
	 */
	public static function instance() {
		if ( null === self::$instance ) {
			self::$instance = new self();
		}
		return self::$instance;
	}

	/**
	 * Constructor.
	 */
	private function __construct() {
		$this->active_modules = get_option( 'opinikoe_seo_modules', self::default_modules() );
		add_action( 'plugins_loaded', [ $this, 'init_modules' ] );
	}

	/**
	 * Default enabled modules.
	 *
	 * @return array
	 */
	public static function default_modules() {
		return [
			'head_meta'    => true,
			'schema'       => true,
			'sitemap'      => true,
			'llms_txt'     => true,
			'redirections' => true,
			'404_monitor'  => true,
			'image_seo'    => true,
			'breadcrumbs'  => true,
			'indexnow'     => true,
		];
	}

	/**
	 * Check if a module is active.
	 *
	 * @param string $module Module slug.
	 * @return bool
	 */
	public function is_module_active( $module ) {
		return ! empty( $this->active_modules[ $module ] );
	}

	/**
	 * Conditionally boot active modules (Rank Math-style zero-bloat loading).
	 */
	public function init_modules() {
		if ( is_admin() ) {
			new Opinikoe_SEO_Admin();
			new Opinikoe_SEO_Metabox();
			new Opinikoe_SEO_AI();
		}

		if ( $this->is_module_active( 'head_meta' ) ) {
			new Opinikoe_SEO_Head();
		}

		if ( $this->is_module_active( 'schema' ) ) {
			new Opinikoe_SEO_Schema();
		}

		if ( $this->is_module_active( 'sitemap' ) ) {
			new Opinikoe_SEO_Sitemap();
		}

		if ( $this->is_module_active( 'llms_txt' ) ) {
			new Opinikoe_SEO_LLMS_Txt();
		}

		if ( $this->is_module_active( 'redirections' ) || $this->is_module_active( '404_monitor' ) ) {
			new Opinikoe_SEO_Redirections(
				$this->is_module_active( 'redirections' ),
				$this->is_module_active( '404_monitor' )
			);
		}

		if ( $this->is_module_active( 'image_seo' ) || $this->is_module_active( 'breadcrumbs' ) ) {
			new Opinikoe_SEO_Image_And_Breadcrumbs(
				$this->is_module_active( 'image_seo' ),
				$this->is_module_active( 'breadcrumbs' )
			);
		}

		if ( ! isset( $this->active_modules['indexnow'] ) || $this->is_module_active( 'indexnow' ) ) {
			new Opinikoe_SEO_IndexNow();
		}
	}
}

Opinikoe_SEO::instance();

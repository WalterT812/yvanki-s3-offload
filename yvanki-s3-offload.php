<?php
/**
 * Plugin Name: Yvanki S3 Offload
 * Plugin URI: https://github.com/yvanki/yvanki-s3-offload
 * Description: Automatically offload WordPress media uploads to AWS S3 and serve them from S3 URLs on the frontend.
 * Version: 1.0.0
 * Author: WalterT812
 * Author URI: https://github.com/WalterT812
 * Text Domain: yvanki-s3-offload
 * Domain Path: /languages
 * Requires at least: 6.0
 * Requires PHP: 8.1
 * License: GPL v2 or later
 * License URI: https://www.gnu.org/licenses/gpl-2.0.html
 */

// Exit if accessed directly
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

// Define plugin constants
define( 'YVANKI_S3_VERSION', '1.0.0' );
define( 'YVANKI_S3_PLUGIN_FILE', __FILE__ );
define( 'YVANKI_S3_PLUGIN_DIR', plugin_dir_path( __FILE__ ) );
define( 'YVANKI_S3_PLUGIN_URL', plugin_dir_url( __FILE__ ) );

/**
 * Main plugin class
 */
class Yvanki_S3_Offload_Plugin {

	/**
	 * Single instance of the plugin
	 *
	 * @var Yvanki_S3_Offload_Plugin
	 */
	private static $instance = null;

	/**
	 * Admin instance
	 *
	 * @var Yvanki_S3_Admin
	 */
	private $admin = null;

	/**
	 * Offload instance
	 *
	 * @var Yvanki_S3_Offload
	 */
	private $offload = null;

	/**
	 * Get single instance
	 *
	 * @return Yvanki_S3_Offload_Plugin
	 */
	public static function get_instance() {
		if ( null === self::$instance ) {
			self::$instance = new self();
		}
		return self::$instance;
	}

	/**
	 * Constructor
	 */
	private function __construct() {
		// Load required files
		require_once YVANKI_S3_PLUGIN_DIR . 'includes/class-yso-s3-client.php';
		require_once YVANKI_S3_PLUGIN_DIR . 'includes/class-yso-offload.php';
		require_once YVANKI_S3_PLUGIN_DIR . 'includes/class-yso-admin.php';

		// Initialize components based on context
		if ( is_admin() ) {
			$this->admin = new Yvanki_S3_Admin();
		}

		// Offload class should always be initialized for upload hooks
		$this->offload = new Yvanki_S3_Offload();
	}

	/**
	 * Get admin instance
	 *
	 * @return Yvanki_S3_Admin|null
	 */
	public function get_admin() {
		return $this->admin;
	}

	/**
	 * Get offload instance
	 *
	 * @return Yvanki_S3_Offload|null
	 */
	public function get_offload() {
		return $this->offload;
	}
}

/**
 * Plugin activation hook
 */
function yvanki_s3_activate() {
	// Check PHP version
	if ( version_compare( PHP_VERSION, '8.1', '<' ) ) {
		deactivate_plugins( plugin_basename( __FILE__ ) );
		wp_die(
			esc_html__( 'Yvanki S3 Offload requires PHP 8.1 or higher.', 'yvanki-s3-offload' ),
			esc_html__( 'Plugin Activation Error', 'yvanki-s3-offload' ),
			array( 'back_link' => true )
		);
	}

	// Check WordPress version
	global $wp_version;
	if ( version_compare( $wp_version, '6.0', '<' ) ) {
		deactivate_plugins( plugin_basename( __FILE__ ) );
		wp_die(
			esc_html__( 'Yvanki S3 Offload requires WordPress 6.0 or higher.', 'yvanki-s3-offload' ),
			esc_html__( 'Plugin Activation Error', 'yvanki-s3-offload' ),
			array( 'back_link' => true )
		);
	}
}
register_activation_hook( __FILE__, 'yvanki_s3_activate' );

/**
 * Plugin deactivation hook
 */
function yvanki_s3_deactivate() {
	// Cleanup if needed
}
register_deactivation_hook( __FILE__, 'yvanki_s3_deactivate' );

/**
 * Initialize plugin
 */
function yvanki_s3_init() {
	Yvanki_S3_Offload_Plugin::get_instance();
}
add_action( 'plugins_loaded', 'yvanki_s3_init' );


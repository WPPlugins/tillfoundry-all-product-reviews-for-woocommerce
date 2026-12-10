<?php
/**
 * Plugin Name:       TillFoundry All Product Reviews for WooCommerce
 * Plugin URI:        https://tillfoundry.com/product/all-product-reviews/
 * Description:       Show every WooCommerce product review in one place: six selectable review page designs with rating summary, filters, customer photos and load-more pagination, as a shortcode or as blocks, plus a filterable "All Reviews" admin screen with bulk moderation and CSV export.
 * Version:           1.26.9
 * Requires at least: 5.8
 * Requires PHP:      7.4
 * Author:            TillFoundry
 * Author URI:        https://tillfoundry.com
 * License:           GPL-2.0-or-later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       tillfoundry-all-product-reviews-for-woocommerce
 * Requires Plugins:  woocommerce
 * WC requires at least: 5.0
 * WC tested up to:   11.2
 *
 * @package All_Product_Reviews
 */

defined( 'ABSPATH' ) || exit;

define( 'TILLAPR_VERSION', '1.26.9' );
define( 'TILLAPR_FILE', __FILE__ );
define( 'TILLAPR_PATH', plugin_dir_path( __FILE__ ) );
define( 'TILLAPR_URL', plugin_dir_url( __FILE__ ) );
define( 'TILLAPR_BASENAME', plugin_basename( __FILE__ ) );

require_once TILLAPR_PATH . 'includes/tillapr-functions.php';
require_once TILLAPR_PATH . 'includes/tillapr-review-images.php';
require_once TILLAPR_PATH . 'includes/class-tillapr-feature-gate.php';
require_once TILLAPR_PATH . 'includes/class-tillapr-settings.php';
require_once TILLAPR_PATH . 'includes/class-tillapr-reviews.php';
require_once TILLAPR_PATH . 'includes/class-tillapr-template.php';
require_once TILLAPR_PATH . 'includes/class-tillapr-shortcode.php';
require_once TILLAPR_PATH . 'includes/class-tillapr-ajax.php';
require_once TILLAPR_PATH . 'includes/class-tillapr-photo-submission.php';
require_once TILLAPR_PATH . 'includes/class-tillapr-blocks.php';
require_once TILLAPR_PATH . 'includes/class-tillapr-admin.php';
require_once TILLAPR_PATH . 'includes/class-tillapr-plugin.php';

TILLAPR_Plugin::instance();

register_activation_hook( __FILE__, array( 'TILLAPR_Plugin', 'activate' ) );
register_deactivation_hook( __FILE__, array( 'TILLAPR_Plugin', 'deactivate' ) );

/**
 * Declare compatibility with WooCommerce High-Performance Order Storage (HPOS).
 *
 * The plugin only reads product reviews (comments), but declaring compatibility
 * keeps WooCommerce from flagging the plugin as untested.
 */
add_action(
	'before_woocommerce_init',
	static function () {
		if ( class_exists( '\Automattic\WooCommerce\Utilities\FeaturesUtil' ) ) {
			\Automattic\WooCommerce\Utilities\FeaturesUtil::declare_compatibility( 'custom_order_tables', __FILE__, true );
		}
	}
);

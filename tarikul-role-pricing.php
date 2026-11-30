<?php
/**
 * Plugin Name:       Role Pricing & Checkout Fields
 * Description:       Percentage price rules per user role plus conditional checkout fields saved to order meta and shown in admin and emails.
 * Version:           0.1.0
 * Requires Plugins:  woocommerce
 * Author:            Tarikul Islam
 * License:           GPL-2.0-or-later
 * Text Domain:       tarikul-role-pricing
 *
 * Works with the CLASSIC (shortcode) checkout.
 */

defined( 'ABSPATH' ) || exit;

final class TK_Role_Pricing {

	const OPT = 'tkrp_rules'; // array( role_slug => percent_discount 0-90 )

	public static function init() {
		add_action( 'before_woocommerce_init', function () {
			// Declare HPOS compatibility (we only use CRUD methods on the order object).
			if ( class_exists( \Automattic\WooCommerce\Utilities\FeaturesUtil::class ) ) {
				\Automattic\WooCommerce\Utilities\FeaturesUtil::declare_compatibility( 'custom_order_tables', __FILE__, true );
			}
		} );

		// Admin settings. options.php needs manage_options by default; allow shop managers too.
		add_filter( 'option_page_capability_tkrp_group', function () {
			return 'manage_woocommerce';
		} );
		add_action( 'admin_menu', array( __CLASS__, 'menu' ) );
		add_action( 'admin_init', array( __CLASS__, 'register' ) );

		// Pricing.
		add_filter( 'woocommerce_product_get_price', array( __CLASS__, 'adjust_price' ), 20, 2 );
		add_filter( 'woocommerce_product_variation_get_price', array( __CLASS__, 'adjust_price' ), 20, 2 );
		add_filter( 'woocommerce_get_variation_prices_hash', array( __CLASS__, 'variation_hash' ), 20 );

		// Checkout fields.
		add_filter( 'woocommerce_checkout_fields', array( __CLASS__, 'checkout_fields' ) );
		add_action( 'woocommerce_checkout_process', array( __CLASS__, 'validate' ) );
		add_action( 'woocommerce_checkout_create_order', array( __CLASS__, 'save_to_order' ), 10, 2 );
		add_action( 'woocommerce_admin_order_data_after_billing_address', array( __CLASS__, 'show_in_admin' ) );
		add_action( 'woocommerce_email_after_order_table', array( __CLASS__, 'show_in_email' ), 10, 4 );
		add_action( 'wp_footer', array( __CLASS__, 'toggle_js' ) );
	}

	/* ------------------------------------------------------------ Settings */

	public static function menu() {
		add_submenu_page( 'woocommerce', __( 'Role Pricing', 'tarikul-role-pricing' ), __( 'Role Pricing', 'tarikul-role-pricing' ), 'manage_woocommerce', 'tarikul-role-pricing', array( __CLASS__, 'page' ) );
	}

	public static function register() {
		register_setting( 'tkrp_group', self::OPT, array( 'type' => 'array', 'sanitize_callback' => array( __CLASS__, 'sanitize_rules' ) ) );
	}

	public static function sanitize_rules( $input ) {
		$valid = array_keys( wp_roles()->get_names() );
		$out   = array();
		foreach ( (array) $input as $role => $pct ) {
			$role = sanitize_key( $role );
			if ( in_array( $role, $valid, true ) && '' !== $pct ) {
				$out[ $role ] = max( 0, min( 90, (float) $pct ) ); // cap at 90%
			}
		}
		return $out;
	}

	public static function page() {
		if ( ! current_user_can( 'manage_woocommerce' ) ) {
			wp_die( esc_html__( 'Permission denied.', 'tarikul-role-pricing' ) );
		}
		$rules = (array) get_option( self::OPT, array() );
		echo '<div class="wrap"><h1>' . esc_html__( 'Role-based pricing', 'tarikul-role-pricing' ) . '</h1>';
		echo '<p>' . esc_html__( 'Percentage discount applied to product prices for each role. Leave blank for none.', 'tarikul-role-pricing' ) . '</p>';
		echo '<form method="post" action="options.php">';
		settings_fields( 'tkrp_group' );
		echo '<table class="form-table" role="presentation">';
		foreach ( wp_roles()->get_names() as $slug => $name ) {
			printf(
				'<tr><th><label for="tkrp_%1$s">%2$s</label></th><td><input type="number" step="0.1" min="0" max="90" id="tkrp_%1$s" name="%3$s[%1$s]" value="%4$s"> %%</td></tr>',
				esc_attr( $slug ),
				esc_html( translate_user_role( $name ) ),
				esc_attr( self::OPT ),
				esc_attr( isset( $rules[ $slug ] ) ? $rules[ $slug ] : '' )
			);
		}
		echo '</table>';
		submit_button();
		echo '</form></div>';
	}

	/* ------------------------------------------------------------ Pricing */

	/** Best (highest) discount among the current user's roles. */
	private static function current_discount() {
		if ( ! is_user_logged_in() ) {
			return 0.0;
		}
		$rules = (array) get_option( self::OPT, array() );
		$best  = 0.0;
		foreach ( (array) wp_get_current_user()->roles as $role ) {
			if ( isset( $rules[ $role ] ) ) {
				$best = max( $best, (float) $rules[ $role ] );
			}
		}
		return $best;
	}

	public static function adjust_price( $price, $product ) {
		if ( is_admin() && ! wp_doing_ajax() ) {
			return $price; // Keep normal prices on admin screens (e.g. when editing orders).
		}
		$pct = self::current_discount();
		if ( $pct <= 0 || '' === $price ) {
			return $price;
		}
		return (string) round( (float) $price * ( 1 - $pct / 100 ), wc_get_price_decimals() );
	}

	/** Make WooCommerce's variation price cache role-aware. */
	public static function variation_hash( $hash ) {
		$hash[] = 'tkrp_' . self::current_discount();
		return $hash;
	}

	/* ------------------------------------------------------------ Checkout fields */

	public static function checkout_fields( $fields ) {
		$fields['billing']['tkrp_is_company'] = array(
			'type' => 'checkbox', 'label' => __( 'I am buying for a company', 'tarikul-role-pricing' ),
			'required' => false, 'priority' => 120, 'class' => array( 'form-row-wide' ),
		);
		$fields['billing']['tkrp_vat'] = array(
			'type' => 'text', 'label' => __( 'Company VAT / Tax ID', 'tarikul-role-pricing' ),
			'required' => false, 'priority' => 121, 'class' => array( 'form-row-wide', 'tkrp-conditional' ),
		);
		$fields['order']['tkrp_delivery_window'] = array(
			'type' => 'select', 'label' => __( 'Preferred delivery window', 'tarikul-role-pricing' ), 'required' => false,
			'options' => array( '' => __( 'No preference', 'tarikul-role-pricing' ), 'morning' => __( 'Morning', 'tarikul-role-pricing' ), 'afternoon' => __( 'Afternoon', 'tarikul-role-pricing' ) ),
		);
		return $fields;
	}

	/** Server-side conditional rule: VAT is required only when "company" is ticked. */
	public static function validate() {
		// WooCommerce verifies its own checkout nonce before this hook runs.
		// phpcs:disable WordPress.Security.NonceVerification.Missing
		$is_company = ! empty( $_POST['tkrp_is_company'] );
		$vat        = isset( $_POST['tkrp_vat'] ) ? sanitize_text_field( wp_unslash( $_POST['tkrp_vat'] ) ) : '';
		// phpcs:enable
		if ( $is_company && '' === $vat ) {
			wc_add_notice( __( 'Please enter your company VAT / Tax ID.', 'tarikul-role-pricing' ), 'error' );
		} elseif ( $is_company && ! preg_match( '/^[A-Za-z0-9\- ]{5,20}$/', $vat ) ) {
			wc_add_notice( __( 'The VAT / Tax ID format looks invalid.', 'tarikul-role-pricing' ), 'error' );
		}
	}

	public static function save_to_order( $order, $data ) {
		// phpcs:disable WordPress.Security.NonceVerification.Missing
		$is_company = ! empty( $_POST['tkrp_is_company'] );
		$order->update_meta_data( '_tkrp_is_company', $is_company ? 'yes' : 'no' );
		if ( $is_company && isset( $_POST['tkrp_vat'] ) ) {
			$order->update_meta_data( '_tkrp_vat', sanitize_text_field( wp_unslash( $_POST['tkrp_vat'] ) ) );
		}
		$win     = isset( $_POST['tkrp_delivery_window'] ) ? sanitize_key( wp_unslash( $_POST['tkrp_delivery_window'] ) ) : '';
		// phpcs:enable
		if ( in_array( $win, array( 'morning', 'afternoon' ), true ) ) {
			$order->update_meta_data( '_tkrp_delivery_window', $win );
		}
	}

	private static function render_lines( $order ) {
		$lines = array();
		if ( 'yes' === $order->get_meta( '_tkrp_is_company' ) ) {
			$lines[ __( 'Company VAT / Tax ID', 'tarikul-role-pricing' ) ] = $order->get_meta( '_tkrp_vat' );
		}
		if ( $order->get_meta( '_tkrp_delivery_window' ) ) {
			$lines[ __( 'Delivery window', 'tarikul-role-pricing' ) ] = ucfirst( $order->get_meta( '_tkrp_delivery_window' ) );
		}
		return $lines;
	}

	public static function show_in_admin( $order ) {
		foreach ( self::render_lines( $order ) as $label => $value ) {
			echo '<p><strong>' . esc_html( $label ) . ':</strong> ' . esc_html( $value ) . '</p>';
		}
	}

	public static function show_in_email( $order, $sent_to_admin, $plain_text, $email ) {
		$lines = self::render_lines( $order );
		if ( ! $lines ) {
			return;
		}
		foreach ( $lines as $label => $value ) {
			echo $plain_text ? esc_html( "$label: $value" ) . "\n" : '<p><strong>' . esc_html( $label ) . ':</strong> ' . esc_html( $value ) . '</p>';
		}
	}

	/** UX only: hide the VAT row until the checkbox is ticked. Real validation is server-side above. */
	public static function toggle_js() {
		if ( ! function_exists( 'is_checkout' ) || ! is_checkout() ) {
			return;
		}
		?>
		<script>
		jQuery(function($){
			function t(){ $('.tkrp-conditional').toggle( $('#tkrp_is_company').is(':checked') ); }
			$(document.body).on('change','#tkrp_is_company',t).on('updated_checkout',t); t();
		});
		</script>
		<?php
	}
}

add_action( 'plugins_loaded', function () {
	if ( class_exists( 'WooCommerce' ) ) {
		TK_Role_Pricing::init();
	}
} );

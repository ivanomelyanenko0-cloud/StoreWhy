<?php
/**
 * Human-readable text for journal events.
 *
 * Lives in the plugin rather than in the shared journal library because
 * translations need this plugin's own text domain.
 *
 * @package StoreWhy
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * @param array $row Journal row from cljournal_query().
 * @return string Plain text, not escaped.
 */
function stwy_describe_event( array $row ) {
	$data  = isset( $row['data'] ) && is_array( $row['data'] ) ? $row['data'] : array();
	$get   = static function ( $key ) use ( $data ) {
		return isset( $data[ $key ] ) && is_scalar( $data[ $key ] ) ? (string) $data[ $key ] : '';
	};
	$title = $get( 'title' );
	// These objects are not posts, so a post title looked up by their ID would be someone else's.
	$not_posts = array( 'user', 'menu', 'shipping_zone', 'shipping_method', 'tax_rate', 'gateway', 'site' );
	if ( '' === $title && ! empty( $row['object_id'] ) && ! in_array( $row['object_type'], $not_posts, true ) ) {
		$title = get_the_title( (int) $row['object_id'] );
	}
	if ( '' === $title && ! empty( $row['object_id'] ) ) {
		$title = '#' . (int) $row['object_id'];
	}
	$user  = '#' . ( isset( $row['object_id'] ) ? (int) $row['object_id'] : 0 );
	$onoff = 'on' === $get( 'after' );

	switch ( $row['source'] . '/' . $row['event'] ) {
		case 'wordpress/plugin_activated':
			/* translators: %s: plugin file. */
			return sprintf( __( 'Plugin activated: %s', 'storewhy' ), $get( 'plugin' ) );
		case 'wordpress/plugin_deactivated':
			/* translators: %s: plugin file. */
			return sprintf( __( 'Plugin deactivated: %s', 'storewhy' ), $get( 'plugin' ) );
		case 'wordpress/plugin_updated':
			/* translators: %s: plugin file. */
			return sprintf( __( 'Plugin updated: %s', 'storewhy' ), $get( 'item' ) );
		case 'wordpress/theme_updated':
			/* translators: %s: theme slug. */
			return sprintf( __( 'Theme updated: %s', 'storewhy' ), $get( 'item' ) );
		case 'wordpress/theme_switched':
			/* translators: 1: old theme, 2: new theme. */
			return sprintf( __( 'Theme switched from "%1$s" to "%2$s"', 'storewhy' ), $get( 'before' ), $get( 'after' ) );
		case 'wordpress/core_updated':
			/* translators: %s: WordPress version. */
			return sprintf( __( 'WordPress updated to %s', 'storewhy' ), $get( 'after' ) );
		case 'wordpress/page_published':
			/* translators: %s: page title. */
			return sprintf( __( 'Page published: "%s"', 'storewhy' ), $title );
		case 'wordpress/page_unpublished':
			/* translators: %s: page title. */
			return sprintf( __( 'Page taken offline: "%s"', 'storewhy' ), $title );
		case 'wordpress/permalinks_changed':
			/* translators: 1: old permalink structure, 2: new permalink structure. */
			return sprintf( __( 'Permalink structure changed: %1$s → %2$s', 'storewhy' ), stwy_or_dash( $get( 'before' ) ), stwy_or_dash( $get( 'after' ) ) );
		case 'wordpress/site_url_changed':
			/* translators: 1: old address, 2: new address. */
			return 'home' === $get( 'field' ) ? sprintf( __( 'Site address changed: %1$s → %2$s', 'storewhy' ), $get( 'before' ), $get( 'after' ) ) : sprintf( __( 'WordPress address changed: %1$s → %2$s', 'storewhy' ), $get( 'before' ), $get( 'after' ) );
		case 'wordpress/registration_changed':
			return $onoff ? __( 'Anyone can now register an account', 'storewhy' ) : __( 'Account registration closed', 'storewhy' );
		case 'wordpress/default_role_changed':
			/* translators: 1: old role, 2: new role. */
			return sprintf( __( 'Default role for new users changed: %1$s → %2$s', 'storewhy' ), stwy_or_dash( $get( 'before' ) ), stwy_or_dash( $get( 'after' ) ) );
		case 'wordpress/admin_added':
			/* translators: %s: user ID like #12. */
			return sprintf( __( 'New administrator: user %s', 'storewhy' ), $user );
		case 'wordpress/user_role_changed':
			/* translators: 1: user ID like #12, 2: old roles, 3: new role. */
			return sprintf( __( 'Role of user %1$s changed: %2$s → %3$s', 'storewhy' ), $user, stwy_or_dash( $get( 'before' ) ), stwy_or_dash( $get( 'after' ) ) );
		case 'wordpress/menu_created':
			/* translators: %s: menu name. */
			return sprintf( __( 'Menu created: "%s"', 'storewhy' ), $title );
		case 'wordpress/menu_changed':
			/* translators: %s: menu name. */
			return sprintf( __( 'Menu changed: "%s"', 'storewhy' ), $title );
		case 'wordpress/menu_deleted':
			/* translators: %s: menu name. */
			return sprintf( __( 'Menu deleted: "%s"', 'storewhy' ), $title );
		case 'wordpress/navigation_changed':
			/* translators: %s: navigation menu name. */
			return sprintf( __( 'Navigation changed: "%s"', 'storewhy' ), $title );
		case 'wordpress/template_part_changed':
			/* translators: %s: template part name, e.g. Header. */
			return sprintf( __( 'Template part changed: "%s"', 'storewhy' ), $title );
		case 'wordpress/template_changed':
			/* translators: %s: template name. */
			return sprintf( __( 'Template changed: "%s"', 'storewhy' ), $title );
		case 'wordpress/template_reset':
			/* translators: %s: template or template part name. */
			return sprintf( __( 'Template returned to the theme\'s version: "%s"', 'storewhy' ), $title );

		case 'woocommerce/product_published':
			/* translators: %s: product name. */
			return sprintf( __( 'Product published: "%s"', 'storewhy' ), $title );
		case 'woocommerce/product_unpublished':
			/* translators: %s: product name. */
			return sprintf( __( 'Product taken offline: "%s"', 'storewhy' ), $title );
		case 'woocommerce/price_changed':
			/* translators: 1: product name, 2: old price, 3: new price. */
			return sprintf( __( 'Price of "%1$s" changed: %2$s → %3$s', 'storewhy' ), $title, stwy_or_dash( $get( 'before' ) ), stwy_or_dash( $get( 'after' ) ) );
		case 'woocommerce/sale_price_changed':
			/* translators: 1: product name, 2: old sale price, 3: new sale price. */
			return sprintf( __( 'Sale price of "%1$s" changed: %2$s → %3$s', 'storewhy' ), $title, stwy_or_dash( $get( 'before' ) ), stwy_or_dash( $get( 'after' ) ) );
		case 'woocommerce/stock_status_changed':
			/* translators: 1: product name, 2: old status, 3: new status. */
			return sprintf( __( 'Stock status of "%1$s": %2$s → %3$s', 'storewhy' ), $title, stwy_or_dash( $get( 'before' ) ), stwy_or_dash( $get( 'after' ) ) );

		case 'woocommerce/coupon_published':
			/* translators: %s: coupon code. */
			return sprintf( __( 'Coupon published: "%s"', 'storewhy' ), $title );
		case 'woocommerce/coupon_unpublished':
			/* translators: %s: coupon code. */
			return sprintf( __( 'Coupon taken offline: "%s"', 'storewhy' ), $title );
		case 'woocommerce/coupon_expired':
			/* translators: %s: coupon code. */
			return sprintf( __( 'Coupon expired: "%s"', 'storewhy' ), $title );
		case 'woocommerce/shipping_zone_changed':
			/* translators: %s: shipping zone name. */
			return sprintf( __( 'Shipping zone saved: "%s"', 'storewhy' ), $title );
		case 'woocommerce/shipping_zone_deleted':
			/* translators: %s: shipping zone ID like #3. */
			return sprintf( __( 'Shipping zone %s deleted', 'storewhy' ), $title );
		case 'woocommerce/shipping_method_added':
			/* translators: 1: shipping method, 2: shipping zone name. */
			return sprintf( __( 'Shipping method %1$s added to "%2$s"', 'storewhy' ), $get( 'method' ), $get( 'zone' ) );
		case 'woocommerce/shipping_method_removed':
			/* translators: 1: shipping method, 2: shipping zone name. */
			return sprintf( __( 'Shipping method %1$s removed from "%2$s"', 'storewhy' ), $get( 'method' ), $get( 'zone' ) );
		case 'woocommerce/shipping_method_enabled':
			/* translators: 1: shipping method, 2: shipping zone name. */
			return sprintf( __( 'Shipping method %1$s switched on in "%2$s"', 'storewhy' ), $get( 'method' ), $get( 'zone' ) );
		case 'woocommerce/shipping_method_disabled':
			/* translators: 1: shipping method, 2: shipping zone name. */
			return sprintf( __( 'Shipping method %1$s switched off in "%2$s"', 'storewhy' ), $get( 'method' ), $get( 'zone' ) );
		case 'woocommerce/shipping_method_changed':
			/* translators: 1: shipping method, 2: shipping zone name, 3: list of setting names. */
			return sprintf( __( 'Shipping method %1$s in "%2$s" changed (%3$s)', 'storewhy' ), $get( 'method' ), $get( 'zone' ), isset( $data['fields'] ) && is_array( $data['fields'] ) ? implode( ', ', array_map( 'strval', $data['fields'] ) ) : '' );
		case 'woocommerce/gateway_enabled':
			/* translators: %s: payment method name. */
			return sprintf( __( 'Payment method switched on: %s', 'storewhy' ), $title );
		case 'woocommerce/gateway_disabled':
			/* translators: %s: payment method name. */
			return sprintf( __( 'Payment method switched off: %s', 'storewhy' ), $title );
		case 'woocommerce/taxes_changed':
			return $onoff ? __( 'Taxes switched on', 'storewhy' ) : __( 'Taxes switched off', 'storewhy' );
		case 'woocommerce/prices_include_tax_changed':
			return $onoff ? __( 'Prices are now entered including tax', 'storewhy' ) : __( 'Prices are now entered excluding tax', 'storewhy' );
		case 'woocommerce/tax_rate_added':
		case 'woocommerce/tax_rate_changed':
		case 'woocommerce/tax_rate_deleted':
			$rate = trim( implode( ' ', array_filter( array( $get( 'country' ), $get( 'state' ), '' !== $get( 'rate' ) ? $get( 'rate' ) . '%' : '', '' !== $get( 'name' ) ? '"' . $get( 'name' ) . '"' : '' ) ) ) );
			$rate = '' === $rate ? $title : $rate;
			if ( 'tax_rate_added' === $row['event'] ) {
				/* translators: %s: tax rate, e.g. DE 19% "VAT". */
				return sprintf( __( 'Tax rate added: %s', 'storewhy' ), $rate );
			}
			if ( 'tax_rate_deleted' === $row['event'] ) {
				/* translators: %s: tax rate ID like #4. */
				return sprintf( __( 'Tax rate deleted: %s', 'storewhy' ), $rate );
			}
			/* translators: %s: tax rate, e.g. DE 19% "VAT". */
			return sprintf( __( 'Tax rate changed: %s', 'storewhy' ), $rate );

		case 'heralda/bar_published':
			/* translators: %s: bar title. */
			return sprintf( __( 'Heralda bar turned on: "%s"', 'storewhy' ), $title );
		case 'heralda/bar_unpublished':
			/* translators: %s: bar title. */
			return sprintf( __( 'Heralda bar turned off: "%s"', 'storewhy' ), $title );
		case 'heralda/bar_schedule_changed':
			/* translators: %s: bar title. */
			return sprintf( __( 'Heralda bar schedule changed: "%s"', 'storewhy' ), $title );
		case 'heralda/bar_targeting_changed':
			/* translators: %s: bar title. */
			return sprintf( __( 'Heralda bar pages changed: "%s"', 'storewhy' ), $title );
		case 'heralda/bar_cta_changed':
			/* translators: %s: bar title. */
			return sprintf( __( 'Heralda bar button changed: "%s"', 'storewhy' ), $title );

		case 'proofblocks/block_added':
			/* translators: 1: block name, 2: page title. */
			return sprintf( __( 'ProofBlocks %1$s added on "%2$s"', 'storewhy' ), stwy_block_label( $get( 'block' ) ), $title );
		case 'proofblocks/block_removed':
			/* translators: 1: block name, 2: page title. */
			return sprintf( __( 'ProofBlocks %1$s removed from "%2$s"', 'storewhy' ), stwy_block_label( $get( 'block' ) ), $title );

		case 'filigrane/settings_changed':
			$fields = isset( $data['fields'] ) && is_array( $data['fields'] ) ? array_diff( array_map( 'strval', $data['fields'] ), array( 'enabled' ) ) : array();
			$fields = implode( ', ', $fields );
			if ( 'on' === $get( 'enabled' ) ) {
				/* translators: %s: list of other setting names. */
				return '' === $fields ? __( 'Watermarks switched on', 'storewhy' ) : sprintf( __( 'Watermarks switched on (also changed: %s)', 'storewhy' ), $fields );
			}
			if ( 'off' === $get( 'enabled' ) ) {
				/* translators: %s: list of other setting names. */
				return '' === $fields ? __( 'Watermarks switched off', 'storewhy' ) : sprintf( __( 'Watermarks switched off (also changed: %s)', 'storewhy' ), $fields );
			}
			/* translators: %s: list of setting names. */
			return sprintf( __( 'Watermark settings changed (%s)', 'storewhy' ), $fields );

		case 'note/added':
			if ( ! empty( $row['object_id'] ) ) {
				/* translators: 1: product, page or bar the note is about, 2: note text. */
				return sprintf( __( 'Note on "%1$s": %2$s', 'storewhy' ), $title, $get( 'text' ) );
			}
			/* translators: %s: note text written by a store manager. */
			return sprintf( __( 'Note: %s', 'storewhy' ), $get( 'text' ) );

		case 'tillkeeper/agent_write':
			/* translators: 1: ability name, 2: object. */
			return sprintf( __( 'AI agent change via %1$s on %2$s', 'storewhy' ), $get( 'ability' ), $title );

		case 'tillkeeper/agent_requested':
			/* translators: 1: ability name, 2: object. */
			return sprintf( __( 'AI agent asked to run %1$s on %2$s (waiting for approval)', 'storewhy' ), $get( 'ability' ), $title );

		case 'tillkeeper/agent_rejected':
			/* translators: 1: ability name, 2: object. */
			return sprintf( __( 'AI agent request rejected: %1$s on %2$s', 'storewhy' ), $get( 'ability' ), $title );

		case 'tillkeeper/agent_approval_failed':
			/* translators: 1: ability name, 2: object. */
			return sprintf( __( 'Approved AI agent request failed to run: %1$s on %2$s', 'storewhy' ), $get( 'ability' ), $title );
	}

	/* translators: 1: source, 2: event name. */
	return sprintf( __( '%1$s: %2$s', 'storewhy' ), $row['source'], str_replace( '_', ' ', $row['event'] ) );
}

/**
 * @param string $value Value.
 * @return string Value or an em dash for empty.
 */
function stwy_or_dash( $value ) {
	return '' === $value ? '—' : $value;
}

/**
 * @param string $block Block name like 'proofblocks/banner'.
 * @return string Short label.
 */
function stwy_block_label( $block ) {
	$labels = array(
		'proofblocks/banner'        => __( 'Banner', 'storewhy' ),
		'proofblocks/counter'       => __( 'Counter', 'storewhy' ),
		'proofblocks/pricing-table' => __( 'Pricing Table', 'storewhy' ),
	);
	return isset( $labels[ $block ] ) ? $labels[ $block ] : $block;
}

<?php
/**
 * Observers: record changes that are visible through core WordPress hooks,
 * so the journal works without any edits to the plugins it watches.
 * Anything a plugin cannot expose this way it reports itself through the
 * 'cognitolab_journal_event' hook.
 *
 * @package CognitoLabJournal
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/*
 * WordPress.
 */

/**
 * @param string $plugin Plugin basename.
 */
function cljournal_on_plugin_activated( $plugin ) {
	cljournal_record( 'wordpress', 'plugin_activated', array( 'data' => array( 'plugin' => (string) $plugin ) ) );
}
add_action( 'activated_plugin', 'cljournal_on_plugin_activated' );

/**
 * @param string $plugin Plugin basename.
 */
function cljournal_on_plugin_deactivated( $plugin ) {
	cljournal_record( 'wordpress', 'plugin_deactivated', array( 'data' => array( 'plugin' => (string) $plugin ) ) );
}
add_action( 'deactivated_plugin', 'cljournal_on_plugin_deactivated' );

/**
 * @param string   $new_name  New theme name.
 * @param WP_Theme $new_theme New theme.
 * @param WP_Theme $old_theme Previous theme.
 */
function cljournal_on_switch_theme( $new_name, $new_theme = null, $old_theme = null ) {
	cljournal_record(
		'wordpress',
		'theme_switched',
		array(
			'data' => array(
				'before' => $old_theme instanceof WP_Theme ? $old_theme->get( 'Name' ) : '',
				'after'  => (string) $new_name,
			),
		)
	);
}
add_action( 'switch_theme', 'cljournal_on_switch_theme', 10, 3 );

/**
 * @param WP_Upgrader $upgrader Upgrader instance.
 * @param array       $options  Update details.
 */
function cljournal_on_upgrade( $upgrader, $options ) {
	if ( empty( $options['action'] ) || 'update' !== $options['action'] || empty( $options['type'] ) ) {
		return;
	}

	if ( 'core' === $options['type'] ) {
		cljournal_record( 'wordpress', 'core_updated', array( 'data' => array( 'after' => get_bloginfo( 'version' ) ) ) );
		return;
	}

	$items = array();
	if ( 'plugin' === $options['type'] && ! empty( $options['plugins'] ) ) {
		$items = (array) $options['plugins'];
	} elseif ( 'theme' === $options['type'] && ! empty( $options['themes'] ) ) {
		$items = (array) $options['themes'];
	}

	foreach ( $items as $item ) {
		cljournal_record(
			'wordpress',
			'plugin' === $options['type'] ? 'plugin_updated' : 'theme_updated',
			array( 'data' => array( 'item' => (string) $item ) )
		);
	}
}
add_action( 'upgrader_process_complete', 'cljournal_on_upgrade', 10, 2 );

/**
 * Site settings that change how the whole site is reached or who can join.
 *
 * @param mixed  $old_value Previous value.
 * @param mixed  $value     New value.
 * @param string $option    Option name.
 */
function cljournal_on_site_setting( $old_value, $value, $option ) {
	if ( ( null !== $old_value && ! is_scalar( $old_value ) ) || ! is_scalar( $value ) || (string) $old_value === (string) $value ) {
		return;
	}

	switch ( $option ) {
		case 'permalink_structure':
			cljournal_record( 'wordpress', 'permalinks_changed', array( 'data' => array( 'before' => (string) $old_value, 'after' => (string) $value ) ) );
			break;
		case 'siteurl':
		case 'home':
			cljournal_record( 'wordpress', 'site_url_changed', array( 'data' => array( 'field' => $option, 'before' => (string) $old_value, 'after' => (string) $value ) ) );
			break;
		case 'users_can_register':
			if ( (bool) $old_value !== (bool) $value ) {
				cljournal_record( 'wordpress', 'registration_changed', array( 'data' => array( 'before' => $old_value ? 'on' : 'off', 'after' => $value ? 'on' : 'off' ) ) );
			}
			break;
		case 'default_role':
			cljournal_record( 'wordpress', 'default_role_changed', array( 'data' => array( 'before' => (string) $old_value, 'after' => (string) $value ) ) );
			break;
	}
}
foreach ( array( 'permalink_structure', 'siteurl', 'home', 'users_can_register', 'default_role' ) as $cljournal_option ) {
	add_action( 'update_option_' . $cljournal_option, 'cljournal_on_site_setting', 10, 3 );
}
unset( $cljournal_option );

/**
 * Role changes. Only the user ID is kept: no names or e-mail addresses.
 * A new administrator is its own event; a new customer or subscriber
 * signing up is not a change to the site.
 *
 * @param int      $user_id   User ID.
 * @param string   $role      New role.
 * @param string[] $old_roles Roles before.
 */
function cljournal_on_set_user_role( $user_id, $role, $old_roles = array() ) {
	$old_roles = array_values( array_filter( (array) $old_roles, 'is_string' ) );
	$before    = implode( ', ', $old_roles );

	if ( 'administrator' === $role && ! in_array( 'administrator', $old_roles, true ) ) {
		cljournal_record( 'wordpress', 'admin_added', array( 'object_type' => 'user', 'object_id' => $user_id, 'data' => array( 'before' => $before ) ) );
		return;
	}
	if ( $old_roles && array( (string) $role ) !== $old_roles ) {
		cljournal_record( 'wordpress', 'user_role_changed', array( 'object_type' => 'user', 'object_id' => $user_id, 'data' => array( 'before' => $before, 'after' => (string) $role ) ) );
	}
}
add_action( 'set_user_role', 'cljournal_on_set_user_role', 10, 3 );

/**
 * Administrator added as an extra role (multi-role setups).
 *
 * @param int    $user_id User ID.
 * @param string $role    Role added.
 */
function cljournal_on_add_user_role( $user_id, $role ) {
	if ( 'administrator' === $role ) {
		cljournal_record( 'wordpress', 'admin_added', array( 'object_type' => 'user', 'object_id' => $user_id ) );
	}
}
add_action( 'add_user_role', 'cljournal_on_add_user_role', 10, 2 );

/*
 * Menus, navigation and template parts.
 */

/**
 * Menus created in this request, so their first items are not also
 * reported as a change.
 *
 * @param int $menu_id Menu ID to add, or 0 to only read.
 * @return true[]
 */
function cljournal_new_menus( $menu_id = 0 ) {
	static $ids = array();
	if ( $menu_id ) {
		$ids[ (int) $menu_id ] = true;
	}
	return $ids;
}

/**
 * @param int $menu_id Menu term ID.
 * @return string Menu name.
 */
function cljournal_menu_name( $menu_id ) {
	$menu = wp_get_nav_menu_object( $menu_id );
	return $menu ? (string) $menu->name : '';
}

/**
 * @param int $menu_id Menu term ID.
 */
function cljournal_on_menu_created( $menu_id ) {
	cljournal_new_menus( $menu_id );
	cljournal_record( 'wordpress', 'menu_created', array( 'object_type' => 'menu', 'object_id' => $menu_id, 'data' => array( 'title' => cljournal_menu_name( $menu_id ) ) ) );
}
add_action( 'wp_create_nav_menu', 'cljournal_on_menu_created' );

/**
 * A menu renamed, or its items added, moved or removed.
 *
 * @param int $menu_id Menu term ID.
 */
function cljournal_on_menu_changed( $menu_id ) {
	$menu_id = (int) $menu_id;
	if ( $menu_id <= 0 || isset( cljournal_new_menus()[ $menu_id ] ) ) {
		return;
	}
	cljournal_record( 'wordpress', 'menu_changed', array( 'object_type' => 'menu', 'object_id' => $menu_id, 'data' => array( 'title' => cljournal_menu_name( $menu_id ) ) ) );
}
add_action( 'wp_update_nav_menu', 'cljournal_on_menu_changed' );
add_action( 'wp_update_nav_menu_item', 'cljournal_on_menu_changed' );

/**
 * Menu items are posts; deleting one changes its menu.
 *
 * @param int     $post_id Post ID.
 * @param WP_Post $post    Post.
 */
function cljournal_on_menu_item_deleted( $post_id, $post = null ) {
	if ( ! $post instanceof WP_Post || 'nav_menu_item' !== $post->post_type ) {
		return;
	}
	foreach ( wp_get_object_terms( $post_id, 'nav_menu', array( 'fields' => 'ids' ) ) as $menu_id ) {
		cljournal_on_menu_changed( $menu_id );
	}
}
add_action( 'before_delete_post', 'cljournal_on_menu_item_deleted', 10, 2 );

/**
 * @param int     $term_id      Term ID.
 * @param int     $tt_id        Term taxonomy ID.
 * @param string  $taxonomy     Taxonomy.
 * @param WP_Term $deleted_term The deleted term.
 */
function cljournal_on_term_deleted( $term_id, $tt_id, $taxonomy, $deleted_term = null ) {
	if ( 'nav_menu' !== $taxonomy ) {
		return;
	}
	// Its items went first; they are part of the deletion, not a change.
	cljournal_buffer( 'wordpress|menu_changed|menu|' . (int) $term_id, false );
	cljournal_record( 'wordpress', 'menu_deleted', array( 'object_type' => 'menu', 'object_id' => $term_id, 'data' => array( 'title' => $deleted_term instanceof WP_Term ? $deleted_term->name : '' ) ) );
}
add_action( 'delete_term', 'cljournal_on_term_deleted', 10, 4 );

/**
 * Block themes keep navigation, templates and template parts as posts.
 *
 * @return array Post type => object type and event.
 */
function cljournal_site_editor_types() {
	return array(
		'wp_navigation'    => array( 'navigation', 'navigation_changed' ),
		'wp_template_part' => array( 'template_part', 'template_part_changed' ),
		'wp_template'      => array( 'template', 'template_changed' ),
	);
}

/**
 * @param int     $post_id Post ID.
 * @param WP_Post $post    Post.
 */
function cljournal_on_site_editor_save( $post_id, $post ) {
	$types = cljournal_site_editor_types();
	if ( ! $post instanceof WP_Post || ! isset( $types[ $post->post_type ] ) || wp_is_post_revision( $post_id ) || wp_is_post_autosave( $post_id ) || 'auto-draft' === $post->post_status ) {
		return;
	}
	list( $type, $event ) = $types[ $post->post_type ];
	cljournal_record( 'wordpress', $event, array( 'object_type' => $type, 'object_id' => $post_id, 'data' => array( 'title' => get_the_title( $post ) ) ) );
}
add_action( 'save_post', 'cljournal_on_site_editor_save', 10, 2 );

/**
 * Removing a template or template part customization returns it to the
 * theme's own version.
 *
 * @param int     $post_id Post ID.
 * @param WP_Post $post    Post.
 */
function cljournal_on_site_editor_delete( $post_id, $post = null ) {
	if ( ! $post instanceof WP_Post || ! in_array( $post->post_type, array( 'wp_template', 'wp_template_part' ), true ) ) {
		return;
	}
	cljournal_record( 'wordpress', 'template_reset', array( 'object_type' => 'wp_template' === $post->post_type ? 'template' : 'template_part', 'object_id' => $post_id, 'data' => array( 'title' => get_the_title( $post ) ) ) );
}
add_action( 'before_delete_post', 'cljournal_on_site_editor_delete', 10, 2 );

/*
 * WooCommerce: shipping, payments, taxes, coupons.
 */

/**
 * @param int $zone_id Zone ID.
 * @return string Zone name, or '' when WooCommerce cannot tell.
 */
function cljournal_wc_zone_name( $zone_id ) {
	if ( ! class_exists( 'WC_Shipping_Zone' ) ) {
		return '';
	}
	try {
		$zone = new WC_Shipping_Zone( (int) $zone_id );
		return (string) $zone->get_zone_name();
	} catch ( Exception $e ) {
		return '';
	}
}

/**
 * @param int    $instance_id Method instance ID.
 * @param string $fallback    Method type, used when the method is gone.
 * @return string The method's title as the shop shows it.
 */
function cljournal_wc_method_title( $instance_id, $fallback ) {
	if ( class_exists( 'WC_Shipping_Zones' ) ) {
		$method = WC_Shipping_Zones::get_shipping_method( (int) $instance_id );
		if ( $method && method_exists( $method, 'get_title' ) && '' !== (string) $method->get_title() ) {
			return (string) $method->get_title();
		}
	}
	return (string) $fallback;
}

/**
 * @param WC_Shipping_Zone $zone Zone that was created or edited.
 */
function cljournal_on_shipping_zone_saved( $zone ) {
	if ( ! is_object( $zone ) || ! method_exists( $zone, 'get_id' ) ) {
		return;
	}
	cljournal_record( 'woocommerce', 'shipping_zone_changed', array( 'object_type' => 'shipping_zone', 'object_id' => (int) $zone->get_id(), 'data' => array( 'title' => (string) $zone->get_zone_name() ) ) );
}
add_action( 'woocommerce_after_shipping_zone_object_save', 'cljournal_on_shipping_zone_saved' );

/**
 * @param int $zone_id Zone ID.
 */
function cljournal_on_shipping_zone_deleted( $zone_id ) {
	cljournal_record( 'woocommerce', 'shipping_zone_deleted', array( 'object_type' => 'shipping_zone', 'object_id' => $zone_id ) );
}
add_action( 'woocommerce_delete_shipping_zone', 'cljournal_on_shipping_zone_deleted' );

/**
 * @param string $event       Event name.
 * @param int    $instance_id Method instance ID.
 * @param string $method      Method type, e.g. 'flat_rate'.
 * @param int    $zone_id     Zone ID.
 */
function cljournal_record_shipping_method( $event, $instance_id, $method, $zone_id ) {
	cljournal_record(
		'woocommerce',
		$event,
		array(
			'object_type' => 'shipping_method',
			'object_id'   => $instance_id,
			'data'        => array(
				'method' => cljournal_wc_method_title( $instance_id, $method ),
				'zone'   => cljournal_wc_zone_name( $zone_id ),
			),
		)
	);
}

/**
 * @param int    $instance_id Method instance ID.
 * @param string $type        Method type.
 * @param int    $zone_id     Zone ID.
 */
function cljournal_on_shipping_method_added( $instance_id, $type, $zone_id ) {
	cljournal_record_shipping_method( 'shipping_method_added', $instance_id, $type, $zone_id );
}
add_action( 'woocommerce_shipping_zone_method_added', 'cljournal_on_shipping_method_added', 10, 3 );

/**
 * @param int    $instance_id Method instance ID.
 * @param string $method_id   Method type.
 * @param int    $zone_id     Zone ID.
 */
function cljournal_on_shipping_method_deleted( $instance_id, $method_id, $zone_id ) {
	cljournal_record_shipping_method( 'shipping_method_removed', $instance_id, $method_id, $zone_id );
}
add_action( 'woocommerce_shipping_zone_method_deleted', 'cljournal_on_shipping_method_deleted', 10, 3 );

/**
 * @param int    $instance_id Method instance ID.
 * @param string $method_id   Method type.
 * @param int    $zone_id     Zone ID.
 * @param bool   $is_enabled  Whether it is now on.
 */
function cljournal_on_shipping_method_toggled( $instance_id, $method_id, $zone_id, $is_enabled ) {
	cljournal_record_shipping_method( $is_enabled ? 'shipping_method_enabled' : 'shipping_method_disabled', $instance_id, $method_id, $zone_id );
}
add_action( 'woocommerce_shipping_zone_method_status_toggled', 'cljournal_on_shipping_method_toggled', 10, 4 );

/**
 * WooCommerce keeps each payment method's and each shipping method's
 * settings in an option named woocommerce_{id}_settings. Payment methods
 * are recorded when switched on or off; shipping methods when their
 * settings (cost, title, ...) change. Setting values are not kept: they
 * can hold API keys.
 *
 * @param string $option    Option name.
 * @param mixed  $old_value Previous value.
 * @param mixed  $value     New value.
 */
function cljournal_on_wc_settings_option( $option, $old_value, $value = null ) {
	static $busy = false;
	if ( $busy || 0 !== strpos( $option, 'woocommerce_' ) || '_settings' !== substr( $option, -9 ) || ! is_array( $value ) || ! function_exists( 'WC' ) ) {
		return;
	}
	$old_value = is_array( $old_value ) ? $old_value : array();
	$id        = substr( $option, 12, -9 );
	$busy      = true;

	if ( preg_match( '/^([a-z0-9_]+)_(\d+)$/', $id, $m ) ) {
		$changed = array();
		foreach ( array_unique( array_merge( array_keys( $old_value ), array_keys( $value ) ) ) as $key ) {
			$a = isset( $old_value[ $key ] ) ? $old_value[ $key ] : null;
			$b = isset( $value[ $key ] ) ? $value[ $key ] : null;
			if ( $a !== $b ) {
				$changed[] = (string) $key;
			}
		}
		$zone = class_exists( 'WC_Shipping_Zones' ) ? WC_Shipping_Zones::get_zone_by( 'instance_id', (int) $m[2] ) : false;
		if ( $changed && $old_value && $zone ) {
			cljournal_record(
				'woocommerce',
				'shipping_method_changed',
				array(
					'object_type' => 'shipping_method',
					'object_id'   => (int) $m[2],
					'data'        => array(
						'method' => isset( $value['title'] ) && is_scalar( $value['title'] ) ? (string) $value['title'] : $m[1],
						'zone'   => (string) $zone->get_zone_name(),
						'fields' => $changed,
					),
				)
			);
		}
		$busy = false;
		return;
	}

	$was      = isset( $old_value['enabled'] ) && 'yes' === $old_value['enabled'];
	$is       = isset( $value['enabled'] ) && 'yes' === $value['enabled'];
	$gateways = $was !== $is && WC()->payment_gateways() ? WC()->payment_gateways()->payment_gateways() : array();
	if ( isset( $gateways[ $id ] ) ) {
		$title = isset( $value['title'] ) && is_scalar( $value['title'] ) ? (string) $value['title'] : '';
		if ( '' === $title ) {
			$title = (string) ( '' !== (string) $gateways[ $id ]->get_title() ? $gateways[ $id ]->get_title() : $gateways[ $id ]->get_method_title() );
		}
		cljournal_record(
			'woocommerce',
			$is ? 'gateway_enabled' : 'gateway_disabled',
			array(
				'object_type' => 'gateway',
				'data'        => array(
					'gateway' => $id,
					'title'   => '' !== $title ? wp_strip_all_tags( $title ) : $id,
					'before'  => $was ? 'on' : 'off',
					'after'   => $is ? 'on' : 'off',
				),
			)
		);
	}
	$busy = false;
}
add_action( 'updated_option', 'cljournal_on_wc_settings_option', 10, 3 );

/**
 * A payment method switched on for the first time creates its option.
 *
 * @param string $option Option name.
 * @param mixed  $value  Value.
 */
function cljournal_on_wc_settings_option_added( $option, $value ) {
	cljournal_on_wc_settings_option( $option, array(), $value );
}
add_action( 'added_option', 'cljournal_on_wc_settings_option_added', 10, 2 );

/**
 * Store-wide tax switches.
 *
 * @param mixed  $old_value Previous value.
 * @param mixed  $value     New value.
 * @param string $option    Option name.
 */
function cljournal_on_tax_setting( $old_value, $value, $option ) {
	if ( ( 'yes' === $old_value ) === ( 'yes' === $value ) ) {
		return;
	}
	$event = 'woocommerce_calc_taxes' === $option ? 'taxes_changed' : 'prices_include_tax_changed';
	cljournal_record( 'woocommerce', $event, array( 'data' => array( 'before' => 'yes' === $old_value ? 'on' : 'off', 'after' => 'yes' === $value ? 'on' : 'off' ) ) );
}
add_action( 'update_option_woocommerce_calc_taxes', 'cljournal_on_tax_setting', 10, 3 );
add_action( 'update_option_woocommerce_prices_include_tax', 'cljournal_on_tax_setting', 10, 3 );

/**
 * @param string $event       Event name.
 * @param int    $tax_rate_id Tax rate ID.
 * @param array  $tax_rate    Rate fields that were saved.
 */
function cljournal_record_tax_rate( $event, $tax_rate_id, $tax_rate = array() ) {
	$tax_rate = is_array( $tax_rate ) ? $tax_rate : array();
	if ( 'tax_rate_deleted' !== $event && class_exists( 'WC_Tax' ) ) {
		// An update passes only the fields that changed; read the whole rate.
		$tax_rate = array_merge( (array) WC_Tax::_get_tax_rate( $tax_rate_id ), $tax_rate );
	}
	$data = array();
	foreach ( array( 'tax_rate_country' => 'country', 'tax_rate_state' => 'state', 'tax_rate' => 'rate', 'tax_rate_name' => 'name' ) as $field => $key ) {
		if ( isset( $tax_rate[ $field ] ) && is_scalar( $tax_rate[ $field ] ) && '' !== (string) $tax_rate[ $field ] ) {
			$data[ $key ] = (string) $tax_rate[ $field ];
		}
	}
	if ( isset( $data['rate'] ) && false !== strpos( $data['rate'], '.' ) ) {
		$data['rate'] = rtrim( rtrim( $data['rate'], '0' ), '.' );
	}
	cljournal_record( 'woocommerce', $event, array( 'object_type' => 'tax_rate', 'object_id' => $tax_rate_id, 'data' => $data ) );
}

/**
 * @param int   $tax_rate_id Tax rate ID.
 * @param array $tax_rate    Rate.
 */
function cljournal_on_tax_rate_added( $tax_rate_id, $tax_rate = array() ) {
	cljournal_record_tax_rate( 'tax_rate_added', $tax_rate_id, $tax_rate );
}
add_action( 'woocommerce_tax_rate_added', 'cljournal_on_tax_rate_added', 10, 2 );

/**
 * @param int   $tax_rate_id Tax rate ID.
 * @param array $tax_rate    Changed fields.
 */
function cljournal_on_tax_rate_updated( $tax_rate_id, $tax_rate = array() ) {
	cljournal_record_tax_rate( 'tax_rate_changed', $tax_rate_id, $tax_rate );
}
add_action( 'woocommerce_tax_rate_updated', 'cljournal_on_tax_rate_updated', 10, 2 );

/**
 * @param int $tax_rate_id Tax rate ID.
 */
function cljournal_on_tax_rate_deleted( $tax_rate_id ) {
	cljournal_record_tax_rate( 'tax_rate_deleted', $tax_rate_id );
}
add_action( 'woocommerce_tax_rate_deleted', 'cljournal_on_tax_rate_deleted' );

/**
 * Coupons expire without any request taking place, so the daily cleanup
 * also looks for coupons whose expiry date passed since its last run and
 * records each at its expiry time.
 */
function cljournal_check_expired_coupons() {
	if ( ! post_type_exists( 'shop_coupon' ) ) {
		return;
	}
	$now   = time();
	$since = (int) get_option( 'cljournal_coupons_checked', 0 );
	$since = $since > 0 ? $since : $now - DAY_IN_SECONDS;
	update_option( 'cljournal_coupons_checked', $now, false );

	global $wpdb;
	// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- once a day, a range on one meta key that WP_Query cannot express as a number range efficiently.
	$rows = $wpdb->get_results(
		$wpdb->prepare(
			'SELECT p.ID, p.post_title, m.meta_value AS expires FROM %i p INNER JOIN %i m ON m.post_id = p.ID WHERE p.post_type = %s AND p.post_status = %s AND m.meta_key = %s AND CAST( m.meta_value AS UNSIGNED ) > %d AND CAST( m.meta_value AS UNSIGNED ) <= %d LIMIT 200',
			$wpdb->posts,
			$wpdb->postmeta,
			'shop_coupon',
			'publish',
			'date_expires',
			$since,
			$now
		)
	);

	foreach ( (array) $rows as $row ) {
		cljournal_record(
			'woocommerce',
			'coupon_expired',
			array(
				'object_type' => 'coupon',
				'object_id'   => (int) $row->ID,
				'data'        => array( 'title' => (string) $row->post_title ),
				'time'        => (int) $row->expires,
			)
		);
	}
}
add_action( CLJOURNAL_CRON_HOOK, 'cljournal_check_expired_coupons' );

/*
 * Post-based objects: WooCommerce products and coupons, Heralda bars, pages.
 */

/**
 * @param string  $new_status New status.
 * @param string  $old_status Old status.
 * @param WP_Post $post       Post.
 */
function cljournal_on_transition_post_status( $new_status, $old_status, $post ) {
	if ( $new_status === $old_status || ! $post instanceof WP_Post ) {
		return;
	}

	$was_live = 'publish' === $old_status;
	$is_live  = 'publish' === $new_status;
	if ( $was_live === $is_live ) {
		return;
	}

	$map = array(
		'product'     => array( 'woocommerce', 'product', 'product_published', 'product_unpublished' ),
		'shop_coupon' => array( 'woocommerce', 'coupon', 'coupon_published', 'coupon_unpublished' ),
		'hrld_bar'    => array( 'heralda', 'bar', 'bar_published', 'bar_unpublished' ),
		'page'        => array( 'wordpress', 'page', 'page_published', 'page_unpublished' ),
	);
	if ( ! isset( $map[ $post->post_type ] ) ) {
		return;
	}

	list( $source, $type, $on, $off ) = $map[ $post->post_type ];
	cljournal_record(
		$source,
		$is_live ? $on : $off,
		array(
			'object_type' => $type,
			'object_id'   => $post->ID,
			'data'        => array(
				'title'  => get_the_title( $post ),
				'before' => $old_status,
				'after'  => $new_status,
			),
		)
	);
}
add_action( 'transition_post_status', 'cljournal_on_transition_post_status', 10, 3 );

/**
 * Meta keys worth recording, per post type: source, object type, event.
 *
 * @return array
 */
function cljournal_watched_meta() {
	return array(
		'product'           => array(
			'_regular_price' => array( 'woocommerce', 'product', 'price_changed' ),
			'_sale_price'    => array( 'woocommerce', 'product', 'sale_price_changed' ),
			'_stock_status'  => array( 'woocommerce', 'product', 'stock_status_changed' ),
		),
		'product_variation' => array(
			'_regular_price' => array( 'woocommerce', 'product', 'price_changed' ),
			'_sale_price'    => array( 'woocommerce', 'product', 'sale_price_changed' ),
			'_stock_status'  => array( 'woocommerce', 'product', 'stock_status_changed' ),
		),
		'hrld_bar'          => array(
			'_hrld_schedule_start' => array( 'heralda', 'bar', 'bar_schedule_changed' ),
			'_hrld_schedule_end'   => array( 'heralda', 'bar', 'bar_schedule_changed' ),
			'_hrld_target_pages'   => array( 'heralda', 'bar', 'bar_targeting_changed' ),
			'_hrld_cta_url'        => array( 'heralda', 'bar', 'bar_cta_changed' ),
			'_hrld_cta_text'       => array( 'heralda', 'bar', 'bar_cta_changed' ),
		),
	);
}

/**
 * Fires before a meta value is updated, so the old value is still readable.
 *
 * @param int    $meta_id    Meta ID.
 * @param int    $object_id  Post ID.
 * @param string $meta_key   Meta key.
 * @param mixed  $meta_value New value.
 */
function cljournal_on_update_postmeta( $meta_id, $object_id, $meta_key, $meta_value ) {
	cljournal_maybe_record_meta( $object_id, $meta_key, get_post_meta( $object_id, $meta_key, true ), $meta_value );
}
add_action( 'update_post_meta', 'cljournal_on_update_postmeta', 10, 4 );

/**
 * A first-time value (e.g. a sale price set on a product that never had one).
 *
 * @param int    $meta_id    Meta ID.
 * @param int    $object_id  Post ID.
 * @param string $meta_key   Meta key.
 * @param mixed  $meta_value New value.
 */
function cljournal_on_add_postmeta( $meta_id, $object_id, $meta_key, $meta_value ) {
	cljournal_maybe_record_meta( $object_id, $meta_key, '', $meta_value );
}
add_action( 'added_post_meta', 'cljournal_on_add_postmeta', 10, 4 );

/**
 * @param int    $post_id Post ID.
 * @param string $key     Meta key.
 * @param mixed  $before  Old value.
 * @param mixed  $after   New value.
 */
function cljournal_maybe_record_meta( $post_id, $key, $before, $after ) {
	if ( ! is_scalar( $after ) || ! is_scalar( $before ) || (string) $before === (string) $after ) {
		return;
	}

	$post_type = get_post_type( $post_id );
	$watched   = cljournal_watched_meta();
	if ( ! $post_type || ! isset( $watched[ $post_type ][ $key ] ) ) {
		return;
	}

	// A brand-new post fills its meta right after creation; that is not a change.
	if ( 'auto-draft' === get_post_status( $post_id ) || isset( cljournal_new_posts()[ (int) $post_id ] ) ) {
		return;
	}

	list( $source, $type, $event ) = $watched[ $post_type ][ $key ];

	// Variations are reported against their parent product.
	$object_id = 'product_variation' === $post_type ? (int) wp_get_post_parent_id( $post_id ) : (int) $post_id;

	cljournal_record(
		$source,
		$event,
		array(
			'object_type' => $type,
			'object_id'   => $object_id,
			'data'        => array(
				'field'  => $key,
				'before' => (string) $before,
				'after'  => (string) $after,
			),
		)
	);
}

/**
 * Posts created during this request.
 *
 * @param int $post_id Post ID to add, or 0 to only read.
 * @return true[] Post ID => true.
 */
function cljournal_new_posts( $post_id = 0 ) {
	static $ids = array();
	if ( $post_id ) {
		$ids[ (int) $post_id ] = true;
	}
	return $ids;
}

/**
 * @param int     $post_id Post ID.
 * @param WP_Post $post    Post.
 * @param bool    $update  Whether this is an update.
 */
function cljournal_on_insert_post( $post_id, $post, $update ) {
	if ( $update ) {
		return;
	}
	cljournal_new_posts( $post_id );

	// Published straight away (e.g. via REST or code): report its blocks as added.
	if ( 'publish' === $post->post_status ) {
		cljournal_record_block_diff( $post_id, $post, array(), cljournal_count_proofblocks( $post->post_content ) );
	}
}
add_action( 'wp_insert_post', 'cljournal_on_insert_post', 10, 3 );

/*
 * ProofBlocks: blocks appearing on or disappearing from live content.
 */

/**
 * Counts ProofBlocks blocks by name, including nested ones.
 *
 * @param string $content Post content.
 * @return int[] Block name => count.
 */
function cljournal_count_proofblocks( $content ) {
	$counts = array();
	if ( false === strpos( (string) $content, '<!-- wp:proofblocks/' ) ) {
		return $counts;
	}

	$stack = parse_blocks( $content );
	while ( $stack ) {
		$block = array_pop( $stack );
		if ( ! empty( $block['blockName'] ) && 0 === strpos( $block['blockName'], 'proofblocks/' ) ) {
			$counts[ $block['blockName'] ] = isset( $counts[ $block['blockName'] ] ) ? $counts[ $block['blockName'] ] + 1 : 1;
		}
		if ( ! empty( $block['innerBlocks'] ) ) {
			foreach ( $block['innerBlocks'] as $inner ) {
				$stack[] = $inner;
			}
		}
	}
	return $counts;
}

/**
 * Only published content counts as "shown", so unpublishing a page that
 * holds a banner is reported as that banner disappearing.
 *
 * @param int     $post_id     Post ID.
 * @param WP_Post $post_after  Post after the update.
 * @param WP_Post $post_before Post before the update.
 */
function cljournal_on_post_updated( $post_id, $post_after, $post_before ) {
	if ( wp_is_post_revision( $post_id ) || wp_is_post_autosave( $post_id ) ) {
		return;
	}

	$before = 'publish' === $post_before->post_status ? cljournal_count_proofblocks( $post_before->post_content ) : array();
	$after  = 'publish' === $post_after->post_status ? cljournal_count_proofblocks( $post_after->post_content ) : array();
	cljournal_record_block_diff( $post_id, $post_after, $before, $after );
}
add_action( 'post_updated', 'cljournal_on_post_updated', 10, 3 );

/**
 * @param int     $post_id Post ID.
 * @param WP_Post $post    Post, for the title.
 * @param int[]   $before  Block counts before.
 * @param int[]   $after   Block counts after.
 */
function cljournal_record_block_diff( $post_id, $post, array $before, array $after ) {
	if ( $before === $after ) {
		return;
	}

	foreach ( array_unique( array_merge( array_keys( $before ), array_keys( $after ) ) ) as $name ) {
		$was = isset( $before[ $name ] ) ? $before[ $name ] : 0;
		$now = isset( $after[ $name ] ) ? $after[ $name ] : 0;
		if ( $was === $now ) {
			continue;
		}
		cljournal_record(
			'proofblocks',
			$now > $was ? 'block_added' : 'block_removed',
			array(
				'object_type' => 'page',
				'object_id'   => $post_id,
				'data'        => array(
					'block'  => $name,
					'title'  => get_the_title( $post ),
					'before' => $was,
					'after'  => $now,
				),
			)
		);
	}
}

/*
 * Option-based plugins.
 */

/**
 * Filigrane: record which settings changed, not their values.
 *
 * @param mixed $old_value Previous settings.
 * @param mixed $value     New settings.
 */
function cljournal_on_wmguru_settings( $old_value, $value ) {
	$old_value = is_array( $old_value ) ? $old_value : array();
	$value     = is_array( $value ) ? $value : array();

	$changed = array();
	foreach ( array_unique( array_merge( array_keys( $old_value ), array_keys( $value ) ) ) as $key ) {
		$a = isset( $old_value[ $key ] ) ? $old_value[ $key ] : null;
		$b = isset( $value[ $key ] ) ? $value[ $key ] : null;
		if ( $a !== $b ) {
			$changed[] = (string) $key;
		}
	}

	if ( $changed ) {
		cljournal_record( 'filigrane', 'settings_changed', array( 'data' => array( 'fields' => $changed ) ) );
	}
}
add_action( 'update_option_wmguru_settings', 'cljournal_on_wmguru_settings', 10, 2 );

/**
 * Tillkeeper: every agent change that actually ran (directly, after a
 * preview, or once a person approved it) becomes an event. Reads, previews
 * and requests still waiting for approval changed nothing, so they are
 * skipped.
 *
 * @param mixed $old_value Previous log.
 * @param mixed $value     New log.
 */
function cljournal_on_tillkeeper_log( $old_value, $value ) {
	if ( ! is_array( $value ) ) {
		return;
	}

	$seen = array();
	foreach ( is_array( $old_value ) ? $old_value : array() as $entry ) {
		if ( isset( $entry['id'] ) ) {
			$seen[ (string) $entry['id'] ] = true;
		}
	}

	foreach ( $value as $entry ) {
		if ( ! is_array( $entry ) || ! isset( $entry['id'] ) || isset( $seen[ (string) $entry['id'] ] ) ) {
			continue;
		}
		if ( ! isset( $entry['kind'], $entry['outcome'] ) || 'write' !== $entry['kind'] || ! in_array( $entry['outcome'], array( 'ok', 'applied', 'approved' ), true ) ) {
			continue;
		}
		cljournal_record(
			'tillkeeper',
			'agent_write',
			array(
				'object_type' => isset( $entry['object_type'] ) && '' !== $entry['object_type'] ? (string) $entry['object_type'] : 'site',
				'object_id'   => isset( $entry['object_id'] ) ? (int) $entry['object_id'] : 0,
				'data'        => array(
					'ability'  => isset( $entry['ability'] ) ? (string) $entry['ability'] : '',
					'approved' => 'approved' === $entry['outcome'],
				),
			)
		);
	}
}
add_action( 'update_option_tlkp_activity_log', 'cljournal_on_tillkeeper_log', 10, 2 );

/**
 * The first write after install or after the log was cleared creates the
 * option instead of updating it.
 *
 * @param string $option Option name.
 * @param mixed  $value  New log.
 */
function cljournal_on_tillkeeper_log_added( $option, $value ) {
	cljournal_on_tillkeeper_log( array(), $value );
}
add_action( 'add_option_tlkp_activity_log', 'cljournal_on_tillkeeper_log_added', 10, 2 );

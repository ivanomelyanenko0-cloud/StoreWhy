<?php
/**
 * Settings.
 *
 * @package StoreWhy
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

define( 'STWY_SETTINGS_OPTION', 'stwy_settings' );

/**
 * @return array{track_views: bool, views_source: string}
 */
function stwy_get_settings() {
	$defaults = array(
		'track_views'  => true,
		'views_source' => 'auto',
	);
	$stored   = get_option( STWY_SETTINGS_OPTION, array() );
	$stored   = is_array( $stored ) ? $stored : array();

	return array_merge( $defaults, array_intersect_key( $stored, $defaults ) );
}

/**
 * @param array $input Raw form data.
 * @return array Saved settings.
 */
function stwy_update_settings( array $input ) {
	$settings = array(
		'track_views'  => ! empty( $input['track_views'] ),
		'views_source' => isset( $input['views_source'] ) && in_array( $input['views_source'], array( 'auto', 'own', 'burst', 'iawp' ), true ) ? $input['views_source'] : 'auto',
	);
	update_option( STWY_SETTINGS_OPTION, $settings, false );
	return $settings;
}

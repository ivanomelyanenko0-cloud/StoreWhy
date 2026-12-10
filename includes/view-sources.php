<?php
/**
 * Product views from an analytics plugin the store already runs.
 *
 * When Burst Statistics or Independent Analytics is active, StoreWhy reads
 * product page views per day from its tables instead of counting them
 * itself: the numbers then match what the store owner sees there, history
 * from before StoreWhy was installed is included, and StoreWhy adds no
 * script of its own to product pages. StoreWhy's own counter stays the
 * fallback when neither is there.
 *
 * Both plugins are read only, never written to. Their table layouts are
 * checked before every read; if one changes in a way this code doesn't
 * know, StoreWhy falls back to its own counter.
 *
 * @package StoreWhy
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * @param string   $table   Table name.
 * @param string[] $columns Columns that must exist.
 * @return bool
 */
function stwy_table_has_columns( $table, array $columns ) {
	global $wpdb;
	// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- schema check of another plugin's table; the result is cached by the caller.
	$found = (array) $wpdb->get_col( $wpdb->prepare( 'SELECT COLUMN_NAME FROM INFORMATION_SCHEMA.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = %s', $table ) );
	return ! array_diff( $columns, $found );
}

/**
 * Analytics plugins StoreWhy can read views from, when active and readable.
 * The table check is cached for 12 hours; the plugin must also be active
 * in the current request.
 *
 * @return array<string, string> Source key => plugin name.
 */
function stwy_available_view_sources() {
	global $wpdb;

	$active = array();
	if ( defined( 'BURST_FILE' ) ) {
		$active['burst'] = 'Burst Statistics';
	}
	if ( defined( 'IAWP_VERSION' ) ) {
		$active['iawp'] = 'Independent Analytics';
	}
	if ( ! $active ) {
		return array();
	}

	$readable = get_transient( 'stwy_view_sources' );
	if ( ! is_array( $readable ) || array_diff_key( $active, $readable ) ) {
		$readable = array(
			'burst' => stwy_table_has_columns( $wpdb->prefix . 'burst_statistics', array( 'page_id', 'page_type', 'time' ) ),
			'iawp'  => stwy_table_has_columns( $wpdb->prefix . 'independent_analytics_views', array( 'resource_id', 'viewed_at' ) )
				&& stwy_table_has_columns( $wpdb->prefix . 'independent_analytics_resources', array( 'id', 'resource', 'singular_id' ) ),
		);
		set_transient( 'stwy_view_sources', $readable, 12 * HOUR_IN_SECONDS );
	}

	return array_filter(
		$active,
		static function ( $key ) use ( $readable ) {
			return ! empty( $readable[ $key ] );
		},
		ARRAY_FILTER_USE_KEY
	);
}

/**
 * @return string 'own', 'burst' or 'iawp': where views come from right now.
 */
function stwy_active_view_source() {
	$setting   = stwy_get_settings()['views_source'];
	$available = stwy_available_view_sources();

	if ( 'own' === $setting ) {
		return 'own';
	}
	if ( isset( $available[ $setting ] ) ) {
		return $setting;
	}
	// 'auto', or a chosen plugin that has since been switched off.
	$keys = array_keys( $available );
	return $keys ? $keys[0] : 'own';
}

/**
 * @param string $source Source key.
 * @return string Label for the settings and the dashboard.
 */
function stwy_view_source_label( $source ) {
	if ( 'own' === $source ) {
		return __( 'StoreWhy\'s own counter', 'storewhy' );
	}
	$available = stwy_available_view_sources();
	return isset( $available[ $source ] ) ? $available[ $source ] : $source;
}

/**
 * Product page views on one day, read from an analytics plugin.
 *
 * @param string            $source 'burst' or 'iawp'.
 * @param DateTimeImmutable $start  Day start, site time.
 * @param DateTimeImmutable $end    Next day start, site time.
 * @return array<int, int>|null Product ID => views; null when the source can't be read.
 */
function stwy_external_product_views( $source, DateTimeImmutable $start, DateTimeImmutable $end ) {
	global $wpdb;

	if ( 'burst' === $source ) {
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- reads another plugin's statistics once per day recount.
		$rows = $wpdb->get_results(
			$wpdb->prepare(
				'SELECT page_id AS product_id, COUNT(*) AS views FROM %i WHERE page_type = %s AND page_id > 0 AND time >= %d AND time < %d GROUP BY page_id',
				$wpdb->prefix . 'burst_statistics',
				'product',
				$start->getTimestamp(),
				$end->getTimestamp()
			),
			ARRAY_A
		);
	} elseif ( 'iawp' === $source ) {
		$utc = new DateTimeZone( 'UTC' );
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- reads another plugin's statistics once per day recount.
		$rows = $wpdb->get_results(
			$wpdb->prepare(
				'SELECT r.singular_id AS product_id, COUNT(*) AS views FROM %i v INNER JOIN %i r ON r.id = v.resource_id INNER JOIN %i p ON p.ID = r.singular_id WHERE r.resource = %s AND p.post_type = %s AND v.viewed_at >= %s AND v.viewed_at < %s GROUP BY r.singular_id',
				$wpdb->prefix . 'independent_analytics_views',
				$wpdb->prefix . 'independent_analytics_resources',
				$wpdb->posts,
				'singular',
				'product',
				$start->setTimezone( $utc )->format( 'Y-m-d H:i:s' ),
				$end->setTimezone( $utc )->format( 'Y-m-d H:i:s' )
			),
			ARRAY_A
		);
	} else {
		return null;
	}

	if ( ! is_array( $rows ) || $wpdb->last_error ) {
		return null;
	}

	$views = array();
	foreach ( $rows as $row ) {
		$views[ (int) $row['product_id'] ] = (int) $row['views'];
	}
	return $views;
}

/**
 * Writes one day's views from an analytics plugin into StoreWhy's table:
 * per product, and the sum as the store total.
 *
 * @param string            $day    'Y-m-d'.
 * @param DateTimeImmutable $start  Day start, site time.
 * @param DateTimeImmutable $end    Next day start, site time.
 * @return bool False when views stay with StoreWhy's own counter.
 */
function stwy_collect_external_views( $day, DateTimeImmutable $start, DateTimeImmutable $end ) {
	$source = stwy_active_view_source();
	if ( 'own' === $source ) {
		return false;
	}
	$views = stwy_external_product_views( $source, $start, $end );
	if ( null === $views ) {
		return false;
	}

	global $wpdb;
	$table = stwy_table();
	$rows  = array( 0 => array_sum( $views ) ) + $views;

	// phpcs:disable WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare, PluginCheck.Security.DirectDB.UnescapedDBParameter -- aggregate table; multi-row values go through the placeholders built below.
	$wpdb->query( $wpdb->prepare( 'UPDATE %i SET views = 0 WHERE day = %s', $table, $day ) );
	foreach ( array_chunk( $rows, 200, true ) as $chunk ) {
		$placeholders = array();
		$values       = array();
		foreach ( $chunk as $pid => $count ) {
			$placeholders[] = '(%s, %d, %d)';
			array_push( $values, $day, $pid, $count );
		}
		$wpdb->query(
			$wpdb->prepare(
				'INSERT INTO %i (day, product_id, views) VALUES ' . implode( ', ', $placeholders ) . ' ON DUPLICATE KEY UPDATE views = VALUES(views)',
				array_merge( array( $table ), $values )
			)
		);
	}
	// phpcs:enable

	return true;
}

/**
 * Keeps today's views fresh while someone looks at the numbers: at most
 * once an hour, as a background job.
 */
function stwy_refresh_today_views() {
	if ( 'own' === stwy_active_view_source() || get_transient( 'stwy_views_refreshed' ) ) {
		return;
	}
	set_transient( 'stwy_views_refreshed', 1, HOUR_IN_SECONDS );
	stwy_queue_day( wp_date( 'Y-m-d' ) );
}

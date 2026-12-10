<?php
/**
 * Finds days that stood out for the whole store and lists what changed on
 * the site around them.
 *
 * A day is compared with the median of the same weekday in the four weeks
 * before it, so a quiet Sunday is not flagged just for being a Sunday and one
 * unusual week does not make the weeks after it look unusual too. Days below
 * a minimum volume are skipped: in a small shop two orders instead of four is
 * noise, not a 50% drop. Consecutive unusual days in the same direction are
 * merged into one episode.
 *
 * The result is correlation, never cause: the page says what changed
 * *around* an episode and leaves the judgement to the store owner.
 *
 * The engine is generic (scope, scope_id, metric), so StoreWhy Pro runs the
 * same detection for categories and products.
 *
 * Extension points:
 * - 'stwy_anomaly_threshold' (float $threshold, string $metric)
 * - 'stwy_min_baselines'     (array $mins) keys like 'store_orders', 'product_units'
 * - 'stwy_min_sigma'         (float $sigma)
 * - 'stwy_lookback_days'     (int $days) how long before an episode a change still counts
 *
 * @package StoreWhy
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * @param string $day  'Y-m-d'.
 * @param int    $days Days to add (negative to subtract).
 * @return string 'Y-m-d'.
 */
function stwy_day_add( $day, $days ) {
	return gmdate( 'Y-m-d', strtotime( $day . ' 12:00:00 UTC' ) + (int) $days * DAY_IN_SECONDS );
}

/**
 * @param string $from 'Y-m-d'.
 * @param string $to   'Y-m-d'.
 * @return string[] Every day from $from to $to, oldest first.
 */
function stwy_day_list( $from, $to ) {
	$out = array();
	for ( $d = $from; $d <= $to; $d = stwy_day_add( $d, 1 ) ) {
		$out[] = $d;
	}
	return $out;
}

/**
 * @return string|null First day with any data, 'Y-m-d'.
 */
function stwy_data_start() {
	global $wpdb;
	// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- own table, cheap MIN on the primary key.
	$day = $wpdb->get_var( $wpdb->prepare( 'SELECT MIN(day) FROM %i', stwy_table() ) );
	return $day ? (string) $day : null;
}

/**
 * @param string $metric 'revenue', 'units' or 'views'.
 * @return float Relative change that counts as unusual (0.4 = 40%). Views
 *               swing more from day to day than sales, so they need more.
 */
function stwy_anomaly_threshold( $metric = 'revenue' ) {
	/**
	 * Filters how far a day must move from its usual level to count as unusual.
	 *
	 * @param float  $threshold Default 0.4, or 0.6 for views.
	 * @param string $metric    Metric.
	 */
	return max( 0.05, (float) apply_filters( 'stwy_anomaly_threshold', 'views' === $metric ? 0.6 : 0.4, $metric ) );
}

/**
 * Minimum usual daily volume before a day is checked at all.
 *
 * @return array<string, float>
 */
function stwy_min_baselines() {
	/**
	 * Filters the minimum usual daily volume per scope and metric.
	 *
	 * @param array $mins Keys like 'store_orders', 'store_views'.
	 */
	return (array) apply_filters(
		'stwy_min_baselines',
		array(
			'store_orders' => 3,
			'store_views'  => 30,
		)
	);
}

/**
 * @param float[] $values Values.
 * @return float Median.
 */
function stwy_median( array $values ) {
	sort( $values );
	$n = count( $values );
	if ( ! $n ) {
		return 0.0;
	}
	$mid = (int) floor( $n / 2 );
	return $n % 2 ? (float) $values[ $mid ] : ( $values[ $mid - 1 ] + $values[ $mid ] ) / 2;
}

/**
 * How many standard deviations a day must be from usual, on top of the
 * percentage threshold. Counts (orders, units, views) vary by about the
 * square root of their usual level, so 45 views instead of 35 is noise while
 * 450 instead of 350 is not.
 *
 * @return float
 */
function stwy_min_sigma() {
	/**
	 * Filters the minimum distance from usual, in standard deviations.
	 *
	 * @param float $sigma Default 2.
	 */
	return max( 0.0, (float) apply_filters( 'stwy_min_sigma', 2.0 ) );
}

/**
 * @param float[]  $values     day => value.
 * @param float[]  $gate       day => count used for the volume and noise checks (may equal $values).
 * @param float    $min_gate   Minimum usual count.
 * @param string[] $days       Days to evaluate, oldest first.
 * @param string   $data_start First day with data.
 * @param string   $metric     Metric, for its threshold.
 * @return array[] Episodes: start, end, days, direction, change, actual, usual.
 */
function stwy_detect( array $values, array $gate, $min_gate, array $days, $data_start, $metric ) {
	$threshold = stwy_anomaly_threshold( $metric );
	$sigma     = stwy_min_sigma();

	// A series starts on its first non-zero day (views are counted only from install).
	$series_start = null;
	foreach ( $gate as $day => $count ) {
		if ( $count > 0 && ( null === $series_start || $day < $series_start ) ) {
			$series_start = $day;
		}
	}
	if ( null === $series_start ) {
		return array();
	}
	$series_start = max( $series_start, $data_start );

	$status = array(); // day => 'skip' | 'normal' | array( actual, usual, change ).
	foreach ( $days as $day ) {
		if ( stwy_day_add( $day, -28 ) < $series_start ) {
			$status[ $day ] = 'skip';
			continue;
		}

		$prev_values = array();
		$prev_gate   = array();
		foreach ( array( 7, 14, 21, 28 ) as $back ) {
			$prev          = stwy_day_add( $day, -$back );
			$prev_values[] = isset( $values[ $prev ] ) ? $values[ $prev ] : 0;
			$prev_gate[]   = isset( $gate[ $prev ] ) ? $gate[ $prev ] : 0;
		}
		$usual      = stwy_median( $prev_values );
		$usual_gate = stwy_median( $prev_gate );

		if ( $usual_gate < $min_gate || $usual <= 0 ) {
			$status[ $day ] = 'skip';
			continue;
		}

		$actual      = isset( $values[ $day ] ) ? $values[ $day ] : 0;
		$actual_gate = isset( $gate[ $day ] ) ? $gate[ $day ] : 0;
		$change      = ( $actual - $usual ) / $usual;

		$status[ $day ] = abs( $change ) >= $threshold ? array( $actual, $usual, $change, $actual_gate, $usual_gate ) : 'normal';
	}

	// Merge flagged days in the same direction; days too quiet to judge (weekends
	// in a small shop) do not break an episode, a normal day does.
	$episodes = array();
	$current  = null;
	foreach ( $status as $day => $f ) {
		if ( 'skip' === $f ) {
			continue;
		}
		if ( 'normal' === $f ) {
			if ( $current ) {
				$episodes[] = $current;
				$current    = null;
			}
			continue;
		}
		$direction = $f[2] < 0 ? 'drop' : 'rise';
		if ( $current && $current['direction'] === $direction ) {
			$current['end']     = $day;
			$current['days']   += 1;
			$current['actual'] += $f[0];
			$current['usual']  += $f[1];
			$current['a_gate'] += $f[3];
			$current['u_gate'] += $f[4];
			continue;
		}
		if ( $current ) {
			$episodes[] = $current;
		}
		$current = array(
			'start'     => $day,
			'end'       => $day,
			'days'      => 1,
			'direction' => $direction,
			'actual'    => $f[0],
			'usual'     => $f[1],
			'a_gate'    => $f[3],
			'u_gate'    => $f[4],
		);
	}
	if ( $current ) {
		$episodes[] = $current;
	}

	// The whole episode, not each day, must stand out from normal variation:
	// ten quiet days in a row are a signal, one quiet day is not.
	$out = array();
	foreach ( $episodes as $e ) {
		if ( abs( $e['a_gate'] - $e['u_gate'] ) < $sigma * sqrt( $e['u_gate'] ) ) {
			continue;
		}
		$e['change'] = ( $e['actual'] - $e['usual'] ) / $e['usual'];
		unset( $e['a_gate'], $e['u_gate'] );
		$out[] = $e;
	}
	return $out;
}

/**
 * @param array  $rows   day => row.
 * @param string $metric Column name.
 * @return float[] day => value.
 */
function stwy_series( array $rows, $metric ) {
	$out = array();
	foreach ( $rows as $day => $row ) {
		$out[ $day ] = (float) $row[ $metric ];
	}
	return $out;
}

/**
 * @param string $from 'Y-m-d'.
 * @param string $to   'Y-m-d'.
 * @return array<string, array> day => store row.
 */
function stwy_store_rows( $from, $to ) {
	global $wpdb;
	// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- own table; the result is cached by the caller.
	$rows = $wpdb->get_results( $wpdb->prepare( 'SELECT day, orders, units, revenue, views, add_to_cart FROM %i WHERE product_id = 0 AND day BETWEEN %s AND %s', stwy_table(), $from, $to ), ARRAY_A );
	$out  = array();
	foreach ( (array) $rows as $row ) {
		$out[ $row['day'] ] = $row;
	}
	return $out;
}

/**
 * Whole-store episodes (revenue, product views) over a period.
 *
 * @param int $range_days How many days back from yesterday.
 * @return array{episodes: array[], data_start: string|null, ready_from: string|null}
 */
function stwy_find_store_episodes( $range_days = 365 ) {
	$data_start = stwy_data_start();
	$to         = wp_date( 'Y-m-d', time() - DAY_IN_SECONDS ); // Today is still in progress.
	$from       = stwy_day_add( $to, -( max( 1, (int) $range_days ) - 1 ) );
	$result     = array(
		'episodes'   => array(),
		'data_start' => $data_start,
		'ready_from' => $data_start ? stwy_day_add( $data_start, 28 ) : null,
	);
	if ( ! $data_start ) {
		return $result;
	}

	$mins      = stwy_min_baselines();
	$cache_key = 'stwy_ep_' . md5( $range_days . '|' . $to . '|' . stwy_anomaly_threshold() . '|' . stwy_anomaly_threshold( 'views' ) . '|' . stwy_min_sigma() . '|' . wp_json_encode( $mins ) );
	$cached    = get_transient( $cache_key );
	if ( is_array( $cached ) ) {
		$result['episodes'] = $cached;
		return $result;
	}

	$days     = stwy_day_list( $from, $to );
	$store    = stwy_store_rows( stwy_day_add( $from, -28 ), $to );
	$episodes = array();
	foreach ( stwy_detect( stwy_series( $store, 'revenue' ), stwy_series( $store, 'orders' ), $mins['store_orders'], $days, $data_start, 'revenue' ) as $e ) {
		$episodes[] = $e + array(
			'scope'    => 'store',
			'scope_id' => 0,
			'metric'   => 'revenue',
		);
	}
	foreach ( stwy_detect( stwy_series( $store, 'views' ), stwy_series( $store, 'views' ), $mins['store_views'], $days, $data_start, 'views' ) as $e ) {
		$episodes[] = $e + array(
			'scope'    => 'store',
			'scope_id' => 0,
			'metric'   => 'views',
		);
	}

	$episodes = stwy_sort_episodes( stwy_fold_episodes( $episodes, array() ) );
	set_transient( $cache_key, $episodes, 30 * MINUTE_IN_SECONDS );
	$result['episodes'] = $episodes;
	return $result;
}

/**
 * Newest first; the bigger change first on the same end day.
 *
 * @param array[] $episodes Episodes.
 * @return array[]
 */
function stwy_sort_episodes( array $episodes ) {
	usort(
		$episodes,
		static function ( $a, $b ) {
			if ( $a['end'] !== $b['end'] ) {
				return strcmp( $b['end'], $a['end'] );
			}
			return abs( $b['change'] ) <=> abs( $a['change'] );
		}
	);
	return $episodes;
}

/**
 * One store-wide dip shows up in every category and product at once. A
 * narrower episode that overlaps a broader one in the same direction is
 * folded into it as "also affected", and a second metric of the same scope
 * (views next to revenue) is folded into the first.
 *
 * @param array[] $episodes   Episodes with scope, scope_id and metric.
 * @param array   $categories term_id => product IDs (empty for store only).
 * @return array[] Episodes with an 'also' list.
 */
function stwy_fold_episodes( array $episodes, array $categories ) {
	$scope_rank  = array(
		'store'    => 0,
		'category' => 1,
		'product'  => 2,
	);
	$metric_rank = array(
		'revenue' => 0,
		'units'   => 1,
		'views'   => 2,
	);
	usort(
		$episodes,
		static function ( $a, $b ) use ( $scope_rank, $metric_rank ) {
			return $scope_rank[ $a['scope'] ] <=> $scope_rank[ $b['scope'] ] ?: $metric_rank[ $a['metric'] ] <=> $metric_rank[ $b['metric'] ];
		}
	);

	$covers = static function ( array $parent, array $child ) use ( $categories ) {
		if ( $parent['direction'] !== $child['direction'] || $parent['start'] > $child['end'] || $child['start'] > $parent['end'] ) {
			return false;
		}
		if ( 'store' === $parent['scope'] || ( $parent['scope'] === $child['scope'] && $parent['scope_id'] === $child['scope_id'] ) ) {
			return true;
		}
		return 'category' === $parent['scope'] && 'product' === $child['scope']
			&& isset( $categories[ $parent['scope_id'] ] ) && in_array( (int) $child['scope_id'], $categories[ $parent['scope_id'] ], true );
	};

	$kept = array();
	foreach ( $episodes as $episode ) {
		$episode['also'] = array();
		foreach ( $kept as $i => $parent ) {
			if ( $covers( $parent, $episode ) ) {
				$kept[ $i ]['also'][] = $episode;
				continue 2;
			}
		}
		$kept[] = $episode;
	}
	return $kept;
}

/**
 * Changes recorded around an episode, most relevant first: changes to the
 * same product (or a product in the same category), then promotions (bars,
 * banners, pages), then site-wide changes (plugins, theme, core).
 *
 * @param array $episode Episode with scope and dates.
 * @param int   $limit   Max changes.
 * @return array[] Journal rows, each with a 'rank'.
 */
function stwy_changes_around( array $episode, $limit = 5 ) {
	if ( ! function_exists( 'cljournal_query' ) ) {
		return array();
	}

	/**
	 * Filters how many days before an episode starts a change still counts as "around" it.
	 *
	 * @param int $days Default 3.
	 */
	$lead  = max( 0, (int) apply_filters( 'stwy_lookback_days', 3 ) );
	$after = get_gmt_from_date( stwy_day_add( $episode['start'], -$lead ) . ' 00:00:00' );
	$until = get_gmt_from_date( stwy_day_add( $episode['end'], 1 ) . ' 00:00:00' );
	$rows  = cljournal_query(
		array(
			'after'  => $after,
			'before' => $until,
			'limit'  => 300,
		)
	);

	$members = array();
	if ( 'category' === $episode['scope'] ) {
		$members = array_map( 'intval', (array) get_objects_in_term( (int) $episode['scope_id'], 'product_cat' ) );
	} elseif ( 'product' === $episode['scope'] ) {
		$members = array( (int) $episode['scope_id'] );
	}

	$ranked = array();
	foreach ( $rows as $row ) {
		$is_product_event = 'product' === $row['object_type'] && $row['object_id'];

		if ( $is_product_event ) {
			if ( 'store' === $episode['scope'] ) {
				$rank = 1;
			} elseif ( in_array( (int) $row['object_id'], $members, true ) ) {
				$rank = 0;
			} else {
				continue; // Another product's change says nothing about this one.
			}
		} elseif ( 'note' === $row['source'] || in_array( $row['source'], array( 'heralda', 'proofblocks' ), true ) || 'page' === $row['object_type'] ) {
			// A note is a person saying what happened off the site: as telling as a promotion change.
			$rank = 1;
		} else {
			$rank = 2;
		}
		$row['rank'] = $rank;
		$ranked[]    = $row;
	}

	usort(
		$ranked,
		static function ( $a, $b ) {
			return $a['rank'] <=> $b['rank'] ?: strcmp( $b['occurred_at'], $a['occurred_at'] );
		}
	);
	return array_slice( $ranked, 0, max( 1, (int) $limit ) );
}

/* ---------- wording ---------- */

/**
 * @param float $value Money.
 * @return string Plain text.
 */
function stwy_money( $value ) {
	return html_entity_decode( wp_strip_all_tags( wc_price( $value ) ), ENT_QUOTES, 'UTF-8' );
}

/**
 * @param array $episode Episode.
 * @return string What the episode is about, e.g. 'Whole store: revenue'.
 */
function stwy_episode_subject( array $episode ) {
	$metrics = array(
		'revenue' => __( 'revenue', 'storewhy' ),
		'views'   => __( 'product views', 'storewhy' ),
		'units'   => __( 'units sold', 'storewhy' ),
	);
	$metric = isset( $metrics[ $episode['metric'] ] ) ? $metrics[ $episode['metric'] ] : $episode['metric'];

	if ( 'store' === $episode['scope'] ) {
		/* translators: %s: metric name, e.g. "revenue". */
		return sprintf( __( 'Whole store: %s', 'storewhy' ), $metric );
	}
	if ( 'category' === $episode['scope'] ) {
		$term = get_term( (int) $episode['scope_id'], 'product_cat' );
		/* translators: 1: category name, 2: metric name. */
		return sprintf( __( 'Category "%1$s": %2$s', 'storewhy' ), $term && ! is_wp_error( $term ) ? $term->name : '#' . (int) $episode['scope_id'], $metric );
	}
	/* translators: 1: product name, 2: metric name. */
	return sprintf( __( '"%1$s": %2$s', 'storewhy' ), get_the_title( (int) $episode['scope_id'] ), $metric );
}

/**
 * @param array $episode Episode.
 * @return string e.g. "62% lower than usual for those weekdays (usually about $260 a day, this time about $98)."
 */
function stwy_episode_numbers( array $episode ) {
	$pct    = (int) round( abs( $episode['change'] ) * 100 );
	$fmt    = 'revenue' === $episode['metric'] ? 'stwy_money' : static function ( $v ) {
		return number_format_i18n( $v, $v < 10 ? 1 : 0 );
	};
	$usual  = call_user_func( $fmt, $episode['usual'] / $episode['days'] );
	$actual = call_user_func( $fmt, $episode['actual'] / $episode['days'] );

	if ( 'drop' === $episode['direction'] ) {
		/* translators: 1: percentage, 2: usual value per day, 3: actual value per day. */
		return sprintf( __( '%1$d%% lower than usual for those weekdays (usually about %2$s a day, this time about %3$s).', 'storewhy' ), $pct, $usual, $actual );
	}
	/* translators: 1: percentage, 2: usual value per day, 3: actual value per day. */
	return sprintf( __( '%1$d%% higher than usual for those weekdays (usually about %2$s a day, this time about %3$s).', 'storewhy' ), $pct, $usual, $actual );
}

/**
 * @param array $episode Episode.
 * @return string Date range.
 */
function stwy_episode_period( array $episode ) {
	$fmt   = get_option( 'date_format' );
	$start = wp_date( 'D, ' . $fmt, strtotime( $episode['start'] . ' 12:00:00' ) );
	if ( $episode['start'] === $episode['end'] ) {
		return $start;
	}
	$span = (int) round( ( strtotime( $episode['end'] . ' 12:00:00 UTC' ) - strtotime( $episode['start'] . ' 12:00:00 UTC' ) ) / DAY_IN_SECONDS ) + 1;
	/* translators: 1: first day, 2: last day, 3: number of days. */
	return sprintf( __( '%1$s – %2$s (%3$d days)', 'storewhy' ), $start, wp_date( 'D, ' . $fmt, strtotime( $episode['end'] . ' 12:00:00' ) ), $span );
}

/**
 * The templated "what changed nearby" sentence for an episode. Says what
 * happened at the same time, never that it caused the change.
 *
 * @param array   $episode Episode.
 * @param array[] $changes From stwy_changes_around().
 * @return string Plain text.
 */
function stwy_episode_nearby_text( array $episode, array $changes ) {
	if ( ! $changes ) {
		return __( 'No changes were recorded on the site around then. The reason may be outside the site: ads, email campaigns, a supplier, the season, a competitor.', 'storewhy' );
	}
	$same = array_filter(
		$changes,
		static function ( $row ) {
			return 0 === (int) $row['rank'];
		}
	);
	if ( $same ) {
		/* translators: %d: number of changes. */
		$text = sprintf( _n( '%d change to this same item was recorded around then.', '%d changes to this same item were recorded around then.', count( $same ), 'storewhy' ), count( $same ) );
	} else {
		/* translators: %d: number of changes. */
		$text = sprintf( _n( '%d change on the site was recorded around then.', '%d changes on the site were recorded around then.', count( $changes ), 'storewhy' ), count( $changes ) );
	}
	return $text . ' ' . __( 'They happened at the same time; that alone does not show they caused it.', 'storewhy' );
}

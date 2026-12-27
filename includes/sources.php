<?php
/**
 * Where buyers came from: revenue and orders per day and channel, taken
 * from the order attribution WooCommerce records at checkout. StoreWhy
 * tracks nothing itself; it only adds up what is already on the orders.
 *
 * Aggregates only: a channel, the name of the source (a site or a campaign
 * source such as "google" or "newsletter") and two numbers. A day that has
 * been counted always has a row for channel 'all', so a day without orders
 * can be told from a day not counted yet.
 *
 * @package StoreWhy
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

define( 'STWY_SOURCES_JOB', 'stwy_collect_sources' );

/**
 * @return string Table name.
 */
function stwy_sources_table() {
	global $wpdb;
	return $wpdb->prefix . 'stwy_sources';
}

/**
 * @return array<string, string> Channel => label, in display order.
 */
function stwy_channels() {
	return array(
		'search'   => __( 'Search engines', 'storewhy' ),
		'direct'   => __( 'Direct', 'storewhy' ),
		'email'    => __( 'Email', 'storewhy' ),
		'ads'      => __( 'Ads', 'storewhy' ),
		'social'   => __( 'Social networks', 'storewhy' ),
		'ai'       => __( 'AI assistants', 'storewhy' ),
		'referral' => __( 'Other websites', 'storewhy' ),
		'campaign' => __( 'Other campaigns', 'storewhy' ),
		'app'      => __( 'Mobile app', 'storewhy' ),
		'staff'    => __( 'Entered by staff', 'storewhy' ),
		'unknown'  => __( 'Not recorded', 'storewhy' ),
	);
}

/**
 * @param string $name     Host or source name, lower case.
 * @param string $networks Regular expression alternatives.
 * @return bool Whether it is one of them, as a whole word: "x.com" but not "netflix.com".
 */
function stwy_source_is( $name, $networks ) {
	return 1 === preg_match( '/(?:^|[.\/ _-])(?:' . $networks . ')(?:$|[.\/ _-])/', $name );
}

/**
 * Sorts an order's attribution into a channel.
 *
 * @param string $type   WooCommerce's source type: typein, organic, referral, utm, admin, pos, mobile_app.
 * @param string $source Source, e.g. "google" or "example.com".
 * @param string $medium Campaign medium, e.g. "cpc" or "email".
 * @return string Key of stwy_channels().
 */
function stwy_channel_for( $type, $source, $medium ) {
	$source = strtolower( trim( $source ) );
	$medium = strtolower( trim( $medium ) );
	$social = 'facebook|fb|instagram|ig|tiktok|pinterest|twitter|x\.com|t\.co|linkedin|lnkd|reddit|youtube|threads|snapchat|vk|telegram|t\.me|whatsapp|bsky|mastodon';
	$ai     = 'chatgpt|openai|perplexity|claude|gemini|copilot|deepseek|mistral|grok';

	switch ( $type ) {
		case 'typein':
			return 'direct';
		case 'organic':
			return stwy_source_is( $source, $ai ) ? 'ai' : 'search';
		case 'admin':
		case 'pos':
			return 'staff';
		case 'mobile_app':
			return 'app';
		case 'referral':
			if ( stwy_source_is( $source, $ai ) ) {
				return 'ai';
			}
			if ( stwy_source_is( $source, 'mail|webmail|outlook' ) ) {
				return 'email';
			}
			return stwy_source_is( $source, $social ) ? 'social' : 'referral';
		case 'utm':
			if ( preg_match( '/^(e-?mail|newsletter|mail)/', $medium ) || preg_match( '/(newsletter|mailchimp|klaviyo|mailpoet|brevo|omnisend)/', $source ) ) {
				return 'email';
			}
			if ( preg_match( '/^(cpc|ppc|cpm|cpa|cpv|display|banner|retargeting|shopping|ads?)$|paid/', $medium ) ) {
				return 'ads';
			}
			if ( stwy_source_is( $source, $ai ) ) {
				return 'ai';
			}
			if ( false !== strpos( $medium, 'social' ) || stwy_source_is( $source, $social ) ) {
				return 'social';
			}
			if ( 'organic' === $medium ) {
				return 'search';
			}
			return in_array( $medium, array( 'referral', 'affiliate' ), true ) ? 'referral' : 'campaign';
	}
	return 'unknown';
}

/**
 * @param WC_Order $order Order.
 * @return array{0: string, 1: string} Channel and source name.
 */
function stwy_order_source( $order ) {
	// The same filter WooCommerce uses for the name of these fields.
	$prefix = '_' . trim( (string) apply_filters( 'wc_order_attribution_tracking_field_prefix', 'wc_order_attribution_' ), '_' ) . '_'; // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- WooCommerce's hook.
	$type   = (string) $order->get_meta( $prefix . 'source_type' );
	$source = (string) $order->get_meta( $prefix . 'utm_source' );
	$medium = (string) $order->get_meta( $prefix . 'utm_medium' );

	/**
	 * Filters the channel an order is counted in.
	 *
	 * @param string   $channel Key of stwy_channels().
	 * @param WC_Order $order   Order.
	 */
	$channel = (string) apply_filters( 'stwy_order_channel', stwy_channel_for( $type, $source, $medium ), $order );
	$channel = isset( stwy_channels()[ $channel ] ) ? $channel : 'unknown';

	// The name adds nothing where the channel says it all.
	if ( in_array( $channel, array( 'direct', 'staff', 'app', 'unknown' ), true ) ) {
		return array( $channel, '' );
	}
	$source = strtolower( trim( sanitize_text_field( $source ), " ()\t" ) );
	$source = preg_replace( '/^www\./', '', $source );
	// An address in a campaign link would be personal data.
	if ( false !== strpos( $source, '@' ) ) {
		$source = '';
	}
	return array( $channel, mb_substr( $source, 0, 60 ) );
}

/**
 * Saves the per-source numbers of one day, replacing what was there.
 *
 * @param string  $day     'Y-m-d'.
 * @param array[] $sources Channel => source name => array( orders, revenue ).
 */
function stwy_save_sources( $day, array $sources ) {
	global $wpdb;
	$table = stwy_sources_table();
	$rows  = array();
	$all   = array( 0, 0.0 );

	foreach ( $sources as $channel => $names ) {
		uasort(
			$names,
			static function ( $a, $b ) {
				return $b[1] <=> $a[1];
			}
		);
		$n = 0;
		foreach ( $names as $name => $numbers ) {
			$all[0] += $numbers[0];
			$all[1] += $numbers[1];
			// Campaign names come from links anyone can make up: keep the table small.
			$name = ++$n > 20 ? '' : (string) $name;
			$key  = $channel . '|' . $name;
			if ( ! isset( $rows[ $key ] ) ) {
				$rows[ $key ] = array( $channel, $name, 0, 0.0 );
			}
			$rows[ $key ][2] += $numbers[0];
			$rows[ $key ][3] += $numbers[1];
		}
	}
	$rows['all'] = array( 'all', '', $all[0], $all[1] );

	// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- own aggregate table.
	$wpdb->query( $wpdb->prepare( 'DELETE FROM %i WHERE day = %s', $table, $day ) );
	foreach ( $rows as $row ) {
		$wpdb->query( $wpdb->prepare( 'REPLACE INTO %i (day, channel, source, orders, revenue) VALUES (%s, %s, %s, %d, %f)', $table, $day, $row[0], $row[1], $row[2], round( $row[3], 4 ) ) );
	}
	// phpcs:enable
}

/**
 * Background job: counts only the sources of one day, and leaves the other
 * numbers of days gone by as they are.
 *
 * @param string $day 'Y-m-d'.
 */
function stwy_collect_sources_job( $day ) {
	stwy_collect_day( $day, true );
}
add_action( STWY_SOURCES_JOB, 'stwy_collect_sources_job' );

/**
 * Fills in the sources of the last 60 days once: the 30 on the dashboard
 * and what they are compared with.
 */
function stwy_backfill_sources() {
	if ( get_option( 'stwy_sources_backfilled' ) || ! function_exists( 'as_enqueue_async_action' ) || (int) get_option( 'stwy_db_version', 0 ) < 2 ) {
		return;
	}
	for ( $i = 0; $i < 60; $i++ ) {
		as_enqueue_async_action( STWY_SOURCES_JOB, array( wp_date( 'Y-m-d', time() - $i * DAY_IN_SECONDS ) ), STWY_AS_GROUP );
	}
	update_option( 'stwy_sources_backfilled', time(), false );
}
add_action( 'admin_init', 'stwy_backfill_sources' );

/* ---------- reading ---------- */

/**
 * @param string $from 'Y-m-d'.
 * @param string $to   'Y-m-d', inclusive.
 * @return array<string, array<string, array{orders: int, revenue: float}>> Day => channel ('all' included) => numbers. Only counted days.
 */
function stwy_source_days( $from, $to ) {
	global $wpdb;
	// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- own aggregate table.
	$rows = (array) $wpdb->get_results( $wpdb->prepare( 'SELECT day, channel, SUM(orders) AS orders, SUM(revenue) AS revenue FROM %i WHERE day BETWEEN %s AND %s GROUP BY day, channel', stwy_sources_table(), $from, $to ), ARRAY_A );
	$out  = array();
	foreach ( $rows as $row ) {
		$out[ $row['day'] ][ $row['channel'] ] = array(
			'orders'  => (int) $row['orders'],
			'revenue' => (float) $row['revenue'],
		);
	}
	return $out;
}

/**
 * @param string $from  'Y-m-d'.
 * @param string $to    'Y-m-d', inclusive.
 * @param int    $limit Names per channel.
 * @return array<string, string[]> Channel => names of its biggest sources.
 */
function stwy_source_names( $from, $to, $limit = 3 ) {
	global $wpdb;
	// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- own aggregate table.
	$rows = (array) $wpdb->get_results( $wpdb->prepare( "SELECT channel, source, SUM(revenue) AS revenue FROM %i WHERE day BETWEEN %s AND %s AND source <> '' GROUP BY channel, source ORDER BY revenue DESC", stwy_sources_table(), $from, $to ), ARRAY_A );
	$out  = array();
	foreach ( $rows as $row ) {
		if ( ! isset( $out[ $row['channel'] ] ) || count( $out[ $row['channel'] ] ) < $limit ) {
			$out[ $row['channel'] ][] = $row['source'];
		}
	}
	return $out;
}

/**
 * Revenue of a few days per channel, next to the usual level: for each day
 * the median of the same weekday over the four weeks before, added up.
 *
 * @param string $from 'Y-m-d'.
 * @param string $to   'Y-m-d', inclusive.
 * @return array<string, array{actual: float, usual: float|null, orders: int}>|null Channel => numbers, biggest first.
 *         'usual' is null when fewer than two earlier weeks are counted. Null when the days themselves are not counted.
 */
function stwy_source_comparison( $from, $to ) {
	$rows     = stwy_source_days( stwy_day_add( $from, -28 ), $to );
	$days     = stwy_day_list( $from, $to );
	$start    = stwy_data_start();
	$out      = array();
	$has_past = true;

	foreach ( $days as $day ) {
		if ( ! isset( $rows[ $day ] ) ) {
			return null;
		}
		$past = array();
		foreach ( array( 7, 14, 21, 28 ) as $back ) {
			$before = stwy_day_add( $day, -$back );
			if ( isset( $rows[ $before ] ) && $start && $before >= $start ) {
				$past[] = $rows[ $before ];
			}
		}
		$has_past = $has_past && count( $past ) >= 2;

		foreach ( array_keys( stwy_channels() ) as $channel ) {
			$usual = $past ? stwy_median(
				array_map(
					static function ( $row ) use ( $channel ) {
						return isset( $row[ $channel ] ) ? $row[ $channel ]['revenue'] : 0.0;
					},
					$past
				)
			) : 0.0;
			if ( ! isset( $out[ $channel ] ) ) {
				$out[ $channel ] = array(
					'actual' => 0.0,
					'usual'  => 0.0,
					'orders' => 0,
				);
			}
			$out[ $channel ]['usual'] += $usual;
			if ( isset( $rows[ $day ][ $channel ] ) ) {
				$out[ $channel ]['actual'] += $rows[ $day ][ $channel ]['revenue'];
				$out[ $channel ]['orders'] += $rows[ $day ][ $channel ]['orders'];
			}
		}
	}

	foreach ( $out as $channel => $numbers ) {
		if ( ! $numbers['orders'] && $numbers['usual'] <= 0 ) {
			unset( $out[ $channel ] );
		} elseif ( ! $has_past ) {
			$out[ $channel ]['usual'] = null;
		}
	}
	uasort(
		$out,
		static function ( $a, $b ) {
			return $b['actual'] <=> $a['actual'] ? $b['actual'] <=> $a['actual'] : $b['usual'] <=> $a['usual'];
		}
	);
	return $out;
}

/**
 * Says which channel most of an episode's difference is in. Only for
 * revenue of the whole store: sources are not counted per product.
 *
 * @param array $episode Episode.
 * @return string Plain text, '' when it can't be said.
 */
function stwy_episode_source_text( array $episode ) {
	if ( 'store' !== $episode['scope'] || 'revenue' !== $episode['metric'] ) {
		return '';
	}
	$channels = stwy_source_comparison( $episode['start'], $episode['end'] );
	if ( ! $channels || null === reset( $channels )['usual'] ) {
		return '';
	}
	// Sources nobody recorded can't point anywhere.
	$sum     = array_sum( wp_list_pluck( $channels, 'actual' ) ) + array_sum( wp_list_pluck( $channels, 'usual' ) );
	$unknown = isset( $channels['unknown'] ) ? $channels['unknown']['actual'] + $channels['unknown']['usual'] : 0;
	if ( $sum <= 0 || $unknown / $sum > 0.5 ) {
		return '';
	}

	$sign  = 'drop' === $episode['direction'] ? -1 : 1;
	$moved = array();
	foreach ( $channels as $channel => $numbers ) {
		$difference = $sign * ( $numbers['actual'] - $numbers['usual'] );
		if ( $difference > 0 ) {
			$moved[ $channel ] = $difference;
		}
	}
	if ( ! $moved ) {
		return '';
	}
	arsort( $moved );
	$channel = (string) key( $moved );
	$share   = reset( $moved ) / array_sum( $moved );
	$labels  = stwy_channels();
	$days    = count( stwy_day_list( $episode['start'], $episode['end'] ) );

	if ( $share < 0.6 || 'unknown' === $channel ) {
		return count( $moved ) > 1 ? __( 'Buyers from several sources moved together, not only one.', 'storewhy' ) : '';
	}
	return sprintf(
		/* translators: 1: percentage, 2: source, e.g. "Search engines", 3: usual revenue per day, 4: actual revenue per day. */
		__( 'About %1$d%% of the difference is in orders from one source, %2$s: usually about %3$s a day, this time about %4$s.', 'storewhy' ),
		(int) round( 100 * $share ),
		$labels[ $channel ],
		stwy_money( $channels[ $channel ]['usual'] / $days ),
		stwy_money( $channels[ $channel ]['actual'] / $days )
	);
}

/* ---------- screens ---------- */

/**
 * @param float $actual Value.
 * @param float $usual  What to compare with.
 * @return string e.g. "+12%", "new" or "—".
 */
function stwy_change_text( $actual, $usual ) {
	if ( $usual <= 0 ) {
		return $actual > 0 ? __( 'new', 'storewhy' ) : '—';
	}
	$pct = (int) round( ( $actual / $usual - 1 ) * 100 );
	return ( $pct > 0 ? '+' : ( $pct < 0 ? '−' : '' ) ) . number_format_i18n( abs( $pct ) ) . '%';
}

/**
 * Bars of one channel, one per day. Every channel uses the same scale, so
 * the rows can be compared with each other.
 *
 * @param array<string, float|null> $values Day => revenue, null for a day not counted yet. Oldest first.
 * @param float                     $max    Top of the scale.
 * @param string                    $label  Text alternative.
 */
function stwy_render_source_bars( array $values, $max, $label ) {
	$height = 32;
	$step   = 8;
	printf( '<svg class="stwy-source-bars" role="img" aria-label="%1$s" viewBox="0 0 %2$d %3$d" width="%2$d" height="%3$d">', esc_attr( $label ), (int) ( count( $values ) * $step ), (int) $height + 1 );
	$i = 0;
	foreach ( $values as $day => $value ) {
		$x    = $i++ * $step;
		$date = wp_date( 'D, ' . get_option( 'date_format' ), strtotime( $day . ' 12:00:00' ) );
		echo '<g class="stwy-day"><title>' . esc_html( $date . ': ' . ( null === $value ? __( 'not counted yet', 'storewhy' ) : stwy_money( $value ) ) ) . '</title>';
		printf( '<rect class="stwy-hit" x="%1$d" y="0" width="%2$d" height="%3$d"></rect>', (int) $x, (int) $step, (int) $height );
		if ( $value > 0 && $max > 0 ) {
			$bar = max( 1, $height * $value / $max );
			printf( '<path class="stwy-bar" d="%s"></path>', esc_attr( stwy_bar_path( $x + 1, $height - $bar, $step - 2, $height ) ) );
		}
		echo '</g>';
	}
	printf( '<line class="stwy-axis" x1="0" x2="%1$d" y1="%2$s" y2="%2$s"></line></svg>', (int) ( count( $values ) * $step ), esc_attr( (string) ( $height + 0.5 ) ) );
}

/**
 * Why everything is "Not recorded", when that's a setting.
 */
function stwy_render_attribution_hint() {
	if ( 'no' === get_option( 'woocommerce_feature_order_attribution_enabled', 'yes' ) ) {
		echo '<p>' . esc_html__( 'Order attribution is off in WooCommerce, so new orders don\'t say where the buyer came from. You can turn it on under WooCommerce > Settings > Advanced > Features.', 'storewhy' ) . '</p>';
	}
}

/**
 * "Where buyers came from" on the dashboard: the last 30 days against the
 * 30 before.
 */
function stwy_render_sources() {
	$today  = wp_date( 'Y-m-d' );
	$from   = stwy_day_add( $today, -29 );
	$before = stwy_day_add( $from, -30 );
	$rows   = stwy_source_days( $before, $today );
	$days   = stwy_day_list( $from, $today );
	$names  = stwy_source_names( $from, $today );
	// The 30 days before are only worth comparing with when all of them are counted.
	$past     = array_intersect_key( $rows, array_flip( stwy_day_list( $before, stwy_day_add( $from, -1 ) ) ) );
	$start    = stwy_data_start();
	$has_past = 30 === count( $past ) && $start && $start <= $before;

	$channels = array();
	foreach ( stwy_channels() as $channel => $label ) {
		$row = array(
			'label'   => $label,
			'days'    => array(),
			'revenue' => 0.0,
			'orders'  => 0,
			'before'  => 0.0,
		);
		foreach ( $days as $day ) {
			$numbers             = isset( $rows[ $day ][ $channel ] ) ? $rows[ $day ][ $channel ] : array(
				'orders'  => 0,
				'revenue' => 0.0,
			);
			$row['days'][ $day ] = isset( $rows[ $day ] ) ? $numbers['revenue'] : null;
			$row['revenue']     += $numbers['revenue'];
			$row['orders']      += $numbers['orders'];
		}
		foreach ( $past as $numbers ) {
			$row['before'] += isset( $numbers[ $channel ] ) ? $numbers[ $channel ]['revenue'] : 0;
		}
		if ( $row['orders'] || ( $has_past && $row['before'] > 0 ) ) {
			$channels[ $channel ] = $row;
		}
	}
	uasort(
		$channels,
		static function ( $a, $b ) {
			return $b['revenue'] <=> $a['revenue'];
		}
	);
	?>
	<h2 id="stwy-sources"><?php esc_html_e( 'Where buyers came from', 'storewhy' ); ?></h2>
	<p class="description"><?php esc_html_e( 'Revenue by source over the last 30 days, from the order attribution WooCommerce records at checkout. When a drop is in one source only, look there first: a paused ad, a newsletter that did not go out, a lost search position.', 'storewhy' ); ?></p>
	<?php stwy_render_attribution_hint(); ?>
	<?php if ( ! $channels ) : ?>
		<p><?php esc_html_e( 'No orders have been counted by source yet. This runs in the background and takes a few minutes the first time.', 'storewhy' ); ?></p>
		<?php return; ?>
	<?php endif; ?>
	<?php
	$total = array_sum( wp_list_pluck( $channels, 'revenue' ) );
	$max   = 0;
	foreach ( $channels as $row ) {
		$max = max( $max, max( array_map( 'floatval', $row['days'] ) ) );
	}
	?>
	<table class="widefat striped stwy-sources">
		<thead>
			<tr>
				<th scope="col"><?php esc_html_e( 'Source', 'storewhy' ); ?></th>
				<th scope="col"><?php esc_html_e( 'Revenue per day', 'storewhy' ); ?></th>
				<th scope="col" class="num"><?php esc_html_e( 'Orders', 'storewhy' ); ?></th>
				<th scope="col" class="num"><?php esc_html_e( 'Revenue', 'storewhy' ); ?></th>
				<th scope="col" class="num"><?php esc_html_e( 'Share', 'storewhy' ); ?></th>
				<th scope="col" class="num"><?php esc_html_e( '30 days before', 'storewhy' ); ?></th>
				<th scope="col" class="num"><?php esc_html_e( 'Change', 'storewhy' ); ?></th>
			</tr>
		</thead>
		<tbody>
			<?php foreach ( $channels as $channel => $row ) : ?>
				<tr>
					<th scope="row">
						<?php echo esc_html( $row['label'] ); ?>
						<?php if ( ! empty( $names[ $channel ] ) ) : ?>
							<br /><span class="stwy-muted"><?php echo esc_html( implode( ', ', $names[ $channel ] ) ); ?></span>
						<?php endif; ?>
					</th>
					<td>
						<?php
						/* translators: 1: source, e.g. "Search engines", 2: highest revenue on one day. */
						stwy_render_source_bars( $row['days'], $max, sprintf( __( '%1$s, revenue per day; highest day %2$s', 'storewhy' ), $row['label'], stwy_money( max( array_map( 'floatval', $row['days'] ) ) ) ) );
						?>
					</td>
					<td class="num"><?php echo esc_html( number_format_i18n( $row['orders'] ) ); ?></td>
					<td class="num"><?php echo esc_html( stwy_money( $row['revenue'] ) ); ?></td>
					<td class="num"><?php echo esc_html( $total > 0 ? number_format_i18n( 100 * $row['revenue'] / $total ) . '%' : '—' ); ?></td>
					<td class="num"><?php echo esc_html( $has_past ? stwy_money( $row['before'] ) : '—' ); ?></td>
					<td class="num"><?php echo esc_html( $has_past ? stwy_change_text( $row['revenue'], $row['before'] ) : '—' ); ?></td>
				</tr>
			<?php endforeach; ?>
		</tbody>
	</table>
	<p class="description">
		<?php
		/* translators: %s: revenue. */
		echo esc_html( sprintf( __( 'All bars share one scale; the tallest is %s.', 'storewhy' ), stwy_money( $max ) ) );
		if ( ! $has_past ) {
			echo ' ' . esc_html__( 'The comparison appears once the 30 days before have been counted.', 'storewhy' );
		}
		if ( isset( $channels['unknown'] ) ) {
			echo ' ' . esc_html__( '"Not recorded" are orders without attribution: placed before WooCommerce 8.5 or while it was off, imported, or from buyers whose browser blocked it.', 'storewhy' );
		}
		?>
	</p>
	<?php
}

/**
 * The same on the page of one day, against the usual level for that weekday.
 *
 * @param string $day 'Y-m-d'.
 */
function stwy_render_day_sources( $day ) {
	$channels = stwy_source_comparison( $day, $day );
	$labels   = stwy_channels();
	?>
	<h2><?php esc_html_e( 'Where buyers came from', 'storewhy' ); ?></h2>
	<?php if ( null === $channels ) : ?>
		<p><?php esc_html_e( 'The orders of this day have not been counted by source.', 'storewhy' ); ?></p>
		<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
			<input type="hidden" name="action" value="stwy_count_sources" />
			<input type="hidden" name="day" value="<?php echo esc_attr( $day ); ?>" />
			<?php wp_nonce_field( 'stwy_count_sources' ); ?>
			<?php submit_button( __( 'Count this day and the four weeks before', 'storewhy' ), 'secondary', 'submit', false ); ?>
		</form>
	<?php elseif ( ! $channels ) : ?>
		<p><?php esc_html_e( 'No orders that day.', 'storewhy' ); ?></p>
	<?php else : ?>
		<?php $names = stwy_source_names( $day, $day, 5 ); ?>
		<table class="widefat striped stwy-sources">
			<thead>
				<tr>
					<th scope="col"><?php esc_html_e( 'Source', 'storewhy' ); ?></th>
					<th scope="col" class="num"><?php esc_html_e( 'Orders', 'storewhy' ); ?></th>
					<th scope="col" class="num"><?php esc_html_e( 'Revenue', 'storewhy' ); ?></th>
					<th scope="col" class="num"><?php esc_html_e( 'Usual for that weekday', 'storewhy' ); ?></th>
				</tr>
			</thead>
			<tbody>
				<?php foreach ( $channels as $channel => $row ) : ?>
					<tr>
						<th scope="row">
							<?php echo esc_html( $labels[ $channel ] ); ?>
							<?php if ( ! empty( $names[ $channel ] ) ) : ?>
								<br /><span class="stwy-muted"><?php echo esc_html( implode( ', ', $names[ $channel ] ) ); ?></span>
							<?php endif; ?>
						</th>
						<td class="num"><?php echo esc_html( number_format_i18n( $row['orders'] ) ); ?></td>
						<td class="num"><?php echo esc_html( stwy_money( $row['actual'] ) ); ?></td>
						<td class="num"><?php echo esc_html( null === $row['usual'] ? '—' : stwy_money( $row['usual'] ) ); ?></td>
					</tr>
				<?php endforeach; ?>
			</tbody>
		</table>
	<?php endif; ?>
	<?php
}

/**
 * Counts the sources of one day and of the days it is compared with, right
 * away: five days' orders are read in one go.
 */
function stwy_handle_count_sources() {
	if ( ! current_user_can( 'manage_woocommerce' ) ) {
		wp_die( esc_html__( 'You are not allowed to do this.', 'storewhy' ) );
	}
	check_admin_referer( 'stwy_count_sources' );
	$day = isset( $_POST['day'] ) ? sanitize_text_field( wp_unslash( $_POST['day'] ) ) : '';
	if ( ! stwy_is_valid_day( $day ) || $day > wp_date( 'Y-m-d' ) ) {
		wp_safe_redirect( admin_url( 'admin.php?page=storewhy' ) );
		exit;
	}
	foreach ( array( 0, 7, 14, 21, 28 ) as $back ) {
		stwy_collect_day( stwy_day_add( $day, -$back ), true );
	}
	wp_safe_redirect( stwy_day_url( $day ) );
	exit;
}
add_action( 'admin_post_stwy_count_sources', 'stwy_handle_count_sources' );

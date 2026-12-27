<?php
/**
 * "What happened on this day?": one day's numbers against the usual level
 * for that weekday, everything that changed on the site that day and in the
 * days before, notes, and the day's best sellers. Opened from the day table,
 * an episode card or the date picker on the dashboard.
 *
 * @package StoreWhy
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * @return array<string, string> Metric => label, in display order.
 */
function stwy_day_metrics() {
	return array(
		'revenue'     => __( 'Revenue', 'storewhy' ),
		'orders'      => __( 'Orders', 'storewhy' ),
		'units'       => __( 'Items sold', 'storewhy' ),
		'views'       => __( 'Product views', 'storewhy' ),
		'add_to_cart' => __( 'Add to cart', 'storewhy' ),
	);
}

/**
 * One day against the median of the same weekday over the four weeks
 * before it (only weeks StoreWhy has data for).
 *
 * @param string $day 'Y-m-d'.
 * @return array<string, array{actual: float, usual: float|null, change: float|null, verdict: string}>
 *         verdict: 'above', 'below', 'usual' or 'unknown' (not enough to compare).
 */
function stwy_day_comparison( $day ) {
	$start = stwy_data_start();
	$rows  = stwy_store_rows( stwy_day_add( $day, -28 ), $day );
	$today = isset( $rows[ $day ] ) ? $rows[ $day ] : array();
	$mins  = stwy_min_baselines();
	$sigma = stwy_min_sigma();

	$history = array();
	for ( $week = 1; $week <= 4; $week++ ) {
		$past = stwy_day_add( $day, -7 * $week );
		if ( $start && $past >= $start ) {
			$history[] = isset( $rows[ $past ] ) ? $rows[ $past ] : array();
		}
	}

	$usual_orders = 0.0;
	if ( $history ) {
		$usual_orders = stwy_median(
			array_map(
				static function ( $row ) {
					return (float) ( $row['orders'] ?? 0 );
				},
				$history
			)
		);
	}
	$out = array();

	foreach ( array_keys( stwy_day_metrics() ) as $metric ) {
		$actual = (float) ( $today[ $metric ] ?? 0 );
		if ( count( $history ) < 2 ) {
			$out[ $metric ] = array(
				'actual'  => $actual,
				'usual'   => null,
				'change'  => null,
				'verdict' => 'unknown',
			);
			continue;
		}

		$usual = stwy_median(
			array_map(
				static function ( $row ) use ( $metric ) {
					return (float) ( $row[ $metric ] ?? 0 );
				},
				$history
			)
		);

		// Too little to judge: sales metrics need the usual number of orders, views their own minimum.
		$volume_ok = 'views' === $metric || 'add_to_cart' === $metric
			? $usual >= (float) ( $mins['store_views'] ?? 30 ) * ( 'add_to_cart' === $metric ? 0.1 : 1 )
			: $usual_orders >= (float) ( $mins['store_orders'] ?? 3 );

		$change  = $usual > 0 ? $actual / $usual - 1 : null;
		$verdict = 'unknown';
		if ( $volume_ok && null !== $change ) {
			$threshold = stwy_anomaly_threshold( 'views' === $metric || 'add_to_cart' === $metric ? 'views' : 'revenue' );
			// Counts move by about the square root of their level on their own. Revenue
			// moves with its orders, so its noise is that of the order count times the usual order value.
			$noise    = 'revenue' === $metric
				? sqrt( max( 1.0, $usual_orders ) ) * ( $usual / max( 1.0, $usual_orders ) )
				: sqrt( max( 1.0, $usual ) );
			$noise_ok = abs( $actual - $usual ) >= $sigma * $noise;
			if ( abs( $change ) >= $threshold && $noise_ok ) {
				$verdict = $change > 0 ? 'above' : 'below';
			} else {
				$verdict = 'usual';
			}
		}

		$out[ $metric ] = array(
			'actual'  => $actual,
			'usual'   => $usual,
			'change'  => $change,
			'verdict' => $verdict,
		);
	}

	return $out;
}

/**
 * @param string $metric Metric.
 * @param float  $value  Value.
 * @return string Plain text.
 */
function stwy_format_metric( $metric, $value ) {
	return 'revenue' === $metric ? stwy_money( $value ) : number_format_i18n( (int) round( $value ) );
}

/**
 * @param string $day 'Y-m-d'.
 * @param int    $limit Max products.
 * @return array[] Product rows of that day, best sellers first.
 */
function stwy_day_products( $day, $limit = 10 ) {
	global $wpdb;
	// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- own aggregate table.
	return (array) $wpdb->get_results( $wpdb->prepare( 'SELECT product_id, orders, units, revenue, views, add_to_cart FROM %i WHERE day = %s AND product_id > 0 AND ( units > 0 OR views > 0 OR add_to_cart > 0 ) ORDER BY revenue DESC, units DESC, views DESC LIMIT %d', stwy_table(), $day, max( 1, (int) $limit ) ), ARRAY_A );
}

/**
 * Journal events of a day range, notes left out (they have their own list).
 *
 * @param string $from 'Y-m-d', inclusive.
 * @param string $to   'Y-m-d', inclusive.
 * @return array[]
 */
function stwy_day_events( $from, $to ) {
	if ( ! function_exists( 'cljournal_query' ) ) {
		return array();
	}
	$rows = cljournal_query(
		array(
			'after'  => get_gmt_from_date( $from . ' 00:00:00' ),
			'before' => get_gmt_from_date( stwy_day_add( $to, 1 ) . ' 00:00:00' ),
			'limit'  => 200,
		)
	);
	return array_values(
		array_filter(
			$rows,
			static function ( $row ) {
				return 'note' !== $row['source'];
			}
		)
	);
}

/**
 * @param string $day 'Y-m-d'.
 * @return string Link to the day page.
 */
function stwy_day_url( $day ) {
	return add_query_arg(
		array(
			'page' => 'storewhy',
			'day'  => $day,
		),
		admin_url( 'admin.php' )
	);
}

/**
 * @param array[] $events Journal rows.
 */
function stwy_render_event_list( array $events ) {
	echo '<ul class="stwy-event-list">';
	foreach ( $events as $event ) {
		echo '<li><span class="stwy-event-when">' . esc_html( get_date_from_gmt( $event['occurred_at'], 'D ' . get_option( 'time_format' ) ) ) . '</span> ' . esc_html( stwy_describe_event( $event ) );
		/**
		 * Fires after the text of a change, in the list on the day page and on
		 * the episode cards (StoreWhy Pro adds "Put it back" here).
		 *
		 * @param array $event Journal row.
		 */
		do_action( 'stwy_event_after', $event );
		echo '</li>';
	}
	echo '</ul>';
}

/**
 * Renders the day page.
 *
 * @param string $day 'Y-m-d'.
 */
function stwy_render_day_page( $day ) {
	$today      = wp_date( 'Y-m-d' );
	$timestamp  = strtotime( $day . ' 12:00:00' );
	$comparison = stwy_day_comparison( $day );
	$metrics    = stwy_day_metrics();
	$lead       = max( 0, (int) apply_filters( 'stwy_lookback_days', 3 ) ); // Documented in anomalies.php.
	$events     = stwy_day_events( $day, $day );
	$before     = $lead ? stwy_day_events( stwy_day_add( $day, -$lead ), stwy_day_add( $day, -1 ) ) : array();
	$notes      = stwy_notes_between( stwy_day_add( $day, -$lead ), $day );
	$products   = stwy_day_products( $day );
	$weekday    = wp_date( 'l', $timestamp );
	?>
	<div class="wrap stwy-wrap stwy-day-page">
		<p class="stwy-back"><a href="<?php echo esc_url( admin_url( 'admin.php?page=storewhy' ) ); ?>"><?php esc_html_e( '← StoreWhy dashboard', 'storewhy' ); ?></a></p>
		<h1>
			<?php
			/* translators: %s: date, e.g. "Wednesday, 3 December 2026". */
			echo esc_html( sprintf( __( 'What happened on %s?', 'storewhy' ), wp_date( 'l, ' . get_option( 'date_format' ), $timestamp ) ) );
			?>
		</h1>
		<?php stwy_render_note_notice(); ?>

		<nav class="stwy-day-nav" aria-label="<?php esc_attr_e( 'Other days', 'storewhy' ); ?>">
			<a href="<?php echo esc_url( stwy_day_url( stwy_day_add( $day, -1 ) ) ); ?>"><?php esc_html_e( '← Previous day', 'storewhy' ); ?></a>
			<?php if ( $day < $today ) : ?>
				<a href="<?php echo esc_url( stwy_day_url( stwy_day_add( $day, 1 ) ) ); ?>"><?php esc_html_e( 'Next day →', 'storewhy' ); ?></a>
			<?php endif; ?>
			<form method="get" action="<?php echo esc_url( admin_url( 'admin.php' ) ); ?>">
				<input type="hidden" name="page" value="storewhy" />
				<label for="stwy-day-pick"><?php esc_html_e( 'Go to', 'storewhy' ); ?></label>
				<input type="date" id="stwy-day-pick" name="day" value="<?php echo esc_attr( $day ); ?>" max="<?php echo esc_attr( $today ); ?>" />
				<?php submit_button( __( 'Show', 'storewhy' ), 'secondary', '', false ); ?>
			</form>
		</nav>

		<?php if ( $day === $today ) : ?>
			<p class="description"><?php esc_html_e( 'Today is not over yet, so its numbers are still growing.', 'storewhy' ); ?></p>
		<?php endif; ?>

		<h2><?php esc_html_e( 'The numbers', 'storewhy' ); ?></h2>
		<p class="description">
			<?php
			/* translators: %s: weekday, e.g. "Wednesday". */
			echo esc_html( sprintf( __( 'Compared with the usual %s: the median of the same weekday over the four weeks before.', 'storewhy' ), $weekday ) );
			?>
		</p>
		<div class="stwy-day-cards">
			<?php foreach ( $metrics as $metric => $label ) : ?>
				<?php $c = $comparison[ $metric ]; ?>
				<div class="stwy-day-card stwy-verdict-<?php echo esc_attr( $c['verdict'] ); ?>">
					<span class="stwy-day-label"><?php echo esc_html( $label ); ?></span>
					<span class="stwy-day-value"><?php echo esc_html( stwy_format_metric( $metric, $c['actual'] ) ); ?></span>
					<span class="stwy-day-usual">
						<?php
						if ( null === $c['usual'] ) {
							esc_html_e( 'Not enough history to compare yet.', 'storewhy' );
						} else {
							/* translators: %s: usual value. */
							echo esc_html( sprintf( __( 'Usually about %s', 'storewhy' ), stwy_format_metric( $metric, $c['usual'] ) ) );
						}
						?>
					</span>
					<?php if ( 'above' === $c['verdict'] || 'below' === $c['verdict'] ) : ?>
						<span class="stwy-day-verdict">
							<?php
							$pct = (int) round( abs( $c['change'] ) * 100 );
							echo esc_html(
								'above' === $c['verdict']
									/* translators: %d: percentage. */
									? sprintf( __( '▲ %d%% above usual', 'storewhy' ), $pct )
									/* translators: %d: percentage. */
									: sprintf( __( '▼ %d%% below usual', 'storewhy' ), $pct )
							);
							?>
						</span>
					<?php elseif ( 'usual' === $c['verdict'] ) : ?>
						<span class="stwy-day-verdict"><?php esc_html_e( 'Within the usual range', 'storewhy' ); ?></span>
					<?php endif; ?>
				</div>
			<?php endforeach; ?>
		</div>
		<p class="description">
			<?php
			/* translators: %s: where views come from, e.g. "Burst Statistics". */
			echo esc_html( sprintf( __( 'Product views from: %s.', 'storewhy' ), stwy_view_source_label( stwy_active_view_source() ) ) );
			?>
		</p>

		<?php stwy_render_day_sources( $day ); ?>

		<h2><?php esc_html_e( 'What changed on the site', 'storewhy' ); ?></h2>
		<?php if ( $events ) : ?>
			<?php stwy_render_event_list( $events ); ?>
		<?php else : ?>
			<p><?php esc_html_e( 'Nothing recorded that day.', 'storewhy' ); ?></p>
		<?php endif; ?>
		<?php if ( $lead ) : ?>
			<h3>
				<?php
				echo esc_html( 1 === $lead ? __( 'The day before', 'storewhy' ) : sprintf( /* translators: %d: number of days. */ __( 'The %d days before', 'storewhy' ), $lead ) );
				?>
			</h3>
			<?php if ( $before ) : ?>
				<?php stwy_render_event_list( $before ); ?>
			<?php else : ?>
				<p><?php esc_html_e( 'Nothing recorded.', 'storewhy' ); ?></p>
			<?php endif; ?>
		<?php endif; ?>
		<p class="description"><?php esc_html_e( 'A change listed here happened at the same time; whether it caused anything is for you to judge.', 'storewhy' ); ?></p>

		<?php stwy_render_notes( $notes, $day, true ); ?>

		<h2><?php esc_html_e( 'Best sellers that day', 'storewhy' ); ?></h2>
		<?php if ( $products ) : ?>
			<table class="widefat striped stwy-top">
				<thead>
					<tr>
						<th><?php esc_html_e( 'Product', 'storewhy' ); ?></th>
						<th class="num"><?php esc_html_e( 'Views', 'storewhy' ); ?></th>
						<th class="num"><?php esc_html_e( 'Add to cart', 'storewhy' ); ?></th>
						<th class="num"><?php esc_html_e( 'Units sold', 'storewhy' ); ?></th>
						<th class="num"><?php esc_html_e( 'Revenue', 'storewhy' ); ?></th>
					</tr>
				</thead>
				<tbody>
					<?php foreach ( $products as $p ) : ?>
						<tr>
							<td><a href="<?php echo esc_url( (string) get_edit_post_link( (int) $p['product_id'], 'raw' ) ); ?>"><?php echo esc_html( get_the_title( (int) $p['product_id'] ) ); ?></a></td>
							<td class="num"><?php echo esc_html( number_format_i18n( (int) $p['views'] ) ); ?></td>
							<td class="num"><?php echo esc_html( number_format_i18n( (int) $p['add_to_cart'] ) ); ?></td>
							<td class="num"><?php echo esc_html( number_format_i18n( (int) $p['units'] ) ); ?></td>
							<td class="num"><?php echo wp_kses_post( wc_price( (float) $p['revenue'] ) ); ?></td>
						</tr>
					<?php endforeach; ?>
				</tbody>
			</table>
		<?php else : ?>
			<p><?php esc_html_e( 'No product was viewed or sold that day.', 'storewhy' ); ?></p>
		<?php endif; ?>

		<?php
		/**
		 * Fires at the end of the day page (StoreWhy Pro adds its explanation here).
		 *
		 * @param string  $day        'Y-m-d'.
		 * @param array   $comparison From stwy_day_comparison().
		 * @param array[] $events     Journal rows of that day.
		 */
		do_action( 'stwy_day_page_after', $day, $comparison, $events );
		?>
	</div>
	<?php
}

/**
 * Notice after adding or deleting a note.
 */
function stwy_render_note_notice() {
	// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- display-only notice after a nonce-checked redirect.
	$key      = isset( $_GET['stwy_notice'] ) ? sanitize_key( wp_unslash( $_GET['stwy_notice'] ) ) : '';
	$messages = array(
		'note_added'   => array( 'success', __( 'Note added.', 'storewhy' ) ),
		'note_deleted' => array( 'success', __( 'Note deleted.', 'storewhy' ) ),
		'note_future'  => array( 'error', __( 'Notes are for days that have started. Add it on the day.', 'storewhy' ) ),
		'note_failed'  => array( 'error', __( 'The note could not be saved. Write a few words and pick a valid day.', 'storewhy' ) ),
	);
	if ( isset( $messages[ $key ] ) ) {
		printf( '<div class="notice notice-%1$s is-dismissible"><p>%2$s</p></div>', esc_attr( $messages[ $key ][0] ), esc_html( $messages[ $key ][1] ) );
	}
}

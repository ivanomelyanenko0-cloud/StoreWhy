<?php
/**
 * Admin screen under WooCommerce: daily store metrics side by side with
 * what changed on the site that day.
 *
 * @package StoreWhy
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Registers the submenu.
 */
function stwy_register_admin_page() {
	add_submenu_page(
		'woocommerce',
		__( 'StoreWhy', 'storewhy' ),
		__( 'StoreWhy', 'storewhy' ),
		'manage_woocommerce',
		'storewhy',
		'stwy_render_admin_page'
	);
}
add_action( 'admin_menu', 'stwy_register_admin_page', 60 );

/**
 * @param string $hook Current admin page hook.
 */
function stwy_admin_assets( $hook ) {
	if ( 'woocommerce_page_storewhy' !== $hook ) {
		return;
	}
	wp_enqueue_style( 'stwy-admin', STWY_PLUGIN_URL . 'assets/css/admin.css', array(), STWY_VERSION );
}
add_action( 'admin_enqueue_scripts', 'stwy_admin_assets' );

/**
 * Handles the "Rebuild" button.
 */
function stwy_handle_rebuild() {
	if ( ! current_user_can( 'manage_woocommerce' ) ) {
		wp_die( esc_html__( 'You are not allowed to do this.', 'storewhy' ) );
	}
	check_admin_referer( 'stwy_rebuild' );

	$queued = stwy_queue_rebuild( 30 );
	wp_safe_redirect( add_query_arg( array( 'page' => 'storewhy', 'stwy_queued' => $queued ), admin_url( 'admin.php' ) ) );
	exit;
}
add_action( 'admin_post_stwy_rebuild', 'stwy_handle_rebuild' );

/**
 * Saves settings.
 */
function stwy_handle_settings() {
	if ( ! current_user_can( 'manage_woocommerce' ) ) {
		wp_die( esc_html__( 'You are not allowed to do this.', 'storewhy' ) );
	}
	check_admin_referer( 'stwy_settings' );
	$before = stwy_active_view_source();
	stwy_update_settings(
		array(
			'track_views'  => ! empty( $_POST['track_views'] ),
			'views_source' => isset( $_POST['views_source'] ) ? sanitize_key( wp_unslash( $_POST['views_source'] ) ) : 'auto',
		)
	);
	if ( stwy_active_view_source() !== $before ) {
		// Views now come from elsewhere: recount the visible period from the new source.
		stwy_queue_rebuild( 30 );
	}
	wp_safe_redirect( add_query_arg( array( 'page' => 'storewhy', 'stwy_saved' => 1 ), admin_url( 'admin.php' ) ) );
	exit;
}
add_action( 'admin_post_stwy_settings', 'stwy_handle_settings' );

/**
 * @param int $days Days back.
 * @return array[] Journal rows grouped by local 'Y-m-d'.
 */
function stwy_events_by_day( $days ) {
	if ( ! function_exists( 'cljournal_query' ) ) {
		return array();
	}

	$from = wp_date( 'Y-m-d', time() - ( $days - 1 ) * DAY_IN_SECONDS ) . ' 00:00:00';
	$rows = cljournal_query(
		array(
			'after' => get_gmt_from_date( $from ),
			'limit' => 500,
		)
	);

	$out = array();
	foreach ( $rows as $row ) {
		$out[ get_date_from_gmt( $row['occurred_at'], 'Y-m-d' ) ][] = $row;
	}
	return $out;
}

/**
 * "What stood out": whole-store episodes over the last 12 months of data,
 * each with what changed on the site around it.
 */
function stwy_render_store_episodes() {
	$found = stwy_find_store_episodes( 365 );
	?>
	<h2><?php esc_html_e( 'What stood out', 'storewhy' ); ?></h2>
	<p class="description"><?php esc_html_e( 'Days when the whole store was well above or below its usual level for that weekday (the median of the four weeks before), over the last 12 months, next to what changed on the site around them. A change listed here happened at the same time; whether it caused anything is for you to judge.', 'storewhy' ); ?></p>
	<?php if ( ! $found['data_start'] ) : ?>
		<p><?php esc_html_e( 'No data yet.', 'storewhy' ); ?></p>
	<?php elseif ( $found['ready_from'] > wp_date( 'Y-m-d' ) ) : ?>
		<p>
			<?php
			/* translators: %s: date. */
			echo esc_html( sprintf( __( 'Each day is compared with the same weekday over the four weeks before it, so unusual days can be spotted from %s.', 'storewhy' ), wp_date( get_option( 'date_format' ), strtotime( $found['ready_from'] . ' 12:00:00' ) ) ) );
			?>
		</p>
	<?php elseif ( empty( $found['episodes'] ) ) : ?>
		<p><?php esc_html_e( 'Nothing unusual: every day stayed close to the usual level for its weekday. Days with very few orders are not judged, since a small shop\'s numbers swing a lot on their own.', 'storewhy' ); ?></p>
	<?php else : ?>
		<div class="stwy-episodes">
			<?php foreach ( array_slice( $found['episodes'], 0, 12 ) as $episode ) : ?>
				<?php $changes = stwy_changes_around( $episode ); ?>
				<section class="stwy-episode stwy-<?php echo esc_attr( $episode['direction'] ); ?>">
					<h3>
						<span class="stwy-dir"><?php echo 'drop' === $episode['direction'] ? esc_html__( '▼ Drop', 'storewhy' ) : esc_html__( '▲ Rise', 'storewhy' ); ?></span>
						<?php echo esc_html( stwy_episode_subject( $episode ) ); ?>
					</h3>
					<p class="stwy-when"><?php echo esc_html( stwy_episode_period( $episode ) ); ?></p>
					<p><?php echo esc_html( stwy_episode_numbers( $episode ) ); ?></p>
					<?php
					foreach ( $episode['also'] as $child ) {
						/* translators: 1: what else moved, 2: signed percentage. */
						echo '<p class="stwy-also">' . esc_html( sprintf( __( 'Also: %1$s %2$s', 'storewhy' ), stwy_episode_subject( $child ), sprintf( '%s%d%%', $child['change'] < 0 ? '−' : '+', (int) round( abs( $child['change'] ) * 100 ) ) ) ) . '</p>';
					}
					?>
					<?php $source_text = stwy_episode_source_text( $episode ); ?>
					<?php if ( '' !== $source_text ) : ?>
						<p class="stwy-episode-source"><?php echo esc_html( $source_text ); ?></p>
					<?php endif; ?>
					<p class="stwy-nearby"><?php echo esc_html( stwy_episode_nearby_text( $episode, $changes ) ); ?></p>
					<p class="stwy-open-day"><a href="<?php echo esc_url( stwy_day_url( $episode['start'] ) ); ?>"><?php echo esc_html( sprintf( /* translators: %s: date. */ __( 'What happened on %s? →', 'storewhy' ), wp_date( 'j M', strtotime( $episode['start'] . ' 12:00:00' ) ) ) ); ?></a></p>
					<?php if ( $changes ) : ?>
						<ul>
							<?php foreach ( $changes as $change ) : ?>
								<li>
									<?php echo esc_html( wp_date( 'j M, ' . get_option( 'time_format' ), strtotime( $change['occurred_at'] . ' UTC' ) ) . ' — ' . stwy_describe_event( $change ) ); ?>
									<?php do_action( 'stwy_event_after', $change ); // Documented in day-page.php. ?>
								</li>
							<?php endforeach; ?>
						</ul>
					<?php endif; ?>
					<?php
					/**
					 * Fires at the end of an episode card (StoreWhy Pro adds its AI explanation here).
					 *
					 * @param array   $episode Episode.
					 * @param array[] $changes Changes around it.
					 */
					do_action( 'stwy_episode_card_after', $episode, $changes );
					?>
				</section>
			<?php endforeach; ?>
		</div>
	<?php endif; ?>
	<?php
}

/**
 * Renders the page.
 */
function stwy_render_admin_page() {
	if ( ! current_user_can( 'manage_woocommerce' ) ) {
		return;
	}

	stwy_refresh_today_views();

	// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only view selection.
	$day = isset( $_GET['day'] ) ? sanitize_text_field( wp_unslash( $_GET['day'] ) ) : '';
	if ( '' !== $day && stwy_is_valid_day( $day ) && $day <= wp_date( 'Y-m-d' ) ) {
		stwy_render_day_page( $day );
		return;
	}

	$days   = 30;
	$store  = stwy_store_days( $days );
	$events = stwy_events_by_day( $days );
	$top    = stwy_top_products( $days, 10 );
	// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- display-only notice after a nonce-checked redirect.
	$queued = isset( $_GET['stwy_queued'] ) ? absint( $_GET['stwy_queued'] ) : null;
	// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- display-only notice after a nonce-checked redirect.
	$saved    = ! empty( $_GET['stwy_saved'] );
	$settings = stwy_get_settings();
	$has_data = (bool) array_filter(
		$store,
		static function ( $row ) {
			return (int) $row['orders'] || (int) $row['views'] || (int) $row['add_to_cart'];
		}
	);
	?>
	<div class="wrap stwy-wrap">
		<h1><?php esc_html_e( 'StoreWhy', 'storewhy' ); ?></h1>
		<p class="description"><?php esc_html_e( 'Your store, day by day, next to what changed on the site. Views and add-to-cart are counted anonymously: no cookies, no personal data.', 'storewhy' ); ?></p>

		<?php if ( null !== $queued ) : ?>
			<div class="notice notice-success is-dismissible"><p>
				<?php
				/* translators: %d: number of days queued. */
				echo esc_html( sprintf( _n( '%d day queued for rebuilding. Numbers appear within a few minutes.', '%d days queued for rebuilding. Numbers appear within a few minutes.', $queued, 'storewhy' ), $queued ) );
				?>
			</p></div>
		<?php endif; ?>

		<?php if ( $saved ) : ?>
			<div class="notice notice-success is-dismissible"><p><?php esc_html_e( 'Settings saved.', 'storewhy' ); ?></p></div>
		<?php endif; ?>
		<?php stwy_render_note_notice(); ?>

		<form method="get" action="<?php echo esc_url( admin_url( 'admin.php' ) ); ?>" class="stwy-day-jump">
			<input type="hidden" name="page" value="storewhy" />
			<label for="stwy-day-jump"><?php esc_html_e( 'What happened on', 'storewhy' ); ?></label>
			<input type="date" id="stwy-day-jump" name="day" value="<?php echo esc_attr( wp_date( 'Y-m-d', time() - DAY_IN_SECONDS ) ); ?>" max="<?php echo esc_attr( wp_date( 'Y-m-d' ) ); ?>" required />
			<?php submit_button( __( 'Show the day', 'storewhy' ), 'secondary', '', false ); ?>
		</form>

		<?php if ( ! $has_data ) : ?>
			<div class="notice notice-info"><p><?php esc_html_e( 'StoreWhy is filling in the last 30 days from your orders in the background. Numbers appear here within a few minutes; product views start counting from today.', 'storewhy' ); ?></p></div>
		<?php endif; ?>

		<h2><?php esc_html_e( 'Last 30 days', 'storewhy' ); ?></h2>
		<?php if ( defined( 'STWYP_VERSION' ) ) : ?>
			<p><a href="<?php echo esc_url( admin_url( 'admin.php?page=storewhy-insights' ) ); ?>"><?php esc_html_e( 'Open Insights: what stood out, by product and category, over up to 12 months →', 'storewhy' ); ?></a></p>
		<?php else : ?>
			<p class="description"><?php esc_html_e( 'StoreWhy Pro looks for unusual days in each product and category too, and can explain an episode in plain words from the facts.', 'storewhy' ); ?></p>
		<?php endif; ?>
		<?php stwy_render_charts( $store, $events ); ?>

		<?php stwy_render_store_episodes(); ?>

		<?php stwy_render_sources(); ?>

		<h2><?php esc_html_e( 'Day by day', 'storewhy' ); ?></h2>

		<table class="widefat striped stwy-days">
			<thead>
				<tr>
					<th><?php esc_html_e( 'Day', 'storewhy' ); ?></th>
					<th class="num"><?php esc_html_e( 'Orders', 'storewhy' ); ?></th>
					<th class="num"><?php esc_html_e( 'Revenue', 'storewhy' ); ?></th>
					<th class="num"><?php esc_html_e( 'Product views', 'storewhy' ); ?></th>
					<th class="num"><?php esc_html_e( 'Add to cart', 'storewhy' ); ?></th>
					<th><?php esc_html_e( 'What changed that day', 'storewhy' ); ?></th>
				</tr>
			</thead>
			<tbody>
				<?php foreach ( $store as $day => $row ) : ?>
					<?php $day_events = isset( $events[ $day ] ) ? $events[ $day ] : array(); ?>
					<tr class="<?php echo $day_events ? 'stwy-has-changes' : ''; ?>">
						<td><a href="<?php echo esc_url( stwy_day_url( $day ) ); ?>"><?php echo esc_html( wp_date( 'D, ' . get_option( 'date_format' ), strtotime( $day . ' 12:00:00' ) ) ); ?></a></td>
						<td class="num"><?php echo esc_html( number_format_i18n( (int) $row['orders'] ) ); ?></td>
						<td class="num"><?php echo wp_kses_post( wc_price( (float) $row['revenue'] ) ); ?></td>
						<td class="num"><?php echo esc_html( number_format_i18n( (int) $row['views'] ) ); ?></td>
						<td class="num"><?php echo esc_html( number_format_i18n( (int) $row['add_to_cart'] ) ); ?></td>
						<td>
							<?php if ( $day_events ) : ?>
								<details>
									<summary>
										<?php
										/* translators: %d: number of changes. */
										echo esc_html( sprintf( _n( '%d change', '%d changes', count( $day_events ), 'storewhy' ), count( $day_events ) ) );
										?>
									</summary>
									<ul>
										<?php foreach ( array_slice( $day_events, 0, 15 ) as $event ) : ?>
											<li><?php echo esc_html( get_date_from_gmt( $event['occurred_at'], get_option( 'time_format' ) ) . ' — ' . stwy_describe_event( $event ) ); ?></li>
										<?php endforeach; ?>
									</ul>
								</details>
							<?php else : ?>
								<span class="stwy-muted">—</span>
							<?php endif; ?>
						</td>
					</tr>
				<?php endforeach; ?>
			</tbody>
		</table>

		<?php stwy_render_notes( stwy_notes_between( wp_date( 'Y-m-d', time() - 29 * DAY_IN_SECONDS ), wp_date( 'Y-m-d' ) ), wp_date( 'Y-m-d' ) ); ?>

		<h2><?php esc_html_e( 'Top products, last 30 days', 'storewhy' ); ?></h2>
		<?php if ( empty( $top ) ) : ?>
			<p><?php esc_html_e( 'No product data yet.', 'storewhy' ); ?></p>
		<?php else : ?>
			<table class="widefat striped stwy-top">
				<thead>
					<tr>
						<th><?php esc_html_e( 'Product', 'storewhy' ); ?></th>
						<th class="num"><?php esc_html_e( 'Views', 'storewhy' ); ?></th>
						<th class="num"><?php esc_html_e( 'Add to cart', 'storewhy' ); ?></th>
						<th class="num"><?php esc_html_e( 'Units sold', 'storewhy' ); ?></th>
						<th class="num"><?php esc_html_e( 'Revenue', 'storewhy' ); ?></th>
						<th class="num"><?php esc_html_e( 'Views → purchase', 'storewhy' ); ?></th>
					</tr>
				</thead>
				<tbody>
					<?php foreach ( $top as $p ) : ?>
						<?php
						$views = (int) $p['views'];
						$units = (int) $p['units'];
						?>
						<tr>
							<td><a href="<?php echo esc_url( (string) get_edit_post_link( (int) $p['product_id'], 'raw' ) ); ?>"><?php echo esc_html( get_the_title( (int) $p['product_id'] ) ); ?></a></td>
							<td class="num"><?php echo esc_html( number_format_i18n( $views ) ); ?></td>
							<td class="num"><?php echo esc_html( number_format_i18n( (int) $p['add_to_cart'] ) ); ?></td>
							<td class="num"><?php echo esc_html( number_format_i18n( $units ) ); ?></td>
							<td class="num"><?php echo wp_kses_post( wc_price( (float) $p['revenue'] ) ); ?></td>
							<td class="num"><?php echo $views > 0 ? esc_html( number_format_i18n( 100 * $units / $views, 1 ) . '%' ) : '—'; ?></td>
						</tr>
					<?php endforeach; ?>
				</tbody>
			</table>
		<?php endif; ?>

		<h2><?php esc_html_e( 'Settings', 'storewhy' ); ?></h2>
		<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
			<input type="hidden" name="action" value="stwy_settings" />
			<?php wp_nonce_field( 'stwy_settings' ); ?>
			<?php $sources = stwy_available_view_sources(); ?>
			<?php if ( $sources ) : ?>
				<fieldset class="stwy-views-source">
					<legend><?php esc_html_e( 'Product views', 'storewhy' ); ?></legend>
					<label><input type="radio" name="views_source" value="auto" <?php checked( 'auto', $settings['views_source'] ); ?> /> <?php echo esc_html( sprintf( /* translators: %s: analytics plugin name. */ __( 'From %s (recommended: the same numbers you see there, history included)', 'storewhy' ), reset( $sources ) ) ); ?></label><br />
					<?php foreach ( array_slice( $sources, 1, null, true ) as $key => $name ) : ?>
						<label><input type="radio" name="views_source" value="<?php echo esc_attr( $key ); ?>" <?php checked( $key, $settings['views_source'] ); ?> /> <?php echo esc_html( sprintf( /* translators: %s: analytics plugin name. */ __( 'From %s', 'storewhy' ), $name ) ); ?></label><br />
					<?php endforeach; ?>
					<label><input type="radio" name="views_source" value="own" <?php checked( 'own', $settings['views_source'] ); ?> /> <?php esc_html_e( 'StoreWhy\'s own counter', 'storewhy' ); ?></label>
				</fieldset>
				<?php if ( 'own' === $settings['views_source'] ) : ?>
					<p><label><input type="checkbox" name="track_views" value="1" <?php checked( $settings['track_views'] ); ?> /> <?php esc_html_e( 'Count product page views (anonymous: no cookies, nothing stored about visitors)', 'storewhy' ); ?></label></p>
				<?php elseif ( $settings['track_views'] ) : ?>
					<input type="hidden" name="track_views" value="1" />
				<?php endif; ?>
			<?php else : ?>
				<p><label><input type="checkbox" name="track_views" value="1" <?php checked( $settings['track_views'] ); ?> /> <?php esc_html_e( 'Count product page views (anonymous: no cookies, nothing stored about visitors)', 'storewhy' ); ?></label></p>
				<p class="description"><?php esc_html_e( 'If you use Burst Statistics or Independent Analytics, StoreWhy can take product views from there instead.', 'storewhy' ); ?></p>
			<?php endif; ?>
			<?php submit_button( __( 'Save settings', 'storewhy' ), 'primary', 'submit', false ); ?>
		</form>
		<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" class="stwy-actions">
			<input type="hidden" name="action" value="stwy_rebuild" />
			<?php wp_nonce_field( 'stwy_rebuild' ); ?>
			<p class="description"><?php esc_html_e( 'Numbers update automatically when orders change. If something looks off, recount the last 30 days from your orders:', 'storewhy' ); ?></p>
			<?php submit_button( __( 'Recount last 30 days', 'storewhy' ), 'secondary', 'submit', false ); ?>
		</form>
	</div>
	<?php
}

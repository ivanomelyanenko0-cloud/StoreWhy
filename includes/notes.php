<?php
/**
 * Notes: what happened off the site ("newsletter sent", "ad campaign
 * started", "supplier was late"), written by hand. They go into the shared
 * change journal, so StoreWhy shows them next to the numbers and Sitekeel
 * shows them in its timeline.
 *
 * @package StoreWhy
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * @param string $day 'Y-m-d' in site time.
 * @return bool
 */
function stwy_is_valid_day( $day ) {
	$date = DateTimeImmutable::createFromFormat( '!Y-m-d', (string) $day, wp_timezone() );
	return $date && $date->format( 'Y-m-d' ) === $day;
}

/**
 * Adds or deletes a note (admin-post), then goes back to where it came from.
 */
function stwy_handle_note() {
	if ( ! current_user_can( 'manage_woocommerce' ) ) {
		wp_die( esc_html__( 'You are not allowed to do this.', 'storewhy' ) );
	}
	check_admin_referer( 'stwy_note' );

	$day    = isset( $_POST['note_day'] ) ? sanitize_text_field( wp_unslash( $_POST['note_day'] ) ) : '';
	$back   = isset( $_POST['back_to_day'] ) && stwy_is_valid_day( $day ) ? $day : '';
	$notice = 'note_failed';

	if ( isset( $_POST['delete_note'] ) ) {
		$notice = function_exists( 'cljournal_delete_note' ) && cljournal_delete_note( absint( $_POST['delete_note'] ) ) ? 'note_deleted' : 'note_failed';
	} elseif ( stwy_is_valid_day( $day ) && function_exists( 'cljournal_add_note' ) ) {
		$text = isset( $_POST['note_text'] ) ? sanitize_text_field( wp_unslash( $_POST['note_text'] ) ) : '';
		// A note for today keeps the current time; one for another day sits at noon.
		$time = wp_date( 'Y-m-d' ) === $day ? time() : ( new DateTimeImmutable( $day . ' 12:00:00', wp_timezone() ) )->getTimestamp();
		if ( $day > wp_date( 'Y-m-d' ) ) {
			$notice = 'note_future';
		} elseif ( cljournal_add_note( $text, $time ) ) {
			$notice = 'note_added';
		}
	}

	$args = array(
		'page'        => 'storewhy',
		'stwy_notice' => $notice,
	);
	if ( '' !== $back ) {
		$args['day'] = $back;
	}
	wp_safe_redirect( add_query_arg( $args, admin_url( 'admin.php' ) ) . '#stwy-notes' );
	exit;
}
add_action( 'admin_post_stwy_note', 'stwy_handle_note' );

/**
 * @param string $from 'Y-m-d', inclusive.
 * @param string $to   'Y-m-d', inclusive.
 * @return array[] Note rows, newest first.
 */
function stwy_notes_between( $from, $to ) {
	if ( ! function_exists( 'cljournal_query' ) ) {
		return array();
	}
	return cljournal_query(
		array(
			'source' => 'note',
			'after'  => get_gmt_from_date( $from . ' 00:00:00' ),
			'before' => get_gmt_from_date( stwy_day_add( $to, 1 ) . ' 00:00:00' ),
			'limit'  => 100,
		)
	);
}

/**
 * The note form plus a list of notes.
 *
 * @param array[] $notes       Notes to list.
 * @param string  $default_day Day the form starts with.
 * @param bool    $on_day_page Whether the form sits on a day page (date fixed).
 */
function stwy_render_notes( array $notes, $default_day, $on_day_page = false ) {
	if ( ! function_exists( 'cljournal_add_note' ) ) {
		return;
	}
	?>
	<div class="stwy-notes" id="stwy-notes">
		<h2><?php esc_html_e( 'Notes', 'storewhy' ); ?></h2>
		<p class="description"><?php esc_html_e( 'Write down what happened off the site, such as a newsletter, an ad campaign or a late delivery. Notes appear next to your numbers here and in the change timeline of Sitekeel, if you use it. Please don\'t put customer details in notes.', 'storewhy' ); ?></p>
		<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" class="stwy-note-form">
			<input type="hidden" name="action" value="stwy_note" />
			<?php wp_nonce_field( 'stwy_note' ); ?>
			<?php if ( $on_day_page ) : ?>
				<input type="hidden" name="note_day" value="<?php echo esc_attr( $default_day ); ?>" />
				<input type="hidden" name="back_to_day" value="1" />
			<?php else : ?>
				<label for="stwy-note-day"><?php esc_html_e( 'Day', 'storewhy' ); ?></label>
				<input type="date" id="stwy-note-day" name="note_day" value="<?php echo esc_attr( $default_day ); ?>" max="<?php echo esc_attr( wp_date( 'Y-m-d' ) ); ?>" required />
			<?php endif; ?>
			<label for="stwy-note-text"><?php esc_html_e( 'What happened', 'storewhy' ); ?></label>
			<input type="text" id="stwy-note-text" name="note_text" class="regular-text" maxlength="<?php echo esc_attr( defined( 'CLJOURNAL_NOTE_MAX_LENGTH' ) ? CLJOURNAL_NOTE_MAX_LENGTH : 200 ); ?>" required placeholder="<?php esc_attr_e( 'e.g. Newsletter sent to 2,000 subscribers', 'storewhy' ); ?>" />
			<?php submit_button( __( 'Add note', 'storewhy' ), 'secondary', 'submit', false ); ?>
		</form>
		<?php if ( $notes ) : ?>
			<ul class="stwy-note-list">
				<?php foreach ( $notes as $note ) : ?>
					<li>
						<span class="stwy-note-when"><?php echo esc_html( get_date_from_gmt( $note['occurred_at'], get_option( 'date_format' ) ) ); ?></span>
						<?php echo esc_html( isset( $note['data']['text'] ) ? (string) $note['data']['text'] : '' ); ?>
						<?php if ( (int) $note['object_id'] && '' !== get_the_title( (int) $note['object_id'] ) ) : // Written on a product or page in Sitekeel. ?>
							<span class="description">(<?php echo esc_html( get_the_title( (int) $note['object_id'] ) ); ?>)</span>
						<?php endif; ?>
						<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" class="stwy-note-delete">
							<input type="hidden" name="action" value="stwy_note" />
							<?php wp_nonce_field( 'stwy_note' ); ?>
							<input type="hidden" name="delete_note" value="<?php echo esc_attr( $note['id'] ); ?>" />
							<?php if ( $on_day_page ) : ?>
								<input type="hidden" name="note_day" value="<?php echo esc_attr( $default_day ); ?>" />
								<input type="hidden" name="back_to_day" value="1" />
							<?php endif; ?>
							<button type="submit" class="button-link button-link-delete">
								<?php esc_html_e( 'Delete', 'storewhy' ); ?>
								<span class="screen-reader-text">
									<?php
									/* translators: %s: note text. */
									echo esc_html( sprintf( __( 'note "%s"', 'storewhy' ), isset( $note['data']['text'] ) ? (string) $note['data']['text'] : '' ) );
									?>
								</span>
							</button>
						</form>
					</li>
				<?php endforeach; ?>
			</ul>
		<?php endif; ?>
	</div>
	<?php
}

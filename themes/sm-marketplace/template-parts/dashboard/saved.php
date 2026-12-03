<?php
/**
 * Saved listings (0.68.0): the listings of every market the member saved with ♥,
 * kept in his account (SM Core 0.14.0, cards by SM Products 0.25.0). A listing no
 * longer on sale keeps its card, greyed, with its state and a link to similar ones.
 *
 * @var array $args { account: array }
 * @package SM_Marketplace
 */

defined( 'ABSPATH' ) || exit;

$data = sm_theme_data( 'saved_listings', array( 'show' => sm_theme_query_arg( 'show' ) ) );
if ( ! is_array( $data ) || ! isset( $data['counts'] ) ) {
	sm_component( 'empty-state', array( 'icon' => 'heart', 'title' => __( 'This section comes with its extension', 'sm-marketplace' ), 'text' => __( 'The layout is ready; the content will be provided by the matching extension.', 'sm-marketplace' ) ) );
	return;
}
$counts = (array) $data['counts'];
$show   = (string) $data['show'];
$root   = sm_page_url( 'account', array( 'view' => 'saved' ) );
$states = array(
	'sold'    => _x( 'Sold', 'one saved listing', 'sm-marketplace' ),
	'expired' => _x( 'Expired', 'one saved listing', 'sm-marketplace' ),
	'other'   => _x( 'No longer available', 'one saved listing', 'sm-marketplace' ),
);

if ( ! $counts['all'] ) {
	sm_component(
		'empty-state',
		array(
			'icon'         => 'heart',
			'title'        => __( 'No saved listing', 'sm-marketplace' ),
			'text'         => __( 'Tap ♥ on a listing to find it here, on all your devices.', 'sm-marketplace' ),
			'action_label' => __( 'Browse the listings', 'sm-marketplace' ),
			'action_url'   => sm_page_url( 'search' ),
		)
	);
	return;
}
?>
<p class="sm-savedl-intro"><?php esc_html_e( 'Saved in your account: you find them on all your devices.', 'sm-marketplace' ); ?></p>
<nav class="smp-filter" aria-label="<?php esc_attr_e( 'Filter the saved listings', 'sm-marketplace' ); ?>">
	<a href="<?php echo esc_url( $root ); ?>"<?php echo '' === $show ? ' aria-current="page"' : ''; ?>><?php echo esc_html_x( 'All', 'saved listings', 'sm-marketplace' ); ?> (<?php echo esc_html( sm_number( $counts['all'] ) ); ?>)</a>
	<a href="<?php echo esc_url( add_query_arg( 'show', 'available', $root ) ); ?>"<?php echo 'available' === $show ? ' aria-current="page"' : ''; ?>><?php echo esc_html_x( 'Available', 'saved listings', 'sm-marketplace' ); ?> (<?php echo esc_html( sm_number( $counts['available'] ) ); ?>)</a>
	<?php if ( $counts['gone'] || 'gone' === $show ) : ?>
		<a href="<?php echo esc_url( add_query_arg( 'show', 'gone', $root ) ); ?>"<?php echo 'gone' === $show ? ' aria-current="page"' : ''; ?>><?php echo esc_html_x( 'No longer available', 'saved listings', 'sm-marketplace' ); ?> (<?php echo esc_html( sm_number( $counts['gone'] ) ); ?>)</a>
	<?php endif; ?>
</nav>

<?php if ( ! $data['items'] ) : ?>
	<?php sm_component( 'empty-state', array( 'icon' => 'heart', 'title' => __( 'Nothing here', 'sm-marketplace' ), 'action_label' => __( 'See all', 'sm-marketplace' ), 'action_url' => $root ) ); ?>
	<?php return; ?>
<?php endif; ?>

<div class="sm-grid sm-grid--grid sm-grid--3 sm-savedl-grid">
	<?php foreach ( $data['items'] as $item ) : ?>
		<?php $gone = (string) ( $item['unavailable'] ?? '' ); ?>
		<div class="sm-savedl<?php echo '' !== $gone ? ' is-gone' : ''; ?>" data-sm-saved-item="<?php echo esc_attr( $item['id'] ); ?>">
			<?php sm_component( 'card-listing', array( 'item' => $item ) ); ?>
			<?php if ( '' !== $gone ) : ?>
				<span class="sm-savedl__state"><?php echo esc_html( $states[ $gone ] ?? $states['other'] ); ?></span>
			<?php endif; ?>
			<div class="sm-savedl__foot">
				<?php if ( '' !== $gone ) : ?>
					<p class="sm-savedl__gone">
						<?php esc_html_e( 'This listing is no longer available.', 'sm-marketplace' ); ?>
						<a href="<?php echo esc_url( sm_page_url( $item['market'], array_filter( array( 'category' => (string) ( $item['category'] ?? '' ) ) ) ) ); ?>"><?php esc_html_e( 'See similar listings', 'sm-marketplace' ); ?><?php sm_icon( 'arrow-end' ); ?></a>
					</p>
				<?php endif; ?>
				<div class="sm-savedl__row">
					<span class="sm-savedl__date"><?php /* translators: %s: date. */ echo esc_html( sprintf( __( 'Saved on %s', 'sm-marketplace' ), sm_date( $item['saved_at'] ) ) ); ?></span>
					<?php sm_theme_form_open( 'saved_remove', array( 'class' => 'sm-savedl__remove' ) ); ?>
						<input type="hidden" name="listing_id" value="<?php echo esc_attr( $item['id'] ); ?>">
						<button type="submit" class="sm-btn sm-btn--ghost sm-btn--sm"><?php sm_icon( 'close' ); ?><span><?php echo esc_html_x( 'Remove', 'one saved listing', 'sm-marketplace' ); ?></span></button>
					</form>
				</div>
			</div>
		</div>
	<?php endforeach; ?>
</div>

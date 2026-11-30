<?php
/**
 * Admin landing view.
 *
 * @package CalcWeb
 */

defined( 'ABSPATH' ) || exit;
?>
<div class="wrap calcweb-admin">
	<h1><?php echo esc_html( get_admin_page_title() ); ?></h1>
	<div class="calcweb-admin__card">
		<p><?php esc_html_e( 'CalcWeb فعال است. قابلیت‌ها از همین‌جا اضافه می‌شوند.', 'calcweb' ); ?></p>
		<p class="description">
			<?php
			echo esc_html(
				sprintf(
					/* translators: %s: plugin version. */
					__( 'نسخه %s', 'calcweb' ),
					CALCWEB_VERSION
				)
			);
			?>
		</p>
	</div>
</div>

<?php if ( ! defined( 'ABSPATH' ) ) exit; ?>
<?php if( ! defined( 'ABSPATH' ) || ! WPF()->usergroup->can( 'mt' ) ) die ?>

<div class="wrap"><h2 style="padding:0 0 30px 0; line-height: 20px;"><?php esc_html_e( 'Forum Tools', 'wpforo' ) ?></h2></div>
<?php WPF()->notice->show() ?>
<?php do_action( 'wpforo_tools_page_top' ) ?>
<div id="wpf-admin-wrap" class="wrap">
    <div id="icon-users" class="icon32"><br></div>
	<?php
	$tabs = [
		'debug'       => __( 'Debug', 'wpforo' ),
		'tables'      => __( 'Database Tables', 'wpforo' ),
		'misc'        => __( 'Admin Note', 'wpforo' ),
        'email_queue' => __( 'Email Queue', 'wpforo' ),
		'cron_jobs'   => __( 'Cron Jobs', 'wpforo' ),
	];
	wpforo_admin_tools_tabs( $tabs, ( isset( $_GET['tab'] ) ? sanitize_key( $_GET['tab'] ) : 'debug' ) ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only request parameters that select what this admin screen displays.
	?>
    <div class="wpf-info-bar" style="padding:1%">
		<?php
		$includefile = WPFORO_DIR . '/admin/tools-tabs/debug.php';
		if( ! empty( $_GET['tab'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only request parameters that select what this admin screen displays.
			switch( $_GET['tab'] ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only request parameters that select what this admin screen displays.
				case 'misc':
					$includefile = WPFORO_DIR . '/admin/tools-tabs/misc.php';
				break;
				case 'tables':
					$includefile = WPFORO_DIR . '/admin/tools-tabs/tables.php';
				break;
				case 'email_queue':
					$includefile = WPFORO_DIR . '/admin/tools-tabs/email-queue.php';
				break;
				case 'cron_jobs':
					$includefile = WPFORO_DIR . '/admin/tools-tabs/cron-jobs.php';
				break;
			}
		}
		include_once( $includefile );
		?>
    </div>
</div>

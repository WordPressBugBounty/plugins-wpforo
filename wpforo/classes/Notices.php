<?php

namespace wpforo\classes;

// Exit if accessed directly
if( ! defined( 'ABSPATH' ) ) exit;


class Notices {
	private $types    = [];
	private $notices  = [];
	private $timeouts = [];
	
	private function init_types() {
		$this->types = array_merge(
			[ 'neutral', 'error', 'success' ],
			apply_filters( 'wpforo_notice_types', [] )
		);
		$this->types = array_map( 'strtolower', array_unique( $this->types ) );
	}
	
	private function init_timeouts() {
		foreach( $this->types as $type ) $this->timeouts[ $type ] = $this->get_timeout( $type );
	}
	
	private function get_timeout( $type ) {
		switch( $type ) {
			case "success":
				$durr = 4000;
			break;
			case "neutral":
				$durr = 0;
			break;
			default:
				$durr = 8000;
		}
		
		return apply_filters( "wpforo_notice_timeout_{$type}", $durr );
	}
	
	public function get_timeouts() {
		return $this->timeouts;
	}
	
	private function reset() {
		foreach( $this->types as $type ) $this->notices[ $type ] = [];
	}
	
	public function is_empty() {
		foreach( $this->notices as $notice ) if( ! empty( $notice ) ) return false;
		
		return true;
	}
	
	public function __construct() {
		$this->init_types();
		$this->reset();
		add_action( 'wpforo_before_init', [ $this, 'init' ] );
	}
	
	public function init() {
		$this->init_timeouts();
		if( WPF()->session_token ) {
			$sql = "SELECT DISTINCT `key`, `value` FROM `" . WPF()->tables->logs . "` WHERE `sessionid` = %s AND `key` IN('" . implode( "','", $this->types ) . "')";
			if( $notices = (array) WPF()->db->get_results( WPF()->db->prepare( $sql, WPF()->session_token ), ARRAY_A ) ) {
				foreach( $notices as $notice ) {
					if( trim( (string) $notice['value'] ) ) {
						$this->notices[ $notice['key'] ] = array_merge(
							$this->notices[ $notice['key'] ],
							wpforo_is_json( $notice['value'] ) ? json_decode( $notice['value'], true ) : (array) $notice['value']
						);
					}
				}
			}
		}
	}
	
	/**
	 *
	 * @param string|array $args
	 * @param string $type (e.g. success|error)
	 * @param string|array $s
	 *
	 * @return bool
	 */
	public function add( $args, $type = 'neutral', $s = [] ) {
		if( ! $args ) return false;
		$args = (array) $args;
		if( $s && count( $args ) === 1 && is_array( $s ) && isset( $s[0] ) && ! is_array( $s[0] ) ) {
			$s = [ $s ];
		} else {
			$s = (array) $s;
		}
		
		if( WPF()->session_token ) {
			$type = strtolower( (string) $type );
			foreach( $args as $key => $arg ) {
				if( $s && isset( $s[ $key ] ) ) {
					$args[ $key ] = wpforo_sprintf_array( wpforo_phrase( $arg, false ), $s[ $key ] );
				} else {
					$args[ $key ] = wpforo_phrase( $arg, false );
				}
			}
			
			$this->notices[ $type ] = array_merge( (array) $this->notices[ $type ], (array) $args );
			$this->notices[ $type ] = array_unique( $this->notices[ $type ] );
			
			if( ! wpforo_is_ajax() ) {
				$insert_id_backup = WPF()->db->insert_id;
				WPF()->db->insert( WPF()->tables->logs, [
					'sessionid' => WPF()->session_token,
					'key'       => $type,
					'value'     => wp_json_encode( (array) $args ),
				],                 [ '%s', '%s', '%s' ] );
				WPF()->db->insert_id = $insert_id_backup;
			}
			
			return true;
		}
		
		return false;
	}
	
	/**
	 *
	 * @return bool
	 *
	 */
	public function clear() {
		if( WPF()->session_token ) {
			$this->reset();
			
			WPF()->db->delete( WPF()->tables->logs, [ 'sessionid' => WPF()->session_token ], [ '%s' ] );
			
			return true;
		}
		
		return false;
	}
	
	/**
	 * <p class="success">success msg text</p><p class="error">error msg text</p>
	 *
	 * @return string
	 */
	public function get_notices(): string {
		$inner = '';
		if( ! $this->is_empty() ) {
			foreach( $this->notices as $type => $notice ) {
				$notice = (array) $notice;
				foreach( $notice as $msg ) {
					if( ! is_array( $msg ) ) {
						if( $msg = trim( (string) $msg ) ) $inner .= sprintf( '<p class="%s">%s</p>', sanitize_html_class( $type ), $msg );
					}
				}
			}
			
			$this->clear();
		}
		
		return $inner;
	}
	
	/**
	 *
	 * show collected wpforo notices
	 *
	 * @return void
	 */
	public function show() {
		if( $this->is_empty() ) return;
		if( wpforo_is_admin() ) {
			$this->backend( $this->notices );
		} else {
			$this->frontend( $this->notices );
		}
		$this->clear();
	}
	
	private function backend( $notices ) {
		$inner = '';
		foreach( $notices as $type => $notice ) {
			$notice = (array) $notice;
			foreach( $notice as $msg ) {
				if( ! is_array( $msg ) && ( $msg = trim( (string) $msg ) ) ) {
					$inner .= sprintf(
						'<div class="notice is-dismissible notice-%s">
                            <p>%s</p>
                        </div>',
						sanitize_html_class( $type ),
						wpforo_kses( $msg )
					);
				}
			}
		}
		echo '<div class="wpf-backend-notices-wrap">' . $inner . '</div>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Notice markup built above with wpforo_kses() and sanitize_html_class().
	}
	
	private function frontend( $notices ) {
		$inner = '';
		foreach( $notices as $type => $notice ) {
			$notice = (array) $notice;
			foreach( $notice as $msg ) {
				if( ! is_array( $msg ) && ( $msg = trim( (string) $msg ) ) ) {
					$inner .= sprintf( PHP_EOL . 'wpforo_notice_show("%1$s", "%2$s");' . PHP_EOL, addslashes( wpforo_kses( $msg ) ), sanitize_html_class( $type ) );
				}
			}
		}
		?>
        <script type="text/javascript">
			window.jQuery(document).ready(function () {
				<?php echo $inner // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- JavaScript calls assembled above with wpforo_kses() and sanitize_html_class(). ?>
			});
        </script>
		<?php
	}
	
	public function addonNote() {
		$lastHash = get_option( 'wpforo_addon_note_dismissed' );
		if( ! $lastHash ) {
			$hash = $this->addonHash();
			update_option( 'wpforo_addon_note_dismissed', $hash );
			update_option( 'wpforo_addon_note_first', 'true' );
		} else {
			$lastHashArray = explode( ',', $lastHash );
			$currentHash   = $this->addonHash();
			if( $lastHash != $currentHash ) {
				?>
                <div class="updated notice wpforo_addon_note is-dismissible" style="margin-top:10px;">
                    <p style="font-weight:normal; font-size:15px; border-bottom:1px dotted #DCDCDC; padding-bottom:10px; width:95%;"><strong><?php esc_html_e(
								'New Addons for Your Forum!',
								'wpforo'
							); ?></strong><br><span style="font-size:14px;"><?php esc_html_e( 'Extend your forum with wpForo addons', 'wpforo' ); ?></span></p>
                    <div style="font-size:14px;">
						<?php
						foreach( wpforo_get_addons_info() as $addon ) {
							if( in_array( $addon['title'], $lastHashArray ) ) {
								continue;
							}
							?>
                            <div style="display:inline-block; min-width:27%; padding-right:10px; margin-bottom:1px;border-bottom:1px dotted #DCDCDC; border-right:1px dotted #DCDCDC; padding-bottom:10px;">
                                <img src="<?php echo esc_url( $addon['thumb'] ) ?>" style="height:40px; width:auto; vertical-align:middle; margin:0 10px; text-decoration:none;"/> <a
                                        href="<?php echo esc_url( $addon['url'] ) ?>" style="text-decoration:none;" target="_blank">wpForo <?php echo esc_html( $addon['title'] ); ?></a></div>
							<?php
						}
						?>
                        <div style="clear:both;"></div>
                    </div>
                    <p>&nbsp;&nbsp;&nbsp;<a href="<?php echo esc_url( admin_url( 'admin.php?page=' . wpforo_prefix_slug( 'addons' ) ) ) ?>"><?php esc_html_e( 'View all Addons', 'wpforo' ); ?> &raquo;</a></p>
                </div>
                <script>jQuery(document).on('click', '.wpforo_addon_note .notice-dismiss', function () {jQuery.ajax({ url: ajaxurl, data: { action: 'dismiss_wpforo_addon_note' } });});</script>
				<?php
			}
		}
	}
	
	public function dismissAddonNote() {
		$hash = $this->addonHash();
		update_option( 'wpforo_addon_note_dismissed', $hash );
		exit();
	}
	
	public function dismissAddonNoteOnPage() {
		$hash = $this->addonHash();
		update_option( 'wpforo_addon_note_dismissed', $hash );
	}
	
	public function addonHash() {
		$viewed = '';
		foreach( wpforo_get_addons_info() as $addon ) {
			$viewed .= $addon['title'] . ',';
		}
		
		return $viewed;
	}
	
	public function refreshAddonPage() {
		$lastHash    = get_option( 'wpforo_addon_note_dismissed' );
		$currentHash = $this->addonHash();
		if( $lastHash != $currentHash ) {
			?>
            <script language="javascript">jQuery(document).ready(function () {
					location.reload();
				});</script>
			<?php
		}
	}
	
	public function dismissCacheConflict() {
		$excluded             = wpforo_get_option( 'wpforo_excluded_cache', '', false );
		$not_excluded_plugins = WPF()->cache->cache_plugins_status();
		if( ! empty( $not_excluded_plugins ) ) {
			foreach( $not_excluded_plugins as $plugin ) {
				$excluded .= ',' . $plugin['name'];
			}
		}
		wpforo_update_option( 'wpforo_excluded_cache', trim( (string) $excluded, ',' ) );
		exit();
	}

	/**
	 * Addons Store Promo Box
	 * Shows a dismissible info box promoting the new Addons Store page
	 * where users can browse, purchase, and manage wpForo addons directly.
	 *
	 * @since 3.1.8
	 */
	public function addonsStorePromo() {
		if( ! current_user_can( 'manage_options' ) ) return;

		// Don't show on the addons page itself (they're already there)
		if( function_exists( 'get_current_screen' ) ) {
			$screen = get_current_screen();
			if( $screen && strpos( $screen->id, 'wpforo-addons' ) !== false ) return;
		}

		// Check if user has already dismissed this promo version
		$promo_version = '3.2.0';
		$dismissed     = get_user_meta( get_current_user_id(), 'wpforo_addons_store_promo_dismissed', true );
		if( $dismissed === $promo_version ) return;

		$addons_url = admin_url( 'admin.php?page=wpforo-addons' );
		$addons     = wpforo_get_addons_info();
		$addon_thumbs = array_slice( array_column( $addons, 'thumb' ), 0, 10 );
		?>
		<div class="notice notice-info wpforo-addons-store-promo is-dismissible" style="padding: 15px 12px; border-left-color: #00a0d2;">
			<div style="display: flex; align-items: flex-start; gap: 15px;">
				<div style="flex-shrink: 0;">
					<span class="dashicons dashicons-store" style="font-size: 50px; width: 50px; height: 50px; color: #00a0d2;"></span>
				</div>
				<div style="flex: 1;">
					<p style="font-size: 16px; font-weight: 600; margin: 0 0 6px 0; color: #1d2327;">
						<?php
							printf(
								/* translators: %s: HTML span tag */ esc_html__( 'Get Your wpForo Addon Licenses %s', 'wpforo' ),
								'<span style="background: linear-gradient(90deg, #1d2327, #ff6d00); -webkit-background-clip: text; -webkit-text-fill-color: transparent; background-clip: text;">' . esc_html__( 'Directly in Your Dashboard', 'wpforo' ) . '</span>'
							);
						?>
					</p>
					<p style="font-size: 15px; margin: 0 0 12px 0; color: #50575e;">
						<?php esc_html_e( 'You can now purchase, install, and manage all wpForo addons directly from the Addons page in your WordPress dashboard, no need to visit the gVectors Store. Activate licenses, get automatic updates, and extend your forum with just a few clicks.', 'wpforo' ); ?>
					</p>
					<div style="display: flex; align-items: center; gap: 6px; flex-wrap: wrap;">
						<?php foreach( $addon_thumbs as $thumb ) : ?>
							<img src="<?php echo esc_url( $thumb ); ?>" alt="" style="width: 30px; height: 30px; border-radius: 3px; object-fit: cover;" />
						<?php endforeach; ?>
						<a href="<?php echo esc_url( $addons_url ); ?>" class="button" style="height: 30px; line-height: 28px; padding: 0 22px; font-size: 13px; min-height: 30px; border-color: #0283aa; color: #0283aa;">
							<?php esc_html_e( 'Browse All', 'wpforo' ); ?> &rarr;
						</a>
					</div>
				</div>
			</div>
		</div>
		<script>
		jQuery(document).on('click', '.wpforo-addons-store-promo .notice-dismiss', function() {
			jQuery.ajax({
				url: ajaxurl,
				data: {
					action: 'wpforo_dismiss_addons_store_promo',
					_wpnonce: '<?php echo esc_js( wp_create_nonce( 'wpforo_dismiss_addons_store_promo' ) ); ?>'
				}
			});
		});
		</script>
		<?php
	}

	/**
	 * AJAX handler: dismiss the addons store promo for the current user.
	 *
	 * @since 3.1.8
	 */
	public function dismissAddonsStorePromo() {
		check_ajax_referer( 'wpforo_dismiss_addons_store_promo', '_wpnonce' );

		if( ! current_user_can( 'manage_options' ) ) {
			wp_send_json_error( 'Unauthorized', 403 );
		}

		$promo_version = '3.2.0';
		update_user_meta( get_current_user_id(), 'wpforo_addons_store_promo_dismissed', $promo_version );

		wp_send_json_success();
	}

}

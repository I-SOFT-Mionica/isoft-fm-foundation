<?php
/**
 * Maintenance tab — File Integrity Check settings + Run now.
 */
defined( 'ABSPATH' ) || exit;

// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound -- Locals passed in by the including class; not actual globals.

$enabled    = (bool) get_option( 'isoft_fmf_integrity_check_enabled', 0 );
$time       = (string) get_option( 'isoft_fmf_integrity_check_time', '02:30' );
$autorelink = (bool) get_option( 'isoft_fmf_integrity_autorelink', 1 );
$use_inode  = (bool) get_option( 'isoft_fmf_integrity_use_inode', 1 );
$last_run   = get_option( 'isoft_fmf_integrity_last_run', array() );

list( $cur_h, $cur_m ) = array_pad( explode( ':', $time ), 2, '00' );

$run_now_url = wp_nonce_url(
	admin_url( 'admin-post.php?action=isoft_fmf_integrity_check_now&return=maintenance' ),
	'isoft_fmf_integrity_check_now'
);

$just_ran    = isset( $_GET['isoft_fmf_ran'] );      // phpcs:ignore WordPress.Security.NonceVerification.Recommended
$saw_running = isset( $_GET['isoft_fmf_running'] );  // phpcs:ignore WordPress.Security.NonceVerification.Recommended

$lock           = ISOFT_FMF_File_Integrity::lock_state();
$continuing     = ISOFT_FMF_File_Integrity::progress();
$limits         = ISOFT_FMF_File_Integrity::server_limits();
$max_exec_label = $limits['max_execution_time'] > 0
	/* translators: %d: number of seconds */
	? sprintf( _n( '%d second', '%d seconds', $limits['max_execution_time'], 'isoft-fm-foundation' ), $limits['max_execution_time'] )
	: __( 'unlimited', 'isoft-fm-foundation' );
$mem_label = $limits['memory_limit_bytes'] > 0
	? size_format( $limits['memory_limit_bytes'] )
	: __( 'unlimited', 'isoft-fm-foundation' );
?>
<div class="isoft-fmf-maintenance-tab" style="margin-top:1.5em;">

	<h2><?php esc_html_e( 'File Integrity Check', 'isoft-fm-foundation' ); ?></h2>
	<p class="description" style="max-width:780px;">
		<?php esc_html_e( 'When enabled, I-Soft File Manager: Foundation runs a daily scan that looks for files missing from their expected folder. Missing files are flagged on the Broken Links screen and will appear as "Temporarily unavailable" on the front end. If a file was simply renamed on disk, the scan can auto-recover it via the POSIX inode fast path.', 'isoft-fm-foundation' ); ?>
	</p>

	<form method="post" action="options.php">
		<?php settings_fields( 'isoft_fmf_maintenance' ); ?>

		<table class="form-table">
			<tr>
				<th scope="row"><?php esc_html_e( 'Enable daily integrity check', 'isoft-fm-foundation' ); ?></th>
				<td>
					<label>
						<input type="checkbox" name="isoft_fmf_integrity_check_enabled" value="1" <?php checked( $enabled ); ?> />
						<?php esc_html_e( 'Run a daily scan for missing files', 'isoft-fm-foundation' ); ?>
					</label>
					<p class="description"><?php esc_html_e( 'Off by default on new installs. Turning it on schedules the scan; turning it off unschedules it.', 'isoft-fm-foundation' ); ?></p>
				</td>
			</tr>

			<tr>
				<th scope="row"><?php esc_html_e( 'Scan time (site timezone)', 'isoft-fm-foundation' ); ?></th>
				<td>
					<input type="time"
						name="isoft_fmf_integrity_check_time"
						value="<?php echo esc_attr( sprintf( '%02d:%02d', (int) $cur_h, (int) $cur_m ) ); ?>"
						step="60" />
					<p class="description">
						<?php esc_html_e( 'Pick any time that does not overlap the 01:00 HOT recalculation job. Default 02:30.', 'isoft-fm-foundation' ); ?>
					</p>
				</td>
			</tr>

			<tr>
				<th scope="row"><?php esc_html_e( 'Auto-relink renamed files', 'isoft-fm-foundation' ); ?></th>
				<td>
					<label>
						<input type="checkbox" name="isoft_fmf_integrity_autorelink" value="1" <?php checked( $autorelink ); ?> />
						<?php esc_html_e( 'If a file appears to have been renamed in place, auto-fix the database link.', 'isoft-fm-foundation' ); ?>
					</label>
					<p class="description"><?php esc_html_e( 'Requires inode fast-path (below) to be enabled. The candidate file is also hash-verified before committing, to guard against inode recycling.', 'isoft-fm-foundation' ); ?></p>
				</td>
			</tr>

			<tr>
				<th scope="row"><?php esc_html_e( 'Inode fast-path (Linux / macOS)', 'isoft-fm-foundation' ); ?></th>
				<td>
					<label>
						<input type="checkbox" name="isoft_fmf_integrity_use_inode" value="1" <?php checked( $use_inode ); ?> />
						<?php esc_html_e( 'Use POSIX inodes to recover renamed files quickly.', 'isoft-fm-foundation' ); ?>
					</label>
					<div style="margin-top:.8em;padding:.8em 1em;background:#fff8e1;border-left:4px solid #dba617;max-width:780px;">
						<strong style="display:block;margin-bottom:.3em;">
							<?php esc_html_e( '⚠ Windows hosting: disable this option.', 'isoft-fm-foundation' ); ?>
						</strong>
						<p style="margin:0;">
							<?php esc_html_e( 'Windows (NTFS) does not provide stable POSIX inodes. If your site runs on Windows hosting, turn this off — otherwise rename recovery will silently fail and files may be incorrectly flagged as missing. On Linux / macOS hosting (the vast majority of WordPress installs), leave this on.', 'isoft-fm-foundation' ); ?>
						</p>
					</div>
				</td>
			</tr>
		</table>

		<?php submit_button( __( 'Save Maintenance Settings', 'isoft-fm-foundation' ) ); ?>
	</form>

	<hr>

	<h2><?php esc_html_e( 'Run Now', 'isoft-fm-foundation' ); ?></h2>

	<?php if ( $saw_running ) : ?>
		<div class="notice notice-warning inline" style="margin:0 0 1em;">
			<p><?php esc_html_e( 'A check is already running. Please wait for it to finish, then refresh.', 'isoft-fm-foundation' ); ?></p>
		</div>
	<?php endif; ?>

	<?php if ( null !== $continuing ) : ?>
		<div class="notice notice-info inline" style="margin:0 0 1em;">
			<p>
				<?php
				printf(
					/* translators: %d: number of files checked so far */
					esc_html( _n( 'The check is continuing in the background: %d file checked so far. Refresh later for the result.', 'The check is continuing in the background: %d files checked so far. Refresh later for the result.', $continuing['checked'], 'isoft-fm-foundation' ) ),
					(int) $continuing['checked']
				);
				?>
			</p>
		</div>
	<?php endif; ?>

	<?php if ( null !== $lock && 'active' === $lock['status'] ) : ?>
		<p>
			<span class="dashicons dashicons-update" style="color:#2271b1;"></span>
			<strong>
				<?php
				printf(
					/* translators: %d: seconds elapsed since the run started */
					esc_html__( 'Check running — started %d seconds ago.', 'isoft-fm-foundation' ),
					(int) $lock['age_seconds']
				);
				?>
			</strong>
			<br>
			<span class="description">
				<?php
				printf(
					/* translators: %d: seconds the lock will be held before considered stale */
					esc_html__( 'If the run is interrupted, the lock auto-clears after %d seconds and the next click will start a fresh scan.', 'isoft-fm-foundation' ),
					(int) $lock['ttl_seconds']
				);
				?>
			</span>
		</p>
		<p>
			<button type="button" class="button button-secondary" disabled>
				<?php esc_html_e( 'Run integrity check now', 'isoft-fm-foundation' ); ?>
			</button>
		</p>
	<?php elseif ( null !== $lock && 'stale' === $lock['status'] ) : ?>
		<p style="color:#996800;">
			<span class="dashicons dashicons-warning"></span>
			<strong>
				<?php
				printf(
					/* translators: 1: seconds since the run started, 2: stale-after seconds */
					esc_html__( 'A previous run started %1$d seconds ago and did not finish (exceeded the %2$d-second timeout). Likely cut off by a PHP limit. Clicking the button below will clear the stale lock and start a fresh scan.', 'isoft-fm-foundation' ),
					(int) $lock['age_seconds'],
					(int) $lock['ttl_seconds']
				);
				?>
			</strong>
		</p>
		<p>
			<a href="<?php echo esc_url( $run_now_url ); ?>" class="button button-secondary">
				<?php esc_html_e( 'Run integrity check now', 'isoft-fm-foundation' ); ?>
			</a>
		</p>
	<?php else : ?>
		<p>
			<a href="<?php echo esc_url( $run_now_url ); ?>" class="button button-secondary"
				onclick="return confirm('<?php echo esc_js( __( 'The check runs for up to about 20 seconds; on large sites it then continues in the background. Continue?', 'isoft-fm-foundation' ) ); ?>');">
				<?php esc_html_e( 'Run integrity check now', 'isoft-fm-foundation' ); ?>
			</a>
			<?php if ( $just_ran && null === $continuing ) : ?>
				<span style="color:#008a20;margin-left:1em;">
					<?php esc_html_e( 'Check completed. See the summary below.', 'isoft-fm-foundation' ); ?>
				</span>
			<?php endif; ?>
		</p>
	<?php endif; ?>

	<p class="description" style="margin-top:.6em;font-size:11px;color:#646970;">
		<?php
		printf(
			/* translators: 1: php max_execution_time label, 2: memory_limit label */
			esc_html__( 'Server limits: max execution %1$s · memory %2$s. The check stays well within them and continues in the background when there is more to do.', 'isoft-fm-foundation' ),
			esc_html( $max_exec_label ),
			esc_html( $mem_label )
		);
		?>
	</p>

	<?php if ( ! empty( $last_run ) && is_array( $last_run ) ) : ?>
		<h3><?php esc_html_e( 'Last Run', 'isoft-fm-foundation' ); ?></h3>
		<table class="widefat" style="max-width:520px;">
			<tbody>
				<tr>
					<th scope="row"><?php esc_html_e( 'Started', 'isoft-fm-foundation' ); ?></th>
					<td><?php echo esc_html( $last_run['started_at'] ?? '—' ); ?></td>
				</tr>
				<tr>
					<th scope="row"><?php esc_html_e( 'Finished', 'isoft-fm-foundation' ); ?></th>
					<td><?php echo esc_html( $last_run['finished_at'] ?? '—' ); ?></td>
				</tr>
				<tr>
					<th scope="row"><?php esc_html_e( 'Checked', 'isoft-fm-foundation' ); ?></th>
					<td><?php echo esc_html( (int) ( $last_run['checked'] ?? 0 ) ); ?></td>
				</tr>
				<tr>
					<th scope="row"><?php esc_html_e( 'Healed', 'isoft-fm-foundation' ); ?></th>
					<td><?php echo esc_html( (int) ( $last_run['healed'] ?? 0 ) ); ?></td>
				</tr>
				<tr>
					<th scope="row"><?php esc_html_e( 'Relinked (renamed)', 'isoft-fm-foundation' ); ?></th>
					<td><?php echo esc_html( (int) ( $last_run['relinked'] ?? 0 ) ); ?></td>
				</tr>
				<tr>
					<th scope="row"><?php esc_html_e( 'Still missing', 'isoft-fm-foundation' ); ?></th>
					<td><?php echo esc_html( (int) ( $last_run['still_gone'] ?? 0 ) ); ?></td>
				</tr>
			</tbody>
		</table>
	<?php endif; ?>

	<hr>

	<?php
	$search_status = ISOFT_FMF_Search::status();
	$search_url    = wp_nonce_url( admin_url( 'admin-post.php?action=isoft_fmf_search_rebuild' ), 'isoft_fmf_search_rebuild' );
	$search_done   = isset( $_GET['isoft_fmf_search_rebuilt'] ) ? (int) $_GET['isoft_fmf_search_rebuilt'] : null; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Display-only flag after a redirect.
	?>
	<h2><?php esc_html_e( 'Search Index', 'isoft-fm-foundation' ); ?></h2>
	<p class="description" style="max-width:780px;">
		<?php esc_html_e( 'Download search finds Cyrillic and Latin alike, with or without diacritics, in titles, descriptions, file names, categories and tags. It reads from an index that is updated whenever a download changes. After an update the index is filled in the background while you use the admin screens; you can also finish it here.', 'isoft-fm-foundation' ); ?>
	</p>
	<?php if ( 1 === $search_done ) : ?>
		<div class="notice notice-success inline"><p><?php esc_html_e( 'The search index is complete.', 'isoft-fm-foundation' ); ?></p></div>
	<?php elseif ( 0 === $search_done ) : ?>
		<div class="notice notice-info inline"><p><?php esc_html_e( 'Part of the index was built. Press Continue to go on.', 'isoft-fm-foundation' ); ?></p></div>
	<?php endif; ?>
	<p>
		<?php
		printf(
			/* translators: 1: downloads in the index, 2: all downloads */
			esc_html__( 'Indexed: %1$s of %2$s downloads.', 'isoft-fm-foundation' ),
			esc_html( number_format_i18n( $search_status['indexed'] ) ),
			esc_html( number_format_i18n( $search_status['downloads'] ) )
		);
		if ( $search_status['rebuilding'] ) {
			echo ' ' . esc_html__( 'Rebuilding now.', 'isoft-fm-foundation' );
		}
		?>
	</p>
	<p>
		<?php if ( $search_status['rebuilding'] ) : ?>
			<a href="<?php echo esc_url( add_query_arg( 'continue', 1, $search_url ) ); ?>" class="button button-primary">
				<?php esc_html_e( 'Continue', 'isoft-fm-foundation' ); ?>
			</a>
		<?php endif; ?>
		<a href="<?php echo esc_url( $search_url ); ?>" class="button">
			<?php esc_html_e( 'Rebuild the search index', 'isoft-fm-foundation' ); ?>
		</a>
	</p>

	<hr>

	<h2><?php esc_html_e( 'Demo Content', 'isoft-fm-foundation' ); ?></h2>

	<?php if ( ! ISOFT_FMF_Demo_Content::has_content() ) : ?>
		<p class="description" style="max-width:780px;">
			<?php esc_html_e( 'Install sample categories and downloads to explore the plugin. Creates a realistic category tree with PDF and DOCX files demonstrating nested categories, access roles, and multi-file downloads.', 'isoft-fm-foundation' ); ?>
		</p>
		<p>
			<a href="<?php echo esc_url( wp_nonce_url( admin_url( 'admin-post.php?action=isoft_fmf_install_demo' ), 'isoft_fmf_install_demo' ) ); ?>"
				class="button button-primary"
				onclick="return confirm('<?php echo esc_js( __( 'Install demo categories and downloads?', 'isoft-fm-foundation' ) ); ?>');">
				<?php esc_html_e( 'Install Demo Content', 'isoft-fm-foundation' ); ?>
			</a>
		</p>
	<?php elseif ( ISOFT_FMF_Demo_Content::has_demo_content() ) : ?>
		<p class="description" style="max-width:780px;">
			<?php esc_html_e( 'Demo content is installed. You can remove it when you are ready to add your own documents.', 'isoft-fm-foundation' ); ?>
		</p>
		<p>
			<a href="<?php echo esc_url( wp_nonce_url( admin_url( 'admin-post.php?action=isoft_fmf_remove_demo' ), 'isoft_fmf_remove_demo' ) ); ?>"
				class="button"
				onclick="return confirm('<?php echo esc_js( __( 'Remove all demo categories, downloads, and files? This cannot be undone.', 'isoft-fm-foundation' ) ); ?>');">
				<?php esc_html_e( 'Remove Demo Content', 'isoft-fm-foundation' ); ?>
			</a>
		</p>
	<?php else : ?>
		<p class="description">
			<?php esc_html_e( 'Your site has download content. Demo content can only be installed on a fresh setup with no existing downloads.', 'isoft-fm-foundation' ); ?>
		</p>
	<?php endif; ?>

</div>

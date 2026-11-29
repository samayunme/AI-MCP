<?php
/**
 * Backups screen (AI MCP > Backups). Plain forms posting to admin-post.php, so it works without
 * JavaScript and every action is protected by a nonce and the manage_options capability.
 *
 * @package AI_MCP
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class MoshAI_Backup_Admin {

	public static function init() {
		add_filter( 'moshai_admin_tabs', array( __CLASS__, 'tab' ) );
		foreach ( array( 'run', 'delete', 'restore', 'settings', 'download', 'upload', 'scan' ) as $a ) {
			add_action( 'admin_post_moshai_backup_' . $a, array( __CLASS__, 'handle_' . $a ) );
		}
	}

	public static function tab( $tabs ) {
		$tabs['backup'] = array( __( 'Backups', 'ai-mcp' ), 'manage_options', 'dashicons-backup', array( __CLASS__, 'panel' ), 'system' );
		return $tabs;
	}

	private static function action_url() {
		return admin_url( 'admin-post.php' );
	}

	private static function form( $action, $inner, $class = '' ) {
		return '<form method="post" action="' . esc_url( self::action_url() ) . '" class="' . esc_attr( $class ) . '"><input type="hidden" name="action" value="moshai_backup_' . esc_attr( $action ) . '">' . wp_nonce_field( 'moshai_backup_' . $action, '_wpnonce', true, false ) . $inner . '</form>';
	}

	private static function card( $title, $body, $help = '', $icon = '' ) {
		return '<div class="mx-card"><h2>' . ( $icon ? '<span class="dashicons ' . esc_attr( $icon ) . '"></span>' : '' ) . esc_html( $title ) . '</h2>' . ( $help ? '<p class="mx-help">' . esc_html( $help ) . '</p>' : '' ) . $body . '</div>';
	}

	/* ---------- Panel ---------- */

	public static function panel() {
		$s       = MoshAI_Backup::settings();
		$backups = MoshAI_Backup::all();
		$next    = wp_next_scheduled( MoshAI_Backup::CRON );
		$total   = 0;
		foreach ( $backups as $m ) {
			$total += $m['size'];
		}

		echo '<div class="mx-page-head"><div><h2>' . esc_html__( 'Backups', 'ai-mcp' ) . '</h2><p class="mx-help">' . esc_html__( 'Database and file backups stored privately on this server. Any AI connected over MCP can make a backup before it changes things, list backups and restore the database.', 'ai-mcp' ) . '</p></div></div>';
		self::notice();

		$stats  = '<div class="mx-grid mx-grid-3">';
		$stats .= '<div class="mx-stat"><span class="mx-stat-val">' . (int) count( $backups ) . '</span><span class="mx-stat-label">' . esc_html__( 'Backups kept', 'ai-mcp' ) . '</span></div>';
		$stats .= '<div class="mx-stat"><span class="mx-stat-val">' . esc_html( MoshAI_Backup::size( $total ) ) . '</span><span class="mx-stat-label">' . esc_html__( 'Disk space used', 'ai-mcp' ) . '</span></div>';
		$stats .= '<div class="mx-stat"><span class="mx-stat-val">' . esc_html( $next ? wp_date( 'M j, H:i', $next ) : __( 'Off', 'ai-mcp' ) ) . '</span><span class="mx-stat-label">' . esc_html__( 'Next scheduled backup', 'ai-mcp' ) . '</span></div>';
		$stats .= '</div>';

		$run  = '<div class="mx-row"><label><input type="checkbox" name="parts[]" value="db" checked="checked"> ' . esc_html__( 'Database', 'ai-mcp' ) . '</label>';
		$run .= '<label><input type="checkbox" name="parts[]" value="files"' . ( in_array( 'files', $s['parts'], true ) ? ' checked="checked"' : '' ) . '> ' . esc_html( 'uploads' === $s['files_scope'] ? __( 'Files (uploads)', 'ai-mcp' ) : __( 'Files (wp-content)', 'ai-mcp' ) ) . '</label></div>';
		$run .= '<div class="mx-field"><label class="mx-label">' . esc_html__( 'Note (optional)', 'ai-mcp' ) . '</label><input type="text" name="note" maxlength="120" placeholder="' . esc_attr__( 'Before the homepage redesign', 'ai-mcp' ) . '"></div>';
		$run .= '<button type="submit" class="button button-primary">' . esc_html__( 'Back up now', 'ai-mcp' ) . '</button>';
		$run  = self::form( 'run', $run );

		MoshAI_Kses::out( $stats . '<div class="mx-grid mx-grid-2">' . self::card( __( 'New backup', 'ai-mcp' ), $run, __( 'Big sites can take a few minutes. Keep this tab open until it finishes.', 'ai-mcp' ), 'dashicons-plus-alt' ) . self::card( __( 'Schedule & storage', 'ai-mcp' ), self::settings_form( $s ), '', 'dashicons-clock' ) . '</div>' );
		self::upload_card();
		MoshAI_Kses::out( self::card( __( 'Your backups', 'ai-mcp' ), self::table( $backups ), __( 'Restore puts the database back as it was. A safety backup of the current database is made first. Files are restored by hand: download the zip and upload what you need.', 'ai-mcp' ), 'dashicons-backup' ) );
	}

	/**
	 * Upload a backup, or find files copied into the backup folder. Printed directly: the form needs
	 * enctype="multipart/form-data", and every value in it is escaped here.
	 */
	private static function upload_card() {
		$max  = (int) wp_max_upload_size();
		$form = '<form method="post" action="' . esc_url( self::action_url() ) . '" enctype="multipart/form-data">'
			. '<input type="hidden" name="action" value="moshai_backup_upload">' . wp_nonce_field( 'moshai_backup_upload', '_wpnonce', true, false )
			. '<div class="mx-field"><label class="mx-label" for="mxb-file">' . esc_html__( 'Backup file', 'ai-mcp' ) . '</label>'
			. '<input type="file" id="mxb-file" name="backup_file" accept=".sql,.gz,.zip" required="required">'
			/* translators: %s max upload size */
			. '<p class="mx-help">' . esc_html( sprintf( __( 'A database dump (.sql or .sql.gz, from this plugin, phpMyAdmin or another backup plugin), a zip holding a .sql, or a files zip. Largest upload this server takes: %s.', 'ai-mcp' ), size_format( $max ) ) ) . '</p></div>'
			. '<div class="mx-field"><label class="mx-label" for="mxb-note">' . esc_html__( 'Note (optional)', 'ai-mcp' ) . '</label><input type="text" id="mxb-note" name="note" maxlength="120"></div>'
			. '<button type="submit" class="button button-primary">' . esc_html__( 'Upload backup', 'ai-mcp' ) . '</button></form>';
		$scan = '<hr><p class="mx-help">' . esc_html__( 'File too big to upload? Copy it by FTP or your host\'s file manager into this folder, then scan:', 'ai-mcp' ) . '</p>'
			. '<p><code>' . esc_html( str_replace( ABSPATH, '/', MoshAI_Backup::dir() ) ) . '</code></p>'
			. '<form method="post" action="' . esc_url( self::action_url() ) . '"><input type="hidden" name="action" value="moshai_backup_scan">' . wp_nonce_field( 'moshai_backup_scan', '_wpnonce', true, false )
			. '<button type="submit" class="button">' . esc_html__( 'Scan the backup folder', 'ai-mcp' ) . '</button></form>';
		echo '<div class="mx-card"><h2><span class="dashicons dashicons-upload"></span>' . esc_html__( 'Upload a backup', 'ai-mcp' ) . '</h2>'
			. '<p class="mx-help">' . esc_html__( 'Restoring a database from another site replaces its users too: log in afterwards with an admin account from that site. This site keeps its own address.', 'ai-mcp' ) . '</p>'
			. $form . $scan . '</div>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- built from escaped parts above.
	}

	private static function settings_form( $s ) {
		$opt = function ( $value, $label, $current ) {
			return '<option value="' . esc_attr( $value ) . '"' . selected( $current, $value, false ) . '>' . esc_html( $label ) . '</option>';
		};
		$h  = '<div class="mx-field"><label class="mx-label">' . esc_html__( 'Automatic backups', 'ai-mcp' ) . '</label><select name="schedule">' . $opt( 'off', __( 'Off', 'ai-mcp' ), $s['schedule'] ) . $opt( 'daily', __( 'Every day (03:00)', 'ai-mcp' ), $s['schedule'] ) . $opt( 'weekly', __( 'Every week', 'ai-mcp' ), $s['schedule'] ) . '</select></div>';
		$h .= '<div class="mx-field"><label class="mx-label">' . esc_html__( 'Scheduled backups include', 'ai-mcp' ) . '</label><div class="mx-row"><label><input type="checkbox" name="parts[]" value="db"' . ( in_array( 'db', $s['parts'], true ) ? ' checked="checked"' : '' ) . '> ' . esc_html__( 'Database', 'ai-mcp' ) . '</label><label><input type="checkbox" name="parts[]" value="files"' . ( in_array( 'files', $s['parts'], true ) ? ' checked="checked"' : '' ) . '> ' . esc_html__( 'Files', 'ai-mcp' ) . '</label></div></div>';
		$h .= '<div class="mx-field"><label class="mx-label">' . esc_html__( 'Files to back up', 'ai-mcp' ) . '</label><select name="files_scope">' . $opt( 'content', __( 'Everything in wp-content (themes, plugins, uploads)', 'ai-mcp' ), $s['files_scope'] ) . $opt( 'uploads', __( 'Only uploads (media)', 'ai-mcp' ), $s['files_scope'] ) . '</select></div>';
		$h .= '<div class="mx-grid mx-grid-2"><div class="mx-field"><label class="mx-label">' . esc_html__( 'Backups to keep', 'ai-mcp' ) . '</label><input type="number" name="keep" min="1" max="50" value="' . (int) $s['keep'] . '"></div>';
		$h .= '<div class="mx-field"><label class="mx-label">' . esc_html__( 'Skip files bigger than (MB)', 'ai-mcp' ) . '</label><input type="number" name="max_file_mb" min="1" max="2048" value="' . (int) $s['max_file_mb'] . '"></div></div>';
		$h .= '<div class="mx-field"><label class="mx-label">' . esc_html__( 'Also skip these folders (inside wp-content, one per line)', 'ai-mcp' ) . '</label><textarea name="exclude" rows="3" placeholder="uploads/big-videos">' . esc_textarea( $s['exclude'] ) . '</textarea><p class="mx-help">' . esc_html__( 'Caches and other backup plugins\' folders are always skipped.', 'ai-mcp' ) . '</p></div>';
		$h .= '<button type="submit" class="button">' . esc_html__( 'Save', 'ai-mcp' ) . '</button>';
		return self::form( 'settings', $h );
	}

	private static function table( $backups ) {
		if ( ! $backups ) {
			return '<p class="mx-help">' . esc_html__( 'No backups yet.', 'ai-mcp' ) . '</p>';
		}
		$h = '<div class="mx-table-wrap"><table class="widefat mx-table"><thead><tr><th>' . esc_html__( 'Date', 'ai-mcp' ) . '</th><th>' . esc_html__( 'Contents', 'ai-mcp' ) . '</th><th>' . esc_html__( 'Size', 'ai-mcp' ) . '</th><th>' . esc_html__( 'Note', 'ai-mcp' ) . '</th><th>' . esc_html__( 'Actions', 'ai-mcp' ) . '</th></tr></thead><tbody>';
		foreach ( $backups as $m ) {
			$parts = '';
			if ( $m['db'] ) {
				$parts .= '<span class="mx-badge">' . esc_html__( 'Database', 'ai-mcp' ) . '</span> ';
			}
			if ( $m['files'] ) {
				$parts .= '<span class="mx-badge">' . esc_html__( 'Files', 'ai-mcp' ) . '</span>';
			}
			$note = esc_html( isset( $m['note'] ) ? $m['note'] : '' );
			if ( ! empty( $m['source'] ) && 'admin' !== $m['source'] ) {
				$note .= ' <span class="mx-badge is-off">' . esc_html( 'mcp' === $m['source'] ? 'AI / MCP' : ( 'upload' === $m['source'] ? __( 'Uploaded', 'ai-mcp' ) : $m['source'] ) ) . '</span>';
			}
			if ( ! empty( $m['warnings'] ) ) {
				$note .= '<br><small>' . esc_html( implode( ' ', (array) $m['warnings'] ) ) . '</small>';
			}
			$dl = '';
			foreach ( array( 'db' => __( 'Database', 'ai-mcp' ), 'files' => __( 'Files', 'ai-mcp' ) ) as $part => $label ) {
				if ( $m[ $part ] ) {
					$url = wp_nonce_url( add_query_arg( array( 'action' => 'moshai_backup_download', 'id' => $m['id'], 'part' => $part ), self::action_url() ), 'moshai_backup_download' );
					$dl .= '<a class="button button-small" href="' . esc_url( $url ) . '">' . esc_html( sprintf( /* translators: %s part */ __( 'Download %s', 'ai-mcp' ), strtolower( $label ) ) ) . '</a> ';
				}
			}
			$restore = '';
			if ( $m['db'] ) {
				$restore = '<details><summary>' . esc_html__( 'Restore database', 'ai-mcp' ) . '</summary>' . self::form( 'restore', '<input type="hidden" name="id" value="' . esc_attr( $m['id'] ) . '"><p class="mx-help">' . esc_html__( 'Type RESTORE to confirm. Everything changed in the database since this backup is replaced.', 'ai-mcp' ) . '</p><div class="mx-row"><input type="text" name="confirm" required="required" pattern="RESTORE" placeholder="RESTORE" autocomplete="off"><button type="submit" class="button">' . esc_html__( 'Restore', 'ai-mcp' ) . '</button></div>' ) . '</details>';
			}
			$delete = self::form( 'delete', '<input type="hidden" name="id" value="' . esc_attr( $m['id'] ) . '"><button type="submit" class="button-link button-link-delete">' . esc_html__( 'Delete', 'ai-mcp' ) . '</button>' );
			$h     .= '<tr><td><strong>' . esc_html( wp_date( 'M j, Y H:i', (int) $m['created'] ) ) . '</strong><br><small><code>' . esc_html( $m['id'] ) . '</code></small></td><td>' . $parts . '</td><td>' . esc_html( MoshAI_Backup::size( $m['size'] ) ) . '</td><td>' . $note . '</td><td>' . $dl . $restore . $delete . '</td></tr>';
		}
		return $h . '</tbody></table></div>';
	}

	private static function notice() {
		$msg = isset( $_GET['mxb'] ) ? sanitize_text_field( wp_unslash( $_GET['mxb'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification
		if ( '' === $msg ) {
			return;
		}
		$err = isset( $_GET['mxe'] ); // phpcs:ignore WordPress.Security.NonceVerification
		echo '<div class="notice ' . ( $err ? 'notice-error' : 'notice-success' ) . ' is-dismissible"><p>' . esc_html( $msg ) . '</p></div>';
	}

	/* ---------- Actions ---------- */

	private static function guard( $action ) {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'Sorry, you are not allowed to do that.', 'ai-mcp' ), 403 );
		}
		check_admin_referer( 'moshai_backup_' . $action );
	}

	private static function back( $msg, $error = false ) {
		$args = array( 'mxb' => rawurlencode( $msg ) );
		if ( $error ) {
			$args['mxe'] = 1;
		}
		wp_safe_redirect( add_query_arg( $args, MoshAI_Admin::url( 'backup' ) ) );
		exit;
	}

	private static function post( $key, $default = '' ) {
		return isset( $_POST[ $key ] ) ? wp_unslash( $_POST[ $key ] ) : $default; // phpcs:ignore WordPress.Security
	}

	public static function handle_run() {
		self::guard( 'run' );
		$parts = array_map( 'sanitize_key', (array) self::post( 'parts', array() ) );
		$res   = MoshAI_Backup::create( $parts, sanitize_text_field( (string) self::post( 'note' ) ), 'admin' );
		if ( is_wp_error( $res ) ) {
			self::back( $res->get_error_message(), true );
		}
		/* translators: %s size */
		self::back( sprintf( __( 'Backup done (%s).', 'ai-mcp' ), MoshAI_Backup::size( $res['size'] ) ) . ( $res['warnings'] ? ' ' . implode( ' ', $res['warnings'] ) : '' ) );
	}

	public static function handle_upload() {
		self::guard( 'upload' );
		// phpcs:ignore WordPress.Security.ValidatedSanitizedInput -- checked below, moved with move_uploaded_file().
		$f = isset( $_FILES['backup_file'] ) && is_array( $_FILES['backup_file'] ) ? $_FILES['backup_file'] : null;
		if ( ! $f || ! empty( $f['error'] ) || empty( $f['tmp_name'] ) || ! is_uploaded_file( $f['tmp_name'] ) ) {
			$code = $f && isset( $f['error'] ) ? (int) $f['error'] : 4;
			$msg  = in_array( $code, array( 1, 2 ), true )
				/* translators: %s max upload size */
				? sprintf( __( 'The file is bigger than this server accepts (%s). Copy it into the backup folder by FTP and use Scan instead.', 'ai-mcp' ), size_format( wp_max_upload_size() ) )
				: __( 'No file arrived. Pick a .sql, .sql.gz or .zip file and try again.', 'ai-mcp' );
			self::back( $msg, true );
		}
		$res = MoshAI_Backup::import_file( $f['tmp_name'], (string) $f['name'], sanitize_text_field( (string) self::post( 'note' ) ), true );
		if ( is_wp_error( $res ) ) {
			self::back( $res->get_error_message(), true );
		}
		/* translators: %s size */
		self::back( sprintf( __( 'Backup uploaded (%s).', 'ai-mcp' ), MoshAI_Backup::size( $res['size'] ) ) . ( $res['warnings'] ? ' ' . implode( ' ', $res['warnings'] ) : '' ) );
	}

	public static function handle_scan() {
		self::guard( 'scan' );
		$res = MoshAI_Backup::scan();
		/* translators: 1: files added, 2: files skipped */
		$msg = sprintf( __( 'Scan done: %1$d added, %2$d skipped.', 'ai-mcp' ), count( $res['added'] ), count( $res['skipped'] ) );
		if ( $res['skipped'] ) {
			$msg .= ' ' . implode( ' | ', array_slice( $res['skipped'], 0, 5 ) );
		}
		self::back( $msg, ! $res['added'] && $res['skipped'] );
	}

	public static function handle_delete() {
		self::guard( 'delete' );
		$ok = MoshAI_Backup::delete( sanitize_text_field( (string) self::post( 'id' ) ) );
		self::back( $ok ? __( 'Backup deleted.', 'ai-mcp' ) : __( 'Backup not found.', 'ai-mcp' ), ! $ok );
	}

	public static function handle_restore() {
		self::guard( 'restore' );
		if ( 'RESTORE' !== (string) self::post( 'confirm' ) ) {
			self::back( __( 'Type RESTORE to confirm.', 'ai-mcp' ), true );
		}
		$res = MoshAI_Backup::restore_db( sanitize_text_field( (string) self::post( 'id' ) ) );
		if ( is_wp_error( $res ) ) {
			self::back( $res->get_error_message(), true );
		}
		/* translators: %s backup id */
		self::back( sprintf( __( 'Database restored. Safety backup: %s.', 'ai-mcp' ), $res['safety'] ) );
	}

	public static function handle_settings() {
		self::guard( 'settings' );
		MoshAI_Backup::update_settings(
			array(
				'schedule'    => sanitize_key( (string) self::post( 'schedule', 'off' ) ),
				'parts'       => array_map( 'sanitize_key', (array) self::post( 'parts', array() ) ),
				'files_scope' => sanitize_key( (string) self::post( 'files_scope', 'content' ) ),
				'keep'        => (int) self::post( 'keep', 5 ),
				'max_file_mb' => (int) self::post( 'max_file_mb', 100 ),
				'exclude'     => (string) self::post( 'exclude' ),
			)
		);
		self::back( __( 'Backup settings saved.', 'ai-mcp' ) );
	}

	public static function handle_download() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'Sorry, you are not allowed to do that.', 'ai-mcp' ), 403 );
		}
		check_admin_referer( 'moshai_backup_download' );
		$id   = isset( $_GET['id'] ) ? sanitize_text_field( wp_unslash( $_GET['id'] ) ) : '';
		$part = isset( $_GET['part'] ) && 'files' === $_GET['part'] ? 'files' : 'db';
		$file = 'files' === $part ? MoshAI_Backup::file( $id, 'files' ) : MoshAI_Backup::db_file( $id );
		if ( ! $file || ! file_exists( $file ) ) {
			wp_die( esc_html__( 'Backup file not found.', 'ai-mcp' ), 404 );
		}
		while ( ob_get_level() ) {
			ob_end_clean();
		}
		nocache_headers();
		header( 'Content-Type: application/octet-stream' );
		header( 'Content-Disposition: attachment; filename="' . sanitize_file_name( wp_parse_url( home_url(), PHP_URL_HOST ) . '-' . basename( $file ) ) . '"' );
		header( 'Content-Length: ' . filesize( $file ) );
		readfile( $file ); // phpcs:ignore WordPress.WP.AlternativeFunctions
		exit;
	}
}

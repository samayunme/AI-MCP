<?php
/**
 * Backups module: database and file backups made by AI MCP itself, no other plugin needed.
 *
 * A backup is a set of files in a private folder inside uploads:
 *   <id>.json          manifest (what is inside, sizes, site URL, note)
 *   <id>-db.sql.gz     the database (tables with this site's prefix), one statement per line
 *   <id>-files.zip     wp-content (or only uploads), without caches and other backups
 * Backups can also be uploaded (.sql, .sql.gz, .zip) or copied into the folder and found with Scan.
 *
 * Backups run from the dashboard, on a schedule (WP-Cron) or by an AI through MCP, for example
 * "back up the site before you change anything". Database restores take a safety backup first.
 *
 * Folder layout:
 *   includes/class-backup-engine.php  dump and restore the database, zip the files
 *   includes/class-backup-admin.php   Backups screen (works without JavaScript)
 *   includes/class-backup-mcp.php     MCP tools: backup_list, backup_scan, backup_create, backup_delete, backup_restore, backup_settings
 *
 * @package AI_MCP
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

foreach ( array( 'engine', 'admin', 'mcp' ) as $moshai_bk_part ) {
	require_once __DIR__ . '/includes/class-backup-' . $moshai_bk_part . '.php';
}
unset( $moshai_bk_part );

class MoshAI_Backup {

	const OPTION = 'moshai_backup';
	const CRON   = 'moshai_backup_cron';
	const LOCK   = 'moshai_backup_running';

	public static function init() {
		add_action( self::CRON, array( __CLASS__, 'scheduled' ) );
		add_action( 'init', array( __CLASS__, 'schedule' ) );
		add_action( 'moshai_module_toggled', array( __CLASS__, 'toggled' ), 10, 2 );
		MoshAI_Backup_MCP::init();
		if ( is_admin() ) {
			MoshAI_Backup_Admin::init();
		}
	}

	/* ---------- Settings ---------- */

	public static function defaults() {
		return array(
			'schedule'    => 'off',     // off | daily | weekly
			'parts'       => array( 'db', 'files' ),
			'files_scope' => 'content', // content (whole wp-content) | uploads
			'keep'        => 5,
			'max_file_mb' => 100,
			'exclude'     => '',
		);
	}

	public static function settings() {
		$saved = get_option( self::OPTION, array() );
		$s     = array_merge( self::defaults(), is_array( $saved ) ? $saved : array() );
		return self::clean( $s );
	}

	public static function clean( $s ) {
		$d   = self::defaults();
		$out = array();
		$out['schedule']    = in_array( isset( $s['schedule'] ) ? $s['schedule'] : '', array( 'off', 'daily', 'weekly' ), true ) ? $s['schedule'] : $d['schedule'];
		$parts              = isset( $s['parts'] ) ? (array) $s['parts'] : $d['parts'];
		$out['parts']       = array_values( array_intersect( array( 'db', 'files' ), $parts ) );
		$out['parts']       = $out['parts'] ? $out['parts'] : array( 'db' );
		$out['files_scope'] = isset( $s['files_scope'] ) && 'uploads' === $s['files_scope'] ? 'uploads' : 'content';
		$out['keep']        = max( 1, min( 50, isset( $s['keep'] ) ? (int) $s['keep'] : $d['keep'] ) );
		$out['max_file_mb'] = max( 1, min( 2048, isset( $s['max_file_mb'] ) ? (int) $s['max_file_mb'] : $d['max_file_mb'] ) );
		$out['exclude']     = isset( $s['exclude'] ) ? sanitize_textarea_field( (string) $s['exclude'] ) : '';
		return $out;
	}

	/** Save settings (partial arrays allowed) and reschedule. */
	public static function update_settings( $changes ) {
		$s = array_merge( self::settings(), (array) $changes );
		$s = self::clean( $s );
		update_option( self::OPTION, $s, false );
		wp_clear_scheduled_hook( self::CRON );
		self::schedule();
		return $s;
	}

	/* ---------- Schedule ---------- */

	public static function schedule() {
		$s = self::settings();
		if ( 'off' === $s['schedule'] ) {
			if ( wp_next_scheduled( self::CRON ) ) {
				wp_clear_scheduled_hook( self::CRON );
			}
			return;
		}
		if ( ! wp_next_scheduled( self::CRON ) ) {
			// First run tonight at 03:00 site time, when traffic is low.
			$tz   = wp_timezone();
			$next = new DateTime( 'tomorrow 03:00', $tz );
			wp_schedule_event( $next->getTimestamp(), 'daily' === $s['schedule'] ? 'daily' : 'weekly', self::CRON );
		}
	}

	public static function toggled( $id, $on ) {
		if ( 'backup' === $id && ! $on ) {
			wp_clear_scheduled_hook( self::CRON );
		}
	}

	public static function scheduled() {
		$s = self::settings();
		self::create( $s['parts'], __( 'Scheduled backup', 'ai-mcp' ), 'schedule' );
	}

	/* ---------- Storage ---------- */

	/** Private folder in uploads with a random name, blocked from the web. */
	public static function dir() {
		$key = (string) get_option( 'moshai_backup_dir_key', '' );
		if ( ! preg_match( '/^[a-z0-9]{16}$/', $key ) ) {
			$key = strtolower( wp_generate_password( 16, false, false ) );
			update_option( 'moshai_backup_dir_key', $key, false );
		}
		$up  = wp_upload_dir( null, false );
		$dir = trailingslashit( $up['basedir'] ) . 'ai-mcp-backups-' . $key . '/';
		if ( ! is_dir( $dir ) ) {
			wp_mkdir_p( $dir );
		}
		$guards = array(
			'index.php'  => "<?php\n// Silence is golden.\n",
			'.htaccess'  => "Require all denied\nDeny from all\n",
			'web.config' => "<?xml version=\"1.0\"?>\n<configuration><system.webServer><authorization><deny users=\"*\" /></authorization></system.webServer></configuration>\n",
		);
		foreach ( $guards as $f => $body ) {
			if ( ! file_exists( $dir . $f ) ) {
				@file_put_contents( $dir . $f, $body ); // phpcs:ignore
			}
		}
		return $dir;
	}

	public static function valid_id( $id ) {
		return is_string( $id ) && (bool) preg_match( '/^\d{8}-\d{6}-[a-z0-9]{4}$/', $id );
	}

	public static function file( $id, $part ) {
		if ( ! self::valid_id( $id ) ) {
			return '';
		}
		$map = array(
			'manifest' => $id . '.json',
			'db'       => $id . '-db.sql.gz',
			'db_plain' => $id . '-db.sql',
			'files'    => $id . '-files.zip',
		);
		return isset( $map[ $part ] ) ? self::dir() . $map[ $part ] : '';
	}

	/** Database file of a backup (gzip when the server has zlib, plain SQL otherwise). */
	public static function db_file( $id ) {
		$gz = self::file( $id, 'db' );
		if ( $gz && file_exists( $gz ) ) {
			return $gz;
		}
		$plain = self::file( $id, 'db_plain' );
		return $plain && file_exists( $plain ) ? $plain : '';
	}

	/* ---------- Backups ---------- */

	public static function get( $id ) {
		$f = self::file( $id, 'manifest' );
		if ( ! $f || ! file_exists( $f ) ) {
			return null;
		}
		$m = json_decode( (string) file_get_contents( $f ), true ); // phpcs:ignore
		if ( ! is_array( $m ) ) {
			return null;
		}
		$m['id']    = $id;
		$db         = self::db_file( $id );
		$zip        = self::file( $id, 'files' );
		$m['db']    = $db ? (int) filesize( $db ) : 0;
		$m['files'] = file_exists( $zip ) ? (int) filesize( $zip ) : 0;
		$m['size']  = $m['db'] + $m['files'];
		return $m;
	}

	/** Every backup, newest first. */
	public static function all() {
		$out = array();
		$found = glob( self::dir() . '*.json' );
		foreach ( $found ? $found : array() as $f ) {
			$id = basename( $f, '.json' );
			$m  = self::valid_id( $id ) ? self::get( $id ) : null;
			if ( $m ) {
				$out[] = $m;
			}
		}
		usort(
			$out,
			function ( $a, $b ) {
				return strcmp( $b['id'], $a['id'] );
			}
		);
		return $out;
	}

	/**
	 * Make a backup now. $parts: array with 'db' and/or 'files'. Returns the manifest or WP_Error.
	 */
	public static function create( $parts = array( 'db', 'files' ), $note = '', $source = 'admin', $protect = '' ) {
		$parts = array_values( array_intersect( array( 'db', 'files' ), (array) $parts ) );
		if ( ! $parts ) {
			return new WP_Error( 'moshai_backup', __( 'Pick the database, the files or both.', 'ai-mcp' ) );
		}
		if ( get_transient( self::LOCK ) ) {
			return new WP_Error( 'moshai_backup_busy', __( 'A backup is already running. Try again in a few minutes.', 'ai-mcp' ) );
		}
		set_transient( self::LOCK, time(), 30 * MINUTE_IN_SECONDS );
		self::long_request();

		$id       = wp_date( 'Ymd-His' ) . '-' . strtolower( wp_generate_password( 4, false, false ) );
		$settings = self::settings();
		$started  = microtime( true );
		$manifest = array(
			'version'  => 1,
			'created'  => time(),
			'note'     => sanitize_text_field( (string) $note ),
			'source'   => sanitize_key( (string) $source ),
			'parts'    => $parts,
			'site_url' => home_url( '/' ),
			'wp'       => get_bloginfo( 'version' ),
			'plugin'   => defined( 'MOSHAI_VERSION' ) ? MOSHAI_VERSION : '',
			'prefix'   => $GLOBALS['wpdb']->prefix,
			'scope'    => in_array( 'files', $parts, true ) ? $settings['files_scope'] : '',
			'warnings' => array(),
		);

		try {
			if ( in_array( 'db', $parts, true ) ) {
				$db = MoshAI_Backup_Engine::dump_db( self::dir() . $id . '-db.sql' );
				if ( is_wp_error( $db ) ) {
					throw new Exception( $db->get_error_message() );
				}
				$manifest['tables'] = $db['tables'];
				$manifest['rows']   = $db['rows'];
			}
			if ( in_array( 'files', $parts, true ) ) {
				$files = MoshAI_Backup_Engine::zip_files( self::file( $id, 'files' ), $settings );
				if ( is_wp_error( $files ) ) {
					$manifest['warnings'][] = $files->get_error_message();
					$manifest['parts']      = array_values( array_diff( $manifest['parts'], array( 'files' ) ) );
				} else {
					$manifest['file_count'] = $files['count'];
					$manifest['skipped']    = $files['skipped'];
				}
			}
		} catch ( Throwable $e ) {
			self::delete( $id );
			delete_transient( self::LOCK );
			return new WP_Error( 'moshai_backup_failed', __( 'Backup failed: ', 'ai-mcp' ) . $e->getMessage() );
		}

		$manifest['seconds'] = round( microtime( true ) - $started, 1 );
		file_put_contents( self::file( $id, 'manifest' ), wp_json_encode( $manifest ) ); // phpcs:ignore
		delete_transient( self::LOCK );
		self::prune( $settings['keep'], $protect );
		update_option( 'moshai_backup_last', array( 'id' => $id, 'time' => time() ), false );
		return self::get( $id );
	}

	public static function delete( $id ) {
		if ( ! self::valid_id( $id ) ) {
			return false;
		}
		$found = false;
		foreach ( array( 'manifest', 'db', 'db_plain', 'files' ) as $part ) {
			$f = self::file( $id, $part );
			if ( $f && file_exists( $f ) ) {
				wp_delete_file( $f );
				$found = true;
			}
		}
		return $found;
	}

	/** Keep the newest $keep backups (safety backups count too). $protect is never deleted. */
	public static function prune( $keep, $protect = '' ) {
		$all = self::all();
		foreach ( array_slice( $all, max( 1, (int) $keep ) ) as $m ) {
			if ( $m['id'] !== $protect ) {
				self::delete( $m['id'] );
			}
		}
	}

	/* ---------- Upload & scan ---------- */

	/** Files a backup can be made from: .sql, .sql.gz / .gz, or .zip (files, or a zip holding one .sql). */
	public static function importable( $name ) {
		$n = strtolower( (string) $name );
		return (bool) preg_match( '/\.(sql|sql\.gz|gz|zip)$/', $n );
	}

	/**
	 * Add a backup from a file: an upload ($uploaded = true, moved with move_uploaded_file) or a file
	 * already sitting in the backup folder (renamed). Returns the manifest or WP_Error.
	 */
	public static function import_file( $src, $name, $note = '', $uploaded = false ) {
		$name = sanitize_file_name( wp_basename( (string) $name ) );
		$low  = strtolower( $name );
		if ( ! self::importable( $low ) || ! is_file( $src ) ) {
			return new WP_Error( 'moshai_backup_type', __( 'Use a .sql, .sql.gz or .zip file.', 'ai-mcp' ) );
		}
		$head = (string) file_get_contents( $src, false, null, 0, 4 ); // phpcs:ignore
		$is_gz  = "\x1f\x8b" === substr( $head, 0, 2 );
		$is_zip = 'PK' === substr( $head, 0, 2 );
		if ( ( '.zip' === substr( $low, -4 ) && ! $is_zip ) || ( '.gz' === substr( $low, -3 ) && ! $is_gz ) ) {
			return new WP_Error( 'moshai_backup_type', __( 'The file is damaged or not what its name says.', 'ai-mcp' ) );
		}

		$id   = wp_date( 'Ymd-His' ) . '-' . strtolower( wp_generate_password( 4, false, false ) );
		$part = 'files';
		if ( $is_gz ) {
			$dest = self::file( $id, 'db' );
			$part = 'db';
		} elseif ( $is_zip ) {
			$sql = MoshAI_Backup_Engine::zip_sql_entry( $src );
			if ( $sql ) {
				$part = 'db';
				$dest = self::file( $id, 'db_plain' );
			} else {
				$dest = self::file( $id, 'files' );
			}
		} else {
			$dest = self::file( $id, 'db_plain' );
			$part = 'db';
		}

		if ( $is_zip && 'db' === $part ) {
			// A zip that only carries a database dump (exports from phpMyAdmin or other backup plugins): unpack the .sql.
			$ok = MoshAI_Backup_Engine::extract_entry( $src, $sql, $dest );
			if ( $uploaded ) {
				@unlink( $src ); // phpcs:ignore
			} elseif ( $ok ) {
				@unlink( $src ); // phpcs:ignore
			}
		} else {
			$ok = $uploaded ? move_uploaded_file( $src, $dest ) : @rename( $src, $dest ); // phpcs:ignore
		}
		if ( ! $ok || ! file_exists( $dest ) ) {
			return new WP_Error( 'moshai_backup_move', __( 'Could not save the file in the backup folder. Check the folder is writable.', 'ai-mcp' ) );
		}

		$manifest = array(
			'version'  => 1,
			'created'  => time(),
			'note'     => trim( sanitize_text_field( (string) $note ) . ' ' . sprintf( /* translators: %s file name */ __( '(uploaded: %s)', 'ai-mcp' ), $name ) ),
			'source'   => 'upload',
			'parts'    => array( $part ),
			'site_url' => '',
			'wp'       => '',
			'plugin'   => defined( 'MOSHAI_VERSION' ) ? MOSHAI_VERSION : '',
			'prefix'   => 'db' === $part ? MoshAI_Backup_Engine::detect_prefix( $dest ) : '',
			'scope'    => 'files' === $part ? 'upload' : '',
			'warnings' => array(),
		);
		if ( 'db' === $part && '' !== $manifest['prefix'] && $manifest['prefix'] !== $GLOBALS['wpdb']->prefix ) {
			/* translators: 1: prefix in file, 2: prefix of this site */
			$manifest['warnings'][] = sprintf( __( 'Its tables start with %1$s, this site uses %2$s: it cannot be restored here.', 'ai-mcp' ), $manifest['prefix'], $GLOBALS['wpdb']->prefix );
		}
		file_put_contents( self::file( $id, 'manifest' ), wp_json_encode( $manifest ) ); // phpcs:ignore
		return self::get( $id );
	}

	/** Turn .sql / .sql.gz / .zip files copied into the backup folder (FTP, file manager) into backups. */
	public static function scan() {
		$dir   = self::dir();
		$found = glob( $dir . '*' );
		$added = array();
		$skip  = array();
		foreach ( $found ? $found : array() as $f ) {
			$name = wp_basename( $f );
			if ( ! is_file( $f ) || in_array( $name, array( 'index.php', '.htaccess', 'web.config' ), true ) ) {
				continue;
			}
			if ( preg_match( '/^\d{8}-\d{6}-[a-z0-9]{4}(\.json|-db\.sql|-db\.sql\.gz|-files\.zip)$/', $name ) ) {
				continue; // Already part of a backup.
			}
			if ( ! self::importable( $name ) ) {
				$skip[] = $name;
				continue;
			}
			$res = self::import_file( $f, $name, __( 'Found in the backup folder', 'ai-mcp' ), false );
			if ( is_wp_error( $res ) ) {
				$skip[] = $name . ': ' . $res->get_error_message();
			} else {
				$added[] = self::summary( $res );
			}
		}
		return array(
			'added'   => $added,
			'skipped' => $skip,
		);
	}

	/**
	 * Restore the database of a backup. A safety backup of the current database is made first.
	 * Files are not restored automatically: download the zip and upload what you need.
	 */
	public static function restore_db( $id, $force_other_site = false ) {
		$m = self::get( $id );
		if ( ! $m ) {
			return new WP_Error( 'moshai_backup_missing', __( 'Backup not found.', 'ai-mcp' ) );
		}
		$file = self::db_file( $id );
		if ( ! $file ) {
			return new WP_Error( 'moshai_backup_no_db', __( 'This backup has no database.', 'ai-mcp' ) );
		}
		if ( ! $force_other_site && '' !== (string) $m['site_url'] && untrailingslashit( (string) $m['site_url'] ) !== untrailingslashit( home_url( '/' ) ) ) {
			return new WP_Error( 'moshai_backup_other_site', sprintf( /* translators: %s url */ __( 'This backup was made on %s. Restoring it here would point the site to that address.', 'ai-mcp' ), $m['site_url'] ) );
		}
		if ( '' !== (string) $m['prefix'] && $m['prefix'] !== $GLOBALS['wpdb']->prefix ) {
			return new WP_Error( 'moshai_backup_prefix', __( 'This backup uses a different table prefix.', 'ai-mcp' ) );
		}
		$safety = self::create( array( 'db' ), sprintf( /* translators: %s backup id */ __( 'Safety copy before restoring %s', 'ai-mcp' ), $id ), 'restore', $id );
		if ( is_wp_error( $safety ) ) {
			return $safety;
		}
		set_transient( self::LOCK, time(), 30 * MINUTE_IN_SECONDS );
		self::long_request();
		$keep = self::preserve();
		$res  = MoshAI_Backup_Engine::restore_db( $file );
		self::put_back( $keep );
		delete_transient( self::LOCK );
		wp_cache_flush();
		if ( is_wp_error( $res ) ) {
			return $res;
		}
		return array(
			'restored'   => $id,
			'statements' => $res['statements'],
			'safety'     => $safety['id'],
			'note'       => __( 'Database restored. If something looks wrong, restore the safety backup.', 'ai-mcp' ),
		);
	}

	/**
	 * What must survive a restore: the backup folder key, backup settings, this site's address and the
	 * current MCP access token (so the AI or app that asked for the restore stays connected).
	 */
	private static function preserve() {
		$settings = get_option( MoshAI_Settings::KEY, array() );
		return array(
			'options' => array(
				'moshai_backup_dir_key' => get_option( 'moshai_backup_dir_key' ),
				self::OPTION            => get_option( self::OPTION ),
				'siteurl'               => get_option( 'siteurl' ),
				'home'                  => get_option( 'home' ),
			),
			'token'   => is_array( $settings ) && isset( $settings['mcp_token_hash'] ) ? (string) $settings['mcp_token_hash'] : '',
		);
	}

	private static function put_back( $keep ) {
		wp_cache_flush();
		foreach ( $keep['options'] as $k => $v ) {
			if ( false !== $v && null !== $v ) {
				update_option( $k, $v, false );
			}
		}
		if ( '' !== $keep['token'] ) {
			$settings = get_option( MoshAI_Settings::KEY, array() );
			$settings = is_array( $settings ) ? $settings : array();
			$settings['mcp_token_hash'] = $keep['token'];
			update_option( MoshAI_Settings::KEY, $settings, false );
		}
	}

	private static function long_request() {
		if ( function_exists( 'set_time_limit' ) ) {
			@set_time_limit( 0 ); // phpcs:ignore
		}
		if ( function_exists( 'ignore_user_abort' ) ) {
			ignore_user_abort( true );
		}
		wp_raise_memory_limit( 'admin' );
	}

	public static function size( $bytes ) {
		return size_format( (int) $bytes, 1 );
	}

	/** Short public view of a backup for MCP and lists. */
	public static function summary( $m ) {
		return array(
			'id'       => $m['id'],
			'date'     => wp_date( 'Y-m-d H:i', (int) $m['created'] ),
			'parts'    => $m['parts'],
			'size'     => self::size( $m['size'] ),
			'database' => $m['db'] ? self::size( $m['db'] ) : '',
			'files'    => $m['files'] ? self::size( $m['files'] ) : '',
			'note'     => isset( $m['note'] ) ? $m['note'] : '',
			'source'   => isset( $m['source'] ) ? $m['source'] : '',
			'warnings' => isset( $m['warnings'] ) ? $m['warnings'] : array(),
		);
	}
}

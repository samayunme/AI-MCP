<?php
/**
 * Backup engine: database dump and restore, file archive.
 *
 * The dump writes one SQL statement per line (values are escaped, so real line breaks never
 * appear inside a statement). That keeps the restore simple and memory-safe: read a line, run it.
 * Rows are read in batches, so big tables never sit in memory at once.
 *
 * @package AI_MCP
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class MoshAI_Backup_Engine {

	const BATCH = 500;

	/** Tables of this site (same prefix). On multisite, other sites' tables are left out. */
	public static function tables() {
		global $wpdb;
		$like   = $wpdb->esc_like( $wpdb->prefix ) . '%';
		$tables = (array) $wpdb->get_col( $wpdb->prepare( 'SHOW TABLES LIKE %s', $like ) ); // phpcs:ignore WordPress.DB
		if ( is_multisite() && is_main_site() ) {
			$tables = array_filter(
				$tables,
				function ( $t ) use ( $wpdb ) {
					return ! preg_match( '/^' . preg_quote( $wpdb->prefix, '/' ) . '\d+_/', $t );
				}
			);
		}
		return array_values( $tables );
	}

	/**
	 * Dump the database to $path (.sql). Compresses to $path.gz when zlib is available.
	 * Returns array( tables, rows, file ) or WP_Error.
	 */
	public static function dump_db( $path ) {
		global $wpdb;
		$gz  = function_exists( 'gzopen' );
		$out = $gz ? $path . '.gz' : $path;
		$fh  = $gz ? gzopen( $out, 'wb6' ) : fopen( $out, 'wb' ); // phpcs:ignore WordPress.WP.AlternativeFunctions
		if ( ! $fh ) {
			return new WP_Error( 'moshai_backup_write', __( 'Cannot write to the backup folder. Check the uploads folder permissions.', 'ai-mcp' ) );
		}
		$write = function ( $line ) use ( $fh, $gz ) {
			if ( $gz ) {
				gzwrite( $fh, $line . "\n" );
			} else {
				fwrite( $fh, $line . "\n" ); // phpcs:ignore WordPress.WP.AlternativeFunctions
			}
		};

		$write( '-- AI MCP backup of ' . home_url( '/' ) . ' on ' . gmdate( 'c' ) );
		$write( '/*!40101 SET NAMES ' . ( $wpdb->charset ? $wpdb->charset : 'utf8mb4' ) . ' */;' );
		$write( 'SET FOREIGN_KEY_CHECKS=0;' );
		$write( "SET SQL_MODE='NO_AUTO_VALUE_ON_ZERO';" );

		$total  = 0;
		$tables = self::tables();
		foreach ( $tables as $table ) {
			$q      = '`' . str_replace( '`', '``', $table ) . '`';
			$create = $wpdb->get_row( 'SHOW CREATE TABLE ' . $q, ARRAY_N ); // phpcs:ignore WordPress.DB
			if ( empty( $create[1] ) ) {
				continue;
			}
			$write( 'DROP TABLE IF EXISTS ' . $q . ';' );
			$write( str_replace( array( "\r", "\n" ), ' ', $create[1] ) . ';' );

			$offset = 0;
			do {
				$rows = $wpdb->get_results( 'SELECT * FROM ' . $q . ' LIMIT ' . (int) $offset . ', ' . self::BATCH, ARRAY_A ); // phpcs:ignore WordPress.DB
				if ( $wpdb->last_error ) {
					if ( $gz ) {
						gzclose( $fh );
					} else {
						fclose( $fh ); // phpcs:ignore WordPress.WP.AlternativeFunctions
					}
					return new WP_Error( 'moshai_backup_db', $table . ': ' . $wpdb->last_error );
				}
				if ( $rows ) {
					$cols   = '(`' . implode( '`, `', array_map( array( __CLASS__, 'col' ), array_keys( $rows[0] ) ) ) . '`)';
					$values = array();
					$bytes  = 0;
					foreach ( $rows as $row ) {
						$v        = '(' . implode( ', ', array_map( array( __CLASS__, 'value' ), array_values( $row ) ) ) . ')';
						$values[] = $v;
						$bytes   += strlen( $v );
						// Small statements stay under MySQL's max_allowed_packet, even with big Elementor rows.
						if ( count( $values ) >= 50 || $bytes > 512 * KB_IN_BYTES ) {
							$write( 'INSERT INTO ' . $q . ' ' . $cols . ' VALUES ' . implode( ', ', $values ) . ';' );
							$values = array();
							$bytes  = 0;
						}
					}
					if ( $values ) {
						$write( 'INSERT INTO ' . $q . ' ' . $cols . ' VALUES ' . implode( ', ', $values ) . ';' );
					}
					$total += count( $rows );
				}
				$offset += self::BATCH;
			} while ( $rows && count( $rows ) === self::BATCH );
		}
		$write( 'SET FOREIGN_KEY_CHECKS=1;' );
		if ( $gz ) {
			gzclose( $fh );
		} else {
			fclose( $fh ); // phpcs:ignore WordPress.WP.AlternativeFunctions
		}
		return array(
			'tables' => count( $tables ),
			'rows'   => $total,
			'file'   => $out,
		);
	}

	public static function col( $name ) {
		return str_replace( '`', '``', (string) $name );
	}

	/** One SQL value. Line breaks are escaped so every statement stays on one line. */
	public static function value( $v ) {
		global $wpdb;
		if ( null === $v ) {
			return 'NULL';
		}
		// esc_sql() hides "%" behind a placeholder; take it back out so the data is stored as is.
		$v = $wpdb->remove_placeholder_escape( esc_sql( (string) $v ) );
		$v = str_replace( array( "\r", "\n" ), array( '\\r', '\\n' ), $v );
		return "'" . $v . "'";
	}

	/** Run every statement of a dump made by dump_db(). */
	public static function restore_db( $file ) {
		global $wpdb;
		$gz = '.gz' === substr( $file, -3 );
		$fh = $gz ? gzopen( $file, 'rb' ) : fopen( $file, 'rb' ); // phpcs:ignore WordPress.WP.AlternativeFunctions
		if ( ! $fh ) {
			return new WP_Error( 'moshai_backup_read', __( 'Cannot read the backup file.', 'ai-mcp' ) );
		}
		$count   = 0;
		$tables  = 0;
		$errors  = array();
		$prefix  = $wpdb->prefix;
		$dropped = array();
		$buf     = '';
		// Reads this plugin's dumps and standard mysqldump / phpMyAdmin exports (multi-line CREATE TABLE).
		$allowed = '/^(DROP TABLE IF EXISTS|CREATE TABLE|INSERT INTO|LOCK TABLES|UNLOCK TABLES|SET |\/\*!40101 SET NAMES|\/\*!40000 ALTER TABLE)/i';
		$named   = '/^(DROP TABLE IF EXISTS|CREATE TABLE(?: IF NOT EXISTS)?|INSERT INTO|LOCK TABLES|\/\*!40000 ALTER TABLE)\s+`([^`]+)`/i';
		while ( true ) {
			$line = $gz ? gzgets( $fh ) : fgets( $fh );
			if ( false === $line ) {
				break;
			}
			$line = rtrim( $line, "\r\n" );
			if ( '' === $buf ) {
				$t = ltrim( $line );
				if ( '' === $t || 0 === strpos( $t, '--' ) || 0 === strpos( $t, '#' ) ) {
					continue;
				}
				if ( 0 === strpos( $t, '/*' ) && '*/' === substr( rtrim( $t ), -2 ) ) {
					continue; // One-line comment without a semicolon (MariaDB sandbox line and similar).
				}
			}
			$buf .= ( '' === $buf ? '' : "\n" ) . $line;
			if ( ';' !== substr( rtrim( $line ), -1 ) ) {
				if ( strlen( $buf ) > 64 * MB_IN_BYTES ) {
					$errors[] = __( 'A statement is too long to restore.', 'ai-mcp' );
					$buf      = '';
				}
				continue;
			}
			$stmt = ltrim( $buf );
			$buf  = '';
			// Only plain table statements, and only on this site's tables.
			if ( ! preg_match( $allowed, $stmt ) ) {
				continue;
			}
			if ( preg_match( $named, $stmt, $m ) ) {
				if ( 0 !== strpos( $m[2], $prefix ) ) {
					continue;
				}
				// Exports without DROP TABLE: drop first so CREATE does not fail on an existing table.
				if ( 0 === stripos( $m[1], 'DROP' ) ) {
					$dropped[ $m[2] ] = true;
				} elseif ( 0 === stripos( $m[1], 'CREATE' ) ) {
					if ( empty( $dropped[ $m[2] ] ) ) {
						$wpdb->query( 'DROP TABLE IF EXISTS `' . esc_sql( $m[2] ) . '`' ); // phpcs:ignore WordPress.DB
						$dropped[ $m[2] ] = true;
					}
					++$tables;
				}
			}
			$ok = $wpdb->query( $stmt ); // phpcs:ignore WordPress.DB
			if ( false === $ok ) {
				$errors[] = substr( $wpdb->last_error, 0, 200 );
				if ( count( $errors ) > 20 ) {
					break;
				}
			}
			++$count;
		}
		if ( $gz ) {
			gzclose( $fh );
		} else {
			fclose( $fh ); // phpcs:ignore WordPress.WP.AlternativeFunctions
		}
		if ( 0 === $tables && 0 === $count ) {
			/* translators: %s table prefix */
			return new WP_Error( 'moshai_backup_restore', sprintf( __( 'Nothing to restore: the file has no tables starting with %s.', 'ai-mcp' ), $prefix ) );
		}
		if ( $errors && $count < 3 ) {
			return new WP_Error( 'moshai_backup_restore', implode( ' | ', $errors ) );
		}
		return array(
			'statements' => $count,
			'errors'     => $errors,
		);
	}

	/** Folders inside wp-content that never go into a backup. */
	public static function skip_dirs() {
		$skip = array( 'cache', 'upgrade', 'upgrade-temp-backup', 'wflogs', 'ai1wm-backups', 'updraft', 'backups-dup-lite', 'backups-dup-pro', 'wpvividbackups', 'backwpup', 'et-cache', 'litespeed', 'w3tc-config', 'mu-plugins/cache' );
		return (array) apply_filters( 'moshai_backup_skip_dirs', $skip );
	}

	/**
	 * Zip wp-content (or only uploads) into $zip_path.
	 * Leaves out caches, other backups, this plugin's backups and files over the size limit.
	 */
	public static function zip_files( $zip_path, $settings ) {
		if ( ! class_exists( 'ZipArchive' ) ) {
			return new WP_Error( 'moshai_backup_zip', __( 'Files were not backed up: the PHP zip extension is missing on this server. The database backup is complete.', 'ai-mcp' ) );
		}
		$root = 'uploads' === $settings['files_scope'] ? wp_upload_dir( null, false )['basedir'] : WP_CONTENT_DIR;
		$root = untrailingslashit( wp_normalize_path( $root ) );
		$own  = untrailingslashit( wp_normalize_path( MoshAI_Backup::dir() ) );
		$max  = (int) $settings['max_file_mb'] * MB_IN_BYTES;

		$skip = array();
		foreach ( self::skip_dirs() as $d ) {
			$skip[] = untrailingslashit( wp_normalize_path( WP_CONTENT_DIR . '/' . $d ) );
		}
		foreach ( preg_split( '/[\r\n]+/', (string) $settings['exclude'] ) as $d ) {
			$d = trim( str_replace( '\\', '/', $d ), "/ \t" );
			if ( '' !== $d && false === strpos( $d, '..' ) ) {
				$skip[] = untrailingslashit( wp_normalize_path( WP_CONTENT_DIR . '/' . $d ) );
			}
		}

		$zip = new ZipArchive();
		if ( true !== $zip->open( $zip_path, ZipArchive::CREATE | ZipArchive::OVERWRITE ) ) {
			return new WP_Error( 'moshai_backup_zip', __( 'Cannot create the zip file.', 'ai-mcp' ) );
		}
		$base    = basename( $root );
		$count   = 0;
		$skipped = array();
		$it      = new RecursiveIteratorIterator(
			new RecursiveCallbackFilterIterator(
				new RecursiveDirectoryIterator( $root, FilesystemIterator::SKIP_DOTS ),
				function ( $f ) use ( $skip, $own ) {
					$p = wp_normalize_path( $f->getPathname() );
					if ( $f->isLink() ) {
						return false;
					}
					if ( $f->isDir() ) {
						if ( 0 === strpos( $p . '/', $own . '/' ) ) {
							return false;
						}
						foreach ( $skip as $s ) {
							if ( $p === $s || 0 === strpos( $p . '/', $s . '/' ) ) {
								return false;
							}
						}
					}
					return true;
				}
			),
			RecursiveIteratorIterator::LEAVES_ONLY
		);
		foreach ( $it as $f ) {
			if ( ! $f->isFile() || ! $f->isReadable() ) {
				continue;
			}
			$p = wp_normalize_path( $f->getPathname() );
			if ( $f->getSize() > $max ) {
				if ( count( $skipped ) < 50 ) {
					$skipped[] = substr( $p, strlen( $root ) + 1 ) . ' (' . size_format( $f->getSize() ) . ')';
				}
				continue;
			}
			$zip->addFile( $p, $base . '/' . substr( $p, strlen( $root ) + 1 ) );
			++$count;
		}
		if ( ! $zip->close() ) {
			return new WP_Error( 'moshai_backup_zip', __( 'The zip file could not be written (disk full?).', 'ai-mcp' ) );
		}
		return array(
			'count'   => $count,
			'skipped' => $skipped,
		);
	}

	/** Table prefix of a dump, read from its first CREATE TABLE for an options table. '' when unknown. */
	public static function detect_prefix( $file ) {
		$gz = '.gz' === substr( $file, -3 );
		$fh = $gz ? gzopen( $file, 'rb' ) : fopen( $file, 'rb' ); // phpcs:ignore WordPress.WP.AlternativeFunctions
		if ( ! $fh ) {
			return '';
		}
		$found = '';
		$read  = 0;
		while ( $read < 20 * MB_IN_BYTES ) {
			$line = $gz ? gzgets( $fh ) : fgets( $fh );
			if ( false === $line ) {
				break;
			}
			$read += strlen( $line );
			if ( preg_match( '/^CREATE TABLE(?: IF NOT EXISTS)?\s+`([A-Za-z0-9_]*?)options`/i', ltrim( $line ), $m ) ) {
				$found = $m[1];
				break;
			}
		}
		if ( $gz ) {
			gzclose( $fh );
		} else {
			fclose( $fh ); // phpcs:ignore WordPress.WP.AlternativeFunctions
		}
		return $found;
	}

	/** Name of the .sql inside a zip that holds nothing else but database dumps, or ''. */
	public static function zip_sql_entry( $zip_file ) {
		if ( ! class_exists( 'ZipArchive' ) ) {
			return '';
		}
		$zip = new ZipArchive();
		if ( true !== $zip->open( $zip_file ) ) {
			return '';
		}
		$sql  = '';
		$size = -1;
		$ok   = $zip->numFiles > 0;
		for ( $i = 0; $i < $zip->numFiles; $i++ ) {
			$st = $zip->statIndex( $i );
			if ( ! $st || '/' === substr( $st['name'], -1 ) ) {
				continue;
			}
			$base = strtolower( wp_basename( $st['name'] ) );
			if ( '.sql' === substr( $base, -4 ) ) {
				if ( (int) $st['size'] > $size ) {
					$sql  = $st['name'];
					$size = (int) $st['size'];
				}
			} elseif ( ! in_array( $base, array( 'wpvivid_package_info.json', 'readme.txt', 'manifest.json' ), true ) ) {
				$ok = false; // Real site files inside: keep it as a files backup.
				break;
			}
		}
		$zip->close();
		return $ok ? $sql : '';
	}

	/** Copy one entry out of a zip to $dest. */
	public static function extract_entry( $zip_file, $entry, $dest ) {
		$zip = new ZipArchive();
		if ( true !== $zip->open( $zip_file ) ) {
			return false;
		}
		$in  = $zip->getStream( $entry );
		$out = $in ? fopen( $dest, 'wb' ) : false; // phpcs:ignore WordPress.WP.AlternativeFunctions
		if ( ! $in || ! $out ) {
			$zip->close();
			return false;
		}
		stream_copy_to_stream( $in, $out );
		fclose( $in ); // phpcs:ignore WordPress.WP.AlternativeFunctions
		fclose( $out ); // phpcs:ignore WordPress.WP.AlternativeFunctions
		$zip->close();
		return file_exists( $dest ) && filesize( $dest ) > 0;
	}
}

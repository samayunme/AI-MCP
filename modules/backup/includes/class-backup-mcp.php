<?php
/**
 * MCP tools for backups. An AI can make a backup before big changes, list and delete backups,
 * change the schedule and restore the database (only with confirm "RESTORE").
 *
 * @package AI_MCP
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class MoshAI_Backup_MCP {

	const READ = array( 'backup_list', 'backup_get_settings' );

	public static function init() {
		add_filter( 'moshai_mcp_tools', array( __CLASS__, 'tools' ), 17 );
		add_filter( 'moshai_mcp_call', array( __CLASS__, 'call' ), 10, 3 );
		add_filter( 'moshai_tool_is_write', array( __CLASS__, 'is_write' ), 10, 3 );
		add_filter( 'moshai_tool_scope', array( __CLASS__, 'scope' ), 10, 3 );
		add_filter( 'moshai_activity_summary', array( __CLASS__, 'summary' ), 10, 4 );
	}

	public static function is_write( $write, $name, $args ) {
		if ( 0 !== strpos( $name, 'backup_' ) ) {
			return $write;
		}
		return ! in_array( $name, self::READ, true );
	}

	/** Every backup tool needs the "Plugins, plugin settings..." (site) permission. */
	public static function scope( $scope, $name, $args ) {
		return 0 === strpos( $name, 'backup_' ) ? 'site' : $scope;
	}

	public static function summary( $s, $tool, $a, $r ) {
		if ( '' !== $s || 0 !== strpos( $tool, 'backup_' ) ) {
			return $s;
		}
		$id = isset( $a['id'] ) ? (string) $a['id'] : '';
		switch ( $tool ) {
			case 'backup_create':
				return 'Backups: made a backup' . ( ! empty( $a['note'] ) ? ' "' . $a['note'] . '"' : '' );
			case 'backup_restore':
				return 'Backups: restored the database from ' . $id;
			case 'backup_delete':
				return 'Backups: deleted ' . $id;
			case 'backup_update_settings':
				return 'Backups: changed the backup settings';
			case 'backup_scan':
				return 'Backups: scanned the backup folder';
		}
		return 'Backups: ' . str_replace( '_', ' ', substr( $tool, 7 ) );
	}

	public static function tools( $tools ) {
		$t       = 'MoshAI_MCP';
		$tools[] = $t::tool( 'backup_list', 'List backups made or uploaded in AI MCP (newest first): id, date, contents (database, files), size, note.' );
		$tools[] = $t::tool( 'backup_scan', 'Find backup files copied into the private backup folder (by FTP or a file manager: .sql, .sql.gz, or .zip with a .sql or site files) and add them as backups, so they can be restored with backup_restore. Uploaded dumps from another site keep this site\'s address.' );
		$tools[] = $t::tool(
			'backup_create',
			'Back up the site now. Do this before big changes (redesigns, bulk edits, plugin or settings changes). parts: ["db"] is fast; ["db","files"] also zips wp-content or uploads and can take minutes on big sites.',
			array(
				'parts' => array(
					'type'  => 'array',
					'items' => array(
						'type' => 'string',
						'enum' => array( 'db', 'files' ),
					),
				),
				'note'  => array(
					'type'        => 'string',
					'description' => 'Why this backup was made, e.g. "Before SEO bulk update".',
				),
			)
		);
		$tools[] = $t::tool(
			'backup_restore',
			'Restore the DATABASE of a backup. Everything changed in the database since then is replaced. A safety backup of the current database is made first. Ask the site owner before calling, then pass confirm "RESTORE". Files are never restored automatically.',
			array(
				'id'      => array( 'type' => 'string' ),
				'confirm' => array(
					'type'        => 'string',
					'description' => 'Must be exactly RESTORE.',
				),
			),
			array( 'id', 'confirm' )
		);
		$tools[] = $t::tool( 'backup_delete', 'Delete one backup (all its files).', array( 'id' => array( 'type' => 'string' ) ), array( 'id' ) );
		$tools[] = $t::tool( 'backup_get_settings', 'Read the backup schedule and storage settings.' );
		$tools[] = $t::tool(
			'backup_update_settings',
			'Change backup settings. schedule: off, daily (03:00) or weekly. parts: what scheduled backups include. files_scope: content (whole wp-content) or uploads. keep: how many backups to keep (1-50). max_file_mb: skip bigger files. exclude: folders inside wp-content to skip, one per line.',
			array(
				'schedule'    => array(
					'type' => 'string',
					'enum' => array( 'off', 'daily', 'weekly' ),
				),
				'parts'       => array(
					'type'  => 'array',
					'items' => array(
						'type' => 'string',
						'enum' => array( 'db', 'files' ),
					),
				),
				'files_scope' => array(
					'type' => 'string',
					'enum' => array( 'content', 'uploads' ),
				),
				'keep'        => array( 'type' => 'integer' ),
				'max_file_mb' => array( 'type' => 'integer' ),
				'exclude'     => array( 'type' => 'string' ),
			)
		);
		return $tools;
	}

	public static function call( $result, $name, $a ) {
		if ( null !== $result || 0 !== strpos( $name, 'backup_' ) ) {
			return $result;
		}
		$a = is_array( $a ) ? $a : array();
		switch ( $name ) {
			case 'backup_list':
				$s = MoshAI_Backup::settings();
				$n = wp_next_scheduled( MoshAI_Backup::CRON );
				return array(
					'backups'  => array_map( array( 'MoshAI_Backup', 'summary' ), MoshAI_Backup::all() ),
					'schedule' => $s['schedule'],
					'next_run' => $n ? wp_date( 'Y-m-d H:i', $n ) : '',
					'keep'     => $s['keep'],
				);
			case 'backup_scan':
				$res = MoshAI_Backup::scan();
				return array(
					'added'   => $res['added'],
					'skipped' => $res['skipped'],
				);
			case 'backup_create':
				$parts = isset( $a['parts'] ) ? (array) $a['parts'] : array( 'db' );
				$res   = MoshAI_Backup::create( array_map( 'sanitize_key', $parts ), isset( $a['note'] ) ? (string) $a['note'] : '', 'mcp' );
				return is_wp_error( $res ) ? $res : MoshAI_Backup::summary( $res );
			case 'backup_restore':
				if ( ! isset( $a['confirm'] ) || 'RESTORE' !== $a['confirm'] ) {
					return new WP_Error( 'moshai_backup_confirm', 'Ask the site owner first, then call again with confirm "RESTORE".' );
				}
				return MoshAI_Backup::restore_db( isset( $a['id'] ) ? (string) $a['id'] : '' );
			case 'backup_delete':
				$id = isset( $a['id'] ) ? (string) $a['id'] : '';
				return MoshAI_Backup::delete( $id ) ? array( 'deleted' => $id ) : new WP_Error( 'moshai_backup_missing', 'Backup not found.' );
			case 'backup_get_settings':
				return MoshAI_Backup::settings();
			case 'backup_update_settings':
				$changes = array_intersect_key( $a, MoshAI_Backup::defaults() );
				return MoshAI_Backup::update_settings( $changes );
		}
		return $result;
	}
}

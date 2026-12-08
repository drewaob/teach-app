<?php
namespace TeachApp;

defined( 'ABSPATH' ) || exit;

/** Custom tables: chat, push tokens, notifications, announcements. */
class Db {

	const VERSION = '1';

	public static function t( $name ) {
		global $wpdb;
		return $wpdb->prefix . 'teach_' . $name;
	}

	public static function maybe_upgrade() {
		if ( get_option( 'teach_app_db_version' ) !== self::VERSION ) {
			self::install();
		}
	}

	public static function install() {
		global $wpdb;
		require_once ABSPATH . 'wp-admin/includes/upgrade.php';
		$c = $wpdb->get_charset_collate();

		dbDelta( "CREATE TABLE " . self::t( 'chat_threads' ) . " (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  type VARCHAR(10) NOT NULL DEFAULT 'direct',
  title VARCHAR(190) NOT NULL DEFAULT '',
  created_by BIGINT UNSIGNED NOT NULL DEFAULT 0,
  direct_key VARCHAR(40) DEFAULT NULL,
  created_at DATETIME NOT NULL,
  updated_at DATETIME NOT NULL,
  PRIMARY KEY  (id),
  UNIQUE KEY direct_key (direct_key),
  KEY updated_at (updated_at)
) $c;" );

		dbDelta( "CREATE TABLE " . self::t( 'chat_participants' ) . " (
  thread_id BIGINT UNSIGNED NOT NULL,
  user_id BIGINT UNSIGNED NOT NULL,
  role VARCHAR(10) NOT NULL DEFAULT 'member',
  joined_at DATETIME NOT NULL,
  last_read_id BIGINT UNSIGNED NOT NULL DEFAULT 0,
  left_at DATETIME DEFAULT NULL,
  PRIMARY KEY  (thread_id,user_id),
  KEY user_id (user_id)
) $c;" );

		dbDelta( "CREATE TABLE " . self::t( 'chat_messages' ) . " (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  thread_id BIGINT UNSIGNED NOT NULL,
  user_id BIGINT UNSIGNED NOT NULL DEFAULT 0,
  type VARCHAR(10) NOT NULL DEFAULT 'text',
  body TEXT NOT NULL,
  file_path VARCHAR(255) NOT NULL DEFAULT '',
  file_name VARCHAR(190) NOT NULL DEFAULT '',
  file_mime VARCHAR(100) NOT NULL DEFAULT '',
  file_size BIGINT UNSIGNED NOT NULL DEFAULT 0,
  created_at DATETIME NOT NULL,
  deleted_at DATETIME DEFAULT NULL,
  PRIMARY KEY  (id),
  KEY thread_id (thread_id,id)
) $c;" );

		dbDelta( "CREATE TABLE " . self::t( 'push_tokens' ) . " (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  user_id BIGINT UNSIGNED NOT NULL,
  token VARCHAR(190) NOT NULL,
  platform VARCHAR(10) NOT NULL DEFAULT '',
  device VARCHAR(80) NOT NULL DEFAULT '',
  lang VARCHAR(5) NOT NULL DEFAULT 'en',
  updated_at DATETIME NOT NULL,
  PRIMARY KEY  (id),
  UNIQUE KEY token (token),
  KEY user_id (user_id)
) $c;" );

		dbDelta( "CREATE TABLE " . self::t( 'notifications' ) . " (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  user_id BIGINT UNSIGNED NOT NULL,
  category VARCHAR(20) NOT NULL,
  type VARCHAR(40) NOT NULL,
  params LONGTEXT NOT NULL,
  data LONGTEXT NOT NULL,
  created_at DATETIME NOT NULL,
  read_at DATETIME DEFAULT NULL,
  pushed_at DATETIME DEFAULT NULL,
  PRIMARY KEY  (id),
  KEY user_read (user_id,read_at,id),
  KEY pending (pushed_at)
) $c;" );

		dbDelta( "CREATE TABLE " . self::t( 'announcements' ) . " (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  title LONGTEXT NOT NULL,
  body LONGTEXT NOT NULL,
  audience VARCHAR(40) NOT NULL DEFAULT 'all',
  created_by BIGINT UNSIGNED NOT NULL DEFAULT 0,
  created_at DATETIME NOT NULL,
  PRIMARY KEY  (id)
) $c;" );

		update_option( 'teach_app_db_version', self::VERSION, false );
	}
}

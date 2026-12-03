<?php

/*
Plugin Name: Update log
Plugin URI:
Description: Logs plugin, theme and WordPress core updates (old and new version) and prepares the update e-mail for the customer.
Version: 0.5.1
Requires at least: 5.5
Requires PHP: 7.0
Author: Gregor Wendland
Author URI: https://gregor-wendland.com
Text Domain: gw_wp_update_log
Domain Path: /languages
License:           GPL-3.0
License URI:       http://www.gnu.org/licenses/gpl-3.0.txt

This program is free software: you can redistribute it and/or modify
it under the terms of the GNU General Public License as published by
the Free Software Foundation, either version 3 of the License, or
(at your option) any later version.

This program is distributed in the hope that it will be useful,
but WITHOUT ANY WARRANTY; without even the implied warranty of
MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE.  See the
GNU General Public License for more details.

You should have received a copy of the GNU General Public License
along with this program.  If not, see <http://www.gnu.org/licenses/>.
*/


// exit if this file is not called via wordpress
if ( !defined( 'WPINC' ) ) {
	exit;
}

class gw_wp_update_log {

	/** option that holds all log entries */
	const OPTION_ENTRIES = 'gw_wp_update_log_entries';

	/** option that holds the e-mail settings (recipient, salutation, sender name) */
	const OPTION_SETTINGS = 'gw_wp_update_log_settings';

	/** upper limit of stored entries, the oldest ones get dropped */
	const MAX_ENTRIES = 1000;

	/** slug of the backend page */
	const PAGE_SLUG = 'gw_wp_display_update_log_page';

	/** name of the nonce action and of the admin-post action */
	const ACTION = 'gw_wp_update_log_action';

	/**
	 * The only file names the legacy cleanup is allowed to delete: the log files
	 * that versions up to 0.4 wrote into wp-content/gw_wp_update_logs/.
	 */
	const LEGACY_FILE_PATTERN = '/^\d{4}-\d{2}-\d{2}_gw_wp_update_log(_raw_other|_raw|_short)?\.txt$/';

	/** exact contents of the helper files versions up to 0.4 created in the log directory */
	const LEGACY_INDEX_CONTENT = "<?php\n// silence!\n";
	const LEGACY_HTACCESS_CONTENT = "Require all denied\n\nOrder allow,deny\nDeny from all\n";

	/**
	 * directory in which versions up to 0.4 stored their log files
	 * @var string
	 */
	private $_legacy_log_dir = '';

	/**
	 * textdomain of plugin
	 * @var string
	 */
	private $_plugin_text_domain = 'gw_wp_update_log';

	/**
	 * name and version of plugins/themes right before they get updated,
	 * keyed by "<type>:<plugin file or theme slug>"
	 * @var array
	 */
	private $_pending = array();

	/**
	 * gw_wp_update_log constructor.
	 */
	public function __construct() {
		$this->_legacy_log_dir = WP_CONTENT_DIR . '/gw_wp_update_logs/';

		register_activation_hook( __FILE__, array( $this, 'on_plugin_activate' ) );
		register_deactivation_hook( __FILE__, array( $this, 'on_plugin_deactivate' ) );

		add_action( 'init', array( $this, 'plugin_init' ) );
		add_action( 'admin_menu', array( $this, 'add_admin_menu' ) );
		add_action( 'admin_post_' . self::ACTION, array( $this, 'handle_admin_action' ) );

		// remember the old version before an update starts ...
		add_filter( 'upgrader_pre_download', array( $this, 'on_upgrader_pre_download' ), 10, 4 );
		add_filter( 'upgrader_pre_install', array( $this, 'on_upgrader_pre_install' ), 10, 2 );
		// ... and compare it with the installed version afterwards
		add_action( 'upgrader_process_complete', array( $this, 'on_upgrader_process_complete' ), 10, 2 );
		// priority 1: WordPress itself redirects (and exits) on this hook after a manual core update
		add_action( '_core_updated_successfully', array( $this, 'on_core_updated' ), 1, 1 );
		// single updates that fail while downloading/unpacking never reach upgrader_process_complete
		add_action( 'shutdown', array( $this, 'on_shutdown' ) );
	}

	/**
	 * initialize the plugin
	 */
	public function plugin_init() {
		load_plugin_textdomain( $this->_plugin_text_domain, false, basename( dirname( __FILE__ ) ) . '/languages/' );
	}

	/**
	 * activate plugin
	 */
	public function on_plugin_activate() {
		// ensure any legacy cleanup cron hook is removed
		wp_clear_scheduled_hook( 'gw_wp_update_log_cleanup' );
	}

	/**
	 * deactivate plugin
	 */
	public function on_plugin_deactivate() {
		wp_clear_scheduled_hook( 'gw_wp_update_log_cleanup' );
	}

	/**
	 * adds admin menu pages
	 */
	public function add_admin_menu() {
		add_management_page(
			__( 'Update log', $this->_plugin_text_domain ),
			__( 'Update log', $this->_plugin_text_domain ),
			'manage_options',
			self::PAGE_SLUG,
			array( $this, 'gw_wp_display_update_log_page' )
		);
	}

	/* ---------------------------------------------------------------------
	 * Recording updates
	 * ------------------------------------------------------------------- */

	/**
	 * @param mixed $reply
	 * @param string $package
	 * @param object $upgrader
	 * @param array $hook_extra
	 * @return mixed unchanged $reply
	 */
	public function on_upgrader_pre_download( $reply, $package = '', $upgrader = null, $hook_extra = array() ) {
		$this->remember_current_version( $hook_extra );
		return $reply;
	}

	/**
	 * @param mixed $response
	 * @param array $hook_extra
	 * @return mixed unchanged $response
	 */
	public function on_upgrader_pre_install( $response, $hook_extra = array() ) {
		$this->remember_current_version( $hook_extra );
		return $response;
	}

	/**
	 * stores name and version of the plugin/theme that is about to be updated
	 *
	 * @param mixed $hook_extra
	 */
	private function remember_current_version( $hook_extra ) {
		if( !is_array( $hook_extra ) ) {
			return;
		}
		if( !empty( $hook_extra['plugin'] ) && is_string( $hook_extra['plugin'] ) ) {
			$key = 'plugin:' . $hook_extra['plugin'];
			if( !isset( $this->_pending[ $key ] ) ) {
				$this->_pending[ $key ] = $this->read_plugin_info( $hook_extra['plugin'] );
			}
		} elseif( !empty( $hook_extra['theme'] ) && is_string( $hook_extra['theme'] ) ) {
			$key = 'theme:' . $hook_extra['theme'];
			if( !isset( $this->_pending[ $key ] ) ) {
				$this->_pending[ $key ] = $this->read_theme_info( $hook_extra['theme'] );
			}
		}
	}

	/**
	 * reads name and version of a plugin directly from its main file
	 *
	 * @param string $plugin_file plugin file relative to the plugins directory
	 * @return array with the keys name and version
	 */
	private function read_plugin_info( $plugin_file ) {
		$info = array( 'name' => '', 'version' => '' );
		$path = WP_PLUGIN_DIR . '/' . $plugin_file;
		if( validate_file( $plugin_file ) !== 0 || !is_file( $path ) ) {
			return $info;
		}
		if( !function_exists( 'get_plugin_data' ) ) {
			require_once ABSPATH . 'wp-admin/includes/plugin.php';
		}
		$data = get_plugin_data( $path, false, false );
		$info['name'] = isset( $data['Name'] ) ? (string) $data['Name'] : '';
		$info['version'] = isset( $data['Version'] ) ? (string) $data['Version'] : '';
		return $info;
	}

	/**
	 * reads name and version of a theme directly from its style.css
	 * (wp_get_theme() may still return cached values right after an update)
	 *
	 * @param string $theme_slug directory name of the theme
	 * @return array with the keys name and version
	 */
	private function read_theme_info( $theme_slug ) {
		$info = array( 'name' => '', 'version' => '' );
		if( validate_file( $theme_slug ) !== 0 ) {
			return $info;
		}
		$path = get_theme_root( $theme_slug ) . '/' . $theme_slug . '/style.css';
		if( !is_file( $path ) ) {
			return $info;
		}
		$data = get_file_data( $path, array( 'Name' => 'Theme Name', 'Version' => 'Version' ) );
		$info['name'] = isset( $data['Name'] ) ? (string) $data['Name'] : '';
		$info['version'] = isset( $data['Version'] ) ? (string) $data['Version'] : '';
		return $info;
	}

	/**
	 * logs plugin and theme updates
	 *
	 * @param object $upgrader_object
	 * @param array $options
	 */
	public function on_upgrader_process_complete( $upgrader_object, $options ) {
		if( !is_array( $options ) || !isset( $options['action'], $options['type'] ) || $options['action'] !== 'update' ) {
			return;
		}
		$type = $options['type'];
		if( $type !== 'plugin' && $type !== 'theme' ) {
			return;
		}

		// bulk updates pass "plugins"/"themes", single (e.g. automatic) updates pass "plugin"/"theme"
		$items = array();
		if( isset( $options[ $type . 's' ] ) && is_array( $options[ $type . 's' ] ) ) {
			$items = $options[ $type . 's' ];
		} elseif( isset( $options[ $type ] ) && is_string( $options[ $type ] ) ) {
			$items = array( $options[ $type ] );
		}

		$entries = array();
		foreach( $items as $item ) {
			if( !is_string( $item ) ) {
				continue;
			}
			$key = $type . ':' . $item;
			// no remembered version = no update was attempted for this item (e.g. already up to date)
			if( !isset( $this->_pending[ $key ] ) ) {
				continue;
			}
			$entries[] = $this->build_entry( $type, $item, $this->_pending[ $key ] );
			unset( $this->_pending[ $key ] );
		}
		$this->add_entries( $entries );
	}

	/**
	 * Logs every update that was started but never reached upgrader_process_complete.
	 * WordPress skips that hook when a single (e.g. automatic) update fails while
	 * downloading or unpacking the package.
	 */
	public function on_shutdown() {
		$entries = array();
		foreach( $this->_pending as $key => $old ) {
			$parts = explode( ':', $key, 2 );
			$entries[] = $this->build_entry( $parts[0], $parts[1], $old );
		}
		$this->_pending = array();
		$this->add_entries( $entries );
	}

	/**
	 * compares the installed version with the one remembered before the update
	 *
	 * @param string $type plugin or theme
	 * @param string $item plugin file or theme slug
	 * @param array $old name and version before the update
	 * @return array log entry
	 */
	private function build_entry( $type, $item, $old ) {
		$current = $type === 'plugin' ? $this->read_plugin_info( $item ) : $this->read_theme_info( $item );
		$name = $current['name'] !== '' ? $current['name'] : ( $old['name'] !== '' ? $old['name'] : $item );
		return array(
			'time'     => time(),
			'type'     => $type,
			'slug'     => $item,
			'name'     => $name,
			'old'      => $old['version'],
			'new'      => $current['version'],
			// an update only counts as successful if the installed version actually changed
			'success'  => $current['version'] !== '' && $current['version'] !== $old['version'],
			'reported' => false,
		);
	}

	/**
	 * logs a WordPress core update
	 *
	 * @param string $new_version
	 */
	public function on_core_updated( $new_version ) {
		// the running request still knows the version it was started with
		$old_version = isset( $GLOBALS['wp_version'] ) ? (string) $GLOBALS['wp_version'] : '';
		$new_version = (string) $new_version;
		if( $new_version === '' || $new_version === $old_version ) {
			return;
		}
		$this->add_entries( array( array(
			'time'     => time(),
			'type'     => 'core',
			'slug'     => 'wordpress',
			'name'     => 'WordPress',
			'old'      => $old_version,
			'new'      => $new_version,
			'success'  => true,
			'reported' => false,
		) ) );
	}

	/* ---------------------------------------------------------------------
	 * Storage
	 * ------------------------------------------------------------------- */

	/**
	 * @return array all log entries, oldest first
	 */
	private function get_entries() {
		$stored = get_option( self::OPTION_ENTRIES, array() );
		$entries = array();
		if( !is_array( $stored ) ) {
			return $entries;
		}
		// never trust the shape of stored data: drop what is no entry, fill what is missing
		foreach( $stored as $entry ) {
			if( !is_array( $entry ) ) {
				continue;
			}
			$entries[] = array(
				'time'     => isset( $entry['time'] ) ? (int) $entry['time'] : 0,
				'type'     => isset( $entry['type'] ) && is_string( $entry['type'] ) ? $entry['type'] : '',
				'slug'     => isset( $entry['slug'] ) && is_string( $entry['slug'] ) ? $entry['slug'] : '',
				'name'     => isset( $entry['name'] ) && is_string( $entry['name'] ) ? $entry['name'] : '',
				'old'      => isset( $entry['old'] ) && is_string( $entry['old'] ) ? $entry['old'] : '',
				'new'      => isset( $entry['new'] ) && is_string( $entry['new'] ) ? $entry['new'] : '',
				'success'  => !empty( $entry['success'] ),
				'reported' => !empty( $entry['reported'] ),
			);
		}
		return $entries;
	}

	/**
	 * Reads the entries right before they get changed. Dropping the cached copy first
	 * keeps the gap between reading and writing as small as possible, in case two
	 * requests (e.g. an automatic and a manual update) write at the same time.
	 *
	 * @return array all log entries, oldest first
	 */
	private function get_entries_for_update() {
		wp_cache_delete( self::OPTION_ENTRIES, 'options' );
		return $this->get_entries();
	}

	/**
	 * @param array $entry
	 * @return string identifies an entry, used to mark exactly the entries an e-mail was built from
	 */
	private function get_entry_key( $entry ) {
		return md5( $entry['time'] . '|' . $entry['type'] . '|' . $entry['slug'] . '|' . $entry['old'] . '|' . $entry['new'] );
	}

	/**
	 * @param array $entries
	 */
	private function save_entries( $entries ) {
		if( count( $entries ) > self::MAX_ENTRIES ) {
			$entries = array_slice( $entries, -self::MAX_ENTRIES );
		}
		update_option( self::OPTION_ENTRIES, array_values( $entries ), false );
	}

	/**
	 * @param array $new_entries
	 */
	private function add_entries( $new_entries ) {
		if( !$new_entries ) {
			return;
		}
		$this->save_entries( array_merge( $this->get_entries_for_update(), $new_entries ) );
	}

	/**
	 * @return array e-mail settings with the keys recipient, salutation and sender
	 */
	private function get_settings() {
		$settings = get_option( self::OPTION_SETTINGS, array() );
		if( !is_array( $settings ) ) {
			$settings = array();
		}
		return array(
			'recipient'  => isset( $settings['recipient'] ) ? (string) $settings['recipient'] : '',
			'salutation' => isset( $settings['salutation'] ) && $settings['salutation'] !== '' ? (string) $settings['salutation'] : 'Guten Tag,',
			'sender'     => isset( $settings['sender'] ) ? (string) $settings['sender'] : '',
		);
	}

	/* ---------------------------------------------------------------------
	 * E-mail
	 * ------------------------------------------------------------------- */

	/**
	 * Collects all successful updates that have not been reported yet. Several
	 * updates of the same plugin/theme are merged into one step
	 * (oldest "old" version to newest "new" version).
	 *
	 * @return array list of arrays with the keys type, name, old and new
	 */
	private function get_unreported_updates() {
		$merged = array();
		foreach( $this->get_unreported_entries() as $entry ) {
			$key = $entry['type'] . ':' . $entry['slug'];
			if( !isset( $merged[ $key ] ) ) {
				$merged[ $key ] = array(
					'type' => $entry['type'],
					'name' => $entry['name'],
					'old'  => $entry['old'],
					'new'  => $entry['new'],
				);
			} else {
				$merged[ $key ]['name'] = $entry['name'];
				$merged[ $key ]['new'] = $entry['new'];
			}
		}
		// updated and rolled back again: nothing changed, nothing to tell the customer
		foreach( $merged as $key => $update ) {
			if( $update['old'] === $update['new'] ) {
				unset( $merged[ $key ] );
			}
		}
		return array_values( $merged );
	}

	/**
	 * @return array all successful entries that have not been reported yet, oldest first
	 */
	private function get_unreported_entries() {
		$entries = array();
		foreach( $this->get_entries() as $entry ) {
			if( $entry['success'] && !$entry['reported'] ) {
				$entries[] = $entry;
			}
		}
		return $entries;
	}

	/**
	 * The e-mail goes to German speaking customers, so its texts are German on purpose
	 * (independent of the language of the website).
	 *
	 * @param array $update array with the keys type, name, old and new
	 * @return string e.g. "Plugin Elementor von Version 4.2.3 auf Version 4.4.2"
	 */
	private function get_update_text( $update ) {
		if( $update['type'] === 'core' ) {
			$label = 'WordPress Basissoftware';
		} elseif( $update['type'] === 'theme' ) {
			$label = 'Theme ' . $update['name'];
		} else {
			$label = 'Plugin ' . $update['name'];
		}
		if( $update['old'] !== '' ) {
			return $label . ' von Version ' . $update['old'] . ' auf Version ' . $update['new'];
		}
		return $label . ' auf Version ' . $update['new'];
	}

	/**
	 * @return string subject of the update e-mail
	 */
	private function get_mail_subject() {
		$months = array( 1 => 'Januar', 'Februar', 'März', 'April', 'Mai', 'Juni', 'Juli', 'August', 'September', 'Oktober', 'November', 'Dezember' );
		$host = (string) wp_parse_url( home_url(), PHP_URL_HOST );
		$host = preg_replace( '/^www\./i', '', $host );
		return 'Update Check für Homepage ' . $host . ' ' . $months[ (int) wp_date( 'n' ) ] . ' ' . wp_date( 'Y' );
	}

	/**
	 * @param array $updates see get_unreported_updates()
	 * @param array $settings see get_settings()
	 * @return string plain text body of the update e-mail
	 */
	private function get_mail_body( $updates, $settings ) {
		$texts = array();
		foreach( $updates as $update ) {
			$texts[] = $this->get_update_text( $update );
		}

		$sender = $settings['sender'];
		if( $sender === '' ) {
			$user = wp_get_current_user();
			$sender = $user && !empty( $user->display_name ) ? $user->display_name : '';
		}

		return $settings['salutation'] . "\n\n"
			. "Ihre Website ist wieder auf dem aktuellen Stand.\n\n"
			. "Folgende Schritte sind erfolgt:\n"
			. "- erstellen einer vollständigen Sicherheitskopie Ihrer Website\n"
			. "- Updates durchführen (" . implode( ', ', $texts ) . ")\n"
			. "- Funktionstest\n\n\n"
			. "Viele Grüße\n\n"
			. $sender;
	}

	/* ---------------------------------------------------------------------
	 * Legacy log files (versions up to 0.4)
	 * ------------------------------------------------------------------- */

	/**
	 * Lists the log files written by versions up to 0.4. Only regular files that
	 * lie directly in the plugin's own log directory and whose name matches
	 * LEGACY_FILE_PATTERN are returned - nothing else can ever get deleted.
	 *
	 * @return array absolute paths
	 */
	private function get_legacy_log_files() {
		$files = array();
		if( !is_dir( $this->_legacy_log_dir ) || is_link( rtrim( $this->_legacy_log_dir, '/' ) ) ) {
			return $files;
		}
		$names = is_readable( $this->_legacy_log_dir ) ? @scandir( $this->_legacy_log_dir ) : false;
		if( !$names ) {
			return $files;
		}
		foreach( $names as $name ) {
			$path = $this->_legacy_log_dir . $name;
			if( preg_match( self::LEGACY_FILE_PATTERN, $name ) && is_file( $path ) && !is_link( $path ) ) {
				$files[] = $path;
			}
		}
		return $files;
	}

	/**
	 * Deletes the legacy log files. The directory itself (and the index.php/.htaccess
	 * this plugin created in it) is only removed if nothing else is left in it and the
	 * two helper files still have exactly the content this plugin wrote.
	 *
	 * @return int number of deleted log files
	 */
	private function delete_legacy_log_files() {
		$deleted = 0;
		foreach( $this->get_legacy_log_files() as $path ) {
			if( @unlink( $path ) ) {
				$deleted++;
			}
		}

		if( !is_dir( $this->_legacy_log_dir ) || is_link( rtrim( $this->_legacy_log_dir, '/' ) ) ) {
			return $deleted;
		}
		$helpers = array(
			'index.php' => self::LEGACY_INDEX_CONTENT,
			'.htaccess' => self::LEGACY_HTACCESS_CONTENT,
		);
		$names = is_readable( $this->_legacy_log_dir ) ? @scandir( $this->_legacy_log_dir ) : false;
		if( !$names ) {
			return $deleted;
		}
		$remaining = array_diff( $names, array( '.', '..' ) );
		foreach( $remaining as $name ) {
			$path = $this->_legacy_log_dir . $name;
			if( !isset( $helpers[ $name ] ) || !is_file( $path ) || is_link( $path ) || file_get_contents( $path ) !== $helpers[ $name ] ) {
				// something else lives here: leave the directory alone
				return $deleted;
			}
		}
		foreach( $remaining as $name ) {
			@unlink( $this->_legacy_log_dir . $name );
		}
		@rmdir( $this->_legacy_log_dir );

		return $deleted;
	}

	/* ---------------------------------------------------------------------
	 * Backend
	 * ------------------------------------------------------------------- */

	/**
	 * handles the forms of the backend page
	 */
	public function handle_admin_action() {
		if( !current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'You do not have permission to access this page.', $this->_plugin_text_domain ) );
		}
		check_admin_referer( self::ACTION );

		$do = sanitize_key( $this->get_post_string( 'gw_do' ) );
		$args = array( 'page' => self::PAGE_SLUG );

		if( $do === 'save_settings' ) {
			update_option( self::OPTION_SETTINGS, array(
				'recipient'  => sanitize_email( $this->get_post_string( 'gw_recipient' ) ),
				'salutation' => sanitize_text_field( $this->get_post_string( 'gw_salutation' ) ),
				'sender'     => sanitize_text_field( $this->get_post_string( 'gw_sender' ) ),
			), false );
			$args['gw_msg'] = 'saved';
		} elseif( $do === 'mark_reported' ) {
			// only the entries the e-mail on the page was built from, not what arrived since
			$keys = array_flip( array_filter( explode( ',', $this->get_post_string( 'gw_entries' ) ) ) );
			$entries = $this->get_entries_for_update();
			foreach( $entries as $i => $entry ) {
				if( $entry['success'] && isset( $keys[ $this->get_entry_key( $entry ) ] ) ) {
					$entries[ $i ]['reported'] = true;
				}
			}
			$this->save_entries( $entries );
			$args['gw_msg'] = 'reported';
		} elseif( $do === 'delete_entries' ) {
			delete_option( self::OPTION_ENTRIES );
			$args['gw_msg'] = 'entries_deleted';
		} elseif( $do === 'delete_legacy_files' ) {
			$args['gw_n'] = $this->delete_legacy_log_files();
			$args['gw_msg'] = 'files_deleted';
		}

		wp_safe_redirect( add_query_arg( $args, admin_url( 'tools.php' ) ) );
		exit;
	}

	/**
	 * @param string $name name of a form field
	 * @return string its unslashed value, or an empty string if it is missing or not a string
	 */
	private function get_post_string( $name ) {
		return isset( $_POST[ $name ] ) && is_string( $_POST[ $name ] ) ? wp_unslash( $_POST[ $name ] ) : '';
	}

	/**
	 * prints the opening tag of a form of the backend page including nonce and action fields
	 *
	 * @param string $do the action handle_admin_action() should perform
	 * @param string $confirm optional question the user has to confirm before the form is sent
	 */
	private function open_form( $do, $confirm = '' ) {
		echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '" style="display:inline-block;margin:0 8px 8px 0;"';
		if( $confirm !== '' ) {
			echo ' onsubmit="return window.confirm(' . esc_attr( wp_json_encode( $confirm ) ) . ');"';
		}
		echo '>';
		echo '<input type="hidden" name="action" value="' . esc_attr( self::ACTION ) . '">';
		echo '<input type="hidden" name="gw_do" value="' . esc_attr( $do ) . '">';
		wp_nonce_field( self::ACTION );
	}

	/**
	 * displays the backend page
	 */
	public function gw_wp_display_update_log_page() {
		if( !current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'You do not have permission to access this page.', $this->_plugin_text_domain ) );
		}

		$td = $this->_plugin_text_domain;
		$settings = $this->get_settings();
		$entries = array_reverse( $this->get_entries() );
		$updates = $this->get_unreported_updates();
		$legacy_files = $this->get_legacy_log_files();

		echo '<div class="wrap">';
		echo '<h1>' . esc_html__( 'Update log', $td ) . '</h1>';

		// notice after a form was sent
		$msg = isset( $_GET['gw_msg'] ) && is_string( $_GET['gw_msg'] ) ? sanitize_key( wp_unslash( $_GET['gw_msg'] ) ) : '';
		$messages = array(
			'saved'           => __( 'Settings saved.', $td ),
			'reported'        => __( 'Updates marked as reported.', $td ),
			'entries_deleted' => __( 'All entries deleted.', $td ),
			/* translators: %d: number of deleted files */
			'files_deleted'   => sprintf( __( 'Old log files deleted: %d', $td ), isset( $_GET['gw_n'] ) ? absint( $_GET['gw_n'] ) : 0 ),
		);
		if( isset( $messages[ $msg ] ) ) {
			echo '<div class="notice notice-success"><p>' . esc_html( $messages[ $msg ] ) . '</p></div>';
		}

		// --- e-mail ---
		echo '<h2>' . esc_html__( 'Prepare e-mail', $td ) . '</h2>';
		if( !$updates ) {
			echo '<p>' . esc_html__( 'No new updates since the last e-mail.', $td ) . '</p>';
		} else {
			echo '<p><label for="gw-mail-to">' . esc_html__( 'Recipient', $td ) . '</label><br>';
			echo '<input type="email" id="gw-mail-to" class="regular-text" value="' . esc_attr( $settings['recipient'] ) . '"></p>';
			echo '<p><label for="gw-mail-subject">' . esc_html__( 'Subject', $td ) . '</label><br>';
			echo '<input type="text" id="gw-mail-subject" class="large-text" value="' . esc_attr( $this->get_mail_subject() ) . '"></p>';
			echo '<p><label for="gw-mail-body">' . esc_html__( 'Text', $td ) . '</label><br>';
			echo '<textarea id="gw-mail-body" class="large-text" rows="16">' . esc_textarea( $this->get_mail_body( $updates, $settings ) ) . '</textarea></p>';
			echo '<p>';
			echo '<button type="button" class="button button-primary" id="gw-mail-open">' . esc_html__( 'Open in mail program', $td ) . '</button> ';
			echo '<button type="button" class="button" id="gw-mail-copy">' . esc_html__( 'Copy text', $td ) . '</button> ';
			echo '<span id="gw-mail-hint" style="margin-left:8px;"></span>';
			echo '</p>';
			$this->open_form( 'mark_reported' );
			$entry_keys = array_map( array( $this, 'get_entry_key' ), $this->get_unreported_entries() );
			echo '<input type="hidden" name="gw_entries" value="' . esc_attr( implode( ',', $entry_keys ) ) . '">';
			echo '<button type="submit" class="button">' . esc_html__( 'Mark as reported', $td ) . '</button>';
			echo '</form>';
			echo '<p class="description">' . esc_html__( 'Once marked as reported, these updates no longer appear in the next e-mail.', $td ) . '</p>';
			?>
			<script>
			( function() {
				var to = document.getElementById( 'gw-mail-to' ),
					subject = document.getElementById( 'gw-mail-subject' ),
					body = document.getElementById( 'gw-mail-body' ),
					hint = document.getElementById( 'gw-mail-hint' ),
					texts = <?php echo wp_json_encode( array(
						'copied' => __( 'Text copied.', $td ),
						'failed' => __( 'Copying did not work. Please select the text and copy it manually.', $td ),
						'long'   => __( 'Long text: if the mail program cuts it off, use "Copy text".', $td ),
					) ); ?>;

				document.getElementById( 'gw-mail-open' ).addEventListener( 'click', function() {
					var url = 'mailto:' + to.value.trim().replace( /[?&\s]/g, '' )
						+ '?subject=' + encodeURIComponent( subject.value )
						+ '&body=' + encodeURIComponent( body.value.replace( /\r?\n/g, '\r\n' ) );
					hint.textContent = url.length > 1900 ? texts.long : '';
					window.location.href = url;
				} );

				document.getElementById( 'gw-mail-copy' ).addEventListener( 'click', function() {
					var done = function() { hint.textContent = texts.copied; },
						fallback = function() {
							var ok = false;
							body.select();
							try { ok = document.execCommand( 'copy' ); } catch ( e ) {}
							hint.textContent = ok ? texts.copied : texts.failed;
						};
					if( navigator.clipboard && navigator.clipboard.writeText ) {
						navigator.clipboard.writeText( body.value ).then( done, fallback );
					} else {
						fallback();
					}
				} );
			} )();
			</script>
			<?php
		}

		// --- settings ---
		echo '<h2>' . esc_html__( 'E-mail settings', $td ) . '</h2>';
		$this->open_form( 'save_settings' );
		echo '<p><label for="gw-recipient">' . esc_html__( 'Recipient', $td ) . '</label><br>';
		echo '<input type="email" id="gw-recipient" name="gw_recipient" class="regular-text" value="' . esc_attr( $settings['recipient'] ) . '"></p>';
		echo '<p><label for="gw-salutation">' . esc_html__( 'Salutation', $td ) . '</label><br>';
		echo '<input type="text" id="gw-salutation" name="gw_salutation" class="regular-text" value="' . esc_attr( $settings['salutation'] ) . '"></p>';
		echo '<p><label for="gw-sender">' . esc_html__( 'Name below the greeting', $td ) . '</label><br>';
		echo '<input type="text" id="gw-sender" name="gw_sender" class="regular-text" value="' . esc_attr( $settings['sender'] ) . '"></p>';
		echo '<button type="submit" class="button">' . esc_html__( 'Save settings', $td ) . '</button>';
		echo '</form>';

		// --- list of updates ---
		echo '<h2>' . esc_html__( 'Updates', $td ) . '</h2>';
		if( !$entries ) {
			echo '<p>' . esc_html__( 'No updates logged yet.', $td ) . '</p>';
		} else {
			$type_labels = array(
				'plugin' => __( 'Plugin', $td ),
				'theme'  => __( 'Theme', $td ),
				'core'   => __( 'WordPress', $td ),
			);
			echo '<table class="widefat striped"><thead><tr>';
			foreach( array( __( 'Date', $td ), __( 'Type', $td ), __( 'Name', $td ), __( 'Old version', $td ), __( 'New version', $td ), __( 'Status', $td ) ) as $heading ) {
				echo '<th>' . esc_html( $heading ) . '</th>';
			}
			echo '</tr></thead><tbody>';
			foreach( $entries as $entry ) {
				if( !$entry['success'] ) {
					$status = '<span style="color:#b32d2e;font-weight:600;">' . esc_html__( 'Failed', $td ) . '</span>';
				} elseif( !empty( $entry['reported'] ) ) {
					$status = esc_html__( 'Reported', $td );
				} else {
					$status = '<span style="color:#007017;font-weight:600;">' . esc_html__( 'New', $td ) . '</span>';
				}
				echo '<tr>';
				echo '<td>' . esc_html( wp_date( 'Y-m-d H:i', (int) $entry['time'] ) ) . '</td>';
				echo '<td>' . esc_html( isset( $type_labels[ $entry['type'] ] ) ? $type_labels[ $entry['type'] ] : $entry['type'] ) . '</td>';
				echo '<td>' . esc_html( $entry['name'] ) . '</td>';
				echo '<td>' . esc_html( $entry['old'] ) . '</td>';
				echo '<td>' . esc_html( $entry['new'] ) . '</td>';
				echo '<td>' . $status . '</td>';
				echo '</tr>';
			}
			echo '</tbody></table>';
		}

		// --- clean up ---
		echo '<h2>' . esc_html__( 'Clean up', $td ) . '</h2>';
		$this->open_form( 'delete_entries', __( 'Really delete all entries?', $td ) );
		echo '<button type="submit" class="button"' . ( $entries ? '' : ' disabled' ) . '>' . esc_html__( 'Delete all entries', $td ) . '</button>';
		echo '</form>';
		if( $legacy_files ) {
			$this->open_form( 'delete_legacy_files', __( 'Really delete the old log files? This cannot be undone.', $td ) );
			/* translators: %d: number of files */
			echo '<button type="submit" class="button">' . esc_html( sprintf( __( 'Delete old log files (%d)', $td ), count( $legacy_files ) ) ) . '</button>';
			echo '</form>';
			echo '<p class="description">' . esc_html( sprintf(
				/* translators: %s: directory */
				__( 'Earlier versions of this plugin stored log files in %s. Only these log files get deleted, nothing else.', $td ),
				$this->_legacy_log_dir
			) ) . '</p>';
		}

		echo '</div>';
	}
}

new gw_wp_update_log();

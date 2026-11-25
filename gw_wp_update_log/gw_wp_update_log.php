<?php

/*
Plugin Name: Update log
Plugin URI:
Description: A plugin that logs Update activities in a log file.
Version: 0.4
Author: Gregor Wendland
Author URI: https://gregor-wendland.com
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

// CONSTANTS
define( 'GW_WP_UPDATE_LOG_PLUGIN_ROOT_PATH', plugin_dir_path( __FILE__) );
define( 'GW_WP_UPDATE_LOG_PLUGIN_ROOT_URI', plugins_url( '/', __FILE__) );

// number of days log files are kept before they get automatically deleted
if ( !defined( 'GW_WP_UPDATE_LOG_RETENTION_DAYS' ) ) {
    define( 'GW_WP_UPDATE_LOG_RETENTION_DAYS', 90 );
}

class gw_wp_update_log {

	private $_gw_wp_update_log_dir = '';

    /**
     * textdomain of plugin
     * @var string
     */
    private $_plugin_text_domain = 'gw_wp_update_log';

    /**
     * gw_wp_acf_content_elements constructor.
     */
    public function __construct() {
		$this->_gw_wp_update_log_dir = WP_CONTENT_DIR . '/gw_wp_update_logs/';

        register_activation_hook( __FILE__ , array( $this, 'on_plugin_activate' ) );
        register_deactivation_hook( __FILE__ , array( $this, 'on_plugin_deactivate' ) );

        // init
        add_action( 'init' , array($this, 'plugin_init'));

        // admin menu
        add_action( 'admin_menu' , array($this, 'add_admin_menu') );

        if ( is_admin() ) {
            // only backend styles
            add_action('admin_head', array($this, 'enqueue_backend_css'));
        } else {
            // only frontend actions
        }

        add_action( 'upgrader_process_complete', array($this, 'on_upgrader_process_complete'),10, 2);

        // scheduled cleanup of old log files
        add_action( 'gw_wp_update_log_cleanup', array( $this, 'cleanup_old_log_files' ) );
    }

    /**
     * initialize the plugin
     */
    public function plugin_init() {
        load_plugin_textdomain( $this->_plugin_text_domain, false, basename( dirname( __FILE__ ) ) . '/languages/');
    }

    /**
     * activate plugin
     */
    public function on_plugin_activate() {
        $this->ensure_log_dir_exists_and_protected();

        $filename = $this->_gw_wp_update_log_dir.date('Y-m-d').'_gw_wp_update_log.txt';
        $this->write_log_file(
            $filename
            ,date("Y-m-d H:i:s")." - plugin activated\n"
        );

        // schedule daily cleanup of old log files if not already scheduled
        if( !wp_next_scheduled( 'gw_wp_update_log_cleanup' ) ) {
            wp_schedule_event( time(), 'daily', 'gw_wp_update_log_cleanup' );
        }

        load_plugin_textdomain( $this->_plugin_text_domain, false, basename( dirname( __FILE__ ) ) . '/languages/');
    }

    /**
     * deactivate plugin
     */
    public function on_plugin_deactivate() {
        $filename = $this->_gw_wp_update_log_dir.date('Y-m-d').'_gw_wp_update_log.txt';
        $this->write_log_file(
            $filename
            ,date("Y-m-d H:i:s")." - plugin deactivated\n"
        );

        wp_clear_scheduled_hook( 'gw_wp_update_log_cleanup' );
    }

    /**
     * makes sure the log directory exists and is protected against direct web access
     * (via index.php and .htaccess), and tries to create it if necessary.
     *
     * @return bool true if the directory exists (and is writable) after this call
     */
    private function ensure_log_dir_exists_and_protected() {
        if( !file_exists($this->_gw_wp_update_log_dir) ) {
            if( !mkdir($this->_gw_wp_update_log_dir, 0750, true) && !is_dir($this->_gw_wp_update_log_dir) ) {
                error_log('gw_wp_update_log: could not create log directory '.$this->_gw_wp_update_log_dir);
                return false;
            }
        }

        // silence directory listing
        $index_file = $this->_gw_wp_update_log_dir.'index.php';
        if( !file_exists($index_file) ) {
            @file_put_contents($index_file, "<?php\n// silence!\n");
        }

        // block direct web access on Apache/LiteSpeed servers
        $htaccess_file = $this->_gw_wp_update_log_dir.'.htaccess';
        if( !file_exists($htaccess_file) ) {
            @file_put_contents($htaccess_file, "Require all denied\n\nOrder allow,deny\nDeny from all\n");
        }

        return is_dir($this->_gw_wp_update_log_dir);
    }

    /**
     * writes content to a log file, making sure the log directory exists,
     * avoiding race conditions via LOCK_EX and logging failures.
     *
     * @param string $filename absolute path of the file to write to
     * @param string $content content to append (or write, see $overwrite)
     * @param bool $overwrite if true, the file gets overwritten instead of appended to
     * @return bool true on success, false on failure
     */
    private function write_log_file( $filename, $content, $overwrite = false ) {
        if( !$this->ensure_log_dir_exists_and_protected() ) {
            return false;
        }

        $flags = $overwrite ? LOCK_EX : ( FILE_APPEND | LOCK_EX );
        $result = @file_put_contents( $filename, $content, $flags );

        if( $result === false ) {
            error_log('gw_wp_update_log: could not write to log file '.$filename);
            return false;
        }

        return true;
    }

    /**
     * deletes log files older than GW_WP_UPDATE_LOG_RETENTION_DAYS days
     */
    public function cleanup_old_log_files() {
        if( !is_dir($this->_gw_wp_update_log_dir) ) {
            return;
        }

        $retention_seconds = GW_WP_UPDATE_LOG_RETENTION_DAYS * DAY_IN_SECONDS;
        $threshold = time() - $retention_seconds;

        $log_files = scandir($this->_gw_wp_update_log_dir);
        if( !$log_files ) {
            return;
        }

        foreach( $log_files as $log_file ) {
            // never delete our protection files
            if( $log_file === 'index.php' || $log_file === '.htaccess' ) {
                continue;
            }

            $file_to_check = $this->_gw_wp_update_log_dir.$log_file;
            if( is_file($file_to_check) && strpos($log_file, '.') !== 0 ) {
                $mtime = filemtime($file_to_check);
                if( $mtime !== false && $mtime < $threshold ) {
                    if( !@unlink($file_to_check) ) {
                        error_log('gw_wp_update_log: could not delete old log file '.$file_to_check);
                    }
                }
            }
        }
    }

    /**
     * adds admin menu pages
     */
    public function add_admin_menu() {
        add_management_page(
            __('Update logs', $this->_plugin_text_domain),
            __('Update log', $this->_plugin_text_domain),
            'manage_options',
            'gw_wp_display_update_log_page',
            array($this,'gw_wp_display_update_log_page'));
    }

    /**
     * @param $upgrader_object
     * @param $options
     */
    public function on_upgrader_process_complete( $upgrader_object, $options ) {
        if(
            isset( $options['action'] ) && $options['action'] == 'update'
            && isset( $options['type'] )
            && (
                   $options['type'] == 'plugin'
                || $options['type'] == 'core'
            )
        ) {
            $filename_raw = $this->_gw_wp_update_log_dir.date('Y-m-d').'_gw_wp_update_log_raw.txt';
			$filename = $this->_gw_wp_update_log_dir.date('Y-m-d').'_gw_wp_update_log.txt';
			$filename_short = $this->_gw_wp_update_log_dir.date('Y-m-d').'_gw_wp_update_log_short.txt';

            // put raw contents
            $this->write_log_file(
                $filename_raw
                ,date("Y-m-d H:i:s")."\n<strong>upgrader_object</strong>\n".print_r($upgrader_object,true)."\n\n\n<strong>options</strong>\n".print_r($options,true)."\n\n\n"
            );

            // determine success status
            $is_success = true;
            if( isset( $upgrader_object->skin->result ) ) {
                if( is_wp_error( $upgrader_object->skin->result ) || $upgrader_object->skin->result === false ) {
                    $is_success = false;
                }
            }

            if( $options['type'] == 'plugin' ) {
                if( !function_exists( 'get_plugin_data' ) ) {
                    require_once ABSPATH . 'wp-admin/includes/plugin.php';
                }

                $plugins = isset( $options['plugins'] ) && is_array( $options['plugins'] ) ? $options['plugins'] : array();
                $skin_plugin_info = isset( $upgrader_object->skin->plugin_info ) && is_array( $upgrader_object->skin->plugin_info ) ? $upgrader_object->skin->plugin_info : null;

                foreach( $plugins as $plugin_file_rel ) {
                    $plugin_abs_path = WP_PLUGIN_DIR . '/' . $plugin_file_rel;
                    $plugin_data = file_exists( $plugin_abs_path ) ? get_plugin_data( $plugin_abs_path, false, false ) : array();

                    $plugin_name = !empty( $plugin_data['Name'] ) ? $plugin_data['Name'] : ( $skin_plugin_info && !empty( $skin_plugin_info['Name'] ) ? $skin_plugin_info['Name'] : $plugin_file_rel );
                    $new_version = !empty( $plugin_data['Version'] ) ? $plugin_data['Version'] : '';
                    $old_version = ( $skin_plugin_info && !empty( $skin_plugin_info['Version'] ) ) ? $skin_plugin_info['Version'] : '';

                    if( $old_version && $new_version && $old_version !== $new_version ) {
                        $short_text = 'Plugin ' . $plugin_name . ' von Version ' . $old_version . ' auf Version ' . $new_version;
                    } elseif( $new_version ) {
                        $short_text = 'Plugin ' . $plugin_name . ' auf Version ' . $new_version;
                    } else {
                        $short_text = 'Plugin ' . $plugin_name . ' aktualisiert';
                    }

                    $status_label = $is_success ? '<span style="color:green;">Erfolg</span>' : '<span style="color:red;">Fehler</span>';
                    $text = date("Y-m-d H:i:s") . " " . $status_label . "\n" . $short_text . "\n\n";

                    $this->write_log_file( $filename, $text );
                    $this->write_log_file( $filename_short, (file_exists($filename_short) ? ', ' : '') . $short_text );
                }
            } elseif( $options['type'] == 'core' ) {
                $wp_version = get_bloginfo( 'version' );
                $short_text = "WordPress Basissoftware auf Version " . $wp_version;
                $status_label = $is_success ? '<span style="color:green;">Erfolg</span>' : '<span style="color:red;">Fehler</span>';
                $text = date("Y-m-d H:i:s") . " " . $status_label . "\n" . $short_text . "\n\n";

                $this->write_log_file( $filename, $text );
                $this->write_log_file( $filename_short, (file_exists($filename_short) ? ', ' : '') . $short_text );
            }
        } else {
            $filename_raw = $this->_gw_wp_update_log_dir.date('Y-m-d').'_gw_wp_update_log_raw_other.txt';
            // put raw contents
            $this->write_log_file(
                $filename_raw
                ,date("Y-m-d H:i:s")."\n<strong>upgrader_object</strong>\n".print_r($upgrader_object,true)."\n\n\n<strong>options</strong>\n".print_r($options,true)."\n\n\n"
            );
        }
    }

    /**
     * displays the backend page of options logs
     */
    public function gw_wp_display_update_log_page() {
        if( !current_user_can( 'manage_options' ) ) {
            wp_die( esc_html__( 'You do not have permission to access this page.', $this->_plugin_text_domain ) );
        }

        $show_raw = isset( $_GET['raw'] ) && sanitize_text_field( wp_unslash( $_GET['raw'] ) ) === '1';

        echo '<div class="wrap">';
        // header of page
        echo '<h1>'.esc_html__('Update logs', $this->_plugin_text_domain).'</h1>';
        echo '<p>'.esc_html__('Add GET param raw=1 to URL so you can see raw log files ', $this->_plugin_text_domain).'</p><hr>';
        echo '<p>';
        $log_files = scandir($this->_gw_wp_update_log_dir, SCANDIR_SORT_DESCENDING);
        if($log_files) {
            foreach($log_files as $log_file) {
                $file_to_display = $this->_gw_wp_update_log_dir.$log_file;
                if(
                	is_file($file_to_display)
					&& (strpos($log_file, '_raw') === false || $show_raw)
					&& (strpos($log_file, '.') !== 0)
				) {
                    echo '<h2>'.esc_html($log_file).'</h2>';
                    if(stristr($log_file, 'short') !== false) {
						echo '<textarea style="width: 100%;height: 200px;" readonly="readonly">';
						echo esc_textarea(file_get_contents($file_to_display));
						echo '</textarea>';
					} else {
						echo '<pre>';
						echo esc_html(file_get_contents($file_to_display));
						echo '</pre>';
					}
                    echo '<hr>';
                }
            }
        }
        echo '</p>';
    }

    /**
     * add backend stylesheet
     */
    public function enqueue_backend_css()
    {
		$backend_stylsheet_string = "";
        if(file_exists(GW_WP_UPDATE_LOG_PLUGIN_ROOT_PATH . 'src/css/backend_style.css')) {
            $backend_stylsheet_string .= @file_get_contents(GW_WP_UPDATE_LOG_PLUGIN_ROOT_PATH . 'src/css/backend_style.css');
            if($backend_stylsheet_string) {
                echo '<style>' . $backend_stylsheet_string . '</style>';
            }
        }
    }
}

new gw_wp_update_log();

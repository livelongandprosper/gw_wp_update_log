<?php

/*
Plugin Name: Update log
Plugin URI:
Description: A plugin that logs Update activities in a log file.
Version: 0.3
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
define( 'GW_WP_UPDATEURLS_PLUGIN_ROOT_PATH', plugin_dir_path( __FILE__) );
define( 'GW_WP_UPDATEURLS_PLUGIN_ROOT_URI', plugins_url( '/', __FILE__) );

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
        if( !file_exists($this->_gw_wp_update_log_dir) ) {
            mkdir($this->_gw_wp_update_log_dir, 0770);
        }
        $filename = $this->_gw_wp_update_log_dir.date('Y-m-d').'_gw_wp_update_log.txt';
        file_put_contents(
            $filename
            ,date("Y-m-d H:i:s")." - plugin deactivated\n"
            ,FILE_APPEND
        );

        load_plugin_textdomain( $this->_plugin_text_domain, false, basename( dirname( __FILE__ ) ) . '/languages/');
    }

    /**
     * deactivate plugin
     */
    public function on_plugin_deactivate() {
        $filename = $this->_gw_wp_update_log_dir.date('Y-m-d').'_gw_wp_update_log.txt';
        file_put_contents(
            $filename
            ,date("Y-m-d H:i:s")." - plugin deactivated\n"
            ,FILE_APPEND
        );
    }

    /**
     * adds admin menu pages
     */
    public function add_admin_menu() {
        add_management_page(
            __('Update logs', $this->_plugin_text_domain),
            __('Update log', $this->_plugin_text_domain),
            'administrator',
            'gw_wp_display_update_log_page',
            array($this,'gw_wp_display_update_log_page'));
    }

    /**
     * @param $upgrader_object
     * @param $options
     */
    public function on_upgrader_process_complete( $upgrader_object, $options ) {
        if(
            $options['action'] == 'update'
            &&
            (
                   $options['type'] == 'plugin'
                || $options['type'] == 'core'
            )
        ) {
            $filename_raw = $this->_gw_wp_update_log_dir.date('Y-m-d').'_gw_wp_update_log_raw.txt';
			$filename = $this->_gw_wp_update_log_dir.date('Y-m-d').'_gw_wp_update_log.txt';
			$filename_short = $this->_gw_wp_update_log_dir.date('Y-m-d').'_gw_wp_update_log_short.txt';

            // put raw contents
            file_put_contents(
                $filename_raw
                ,date("Y-m-d H:i:s")."\n<strong>upgrader_object</strong>\n".print_r($upgrader_object,true)."\n\n\n<strong>options</strong>\n".print_r($options,true)."\n\n\n"
                ,FILE_APPEND
            );

            // put contents nicely
            $plugin_info = $upgrader_object->skin->plugin_info;
            if(is_object($upgrader_object->skin->result)) {
            	$plugin_install_success = get_class($upgrader_object->skin->result) != 'WP_Error';
			}
            $plugin_upgraded_version_data = get_plugin_data(WP_PLUGIN_DIR.'/'.$options['plugins'][0], false);

			// generate short text to write to file
			$short_text = "";
			if($options['type'] == 'plugin') {
				$short_text = "Plugin ".$plugin_info['Name'].' von Version '.$plugin_info['Version'].' auf Version '.$plugin_upgraded_version_data['Version'];
			}
			if($options['type'] == 'core') {
				$short_text = "WordPress Basissoftware von Version ".get_bloginfo( 'version' )."\n\n";
			}

            // generate long text to write to file
			if($options['type'] == 'plugin' || $options['type'] == 'core') {
				$text = date("Y-m-d H:i:s") . " " . ($plugin_install_success ? '<span style="color:green;">Erfolg</span>' : '<span style="color:red;">Fehler</span>') . "\n" . $short_text . "\n\n";
			}

			// append long text to log file
			file_put_contents(
				$filename
				,$text
				,FILE_APPEND
			);

			// append short text to log file
			file_put_contents(
				$filename_short
				,(file_exists($filename_short)?', ':'').$short_text
				,FILE_APPEND
			);
        } else {
            $filename_raw = $this->_gw_wp_update_log_dir.date('Y-m-d').'_gw_wp_update_log_raw_other.txt';
            // put raw contents
            file_put_contents(
                $filename_raw
                ,date("Y-m-d H:i:s")."\n<strong>upgrader_object</strong>\n".print_r($upgrader_object,true)."\n\n\n<strong>options</strong>\n".print_r($options,true)."\n\n\n"
                ,FILE_APPEND
            );
        }
    }

    /**
     * displays the backend page of options logs
     */
    public function gw_wp_display_update_log_page() {
        echo '<div class="wrap">';
        // header of page
        echo '<h1>'.__('Update logs', $this->_plugin_text_domain).'</h1>';
        echo '<p>'.__('Add GET param raw=1 to URL so you can see raw log files ', $this->_plugin_text_domain).'</p><hr>';
        echo '<p>';
        $log_files = scandir($this->_gw_wp_update_log_dir, SCANDIR_SORT_DESCENDING);
        if($log_files) {
            foreach($log_files as $log_file) {
                $file_to_display = $this->_gw_wp_update_log_dir.$log_file;
                if(
                	is_file($file_to_display)
					&& (strpos($log_file, '_raw') === false || $_GET['raw'])
					&& (strpos($log_file, '.') !== 0)
				) {
                    echo '<h2>'.$log_file.'</h2>';
                    if(stristr($log_file, 'short') !== false) {
						echo '<textarea style="width: 100%;height: 200px;" readonly="readonly">';
						echo file_get_contents($this->_gw_wp_update_log_dir.$log_file);
						echo '</textarea>';
					} else {
						echo '<pre>';
						echo file_get_contents($this->_gw_wp_update_log_dir.$log_file);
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
        if(file_exists(GW_WP_UPDATEURLS_PLUGIN_ROOT_PATH . 'src/css/backend_style.css')) {
            $backend_stylsheet_string .= @file_get_contents(GW_WP_UPDATEURLS_PLUGIN_ROOT_PATH . 'src/css/backend_style.css');
            if($backend_stylsheet_string) {
                echo '<style>' . $backend_stylsheet_string . '</style>';
            }
        }
    }
}

new gw_wp_update_log();

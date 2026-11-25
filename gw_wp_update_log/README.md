# Update URLs #
**Contributor:** Gregor Wendland (GW)

**Tags:** update log

Requires at least: 3.0.1

Tested up to: 4.9.4

Stable tag: trunk

License: GPLv3 or later

License URI: http://www.gnu.org/licenses/gpl-3.0.html

## Installation ##
Install Update log like you would install any other WordPress plugin.

#### Dashboard Method: ####
* Login to your WordPress admin
* Go to Plugins -> Add New
* Type "Update log" in the search bar and select this plugin
* Click "Install", and then "Activate Plugin"

#### Upload Method: ####
* Upload the folder `gw_wp_update_log` to the `/wp-content/plugins/` directory.
* Activate the plugin through the 'Plugins' menu in WordPress.


## Changelog ##
### 0.4 ###
* Security & robustness improvements
    * escape log output in backend (XSS protection)
    * validate and check capability for the `raw` GET parameter
    * protect log directory against direct web access (`index.php`/`.htaccess`)
    * permanent log retention without automatic deletion
    * proper error handling for `mkdir()`/`file_put_contents()`
    * avoid race conditions when writing log files (`LOCK_EX`)
    * fix invalid capability used for the admin menu page

### 0.1 ###
* Initial release
    * logs Plugin Updates and WordPress Updates

# Update log #
**Contributor:** Gregor Wendland (GW)

**Tags:** update log

Requires at least: 5.5

Requires PHP: 7.0

Stable tag: 0.8.0

License: GPLv3 or later

License URI: http://www.gnu.org/licenses/gpl-3.0.html

## Installation ##
Install Update log like you would install any other WordPress plugin.

#### Upload Method: ####
* Upload the folder `gw_wp_update_log` to the `/wp-content/plugins/` directory.
* Activate the plugin through the 'Plugins' menu in WordPress.


## Usage ##
Tools -> Update log shows every plugin, theme and WordPress core update with its old and
new version. "Prepare e-mail" builds the (German) update e-mail for the customer from all
updates that have not been reported yet.

## Changelog ##
### 0.8.0 ###
* added third form of address ("Du / Eure") in e-mail settings
* included the website host (without `www.`) in the e-mail intro sentence
* see CHANGELOG.md for details

### 0.7.0 ###
* optional CC and BCC recipient fields in e-mail settings and "Prepare e-mail" (validated and included in `mailto:` links)
* see CHANGELOG.md for details

### 0.6.1 ###
* WordPress Multisite support when network-activated (stored via `site_option` and managed under Network Admin -> Settings -> Update log)
* automated GitHub release workflow via GitHub Actions
* see CHANGELOG.md for details

### 0.6.0 ###
* automatic plugin updates via public GitHub releases
* selectable formal ("Sie") or informal ("Du") form of address in e-mail settings
* see CHANGELOG.md for details

### 0.5.1 ###
* bug fixes after a review (marking as reported, failed single updates, rollbacks, input checks)
* see CHANGELOG.md for details

### 0.5 ###
* list of updates with old and new version, stored in the database instead of log files
* prepares the update e-mail (opens in the mail program or copies the text)
* logs theme updates and single/automatic updates
* buttons to delete all entries and the log files of earlier versions
* see CHANGELOG.md for details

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

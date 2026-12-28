# VuloReset – Demo Site Reset #
**Contributors:** [vulolabs](https://profiles.wordpress.org/vulolabs/)  
**Tags:** demo, reset, restore, sandbox, database reset  
**Requires at least:** 6.4  
**Tested up to:** 7.2  
**Requires PHP:** 8.0  
**Stable tag:** 1.0.0  
**License:** GPLv2 or later  
**License URI:** https://www.gnu.org/licenses/gpl-2.0.html  

Keep demo sites clean. Save your finished setup once, and VuloReset puts the database, plugins, themes and uploads back on a schedule.

## Description ##

1. Prepare your demo: content, settings, users and roles.
2. Go to VuloReset and click **Setup Done**.
3. On the same screen, turn on automatic restore and choose how often.

* Restore every hour, every 6 hours, daily, weekly, or every N hours.
* Restore Setup and Update Setup buttons.
* **Reset Site:** a separate button that makes the site a fresh WordPress install.
* Only the administrator who activated the plugin can manage it. Other administrators cannot open, deactivate or delete it.
* Demo users cannot edit the owner's account, switch VuloReset off, or change the site address or uploads path.
* The live site is changed only in the last step, after everything has been prepared and checked.

### To change the demo later ###

Click **Restore Setup**, make your change (including plugin or theme updates), then click **Update Setup**.

### Reset Site ###

Deletes all content, users and settings, like a new WordPress install: the default theme is turned on and every plugin but VuloReset is turned off. Your admin login, the site title, address and language, all files and the saved setup are kept. Automatic restore is switched off. If the reset fails, the database is put back as it was. Type `reset` to confirm.

### Download the full site ###

**Download zip** packs WordPress, wp-content and the database, as the site is now. Unzip it into an empty folder of a PHP and MySQL server (for example on your own computer), open its address and enter an empty database and the username and password of the VuloReset owner. The site address is changed to the new one, and you log in as before. Keep the zip private: it holds all users and data.

### For a safer demo ###

* Add `define( 'DISALLOW_FILE_MODS', true );` to wp-config.php, so no one can install or edit plugins and themes.
* Do not let demo users read email logs: a "lost password" email for your account would be visible there.

### Important ###

* Use it only on demo sites. A reset permanently removes everything added after the setup was saved.
* It is not a backup: the saved copy is in the same database and server as the site.
* Restored: the database (tables with this site's prefix) and wp-content, including plugins, themes, must-use plugins, uploads, languages and drop-ins. Anything added there after the setup is removed, and updates are undone.
* Not restored: WordPress core files, wp-config.php, files outside wp-content, caches, log files and VuloReset itself.
* Demo users other than the owner are logged out at each reset.
* Automatic resets use WP-Cron, which runs when someone visits the site, so a reset can be a few minutes late or wait for the next visit. For exact times, have your server call wp-cron.php every few minutes.
* Turn off real email and use payment test mode on demo sites.
* The disk needs room for the saved copy of wp-content, plus the files being replaced during a restore.
* Multisite is not supported.

### If the owner account is lost ###

Add `define( 'VULORESET_OWNER_ID', 1 );` to wp-config.php, with the ID of your administrator account.

## Source Code ##

The admin app under `assets/js/` is compiled with webpack from `src/`: https://github.com/vulolabs/vulolabs/tree/main/plugins/vuloreset

## Changelog ##

### 1.0.0 ###
* First release.

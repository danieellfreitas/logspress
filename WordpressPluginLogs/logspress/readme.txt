=== LogsPress ===
Contributors: danieellfreitas
Tags: activity log, audit log, security, monitoring, site health
Requires at least: 6.0
Tested up to: 7.2
Requires PHP: 7.4
Stable tag: 0.0.1
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Activity logs, detailed change tracking with diffs, site health monitoring and alerts for critical events.

== Description ==

LogsPress records what happens on your WordPress site: who did what, when and from where.

* **Activity log** – posts, pages, custom post types, media, comments, terms, menus, widgets, users, logins, plugins, themes, core updates and site options.
* **Change tracking with diffs** – every change to a post is recorded, however small: title, content, slug, status, template, featured image, categories, custom fields and page builder data (Elementor). One entry per save, with a before/after diff.
* **Site health** – hourly checks (PHP/WordPress versions, pending updates, disk space, memory, uploads, WP-Cron, PHP fatal errors, failed logins, admin accounts...). Also shown in Tools › Site Health.
* **Alerts** – e-mail and webhook (Slack, Discord or generic JSON) for critical events: new administrators, brute force attempts, file editor usage, critical option changes, PHP fatal errors, LogsPress being deactivated and more.
* **Privacy** – optional IP anonymization, configurable retention, secrets are masked.

== Installation ==

1. Upload the `logspress` folder to `/wp-content/plugins/` (or upload the zip in Plugins › Add New).
2. Activate the plugin.
3. Go to LogsPress › Settings to configure alerts.

== Frequently Asked Questions ==

= My site is behind Cloudflare/a proxy and every IP is the same =

Use the `logspress_client_ip` filter in an mu-plugin or your child theme's `functions.php` to read the real IP from the header set by your proxy (only trust proxy headers when your server/firewall ensures requests actually come through that proxy):

`add_filter( 'logspress_client_ip', function ( $ip ) {
	if ( ! empty( $_SERVER['HTTP_CF_CONNECTING_IP'] ) ) {
		return sanitize_text_field( wp_unslash( $_SERVER['HTTP_CF_CONNECTING_IP'] ) );
	}
	return $ip;
} );`

= Does it block attackers? =

No. LogsPress detects and alerts. Use a dedicated security plugin or your firewall to block.

== Changelog ==

= 0.0.1 =
* First version: activity log, post change diffs, site health, e-mail/webhook alerts.

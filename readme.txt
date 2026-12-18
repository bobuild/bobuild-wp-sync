=== Bobuild ===
Contributors: bobuild
Tags: bobuild, sync, import, custom post types
Requires at least: 6.9
Tested up to: 7.2
Requires PHP: 8.1
Stable tag: 0.1.1
License: MIT
License URI: https://opensource.org/licenses/MIT

Publish records from a Bobuild app as WordPress posts and keep them up to date.

== Description ==

Bobuild is where the content is managed. A List endpoint decides which records are public and which fields they include. This plugin maps that endpoint onto a post type.

A connection is one Bobuild app. A sync is one post type, one field mapping, and a schedule. An endpoint is a List path on a connection, plus an endpoint key you choose. Several apps that expose the same fields can feed one post type. The same Bobuild record id on two endpoints becomes two posts. The endpoint key tells them apart, and it is how a relation finds the matching post on another sync.

= Updates =

* Add new posts only.
* Add posts and update the ones that changed.
* Add, update, and move posts to the trash when a record leaves that endpoint.

Name a modified-at field and scheduled runs fetch records changed since the last run. A slower full run is the one that removes missing posts.

Pause a single post in the editor to keep a local edit.

= Also =

* Featured images and files in the media library, downloaded again only when the file changed.
* Taxonomies, custom fields, and relations between syncs.
* Advanced Custom Fields, Meta Box, Yoast SEO, Rank Math, All in One SEO, and SEOPress fields when those plugins are active.
* Runs queued with Action Scheduler. `wp bobuild run <sync-id> --full` from WP-CLI, or a secret URL.

== Installation ==

1. Upload the plugin directory to `/wp-content/plugins/bobuild` and activate **Bobuild**.
2. In Bobuild, create an API key under **Settings → API** and a List endpoint for the records you want to publish.
3. In WordPress, open **Bobuild → Connections**, then **Bobuild → Syncs**. Fetch a sample, map the fields, and run.

On a site with a page cache, call Action Scheduler from system cron once a minute:

`wp action-scheduler run --path=/var/www/html`

== Frequently Asked Questions ==

= Does this send WordPress edits back to Bobuild? =

No. Bobuild is the source for mapped fields. Pause a post to keep a local edit.

= Where do I choose which records are published? =

On the List endpoint in Bobuild. The filter and the field list live there.

== Changelog ==

= 0.1.1 =
* The links table index fits the 767-byte InnoDB limit.

= 0.1.0 =
* Initial release.

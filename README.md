# Bobuild for WordPress

The official WordPress plugin for [Bobuild](https://bobuild.com/). It publishes records from a Bobuild app as WordPress posts and keeps those posts up to date.

Bobuild stays the place where the content is managed. A [List endpoint](https://docs.bobuild.com/advanced/api/) decides which records are public and which fields they include. This plugin maps that endpoint onto a post type.

## What you set up

A **connection** is one Bobuild app: its host, such as `yourapp.bobuild.com`, and an API key.

A **sync** is one WordPress post type, one field mapping, and a schedule. The post type can be one the plugin registers, or one the site already has.

![Add sync: name a post type, or use one the site already has, and choose the schedule.](assets/add-sync.jpg)

An **endpoint** is a List path on a connection, such as `/items`, plus an **endpoint key** you choose (`2025`, `eu`, `brand-a`). A sync can include several endpoints when they return the same fields. That is how a set of apps — one per year, region, or brand — feeds a single post type. The same Bobuild record id on two endpoints becomes two posts. The endpoint key tells those posts apart, and it is how a relation on one sync finds the matching post on another. You can store the key as a term in a taxonomy you name. Leave that taxonomy empty and the key is used only to match records.

## Map the fields

Fetch a sample from the endpoint. Each JSON key is shown with a real value from that sample, so the mapping is filled in against the data rather than against field names alone.

A key can become:

- the title, content, excerpt, or slug
- the post status, as one fixed status or as a map from the values in a field
- the featured image, or a file, with an optional second key for the image alt text
- terms in a taxonomy
- a custom field
- a relation to another sync, matched on the same endpoint key

Content that arrives as Markdown can be stored as HTML.

When Advanced Custom Fields, Meta Box, Yoast SEO, Rank Math, All in One SEO, or SEOPress is active, fields from that plugin are offered as targets too. This version maps text, numbers, dates, images, files, taxonomies, and relations.

Images are saved in the media library. A later run downloads a file again only when the file has changed.

## How updates work

Each sync follows one strategy:

- **Add** creates a post for a record the site does not have yet, and leaves posts that are already there as they are.
- **Add and update** also updates a post when the Bobuild record has changed.
- **Add, update, and remove** also moves a post to the trash when that endpoint no longer returns the record. Posts that came from another endpoint on the same sync stay published.

Mapped fields are refreshed from Bobuild on each update. Pause a post in the editor to keep a local edit. A paused post stays on the site, including when a full run removes records that disappeared.

If the endpoint accepts a datetime as a filter, name that field as the modified-at field. Scheduled runs then ask only for records changed since the previous run. A slower full run is the one that removes missing posts. With no modified-at field, every scheduled run reads the whole endpoint.

One sync can be set to start when another finishes, so the records a relation points at are already on the site.

Runs are queued with [Action Scheduler](https://actionscheduler.org/) and processed in batches, so a large endpoint is spread across requests. On a site whose page cache skips WP-Cron, call the queue from system cron once a minute:

```bash
wp action-scheduler run --path=/var/www/html
```

From WP-CLI:

```bash
wp bobuild run <sync-id>
wp bobuild run <sync-id> --full
```

The sync screen also shows a secret URL. `POST` that URL to start a run. Add `?full=1` to read the whole endpoint.

## Requirements

- WordPress 6.9 or newer (tested with 7.2)
- PHP 8.1 or newer

## Installation

Copy this directory to `wp-content/plugins/bobuild`, or clone the repository there. In **Plugins**, activate **Bobuild**.

In the Bobuild app, create an API key under **Settings → API**. Create a List endpoint and set its filter and its field list to what the site should publish. Add fields reads the API description at `/_api/openapi.json` (or `/_api/_openapi.json`) and lists the paths and fields this token can call, so you do not start from a blank path or a blank field list. Include the record id, under whatever JSON name the endpoint uses. In the sync, set that one field to **ID**. The plugin uses it to update the same post on the next run, and to remove a post when the record is gone. The path you choose, such as `/items`, is what you enter on the sync.

In WordPress, open **Bobuild → Connections** and add the app. Then open **Bobuild → Syncs**, fetch a sample, map the fields, and choose **Run now**.

## Development

PHPUnit covers paging, updates, removal, and relations. Docker Compose provides a local WordPress for the admin screens. The stack uses the official WordPress, MariaDB, and WP-CLI images. This repository is mounted as the plugin, so a saved file is what the site runs on the next request.

```bash
docker compose up -d
docker compose run --rm --entrypoint bash wpcli wp-content/plugins/bobuild/docker/setup.sh
```

Open [http://localhost:8080](http://localhost:8080) and sign in as `admin` / `admin`.

Copy `.env.example` to `.env` to change the port, the database password, or the admin account. The Bobuild API key is entered in the local admin after setup. It is stored in that WordPress site.

The queue service runs Action Scheduler in the background. WordPress would otherwise call `http://localhost:8091` from inside the container, where that port is not open, and a run would stay on “running” without processing a batch.

The WP-CLI service already uses `wp` as its entrypoint, so commands omit a second `wp`:

```bash
docker compose run --rm wpcli bobuild run <sync-id> --full
docker compose run --rm wpcli action-scheduler run
docker compose run --rm wpcli plugin install advanced-custom-fields --activate
```

Install Advanced Custom Fields, Meta Box, or an SEO plugin the same way when you want to try those mapping targets. The base site is a plain WordPress.

`make dist` writes `dist/bobuild-<version>.zip` for the WordPress.org upload. The archive contains the `bobuild/` folder: the plugin file, readme, licenses, `includes/`, and the bundled libraries. Tests, Docker, Composer, and environment files stay out.

The sync tests do not need that site:

```bash
docker run --rm -v "$PWD":/app -w /app composer:2 composer install
docker run --rm -v "$PWD":/app -w /app php:8.2-cli vendor/bin/phpunit
```

## License

Copyright (c) 2026 Bobuild.

[MIT](LICENSE). The same license as the official Bobuild API clients. MIT is permissive and compatible with WordPress’s license, so the plugin can be published on GitHub and in the WordPress plugin directory.

Action Scheduler, which this plugin bundles to run syncs, stays under its own GPL license in `libraries/action-scheduler/`. That copy is used as a library. The plugin code in this repository is MIT.

List requests go through the official PHP client, bundled from [bobuild-client-php](https://github.com/bobuild/bobuild-client-php) in `libraries/bobuild-client/`. That copy is MIT, the same license as this plugin.

## Security

API keys and run secrets live in WordPress. Keep them out of this repository and out of public issues. Report a vulnerability through GitHub private vulnerability reporting.

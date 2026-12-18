<?php
/**
 * Plugin screens.
 *
 * @package Bobuild
 */

declare(strict_types=1);

namespace Bobuild;

use Bobuild\Sync\Chain;
use Bobuild\Sync\Mapper;
use Bobuild\Wp\Clients;

/**
 * Connections, syncs, and run history.
 */
final class Admin {

	public static function hooks(): void {
		add_action( 'admin_menu', array( self::class, 'menu' ) );
		add_action( 'admin_enqueue_scripts', array( self::class, 'assets' ) );
		add_action( 'admin_notices', array( self::class, 'notices' ) );
		add_action( 'admin_post_bobuild_save_connection', array( self::class, 'save_connection' ) );
		add_action( 'admin_post_bobuild_delete_connection', array( self::class, 'delete_connection' ) );
		add_action( 'admin_post_bobuild_save_sync', array( self::class, 'save_sync' ) );
		add_action( 'admin_post_bobuild_delete_sync', array( self::class, 'delete_sync' ) );
		add_action( 'admin_post_bobuild_run_sync', array( self::class, 'run_sync' ) );
		add_action( 'admin_post_bobuild_uninstall_pref', array( self::class, 'uninstall_pref' ) );
		add_filter( 'plugin_action_links_' . plugin_basename( BOBUILD_FILE ), array( self::class, 'plugin_links' ) );
	}

	public static function menu(): void {
		add_menu_page( __( 'Bobuild', 'bobuild' ), __( 'Bobuild', 'bobuild' ), 'manage_options', 'bobuild', array( self::class, 'syncs' ), 'dashicons-update', 58 );
		add_submenu_page( 'bobuild', __( 'Syncs', 'bobuild' ), __( 'Syncs', 'bobuild' ), 'manage_options', 'bobuild', array( self::class, 'syncs' ) );
		add_submenu_page( 'bobuild', __( 'Connections', 'bobuild' ), __( 'Connections', 'bobuild' ), 'manage_options', 'bobuild-connections', array( self::class, 'connections' ) );
		add_submenu_page( 'bobuild', __( 'Log', 'bobuild' ), __( 'Log', 'bobuild' ), 'manage_options', 'bobuild-runs', array( self::class, 'runs' ) );
		add_submenu_page( 'bobuild', __( 'Settings', 'bobuild' ), __( 'Settings', 'bobuild' ), 'manage_options', 'bobuild-settings', array( self::class, 'settings' ) );
	}

	/**
	 * @param list<string> $links Plugin row links.
	 * @return list<string>
	 */
	public static function plugin_links( array $links ): array {
		$url = admin_url( 'admin.php?page=bobuild-settings' );
		array_unshift( $links, '<a href="' . esc_url( $url ) . '">' . esc_html__( 'Settings', 'bobuild' ) . '</a>' );
		return $links;
	}

	public static function assets( string $hook ): void {
		if ( ! str_contains( $hook, 'bobuild' ) ) {
			return;
		}
		wp_register_style( 'bobuild-admin', false, array(), BOBUILD_VERSION );
		wp_enqueue_style( 'bobuild-admin' );
		wp_add_inline_style( 'bobuild-admin', '.bobuild-card{background:#fff;border:1px solid #c3c4c7;padding:16px 20px;margin:16px 0;max-width:980px}.bobuild-card h2{margin-top:0}.bobuild-rows{width:100%;border-collapse:collapse}.bobuild-rows td,.bobuild-rows th{border-bottom:1px solid #dcdcde;padding:8px;vertical-align:top;text-align:left}.bobuild-fields{table-layout:fixed}.bobuild-fields .bobuild-sample{width:240px}.bobuild-sample-value{display:block;width:100%;overflow-x:auto;white-space:nowrap}.bobuild-fields input:not([type=checkbox]),.bobuild-fields select{max-width:100%;box-sizing:border-box}.bobuild-muted{color:#646970}.bobuild-status-row{display:flex;gap:6px;align-items:center;margin:0 0 6px}.bobuild-detail{margin:0 0 8px}' );
		wp_register_script( 'bobuild-admin', false, array(), BOBUILD_VERSION, true );
		wp_enqueue_script( 'bobuild-admin' );
		wp_add_inline_script(
			'bobuild-admin',
			'(function(){function toggle(row){if(!row){return;}var select=row.querySelector("[data-bobuild-target]");var details=row.querySelector("[data-bobuild-details]");if(!select||!details){return;}var shows={meta:["meta","cast"],relation:["meta","relation","cast"],taxonomy:["taxonomy"],acf:["acf","cast"],metabox:["metabox","cast"],seo:["seo"],featured_image:["alt","cast"],file:["alt","cast"],gallery:["alt","cast"],post_content:["markdown"],post_status:["status"]};var allow=shows[select.value]||[];var skip=select.value==="skip"||select.value==="record_id";details.hidden=skip;details.querySelectorAll("[data-bobuild-when]").forEach(function(block){var on=!skip&&allow.indexOf(block.getAttribute("data-bobuild-when"))!==-1;block.hidden=!on;block.querySelectorAll("input,select,textarea").forEach(function(input){input.disabled=!on;});});}function bind(scope){scope.querySelectorAll("[data-bobuild-target]").forEach(function(select){select.addEventListener("change",function(){toggle(select.closest("tr"));});});scope.querySelectorAll("tr").forEach(toggle);}bind(document);document.querySelectorAll("[data-bobuild-add]").forEach(function(button){button.addEventListener("click",function(){var target=document.querySelector(button.getAttribute("data-bobuild-add"));var tpl=document.querySelector(button.getAttribute("data-bobuild-template"));if(!target||!tpl){return;}var node=tpl.content.cloneNode(true);var index=target.querySelectorAll("tr").length;node.querySelectorAll("[name]").forEach(function(input){input.name=input.name.replaceAll("__i__",String(index));});node.querySelectorAll("[data-name]").forEach(function(input){input.setAttribute("data-name",input.getAttribute("data-name").replaceAll("__i__",String(index)));});target.appendChild(node);var rows=target.querySelectorAll("tr");toggle(rows[rows.length-1]);});});function togglePostMode(){var chosen=document.querySelector("input[name=post_type_mode]:checked");var create=document.querySelector("[data-bobuild-post-create]");var existing=document.querySelector("[data-bobuild-post-existing]");if(!chosen||!create||!existing){return;}var useExisting=chosen.value==="existing";create.hidden=useExisting;existing.hidden=!useExisting;}document.querySelectorAll("input[name=post_type_mode]").forEach(function(input){input.addEventListener("change",togglePostMode);});togglePostMode();document.addEventListener("click",function(event){var add=event.target.closest("[data-bobuild-add-status]");if(add){var box=add.closest("[data-bobuild-status]");var list=box&&box.querySelector("[data-bobuild-status-rows]");var proto=box&&box.querySelector("[data-bobuild-status-proto]");if(!list||!proto){return;}var node=proto.cloneNode(true);node.hidden=false;node.removeAttribute("data-bobuild-status-proto");node.setAttribute("data-bobuild-status-row","");node.classList.add("bobuild-status-row");var index=list.querySelectorAll("[data-bobuild-status-row]").length;node.querySelectorAll("[name]").forEach(function(input){input.name=input.name.replaceAll("__j__",String(index));});list.appendChild(node);return;}var button=event.target.closest("[data-bobuild-remove]");if(!button){return;}var statusRow=button.closest("[data-bobuild-status-row]");if(statusRow){statusRow.remove();return;}var row=button.closest("tr");if(row){row.remove();}});function catalog(){var node=document.getElementById("bobuild-catalog");if(!node){return {};}try{return JSON.parse(node.textContent||"{}");}catch(e){return {};}}function syncPath(row){if(!row){return;}var connection=row.querySelector("select[name$=\"[connection_id]\"]");var input=row.querySelector("[data-bobuild-path-input]");var select=row.querySelector("[data-bobuild-path-select]");if(!connection||!input||!select){return;}var lists=(catalog()[connection.value]||[]);var current=select.getAttribute("name")?select.value:input.value;if(!lists.length){select.hidden=true;select.removeAttribute("name");input.hidden=false;input.name=input.getAttribute("data-name");return;}select.innerHTML="";var found=false;lists.forEach(function(list){var option=document.createElement("option");option.value=list.path;option.textContent=list.path;if(list.path===current){found=true;}select.appendChild(option);});if(current&&!found){var extra=document.createElement("option");extra.value=current;extra.textContent=current;select.appendChild(extra);}select.value=current||lists[0].path;input.hidden=true;input.removeAttribute("name");select.hidden=false;select.name=input.getAttribute("data-name");}function syncPaths(scope){scope.querySelectorAll("#bobuild-endpoints tr").forEach(function(row){var connection=row.querySelector("select[name$=\"[connection_id]\"]");if(connection&&!connection.dataset.bobuildPath){connection.dataset.bobuildPath="1";connection.addEventListener("change",function(){syncPath(row);});}syncPath(row);});}var endpoints=document.getElementById("bobuild-endpoints");if(endpoints){syncPaths(document);}document.querySelectorAll("[data-bobuild-add]").forEach(function(button){button.addEventListener("click",function(){if(button.getAttribute("data-bobuild-add")==="#bobuild-endpoints"){syncPaths(document);}});});})();'
		);
	}

	public static function notices(): void {
		$notice = get_transient( 'bobuild_notice_' . get_current_user_id() );
		if ( ! is_array( $notice ) ) {
			return;
		}
		delete_transient( 'bobuild_notice_' . get_current_user_id() );
		$class = 'error' === ( $notice['type'] ?? '' ) ? 'notice-error' : 'notice-success';
		echo '<div class="notice ' . esc_attr( $class ) . ' is-dismissible"><p>' . esc_html( (string) ( $notice['text'] ?? '' ) ) . '</p></div>';
	}

	public static function syncs(): void {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only screen switch for a logged-in administrator.
		$action = isset( $_GET['action'] ) ? sanitize_key( wp_unslash( $_GET['action'] ) ) : '';
		if ( 'edit' === $action ) {
			self::edit_sync();
			return;
		}
		echo '<div class="wrap"><h1 class="wp-heading-inline">' . esc_html__( 'Syncs', 'bobuild' ) . '</h1> ';
		echo '<a href="' . esc_url( admin_url( 'admin.php?page=bobuild&action=edit' ) ) . '" class="page-title-action">' . esc_html__( 'Add sync', 'bobuild' ) . '</a>';
		echo '<table class="widefat striped" style="margin-top:16px;max-width:980px"><thead><tr><th>' . esc_html__( 'Name', 'bobuild' ) . '</th><th>' . esc_html__( 'Post type', 'bobuild' ) . '</th><th>' . esc_html__( 'Strategy', 'bobuild' ) . '</th><th>' . esc_html__( 'Endpoints', 'bobuild' ) . '</th><th></th></tr></thead><tbody>';
		$syncs = Repository::syncs();
		if ( array() === $syncs ) {
			echo '<tr><td colspan="5">' . esc_html__( 'No syncs yet. A sync maps one or more Bobuild endpoints onto a post type.', 'bobuild' ) . '</td></tr>';
		}
		foreach ( $syncs as $sync ) {
			$id = (string) $sync['id'];
			echo '<tr><td><a href="' . esc_url( admin_url( 'admin.php?page=bobuild&action=edit&id=' . $id ) ) . '">' . esc_html( (string) $sync['name'] ) . '</a></td>';
			echo '<td>' . esc_html( (string) $sync['post_type'] ) . '</td>';
			echo '<td>' . esc_html( (string) $sync['strategy'] ) . '</td>';
			echo '<td>' . esc_html( (string) count( (array) $sync['endpoints'] ) ) . '</td><td>';
			echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '" style="display:inline">';
			wp_nonce_field( 'bobuild_run_sync' );
			echo '<input type="hidden" name="action" value="bobuild_run_sync"><input type="hidden" name="id" value="' . esc_attr( $id ) . '"><input type="hidden" name="mode" value="full">';
			submit_button( __( 'Run now', 'bobuild' ), 'secondary', 'submit', false );
			echo '</form></td></tr>';
		}
		echo '</tbody></table></div>';
	}

	public static function settings(): void {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}
		echo '<div class="wrap"><h1>' . esc_html__( 'Settings', 'bobuild' ) . '</h1>';
		self::uninstall_box();
		echo '</div>';
	}

	public static function connections(): void {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only screen switch for a logged-in administrator.
		if ( 'edit' === ( isset( $_GET['action'] ) ? sanitize_key( wp_unslash( $_GET['action'] ) ) : '' ) ) {
			self::edit_connection();
			return;
		}
		echo '<div class="wrap"><h1 class="wp-heading-inline">' . esc_html__( 'Connections', 'bobuild' ) . '</h1> ';
		echo '<a href="' . esc_url( admin_url( 'admin.php?page=bobuild-connections&action=edit' ) ) . '" class="page-title-action">' . esc_html__( 'Add connection', 'bobuild' ) . '</a>';
		echo '<table class="widefat striped" style="margin-top:16px;max-width:980px"><thead><tr><th>' . esc_html__( 'Name', 'bobuild' ) . '</th><th>' . esc_html__( 'Host', 'bobuild' ) . '</th><th></th></tr></thead><tbody>';
		foreach ( Repository::connections() as $connection ) {
			$id = (string) $connection['id'];
			echo '<tr><td><a href="' . esc_url( admin_url( 'admin.php?page=bobuild-connections&action=edit&id=' . $id ) ) . '">' . esc_html( (string) $connection['label'] ) . '</a></td>';
			echo '<td>' . esc_html( (string) $connection['host'] ) . '</td><td>';
			$delete = wp_nonce_url( admin_url( 'admin-post.php?action=bobuild_delete_connection&id=' . $id ), 'bobuild_delete_connection_' . $id );
			echo '<a href="' . esc_url( $delete ) . '">' . esc_html__( 'Delete', 'bobuild' ) . '</a></td></tr>';
		}
		echo '</tbody></table>';
		echo '<p class="bobuild-muted">' . esc_html__( 'A connection is one Bobuild app: its host and an API key created under Settings → API.', 'bobuild' ) . '</p></div>';
	}

	public static function runs(): void {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}
		echo '<div class="wrap"><h1>' . esc_html__( 'Log', 'bobuild' ) . '</h1>';
		echo '<p class="description">' . esc_html__( 'Each row is one execution of a sync.', 'bobuild' ) . '</p>';
		echo '<p><a href="' . esc_url( admin_url( 'tools.php?page=action-scheduler&status=pending&s=bobuild' ) ) . '">' . esc_html__( 'Open the queue', 'bobuild' ) . '</a></p>';
		echo '<table class="widefat striped" style="max-width:980px"><thead><tr><th>' . esc_html__( 'Sync', 'bobuild' ) . '</th><th>' . esc_html__( 'Mode', 'bobuild' ) . '</th><th>' . esc_html__( 'Status', 'bobuild' ) . '</th><th>' . esc_html__( 'Created', 'bobuild' ) . '</th><th>' . esc_html__( 'Updated', 'bobuild' ) . '</th><th>' . esc_html__( 'Unchanged', 'bobuild' ) . '</th><th>' . esc_html__( 'Removed', 'bobuild' ) . '</th><th>' . esc_html__( 'Errors', 'bobuild' ) . '</th></tr></thead><tbody>';
		foreach ( Runs::recent() as $row ) {
			$stats = json_decode( (string) ( $row['stats'] ?? '' ), true );
			$stats = is_array( $stats ) ? $stats : array();
			$sync  = Repository::sync( (string) $row['sync_id'] );
			echo '<tr><td>' . esc_html( (string) ( $sync['name'] ?? $row['sync_id'] ) ) . '</td>';
			echo '<td>' . esc_html( (string) $row['mode'] ) . '</td><td>' . esc_html( (string) $row['status'] ) . '</td>';
			echo '<td>' . esc_html( (string) ( $stats['created'] ?? 0 ) ) . '</td>';
			echo '<td>' . esc_html( (string) ( $stats['updated'] ?? 0 ) ) . '</td>';
			echo '<td>' . esc_html( (string) ( $stats['unchanged'] ?? 0 ) ) . '</td>';
			echo '<td>' . esc_html( (string) ( $stats['pruned'] ?? 0 ) ) . '</td>';
			$errors = isset( $stats['errors'] ) && is_array( $stats['errors'] ) ? implode( ' ', $stats['errors'] ) : '';
			echo '<td>' . esc_html( $errors ) . '</td></tr>';
		}
		echo '</tbody></table></div>';
	}

	private static function edit_connection(): void {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only screen switch for a logged-in administrator.
		$id         = isset( $_GET['id'] ) ? sanitize_text_field( wp_unslash( $_GET['id'] ) ) : '';
		$connection = '' !== $id ? Repository::connection( $id ) : null;
		echo '<div class="wrap"><h1>' . esc_html( $connection ? __( 'Edit connection', 'bobuild' ) : __( 'Add connection', 'bobuild' ) ) . '</h1>';
		echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '" class="bobuild-card">';
		wp_nonce_field( 'bobuild_save_connection' );
		echo '<input type="hidden" name="action" value="bobuild_save_connection"><input type="hidden" name="id" value="' . esc_attr( $id ) . '">';
		echo '<table class="form-table"><tr><th><label for="bobuild-label">' . esc_html__( 'Name', 'bobuild' ) . '</label></th><td><input name="label" id="bobuild-label" class="regular-text" required value="' . esc_attr( (string) ( $connection['label'] ?? '' ) ) . '"></td></tr>';
		echo '<tr><th><label for="bobuild-host">' . esc_html__( 'Host', 'bobuild' ) . '</label></th><td><input name="host" id="bobuild-host" class="regular-text" required value="' . esc_attr( (string) ( $connection['host'] ?? '' ) ) . '"><p class="description">' . esc_html__( 'yourapp.bobuild.com', 'bobuild' ) . '</p></td></tr>';
		echo '<tr><th><label for="bobuild-key">' . esc_html__( 'API key', 'bobuild' ) . '</label></th><td><input name="api_key" id="bobuild-key" class="regular-text" type="password" autocomplete="new-password" placeholder="' . esc_attr( $connection ? __( 'Saved. Leave blank to keep it.', 'bobuild' ) : '' ) . '"></td></tr></table>';
		submit_button( __( 'Save connection', 'bobuild' ) );
		echo '</form></div>';
	}

	private static function edit_sync(): void {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only screen switch for a logged-in administrator.
		$id   = isset( $_GET['id'] ) ? sanitize_text_field( wp_unslash( $_GET['id'] ) ) : '';
		$sync = '' !== $id ? Repository::sync( $id ) : null;
		if ( null === $sync ) {
			$sync = array(
				'id'                       => '',
				'name'                     => '',
				'post_type_mode'           => 'create',
				'post_type'                => '',
				'singular'                 => '',
				'plural'                   => '',
				'strategy'                 => 'add_update',
				'author'                   => get_current_user_id(),
				'post_status'              => 'publish',
				'interval'                 => 'hourly',
				'full_interval'            => 'daily',
				'modified_field'           => '',
				'run_after'                => '',
				'endpoint_taxonomy'        => '',
				'endpoint_taxonomy_label'  => '',
				'schedule_paused'          => false,
				'endpoints'                => array( array( 'id' => '', 'connection_id' => '', 'path' => '', 'key' => '' ) ),
				'mappings'                 => array( array( 'key' => '', 'target' => 'post_title' ) ),
				'samples'                  => array(),
				'secret'                   => '',
			);
		}
		$samples = is_array( $sync['samples'] ?? null ) ? $sync['samples'] : array();
		echo '<div class="wrap"><h1>' . esc_html( $sync['id'] ? (string) $sync['name'] : __( 'Add sync', 'bobuild' ) ) . '</h1>';
		echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '">';
		wp_nonce_field( 'bobuild_sync' );
		echo '<input type="hidden" name="action" value="bobuild_save_sync"><input type="hidden" name="id" value="' . esc_attr( (string) $sync['id'] ) . '">';

		echo '<div class="bobuild-card"><h2>' . esc_html__( 'Post type', 'bobuild' ) . '</h2><table class="form-table">';
		echo '<tr><th><label for="bobuild-name">' . esc_html__( 'Name', 'bobuild' ) . '</label></th><td><input name="name" id="bobuild-name" class="regular-text" required value="' . esc_attr( (string) $sync['name'] ) . '"></td></tr>';
		$mode     = (string) $sync['post_type_mode'];
		$creating = 'existing' !== $mode;
		echo '<tr><th>' . esc_html__( 'Post type', 'bobuild' ) . '</th><td>';
		echo '<label><input type="radio" name="post_type_mode" value="create" ' . checked( 'create', $mode, false ) . '> ' . esc_html__( 'Create one', 'bobuild' ) . '</label> ';
		echo '<label><input type="radio" name="post_type_mode" value="existing" ' . checked( 'existing', $mode, false ) . '> ' . esc_html__( 'Use an existing one', 'bobuild' ) . '</label>';
		echo '<div data-bobuild-post-create' . ( $creating ? '' : ' hidden' ) . '>';
		echo '<p><input name="post_type" class="regular-text" value="' . esc_attr( $creating ? (string) $sync['post_type'] : '' ) . '" placeholder="' . esc_attr__( 'slug', 'bobuild' ) . '"> ';
		echo '<input name="singular" value="' . esc_attr( (string) ( $sync['singular'] ?? '' ) ) . '" placeholder="' . esc_attr__( 'Singular label', 'bobuild' ) . '"> ';
		echo '<input name="plural" value="' . esc_attr( (string) ( $sync['plural'] ?? '' ) ) . '" placeholder="' . esc_attr__( 'Plural label', 'bobuild' ) . '"></p>';
		echo '<p class="description">' . esc_html__( 'The slug is the name of the new post type, such as item. The labels are what WordPress shows in the admin menu.', 'bobuild' ) . '</p></div>';
		echo '<div data-bobuild-post-existing' . ( $creating ? ' hidden' : '' ) . '>';
		echo '<p><select name="existing_post_type"><option value="">' . esc_html__( 'Select a post type', 'bobuild' ) . '</option>';
		$current = $creating ? '' : (string) $sync['post_type'];
		$types   = self::existing_post_types();
		if ( '' !== $current && ! isset( $types[ $current ] ) ) {
			$types = array( $current => $current ) + $types;
		}
		foreach ( $types as $slug => $label ) {
			echo '<option value="' . esc_attr( $slug ) . '" ' . selected( $current, $slug, false ) . '>' . esc_html( $label . ' (' . $slug . ')' ) . '</option>';
		}
		echo '</select></p>';
		echo '<p class="description">' . esc_html__( 'Posts from Bobuild are added to this post type. Posts and Pages are built in. Other entries come from plugins and the theme.', 'bobuild' ) . '</p></div>';
		echo '</td></tr>';
		echo '<tr><th><label for="bobuild-author">' . esc_html__( 'Author for new posts', 'bobuild' ) . '</label></th><td>';
		wp_dropdown_users(
			array(
				'name'     => 'author',
				'id'       => 'bobuild-author',
				'selected' => (int) ( $sync['author'] ?? 0 ),
			)
		);
		echo '</td></tr></table></div>';

		echo '<div class="bobuild-card"><h2>' . esc_html__( 'Schedule', 'bobuild' ) . '</h2><table class="form-table">';
		echo '<tr><th>' . esc_html__( 'Strategy', 'bobuild' ) . '</th><td><select name="strategy">';
		foreach ( array(
			'add'              => __( 'Add', 'bobuild' ),
			'add_update'       => __( 'Add and update', 'bobuild' ),
			'add_update_prune' => __( 'Add, update, and remove', 'bobuild' ),
		) as $value => $label ) {
			echo '<option value="' . esc_attr( $value ) . '" ' . selected( (string) $sync['strategy'], $value, false ) . '>' . esc_html( $label ) . '</option>';
		}
		echo '</select></td></tr>';
		echo '<tr><th>' . esc_html__( 'Default status', 'bobuild' ) . '</th><td><select name="post_status">';
		foreach ( array( 'publish', 'draft', 'pending', 'private' ) as $status ) {
			echo '<option value="' . esc_attr( $status ) . '" ' . selected( (string) $sync['post_status'], $status, false ) . '>' . esc_html( $status ) . '</option>';
		}
		echo '</select></td></tr>';
		// phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- interval_select() escapes its attributes and labels.
		echo '<tr><th>' . esc_html__( 'Run every', 'bobuild' ) . '</th><td>' . self::interval_select( 'interval', (string) ( $sync['interval'] ?? 'hourly' ) ) . '</td></tr>';
		// phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- interval_select() escapes its attributes and labels.
		echo '<tr><th>' . esc_html__( 'Full run every', 'bobuild' ) . '</th><td>' . self::interval_select( 'full_interval', (string) ( $sync['full_interval'] ?? 'daily' ), true ) . '<p class="description">' . esc_html__( 'A full run is the one that removes missing posts. With a modified-at field, the regular run only fetches records changed since last time. Without that field, Run every reads the whole endpoint and Full run every is unused.', 'bobuild' ) . '</p></td></tr>';
		echo '<tr><th><label for="bobuild-modified">' . esc_html__( 'Modified-at field', 'bobuild' ) . '</label></th><td><input name="modified_field" id="bobuild-modified" value="' . esc_attr( (string) ( $sync['modified_field'] ?? '' ) ) . '"><p class="description">' . esc_html__( 'JSON key of a datetime the endpoint accepts as a filter. Leave empty to read the whole endpoint every time. Use the same timezone in WordPress and in the Bobuild app.', 'bobuild' ) . '</p></td></tr>';
		echo '<tr><th>' . esc_html__( 'Run after', 'bobuild' ) . '</th><td><select name="run_after"><option value="">' . esc_html__( 'Nothing', 'bobuild' ) . '</option>';
		foreach ( Repository::syncs() as $other ) {
			if ( (string) $other['id'] === (string) $sync['id'] ) {
				continue;
			}
			echo '<option value="' . esc_attr( (string) $other['id'] ) . '" ' . selected( (string) ( $sync['run_after'] ?? '' ), (string) $other['id'], false ) . '>' . esc_html( (string) $other['name'] ) . '</option>';
		}
		echo '</select><p class="description">' . esc_html__( 'Use the same endpoint key on both syncs so a relation finds the post from the matching app.', 'bobuild' ) . '</p></td></tr>';
		echo '<tr><th>' . esc_html__( 'Endpoint key taxonomy', 'bobuild' ) . '</th><td><input name="endpoint_taxonomy" value="' . esc_attr( (string) ( $sync['endpoint_taxonomy'] ?? '' ) ) . '" placeholder="' . esc_attr__( 'slug, optional', 'bobuild' ) . '"> ';
		echo '<input name="endpoint_taxonomy_label" value="' . esc_attr( (string) ( $sync['endpoint_taxonomy_label'] ?? '' ) ) . '" placeholder="' . esc_attr__( 'Label', 'bobuild' ) . '"><p class="description">' . esc_html__( 'When set, each post is tagged with its endpoint key.', 'bobuild' ) . '</p></td></tr>';
		echo '<tr><th>' . esc_html__( 'Schedule', 'bobuild' ) . '</th><td><label><input type="checkbox" name="schedule_paused" value="1" ' . checked( ! empty( $sync['schedule_paused'] ), true, false ) . '> ' . esc_html__( 'Pause automatic runs', 'bobuild' ) . '</label></td></tr>';
		echo '</table></div>';

		echo '<div class="bobuild-card"><h2>' . esc_html__( 'Endpoints', 'bobuild' ) . '</h2>';
		echo '<p class="description">' . esc_html__( 'Several apps that expose the same fields can feed this post type. Choose a List path from the API description for that connection. The path is stored without the /_api prefix. The endpoint key is yours (a year, a region, a brand). Related syncs must use the same key for the same app.', 'bobuild' ) . '</p>';
		echo '<table class="bobuild-rows"><thead><tr><th>' . esc_html__( 'Connection', 'bobuild' ) . '</th><th>' . esc_html__( 'Path', 'bobuild' ) . '</th><th>' . esc_html__( 'Endpoint key', 'bobuild' ) . '</th></tr></thead><tbody id="bobuild-endpoints">';
		foreach ( array_values( (array) $sync['endpoints'] ) as $index => $endpoint ) {
			// phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- endpoint_row() escapes its attributes and text.
			echo self::endpoint_row( (string) $index, is_array( $endpoint ) ? $endpoint : array() );
		}
		echo '</tbody></table><p><button type="button" class="button" data-bobuild-add="#bobuild-endpoints" data-bobuild-template="#bobuild-endpoint-template">' . esc_html__( 'Add endpoint', 'bobuild' ) . '</button> ';
		echo '<button class="button" name="bobuild_action" value="refresh">' . esc_html__( 'Refresh path list', 'bobuild' ) . '</button></p></div>';

		echo '<div class="bobuild-card"><h2>' . esc_html__( 'Fields', 'bobuild' ) . '</h2>';
		echo '<p class="description">' . esc_html__( 'Add fields lists every field from the API description. Fetch sample then fills real values. Set one field to ID. That value matches each Bobuild record to its post, and the JSON name can be anything the endpoint uses. Don’t import leaves a field out, and a later fetch will not add it back.', 'bobuild' ) . '</p>';
		echo '<table class="bobuild-rows bobuild-fields"><colgroup><col><col class="bobuild-sample"><col><col></colgroup><thead><tr><th>' . esc_html__( 'JSON key', 'bobuild' ) . '</th><th>' . esc_html__( 'Sample', 'bobuild' ) . '</th><th>' . esc_html__( 'WordPress field', 'bobuild' ) . '</th><th>' . esc_html__( 'Details', 'bobuild' ) . '</th></tr></thead><tbody id="bobuild-mappings">';
		$post_type = (string) $sync['post_type'];
		foreach ( self::editor_mappings( $sync ) as $index => $mapping ) {
			// phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- mapping_row() escapes its attributes and text.
			echo self::mapping_row( (string) $index, $mapping, $samples, $post_type );
		}
		echo '</tbody></table><p><button type="button" class="button" data-bobuild-add="#bobuild-mappings" data-bobuild-template="#bobuild-mapping-template">' . esc_html__( 'Add field', 'bobuild' ) . '</button></p></div>';

		if ( '' !== (string) ( $sync['secret'] ?? '' ) ) {
			$url = add_query_arg( 'token', (string) $sync['secret'], rest_url( 'bobuild/v1/syncs/' . $sync['id'] . '/run' ) );
			echo '<div class="bobuild-card"><h2>' . esc_html__( 'Run URL', 'bobuild' ) . '</h2><p class="description">' . esc_html__( 'Send a POST request to this URL. Opening it in a browser does not start a run. Add &full=1 to read the whole endpoint.', 'bobuild' ) . '</p><input class="large-text" readonly value="' . esc_attr( $url ) . '"></div>';
		}

		echo '<p>';
		submit_button( __( 'Save', 'bobuild' ), 'primary', 'bobuild_action_save', false );
		echo ' ';
		echo '<button class="button" name="bobuild_action" value="fields">' . esc_html__( 'Add fields', 'bobuild' ) . '</button> ';
		echo '<button class="button" name="bobuild_action" value="sample">' . esc_html__( 'Fetch sample', 'bobuild' ) . '</button> ';
		echo '<button class="button" name="bobuild_action" value="run_incremental">' . esc_html__( 'Run now', 'bobuild' ) . '</button> ';
		echo '<button class="button" name="bobuild_action" value="run_full">' . esc_html__( 'Full run', 'bobuild' ) . '</button> ';
		echo '<button class="button" name="bobuild_action" value="regen">' . esc_html__( 'Regenerate run URL', 'bobuild' ) . '</button>';
		echo '</p></form>';

		// phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- endpoint_row() escapes its attributes and text.
		echo '<template id="bobuild-endpoint-template">' . self::endpoint_row( '__i__', array() ) . '</template>';
		// phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- wp_json_encode() produces JSON for a script block.
		echo '<script type="application/json" id="bobuild-catalog">' . wp_json_encode( self::catalogs() ) . '</script>';
		// phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- mapping_row() escapes its attributes and text.
		echo '<template id="bobuild-mapping-template">' . self::mapping_row( '__i__', array( 'target' => 'meta' ), array(), $post_type ) . '</template>';
		$choices = self::field_choices( $post_type );
		echo '<datalist id="bobuild-meta-keys">';
		foreach ( $choices['meta'] as $meta_key ) {
			echo '<option value="' . esc_attr( $meta_key ) . '"></option>';
		}
		echo '</datalist><datalist id="bobuild-taxonomies">';
		foreach ( $choices['taxonomy'] as $taxonomy => $label ) {
			echo '<option value="' . esc_attr( (string) $taxonomy ) . '">' . esc_html( $label ) . '</option>';
		}
		echo '</datalist>';
		if ( '' !== (string) $sync['id'] ) {
			$delete = wp_nonce_url( admin_url( 'admin-post.php?action=bobuild_delete_sync&id=' . $sync['id'] ), 'bobuild_delete_sync_' . $sync['id'] );
			echo '<p><a href="' . esc_url( $delete ) . '">' . esc_html__( 'Delete sync', 'bobuild' ) . '</a></p>';
		}
		echo '</div>';
	}

	/**
	 * @param array<string,mixed> $endpoint Endpoint.
	 */
	private static function endpoint_row( string $index, array $endpoint ): string {
		$html  = '<tr><td><select name="endpoints[' . esc_attr( $index ) . '][connection_id]"><option value=""></option>';
		foreach ( Repository::connections() as $connection ) {
			$html .= '<option value="' . esc_attr( (string) $connection['id'] ) . '" ' . selected( (string) ( $endpoint['connection_id'] ?? '' ), (string) $connection['id'], false ) . '>' . esc_html( (string) $connection['label'] ) . '</option>';
		}
		$html .= '</select><input type="hidden" name="endpoints[' . esc_attr( $index ) . '][id]" value="' . esc_attr( (string) ( $endpoint['id'] ?? '' ) ) . '"></td>';
		$path_name = 'endpoints[' . $index . '][path]';
		$html     .= '<td><select data-bobuild-path-select hidden aria-label="' . esc_attr__( 'List path without the /_api prefix', 'bobuild' ) . '"></select>';
		$html     .= '<input data-bobuild-path-input data-name="' . esc_attr( $path_name ) . '" name="' . esc_attr( $path_name ) . '" value="' . esc_attr( (string) ( $endpoint['path'] ?? '' ) ) . '" placeholder="/items" aria-label="' . esc_attr__( 'List path without the /_api prefix', 'bobuild' ) . '"></td>';
		$html .= '<td><input name="endpoints[' . esc_attr( $index ) . '][key]" value="' . esc_attr( (string) ( $endpoint['key'] ?? '' ) ) . '"></td></tr>';
		return $html;
	}

	/**
	 * @param array<string,mixed>                           $mapping   Mapping.
	 * @param array<string,array{value:string,kind:string}> $samples   Samples.
	 */
	private static function mapping_row( string $index, array $mapping, array $samples, string $post_type ): string {
		$key     = (string) ( $mapping['key'] ?? '' );
		$sample  = $samples[ $key ]['value'] ?? '';
		$kind    = $samples[ $key ]['kind'] ?? '';
		$target  = (string) ( $mapping['target'] ?? 'meta' );
		$choices = self::field_choices( $post_type );
		$meta    = (string) ( $mapping['meta_key'] ?? '' );
		$field   = (string) ( $mapping['field'] ?? '' );
		$html    = '<tr><td><input name="mappings[' . esc_attr( $index ) . '][key]" value="' . esc_attr( $key ) . '"></td>';
		$html   .= '<td class="bobuild-sample"><span class="bobuild-sample-value bobuild-muted">' . esc_html( $sample ) . ( '' !== $kind ? ' (' . esc_html( $kind ) . ')' : '' ) . '</span></td>';
		$html   .= '<td><select name="mappings[' . esc_attr( $index ) . '][target]" data-bobuild-target>';
		foreach ( self::targets() as $value => $label ) {
			$html .= '<option value="' . esc_attr( $value ) . '" ' . selected( $target, $value, false ) . '>' . esc_html( $label ) . '</option>';
		}
		$html .= '</select> <button type="button" class="button-link" data-bobuild-remove>' . esc_html__( 'Remove', 'bobuild' ) . '</button></td><td>';
		$html .= '<div data-bobuild-details' . ( 'skip' === $target ? ' hidden' : '' ) . '>';
		$html .= '<div class="bobuild-detail" data-bobuild-when="meta"' . self::slot_hidden( $target, 'meta' ) . '><input name="mappings[' . esc_attr( $index ) . '][meta_key]" value="' . esc_attr( $meta ) . '" list="bobuild-meta-keys" placeholder="' . esc_attr__( 'meta key', 'bobuild' ) . '" aria-label="' . esc_attr__( 'Custom field', 'bobuild' ) . '"' . self::slot_disabled( $target, 'meta' ) . '>';
		$html .= '<p class="description">' . esc_html__( 'Pick a custom field already stored on this post type, or type a new meta key.', 'bobuild' ) . '</p></div>';
		$html .= '<div class="bobuild-detail" data-bobuild-when="taxonomy"' . self::slot_hidden( $target, 'taxonomy' ) . '><input name="mappings[' . esc_attr( $index ) . '][taxonomy]" value="' . esc_attr( (string) ( $mapping['taxonomy'] ?? '' ) ) . '" list="bobuild-taxonomies" placeholder="' . esc_attr__( 'taxonomy slug', 'bobuild' ) . '"' . self::slot_disabled( $target, 'taxonomy' ) . '></div>';
		$html .= '<div class="bobuild-detail" data-bobuild-when="acf"' . self::slot_hidden( $target, 'acf' ) . '>' . self::named_choice( 'mappings[' . $index . '][field]', $field, $choices['acf'], __( 'Select an ACF field', 'bobuild' ), __( 'ACF field name', 'bobuild' ), self::slot_on( $target, 'acf' ) );
		if ( array() === $choices['acf'] ) {
			$note = function_exists( 'acf_get_field_groups' )
				? __( 'No Advanced Custom Fields for this post type yet. Type the field name, or save the post type and reopen this screen.', 'bobuild' )
				: __( 'Advanced Custom Fields is not active. Type the field name.', 'bobuild' );
			$html .= '<p class="description">' . esc_html( $note ) . '</p>';
		}
		$html .= '</div>';
		$html .= '<div class="bobuild-detail" data-bobuild-when="metabox"' . self::slot_hidden( $target, 'metabox' ) . '>' . self::named_choice( 'mappings[' . $index . '][field]', $field, $choices['metabox'], __( 'Select a Meta Box field', 'bobuild' ), __( 'Meta Box field id', 'bobuild' ), self::slot_on( $target, 'metabox' ) ) . '</div>';
		$html .= '<div class="bobuild-detail" data-bobuild-when="seo"' . self::slot_hidden( $target, 'seo' ) . '>' . self::named_choice( 'mappings[' . $index . '][field]', $field, $choices['seo'], __( 'Select an SEO field', 'bobuild' ), '', self::slot_on( $target, 'seo' ) ) . '</div>';
		$html .= '<div class="bobuild-detail" data-bobuild-when="alt"' . self::slot_hidden( $target, 'alt' ) . '><input name="mappings[' . esc_attr( $index ) . '][alt_key]" value="' . esc_attr( (string) ( $mapping['alt_key'] ?? '' ) ) . '" placeholder="' . esc_attr__( 'alt text key', 'bobuild' ) . '"' . self::slot_disabled( $target, 'alt' ) . '></div>';
		$html .= '<div class="bobuild-detail" data-bobuild-when="relation"' . self::slot_hidden( $target, 'relation' ) . '><select name="mappings[' . esc_attr( $index ) . '][relation_sync]"' . self::slot_disabled( $target, 'relation' ) . '><option value="">' . esc_html__( 'Relation sync', 'bobuild' ) . '</option>';
		foreach ( Repository::syncs() as $other ) {
			$html .= '<option value="' . esc_attr( (string) $other['id'] ) . '" ' . selected( (string) ( $mapping['relation_sync'] ?? '' ), (string) $other['id'], false ) . '>' . esc_html( (string) $other['name'] ) . '</option>';
		}
		$html .= '</select></div>';
		$html .= '<div class="bobuild-detail" data-bobuild-when="cast"' . self::slot_hidden( $target, 'cast' ) . '><select name="mappings[' . esc_attr( $index ) . '][cast]"' . self::slot_disabled( $target, 'cast' ) . '><option value="">' . esc_html__( 'Auto', 'bobuild' ) . '</option>';
		foreach ( array( 'text', 'image', 'gallery', 'relation', 'terms' ) as $cast ) {
			$html .= '<option value="' . esc_attr( $cast ) . '" ' . selected( (string) ( $mapping['cast'] ?? '' ), $cast, false ) . '>' . esc_html( $cast ) . '</option>';
		}
		$html .= '</select></div>';
		$html .= '<div class="bobuild-detail" data-bobuild-when="markdown"' . self::slot_hidden( $target, 'markdown' ) . '><label><input type="checkbox" name="mappings[' . esc_attr( $index ) . '][markdown]" value="1" ' . checked( ! empty( $mapping['markdown'] ), true, false ) . self::slot_disabled( $target, 'markdown' ) . '> ' . esc_html__( 'Markdown', 'bobuild' ) . '</label></div>';
		$html .= self::status_map_editor( $index, is_array( $mapping['status_map'] ?? null ) ? $mapping['status_map'] : array(), 'post_status' === $target );
		$html .= '</div></td></tr>';
		return $html;
	}

	/**
	 * A select when the site already knows the field names, otherwise a text input.
	 *
	 * @param array<string,string> $choices Value => label.
	 */
	private static function named_choice( string $name, string $current, array $choices, string $empty_label, string $placeholder, bool $enabled ): string {
		$disabled = $enabled ? '' : ' disabled';
		if ( array() === $choices ) {
			return '<input name="' . esc_attr( $name ) . '" value="' . esc_attr( $current ) . '" placeholder="' . esc_attr( $placeholder ) . '"' . $disabled . '>';
		}
		if ( '' !== $current && ! isset( $choices[ $current ] ) ) {
			$choices = array( $current => $current ) + $choices;
		}
		$html = '<select name="' . esc_attr( $name ) . '"' . $disabled . '><option value="">' . esc_html( $empty_label ) . '</option>';
		foreach ( $choices as $value => $label ) {
			$html .= '<option value="' . esc_attr( (string) $value ) . '" ' . selected( $current, (string) $value, false ) . '>' . esc_html( $label ) . '</option>';
		}
		return $html . '</select>';
	}

	/**
	 * @param array<string,string> $map Bobuild value => WordPress status.
	 */
	private static function status_map_editor( string $index, array $map, bool $visible ): string {
		$pairs = array();
		foreach ( $map as $from => $to ) {
			$pairs[] = array(
				'from' => (string) $from,
				'to'   => (string) $to,
			);
		}
		if ( array() === $pairs ) {
			$pairs[] = array(
				'from' => '',
				'to'   => 'publish',
			);
		}
		$html  = '<div class="bobuild-detail" data-bobuild-when="status" data-bobuild-status' . ( $visible ? '' : ' hidden' ) . '>';
		$html .= '<p class="description">' . esc_html__( 'Match a value from Bobuild to a post status. Any other value uses the default status for this sync.', 'bobuild' ) . '</p>';
		$html .= '<div data-bobuild-status-rows>';
		foreach ( $pairs as $pair_index => $pair ) {
			$html .= self::status_pair( $index, (string) $pair_index, $pair['from'], $pair['to'], false, $visible );
		}
		$html .= '</div>';
		$html .= self::status_pair( $index, '__j__', '', 'publish', true, $visible );
		$html .= '<button type="button" class="button-link" data-bobuild-add-status>' . esc_html__( 'Add value', 'bobuild' ) . '</button>';
		$html .= '</div>';
		return $html;
	}

	private static function status_pair( string $index, string $pair_index, string $from, string $to, bool $proto = false, bool $enabled = true ): string {
		$name     = 'mappings[' . esc_attr( $index ) . '][status_map][' . esc_attr( $pair_index ) . ']';
		$disabled = $enabled ? '' : ' disabled';
		$html     = '<div class="bobuild-status-row"' . ( $proto ? ' data-bobuild-status-proto hidden' : ' data-bobuild-status-row' ) . '>';
		$html    .= '<input name="' . $name . '[from]" value="' . esc_attr( $from ) . '" placeholder="' . esc_attr__( 'Value from Bobuild', 'bobuild' ) . '" aria-label="' . esc_attr__( 'Value from Bobuild', 'bobuild' ) . '"' . $disabled . '>';
		$html    .= '<span class="bobuild-muted">' . esc_html__( 'becomes', 'bobuild' ) . '</span>';
		$html    .= '<select name="' . $name . '[to]" aria-label="' . esc_attr__( 'Post status', 'bobuild' ) . '"' . $disabled . '>';
		foreach ( self::post_statuses() as $value => $label ) {
			$html .= '<option value="' . esc_attr( $value ) . '" ' . selected( $to, $value, false ) . '>' . esc_html( $label ) . '</option>';
		}
		$html .= '</select>';
		$html .= '<button type="button" class="button-link" data-bobuild-remove>' . esc_html__( 'Remove', 'bobuild' ) . '</button>';
		$html .= '</div>';
		return $html;
	}

	/**
	 * @return array<string,string>
	 */
	private static function post_statuses(): array {
		return array(
			'publish' => __( 'Published', 'bobuild' ),
			'draft'   => __( 'Draft', 'bobuild' ),
			'pending' => __( 'Pending review', 'bobuild' ),
			'private' => __( 'Private', 'bobuild' ),
		);
	}

	/**
	 * Which detail blocks belong to a WordPress field target.
	 *
	 * @return list<string>
	 */
	private static function slots_for( string $target ): array {
		return match ( $target ) {
			'meta' => array( 'meta', 'cast' ),
			'relation' => array( 'meta', 'relation', 'cast' ),
			'taxonomy' => array( 'taxonomy' ),
			'acf' => array( 'acf', 'cast' ),
			'metabox' => array( 'metabox', 'cast' ),
			'seo' => array( 'seo' ),
			'featured_image', 'file', 'gallery' => array( 'alt', 'cast' ),
			'post_content' => array( 'markdown' ),
			'post_status' => array( 'status' ),
			default => array(),
		};
	}

	private static function slot_on( string $target, string $slot ): bool {
		return in_array( $slot, self::slots_for( $target ), true );
	}

	private static function slot_hidden( string $target, string $slot ): string {
		return self::slot_on( $target, $slot ) ? '' : ' hidden';
	}

	private static function slot_disabled( string $target, string $slot ): string {
		return self::slot_on( $target, $slot ) ? '' : ' disabled';
	}

	/**
	 * Field names the site can offer while mapping.
	 *
	 * @return array{meta:list<string>,acf:array<string,string>,metabox:array<string,string>,seo:array<string,string>,taxonomy:array<string,string>}
	 */
	private static function field_choices( string $post_type ): array {
		static $cache = array();
		if ( isset( $cache[ $post_type ] ) ) {
			return $cache[ $post_type ];
		}
		$cache[ $post_type ] = array(
			'meta'     => self::meta_key_suggestions( $post_type ),
			'acf'      => self::acf_field_choices( $post_type ),
			'metabox'  => self::metabox_field_choices( $post_type ),
			'seo'      => array(
				'yoast_title'    => __( 'Yoast title', 'bobuild' ),
				'yoast_desc'     => __( 'Yoast description', 'bobuild' ),
				'yoast_focus'    => __( 'Yoast focus keyphrase', 'bobuild' ),
				'rankmath_title' => __( 'Rank Math title', 'bobuild' ),
				'rankmath_desc'  => __( 'Rank Math description', 'bobuild' ),
				'rankmath_focus' => __( 'Rank Math focus keyword', 'bobuild' ),
				'seopress_title' => __( 'SEOPress title', 'bobuild' ),
				'seopress_desc'  => __( 'SEOPress description', 'bobuild' ),
				'seopress_focus' => __( 'SEOPress target keyword', 'bobuild' ),
				'aioseo_title'   => __( 'All in One SEO title', 'bobuild' ),
				'aioseo_desc'    => __( 'All in One SEO description', 'bobuild' ),
			),
			'taxonomy' => self::taxonomy_choices( $post_type ),
		);
		return $cache[ $post_type ];
	}

	/**
	 * @return list<string>
	 */
	private static function meta_key_suggestions( string $post_type ): array {
		$keys = array();
		if ( function_exists( 'get_registered_meta_keys' ) ) {
			foreach ( get_registered_meta_keys( 'post', $post_type ) as $key => $args ) {
				if ( is_string( $key ) && '' !== $key && ! str_starts_with( $key, '_' ) ) {
					$keys[ $key ] = true;
				}
			}
		}
		if ( '' !== $post_type ) {
			global $wpdb;
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.SlowDBQuery.slow_db_query_meta_key -- suggestions for existing public meta keys on this post type.
			$found = $wpdb->get_col(
				$wpdb->prepare(
					'SELECT DISTINCT pm.meta_key FROM %i pm INNER JOIN %i p ON p.ID = pm.post_id WHERE p.post_type = %s AND pm.meta_key NOT LIKE %s ORDER BY pm.meta_key ASC LIMIT 300',
					$wpdb->postmeta,
					$wpdb->posts,
					$post_type,
					$wpdb->esc_like( '_' ) . '%'
				)
			);
			foreach ( is_array( $found ) ? $found : array() as $key ) {
				if ( is_string( $key ) && '' !== $key ) {
					$keys[ $key ] = true;
				}
			}
		}
		$list = array_keys( $keys );
		sort( $list );
		return $list;
	}

	/**
	 * @return array<string,string>
	 */
	private static function acf_field_choices( string $post_type ): array {
		if ( ! function_exists( 'acf_get_field_groups' ) || ! function_exists( 'acf_get_fields' ) ) {
			return array();
		}
		$groups = array();
		if ( '' !== $post_type ) {
			$matched = acf_get_field_groups( array( 'post_type' => $post_type ) );
			if ( is_array( $matched ) ) {
				$groups = $matched;
			}
		}
		if ( array() === $groups ) {
			$all = acf_get_field_groups();
			$groups = is_array( $all ) ? $all : array();
		}
		$choices = array();
		foreach ( $groups as $group ) {
			if ( ! is_array( $group ) ) {
				continue;
			}
			$fields = acf_get_fields( $group );
			if ( ! is_array( $fields ) ) {
				continue;
			}
			$group_label = (string) ( $group['title'] ?? '' );
			self::collect_acf_fields( $fields, $group_label, $choices );
		}
		return $choices;
	}

	/**
	 * @param array<int,mixed>     $fields  ACF field definitions.
	 * @param array<string,string> $choices Value => label.
	 */
	private static function collect_acf_fields( array $fields, string $group_label, array &$choices ): void {
		foreach ( $fields as $field ) {
			if ( ! is_array( $field ) ) {
				continue;
			}
			$type = (string) ( $field['type'] ?? '' );
			if ( in_array( $type, array( 'tab', 'message', 'accordion', 'repeater', 'flexible_content', 'clone' ), true ) ) {
				continue;
			}
			if ( 'group' === $type && isset( $field['sub_fields'] ) && is_array( $field['sub_fields'] ) ) {
				self::collect_acf_fields( $field['sub_fields'], $group_label, $choices );
				continue;
			}
			$name = (string) ( $field['name'] ?? '' );
			if ( '' === $name || isset( $choices[ $name ] ) ) {
				continue;
			}
			$label = (string) ( $field['label'] ?? $name );
			$choices[ $name ] = '' !== $group_label ? $label . ' (' . $name . ') — ' . $group_label : $label . ' (' . $name . ')';
		}
	}

	/**
	 * @return array<string,string>
	 */
	private static function metabox_field_choices( string $post_type ): array {
		if ( '' === $post_type || ! function_exists( 'rwmb_get_object_fields' ) ) {
			return array();
		}
		$fields = rwmb_get_object_fields( $post_type );
		if ( ! is_array( $fields ) ) {
			return array();
		}
		$choices = array();
		foreach ( $fields as $id => $field ) {
			$id = (string) $id;
			if ( '' === $id ) {
				continue;
			}
			$label = is_array( $field ) ? (string) ( $field['name'] ?? $id ) : $id;
			$choices[ $id ] = $label . ' (' . $id . ')';
		}
		return $choices;
	}

	/**
	 * @return array<string,string>
	 */
	private static function taxonomy_choices( string $post_type ): array {
		$objects = '' !== $post_type ? get_object_taxonomies( $post_type, 'objects' ) : get_taxonomies( array( 'show_ui' => true ), 'objects' );
		$choices = array();
		foreach ( $objects as $name => $taxonomy ) {
			$name = (string) $name;
			if ( ! is_object( $taxonomy ) || str_starts_with( $name, 'wp_' ) || in_array( $name, array( 'nav_menu', 'link_category', 'post_format' ), true ) ) {
				continue;
			}
			$choices[ $name ] = (string) $taxonomy->labels->name;
		}
		asort( $choices );
		return $choices;
	}

	/**
	 * Post types already registered on the site, excluding internal ones.
	 *
	 * @return array<string,string> Slug => plural label.
	 */
	private static function existing_post_types(): array {
		$types = array();
		foreach ( get_post_types( array( 'show_ui' => true ), 'objects' ) as $name => $object ) {
			if ( str_starts_with( $name, 'wp_' ) || in_array( $name, array( 'attachment', 'acf-field', 'acf-field-group', 'scheduled-action' ), true ) ) {
				continue;
			}
			$types[ $name ] = (string) $object->labels->name;
		}
		asort( $types );
		return $types;
	}

	/**
	 * @return array<string,string>
	 */
	private static function targets(): array {
		return array(
			'skip'           => __( 'Don’t import', 'bobuild' ),
			'record_id'      => __( 'ID', 'bobuild' ),
			'post_title'     => __( 'Title', 'bobuild' ),
			'post_content'   => __( 'Content', 'bobuild' ),
			'post_excerpt'   => __( 'Excerpt', 'bobuild' ),
			'post_name'      => __( 'Slug', 'bobuild' ),
			'post_status'    => __( 'Status', 'bobuild' ),
			'featured_image' => __( 'Featured image', 'bobuild' ),
			'file'           => __( 'File', 'bobuild' ),
			'gallery'        => __( 'Gallery', 'bobuild' ),
			'taxonomy'       => __( 'Taxonomy', 'bobuild' ),
			'meta'           => __( 'Custom field', 'bobuild' ),
			'relation'       => __( 'Relation', 'bobuild' ),
			'acf'            => __( 'Advanced Custom Fields', 'bobuild' ),
			'metabox'        => __( 'Meta Box', 'bobuild' ),
			'seo'            => __( 'SEO', 'bobuild' ),
		);
	}

	private static function interval_select( string $name, string $current, bool $full = false ): string {
		$options = $full
			? array(
				'manual' => __( 'Manual only', 'bobuild' ),
				'daily'  => __( 'Daily', 'bobuild' ),
				'weekly' => __( 'Weekly', 'bobuild' ),
			)
			: array(
				'manual'     => __( 'Manual only', 'bobuild' ),
				'15min'      => __( 'Every 15 minutes', 'bobuild' ),
				'hourly'     => __( 'Hourly', 'bobuild' ),
				'twicedaily' => __( 'Twice daily', 'bobuild' ),
				'daily'      => __( 'Daily', 'bobuild' ),
				'weekly'     => __( 'Weekly', 'bobuild' ),
			);
		$html = '<select name="' . esc_attr( $name ) . '">';
		foreach ( $options as $value => $label ) {
			$html .= '<option value="' . esc_attr( $value ) . '" ' . selected( $current, $value, false ) . '>' . esc_html( $label ) . '</option>';
		}
		return $html . '</select>';
	}

	public static function save_connection(): void {
		check_admin_referer( 'bobuild_save_connection' );
		self::guard( 'bobuild_save_connection' );
		$id        = isset( $_POST['id'] ) ? sanitize_text_field( wp_unslash( $_POST['id'] ) ) : '';
		$existing  = '' !== $id ? Repository::connection( $id ) : null;
		$label     = isset( $_POST['label'] ) ? sanitize_text_field( wp_unslash( $_POST['label'] ) ) : '';
		$host      = isset( $_POST['host'] ) ? sanitize_text_field( wp_unslash( $_POST['host'] ) ) : '';
		$key_input = isset( $_POST['api_key'] ) ? sanitize_text_field( wp_unslash( $_POST['api_key'] ) ) : '';
		$origin    = Support::origin( $host );
		if ( '' === $label || '' === $origin ) {
			self::notice( 'error', __( 'Enter a name and a host such as yourapp.bobuild.com.', 'bobuild' ) );
			wp_safe_redirect( admin_url( 'admin.php?page=bobuild-connections&action=edit&id=' . $id ) );
			exit;
		}
		$api_key = '' !== $key_input ? $key_input : (string) ( $existing['api_key'] ?? '' );
		if ( '' === $api_key ) {
			self::notice( 'error', __( 'Enter an API key.', 'bobuild' ) );
			wp_safe_redirect( admin_url( 'admin.php?page=bobuild-connections&action=edit&id=' . $id ) );
			exit;
		}
		if ( '' === $id ) {
			$id = Support::id();
		}
		Repository::save_connection(
			array(
				'id'      => $id,
				'label'   => $label,
				'host'    => (string) preg_replace( '#^https://#', '', $origin ),
				'api_key' => $api_key,
			)
		);
		self::notice( 'success', __( 'Connection saved.', 'bobuild' ) );
		wp_safe_redirect( admin_url( 'admin.php?page=bobuild-connections' ) );
		exit;
	}

	public static function delete_connection(): void {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- the id is part of the nonce action verified below.
		$id = isset( $_GET['id'] ) ? sanitize_text_field( wp_unslash( $_GET['id'] ) ) : '';
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'You cannot delete this connection.', 'bobuild' ) );
		}
		check_admin_referer( 'bobuild_delete_connection_' . $id );
		Repository::delete_connection( $id );
		wp_safe_redirect( admin_url( 'admin.php?page=bobuild-connections' ) );
		exit;
	}

	public static function save_sync(): void {
		check_admin_referer( 'bobuild_sync' );
		self::guard( 'bobuild_sync' );
		$built = self::sync_from_post();
		if ( is_string( $built ) ) {
			self::notice( 'error', $built );
			$id = isset( $_POST['id'] ) ? sanitize_text_field( wp_unslash( $_POST['id'] ) ) : '';
			wp_safe_redirect( admin_url( 'admin.php?page=bobuild&action=edit&id=' . $id ) );
			exit;
		}
		$action = isset( $_POST['bobuild_action'] ) ? sanitize_key( wp_unslash( $_POST['bobuild_action'] ) ) : 'save';
		if ( 'regen' === $action ) {
			$built['secret'] = Support::secret();
		}
		Repository::save_sync( $built );
		flush_rewrite_rules( false );
		$type    = 'success';
		$message = __( 'Sync saved.', 'bobuild' );
		if ( 'refresh' === $action ) {
			self::catalogs( true );
			$message = __( 'Path list updated.', 'bobuild' );
		} elseif ( 'fields' === $action ) {
			list( $type, $message ) = self::fill_from_catalog( $built );
		} elseif ( 'sample' === $action ) {
			list( $type, $message ) = self::fetch_sample( $built );
		} elseif ( 'run_full' === $action || 'run_incremental' === $action ) {
			$run     = Scheduler::start( (string) $built['id'], 'run_full' === $action ? 'full' : 'incremental' );
			$message = 0 === $run ? __( 'A run is already in progress.', 'bobuild' ) : __( 'Run started.', 'bobuild' );
		}
		self::notice( $type, $message );
		wp_safe_redirect( admin_url( 'admin.php?page=bobuild&action=edit&id=' . $built['id'] ) );
		exit;
	}

	public static function delete_sync(): void {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- the id is part of the nonce action verified below.
		$id = isset( $_GET['id'] ) ? sanitize_text_field( wp_unslash( $_GET['id'] ) ) : '';
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'You cannot delete this sync.', 'bobuild' ) );
		}
		check_admin_referer( 'bobuild_delete_sync_' . $id );
		Repository::delete_sync( $id );
		wp_safe_redirect( admin_url( 'admin.php?page=bobuild' ) );
		exit;
	}

	public static function run_sync(): void {
		check_admin_referer( 'bobuild_run_sync' );
		self::guard( 'bobuild_run_sync' );
		$id   = isset( $_POST['id'] ) ? sanitize_text_field( wp_unslash( $_POST['id'] ) ) : '';
		$mode = isset( $_POST['mode'] ) && 'incremental' === sanitize_key( wp_unslash( $_POST['mode'] ) ) ? 'incremental' : 'full';
		$run  = Scheduler::start( $id, $mode );
		self::notice( 'success', 0 === $run ? __( 'A run is already in progress.', 'bobuild' ) : __( 'Run started.', 'bobuild' ) );
		wp_safe_redirect( admin_url( 'admin.php?page=bobuild' ) );
		exit;
	}

	public static function uninstall_pref(): void {
		check_admin_referer( 'bobuild_uninstall_pref' );
		self::guard( 'bobuild_uninstall_pref' );
		update_option( 'bobuild_delete_posts', isset( $_POST['bobuild_delete_posts'] ) ? '1' : '0', false );
		self::notice( 'success', __( 'Settings saved.', 'bobuild' ) );
		wp_safe_redirect( admin_url( 'admin.php?page=bobuild-settings' ) );
		exit;
	}

	/**
	 * List endpoints from each connection's OpenAPI document.
	 *
	 * @return array<string,list<array{path:string,fields:list<array{name:string,type:string}>}>>
	 */
	private static function catalogs( bool $fresh = false ): array {
		$catalogs = array();
		foreach ( Repository::connections() as $id => $connection ) {
			if ( ! is_array( $connection ) ) {
				continue;
			}
			$id      = (string) $id;
			$cached  = $fresh ? false : get_transient( 'bobuild_catalog_' . $id );
			$lists = is_array( $cached ) ? $cached : self::fetch_catalog( $connection );
			if ( ! is_array( $cached ) ) {
				if ( array() === $lists ) {
					delete_transient( 'bobuild_catalog_' . $id );
				} else {
					set_transient( 'bobuild_catalog_' . $id, $lists, 5 * MINUTE_IN_SECONDS );
				}
			}
			$catalogs[ $id ] = $lists;
		}
		return $catalogs;
	}

	/**
	 * @param array<string,mixed> $connection Connection.
	 * @return list<array{path:string,fields:list<array{name:string,type:string}>}>
	 */
	private static function fetch_catalog( array $connection ): array {
		$origin = Support::origin( (string) ( $connection['host'] ?? '' ) );
		$key    = (string) ( $connection['api_key'] ?? '' );
		if ( '' === $origin || '' === $key ) {
			return array();
		}
		$transport = new Wp\Transport();
		foreach ( array( '/_api/openapi.json', '/_api/_openapi.json' ) as $path ) {
			$response = $transport->get(
				$origin . $path,
				array(
					'Authorization' => 'Bearer ' . $key,
					'Accept'        => 'application/json',
				)
			);
			if ( 200 !== (int) $response['status'] ) {
				continue;
			}
			$decoded = json_decode( $response['body'], true );
			if ( ! is_array( $decoded ) ) {
				continue;
			}
			$lists = Api\OpenApi::lists( $decoded );
			if ( array() !== $lists ) {
				return $lists;
			}
		}
		return array();
	}

	/**
	 * @param array<string,mixed> $sync Sync.
	 * @return array{0:string,1:string}
	 */
	private static function fill_from_catalog( array $sync ): array {
		$endpoints = array_values( (array) $sync['endpoints'] );
		if ( ! isset( $endpoints[0] ) || ! is_array( $endpoints[0] ) ) {
			return array( 'error', __( 'Add an endpoint before adding fields.', 'bobuild' ) );
		}
		$catalogs = self::catalogs( true );
		$records  = array();
		$missing  = array();
		foreach ( $endpoints as $endpoint ) {
			if ( ! is_array( $endpoint ) ) {
				continue;
			}
			$lists = $catalogs[ (string) ( $endpoint['connection_id'] ?? '' ) ] ?? array();
			$found = null;
			foreach ( $lists as $list ) {
				if ( (string) ( $list['path'] ?? '' ) === (string) ( $endpoint['path'] ?? '' ) ) {
					$found = $list;
				}
			}
			if ( ! is_array( $found ) ) {
				$missing[] = (string) ( $endpoint['key'] ?? '' );
				continue;
			}
			$records[] = Api\OpenApi::example_record( $found['fields'] );
		}
		if ( array() === $records ) {
			return array( 'error', __( 'The API description has no fields for these endpoints.', 'bobuild' ) );
		}
		return self::store_discovered( $sync, $records, $missing );
	}

	/**
	 * @param array<string,mixed>     $sync Sync.
	 * @param list<array<string,mixed>> $records Records or examples to inspect.
	 * @param list<string>            $warnings Endpoint keys that could not be read.
	 * @return array{0:string,1:string}
	 */
	private static function store_discovered( array $sync, array $records, array $warnings ): array {
		$mapper = new Mapper();
		$known  = array();
		foreach ( (array) $sync['mappings'] as $mapping ) {
			if ( is_array( $mapping ) && '' !== (string) ( $mapping['key'] ?? '' ) ) {
				$known[ (string) $mapping['key'] ] = true;
			}
		}
		$ignored = array();
		foreach ( (array) ( $sync['ignored_keys'] ?? array() ) as $key ) {
			if ( is_string( $key ) && '' !== $key ) {
				$ignored[] = $key;
			}
		}
		$sync['mappings']     = $mapper->merge_discovered( (array) $sync['mappings'], $mapper->discover( $records ), $ignored );
		$sync['ignored_keys'] = $ignored;
		$added                = 0;
		foreach ( $sync['mappings'] as $mapping ) {
			if ( ! isset( $known[ (string) ( $mapping['key'] ?? '' ) ] ) ) {
				++$added;
			}
		}
		Repository::save_sync( $sync );
		$message = sprintf(
			/* translators: %d: number of fields added from the endpoint. */
			_n( 'Added %d field from the endpoint.', 'Added %d fields from the endpoint.', $added, 'bobuild' ),
			$added
		);
		if ( array() !== $warnings ) {
			$message .= ' ' . __( 'No API description for: ', 'bobuild' ) . implode( ', ', $warnings );
		}
		return array( 'success', $message );
	}

	/**
	 * @param array<string,mixed> $sync Sync.
	 * @return array{0:string,1:string}
	 */
	private static function fetch_sample( array $sync ): array {
		$endpoints = array_values( (array) $sync['endpoints'] );
		if ( ! isset( $endpoints[0] ) || ! is_array( $endpoints[0] ) ) {
			return array( 'error', __( 'Add an endpoint before fetching a sample.', 'bobuild' ) );
		}
		$clients = new Clients();
		$page    = $clients->for_endpoint( $endpoints[0] )->page( null, array() );
		if ( ! $page->ok() ) {
			return array( 'error', $page->error );
		}
		$items  = $page->items;
		$others = array();
		foreach ( array_slice( $endpoints, 1 ) as $endpoint ) {
			if ( ! is_array( $endpoint ) ) {
				continue;
			}
			$other = $clients->for_endpoint( $endpoint )->page( null, array() );
			if ( ! $other->ok() ) {
				$others[] = array(
					'key'   => (string) $endpoint['key'],
					'error' => $other->error,
				);
				continue;
			}
			$keys = array();
			foreach ( $other->items as $item ) {
				$items[] = $item;
				foreach ( array_keys( $item ) as $key ) {
					$keys[ (string) $key ] = true;
				}
			}
			$others[] = array(
				'key'  => (string) $endpoint['key'],
				'keys' => $keys,
			);
		}
		$mapper = new Mapper();
		$known  = array();
		foreach ( (array) $sync['mappings'] as $mapping ) {
			if ( is_array( $mapping ) && '' !== (string) ( $mapping['key'] ?? '' ) ) {
				$known[ (string) $mapping['key'] ] = true;
			}
		}
		$ignored = array();
		foreach ( (array) ( $sync['ignored_keys'] ?? array() ) as $key ) {
			if ( is_string( $key ) && '' !== $key ) {
				$ignored[] = $key;
			}
		}
		$sync['samples']      = $mapper->samples( $items );
		$sync['mappings']     = $mapper->merge_discovered( (array) $sync['mappings'], $mapper->discover( $items ), $ignored );
		$sync['ignored_keys'] = $ignored;
		$warnings             = array();
		foreach ( $others as $other ) {
			if ( isset( $other['error'] ) ) {
				$warnings[] = $other['key'] . ': ' . $other['error'];
				continue;
			}
			foreach ( $sync['mappings'] as $mapping ) {
				$mapped = (string) ( $mapping['key'] ?? '' );
				if ( '' !== $mapped && ! isset( $other['keys'][ $mapped ] ) ) {
					$warnings[] = $other['key'] . ': ' . $mapped;
				}
			}
		}
		$added               = 0;
		foreach ( $sync['mappings'] as $mapping ) {
			if ( ! isset( $known[ (string) ( $mapping['key'] ?? '' ) ] ) ) {
				++$added;
			}
		}
		Repository::save_sync( $sync );
		$message = sprintf(
			/* translators: %d: number of fields added from the endpoint. */
			_n( 'Added %d field from the endpoint.', 'Added %d fields from the endpoint.', $added, 'bobuild' ),
			$added
		);
		if ( array() !== $warnings ) {
			$message .= ' ' . __( 'Some mapped keys are missing on another endpoint: ', 'bobuild' ) . implode( ', ', $warnings );
		}
		return array( 'success', $message );
	}

	/**
	 * @return array<string,mixed>|string
	 */
	private static function sync_from_post(): array|string {
		check_admin_referer( 'bobuild_sync' );
		$id       = isset( $_POST['id'] ) ? sanitize_text_field( wp_unslash( $_POST['id'] ) ) : '';
		$existing = '' !== $id ? Repository::sync( $id ) : null;
		$name = isset( $_POST['name'] ) ? sanitize_text_field( wp_unslash( $_POST['name'] ) ) : '';
		$mode = 'existing' === sanitize_key( (string) ( $_POST['post_type_mode'] ?? 'create' ) ) ? 'existing' : 'create';
		if ( 'existing' === $mode ) {
			$type = isset( $_POST['existing_post_type'] ) ? substr( sanitize_key( wp_unslash( $_POST['existing_post_type'] ) ), 0, 20 ) : '';
		} else {
			$type = isset( $_POST['post_type'] ) ? substr( sanitize_key( wp_unslash( $_POST['post_type'] ) ), 0, 20 ) : '';
		}
		if ( '' === $name ) {
			return __( 'Enter a name.', 'bobuild' );
		}
		if ( '' === $type ) {
			return 'existing' === $mode
				? __( 'Choose the post type that should receive these posts.', 'bobuild' )
				: __( 'Enter a post type slug.', 'bobuild' );
		}
		if ( '' === $id ) {
			$id = Support::id();
		}
		$endpoints = array();
		$keys      = array();
		$posted = isset( $_POST['endpoints'] ) && is_array( $_POST['endpoints'] ) ? map_deep( wp_unslash( $_POST['endpoints'] ), 'sanitize_text_field' ) : array();
		foreach ( $posted as $endpoint ) {
			if ( ! is_array( $endpoint ) ) {
				continue;
			}
			$path = Support::path( sanitize_text_field( (string) ( $endpoint['path'] ?? '' ) ) );
			$key  = substr( sanitize_key( (string) ( $endpoint['key'] ?? '' ) ), 0, 100 );
			$conn = sanitize_text_field( (string) ( $endpoint['connection_id'] ?? '' ) );
			if ( '' === $path || '/' === $path || '' === $key || '' === $conn ) {
				continue;
			}
			if ( isset( $keys[ $key ] ) ) {
				return __( 'Endpoint keys must be unique in a sync.', 'bobuild' );
			}
			$keys[ $key ] = true;
			$endpoint_id  = sanitize_text_field( (string) ( $endpoint['id'] ?? '' ) );
			$endpoints[]  = array(
				'id'            => '' !== $endpoint_id ? $endpoint_id : Support::id(),
				'connection_id' => $conn,
				'path'          => $path,
				'key'           => $key,
			);
		}
		$mappings    = array();
		$ignored     = array();
		$posted_keys = array();
		$posted_m = isset( $_POST['mappings'] ) && is_array( $_POST['mappings'] ) ? map_deep( wp_unslash( $_POST['mappings'] ), 'sanitize_text_field' ) : array();
		foreach ( $posted_m as $mapping ) {
			if ( ! is_array( $mapping ) ) {
				continue;
			}
			$key = sanitize_text_field( (string) ( $mapping['key'] ?? '' ) );
			if ( '' === $key || isset( $posted_keys[ $key ] ) ) {
				continue;
			}
			$posted_keys[ $key ] = true;
			$target              = sanitize_key( (string) ( $mapping['target'] ?? 'meta' ) );
			if ( 'skip' === $target || ! array_key_exists( $target, self::targets() ) ) {
				$ignored[ $key ] = true;
				continue;
			}
			$status_map = array();
			if ( isset( $mapping['status_map'] ) && is_array( $mapping['status_map'] ) ) {
				foreach ( $mapping['status_map'] as $pair ) {
					if ( ! is_array( $pair ) ) {
						continue;
					}
					$from = sanitize_text_field( (string) ( $pair['from'] ?? '' ) );
					$to   = sanitize_key( (string) ( $pair['to'] ?? '' ) );
					if ( '' === $from || isset( $status_map[ $from ] ) || ! array_key_exists( $to, self::post_statuses() ) ) {
						continue;
					}
					$status_map[ $from ] = $to;
				}
			}
			$mappings[] = array(
				'key'           => $key,
				'target'        => $target,
				'meta_key'      => sanitize_key( (string) ( $mapping['meta_key'] ?? '' ) ), // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key -- mapping option, not a query.
				'taxonomy'      => sanitize_key( (string) ( $mapping['taxonomy'] ?? '' ) ),
				'field'         => sanitize_text_field( (string) ( $mapping['field'] ?? '' ) ),
				'alt_key'       => sanitize_text_field( (string) ( $mapping['alt_key'] ?? '' ) ),
				'relation_sync' => sanitize_text_field( (string) ( $mapping['relation_sync'] ?? '' ) ),
				'cast'          => sanitize_key( (string) ( $mapping['cast'] ?? '' ) ),
				'markdown'      => ! empty( $mapping['markdown'] ),
				'status_map'    => $status_map,
			);
		}
		$samples = is_array( $existing['samples'] ?? null ) ? $existing['samples'] : array();
		$kept    = array();
		foreach ( $mappings as $mapping ) {
			$kept[ (string) $mapping['key'] ] = true;
		}
		foreach ( array_keys( $samples ) as $key ) {
			$key = (string) $key;
			if ( '' !== $key && ! isset( $kept[ $key ] ) && ! isset( $posted_keys[ $key ] ) ) {
				$ignored[ $key ] = true;
			}
		}
		foreach ( (array) ( $existing['ignored_keys'] ?? array() ) as $key ) {
			$key = (string) $key;
			if ( '' !== $key && ! isset( $kept[ $key ] ) ) {
				$ignored[ $key ] = true;
			}
		}
		$strategy = sanitize_key( (string) ( $_POST['strategy'] ?? 'add_update' ) );
		if ( ! in_array( $strategy, array( 'add', 'add_update', 'add_update_prune' ), true ) ) {
			$strategy = 'add_update';
		}
		$status = sanitize_key( (string) ( $_POST['post_status'] ?? 'publish' ) );
		if ( ! in_array( $status, array( 'publish', 'draft', 'pending', 'private' ), true ) ) {
			$status = 'publish';
		}
		$run_after = isset( $_POST['run_after'] ) ? sanitize_text_field( wp_unslash( $_POST['run_after'] ) ) : '';
		$summary   = array();
		foreach ( Repository::syncs() as $other ) {
			if ( (string) $other['id'] === $id ) {
				continue;
			}
			$summary[] = array(
				'id'        => (string) $other['id'],
				'run_after' => (string) ( $other['run_after'] ?? '' ),
			);
		}
		$summary[] = array(
			'id'        => $id,
			'run_after' => $run_after,
		);
		if ( Chain::has_cycle( $summary ) ) {
			return __( 'Those “run after” settings loop. A sync cannot wait on itself through other syncs.', 'bobuild' );
		}
		$action  = isset( $_POST['bobuild_action'] ) ? sanitize_key( wp_unslash( $_POST['bobuild_action'] ) ) : 'save';
		$id_maps = 0;
		foreach ( $mappings as $mapping ) {
			if ( 'record_id' === (string) ( $mapping['target'] ?? '' ) ) {
				++$id_maps;
			}
		}
		if ( ! in_array( $action, array( 'sample', 'fields', 'refresh' ), true ) && 1 !== $id_maps ) {
			return 0 === $id_maps
				? __( 'Choose one field as ID. The sync uses it to match each record to a post.', 'bobuild' )
				: __( 'Only one field can be ID.', 'bobuild' );
		}
		return array(
			'id'                      => $id,
			'name'                    => $name,
			'post_type_mode'          => $mode,
			'post_type'               => $type,
			'singular'                => isset( $_POST['singular'] ) ? sanitize_text_field( wp_unslash( $_POST['singular'] ) ) : '',
			'plural'                  => isset( $_POST['plural'] ) ? sanitize_text_field( wp_unslash( $_POST['plural'] ) ) : '',
			'strategy'                => $strategy,
			'author'                  => isset( $_POST['author'] ) ? absint( wp_unslash( $_POST['author'] ) ) : 0,
			'post_status'             => $status,
			'interval'                => sanitize_key( (string) ( $_POST['interval'] ?? 'hourly' ) ),
			'full_interval'           => sanitize_key( (string) ( $_POST['full_interval'] ?? 'daily' ) ),
			'modified_field'          => isset( $_POST['modified_field'] ) ? sanitize_text_field( wp_unslash( $_POST['modified_field'] ) ) : '',
			'run_after'               => $run_after,
			'endpoint_taxonomy'       => isset( $_POST['endpoint_taxonomy'] ) ? sanitize_key( wp_unslash( $_POST['endpoint_taxonomy'] ) ) : '',
			'endpoint_taxonomy_label' => isset( $_POST['endpoint_taxonomy_label'] ) ? sanitize_text_field( wp_unslash( $_POST['endpoint_taxonomy_label'] ) ) : '',
			'schedule_paused'         => isset( $_POST['schedule_paused'] ),
			'endpoints'               => $endpoints,
			'mappings'                => $mappings,
			'ignored_keys'            => array_keys( $ignored ),
			'samples'                 => $samples,
			'secret'                  => (string) ( $existing['secret'] ?? Support::secret() ),
		);
	}

	/**
	 * Saved mappings, plus discovered fields the user has not chosen yet.
	 *
	 * @param array<string,mixed> $sync Sync.
	 * @return list<array<string,mixed>>
	 */
	private static function editor_mappings( array $sync ): array {
		$rows = array();
		$seen = array();
		foreach ( (array) ( $sync['mappings'] ?? array() ) as $mapping ) {
			if ( ! is_array( $mapping ) ) {
				continue;
			}
			$key = (string) ( $mapping['key'] ?? '' );
			if ( '' === $key || isset( $seen[ $key ] ) ) {
				continue;
			}
			$rows[]        = $mapping;
			$seen[ $key ]  = true;
		}
		$samples = is_array( $sync['samples'] ?? null ) ? $sync['samples'] : array();
		foreach ( array_keys( $samples ) as $key ) {
			$key = (string) $key;
			if ( '' === $key || isset( $seen[ $key ] ) ) {
				continue;
			}
			$rows[]       = array(
				'key'    => $key,
				'target' => 'skip',
			);
			$seen[ $key ] = true;
		}
		if ( array() === $rows ) {
			$rows[] = array(
				'key'    => '',
				'target' => 'post_title',
			);
		}
		return $rows;
	}

	private static function uninstall_box(): void {
		echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '" class="bobuild-card">';
		wp_nonce_field( 'bobuild_uninstall_pref' );
		echo '<h2>' . esc_html__( 'Uninstall', 'bobuild' ) . '</h2>';
		echo '<p>' . esc_html__( 'Deleting the plugin removes connections, syncs, and run history. Synced posts stay on the site unless you check the box below.', 'bobuild' ) . '</p>';
		echo '<input type="hidden" name="action" value="bobuild_uninstall_pref">';
		echo '<label><input type="checkbox" name="bobuild_delete_posts" value="1" ' . checked( '1', (string) get_option( 'bobuild_delete_posts' ), false ) . '> ' . esc_html__( 'Delete synced posts when this plugin is uninstalled', 'bobuild' ) . '</label>';
		submit_button( __( 'Save settings', 'bobuild' ) );
		echo '</form>';
	}

	private static function guard( string $action ): void {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'You cannot manage Bobuild.', 'bobuild' ) );
		}
		check_admin_referer( $action );
	}

	private static function notice( string $type, string $text ): void {
		set_transient( 'bobuild_notice_' . get_current_user_id(), array( 'type' => $type, 'text' => $text ), 60 );
	}
}

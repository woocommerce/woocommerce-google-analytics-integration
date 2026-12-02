<?php
/**
 * MU-Plugin: Keep WP-CLI commands in the E2E environment working as on WP-CLI 2.
 *
 * WP-CLI 3 no longer removes the PHP memory limit, and `wp plugin` and `wp theme`
 * run as an admin request. Right after WooCommerce is activated, its setup wizard
 * redirect then ends the command without doing anything.
 *
 * This only affects WP-CLI requests. Browser requests are not changed.
 */

if ( defined( 'WP_CLI' ) && WP_CLI ) {
	// phpcs:ignore WordPress.PHP.IniSet.memory_limit_Disallowed -- WP-CLI 2 did the same for every command.
	ini_set( 'memory_limit', '-1' );

	add_filter( 'woocommerce_enable_setup_wizard', '__return_false' );
}

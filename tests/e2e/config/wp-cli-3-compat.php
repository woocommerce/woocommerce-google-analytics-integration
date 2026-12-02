<?php
/**
 * MU-Plugin: Keep WP-CLI commands working as on WP-CLI 2.
 *
 * WP-CLI 3 no longer removes the PHP memory limit, and `wp plugin` and `wp theme`
 * run as an admin request. Right after WooCommerce is activated, its setup wizard
 * redirect then ends the command without doing anything.
 *
 * Loaded by .wp-env.json (dev site), .wp-env.test.json (E2E site) and the
 * Plugin Check job in .github/workflows/checks.yml, which checks out this file
 * by its path.
 *
 * This only affects WP-CLI requests. Browser requests are not changed.
 */

if ( defined( 'WP_CLI' ) && WP_CLI ) {
	// phpcs:ignore WordPress.PHP.IniSet.memory_limit_Disallowed -- WP-CLI 2 did the same for every command.
	ini_set( 'memory_limit', '-1' );

	add_filter( 'woocommerce_enable_setup_wizard', '__return_false' );
}

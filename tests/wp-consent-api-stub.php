<?php
/**
 * Stub of the WP Consent API function the plugin reads, for tests that run without that plugin.
 *
 * @package GoogleAnalyticsIntegration\Tests
 */

if ( ! function_exists( 'wp_get_consent_type' ) ) {
	/**
	 * Get the active consent type.
	 *
	 * @return string
	 */
	function wp_get_consent_type() {
		return apply_filters( 'wp_get_consent_type', '' );
	}
}

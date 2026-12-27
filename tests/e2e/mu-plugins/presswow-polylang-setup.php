<?php

/**
 * Set Polylang up properly for the tests, the way its setup wizard does.
 *
 * On its first activation Polylang schedules a redirect of the next wp-admin request to its setup
 * wizard (admin.php?page=mlang_wizard). The redirect is not suppressed here. Instead, once Polylang
 * is active and its wizard has not been completed yet, the test setup completes the wizard:
 *
 * 1. It makes sure Polylang has its two test languages, English (en_US, default) and German (de_DE),
 *    which is what the wizard's languages step does.
 * 2. It assigns the default language to content that has none (the "Content without language" step)
 *    and creates missing translations of a static front page (the "Homepage" step).
 * 3. It opens the wizard over HTTP as the admin user and submits every step through to "Ready!",
 *    which saves the media step, dismisses the wizard notice on the last step, and makes Polylang
 *    itself clear the pending redirect when the wizard page is visited.
 *
 * Completion is remembered in the test option presswow_polylang_test_setup_done, so later requests do nothing, and a
 * Polylang that a test deactivated stays untouched until it is active again.
 */
function pwts_polylang_setup_state(): string {
	return (string) get_option( 'presswow_polylang_test_setup_done', '' );
}

function pwts_polylang_is_active(): bool {
	if ( ! function_exists( 'PLL' ) || ! isset( PLL()->model ) ) {
		return false;
	}
	require_once ABSPATH . 'wp-admin/includes/plugin.php';
	foreach ( array_keys( get_plugins() ) as $plugin_file ) {
		if ( 'polylang.php' === basename( $plugin_file ) && is_plugin_active( $plugin_file ) ) {
			return true;
		}
	}
	return false;
}

function pwts_ensure_polylang_languages(): void {
	$model = PLL()->model;
	$model->clean_languages_cache();

	$languages = array(
		array(
			'locale'         => 'en_US',
			'name'           => 'English',
			'slug'           => 'en',
			'flag_code'      => 'us',
			'no_default_cat' => true,
		),
		array(
			'locale'         => 'de_DE',
			'name'           => 'Deutsch',
			'slug'           => 'de',
			'flag_code'      => 'de',
			'no_default_cat' => true,
		),
	);

	foreach ( $languages as $language ) {
		if ( ! $model->get_language( $language['slug'] ) ) {
			$model->add_language( $language );
		}
	}

	if ( $model->get_language( 'en' ) ) {
		$model->update_default_lang( 'en' );
	}
}

function pwts_assign_polylang_content_languages(): void {
	$model = PLL()->model;

	if ( $model->get_objects_with_no_lang( 1 ) ) {
		$model->set_language_in_mass();
	}

	$home_page_id = 'page' === get_option( 'show_on_front' ) ? (int) get_option( 'page_on_front' ) : 0;
	if ( $home_page_id <= 0 || ! get_post( $home_page_id ) ) {
		return;
	}

	$translations  = $model->post->get_translations( $home_page_id );
	$home_language = $model->post->get_language( $home_page_id );
	if ( ! $home_language ) {
		$home_language = $model->languages->get_default();
		if ( $home_language ) {
			pll_set_post_language( $home_page_id, $home_language->slug );
			$translations[ $home_language->slug ] = $home_page_id;
		}
	}
	foreach ( $model->get_languages_list() as $language ) {
		if ( isset( $translations[ $language->slug ] ) ) {
			continue;
		}
		$translations[ $language->slug ] = wp_insert_post(
			array(
				'post_title'  => get_post( $home_page_id )->post_title . ' - ' . $language->name,
				'post_type'   => 'page',
				'post_status' => 'publish',
			)
		);
		pll_set_post_language( $translations[ $language->slug ], $language->slug );
	}
	pll_save_post_translations( $translations );
	$model->clean_languages_cache();
}

/**
 * Opens the wizard and submits each step as the admin user, until the wizard is left.
 */
function pwts_finish_polylang_wizard(): bool {
	$admins = get_users(
		array(
			'role'   => 'administrator',
			'number' => 1,
			'fields' => 'ID',
		)
	);
	if ( empty( $admins ) ) {
		return false;
	}

	$expiration = time() + HOUR_IN_SECONDS;
	$cookies    = array(
		( is_ssl() ? SECURE_AUTH_COOKIE : AUTH_COOKIE ) => wp_generate_auth_cookie( (int) $admins[0], $expiration, is_ssl() ? 'secure_auth' : 'auth' ),
		LOGGED_IN_COOKIE => wp_generate_auth_cookie( (int) $admins[0], $expiration, 'logged_in' ),
	);
	$cookie_header = '';
	foreach ( $cookies as $name => $value ) {
		$cookie_header .= $name . '=' . $value . '; ';
	}

	// Reach this same site directly, whatever host name the site URL uses.
	$port = (string) ( $_SERVER['SERVER_PORT'] ?? '80' );
	$url  = 'http://127.0.0.1' . ( '80' === $port ? '' : ':' . $port ) . '/wp-admin/admin.php?page=mlang_wizard';
	$host = (string) wp_parse_url( admin_url(), PHP_URL_HOST );
	$site_port = wp_parse_url( admin_url(), PHP_URL_PORT );
	if ( $site_port ) {
		$host .= ':' . $site_port;
	}

	$post = null;
	for ( $i = 0; $i < 10; $i++ ) {
		$args = array(
			'timeout'     => 30,
			'redirection' => 0,
			'headers'     => array(
				'Host'   => $host,
				'Cookie' => $cookie_header,
			),
		);
		if ( null === $post ) {
			$response = wp_remote_get( $url, $args );
		} else {
			$args['body'] = $post;
			$response     = wp_remote_post( $url, $args );
		}
		if ( is_wp_error( $response ) ) {
			return false;
		}

		$code = (int) wp_remote_retrieve_response_code( $response );
		if ( $code >= 300 && $code < 400 ) {
			$location = (string) wp_remote_retrieve_header( $response, 'location' );
			if ( '' === $location || ! str_contains( $location, 'page=mlang_wizard' ) ) {
				return true; // The wizard sent us on to wp-admin: it is finished.
			}
			$query = (string) wp_parse_url( $location, PHP_URL_QUERY );
			$url   = 'http://127.0.0.1' . ( '80' === $port ? '' : ':' . $port ) . '/wp-admin/admin.php' . ( '' === $query ? '' : '?' . $query );
			$post  = null;
			continue;
		}

		$body = (string) wp_remote_retrieve_body( $response );
		if ( 200 !== $code || ! str_contains( $body, 'pll-wizard-content' ) || ! preg_match( '/name="_pll_nonce" value="([^"]+)"/', $body, $matches ) ) {
			return false; // Not the wizard page, for example a login screen.
		}

		if ( str_contains( $body, 'class="last-step"' ) ) {
			return true; // "Ready!": showing this step dismisses the wizard notice.
		}

		$post = array(
			'_pll_nonce' => $matches[1],
			'save_step'  => '1',
		);
		if ( preg_match( '/name="media_support"/', $body ) && preg_match( '/name="media_support"[^>]*checked/', $body ) ) {
			$post['media_support'] = 'yes';
		}
	}

	return false;
}

function pwts_setup_polylang(): void {
	static $running = false;
	if ( $running ) {
		return;
	}
	if ( isset( $_GET['page'] ) && 'mlang_wizard' === $_GET['page'] ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		return;
	}
	if ( 'done' === pwts_polylang_setup_state() ) {
		return;
	}
	if ( ! pwts_polylang_is_active() ) {
		return;
	}

	$running = true;
	pwts_ensure_polylang_languages();
	pwts_assign_polylang_content_languages();
	if ( pwts_finish_polylang_wizard() ) {
		update_option( 'presswow_polylang_test_setup_done', 'done', false );
	}
	$running = false;
}
add_action( 'activated_plugin', 'pwts_setup_polylang', PHP_INT_MAX );
add_action( 'shutdown', 'pwts_setup_polylang', 100 );
add_action( 'admin_init', 'pwts_setup_polylang', 1 );

<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Render Pages
 */
class SeedProd_Lite_Render {
	/**
	 * Instance of this class.
	 *
	 * @var      object
	 */
	protected static $instance = null;

	/**
	 * Path.
	 *
	 * @var      string
	 */
	private $path = null;

	/**
	 * Set up class instance.
	 */
	public function __construct() {

		$get_post_type = ! empty( $_GET['post_type'] ) ? sanitize_text_field( wp_unslash( $_GET['post_type'] ) ) : null; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$get_preview   = ! empty( $_GET['preview'] ) ? sanitize_text_field( wp_unslash( $_GET['preview'] ) ) : null; // phpcs:ignore WordPress.Security.NonceVerification.Recommended

		// exit if a builder user previews.
		if ( 'seedprod' === $get_post_type && 'true' === $get_preview && current_user_can( apply_filters( 'seedprod_builder_menu_capability', 'edit_others_posts' ) ) ) {
			return false;
		}

		if ( ! seedprod_lite_cu( 'none' ) ) {
			$ts = get_option( 'seedprod_settings' );
			if ( ! empty( $ts ) ) {
				$seedprod_settings = json_decode( $ts, true );
				if ( ! empty( $seedprod_settings ) ) {
					extract( $seedprod_settings ); // phpcs:ignore WordPress.PHP.DontExtract.extract_extract
				}
			} else {
				return false;
			}

			// Actions & Filters if the landing page is active or being previewed.
			if ( ! empty( $seedprod_settings['enable_coming_soon_mode'] ) || ! empty( $seedprod_settings['enable_maintenance_mode'] ) ) {
				if ( function_exists( 'bp_is_active' ) ) {
					add_action( 'template_redirect', array( &$this, 'render_comingsoon_page' ), 9 );
					add_filter( 'rest_authentication_errors', array( $this, 'restrict_rest_api' ), 200 );
				} else {
					$priority = 10;
					if ( function_exists( 'tve_frontend_enqueue_scripts' ) ) {
						$priority = 8;
					}
					// FreshFramework.
					if ( class_exists( 'ffFrameworkVersionManager' ) ) {
						$priority = 1;
					}
					// Seoframwork.
					if ( function_exists( 'the_seo_framework_pre_load' ) ) {
						$priority = 1;
					}
					// jetpack subscribe.
					if ( isset( $_REQUEST['jetpack_subscriptions_widget'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended
						$priority = 11;
					}

					// show legacy versions if we need to.
					// TODO Check if coming soon mode or mm mode and import settings.
					$seedprod_show_csp4  = get_option( 'seedprod_show_csp4' );
					$seedprod_show_cspv5 = get_option( 'seedprod_show_cspv5' );
					if ( $seedprod_show_cspv5 && file_exists( SEEDPROD_PLUGIN_PATH . 'app/backwards/cspv5-functions.php' ) ) {
						require_once SEEDPROD_PLUGIN_PATH . 'app/backwards/cspv5-functions.php';
						add_action( 'template_redirect', 'seedprod_lite_cspv5_render_comingsoon_page', $priority );
					} elseif ( $seedprod_show_csp4 ) {
						require_once SEEDPROD_PLUGIN_PATH . 'app/backwards/csp4-functions.php';
						add_action( 'template_redirect', 'seedprod_lite_csp4_render_comingsoon_page', $priority );
					} else {
						add_action( 'template_redirect', array( &$this, 'render_comingsoon_page' ), $priority );
						add_filter( 'rest_authentication_errors', array( $this, 'restrict_rest_api' ), 200 );
					}
				}
				add_action( 'init', array( &$this, 'remove_ngg_print_scripts' ) );
			}
		}

		// enable /disable coming soon/maintenanace mode.
		add_action( 'init', array( &$this, 'csp_mm_api' ) );
	}

	/**
	 * Return an instance of this class.
	 */
	public static function get_instance() {

		// If the single instance hasn't been set, set it now.
		if ( null == self::$instance ) {
			self::$instance = new self();
		}

		return self::$instance;
	}

	/**
	 * Remove NGG print scripts.
	 *
	 * @return void
	 */
	public function remove_ngg_print_scripts() {
		if ( class_exists( 'C_Photocrati_Resource_Manager' ) ) {
			remove_all_actions( 'wp_print_footer_scripts', 1 );
		}
	}


	/**
	 *  coming soon mode/maintence mode api
	 *   mode 0 /disable 1/ coming soon mode 2/maintenance mode
	 *  Request: ?seedprod_token=<license key>&seedprod_mode=<0|1|2>
	 */
	public function csp_mm_api() {
		$seedprod_api_key = '';
		if ( defined( 'SEEDPROD_API_KEY' ) ) {
			$seedprod_api_key = SEEDPROD_API_KEY;
		}
		if ( empty( $seedprod_api_key ) ) {
			$seedprod_api_key = get_option( 'seedprod_api_key' );
		}
		if ( ! empty( $seedprod_api_key ) ) {
			if ( isset( $_REQUEST['seedprod_token'] ) && is_string( $_REQUEST['seedprod_token'] ) && hash_equals( (string) $seedprod_api_key, wp_unslash( $_REQUEST['seedprod_token'] ) ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended, WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Compared to the license key, never stored or printed.
				if ( isset( $_REQUEST['seedprod_mode'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended
					$mode              = absint( $_REQUEST['seedprod_mode'] ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended
					$ts                = get_option( 'seedprod_settings' );
					$seedprod_settings = json_decode( $ts, true );

					if ( ! empty( $seedprod_settings ) ) {
						if ( 0 == $mode ) {

							echo '0';
							$seedprod_settings['enable_coming_soon_mode'] = false;
							$seedprod_settings['enable_maintenance_mode'] = false;

						} elseif ( 1 == $mode ) {

							echo '1';
							$seedprod_settings['enable_coming_soon_mode'] = true;
							$seedprod_settings['enable_maintenance_mode'] = false;

						} elseif ( 2 == $mode ) {

							echo '2';
							$seedprod_settings['enable_coming_soon_mode'] = false;
							$seedprod_settings['enable_maintenance_mode'] = true;

						}

						update_option( 'seedprod_settings', wp_json_encode( $seedprod_settings ) );
						exit();
					}
				}
			}
		}
	}


	/**
	 * Close the core content routes of the REST API while the page covers the whole site.
	 *
	 * Runs after the core cookie check at priority 100, which sets the current user of the request.
	 *
	 * @param WP_Error|null|true $result Result of the earlier authentication checks.
	 * @return WP_Error|null|true
	 */
	public function restrict_rest_api( $result ) {
		global $wp, $wpdb;
		$route = isset( $wp->query_vars['rest_route'] ) ? $wp->query_vars['rest_route'] : '';
		// Core matches a route as a regular expression, so the dot of a namespace is any character.
		if ( is_wp_error( $result ) || ! is_string( $route ) || ! preg_match( '#^/(wp/v2|oembed/1.0)(/|$)#i', $route ) ) {
			return $result;
		}

		// A browser sends OPTIONS without credentials before a request from another origin.
		$is_options = isset( $_SERVER['REQUEST_METHOD'] ) && 'OPTIONS' === $_SERVER['REQUEST_METHOD'];
		if ( $is_options && ! isset( $_GET['_method'] ) && ! isset( $_SERVER['HTTP_X_HTTP_METHOD_OVERRIDE'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Reads only which names are present.
			return $result;
		}

		$seedprod_settings = json_decode( get_option( 'seedprod_settings' ) );
		$is_maintenance    = empty( $seedprod_settings->enable_coming_soon_mode );
		$page_id           = absint( get_option( $is_maintenance ? 'seedprod_maintenance_mode_page_id' : 'seedprod_coming_soon_page_id' ) );
		$settings          = json_decode( (string) $wpdb->get_var( $wpdb->prepare( "SELECT post_content_filtered FROM $wpdb->posts WHERE ID = %d", $page_id ) ) );


		/**
		 * Filters whether a visitor without access can use a core content route of the REST API
		 * while the Coming Soon or Maintenance page covers the whole site.
		 *
		 * @param bool   $allow Default false.
		 * @param string $route REST route, for example /wp/v2/posts.
		 */
		if ( apply_filters( 'seedprod_allow_rest_api', false, $route ) ) {
			return $result;
		}

		nocache_headers();

		// Core sets no current user for a request that has a login cookie and no nonce.
		$user = wp_get_current_user();
		if ( ! $user->exists() ) {
			$user = new WP_User( (int) wp_validate_auth_cookie( '', 'logged_in' ) );
		}

		// The block editor of a user who can write needs these routes.
		if ( user_can( $user, 'edit_posts' ) || user_can( $user, 'edit_pages' ) || $this->has_role_access( $settings, $user ) || $this->has_bypass_cookie( $settings ) ) {
			return $result;
		}


		return new WP_Error(
			'seedprod_rest_unavailable',
			__( 'The content of this site is not available at this time.', 'coming-soon' ),
			array( 'status' => $is_maintenance ? 503 : rest_authorization_required_code() )
		);
	}


	/**
	 * Whether the visitor has the bypass cookie of the page.
	 *
	 * @param object|null $settings Page settings.
	 * @return bool
	 */
	private function has_bypass_cookie( $settings ) {
		$bypass_cookie = isset( $_COOKIE['wp-seedprod-bypass'] ) ? sanitize_text_field( wp_unslash( $_COOKIE['wp-seedprod-bypass'] ) ) : '';
		return ! empty( $settings->bypass_phrase ) && hash_equals( md5( $settings->bypass_phrase . get_current_blog_id() ), $bypass_cookie );
	}

	/**
	 * Whether the role list of the page gives a user access. With no list, every logged-in user has access.
	 *
	 * @param object|null $settings Page settings.
	 * @param WP_User     $user     User.
	 * @return bool
	 */
	private function has_role_access( $settings, $user ) {
		if ( empty( $settings->access_by_role ) ) {
			return $user->exists();
		}
		foreach ( $settings->access_by_role as $v ) {
			$v = str_replace( ' ', '', strtolower( $v ) );
			if ( ( 'anyoneloggedin' === $v && $user->exists() ) || user_can( $user, $v ) ) {
				return true;
			}
		}
		return false;
	}

	/**
	 * Display the coming soon/ maintenance mode page
	 */
	public function render_comingsoon_page() {

		// Top Level Settings.
		$ts                = get_option( 'seedprod_settings' );
		$seedprod_settings = json_decode( $ts );
		$get_request_uri   = ! empty( $_SERVER['REQUEST_URI'] ) ? sanitize_text_field( wp_unslash( $_SERVER['REQUEST_URI'] ) ) : null;

		// Page Info.
		$page_id = 0;

		// Get Coming Soon Page Id.
		if ( ! empty( $seedprod_settings->enable_coming_soon_mode ) ) {
			$page_id = get_option( 'seedprod_coming_soon_page_id' );
		} elseif ( ! empty( $seedprod_settings->enable_maintenance_mode ) ) {
			$page_id = get_option( 'seedprod_maintenance_mode_page_id' );
		}

		if ( empty( $page_id ) ) {
			wp_die( 'Your Coming Soon or Maintenance page needs to be setup.' );
		}

		// Get Page.
		global $wpdb;
		$tablename = $wpdb->prefix . 'posts';
		$sql       = "SELECT * FROM $tablename WHERE id= %d";
		$safe_sql  = $wpdb->prepare( $sql, absint( $page_id ) ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared
		$page      = $wpdb->get_row( $safe_sql ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared

		$settings = json_decode( $page->post_content_filtered );

		// redirect mode.
		$enable_redirect_mode = false;
		if ( isset( $settings->redirect_url ) ) {
			$redirect_url = $settings->redirect_url;
		} else {
			$redirect_url = '';
		}

		if ( ! empty( $settings->redirect_mode ) ) {
			$enable_redirect_mode = true;
		}

		if ( empty( $redirect_url ) ) {
			$enable_redirect_mode = false;
		}


		// Exit if a custom login page.
		if ( ! empty( $settings->disable_default_excluded_urls ) ) {
			if ( preg_match( '/privacy|imprint|login|admin|dashboard|account/i', seedprod_lite_get_excluded_url_path() ) > 0 ) {
				return false;
			}
		}

		// Exit if wysija double opt-in.
		if ( isset( $emaillist ) && 'wysija' == $emaillist && preg_match( '/wysija/i', $get_request_uri ) > 0 ) {
			return false;
		}

		if ( isset( $emaillist ) && 'mailpoet' == $emaillist && preg_match( '/mailpoet/i', $get_request_uri ) > 0 ) {
			return false;
		}

		if ( isset( $emaillist ) && 'mymail' == $emaillist && preg_match( '/confirm/i', $get_request_uri ) > 0 ) {
			return false;
		}

		// Limit access by role. The bypass user has no role, so a valid bypass cookie skips the list.
		if ( $this->has_bypass_cookie( $settings ) ? is_user_logged_in() : $this->has_role_access( $settings, wp_get_current_user() ) ) {
			return false;
		}

		// Finally check if we should show the coming soon page.
		// do not cache this page.
		if ( ! defined( 'DONOTCACHEPAGE' ) ) {
			define( 'DONOTCACHEPAGE', true );
		}
		if ( ! defined( 'DONOTCDN' ) ) {
			define( 'DONOTCDN', true );
		}
		if ( ! defined( 'DONOTCACHEDB' ) ) {
			define( 'DONOTCACHEDB', true );
		}
		if ( ! defined( 'DONOTMINIFY' ) ) {
			define( 'DONOTMINIFY', true );
		}
		if ( ! defined( 'DONOTCACHEOBJECT' ) ) {
			define( 'DONOTCACHEOBJECT', true );
		}
		nocache_headers();

		// set headers.
		if ( ! empty( $seedprod_settings->enable_maintenance_mode ) ) {
			if ( empty( $settings ) ) {
				echo esc_html__( 'Please create your Maintenance Page in the plugin settings.', 'coming-soon' );
				exit();
			}
			header( 'HTTP/1.1 503 Service Temporarily Unavailable' );
			header( 'Status: 503 Service Temporarily Unavailable' );
			$retry_after = apply_filters( 'seedprod_retry_after', '86400' );  // Retry in a day.
			header( 'Retry-After: ' . $retry_after );
		} elseif ( ! empty( $enable_redirect_mode ) ) {
			if ( ! empty( $redirect_url ) ) {
				wp_redirect( $redirect_url );
				exit;
			} else {
				echo esc_html__( 'Please create enter your redirect url in the plugin settings.', 'coming-soon' );
				exit();
			}
		} else {
			if ( empty( $settings ) ) {
				echo esc_html__( 'Please create your Coming Soon Page in the plugin settings.', 'coming-soon' );
				exit();
			}
			header( 'HTTP/1.1 200 OK' );

		}

		if ( is_feed() ) {
			header( 'Content-Type: text/html; charset=UTF-8' );
		}

		// keep for backwards compatability.
		$upload_dir = wp_upload_dir();
		if ( is_multisite() ) {
			$path = $upload_dir['baseurl'] . '/seedprod/' . get_current_blog_id() . '/template-' . $page_id . '/index.php';
		} else {
			$path = $upload_dir['basedir'] . '/seedprod/template-' . $page_id . '/index.php';
		}

		if ( ! empty( $page->html ) && 1 == 0 ) {
			echo $page->html; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
		} elseif ( file_exists( $path ) ) {
				require_once $path;
		} else {
			require_once SEEDPROD_PLUGIN_PATH . 'resources/views/seedprod-preview.php';
		}

		exit();
	}
}

<?php

namespace KaizenCoders\URL_Shortify\Editor;

use KaizenCoders\URL_Shortify\Common\Utils;
use KaizenCoders\URL_Shortify\Helper;

/**
 * Create and insert short links without leaving the post editor.
 *
 * Adds a "Short link" button to the block editor's rich-text toolbar and to the
 * Classic Editor (TinyMCE and the Text tab). Each one opens the same picker: search
 * existing short links, or create one from a target URL, then insert it with the
 * link's own nofollow / sponsored rel attributes.
 *
 * The picker talks to two cookie-authenticated REST routes under
 * `url-shortify/v1/editor/links`. Only users who may create or manage links see
 * the button or reach the routes.
 *
 * @since 2.8.0
 */
class ShortLinkPicker {

	/**
	 * REST namespace.
	 */
	const REST_NAMESPACE = 'url-shortify/v1';

	/**
	 * REST route, relative to the namespace.
	 */
	const REST_ROUTE = '/editor/links';

	/**
	 * Most links one search returns.
	 */
	const SEARCH_LIMIT = 20;

	/**
	 * Hook everything up.
	 *
	 * @since 2.8.0
	 */
	public function init() {
		add_action( 'rest_api_init', [ $this, 'register_routes' ] );

		add_action( 'enqueue_block_editor_assets', [ $this, 'enqueue_block_editor_assets' ] );

		add_action( 'admin_enqueue_scripts', [ $this, 'enqueue_classic_editor_assets' ] );
		add_filter( 'mce_external_plugins', [ $this, 'register_tinymce_plugin' ] );
		add_filter( 'mce_buttons', [ $this, 'register_tinymce_button' ] );
	}

	/**
	 * Whether the current user may use the picker at all.
	 *
	 * @return bool
	 *
	 * @since 2.8.0
	 */
	public static function current_user_can_use() {
		if ( ! is_user_logged_in() ) {
			return false;
		}

		return US()->access->can( 'create_links' ) || US()->access->can( 'manage_links' );
	}

	/**
	 * Whether the current user may create links from the picker.
	 *
	 * @return bool
	 *
	 * @since 2.8.0
	 */
	public static function current_user_can_create() {
		return is_user_logged_in() && US()->access->can( 'create_links' );
	}

	/**
	 * Register the REST routes.
	 *
	 * @since 2.8.0
	 */
	public function register_routes() {
		register_rest_route( self::REST_NAMESPACE, self::REST_ROUTE, [
			[
				'methods'             => \WP_REST_Server::READABLE,
				'callback'            => [ $this, 'search_links' ],
				'permission_callback' => [ __CLASS__, 'current_user_can_use' ],
				'args'                => [
					'search' => [
						'type'              => 'string',
						'default'           => '',
						'sanitize_callback' => 'sanitize_text_field',
					],
				],
			],
			[
				'methods'             => \WP_REST_Server::CREATABLE,
				'callback'            => [ $this, 'create_link' ],
				'permission_callback' => [ __CLASS__, 'current_user_can_create' ],
				'args'                => [
					'url'   => [
						'type'     => 'string',
						'required' => true,
					],
					'slug'  => [
						'type'              => 'string',
						'default'           => '',
						'sanitize_callback' => 'sanitize_text_field',
					],
					'title' => [
						'type'              => 'string',
						'default'           => '',
						'sanitize_callback' => 'sanitize_text_field',
					],
				],
			],
		] );
	}

	/**
	 * Search short links by title, slug or target URL.
	 *
	 * Users who can manage links see every link. Users who can only create links
	 * see the links they created, the same rule the Links screen applies.
	 *
	 * @param  \WP_REST_Request  $request
	 *
	 * @return \WP_REST_Response
	 *
	 * @since 2.8.0
	 */
	public function search_links( $request ) {
		global $wpdb;

		$table  = $wpdb->prefix . 'kc_us_links';
		$search = trim( (string) $request->get_param( 'search' ) );

		$where = [ '1=1' ];
		$args  = [];

		if ( ! US()->access->can( 'manage_links' ) ) {
			$where[] = 'created_by_id = %d';
			$args[]  = get_current_user_id();
		}

		if ( '' !== $search ) {
			$like    = '%' . $wpdb->esc_like( $search ) . '%';
			$where[] = '(name LIKE %s OR slug LIKE %s OR url LIKE %s)';
			array_push( $args, $like, $like, $like );
		}

		$sql = "SELECT * FROM {$table} WHERE " . implode( ' AND ', $where ) . ' ORDER BY id DESC LIMIT ' . (int) self::SEARCH_LIMIT;

		if ( ! empty( $args ) ) {
			$sql = $wpdb->prepare( $sql, $args ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared
		}

		$rows = $wpdb->get_results( $sql, ARRAY_A ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared

		return rest_ensure_response( array_map( [ $this, 'prepare_link' ], (array) $rows ) );
	}

	/**
	 * Create a short link from a target URL.
	 *
	 * The link gets the site's default link options (redirect type, nofollow,
	 * sponsored, tracking), exactly as a link created from the Links screen.
	 *
	 * @param  \WP_REST_Request  $request
	 *
	 * @return \WP_REST_Response|\WP_Error
	 *
	 * @since 2.8.0
	 */
	public function create_link( $request ) {
		$url = esc_url_raw( trim( (string) $request->get_param( 'url' ) ) );

		if ( empty( $url ) || Utils::has_unsafe_scheme( $url ) || ! Utils::validate_url( $url, true ) ) {
			return new \WP_Error( 'kc_us_invalid_url', __( 'Please enter a valid target URL.', 'url-shortify' ), [ 'status' => 400 ] );
		}

		$slug             = trim( (string) $request->get_param( 'slug' ), "/ \t\n\r\0\x0B" );
		$user_chosen_slug = '' !== $slug;

		if ( $user_chosen_slug && ! preg_match( '#^[A-Za-z0-9_\-/.]+$#', $slug ) ) {
			return new \WP_Error( 'kc_us_invalid_slug', __( 'The short URL may only contain letters, numbers, dashes, underscores, dots and slashes.', 'url-shortify' ), [ 'status' => 400 ] );
		}

		if ( ! $user_chosen_slug ) {
			$slug = Utils::get_valid_slug();
		}

		$slug = Helper::get_slug_with_prefix( $slug );

		if ( $user_chosen_slug && Utils::is_slug_exists( $slug ) ) {
			return new \WP_Error( 'kc_us_slug_exists', __( 'That short URL already exists. Please choose another one.', 'url-shortify' ), [ 'status' => 409 ] );
		}

		$title = trim( (string) $request->get_param( 'title' ) );

		if ( '' === $title ) {
			$title = Utils::get_title_from_url( $url );
		}

		$link_id = US()->db->links->create_link( [
			'url'  => $url,
			'name' => $title,
		], $slug, $user_chosen_slug );

		if ( empty( $link_id ) ) {
			return new \WP_Error( 'kc_us_create_failed', __( 'The short link could not be created.', 'url-shortify' ), [ 'status' => 500 ] );
		}

		$link = US()->db->links->get_by_id( $link_id );

		return rest_ensure_response( $this->prepare_link( $link ) );
	}

	/**
	 * Shape a link row for the picker.
	 *
	 * @param  array  $link
	 *
	 * @return array
	 *
	 * @since 2.8.0
	 */
	public function prepare_link( $link = [] ) {
		$nofollow  = (int) Helper::get_data( $link, 'nofollow', 0 );
		$sponsored = (int) Helper::get_data( $link, 'sponsored', 0 );

		$rel = [];
		if ( $nofollow ) {
			$rel[] = 'nofollow';
		}
		if ( $sponsored ) {
			$rel[] = 'sponsored';
		}

		return [
			'id'        => (int) Helper::get_data( $link, 'id', 0 ),
			'title'     => wp_specialchars_decode( stripslashes( (string) Helper::get_data( $link, 'name', '' ) ), ENT_QUOTES ),
			'slug'      => (string) Helper::get_data( $link, 'slug', '' ),
			'url'       => (string) Helper::get_data( $link, 'url', '' ),
			'short_url' => Helper::get_short_link( Helper::get_data( $link, 'slug', '' ), $link ),
			'status'    => (int) Helper::get_data( $link, 'status', 1 ),
			'rel'       => implode( ' ', $rel ),
		];
	}

	/**
	 * Settings shared by both editors' scripts.
	 *
	 * @return array
	 *
	 * @since 2.8.0
	 */
	protected function get_script_data() {
		return [
			'path'      => '/' . self::REST_NAMESPACE . self::REST_ROUTE,
			'canCreate' => self::current_user_can_create(),
			'prefix'    => trim( (string) Helper::get_link_prefix(), '/' ),
			'blogUrl'   => trailingslashit( Helper::get_blog_url() ),
		];
	}

	/**
	 * Load the block editor toolbar button.
	 *
	 * @since 2.8.0
	 */
	public function enqueue_block_editor_assets() {
		if ( ! self::current_user_can_use() ) {
			return;
		}

		wp_enqueue_script(
			'url-shortify-block-editor',
			KC_US_PLUGIN_URL . 'lite/dist/scripts/url-shortify-block-editor.js',
			[ 'wp-rich-text', 'wp-block-editor', 'wp-components', 'wp-element', 'wp-i18n', 'wp-api-fetch', 'wp-url' ],
			KC_US_PLUGIN_VERSION,
			true
		);

		wp_localize_script( 'url-shortify-block-editor', 'kcUsShortLinkPicker', $this->get_script_data() );

		wp_set_script_translations( 'url-shortify-block-editor', 'url-shortify' );
	}

	/**
	 * Load the picker used by the Classic Editor's TinyMCE and Text-tab buttons.
	 *
	 * Loaded on the post screens only. The TinyMCE button itself is registered
	 * through mce_external_plugins, so it appears wherever TinyMCE does.
	 *
	 * @param  string  $hook_suffix
	 *
	 * @since 2.8.0
	 */
	public function enqueue_classic_editor_assets( $hook_suffix = '' ) {
		if ( ! in_array( $hook_suffix, [ 'post.php', 'post-new.php' ], true ) || ! self::current_user_can_use() ) {
			return;
		}

		$screen = function_exists( 'get_current_screen' ) ? get_current_screen() : null;

		// The block editor has its own button.
		if ( $screen && method_exists( $screen, 'is_block_editor' ) && $screen->is_block_editor() ) {
			return;
		}

		wp_enqueue_style(
			'url-shortify-link-picker',
			KC_US_PLUGIN_URL . 'lite/dist/styles/url-shortify-link-picker.css',
			[],
			KC_US_PLUGIN_VERSION
		);

		wp_enqueue_script(
			'url-shortify-link-picker',
			KC_US_PLUGIN_URL . 'lite/dist/scripts/url-shortify-link-picker.js',
			[ 'wp-api-fetch', 'wp-i18n', 'quicktags' ],
			KC_US_PLUGIN_VERSION,
			true
		);

		wp_localize_script( 'url-shortify-link-picker', 'kcUsShortLinkPicker', $this->get_script_data() );

		wp_set_script_translations( 'url-shortify-link-picker', 'url-shortify' );
	}

	/**
	 * Register the TinyMCE plugin.
	 *
	 * @param  array  $plugins
	 *
	 * @return array
	 *
	 * @since 2.8.0
	 */
	public function register_tinymce_plugin( $plugins = [] ) {
		if ( self::current_user_can_use() && wp_script_is( 'url-shortify-link-picker', 'enqueued' ) ) {
			$plugins['kc_us_short_link'] = KC_US_PLUGIN_URL . 'lite/dist/scripts/url-shortify-tinymce.js?ver=' . KC_US_PLUGIN_VERSION;
		}

		return $plugins;
	}

	/**
	 * Add the TinyMCE button next to the core link buttons.
	 *
	 * @param  array  $buttons
	 *
	 * @return array
	 *
	 * @since 2.8.0
	 */
	public function register_tinymce_button( $buttons = [] ) {
		if ( ! self::current_user_can_use() || ! wp_script_is( 'url-shortify-link-picker', 'enqueued' ) ) {
			return $buttons;
		}

		$position = array_search( 'unlink', $buttons, true );

		if ( false === $position ) {
			$buttons[] = 'kc_us_short_link';
		} else {
			array_splice( $buttons, $position + 1, 0, 'kc_us_short_link' );
		}

		return $buttons;
	}
}

<?php

namespace KaizenCoders\URL_Shortify\Admin\DB;

use KaizenCoders\URL_Shortify\Common\Utils;
use KaizenCoders\URL_Shortify\Helper;

class Links extends Base_DB {
	/**
	 * Table Name
	 *
	 * @since 1.0.0
	 * @var string
	 *
	 */
	public $table_name;

	/**
	 * Table Version
	 *
	 * @since 1.0.0
	 * @var string
	 *
	 */
	public $version;

	/**
	 * Primary key
	 *
	 * @since 1.0.0
	 * @var string
	 *
	 */
	public $primary_key;

	/**
	 * Initialize
	 *
	 * constructor.
	 *
	 * @since 1.0.0
	 */
	public function __construct() {
		global $wpdb;

		parent::__construct();

		$this->table_name = $wpdb->prefix . 'kc_us_links';

		$this->version = '1.0';

		$this->primary_key = 'id';
	}

	/**
	 * Get columns and formats
	 *
	 * @since 1.0.0
	 */
	public function get_columns() {
		return [
			'id'                => '%d',
			'name'              => '%s',
			'slug'              => '%s',
			'url'               => '%s',
			'description'       => '%s',
			'nofollow'          => '%d',
			'track_me'          => '%d',
			'sponsored'         => '%d',
			'params_forwarding' => '%d',
			'params_structure'  => '%s',
			'redirect_type'     => '%s',
			'status'            => '%d',
			'type'              => '%s',
			'type_id'           => '%d',
			'password'          => '%s',
			'expires_at'        => '%s',
			'total_clicks'      => '%d',
			'unique_clicks'     => '%d',
			'cpt_id'            => '%d',
			'cpt_type'          => '%s',
			'rules'             => '%s',
			'created_at'        => '%s',
			'created_by_id'     => '%d',
			'updated_at'        => '%s',
			'updated_by_id'     => '%d',
		];
	}

	/**
	 * Get default column values
	 *
	 * @since 1.0.0
	 */
	public function get_column_defaults() {
		return [
			'name'              => '',
			'slug'              => '',
			'description'       => '',
			'url'               => null,
			'nofollow'          => 0,
			'track_me'          => 1,
			'sponsored'         => 0,
			'params_forwarding' => 0,
			'params_structure'  => null,
			'redirect_type'     => 307,
			'status'            => 1,
			'type'              => 'direct',
			'type_id'           => null,
			'password'          => null,
			'expires_at'        => null,
			'total_clicks'      => null,
			'unique_clicks'     => null,
			'cpt_id'            => null,
			'cpt_type'          => null,
			'rules'             => null,
			'created_at'        => Helper::get_current_date_time(),
			'created_by_id'     => null,
			'updated_at'        => null,
			'updated_by_id'     => null,
		];
	}

	/**
	 * Get link data based on link_id
	 *
	 * @since 1.1.3
	 *
	 * @param  string  $output
	 *
	 * @param  null  $link_id
	 *
	 * @return array|object|void|null
	 *
	 */
	public function get( $link_id = null, $output = ARRAY_A ) {
		if ( empty( $link_id ) ) {
			return [];
		}

		$link_data = parent::get( $link_id, $output );

		$groups = US()->db->links_groups->get_group_ids_by_link_ids( $link_id );

		$group_ids = Helper::get_data( $groups, $link_id, [] );

		$link_data['group_ids'] = $group_ids;

		return $link_data;
	}

	/**
	 * Is a slug already taken?
	 *
	 * Asks the database directly instead of pulling every slug into memory, so
	 * the answer reflects rows written by other requests a moment ago.
	 *
	 * @param  string  $slug
	 * @param  int     $exclude_id  Ignore this link id, when re-checking a row we just wrote.
	 *
	 * @return bool
	 *
	 * @since 2.5.1
	 */
	public function slug_exists( $slug, $exclude_id = 0 ) {
		return $this->get_conflicting_slug_id( $slug, $exclude_id ) > 0;
	}

	/**
	 * Map link ids to "Name (/slug)" for pickers.
	 *
	 * Separate from get_id_label_map(): a chart legend wants the shortest label
	 * that is still unambiguous, but someone choosing a link from a list is
	 * often looking for the slug itself, so it is always shown here.
	 *
	 * @param array $ids
	 *
	 * @return array<int, string>
	 *
	 * @since 2.6.0
	 */
	public function get_id_picker_label_map( $ids = [] ) {
		global $wpdb;

		if ( empty( $ids ) ) {
			return [];
		}

		$ids_str = $this->prepare_for_in_query( $ids );

		if ( '' === $ids_str ) {
			return [];
		}

		// phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- ids are absint'd by prepare_for_in_query().
		$rows = $wpdb->get_results( "SELECT id, name, slug FROM {$this->table_name} WHERE id IN ({$ids_str})", ARRAY_A );

		if ( ! Helper::is_forechable( $rows ) ) {
			return [];
		}

		$map = [];

		foreach ( $rows as $row ) {
			$slug = trim( (string) Helper::get_data( $row, 'slug', '' ) );
			$name = trim( (string) Helper::get_data( $row, 'name', '' ) );
			$name = ( '' !== $name ) ? stripslashes( $name ) : $slug;

			$map[ (int) $row['id'] ] = ( '' !== $slug )
				? sprintf( '%s  (/%s)', $name, $slug )
				: $name;
		}

		return $map;
	}

	/**
	 * Ids of the most recently created links.
	 *
	 * Used to populate report pickers. Deliberately not driven by click counts:
	 * a link created this morning has none yet, and that is exactly the link
	 * someone wants to put on a chart.
	 *
	 * @param int $limit
	 *
	 * @return array<int, int>
	 *
	 * @since 2.6.0
	 */
	public function get_recent_ids( $limit = 500 ) {
		global $wpdb;

		$limit = absint( $limit );

		if ( empty( $limit ) ) {
			return [];
		}

		$ids = $wpdb->get_col(
			$wpdb->prepare( "SELECT id FROM {$this->table_name} ORDER BY id DESC LIMIT %d", $limit )
		);

		return array_map( 'absint', (array) $ids );
	}

	/**
	 * Map link ids to a readable label for charts and pickers.
	 *
	 * Falls back to the slug when a link has no name, so a series is never
	 * labelled with an empty string. Where two of the requested links share a
	 * name, both get their slug appended - an unqualified duplicate label in a
	 * chart legend is indistinguishable from its twin.
	 *
	 * Deliberately not named get_id_name_map(): that is inherited from Base_DB
	 * with a WHERE-clause signature and existing callers rely on it.
	 *
	 * @param array $ids Link ids. Required - this is never used unbounded.
	 *
	 * @return array<int, string>
	 *
	 * @since 2.6.0
	 */
	public function get_id_label_map( $ids = [] ) {
		global $wpdb;

		if ( empty( $ids ) ) {
			return [];
		}

		$ids_str = $this->prepare_for_in_query( $ids );

		if ( '' === $ids_str ) {
			return [];
		}

		// phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- ids are absint'd by prepare_for_in_query().
		$rows = $wpdb->get_results( "SELECT id, name, slug FROM {$this->table_name} WHERE id IN ({$ids_str})", ARRAY_A );

		if ( ! Helper::is_forechable( $rows ) ) {
			return [];
		}

		$map    = [];
		$slugs  = [];
		$counts = [];

		foreach ( $rows as $row ) {
			$id   = (int) $row['id'];
			$slug = (string) Helper::get_data( $row, 'slug', '' );
			$name = trim( (string) Helper::get_data( $row, 'name', '' ) );
			$name = ( '' !== $name ) ? stripslashes( $name ) : $slug;

			$map[ $id ]   = $name;
			$slugs[ $id ] = $slug;

			$counts[ $name ] = isset( $counts[ $name ] ) ? $counts[ $name ] + 1 : 1;
		}

		foreach ( $map as $id => $name ) {
			if ( $counts[ $name ] > 1 && '' !== $slugs[ $id ] ) {
				$map[ $id ] = sprintf( '%s (%s)', $name, $slugs[ $id ] );
			}
		}

		return $map;
	}

	/**
	 * Id of another link holding this slug, or 0.
	 *
	 * With $only_older set, only rows created before $link_id count. That makes
	 * collision resolution deterministic when two requests race: the row that
	 * got there first keeps the slug and the later one moves, so both sides
	 * agree on the outcome and neither loops.
	 *
	 * @param  string  $slug
	 * @param  int     $exclude_id
	 * @param  bool    $only_older
	 *
	 * @return int
	 *
	 * @since 2.5.1
	 */
	public function get_conflicting_slug_id( $slug, $exclude_id = 0, $only_older = false ) {
		global $wpdb;

		$slug = (string) $slug;

		if ( '' === $slug ) {
			return 0;
		}

		$case_sensitive = false;

		if ( US()->is_pro() ) {
			$settings       = US()->get_settings();
			$case_sensitive = (bool) Helper::get_data( $settings, 'general_settings_case_sensitive_slug', 0 );
		}

		// BINARY only when the site wants `Abc` and `abc` to be different links.
		$column = $case_sensitive ? 'BINARY slug' : 'slug';

		$exclude_id = absint( $exclude_id );

		if ( $exclude_id > 0 ) {
			$comparison = $only_older ? '<' : '<>';

			$sql = $wpdb->prepare(
				"SELECT id FROM {$this->table_name} WHERE {$column} = %s AND id {$comparison} %d ORDER BY id ASC LIMIT 1",
				$slug,
				$exclude_id
			);
		} else {
			$sql = $wpdb->prepare(
				"SELECT id FROM {$this->table_name} WHERE {$column} = %s ORDER BY id ASC LIMIT 1",
				$slug
			);
		}

		return (int) $wpdb->get_var( $sql );
	}

	/**
	 * Get link by slug
	 *
	 * @since 1.0.0
	 *
	 * @param  null  $slug
	 *
	 * @return array|object|void|null
	 *
	 */
	public function get_by_slug( $slug = null ) {
		if ( empty( $slug ) ) {
			return [];
		}

		$case_sensitive = false;
		if ( US()->is_pro() ) {
			$settings       = US()->get_settings();
			$case_sensitive = Helper::get_data( $settings, 'general_settings_case_sensitive_slug', 0 );
		}

		return $this->get_by( 'slug', $slug, ARRAY_A, $case_sensitive );
	}

	/**
	 * Get link by id
	 *
	 * @since 1.0.0
	 *
	 * @param  int  $id
	 *
	 * @return array|object|void|null
	 *
	 */
	public function get_by_id( $id = 0 ) {
		if ( empty( $id ) ) {
			return [];
		}

		return $this->get_by( 'id', $id );
	}

	/**
	 * Get links by IDs
	 *
	 * @since 1.1.7
	 *
	 * @param  array  $ids
	 *
	 * @return array|object|void|null
	 *
	 */
	public function get_by_ids( $ids = [] ) {
		if ( empty( $ids ) ) {
			return [];
		}

		if ( is_scalar( $ids ) ) {
			$ids = [ $ids ];
		}

		if ( ! is_array( $ids ) ) {
			return [];
		}

		$ids_str = $this->prepare_for_in_query( $ids );
		$where   = "id IN ($ids_str)";

		return $this->get_by_conditions( $where );
	}

	/**
	 * Get link by cpt_id
	 *
	 * @since 1.1.0
	 *
	 * @param  int  $cpt_id
	 *
	 * @return array|object|void|null
	 *
	 */
	public function get_by_cpt_id( $cpt_id = 0 ) {
		if ( empty( $cpt_id ) ) {
			return [];
		}

		return $this->get_by( 'cpt_id', $cpt_id );
	}

	/**
	 * Get my link ids.
	 *
	 * @since 1.6.1
	 *
	 * @param  int  $created_by_id
	 *
	 * @return array|object|void|null
	 *
	 */
	public function get_my_link_ids( $created_by_id = 0 ) {
		if ( empty( $created_by_id ) ) {
			return [];
		}

		return $this->get_column_by( 'id', 'created_by_id', $created_by_id );
	}

	/**
	 * Delete Links
	 *
	 * @since 1.0.0
	 *
	 * @param $ids array
	 *
	 */
	public function delete( $ids = [] ) {
		if ( ! is_array( $ids ) ) {
			$ids = [ $ids ];
		}

		if ( is_array( $ids ) && count( $ids ) > 0 ) {

			foreach ( $ids as $id ) {
				parent::delete( absint( $id ) );

				/**
				 * Take necessary cleanup steps using this hook
				 *
				 * @since 1.0.0
				 */
				do_action( 'kc_us_link_deleted', $id );
			}
		}

		// Clean up on link deletion
		do_action( 'kc_us_links_deleted' );
	}

	/**
	 * Reset links statistics
	 *
	 * @since 1.4.10
	 *
	 * @param  array  $ids
	 *
	 */
	public function reset_stats( $ids = [] ) {
		if ( ! is_array( $ids ) ) {
			$ids = [ $ids ];
		}

		if ( is_array( $ids ) && count( $ids ) > 0 ) {

			foreach ( $ids as $id ) {
				US()->db->clicks->delete_by_link_id( $id );

				US()->db->links->update( $id, [ 'total_clicks' => 0, 'unique_clicks' => 0 ] );

				/**
				 * Take necessary cleanup steps using this hook
				 *
				 * @since 1.4.10
				 */
				do_action( 'kc_us_link_stats_reset', $id );
			}
		}
	}

	/**
	 * Prepare formdata
	 *
	 * @since 1.1.0
	 *
	 * @param  null  $id
	 *
	 * @param  array  $data
	 *
	 * @return array
	 *
	 */
	public function prepare_form_data( $data = [], $id = null ) {
		$default_redirection_type = $default_nofollow = $default_sponsored = $default_parameter_forwarding = $default_track_me = 0;

		$slug = Helper::sanitize_slug( Helper::get_data( $data, 'slug', '', true ) );
		if ( empty( $id ) ) {

			$default_settings = US()->get_settings();

			$default_redirection_type     = Helper::get_data( $default_settings,
				'links_default_link_options_redirection_type', 307 );
			$default_nofollow             = Helper::get_data( $default_settings,
				'links_default_link_options_enable_nofollow', 1 );
			$default_sponsored            = Helper::get_data( $default_settings,
				'links_default_link_options_enable_sponsored', 0 );
			$default_parameter_forwarding = Helper::get_data( $default_settings,
				'links_default_link_options_enable_paramter_forwarding', 0 );
			$default_track_me             = Helper::get_data( $default_settings,
				'links_default_link_options_enable_tracking', 1 );

			$slug = Helper::get_slug_with_prefix( $slug );
		}

		$geo_data = Helper::get_data( $data, 'rules|dynamic_redirect|geo', '' );

		$mapped_geo_rules = [];
		if ( ! empty( $geo_data ) ) {
			$total = count( $geo_data['countries'] );
			for ( $i = 0; $i < $total; $i ++ ) {
				$mapped_geo_rules[ $geo_data['countries'][ $i ] ] = $geo_data['urls'][ $i ];
			}
		}

		$data['rules']['mapped_geo_rules'] = $mapped_geo_rules;

		$is_link_rotation = Helper::get_data( $data, 'rules|dynamic_redirect_type', '' );
		if ( 'link-rotation' == $is_link_rotation ) {
			$split_test         = Helper::get_data( $data, 'rules|dynamic_redirect|link_rotation|split_test', 0 );
			$default_target_url = Helper::get_data( $data, 'url', '' );
			$urls               = Helper::get_data( $data, 'rules|dynamic_redirect|link_rotation|urls', [] );
			$urls               = array_merge( [ $default_target_url ], $urls );

			$data['rules']['dynamic_redirect']['link_rotation']['urls'] = $urls;
		}

		// Store pixel ids in rules.
		$pixel_ids = Helper::get_data( $data, 'tracking_pixel_ids', [] );
		if ( ! empty( $pixel_ids ) ) {
			$data['rules']['tracking_pixel_ids'] = $pixel_ids;
		}

		/*
		 * Click limit (PRO, @since 2.8.0): a whole number of clicks or unique
		 * clicks after which the link counts as expired. Zero or empty means none.
		 */
		if ( isset( $data['rules']['expiration'] ) && is_array( $data['rules']['expiration'] ) ) {
			$click_limit = absint( Helper::get_data( $data, 'rules|expiration|click_limit', 0 ) );

			if ( $click_limit > 0 ) {
				$data['rules']['expiration']['click_limit']      = $click_limit;
				$data['rules']['expiration']['click_limit_type'] = 'unique' === Helper::get_data( $data, 'rules|expiration|click_limit_type', 'total' ) ? 'unique' : 'total';
			} else {
				unset( $data['rules']['expiration']['click_limit'], $data['rules']['expiration']['click_limit_type'] );
			}
		}

		$expires_at = Helper::get_data( $data, 'expires_at', null );
		if ( empty( $expires_at ) ) {
			$expires_at = null;
		}

		$password = Helper::get_data( $data, 'password', null );
		if ( empty( $password ) ) {
			$password = null;
		}

		$status = Helper::get_data( $data, 'status', null );
		if ( null === $status && ! empty( $id ) ) {
			$existing_link = $this->get_by_id( $id );
			$status        = Helper::get_data( $existing_link, 'status', 1 );
		}
		if ( null === $status ) {
			$status = 1;
		}

		/*
		 * Every save path ends here (admin form, AJAX, REST, import), so refuse
		 * targets a browser would execute rather than navigate to. Deep links
		 * with custom schemes stay allowed.
		 */
		$target_url = Helper::get_data( $data, 'url', '' );
		if ( Utils::has_unsafe_scheme( $target_url ) ) {
			$target_url = '';
		}

		$form_data = [
			'name'              => Helper::get_data( $data, 'name', '', true ),
			'url'               => $target_url,
			'slug'              => trim( $slug, '/' ),
			'redirect_type'     => Helper::get_data( $data, 'redirect_type', $default_redirection_type, true ),
			'description'       => sanitize_textarea_field( Helper::get_data( $data, 'description', '' ) ),
			'nofollow'          => Helper::get_data( $data, 'nofollow', $default_nofollow ),
			'params_forwarding' => Helper::get_data( $data, 'params_forwarding', $default_parameter_forwarding ),
			'sponsored'         => Helper::get_data( $data, 'sponsored', $default_sponsored ),
			'track_me'          => Helper::get_data( $data, 'track_me', $default_track_me ),
			'status'            => $status,
			'cpt_id'            => Helper::get_data( $data, 'cpt_id', null ),
			'cpt_type'          => Helper::get_data( $data, 'cpt_type', null ),
			'expires_at'        => $expires_at,
			'total_clicks'      => Helper::get_data( $data, 'total_clicks', null ),
			'unique_clicks'     => Helper::get_data( $data, 'unique_clicks', null ),
			'password'          => $password,
			'rules'             => maybe_serialize( Helper::get_data( $data, 'rules', [] ) ),
		];

		/*
		 * The click counters belong to the redirect, not the form. Editing a link
		 * must not write NULL over them, or every save would silently reset its
		 * click count (and restart any click limit). Callers that really mean
		 * to set them, such as imports, pass them explicitly.
		 */
		if ( ! empty( $id ) ) {
			foreach ( [ 'total_clicks', 'unique_clicks' ] as $counter ) {
				if ( ! isset( $data[ $counter ] ) ) {
					unset( $form_data[ $counter ] );
				}
			}
		}

		$current_user_id   = get_current_user_id();
		$current_date_time = Helper::get_current_date_time();
		// For Updaate, we want to update updated_at & updated_by_id field
		if ( ! empty( $id ) ) {
			$form_data['updated_at']    = $current_date_time;
			$form_data['updated_by_id'] = $current_user_id;
		} else {
			// For Insert, we don't need to add updated_at & updated_by_id field
			// We just need to add created_at & created_by_id field.
			$form_data['created_at']    = $current_date_time;
			$form_data['created_by_id'] = $current_user_id;
		}

		return $form_data;
	}

	/**
	 * Default Form Data
	 *
	 * @since 1.1.3
	 * @return array
	 *
	 */
	public function default_form_data() {
		$default_settings = US()->get_settings();

		$default_redirection_type    = Helper::get_data( $default_settings,
			'links_default_link_options_redirection_type', 307 );
		$default_nofollow            = Helper::get_data( $default_settings,
			'links_default_link_options_enable_nofollow', 1 );
		$default_sponsored           = Helper::get_data( $default_settings,
			'links_default_link_options_enable_sponsored', 0 );
		$default_paramter_forwarding = Helper::get_data( $default_settings,
			'links_default_link_options_enable_paramter_forwarding', 0 );
		$default_track_me            = Helper::get_data( $default_settings,
			'links_default_link_options_enable_tracking', 1 );

		$rules = [];
		if ( US()->is_pro() ) {
			$default_domain = Helper::get_data( $default_settings, 'links_default_link_options_default_custom_domain',
				'home' );

			$rules = [
				'domain'                => $default_domain,
				'utm_params'            => [],
				'dynamic_redirect_type' => 'off',
				'dynamic_redirect'      => [],
			];
		}

		return [
			'slug'              => Utils::get_valid_slug(),
			'redirection_type'  => $default_redirection_type,
			'nofollow'          => $default_nofollow,
			'params_forwarding' => $default_paramter_forwarding,
			'sponsored'         => $default_sponsored,
			'track_me'          => $default_track_me,
			'rules'             => $rules,
		];
	}

	/**
	 * Delete clicks by cpt id
	 *
	 * @since 1.1.0
	 *
	 * @param  null  $cpt_id
	 *
	 * @return bool
	 *
	 */
	public function delete_by_cpt_id( $cpt_id = null ) {
		if ( empty( $cpt_id ) ) {
			return false;
		}

		return $this->delete_by( 'cpt_id', $cpt_id );
	}

	/**
	 * Create link from post
	 *
	 * @since 1.1.3
	 *
	 * @param  string  $slug
	 *
	 * @param        $post
	 *
	 * @return bool|int
	 *
	 */
	public function create_link_from_post( $post, $slug = '' ) {
		$post = get_post( $post );

		if ( $post instanceof \WP_Post ) {

			$link_data = [
				'cpt_id'      => $post->ID,
				'cpt_type'    => $post->post_type,
				'url'         => get_permalink( $post->ID ),
				'name'        => addslashes( $post->post_title ),
				'description' => addslashes( $post->post_excerpt ),
			];

			return $this->create_link( $link_data, $slug );
		}

		return false;
	}

	/**
	 * Create Link
	 *
	 * @since 1.2.5
	 *
	 * @param  string  $slug
	 *
	 * @param  array  $link_data
	 *
	 * @return bool|int
	 *
	 */
	public function create_link( $link_data = [], $slug = '', $user_chosen_slug = null ) {
		/*
		 * Whether a human picked this slug. Several callers generate the slug
		 * themselves and pass it in, which looks identical to a user-chosen one
		 * from here — they pass false so their generated slug still gets the
		 * collision check below. A slug a person actually typed is never moved
		 * silently; those paths report "Short URL already exists" instead.
		 */
		if ( null === $user_chosen_slug ) {
			$user_chosen_slug = ! empty( $slug );
		}

		if ( empty( $slug ) ) {
			$slug = Utils::get_valid_slug();
		}

		$link_data['slug'] = $slug;

		$link_data = wp_parse_args( $link_data, $this->default_form_data() );

		$link_data = $this->prepare_form_data( $link_data );

		$link_id = $this->save( $link_data );

		if ( ! $user_chosen_slug ) {
			$this->resolve_slug_collision( $link_id, $link_data['slug'] );
		}

		return $link_id;
	}

	/**
	 * Move a generated slug out of the way if another link already had it.
	 *
	 * Checking for a free slug and then inserting are two separate statements, so
	 * two requests arriving together can both pass the check and both write the
	 * same slug — there is no unique constraint on the column to stop them. That
	 * is rare enough to go unnoticed for months and then bite once, and when it
	 * does the newer link is dead: lookups use LIMIT 1 and return the older row,
	 * so the new short URL silently serves the old destination.
	 *
	 * Only the newer row moves, so two racing requests reach the same conclusion
	 * and the already-published older link keeps working.
	 *
	 * @param  int     $link_id
	 * @param  string  $slug
	 *
	 * @return string The slug the link ended up with.
	 *
	 * @since 2.5.1
	 */
	protected function resolve_slug_collision( $link_id, $slug ) {
		$link_id = absint( $link_id );

		if ( empty( $link_id ) ) {
			return $slug;
		}

		$prefix = trim( (string) Helper::get_link_prefix(), '/' );

		// Keep the prefix the original slug was built with.
		$has_prefix = ( '' !== $prefix && 0 === strpos( $slug, $prefix . '/' ) );

		for ( $attempt = 0; $attempt < 5; $attempt ++ ) {
			if ( ! $this->get_conflicting_slug_id( $slug, $link_id, true ) ) {
				return $slug;
			}

			$slug = Utils::get_valid_slug();

			if ( $has_prefix ) {
				$slug = Helper::get_slug_with_prefix( $slug );
			}

			$this->update( $link_id, [ 'slug' => $slug ] );
		}

		return $slug;
	}

	/**
	 * Insert/ Update link
	 *
	 * @since 1.2.13
	 *
	 * @param  null  $id
	 *
	 * @param  array  $data
	 *
	 * @return bool|int|void
	 *
	 */
	public function save( $data = [], $id = null ) {
		$saved = parent::save( $data, $id );

		if ( ! $saved ) {
			return false;
		}

		if ( empty( $id ) ) {
			do_action( 'kc_us_link_created', $saved );
		} else {
			do_action( 'kc_us_link_updated', $id );
		}

		do_action( 'kc_us_link_saved' );

		return $saved;
	}

	/**
	 * Bulk add expiry date.
	 *
	 * @since 1.8.7
	 *
	 * @param $ids
	 * @param $expiry_date
	 *
	 * @return bool
	 */
	public function bulk_add_expiry( $ids, $expiry_date ) {
		if ( empty( $expiry_date ) ) {
			return false;
		}

		if ( empty( $ids ) ) {
			return false;
		}

		$ids_str = $this->prepare_for_in_query( $ids );
		$where   = "id IN ($ids_str)";

		return $this->update_by_condition( 'expires_at', $expiry_date, $where );
	}

	/**
	 * Get links.
	 *
	 * @since 1.9.1
	 * @return array
	 *
	 */
	public function get_links_for_dropdown() {
		$links = $this->get_columns_by_condition( [ 'id', 'slug', 'name' ] );

		$options = [];
		if ( ! empty( $links ) ) {
			foreach ( $links as $link ) {
				$options[ $link['id'] ] = "{$link['name']} ({$link['slug']})";
			}
		}

		return $options;
	}

	/**
	 * Bulk update parameter value.
	 *
	 * @param $ids
	 * @param $parameter
	 * @param $value
	 *
	 * @return bool
	 */
	public function bulk_update_parameters( $ids, $parameter, $value ) {
		if ( empty( $ids ) || empty( $parameter ) ) {
			return false;
		}

		$ids_str = $this->prepare_for_in_query( $ids );
		$where   = "id IN ($ids_str)";

		return $this->update_by_condition( $parameter, $value, $where );
	}

	/**
	 * Bulk update link status.
	 *
	 * @param array $ids
	 * @param int   $status
	 *
	 * @return bool
	 */
	public function bulk_update_status( $ids, $status ) {
		if ( empty( $ids ) ) {
			return false;
		}

		$status  = absint( $status );
		$ids     = array_map( 'absint', (array) $ids );
		$ids_str = $this->prepare_for_in_query( $ids );
		$where   = "id IN ($ids_str)";
		$updated = $this->update_by_condition( 'status', $status, $where );

		if ( $updated ) {
			foreach ( $ids as $id ) {
				do_action( 'kc_us_link_updated', $id );
			}
		}

		return $updated;
	}

	public function get_new_links_count_by_time_range($start_date, $end_date) {
		global $wpdb;

		$where = $wpdb->prepare( 'created_at >= %s AND created_at <= %s', date( 'Y-m-d H:i:s', $start_date ), date( 'Y-m-d H:i:s', $end_date ) );

		return $this->count( $where );
	}

	/**
	 * Get recently created links within a time range, ordered newest first.
	 *
	 * @param int $start_date Start timestamp.
	 * @param int $end_date   End timestamp.
	 * @param int $limit      Maximum number of rows to return.
	 *
	 * @return array
	 */
	public function get_recent_links_by_time_range( $start_date, $end_date, $limit = 5 ) {
		global $wpdb;

		return $wpdb->get_results(
			$wpdb->prepare(
				"SELECT id, name, slug, url, created_at
				 FROM {$this->table_name}
				 WHERE created_at >= %s AND created_at <= %s
				 ORDER BY created_at DESC
				 LIMIT %d",
				date( 'Y-m-d H:i:s', $start_date ),
				date( 'Y-m-d H:i:s', $end_date ),
				$limit
			)
		);
	}

}

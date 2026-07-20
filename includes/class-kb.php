<?php
/**
 * Knowledge base: custom post type, taxonomy, meta, and retrieval.
 *
 * @package TTHM_Agent
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Registers the tthm_kb CPT and provides the queries the prompt builder uses.
 */
class TTHM_Agent_KB {

	const POST_TYPE = 'tthm_kb';
	const TAXONOMY  = 'tthm_kb_category';

	const META_ORDER    = '_tthm_kb_order';
	const META_SCOPE    = '_tthm_kb_scope';
	const META_APPROVED = '_tthm_kb_approved';

	/**
	 * Canonical category slugs, in the order they should appear in a prompt.
	 *
	 * @return array<string,string> slug => human label.
	 */
	public static function categories() {
		return array(
			'boundary'      => 'Boundary (what the agent must never claim)',
			'company'       => 'Company',
			'service'       => 'Service',
			'vertical'      => 'Vertical',
			'faq'           => 'FAQ',
			'objection'     => 'Objection handling (internal only)',
			'qualification' => 'Qualification (internal only)',
		);
	}

	/**
	 * Allowed scope values.
	 *
	 * @return string[]
	 */
	public static function scopes() {
		return array( 'both', 'public', 'internal' );
	}

	/**
	 * Register the CPT, taxonomy, and meta.
	 *
	 * Default terms are ensured at activation and on admin_init (self-heal),
	 * not on every front-end request, to avoid needless queries.
	 */
	public function register() {
		$this->register_post_type();
		$this->register_taxonomy();
		$this->register_meta();
	}

	/**
	 * Register the tthm_kb post type. Non-public, admin-only UI.
	 */
	private function register_post_type() {
		$labels = array(
			'name'               => __( 'Knowledge Base', 'tthm-agent' ),
			'singular_name'      => __( 'KB Entry', 'tthm-agent' ),
			'menu_name'          => __( 'TTHM Knowledge', 'tthm-agent' ),
			'add_new'            => __( 'Add Entry', 'tthm-agent' ),
			'add_new_item'       => __( 'Add KB Entry', 'tthm-agent' ),
			'edit_item'          => __( 'Edit KB Entry', 'tthm-agent' ),
			'new_item'           => __( 'New KB Entry', 'tthm-agent' ),
			'view_item'          => __( 'View KB Entry', 'tthm-agent' ),
			'search_items'       => __( 'Search Knowledge Base', 'tthm-agent' ),
			'not_found'          => __( 'No KB entries found.', 'tthm-agent' ),
			'not_found_in_trash' => __( 'No KB entries in Trash.', 'tthm-agent' ),
			'all_items'          => __( 'All KB Entries', 'tthm-agent' ),
		);

		register_post_type(
			self::POST_TYPE,
			array(
				'labels'              => $labels,
				'public'              => false,
				'publicly_queryable'  => false,
				'exclude_from_search' => true,
				'show_ui'             => true,
				'show_in_menu'        => true, // Own top-level menu.
				'menu_icon'           => 'dashicons-book-alt',
				'menu_position'       => 58,
				'show_in_rest'        => true, // Block editor.
				'hierarchical'        => false,
				'supports'            => array( 'title', 'editor', 'revisions', 'author' ),
				'capability_type'     => 'post',
				'map_meta_cap'        => true,
				'has_archive'         => false,
				'rewrite'             => false,
				'query_var'           => false,
			)
		);
	}

	/**
	 * Register the hierarchical category taxonomy.
	 */
	private function register_taxonomy() {
		register_taxonomy(
			self::TAXONOMY,
			self::POST_TYPE,
			array(
				'labels'            => array(
					'name'          => __( 'KB Categories', 'tthm-agent' ),
					'singular_name' => __( 'KB Category', 'tthm-agent' ),
					'menu_name'     => __( 'Categories', 'tthm-agent' ),
				),
				'public'            => false,
				'show_ui'           => true,
				'show_admin_column' => true,
				'show_in_rest'      => true,
				'hierarchical'      => true,
				'rewrite'           => false,
				'query_var'         => false,
			)
		);
	}

	/**
	 * Register post meta with sanitization and REST exposure.
	 */
	private function register_meta() {
		register_post_meta(
			self::POST_TYPE,
			self::META_ORDER,
			array(
				'type'              => 'integer',
				'single'            => true,
				'default'           => 0,
				'show_in_rest'      => true,
				'sanitize_callback' => 'absint',
				'auth_callback'     => array( $this, 'meta_auth' ),
			)
		);

		register_post_meta(
			self::POST_TYPE,
			self::META_SCOPE,
			array(
				'type'              => 'string',
				'single'            => true,
				'default'           => 'both',
				'show_in_rest'      => true,
				'sanitize_callback' => array( $this, 'sanitize_scope' ),
				'auth_callback'     => array( $this, 'meta_auth' ),
			)
		);

		register_post_meta(
			self::POST_TYPE,
			self::META_APPROVED,
			array(
				'type'              => 'boolean',
				'single'            => true,
				'default'           => false,
				'show_in_rest'      => true,
				'sanitize_callback' => array( $this, 'sanitize_bool' ),
				'auth_callback'     => array( $this, 'meta_auth' ),
			)
		);
	}

	/**
	 * Only users who can edit the entry may write its meta.
	 *
	 * @param bool   $allowed Current decision.
	 * @param string $meta_key Meta key.
	 * @param int    $post_id  Post ID.
	 * @return bool
	 */
	public function meta_auth( $allowed, $meta_key, $post_id ) {
		return current_user_can( 'edit_post', $post_id );
	}

	/**
	 * Sanitize the scope meta to one of the allowed values.
	 *
	 * @param mixed $value Raw value.
	 * @return string
	 */
	public function sanitize_scope( $value ) {
		$value = is_string( $value ) ? $value : 'both';
		return in_array( $value, self::scopes(), true ) ? $value : 'both';
	}

	/**
	 * Sanitize a boolean-ish meta value.
	 *
	 * @param mixed $value Raw value.
	 * @return bool
	 */
	public function sanitize_bool( $value ) {
		return (bool) $value;
	}

	/**
	 * Create the canonical category terms if they don't exist yet.
	 */
	public function ensure_default_terms() {
		if ( ! taxonomy_exists( self::TAXONOMY ) ) {
			return;
		}
		foreach ( self::categories() as $slug => $label ) {
			if ( ! term_exists( $slug, self::TAXONOMY ) ) {
				wp_insert_term( ucfirst( $slug ), self::TAXONOMY, array( 'slug' => $slug ) );
			}
		}
	}

	/*
	 * ---------------------------------------------------------------------
	 * Meta boxes (classic fallback; also editable via block-editor sidebar)
	 * ---------------------------------------------------------------------
	 */

	/**
	 * Register the KB attributes meta box.
	 */
	public function register_meta_boxes() {
		add_meta_box(
			'tthm_kb_attributes',
			__( 'TTHM KB Attributes', 'tthm-agent' ),
			array( $this, 'render_meta_box' ),
			self::POST_TYPE,
			'side',
			'high'
		);
	}

	/**
	 * Render the KB attributes meta box.
	 *
	 * @param WP_Post $post Current post.
	 */
	public function render_meta_box( $post ) {
		wp_nonce_field( 'tthm_kb_save_meta', 'tthm_kb_meta_nonce' );

		$order    = (int) get_post_meta( $post->ID, self::META_ORDER, true );
		$scope    = (string) get_post_meta( $post->ID, self::META_SCOPE, true );
		$scope    = in_array( $scope, self::scopes(), true ) ? $scope : 'both';
		$approved = (bool) get_post_meta( $post->ID, self::META_APPROVED, true );
		?>
		<p>
			<label for="tthm_kb_order"><strong><?php esc_html_e( 'Sort order', 'tthm-agent' ); ?></strong></label><br />
			<input type="number" id="tthm_kb_order" name="tthm_kb_order" value="<?php echo esc_attr( (string) $order ); ?>" class="widefat" step="1" />
			<span class="description"><?php esc_html_e( 'Lower numbers appear first within the category.', 'tthm-agent' ); ?></span>
		</p>
		<p>
			<label for="tthm_kb_scope"><strong><?php esc_html_e( 'Scope', 'tthm-agent' ); ?></strong></label><br />
			<select id="tthm_kb_scope" name="tthm_kb_scope" class="widefat">
				<option value="both" <?php selected( $scope, 'both' ); ?>><?php esc_html_e( 'Both (public + internal)', 'tthm-agent' ); ?></option>
				<option value="public" <?php selected( $scope, 'public' ); ?>><?php esc_html_e( 'Public only', 'tthm-agent' ); ?></option>
				<option value="internal" <?php selected( $scope, 'internal' ); ?>><?php esc_html_e( 'Internal only', 'tthm-agent' ); ?></option>
			</select>
			<span class="description"><?php esc_html_e( 'Internal-only entries never reach the public widget.', 'tthm-agent' ); ?></span>
		</p>
		<p>
			<label>
				<input type="checkbox" id="tthm_kb_approved" name="tthm_kb_approved" value="1" <?php checked( $approved ); ?> />
				<strong><?php esc_html_e( 'Approved for use', 'tthm-agent' ); ?></strong>
			</label><br />
			<span class="description"><?php esc_html_e( 'Only approved entries are injected into agent prompts.', 'tthm-agent' ); ?></span>
		</p>
		<?php
	}

	/**
	 * Persist meta box values.
	 *
	 * @param int     $post_id Post ID.
	 * @param WP_Post $post    Post object.
	 */
	public function save_meta( $post_id, $post ) {
		// Bail on autosave / revisions.
		if ( defined( 'DOING_AUTOSAVE' ) && DOING_AUTOSAVE ) {
			return;
		}
		if ( wp_is_post_revision( $post_id ) ) {
			return;
		}
		// Only act when our meta box actually posted (avoid wiping meta set via REST).
		if ( ! isset( $_POST['tthm_kb_meta_nonce'] ) ) {
			return;
		}
		if ( ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['tthm_kb_meta_nonce'] ) ), 'tthm_kb_save_meta' ) ) {
			return;
		}
		if ( ! current_user_can( 'edit_post', $post_id ) ) {
			return;
		}

		$order = isset( $_POST['tthm_kb_order'] ) ? absint( wp_unslash( $_POST['tthm_kb_order'] ) ) : 0;
		update_post_meta( $post_id, self::META_ORDER, $order );

		$scope = isset( $_POST['tthm_kb_scope'] ) ? sanitize_text_field( wp_unslash( $_POST['tthm_kb_scope'] ) ) : 'both';
		$scope = in_array( $scope, self::scopes(), true ) ? $scope : 'both';
		update_post_meta( $post_id, self::META_SCOPE, $scope );

		$approved = ! empty( $_POST['tthm_kb_approved'] );
		update_post_meta( $post_id, self::META_APPROVED, $approved ? 1 : 0 );
	}

	/*
	 * ---------------------------------------------------------------------
	 * Retrieval
	 * ---------------------------------------------------------------------
	 */

	/**
	 * Fetch approved KB entries visible to a given interface, grouped and
	 * ordered ready for prompt assembly.
	 *
	 * @param string $interface     'public' or 'internal'.
	 * @param bool   $require_approved Whether to require the approved flag.
	 * @return array<string,array<int,array{title:string,content:string,id:int}>>
	 *               Keyed by category slug, in canonical category order.
	 */
	public function get_entries_for( $interface, $require_approved = true ) {
		$interface = ( 'internal' === $interface ) ? 'internal' : 'public';

		// Which scopes this interface may see.
		$visible_scopes = ( 'internal' === $interface )
			? array( 'both', 'internal', 'public' )
			: array( 'both', 'public' );

		$meta_query = array(
			array(
				'key'     => self::META_SCOPE,
				'value'   => $visible_scopes,
				'compare' => 'IN',
			),
		);

		if ( $require_approved ) {
			$meta_query[] = array(
				'key'     => self::META_APPROVED,
				'value'   => '1',
				'compare' => '=',
			);
		}

		$query = new WP_Query(
			array(
				'post_type'      => self::POST_TYPE,
				'post_status'    => 'publish',
				'posts_per_page' => 500,
				'no_found_rows'  => true,
				'meta_query'     => $meta_query, // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query
				'orderby'        => 'title',
				'order'          => 'ASC',
			)
		);

		// Bucket by category slug.
		$buckets = array();
		foreach ( array_keys( self::categories() ) as $slug ) {
			$buckets[ $slug ] = array();
		}
		$buckets['_uncategorized'] = array();

		foreach ( $query->posts as $post ) {
			$terms = wp_get_object_terms( $post->ID, self::TAXONOMY, array( 'fields' => 'slugs' ) );
			$slug  = ( ! is_wp_error( $terms ) && ! empty( $terms ) ) ? $terms[0] : '_uncategorized';
			if ( ! isset( $buckets[ $slug ] ) ) {
				$buckets[ $slug ] = array();
			}

			$content = trim( wp_strip_all_tags( (string) $post->post_content ) );
			if ( '' === $content ) {
				continue;
			}

			$buckets[ $slug ][] = array(
				'id'      => (int) $post->ID,
				'title'   => (string) $post->post_title,
				'content' => $content,
				'order'   => (int) get_post_meta( $post->ID, self::META_ORDER, true ),
			);
		}

		// Sort each bucket by order meta, then title.
		foreach ( $buckets as $slug => &$entries ) {
			usort(
				$entries,
				static function ( $a, $b ) {
					if ( $a['order'] === $b['order'] ) {
						return strcasecmp( $a['title'], $b['title'] );
					}
					return $a['order'] <=> $b['order'];
				}
			);
		}
		unset( $entries );

		// Drop empty buckets, preserving canonical order.
		$result = array();
		foreach ( array_keys( self::categories() ) as $slug ) {
			if ( ! empty( $buckets[ $slug ] ) ) {
				$result[ $slug ] = $buckets[ $slug ];
			}
		}
		if ( ! empty( $buckets['_uncategorized'] ) ) {
			$result['_uncategorized'] = $buckets['_uncategorized'];
		}

		return $result;
	}

	/**
	 * Count entries by approval state, for the admin dashboard.
	 *
	 * @return array{total:int,approved:int,unapproved:int}
	 */
	public function counts() {
		$total = (int) wp_count_posts( self::POST_TYPE )->publish;

		$approved_q = new WP_Query(
			array(
				'post_type'      => self::POST_TYPE,
				'post_status'    => 'publish',
				'posts_per_page' => 1,
				'fields'         => 'ids',
				'no_found_rows'  => false,
				'meta_key'       => self::META_APPROVED, // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key
				'meta_value'     => '1', // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_value
			)
		);
		$approved = (int) $approved_q->found_posts;

		return array(
			'total'      => $total,
			'approved'   => $approved,
			'unapproved' => max( 0, $total - $approved ),
		);
	}
}

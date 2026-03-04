<?php
/**
 * Frontend: decide variant, swap document for full-page, hide section for section test.
 *
 * Cache-friendly approach: the default (cached) page is always the control.
 * A tiny inline JS in <head> assigns the visitor to control or variant via
 * cookie.  Variant visitors are redirected to ?abte_var=1, where PHP serves
 * the variant content.  Each variant URL is cached independently by the host.
 *
 * @package ABTestingForElementor\Frontend
 */

declare( strict_types=1 );

namespace ABTestingForElementor\Frontend;

/**
 * Class FrontendVariant
 */
class FrontendVariant {

	/** Query parameter that tells PHP to serve the variant version. */
	const VARIANT_QUERY_PARAM = 'abte_var';

	/** @var array|null Current experiment row for this request. */
	private static $experiment;

	/** @var string|null Assigned variant for this request ('control' or 'variant'). */
	private static $variant;

	/** Elementor's the_content filter priority (we run before it to serve variant document). */
	private const ELEMENTOR_CONTENT_PRIORITY = 9;

	/** Priority for the one-time filter that re-adds Elementor after we return variant content. */
	private const CONTENT_READD_ELEMENTOR_PRIORITY = 99999;

	/**
	 * Register hooks.
	 */
	public static function register(): void {
		add_action( 'template_redirect', [ __CLASS__, 'on_template_redirect' ], 1 );
		add_filter( 'the_content', [ __CLASS__, 'serve_variant_content_before_elementor' ], self::ELEMENTOR_CONTENT_PRIORITY - 1, 1 );
		add_filter( 'get_post_metadata', [ __CLASS__, 'filter_elementor_data_for_variant_page' ], 10, 4 );
		add_filter( 'elementor/document/load/data', [ __CLASS__, 'filter_document_load_data' ], 10, 2 );
		add_filter( 'elementor/frontend/builder_content_data', [ __CLASS__, 'filter_builder_content_data' ], 10, 2 );
		add_filter( 'elementor/frontend/builder_content/before_enqueue_css_file', [ __CLASS__, 'filter_builder_content_css_file' ], 10, 1 );
		add_action( 'elementor/frontend/section/before_render', [ __CLASS__, 'hide_section_by_variant' ], 10, 1 );
		add_action( 'elementor/frontend/container/before_render', [ __CLASS__, 'hide_section_by_variant' ], 10, 1 );
	}

	/**
	 * Determine whether this request should serve variant content.
	 *
	 * For full-page tests the logic is:
	 *  - Bare URL (no ?abte_var) → always serves control (cache-friendly).
	 *  - ?abte_var=1             → serves variant content.
	 *
	 * Variant assignment happens client-side via an inline <script> in wp_head
	 * (see inject_assignment_script).  This keeps the server response identical
	 * for every anonymous visitor and fully cacheable.
	 */
	public static function on_template_redirect(): void {
		if ( is_admin() || ! is_singular() ) {
			return;
		}

		if ( current_user_can( 'edit_posts' ) ) {
			return;
		}

		$post_id = get_queried_object_id();
		if ( ! $post_id && function_exists( 'get_the_ID' ) ) {
			$post_id = get_the_ID();
		}
		if ( ! $post_id ) {
			return;
		}

		$experiment = ActiveExperimentCache::get_for_page( (int) $post_id );
		if ( $experiment ) {
			self::$experiment = $experiment;
			$type = (string) ( $experiment['type'] ?? 'full_page' );

			if ( $type === 'section' ) {
				// Section tests: both variants in one page → server-side assignment.
				if ( ! defined( 'DONOTCACHEPAGE' ) ) {
					define( 'DONOTCACHEPAGE', true );
				}
				self::$variant = VariantService::get_or_assign_variant( $experiment );
			} else {
				// Full-page tests: cache-friendly client-side assignment.
				$is_variant_request = isset( $_GET[ self::VARIANT_QUERY_PARAM ] )
					&& $_GET[ self::VARIANT_QUERY_PARAM ] === '1'; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
				self::$variant = $is_variant_request ? 'variant' : 'control';
				self::inject_assignment_script( $experiment );

				if ( $is_variant_request ) {
					// Prevent search engines from indexing the variant URL.
					add_action( 'wp_head', static function () {
						$clean = remove_query_arg( FrontendVariant::VARIANT_QUERY_PARAM );
						echo '<link rel="canonical" href="' . esc_url( $clean ) . "\" />\n";
						echo "<meta name=\"robots\" content=\"noindex, follow\" />\n";
					}, 1 );
					add_filter( 'wpseo_canonical', static function () {
						return remove_query_arg( FrontendVariant::VARIANT_QUERY_PARAM );
					} );
				}
			}

			self::enqueue_tracking_script( $experiment );
			return;
		}

		// Goal (thank-you) page handling.
		$goal_url    = (string) get_permalink( $post_id );
		$repo        = new \ABTestingForElementor\Data\ExperimentRepository();
		$experiments = $repo->find_running_full_pages_by_goal_url( $goal_url );
		if ( empty( $experiments ) ) {
			return;
		}

		$goal_conversions = [];
		foreach ( $experiments as $exp ) {
			$exp_id      = (int) $exp['id'];
			$cookie_name = VariantService::COOKIE_PREFIX . $exp_id;
			$variant     = '';
			if ( isset( $_COOKIE[ $cookie_name ] ) && in_array( $_COOKIE[ $cookie_name ], [ 'control', 'variant' ], true ) ) {
				$variant = sanitize_text_field( wp_unslash( $_COOKIE[ $cookie_name ] ) );
			}
			if ( $variant !== '' ) {
				$goal_conversions[] = [ 'experimentId' => $exp_id, 'variant' => $variant ];
			}
		}
		if ( ! empty( $goal_conversions ) ) {
			self::enqueue_tracking_script_for_goal_page( (int) $post_id, $goal_conversions );
		}
	}

	/**
	 * Output a tiny inline script in <head> that handles variant assignment
	 * entirely on the client side.
	 *
	 * On the bare (control) URL the script runs before the browser paints:
	 *  1. Read or create a cookie  abte_v{id}  = "control" | "variant".
	 *  2. If the cookie says "variant" → location.replace( url + ?abte_var=1 ).
	 *     Because this runs before any DOM painting, the user sees no flicker.
	 *  3. If the cookie says "control" → do nothing; page renders normally.
	 *
	 * On the ?abte_var=1 URL the script confirms the cookie is present
	 * (in case of deep-link) and does nothing further.
	 *
	 * @param array $experiment Experiment row.
	 */
	private static function inject_assignment_script( array $experiment ): void {
		$exp_id  = (int) $experiment['id'];
		$type    = (string) ( $experiment['type'] ?? 'full_page' );
		$split   = 50;
		foreach ( [ 'traffic_split', 'traffic_split_pct' ] as $key ) {
			if ( isset( $experiment[ $key ] ) && $experiment[ $key ] !== '' ) {
				$split = (int) $experiment[ $key ];
				break;
			}
		}
		$split       = min( 100, max( 0, $split ) );
		$cookie_name = VariantService::COOKIE_PREFIX . $exp_id;
		$param       = self::VARIANT_QUERY_PARAM;

		// Section tests don't need redirect; assignment is handled differently.
		if ( $type === 'section' ) {
			return;
		}

		add_action( 'wp_head', static function () use ( $cookie_name, $split, $param ) {
			?>
<script>
(function(){
var cn="<?php echo esc_js( $cookie_name ); ?>";
var sp=<?php echo (int) $split; ?>;
var qp="<?php echo esc_js( $param ); ?>";
var m=document.cookie.match(new RegExp("(?:^|; )"+cn+"=([^;]+)"));
var v=m?m[1]:"";
if(v!=="control"&&v!=="variant"){
v=Math.random()*100<sp?"variant":"control";
document.cookie=cn+"="+v+";path=/;max-age="+86400*30+";SameSite=Lax";
}
var has=new URLSearchParams(location.search).get(qp);
if(v==="variant"&&has!=="1"){
var u=new URL(location.href);u.searchParams.set(qp,"1");
location.replace(u.toString());
}
if(v==="control"&&has==="1"){
var u2=new URL(location.href);u2.searchParams.delete(qp);
location.replace(u2.toString());
}
})();
</script>
			<?php
		}, 1 );
	}

	/**
	 * Run before Elementor's the_content: when serving the variant URL (?abte_var=1),
	 * replace the control content with the variant page's Elementor content.
	 *
	 * @param string $content Existing content.
	 * @return string
	 */
	public static function serve_variant_content_before_elementor( string $content ): string {
		if ( self::$variant !== 'variant' || empty( self::$experiment ) ) {
			return $content;
		}
		$exp = self::$experiment;
		if ( (string) ( $exp['type'] ?? '' ) !== 'full_page' ) {
			return $content;
		}
		$control_page_id = (int) ( $exp['page_id'] ?? 0 );
		$variant_page_id = (int) ( $exp['variant_page_id'] ?? 0 );
		if ( $variant_page_id <= 0 ) {
			return $content;
		}
		$current_id = get_queried_object_id() ?: (int) get_the_ID();
		if ( $current_id !== $control_page_id ) {
			return $content;
		}

		if ( ! class_exists( '\Elementor\Plugin' ) || ! \Elementor\Plugin::$instance->frontend ) {
			return $content;
		}

		$frontend = \Elementor\Plugin::$instance->frontend;
		$callback = [ $frontend, 'apply_builder_in_content' ];

		remove_filter( 'the_content', $callback, self::ELEMENTOR_CONTENT_PRIORITY );
		$variant_content = $frontend->get_builder_content( $variant_page_id );
		add_filter( 'the_content', function ( string $c ) use ( $callback ): string {
			static $done = false;
			if ( ! $done ) {
				$done = true;
				add_filter( 'the_content', $callback, self::ELEMENTOR_CONTENT_PRIORITY );
			}
			return $c;
		}, self::CONTENT_READD_ELEMENTOR_PRIORITY );

		return ( $variant_content !== '' ) ? $variant_content : $content;
	}

	/**
	 * Enqueue tracking script and pass experiment + variant to JS.
	 *
	 * @param array $experiment Experiment row.
	 */
	private static function enqueue_tracking_script( array $experiment ): void {
		wp_enqueue_script(
			'abte-tracking',
			ABTE_PLUGIN_URL . 'assets/js/tracking.js',
			[],
			ABTE_VERSION,
			true
		);
		$config = is_string( $experiment['config_json'] ?? '' ) ? json_decode( $experiment['config_json'], true ) : ( $experiment['config_json'] ?? [] );
		$config = is_array( $config ) ? $config : [];

		wp_localize_script( 'abte-tracking', 'abteTracking', [
			'experimentId' => (int) $experiment['id'],
			'variant'      => self::$variant,
			'postId'       => get_queried_object_id(),
			'restUrl'      => rest_url( 'abte/v1/' ),
			'nonce'        => wp_create_nonce( 'wp_rest' ),
			'goal'         => [
				'goal_type'          => $config['goal_type'] ?? 'url',
				'goal_url'           => isset( $config['goal_url'] ) ? esc_url( $config['goal_url'] ) : '',
				'goal_form_selector' => isset( $config['goal_form_selector'] ) ? sanitize_text_field( $config['goal_form_selector'] ) : '',
				'goal_scroll_pct'    => isset( $config['goal_scroll_pct'] ) ? (int) $config['goal_scroll_pct'] : 75,
				'goal_time_sec'      => isset( $config['goal_time_sec'] ) ? (int) $config['goal_time_sec'] : 30,
			],
		] );
	}

	/**
	 * Enqueue tracking script on a goal (thank-you) page.
	 *
	 * @param int   $post_id          Current page ID (goal page).
	 * @param array $goal_conversions Array of [ 'experimentId' => int, 'variant' => string ].
	 */
	private static function enqueue_tracking_script_for_goal_page( int $post_id, array $goal_conversions ): void {
		wp_enqueue_script(
			'abte-tracking',
			ABTE_PLUGIN_URL . 'assets/js/tracking.js',
			[],
			ABTE_VERSION,
			true
		);
		wp_localize_script( 'abte-tracking', 'abteTracking', [
			'restUrl'         => rest_url( 'abte/v1/' ),
			'nonce'           => wp_create_nonce( 'wp_rest' ),
			'postId'          => $post_id,
			'isGoalPageOnly'  => true,
			'goalConversions' => $goal_conversions,
		] );
	}

	/**
	 * Swap Elementor meta for control → variant when serving ?abte_var=1.
	 *
	 * @param mixed  $value     Meta value.
	 * @param int    $object_id Post ID.
	 * @param string $meta_key  Meta key.
	 * @param bool   $single    Single.
	 * @return mixed
	 */
	public static function filter_elementor_data_for_variant_page( $value, int $object_id, string $meta_key, bool $single ) {
		if ( $meta_key !== '_elementor_data' || ! $single || self::$variant !== 'variant' || empty( self::$experiment ) ) {
			return $value;
		}

		$exp = self::$experiment;
		if ( (string) $exp['type'] !== 'full_page' ) {
			return $value;
		}

		$control_page_id = (int) ( $exp['page_id'] ?? 0 );
		$variant_page_id = (int) ( $exp['variant_page_id'] ?? 0 );
		if ( $variant_page_id <= 0 || $object_id !== $control_page_id ) {
			return $value;
		}

		$variant_data = get_post_meta( $variant_page_id, '_elementor_data', true );
		return $variant_data !== '' ? $variant_data : $value;
	}

	/**
	 * Swap document data for variant.
	 *
	 * @param array                         $data     Elements data array.
	 * @param \Elementor\Core\Base\Document $document Document instance.
	 * @return array
	 */
	public static function filter_document_load_data( $data, $document ) {
		if ( self::$variant !== 'variant' || empty( self::$experiment ) ) {
			return $data;
		}
		$exp = self::$experiment;
		if ( (string) ( $exp['type'] ?? '' ) !== 'full_page' ) {
			return $data;
		}
		$control_page_id = (int) ( $exp['page_id'] ?? 0 );
		$variant_page_id = (int) ( $exp['variant_page_id'] ?? 0 );
		if ( $variant_page_id <= 0 ) {
			return $data;
		}
		$doc_id = $document->get_main_id();
		if ( $doc_id !== $control_page_id ) {
			return $data;
		}
		$raw = get_post_meta( $variant_page_id, '_elementor_data', true );
		if ( ! is_string( $raw ) || $raw === '' ) {
			return $data;
		}
		$decoded = json_decode( $raw, true );
		return is_array( $decoded ) ? $decoded : $data;
	}

	/**
	 * Swap builder content data for variant.
	 *
	 * @param array $data    Elements data array.
	 * @param int   $post_id Post ID.
	 * @return array
	 */
	public static function filter_builder_content_data( $data, $post_id ) {
		if ( self::$variant !== 'variant' || empty( self::$experiment ) ) {
			return $data;
		}
		$exp = self::$experiment;
		if ( (string) ( $exp['type'] ?? '' ) !== 'full_page' ) {
			return $data;
		}
		$control_page_id = (int) ( $exp['page_id'] ?? 0 );
		$variant_page_id = (int) ( $exp['variant_page_id'] ?? 0 );
		if ( $variant_page_id <= 0 || (int) $post_id !== $control_page_id ) {
			return $data;
		}
		$raw = get_post_meta( $variant_page_id, '_elementor_data', true );
		if ( ! is_string( $raw ) || $raw === '' ) {
			return $data;
		}
		$decoded = json_decode( $raw, true );
		return is_array( $decoded ) ? $decoded : $data;
	}

	/**
	 * Enqueue variant CSS when serving variant content.
	 *
	 * @param \Elementor\Core\Files\CSS\Post $css_file CSS file instance for the current document.
	 * @return \Elementor\Core\Files\CSS\Post
	 */
	public static function filter_builder_content_css_file( $css_file ) {
		if ( self::$variant !== 'variant' || empty( self::$experiment ) ) {
			return $css_file;
		}
		$exp = self::$experiment;
		if ( (string) ( $exp['type'] ?? '' ) !== 'full_page' ) {
			return $css_file;
		}
		$variant_page_id = (int) ( $exp['variant_page_id'] ?? 0 );
		if ( $variant_page_id <= 0 ) {
			return $css_file;
		}

		// Keep Elementor's original CSS enqueues (for popups, templates, etc.)
		// and additionally enqueue the variant page's CSS so its styles apply.
		// This avoids breaking third-party popups whose CSS is attached to
		// separate Elementor documents.
		try {
			$variant_css = \Elementor\Core\Files\CSS\Post::create( $variant_page_id );
			if ( $variant_css && method_exists( $variant_css, 'enqueue' ) ) {
				$variant_css->enqueue();
			}
		} catch ( \Throwable $e ) {
			// Fail silently: worst case, the variant falls back to control styles.
		}

		return $css_file;
	}

	/**
	 * Hide section/container for the wrong variant (section test).
	 *
	 * Section tests use server-side assignment via VariantService because
	 * both variants live in the same page — no redirect needed, so caching
	 * is handled via DONOTCACHEPAGE for these pages.
	 *
	 * @param \Elementor\Element_Base $element Element instance.
	 */
	public static function hide_section_by_variant( $element ): void {
		if ( empty( self::$experiment ) || (string) ( self::$experiment['type'] ?? '' ) !== 'section' ) {
			return;
		}

		$config = json_decode( self::$experiment['config_json'] ?? '{}', true );
		if ( ! is_array( $config ) ) {
			return;
		}

		$control_id = $config['control_element_id'] ?? '';
		$variant_id = $config['variant_element_id'] ?? '';
		$element_id = $element->get_id();

		$hide = false;
		if ( self::$variant === 'control' && $variant_id !== '' && $element_id === $variant_id ) {
			$hide = true;
		}
		if ( self::$variant === 'variant' && $control_id !== '' && $element_id === $control_id ) {
			$hide = true;
		}

		if ( $hide ) {
			$element->add_render_attribute( '_wrapper', 'style', 'display:none !important;' );
		}
	}

	/**
	 * Get current experiment for this request.
	 *
	 * @return array|null
	 */
	public static function get_experiment(): ?array {
		return self::$experiment;
	}

	/**
	 * Get current variant for this request.
	 *
	 * @return string|null
	 */
	public static function get_variant(): ?string {
		return self::$variant;
	}
}

<?php
/**
 * Apply winner: section test = remove loser section; full page = import winner into original, trash loser.
 *
 * @package ABTestingForElementor\Admin
 */

declare( strict_types=1 );

namespace ABTestingForElementor\Admin;

use ABTestingForElementor\Data\ExperimentRepository;
use ABTestingForElementor\Settings;

/**
 * Class ApplyWinner
 */
class ApplyWinner {

    /** @var ExperimentRepository */
    private $repo;

    public function __construct( ExperimentRepository $repo ) {
        $this->repo = $repo;
    }

    /**
     * Apply winner. Returns error string or null on success.
     *
     * @param int    $experiment_id Experiment ID.
     * @param string $winner        'control' or 'variant'.
     * @return string|null Error message or null.
     */
    public function apply( int $experiment_id, string $winner ): ?string {
        $exp = $this->repo->find( $experiment_id );
        if ( ! $exp ) {
            return 'not_found';
        }

        $type = $exp['type'] ?? 'full_page';

        if ( $type === 'section' ) {
            return $this->apply_section( $exp, $winner );
        }

        return $this->apply_full_page( $exp, $winner );
    }

    /**
     * Section test: delete losing section from document, remove A/B config from experiment (complete).
     *
     * @param array  $exp    Experiment row.
     * @param string $winner control|variant.
     * @return string|null
     */
    private function apply_section( array $exp, string $winner ): ?string {
        $page_id = (int) $exp['page_id'];
        $config  = json_decode( $exp['config_json'] ?? '{}', true );
        if ( ! is_array( $config ) ) {
            $config = [];
        }

        $control_id = $config['control_element_id'] ?? '';
        $variant_id = $config['variant_element_id'] ?? '';

        $data = get_post_meta( $page_id, '_elementor_data', true );
        if ( ! is_string( $data ) ) {
            $data = wp_json_encode( [] );
        }
        $content = json_decode( $data, true );
        if ( ! is_array( $content ) ) {
            return 'invalid_document';
        }

        $remove_id = $winner === 'variant' ? $control_id : $variant_id;
        $content   = $this->remove_element_by_id( $content, $remove_id );
        // Remove A/B badge wrapper class from the kept element if stored in settings (optional).

        update_post_meta( $page_id, '_elementor_data', wp_json_encode( $content ) );

        $this->repo->update( (int) $exp['id'], [ 'status' => 'completed', 'config_json' => [] ] );
        return null;
    }

    /**
     * Recursively remove element (and children) by id from content array.
     *
     * @param array  $content Elements array.
     * @param string $remove_id Element id to remove.
     * @return array
     */
    private function remove_element_by_id( array $content, string $remove_id ): array {
        $out = [];
        foreach ( $content as $el ) {
            if ( ! is_array( $el ) ) {
                continue;
            }
            if ( ( $el['id'] ?? '' ) === $remove_id ) {
                continue;
            }
            if ( ! empty( $el['elements'] ) && is_array( $el['elements'] ) ) {
                $el['elements'] = $this->remove_element_by_id( $el['elements'], $remove_id );
            }
            $out[] = $el;
        }
        return $out;
    }

    /**
     * Full-page test: import winner document into original page; trash loser page; complete experiment.
     *
     * @param array  $exp    Experiment row.
     * @param string $winner control|variant.
     * @return string|null
     */
    private function apply_full_page( array $exp, string $winner ): ?string {
        $page_id         = (int) $exp['page_id'];
        $variant_page_id = (int) ( $exp['variant_page_id'] ?? 0 );

        if ( $variant_page_id <= 0 ) {
            return 'no_variant_page';
        }

        $original_post = get_post( $page_id );
        $variant_post  = get_post( $variant_page_id );
        if ( ! $original_post || ! $variant_post ) {
            return 'post_not_found';
        }

        $losing_page_behaviour = Settings::get( 'losing_page_behaviour', 'trash' );

        if ( $winner === 'variant' ) {
            // Copy variant page's Elementor data to original page (read before trashing).
            $variant_data_raw = get_post_meta( $variant_page_id, '_elementor_data', true );
            $variant_edit_mode = get_post_meta( $variant_page_id, '_elementor_edit_mode', true );
            $variant_data = is_string( $variant_data_raw ) ? $variant_data_raw : wp_json_encode( $variant_data_raw );
            $decoded = json_decode( $variant_data, true );
            if ( is_array( $decoded ) ) {
                $decoded = self::ensure_elementor_element_ids( $decoded );
                $variant_data = wp_json_encode( $decoded );
            }
            update_post_meta( $page_id, '_elementor_data', $variant_data );
            update_post_meta( $page_id, '_elementor_edit_mode', $variant_edit_mode ?: 'builder' );
            // Remove noindex from original if it was set.
            update_post_meta( $page_id, '_yoast_wpseo_meta_robots_noindex', '' );
            // Force Elementor to regenerate CSS for the updated page (cached CSS would still show old layout).
            delete_post_meta( $page_id, '_elementor_css' );
            if ( class_exists( '\Elementor\Plugin' ) && \Elementor\Plugin::$instance->files_manager ) {
                \Elementor\Plugin::$instance->files_manager->clear_cache();
            }
            // Trash or delete the variant (losing) page.
            if ( $losing_page_behaviour === 'delete' ) {
                wp_delete_post( $variant_page_id, true );
            } else {
                wp_trash_post( $variant_page_id );
            }
        } else {
            // Winner is control; trash or delete variant page.
            if ( $losing_page_behaviour === 'delete' ) {
                wp_delete_post( $variant_page_id, true );
            } else {
                wp_trash_post( $variant_page_id );
            }
        }

        $this->repo->update( (int) $exp['id'], [
            'status'          => 'completed',
            'variant_page_id' => 0,
        ] );
        return null;
    }

    /**
     * Ensure every element in Elementor data has an 'id' to avoid "Undefined array key id" in Elementor.
     *
     * @param array $elements Elementor elements array.
     * @return array
     */
    private static function ensure_elementor_element_ids( array $elements ): array {
        $out = [];
        foreach ( $elements as $el ) {
            if ( ! is_array( $el ) ) {
                continue;
            }
            if ( empty( $el['id'] ) ) {
                $el['id'] = substr( str_replace( [ '-', '+' ], '', wp_generate_uuid4() ), 0, 8 );
            }
            if ( ! empty( $el['elements'] ) && is_array( $el['elements'] ) ) {
                $el['elements'] = self::ensure_elementor_element_ids( $el['elements'] );
            }
            $out[] = $el;
        }
        return $out;
    }
}

<?php
/**
 * Helper to duplicate a section/container in Elementor document data.
 *
 * @package ABTestingForElementor\Elementor
 */

declare( strict_types=1 );

namespace ABTestingForElementor\Elementor;

/**
 * Class DocumentHelper
 */
class DocumentHelper {

    /**
     * Duplicate an element by id in the document content array; insert copy after original.
     * Works for top-level and nested elements. Returns new element id or null.
     *
     * @param array  $content    Elementor content array (from _elementor_data).
     * @param string $element_id Element id to duplicate.
     * @return array{content: array, variant_element_id: string|null}
     */
    public static function duplicate_element_in_content( array $content, string $element_id ): array {
        $result = self::find_and_duplicate( $content, $element_id );
        return $result ?? [ 'content' => $content, 'variant_element_id' => null ];
    }

    /**
     * @param array  $content    Content or elements array.
     * @param string $element_id Id to find.
     * @return array{content: array, variant_element_id: string}|null
     */
    private static function find_and_duplicate( array $content, string $element_id ): ?array {
        foreach ( $content as $index => $el ) {
            if ( ! is_array( $el ) ) {
                continue;
            }
            if ( ( $el['id'] ?? '' ) === $element_id ) {
                $clone = self::deep_clone( $el );
                $new_id = substr( bin2hex( random_bytes( 4 ) ), 0, 8 );
                $clone['id'] = $new_id;
                $new_content = array_merge(
                    array_slice( $content, 0, $index + 1 ),
                    [ $clone ],
                    array_slice( $content, $index + 1 )
                );
                return [ 'content' => $new_content, 'variant_element_id' => $new_id ];
            }
            if ( ! empty( $el['elements'] ) && is_array( $el['elements'] ) ) {
                $sub = self::find_and_duplicate( $el['elements'], $element_id );
                if ( $sub !== null ) {
                    $content[ $index ]['elements'] = $sub['content'];
                    return [ 'content' => $content, 'variant_element_id' => $sub['variant_element_id'] ];
                }
            }
        }
        return null;
    }

    private static function deep_clone( array $el ): array {
        $clone = [];
        foreach ( $el as $k => $v ) {
            if ( $k === 'id' ) {
                continue;
            }
            $clone[ $k ] = is_array( $v ) ? self::deep_clone( $v ) : $v;
        }
        return $clone;
    }
}

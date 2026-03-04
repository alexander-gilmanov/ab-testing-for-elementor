<?php
/**
 * Plugin settings (options).
 *
 * @package ABTestingForElementor
 */

declare( strict_types=1 );

namespace ABTestingForElementor;

/**
 * Class Settings
 */
class Settings {

    const OPTION_KEY = 'abte_settings';

    /** @var array<string, mixed> */
    private static $defaults = [
        'traffic_split_default' => 50,
        'email_notifications'  => true,
        'losing_page_behaviour' => 'trash', // trash|delete
    ];

    /**
     * Get all settings.
     *
     * @return array<string, mixed>
     */
    public static function get_all(): array {
        return wp_parse_args( get_option( self::OPTION_KEY, [] ), self::$defaults );
    }

    /**
     * Get a single setting.
     *
     * @param string $key     Setting key.
     * @param mixed  $default Default if not set.
     * @return mixed
     */
    public static function get( string $key, $default = null ) {
        $all = self::get_all();
        return $all[ $key ] ?? $default;
    }

    /**
     * Update settings.
     *
     * @param array<string, mixed> $data Key-value pairs to save.
     * @return bool
     */
    public static function update( array $data ): bool {
        $current = get_option( self::OPTION_KEY, [] );
        $merged  = array_merge( $current, $data );
        return update_option( self::OPTION_KEY, $merged );
    }
}

<?php
// Prevent direct access to the plugin
if ( ! defined('ABSPATH') ) {
    exit;
}

class BlueSky_Helpers {
    /**
     * Plugin options
     * @var array
     */
    private $options;

    /**
     * Constructor
     */
    public function __construct() {
        $this -> options = get_option( BLUESKY_PLUGIN_OPTIONS );
    }

    /**
     * Get the profile transient key
     * @param string|null $account_id Optional account ID for multi-account scoping
     * @return string
     */
    public function get_profile_transient_key($account_id = null) {
        $base = BLUESKY_PLUGIN_TRANSIENT . '-profile';
        return $account_id ? $base . '-' . $account_id : $base;
    }

    /**
     * Get the posts transient key
     * @param string|null $account_id Optional account ID for multi-account scoping
     * @param int|null $limit Post limit
     * @param bool $no_replies Exclude replies
     * @param bool $no_reposts Exclude reposts
     * @param string|null $layout Feed layout
     * @return string
     */
    public function get_posts_transient_key( $account_id = null, $limit = null, $no_replies = false, $no_reposts = false, $layout = null ) {
        $base = BLUESKY_PLUGIN_TRANSIENT . '-posts-';
        if ($account_id) {
            $base .= $account_id . '-';
        }
        return $base . esc_attr( $limit ?? $this -> options['posts_limit'] ?? 5 ) . '-' . ( $no_replies ? 'no-replies' : 'all' ) . '-' . ( $no_reposts ? 'no-reposts' : 'all' ) . '-' . esc_attr( $layout ?? $this -> options['styles']['feed_layout'] ?? 'default' );
    }

    /**
     * Whether data is a profile (app.bsky.actor.getProfile), not an error body.
     *
     * @param mixed $data Decoded response or cached value
     * @return bool
     */
    public static function is_profile($data) {
        return is_array($data) && !empty($data['did']) && !empty($data['handle']);
    }

    /**
     * Get the access token transient key
     * @param string|null $account_id Optional account ID for multi-account scoping
     * @return string
     */
    public function get_access_token_transient_key($account_id = null) {
        $base = BLUESKY_PLUGIN_TRANSIENT . '-access-token';
        return $account_id ? $base . '-' . $account_id : $base;
    }

    /**
     * Get the refresh token transient key
     * @param string|null $account_id Optional account ID for multi-account scoping
     * @return string
     */
    public function get_refresh_token_transient_key($account_id = null) {
        $base = BLUESKY_PLUGIN_TRANSIENT . '-refresh-token';
        return $account_id ? $base . '-' . $account_id : $base;
    }

    /**
     * Get the "did" transient key
     * @param string|null $account_id Optional account ID for multi-account scoping
     * @return string
     */
    public function get_did_transient_key($account_id = null) {
        $base = BLUESKY_PLUGIN_TRANSIENT . '-did';
        return $account_id ? $base . '-' . $account_id : $base;
    }

    /**
     * Key of the transient holding the server (PDS) of the current session
     * @param string|null $account_id Optional account ID for multi-account scoping
     * @return string
     */
    public function get_service_transient_key($account_id = null) {
        $base = BLUESKY_PLUGIN_TRANSIENT . '-service';
        return $account_id ? $base . '-' . $account_id : $base;
    }

    /**
     * Key of the transient remembering a failed sign-in (see BlueSky_API_Handler::authenticate()).
     *
     * @param string|null $account_id Account UUID, or null for single-account mode
     * @return string
     */
    public function get_auth_failure_transient_key($account_id = null) {
        $base = BLUESKY_PLUGIN_TRANSIENT . '-auth-failure';
        return $account_id ? $base . '-' . $account_id : $base;
    }

    /**
     * Name of the option used as a "sign-in in progress" lock.
     *
     * @param string|null $account_id Account UUID, or null for single-account mode
     * @return string
     */
    public function get_auth_lock_option_name($account_id = null) {
        $base = 'bluesky_auth_lock';
        return $account_id ? $base . '_' . $account_id : $base;
    }

    /**
     * Check if encryption is available
     * 
     * @return bool True if encryption is available
     */
    private function is_encryption_available() {
        return extension_loaded( 'openssl' ) && function_exists( 'openssl_encrypt' );
    }

    /**
     * Add admin notice
     * 
     * @param string $message The message to display
     * @param string $type The notice type (error, warning, success, info)
     */
    private function add_admin_notice( $message, $type = 'error') {
        add_action('admin_notices', function() use ($message, $type) {
            if (current_user_can('manage_options')) {
                printf(
                    '<div class="notice notice-%s is-dismissible"><p>%s</p></div>',
                    esc_attr( $type ),
                    // translators: %s is the error message
                    sprintf( esc_html( __('BlueSky Error: %s', 'social-integration-for-bluesky') ), esc_html( $message ) )
                );
            }
        });
    }

    /**
     * Get encryption key
     * 
     * @return string The encryption key
     */
    private function get_encryption_key() {
        $secret_key = get_option( BLUESKY_PLUGIN_OPTIONS . '_secret' );
        if ( empty( $secret_key ) || $secret_key === false ) {
            $secret_key = bin2hex( random_bytes( 32 ) );
            add_option( BLUESKY_PLUGIN_OPTIONS . '_secret', $secret_key );
        }
        return hash( 'sha256', $secret_key );
    }

    /**
     * Encrypts a string using OpenSSL encryption
     * 
     * @param string $stringToEncrypt The string to encrypt
     * @return string|false The encrypted string or false on failure
     */
    public function bluesky_encrypt($stringToEncrypt) {
        if ( ! $this -> is_encryption_available() ) {
            $this -> add_admin_notice( esc_html__('OpenSSL encryption is not available on your server.', 'social-integration-for-bluesky') );
            return false;
        } 

        if ( empty( $stringToEncrypt ) ) {
            return false;
        }

        try {
            $encryption_key = $this->get_encryption_key();
            $iv = openssl_random_pseudo_bytes(16);
            
            $encrypted = openssl_encrypt(
                $stringToEncrypt,
                'AES-256-CBC',
                $encryption_key,
                0,
                $iv
            );

            if ( $encrypted === false ) {
                $this -> add_admin_notice( esc_html__('Encryption failed. Please check your server configuration.', 'social-integration-for-bluesky') );
                return false;
            }

            return base64_encode($iv . '::' . $encrypted);
        } catch ( Exception $e ) {
            $this -> add_admin_notice(
                // translators: %s is the error message
                sprintf( esc_html__('Encryption failed: %s', 'social-integration-for-bluesky'), $e->getMessage() )
            );
            return false;
        }
    }

    /**
     * Decrypts a string using OpenSSL encryption
     * 
     * @param string $stringToDecrypt The string to decrypt
     * @return string|false The decrypted string or false on failure
     */
    public function bluesky_decrypt( $stringToDecrypt ) {
        if ( ! $this -> is_encryption_available() ) {
            $this -> add_admin_notice( esc_html__('OpenSSL encryption is not available on your server.', 'social-integration-for-bluesky') );
            return false;
        }

        if (empty($stringToDecrypt)) {
            return false;
        }

        try {
            $encryption_key = $this->get_encryption_key();
            
            $decoded = base64_decode($stringToDecrypt);
            if ($decoded === false) {
                $this -> add_admin_notice( esc_html__('Invalid encrypted data format.', 'social-integration-for-bluesky') );
                return false;
            }

            $parts = explode('::', $decoded, 2);
            if (count($parts) !== 2) {
                $this -> add_admin_notice( esc_html__('Corrupted encrypted data.', 'social-integration-for-bluesky') );
                return false;
            }

            list( $iv, $encrypted ) = $parts;

            $decrypted = openssl_decrypt(
                $encrypted,
                'AES-256-CBC',
                $encryption_key,
                0,
                $iv
            );

            if ( $decrypted === false ) {
                $this -> add_admin_notice(esc_html__('Decryption failed. The data might be corrupted or the encryption key has changed.', 'social-integration-for-bluesky') );
                return false;
            }

            return $decrypted;
        } catch (Exception $e) {
            $this -> add_admin_notice(
                // translators: %s is the error message
                sprintf( esc_html__('Decryption failed: %s', 'social-integration-for-bluesky'), $e->getMessage() )
            );
            return false;
        }
    }

    /**
     * Regex to get the Youtube ID
     * 
     * @param string $url The URL from which you get the ID
     * @return string The string or null
     */
    public function get_youtube_id( $url ) {
        // Here is a sample of the URLs this regex matches: (there can be more content after the given URL that will be ignored)
        // http://youtu.be/dQw4w9WgXcQ
        // http://www.youtube.com/embed/dQw4w9WgXcQ
        // http://www.youtube.com/watch?v=dQw4w9WgXcQ
        // http://www.youtube.com/?v=dQw4w9WgXcQ
        // http://www.youtube.com/v/dQw4w9WgXcQ
        // http://www.youtube.com/e/dQw4w9WgXcQ
        // http://www.youtube.com/user/username#p/u/11/dQw4w9WgXcQ
        // http://www.youtube.com/sandalsResorts#p/c/54B8C800269D7C1B/0/dQw4w9WgXcQ
        // http://www.youtube.com/watch?feature=player_embedded&v=dQw4w9WgXcQ
        // http://www.youtube.com/?feature=player_embedded&v=dQw4w9WgXcQ

        // It also works on the youtube-nocookie.com URL with the same above options.
        // It will also pull the ID from the URL in an embed code (both iframe and object tags)
        preg_match( '%(?:youtube(?:-nocookie)?\.com/(?:[^/]+/.+/|(?:v|e(?:mbed)?)/|.*[?&]v=)|youtu\.be/)([^"&?/ ]{11})%i', $url, $match );
        
        return isset( $match[1] ) ? $match[1] : null;
    }

    /**
     * Recursively sanitize a data returning an intval of the data or null is something else was present.
     * 
     * @param mixed $data
     * @return array|int|null
     */
    public function sanitize_int_recursive( $data ) {
        if ( is_array( $data ) &&  ! isset( $data['value'] ) ) {
            return array_map( [ $this, 'sanitize_int_recursive' ], $data );
        } elseif ( is_array( $data ) &&  isset( $data['value'] ) ) {
            $data['default'] = intval($data['default']);
            $data['min'] = intval($data['min']);
            $data['value'] = empty( $data['value'] ) ? 0 : intval( $data['value'] );
            // Empty or below the minimum: no custom size (0), so the layout's
            // own default applies (they differ, e.g. the compact profile card).
            $data['value'] = $data['value'] >= $data['min'] ? $data['value'] : 0;

            return array_map( [ $this, 'sanitize_int_recursive' ], $data );
        }
        return is_numeric( $data ) ? intval( $data ) : null;
    }

    /**
     * Return the admin URL for this plugin.
     *
     * @return string
     */
    public function get_the_admin_plugin_url() {
        return esc_url( get_admin_url( null, 'options-general.php' ) . '?page=' . BLUESKY_PLUGIN_SETTING_PAGENAME );
    }

    /**
     * Make a layouted var_dump();
     * @param mixed $var the variable to be evaluated.
     * @return string
     */
    public function war_dump($var) {
        ob_start();
        var_dump( $var );
        return '<pre class="bluesky-var-dump"><code class="language-php">' . ob_get_clean() . '</code></pre>';
    }

    /**
     * Generate a secure UUID v4
     *
     * @return string UUID string in format xxxxxxxx-xxxx-4xxx-yxxx-xxxxxxxxxxxx
     */
    public static function bluesky_generate_secure_uuid() {
        // Generate 16 random bytes
        $data = random_bytes(16);

        // Set version to 0100 (UUID v4)
        $data[6] = chr(ord($data[6]) & 0x0f | 0x40);

        // Set variant bits to 10
        $data[8] = chr(ord($data[8]) & 0x3f | 0x80);

        // Format as UUID string
        return vsprintf('%s%s-%s-%s-%s-%s%s%s', str_split(bin2hex($data), 4));
    }

    /**
     * Content types offered in the settings: public types with an admin UI,
     * media excluded.
     *
     * @return array<string,string> post type name => label
     */
    public static function get_content_type_choices() {
        $choices = [];
        foreach ( get_post_types( [ 'public' => true, 'show_ui' => true ], 'objects' ) as $name => $type ) {
            if ( 'attachment' === $name ) {
                continue;
            }
            $choices[ $name ] = $type->labels->name;
        }
        return $choices;
    }

    /**
     * Keep only valid content type names from a submitted or saved list.
     *
     * @param mixed $types
     * @return string[]
     */
    public static function sanitize_content_types( $types ) {
        if ( ! is_array( $types ) ) {
            return [];
        }
        $valid = array_keys( self::get_content_type_choices() );
        return array_values( array_intersect( array_unique( array_map( 'sanitize_key', $types ) ), $valid ) );
    }

    /**
     * Read a content type list from the settings, or its default, then the filter.
     *
     * @param string[]|null $saved   Saved list, null when never saved.
     * @param string[]      $default Default list.
     * @param string        $filter  Filter name, for developers.
     * @return string[]
     */
    private static function resolve_content_types( $saved, $default, $filter ) {
        $types = is_array( $saved ) ? $saved : $default;
        $types = apply_filters( $filter, $types );
        if ( ! is_array( $types ) ) {
            return $default;
        }
        return array_values( array_unique( array_filter( array_map( 'sanitize_key', $types ) ) ) );
    }

    /**
     * Content types that can be linked to a Bluesky post and show its discussion
     * ("Link to Bluesky" panel, Discussion metabox, discussion below the content).
     * Setting: Discussions tab. Default: posts and pages.
     * Developers: filter "bluesky_discussion_post_types".
     *
     * @return string[]
     */
    public static function get_discussion_post_types() {
        $options = get_option( BLUESKY_PLUGIN_OPTIONS, [] );
        return self::resolve_content_types(
            $options['discussions']['post_types'] ?? null,
            [ 'post', 'page' ],
            'bluesky_discussion_post_types'
        );
    }

    /**
     * Whether a post type supports the Bluesky link and discussion.
     *
     * @param string $post_type
     * @return bool
     */
    public static function supports_discussion( $post_type ) {
        return in_array( $post_type, self::get_discussion_post_types(), true );
    }

    /**
     * Content types syndicated to Bluesky when published.
     * Setting: Syndication tab. Default: posts only.
     * Developers: filter "bluesky_syndication_post_types".
     *
     * @return string[]
     */
    public static function get_syndication_post_types() {
        $options = get_option( BLUESKY_PLUGIN_OPTIONS, [] );
        return self::resolve_content_types(
            $options['syndication_post_types'] ?? null,
            [ 'post' ],
            'bluesky_syndication_post_types'
        );
    }

    /**
     * Whether a post type is syndicated to Bluesky.
     *
     * @param string $post_type
     * @return bool
     */
    public static function supports_syndication( $post_type ) {
        return in_array( $post_type, self::get_syndication_post_types(), true );
    }

    /**
     * Decorative icon of a content type, as shown in the admin menu:
     * a Dashicon, or an image (URL or SVG data URI). Hidden from screen readers,
     * the type name is always written next to it.
     *
     * @param string $post_type
     * @return string HTML
     */
    public static function get_content_type_icon_html( $post_type ) {
        $object = get_post_type_object( $post_type );
        $icon   = $object && is_string( $object->menu_icon ) ? $object->menu_icon : '';
        // Admin menu item of the type: the admin script copies the icon it really
        // shows, as some plugins replace it with their own CSS (icon font, SVG).
        $menu_id = 'post' === $post_type ? 'menu-posts' : ( 'page' === $post_type ? 'menu-pages' : 'menu-posts-' . $post_type );
        $menu    = ' data-bluesky-menu-icon="' . esc_attr( $menu_id ) . '"';

        if ( 0 === strpos( $icon, 'dashicons-' ) ) {
            return '<span class="dashicons ' . esc_attr( $icon ) . '" aria-hidden="true"' . $menu . '></span>';
        }
        if ( 0 === strpos( $icon, 'data:image/svg+xml;base64,' ) || 0 === strpos( $icon, 'http' ) ) {
            $url = esc_url( $icon, [ 'http', 'https', 'data' ] );
            if ( $url ) {
                return '<span class="bluesky-content-type-icon" aria-hidden="true" style="background-image:url(\'' . esc_attr( $url ) . '\')"' . $menu . '></span>';
            }
        }
        $fallback = 'page' === $post_type ? 'dashicons-admin-page' : 'dashicons-admin-post';
        return '<span class="dashicons ' . $fallback . '" aria-hidden="true"' . $menu . '></span>';
    }

    /**
     * Category-like taxonomies of a content type, the ones category rules can use:
     * hierarchical and shown in the admin ("Categories" for posts, "Job types"...).
     *
     * @param string $post_type
     * @return WP_Taxonomy[] Keyed by taxonomy name.
     */
    public static function get_rule_taxonomies( $post_type ) {
        return array_filter(
            get_object_taxonomies( $post_type, 'objects' ),
            function ( $taxonomy ) {
                return $taxonomy->hierarchical && $taxonomy->show_ui;
            }
        );
    }

    /**
     * Clean category rules, as stored on each account:
     * include/exclude term ids for posts (historic shape), and the same
     * per other content type under "types".
     *
     * @param mixed $rules
     * @return array{include:int[],exclude:int[],types?:array}
     */
    public static function sanitize_category_rules( $rules ) {
        $rules = is_array( $rules ) ? $rules : [];
        $ids   = function ( $list ) {
            return array_values( array_unique( array_filter( array_map( 'absint', (array) $list ) ) ) );
        };

        $clean = [
            'include' => $ids( $rules['include'] ?? [] ),
            'exclude' => $ids( $rules['exclude'] ?? [] ),
        ];
        foreach ( (array) ( $rules['types'] ?? [] ) as $type => $type_rules ) {
            $type = sanitize_key( $type );
            if ( '' === $type || 'post' === $type || ! is_array( $type_rules ) ) {
                continue;
            }
            $type_clean = [
                'include' => $ids( $type_rules['include'] ?? [] ),
                'exclude' => $ids( $type_rules['exclude'] ?? [] ),
            ];
            if ( $type_clean['include'] || $type_clean['exclude'] ) {
                $clean['types'][ $type ] = $type_clean;
            }
        }
        return $clean;
    }

    /**
     * Category rules that apply to one content type.
     *
     * @param array  $rules     Account category rules.
     * @param string $post_type
     * @return array{include:int[],exclude:int[]}
     */
    public static function get_category_rules_for_type( $rules, $post_type ) {
        $type_rules = 'post' === $post_type ? ( $rules ?? [] ) : ( $rules['types'][ $post_type ] ?? [] );
        return [
            'include' => array_map( 'intval', $type_rules['include'] ?? [] ),
            'exclude' => array_map( 'intval', $type_rules['exclude'] ?? [] ),
        ];
    }

    /**
     * Build an account's category rules from the settings form.
     * The form only shows the syndicated types that have categories: rules of
     * the other types are kept as they were, so unticking a type loses nothing.
     *
     * @param mixed    $posted         bluesky_category_rules[account] from the form, keyed by type.
     * @param array    $existing       Current rules of the account.
     * @param string[] $rendered_types Types shown in the form.
     * @return array
     */
    public static function category_rules_from_form( $posted, $existing, $rendered_types ) {
        $posted = is_array( $posted ) ? $posted : [];
        $rules  = self::sanitize_category_rules( $existing );

        foreach ( $rendered_types as $type ) {
            $type_rules = isset( $posted[ $type ] ) && is_array( $posted[ $type ] ) ? $posted[ $type ] : [];
            $type_rules = [
                'include' => $type_rules['include'] ?? [],
                'exclude' => $type_rules['exclude'] ?? [],
            ];
            if ( 'post' === $type ) {
                $rules['include'] = $type_rules['include'];
                $rules['exclude'] = $type_rules['exclude'];
            } else {
                $rules['types'][ $type ] = $type_rules;
            }
        }
        return self::sanitize_category_rules( $rules );
    }

    /**
     * Syndicated content types that have category-like taxonomies,
     * i.e. the ones shown in the Category Rules section.
     *
     * @return string[]
     */
    public static function get_rule_post_types() {
        return array_values( array_filter( self::get_syndication_post_types(), function ( $type ) {
            return post_type_exists( $type ) && self::get_rule_taxonomies( $type );
        } ) );
    }

    /**
     * Normalize a Bluesky handle input.
     * If the value is an email address, return it as-is (Bluesky accepts email login).
     * If it contains a dot, assume it's a full handle.
     * Otherwise, append .bsky.social (user likely typed just the username part).
     *
     * @param string $handle Raw handle input
     * @return string Normalized handle
     */
    public static function normalize_handle( $handle ) {
        // People often paste their handle as displayed in the app: "@user.bsky.social".
        $handle = ltrim( trim( $handle ), '@' );
        if ( empty( $handle ) ) {
            return '';
        }
        // Email address — return as-is
        if ( filter_var( $handle, FILTER_VALIDATE_EMAIL ) ) {
            return $handle;
        }
        // Already a full handle (contains a dot) — return as-is
        if ( strpos( $handle, '.' ) !== false ) {
            return $handle;
        }
        // Bare username — append .bsky.social
        return $handle . '.bsky.social';
    }

    /**
     * Clear all cached data for a specific account
     *
     * @param string $account_id Account UUID to clear cache for
     * @return void
     */
    public function clear_account_cache($account_id) {
        global $wpdb;
        $prefix = BLUESKY_PLUGIN_TRANSIENT . '-';
        // Delete all transients containing this account_id
        $wpdb->query($wpdb->prepare(
            "DELETE FROM {$wpdb->options} WHERE option_name LIKE %s",
            '%' . $wpdb->esc_like($prefix . '%' . $account_id) . '%'
        ));
    }

    /**
     * Read a post meta that holds a list or map, whatever its storage form.
     *
     * Syndication metas are written as JSON strings; older or third-party
     * writes may have stored a native array, which get_post_meta() already
     * unserializes. Strings are only ever JSON-decoded, never unserialized
     * (object injection). Callers always get an array, so count()/foreach
     * cannot fatal.
     *
     * @param int    $post_id Post ID
     * @param string $key     Meta key
     * @return array Decoded value, or an empty array
     */
    public static function get_post_meta_array($post_id, $key) {
        $value = get_post_meta($post_id, $key, true);

        if (is_string($value) && $value !== '') {
            $decoded = json_decode($value, true);
            $value = is_array($decoded) ? $decoded : [];
        }

        return is_array($value) ? $value : [];
    }

    /**
     * Convert Unix timestamp to human-readable "X ago" format
     *
     * @param int $timestamp Unix timestamp
     * @return string Human-readable time difference
     */
    public static function time_ago($timestamp) {
        if (empty($timestamp) || !is_numeric($timestamp)) {
            return '';
        }
        return human_time_diff($timestamp, time());
    }

    /**
     * Check if cache is fresh (freshness marker exists)
     *
     * @param string $cache_key Cache transient key
     * @return bool True if cache is fresh, false if stale
     */
    public static function is_cache_fresh($cache_key) {
        $freshness_key = $cache_key . '_fresh';
        $fresh_marker = get_transient($freshness_key);
        return false !== $fresh_marker;
    }

    /**
     * Schedule cache refresh via Action Scheduler if not already scheduled
     *
     * @param string $cache_key Cache transient key
     * @param string $account_id Account UUID
     * @param array $params Fetch parameters
     * @return void
     */
    public static function schedule_cache_refresh($cache_key, $account_id, $params) {
        // Check if already refreshing
        $refreshing_key = $cache_key . '_refreshing';
        if (false !== get_transient($refreshing_key)) {
            return; // Already scheduled
        }

        // Set refreshing lock (5 minutes)
        set_transient($refreshing_key, time(), 300);

        // Schedule refresh job if Action Scheduler is available
        if (function_exists('as_schedule_single_action')) {
            as_schedule_single_action(
                time(),
                'bluesky_refresh_cache',
                [
                    'cache_key' => $cache_key,
                    'account_id' => $account_id,
                    'params' => $params,
                ],
                'bluesky-cache-refresh'
            );
        }
    }
}
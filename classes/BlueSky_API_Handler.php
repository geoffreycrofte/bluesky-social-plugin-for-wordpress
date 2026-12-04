<?php
// Prevent direct access to the plugin
if (!defined("ABSPATH")) {
    exit();
}

class BlueSky_API_Handler
{
    /**
     * Base URL for BlueSky API
     * @var string
     */
    private $bluesky_api_url = BlueSky_PDS_Resolver::DEFAULT_SERVICE . "/xrpc/";

    /**
     * Server hosting the account (PDS), found at sign-in; null = default (bsky.social)
     * @var string|null
     */
    private $service = null;

    /**
     * Plugin options
     * @var array
     */
    private $options;

    /**
     * Authenticated user's DID (Decentralized Identifier)
     * @var string|null
     */
    private $did = null;

    /**
     * Access token for authenticated requests
     * @var string|null
     */
    private $access_token = null;

    /**
     * Last authentication error details
     * @var array|null
     */
    private $last_auth_error = null;

    /**
     * Account ID for multi-account transient scoping
     * @var string|null
     */
    private $account_id = null;

    /**
     * Circuit breaker instance for this account
     * @var BlueSky_Circuit_Breaker|null
     */
    private $circuit_breaker = null;

    /**
     * Rate limiter instance (shared across accounts)
     * @var BlueSky_Rate_Limiter
     */
    private $rate_limiter;

    /**
     * Constructor
     * @param array $options Plugin settings
     */
    public function __construct($options)
    {
        $this->options = $options;
        $this->rate_limiter = new BlueSky_Rate_Limiter();

        // Register background refresh hook (only once)
        static $hooks_registered = false;
        if (!$hooks_registered) {
            add_action('bluesky_refresh_cache', [__CLASS__, 'background_refresh_cache'], 10, 1);
            $hooks_registered = true;
        }
    }

    /**
     * Factory method to create an API handler for a specific account
     *
     * @param array $account Account array from BlueSky_Account_Manager
     * @return BlueSky_API_Handler Configured API handler instance
     */
    public static function create_for_account($account)
    {
        // Build minimal options array that the API handler needs
        $options = [
            'handle' => $account['handle'],
            'app_password' => $account['app_password'] // Already encrypted in storage
        ];

        $instance = new self($options);
        // Set account_id so transient keys are scoped per-account
        $instance->account_id = $account['id'] ?? null;
        return $instance;
    }

    /**
     * Get circuit breaker instance (lazy initialization)
     *
     * @return BlueSky_Circuit_Breaker|null Circuit breaker instance or null if no account_id
     */
    private function get_circuit_breaker()
    {
        if ($this->account_id && null === $this->circuit_breaker) {
            $this->circuit_breaker = new BlueSky_Circuit_Breaker($this->account_id);
        }
        return $this->circuit_breaker;
    }

    /**
     * Get stale cache data (data cached with extended TTL)
     *
     * @param string $cache_key Transient key
     * @return mixed|false Cached data or false if not found
     */
    private function get_stale_cache($cache_key)
    {
        return get_transient($cache_key);
    }

    /**
     * Authenticate the user by creating and storing an access and refresh jwt.
     *
     * @param mixed $force Wether or not to force the refresh token creation.
     * @return bool
     */
    public function authenticate($force = false)
    {
        $this->last_auth_error = null;

        // Check if credentials are set
        if (
            !isset($this->options["handle"]) ||
            !isset($this->options["app_password"])
        ) {
            $this->last_auth_error = [
                "code" => "MissingCredentials",
                "message" => "Handle or app password is not configured.",
                "status" => 0,
            ];
            return false;
        }

        $helpers = new BlueSky_Helpers();
        $access_tkey = $helpers->get_access_token_transient_key($this->account_id);
        $refresh_tkey = $helpers->get_refresh_token_transient_key($this->account_id);
        $did_tkey = $helpers->get_did_transient_key($this->account_id);
        $service_tkey = $helpers->get_service_transient_key($this->account_id);
        $identifier = BlueSky_Helpers::normalize_handle(
            (string) $this->options["handle"],
        );

        // Tokens belong to the server that issued them: talk to that one
        $this->use_service($this->get_session_service($service_tkey, $identifier));

        // Retrieve saved tokens from transients
        $access_token = get_transient($access_tkey);
        $refresh_token = get_transient($refresh_tkey);
        $did = get_transient($did_tkey);

        // If an access token exists and hasn't expired, use it
        if ($access_token && !$force) {
            $this->access_token = $access_token;
            $this->did = $did;
            return true;
        }

        // Check if refresh token exists to renew the access token
        if ($refresh_token && !$force) {
            // The refresh token goes in the header only: refreshSession takes
            // no body, and some servers refuse one ("A request body was
            // provided when none was expected").
            $response = wp_safe_remote_post(
                $this->bluesky_api_url . "com.atproto.server.refreshSession",
                [
                    "timeout" => 15,
                    "headers" => [
                        "Authorization" => "Bearer " . $refresh_token,
                    ],
                ],
            );

            if (is_wp_error($response)) {
                $this->last_auth_error = [
                    "code" => "NetworkError",
                    "message" => $response->get_error_message(),
                    "status" => 0,
                ];
                return false;
            }

            $body = json_decode(wp_remote_retrieve_body($response), true);

            if (
                isset($body["accessJwt"]) &&
                isset($body["refreshJwt"]) &&
                isset($body["did"])
            ) {
                // Save new tokens, the access token last (see below)
                set_transient($did_tkey, $body["did"]);
                set_transient(
                    $refresh_tkey,
                    $body["refreshJwt"],
                    WEEK_IN_SECONDS,
                );
                set_transient(
                    $access_tkey,
                    $body["accessJwt"],
                    HOUR_IN_SECONDS,
                );

                $this->access_token = $body["accessJwt"];
                $this->did = $body["did"];
                return true;
            }

            // Force re-authentication if refresh token is invalid
            delete_transient($refresh_tkey);
            delete_transient($access_tkey);
            delete_transient($did_tkey);

            return $this->authenticate($force);
        }

        // No valid tokens, or forced authentication: full sign-in.
        //
        // A failed sign-in is costly for the user: with an account password,
        // Bluesky e-mails a 2FA code on every attempt, and createSession has a
        // strict rate limit (per 5 minutes and per day). So known-bad
        // credentials are not retried for a while, and only one request signs
        // in at a time (a page load fires several AJAX calls in parallel).
        $credentials_hash = hash(
            "sha256",
            $identifier . "|" . $this->options["app_password"],
        );
        $failure_key = $helpers->get_auth_failure_transient_key($this->account_id);
        $lock = $helpers->get_auth_lock_option_name($this->account_id);

        if (!$force && $this->load_auth_failure($failure_key, $credentials_hash)) {
            return false;
        }

        if (!$this->acquire_auth_lock($lock)) {
            return $this->wait_for_parallel_auth(
                $lock,
                $access_tkey,
                $did_tkey,
                $failure_key,
                $credentials_hash,
                $service_tkey,
                $identifier,
            );
        }

        try {
            $password = $helpers->bluesky_decrypt($this->options["app_password"]);

            // Sign in on the server hosting the account (Bluesky or another
            // AT Protocol provider). Unknown for an e-mail address: keep the
            // last known server, or Bluesky's.
            $this->use_service(
                BlueSky_PDS_Resolver::resolve_service($identifier) ?: $this->service,
            );
            $response = self::request_session($this->service, $identifier, $password);

            if (is_wp_error($response)) {
                $this->last_auth_error = [
                    "code" => "NetworkError",
                    "message" => $response->get_error_message(),
                    "status" => 0,
                ];
                $this->store_auth_failure($failure_key, $credentials_hash);
                return false;
            }

            $http_status = wp_remote_retrieve_response_code($response);
            $body = json_decode(wp_remote_retrieve_body($response), true);

            if (
                isset($body["did"]) &&
                isset($body["accessJwt"]) &&
                isset($body["refreshJwt"])
            ) {
                // Save the session. The access token goes last: a parallel
                // request (wait_for_parallel_auth) uses the session as soon as
                // it sees the token, so its server and DID must already be set,
                // or the token would be sent to the wrong server.
                set_transient($service_tkey, [
                    "identifier" => $identifier,
                    "url" => $this->service ?: BlueSky_PDS_Resolver::DEFAULT_SERVICE,
                ]);
                set_transient($did_tkey, $body["did"]);
                set_transient($refresh_tkey, $body["refreshJwt"], WEEK_IN_SECONDS);
                set_transient($access_tkey, $body["accessJwt"], HOUR_IN_SECONDS);
                delete_transient($failure_key);

                $this->did = $body["did"];
                $this->access_token = $body["accessJwt"];
                return true;
            }

            // Capture error details from the API response
            $this->last_auth_error = [
                "code" => $body["error"] ?? "UnknownError",
                "message" => $body["message"] ?? "",
                "status" => $http_status,
            ];

            // Add rate limit info if available. Only keep a reset time that
            // is still ahead: a past one would tell the user to retry now.
            $ratelimit_remaining = wp_remote_retrieve_header(
                $response,
                "ratelimit-remaining",
            );
            if ($ratelimit_remaining !== "") {
                $this->last_auth_error["ratelimit_remaining"] =
                    $ratelimit_remaining;
                $reset = (int) wp_remote_retrieve_header($response, "ratelimit-reset");
                if ($reset > time()) {
                    $this->last_auth_error["ratelimit_reset"] = $reset;
                }
            }

            $this->store_auth_failure($failure_key, $credentials_hash);
            return false;
        } finally {
            $this->release_auth_lock($lock);
        }
    }

    /**
     * Send the next requests to this server (null: Bluesky's).
     *
     * @param string|null $service Server URL, already checked
     * @return void
     */
    private function use_service($service)
    {
        $this->service = $service ?: null;
        $this->bluesky_api_url = BlueSky_PDS_Resolver::xrpc_url($this->service);
    }

    /**
     * Server of the current session, when it was opened with this identifier.
     *
     * @param string $service_tkey Session server transient key
     * @param string $identifier Normalized handle or e-mail
     * @return string|null
     */
    private function get_session_service($service_tkey, $identifier)
    {
        $service = get_transient($service_tkey);
        if (!is_array($service) || ($service["identifier"] ?? "") !== $identifier) {
            return null;
        }
        return BlueSky_PDS_Resolver::sanitize_service_url($service["url"] ?? null);
    }

    /**
     * Open a session (com.atproto.server.createSession) on a server.
     *
     * @param string|null $service Server URL (null: Bluesky's)
     * @param string $identifier Handle or e-mail
     * @param string $password App password
     * @return array|WP_Error HTTP response
     */
    public static function request_session($service, $identifier, $password)
    {
        return wp_safe_remote_post(
            BlueSky_PDS_Resolver::xrpc_url($service) . "com.atproto.server.createSession",
            [
                "timeout" => 15,
                "body" => wp_json_encode([
                    "identifier" => $identifier,
                    "password" => $password,
                ]),
                "headers" => [
                    "Content-Type" => "application/json",
                ],
            ],
        );
    }

    /**
     * Restore a remembered sign-in failure for these credentials.
     *
     * @param string $failure_key Failure transient key
     * @param string $credentials_hash Hash of the current identifier and stored password
     * @return bool True when a failure is remembered (last_auth_error is set)
     */
    private function load_auth_failure($failure_key, $credentials_hash)
    {
        $failure = $this->read_fresh_transient($failure_key);
        if (
            !is_array($failure) ||
            !isset($failure["hash"], $failure["error"]) ||
            !hash_equals($failure["hash"], $credentials_hash)
        ) {
            return false;
        }
        $this->last_auth_error = $failure["error"];
        return true;
    }

    /**
     * Remember the current sign-in failure so it is not retried right away.
     *
     * Saving new credentials changes the hash, so a corrected password is
     * tried immediately.
     *
     * @param string $failure_key Failure transient key
     * @param string $credentials_hash Hash of the identifier and stored password
     */
    private function store_auth_failure($failure_key, $credentials_hash)
    {
        $error = $this->last_auth_error;
        $status = (int) ($error["status"] ?? 0);

        if ($status === 429 || ($error["code"] ?? "") === "RateLimitExceeded") {
            $reset = (int) ($error["ratelimit_reset"] ?? 0);
            $ttl = $reset > time()
                ? min($reset - time() + 5, DAY_IN_SECONDS)
                : 15 * MINUTE_IN_SECONDS;
        } elseif ($status === 0 || $status >= 500) {
            // Network or server trouble: likely transient, retry soon.
            $ttl = MINUTE_IN_SECONDS;
        } else {
            // Wrong credentials, 2FA required, suspended account...
            $ttl = 15 * MINUTE_IN_SECONDS;
        }

        set_transient(
            $failure_key,
            ["hash" => $credentials_hash, "error" => $error],
            $ttl,
        );
    }

    /**
     * Take the "sign-in in progress" lock. INSERT IGNORE is atomic on the
     * options table's unique key (add_option() is not: it upserts).
     *
     * @param string $lock Option name
     * @return bool True when this request holds the lock
     */
    private function acquire_auth_lock($lock)
    {
        global $wpdb;

        if ($this->insert_auth_lock($lock)) {
            return true;
        }

        // A lock older than the request timeout belongs to a dead request.
        $started = (int) $wpdb->get_var(
            $wpdb->prepare(
                "SELECT option_value FROM {$wpdb->options} WHERE option_name = %s",
                $lock,
            ),
        );
        if ($started && time() - $started < 30) {
            return false;
        }
        $this->release_auth_lock($lock);
        return $this->insert_auth_lock($lock);
    }

    /**
     * Insert the lock row if absent.
     *
     * @param string $lock Option name
     * @return bool True when the row was inserted by this request
     */
    private function insert_auth_lock($lock)
    {
        global $wpdb;

        return (bool) $wpdb->query(
            $wpdb->prepare(
                "INSERT IGNORE INTO {$wpdb->options} (option_name, option_value, autoload) VALUES (%s, %s, 'no')",
                $lock,
                (string) time(),
            ),
        );
    }

    /**
     * Release the "sign-in in progress" lock.
     *
     * @param string $lock Option name
     */
    private function release_auth_lock($lock)
    {
        global $wpdb;

        $wpdb->delete($wpdb->options, ["option_name" => $lock]);
    }

    /**
     * Another request is signing in: wait for its outcome instead of sending
     * a second sign-in (and a second 2FA e-mail).
     *
     * @return bool True when the other request obtained a session
     */
    private function wait_for_parallel_auth(
        $lock,
        $access_tkey,
        $did_tkey,
        $failure_key,
        $credentials_hash,
        $service_tkey,
        $identifier
    ) {
        global $wpdb;

        $deadline = microtime(true) + 10;
        while (microtime(true) < $deadline) {
            usleep(250000);

            $access_token = $this->read_fresh_transient($access_tkey);
            if ($access_token) {
                $this->access_token = $access_token;
                $this->did = $this->read_fresh_transient($did_tkey);
                $service = $this->read_fresh_transient($service_tkey);
                $this->use_service(
                    is_array($service) && ($service["identifier"] ?? "") === $identifier
                        ? ($service["url"] ?? null)
                        : null,
                );
                return true;
            }
            if ($this->load_auth_failure($failure_key, $credentials_hash)) {
                return false;
            }
            $held = $wpdb->get_var(
                $wpdb->prepare(
                    "SELECT 1 FROM {$wpdb->options} WHERE option_name = %s",
                    $lock,
                ),
            );
            if (!$held) {
                break;
            }
        }

        $this->last_auth_error = [
            "code" => "AuthInProgress",
            "message" => "Another request is signing in to Bluesky. Please try again in a moment.",
            "status" => 0,
        ];
        return false;
    }

    /**
     * Read a transient bypassing this request's in-memory option cache, so a
     * value written meanwhile by another request is seen.
     *
     * @param string $key Transient key
     * @return mixed
     */
    private function read_fresh_transient($key)
    {
        if (wp_using_ext_object_cache()) {
            return wp_cache_get($key, "transient", true);
        }
        wp_cache_delete("_transient_" . $key, "options");
        wp_cache_delete("_transient_timeout_" . $key, "options");
        wp_cache_delete("notoptions", "options");
        wp_cache_delete("alloptions", "options");
        return get_transient($key);
    }

    /**
     * Errors meaning the server refused the access token itself.
     */
    const REJECTED_TOKEN_ERRORS = ["InvalidToken", "ExpiredToken"];

    /**
     * Authenticated GET on an XRPC method of the session's server.
     *
     * Call authenticate() first. When the server refuses the token, the
     * session is renewed once and the request sent again: the token may have
     * been read while another request was replacing it.
     *
     * @param string $method XRPC method, e.g. app.bsky.actor.getProfile
     * @param array $query Query parameters
     * @return array|WP_Error HTTP response
     */
    private function xrpc_get($method, $query)
    {
        $response = $this->send_xrpc_get($method, $query);

        if (!$this->is_rejected_token($response)) {
            return $response;
        }

        $helpers = new BlueSky_Helpers();
        $access_tkey = $helpers->get_access_token_transient_key($this->account_id);

        // Drop the refused token, unless another request already replaced it
        if ($this->read_fresh_transient($access_tkey) === $this->access_token) {
            delete_transient($access_tkey);
        }

        if (!$this->authenticate()) {
            return $response;
        }

        return $this->send_xrpc_get($method, $query);
    }

    /**
     * Send one authenticated GET with the current token and server.
     *
     * @param string $method XRPC method
     * @param array $query Query parameters
     * @return array|WP_Error HTTP response
     */
    private function send_xrpc_get($method, $query)
    {
        return wp_safe_remote_get($this->bluesky_api_url . $method, [
            "timeout" => 15,
            "headers" => [
                "Authorization" => "Bearer " . $this->access_token,
            ],
            "body" => $query,
        ]);
    }

    /**
     * Whether the server refused the access token of this response.
     *
     * @param array|WP_Error $response HTTP response
     * @return bool
     */
    private function is_rejected_token($response)
    {
        if (is_wp_error($response)) {
            return false;
        }
        $status = (int) wp_remote_retrieve_response_code($response);
        if ($status !== 400 && $status !== 401) {
            return false;
        }
        $body = json_decode(wp_remote_retrieve_body($response), true);
        return is_array($body) &&
            in_array($body["error"] ?? "", self::REJECTED_TOKEN_ERRORS, true);
    }

    /**
     * Get the last authentication error details
     *
     * @return array|null Error array with 'code', 'message', 'status' keys, or null if no error
     */
    public function get_last_auth_error()
    {
        return $this->last_auth_error;
    }

    /**
     * Destroy the refresh token and its recordings in database to logout the user.
     *
     * @return bool
     */
    public function logout()
    {
        $helpers = new BlueSky_Helpers();
        try {
            // clean the transient of the jwt
            $this->cleanup_session_data($helpers);
            // clean cached content (profile, posts) so stale data isn't served
            $this->cleanup_content_transients($helpers);
            // clean the handle and app_password options
            $this->cleanup_login_options();
            // done.
            return true;
        } catch (Exception $e) {
            error_log("Bluesky Exception during logout: " . $e->getMessage());
            return false;
        }
    }

    /**
     * Clean the session information
     *
     * @param mixed $helpers
     * @param mixed $access_tkey
     * @return void
     */
    private function cleanup_session_data($helpers)
    {
        delete_transient($helpers->get_access_token_transient_key());
        delete_transient($helpers->get_refresh_token_transient_key());
        delete_transient($helpers->get_did_transient_key());
        delete_transient($helpers->get_service_transient_key($this->account_id));
        delete_transient($helpers->get_auth_failure_transient_key($this->account_id));

        $this->access_token = null;
        $this->did = null;
    }

    /**
     * Clean the login and password options
     *
     * @return void
     */
    private function cleanup_login_options()
    {
        $options = $this->options;
        unset($options["handle"]);
        unset($options["app_password"]);

        update_option(BLUESKY_PLUGIN_OPTIONS, $options);
        $this->options = $options; // shoudn't be necessary, but just in case.
    }

    /**
     * Clear cached content transients (profile and all posts variants)
     *
     * @param BlueSky_Helpers $helpers
     * @return void
     */
    private function cleanup_content_transients($helpers)
    {
        delete_transient($helpers->get_profile_transient_key());

        global $wpdb;
        $prefix = BLUESKY_PLUGIN_TRANSIENT . '-posts-';
        $wpdb->query(
            $wpdb->prepare(
                "DELETE FROM {$wpdb->options}
                 WHERE option_name LIKE %s
                 OR option_name LIKE %s",
                '_transient_' . $wpdb->esc_like($prefix) . '%',
                '_transient_timeout_' . $wpdb->esc_like($prefix) . '%',
            ),
        );
    }

    /**
     * Number of feed entries fetched when the posts need filtering, or for
     * the "Load more" pool (100 is the API maximum).
     */
    const FEED_POOL_SIZE = 100;

    /**
     * Fetch posts from BlueSky feed
     * @param int $limit Number of posts to fetch (default 10)
     * @return array|false Processed posts or false on failure
     */
    public function fetch_bluesky_posts(
        $limit = 10,
        $no_replies = true,
        $no_reposts = true,
    ) {
        $helpers = new BlueSky_Helpers();
        $no_replies = $no_replies ?? ($this->options["no_replies"] ?? true);
        $no_reposts = $no_reposts ?? ($this->options["no_reposts"] ?? true);
        $max_posts = max(1, min(10, intval($limit)));

        return $this->get_author_feed(
            $helpers->get_posts_transient_key(
                $this->account_id,
                $limit,
                $no_replies,
                $no_reposts,
            ),
            [
                'account_id' => $this->account_id,
                'limit' => $limit,
                'no_replies' => $no_replies,
                'no_reposts' => $no_reposts,
            ],
            // Fetch more entries when filtering, so $limit posts remain.
            $no_replies || $no_reposts ? self::FEED_POOL_SIZE : $max_posts,
            $no_replies,
            $no_reposts,
            function ($posts) use ($max_posts) {
                return $this->sort_posts_by_date(
                    array_slice($posts, 0, $max_posts),
                );
            },
        );
    }

    /**
     * Fetch the posts that follow the ones already displayed ("Load more").
     *
     * The feed is kept in Bluesky's order and resumed right after the
     * furthest displayed post, so a new post published meanwhile, or a
     * repost of an old post, neither duplicates nor skips entries.
     *
     * @param string[] $shown_urls URLs of the posts already displayed
     * @param int $limit Number of posts to return (1-10)
     * @param bool $no_replies Hide replies
     * @param bool $no_reposts Hide reposts
     * @return array{posts: array, has_more: bool}|false
     */
    public function fetch_bluesky_posts_after(
        $shown_urls,
        $limit,
        $no_replies,
        $no_reposts,
    ) {
        $helpers = new BlueSky_Helpers();
        $pool = $this->get_author_feed(
            $helpers->get_posts_transient_key(
                $this->account_id,
                "pool",
                $no_replies,
                $no_reposts,
            ),
            [
                'account_id' => $this->account_id,
                'limit' => 'pool',
                'no_replies' => $no_replies,
                'no_reposts' => $no_reposts,
            ],
            self::FEED_POOL_SIZE,
            $no_replies,
            $no_reposts,
            null,
        );
        if ($pool === false) {
            return false;
        }

        $shown = array_flip(array_filter((array) $shown_urls, "is_string"));
        $start = 0;
        foreach ($pool as $index => $post) {
            if (isset($post["url"], $shown[$post["url"]])) {
                $start = $index + 1;
            }
        }
        // None of the displayed posts is in the feed any more: resume after
        // as many posts as are displayed.
        if ($start === 0 && $shown) {
            $start = min(count($shown), count($pool));
        }

        $limit = max(1, min(10, intval($limit)));
        return [
            "posts" => $this->sort_posts_by_date(
                array_slice($pool, $start, $limit),
            ),
            "has_more" => $start + $limit < count($pool),
        ];
    }

    /**
     * Sort processed posts, most recent first.
     * @param array $posts Processed posts
     * @return array
     */
    private function sort_posts_by_date($posts)
    {
        usort($posts, function ($a, $b) {
            return strtotime($b["created_at"]) - strtotime($a["created_at"]);
        });
        return $posts;
    }

    /**
     * Fetch, filter and process the author feed, with request cache,
     * transient cache (stale-while-revalidate), circuit breaker and rate
     * limiter.
     *
     * @param string $cache_key Transient key
     * @param array $request_cache_params Request-cache key parts
     * @param int $api_limit Number of feed entries to request
     * @param bool $no_replies Hide replies
     * @param bool $no_reposts Hide reposts
     * @param callable|null $shape Turns the processed feed (Bluesky order) into
     *                             the cached value; null keeps it as is
     * @return array|false
     */
    private function get_author_feed(
        $cache_key,
        $request_cache_params,
        $api_limit,
        $no_replies,
        $no_reposts,
        $shape,
    ) {
        // Get cache duration from options (default 10 minutes / 600 seconds)
        $cache_duration = $this->options["cache_duration"]["total_seconds"] ?? 600;

        // 1. REQUEST CACHE CHECK (first layer - zero DB queries)
        $request_cache_key = BlueSky_Request_Cache::build_key('posts', $request_cache_params);

        if (BlueSky_Request_Cache::has($request_cache_key)) {
            return BlueSky_Request_Cache::get($request_cache_key);
        }

        // 2. TRANSIENT CACHE CHECK (second layer - database)
        $freshness_key = $cache_key . '_fresh';

        // Skip cache if duration is 0
        if ($cache_duration > 0) {
            $cached_posts = get_transient($cache_key);
            if ($cached_posts !== false) {
                // Store in request cache for subsequent calls
                BlueSky_Request_Cache::set($request_cache_key, $cached_posts);
                return $cached_posts;
            }
        }

        // 3. CIRCUIT BREAKER CHECK (before API call)
        $circuit_breaker = $this->get_circuit_breaker();
        if ($circuit_breaker && !$circuit_breaker->is_available()) {
            // Circuit is open - return stale cached data if available
            $stale_data = $this->get_stale_cache($cache_key);
            if ($stale_data !== false) {
                BlueSky_Request_Cache::set($request_cache_key, $stale_data);
                return $stale_data;
            }
            return false;
        }

        // 4. RATE LIMITER CHECK (before API call)
        $account_id_for_limiter = $this->account_id ?? 'default';
        if ($this->rate_limiter->is_rate_limited($account_id_for_limiter)) {
            // Rate limited - return stale cached data if available
            $stale_data = $this->get_stale_cache($cache_key);
            if ($stale_data !== false) {
                BlueSky_Request_Cache::set($request_cache_key, $stale_data);
                return $stale_data;
            }
            return false;
        }

        // Ensure authentication
        if (!$this->authenticate()) {
            return false;
        }

        // 5. MAKE API CALL
        $response = $this->xrpc_get("app.bsky.feed.getAuthorFeed", [
            "actor" => $this->did,
            "limit" => max(1, min(self::FEED_POOL_SIZE, intval($api_limit))),
        ]);

        // 6. RATE LIMITER ON RESPONSE (check for 429)
        if ($this->rate_limiter->check_rate_limit($response, $account_id_for_limiter)) {
            // Got rate limited - return stale cached data if available
            if ($circuit_breaker) {
                $circuit_breaker->record_failure();
            }
            $stale_data = $this->get_stale_cache($cache_key);
            if ($stale_data !== false) {
                BlueSky_Request_Cache::set($request_cache_key, $stale_data);
                return $stale_data;
            }
            return false;
        }

        if (is_wp_error($response)) {
            // 7. CIRCUIT BREAKER ON FAILURE
            if ($circuit_breaker) {
                $circuit_breaker->record_failure();
            }
            return false;
        }

        $raw_posts = json_decode(wp_remote_retrieve_body($response), true);

        if (!isset($raw_posts["feed"])) {
            if ($circuit_breaker) {
                $circuit_breaker->record_failure();
            }
            return false;
        }

        $filteredFeed = array_filter($raw_posts["feed"], function ($entry) use (
            $no_replies,
            $no_reposts,
        ) {
            if (!isset($entry["post"])) {
                return false;
            }

            $post = $entry["post"];

            // Filter out replies (check if 'reply' key exists in record)
            if (isset($post["record"]["reply"]) && $no_replies) {
                return false;
            }

            // Filter out reposts (check if 'reason' key exists and is a repost)
            if (
                isset($entry["reason"]) &&
                $entry["reason"]['$type'] ===
                    "app.bsky.feed.defs#reasonRepost" &&
                $no_reposts
            ) {
                return false;
            }

            return true; // Keep original posts
        });

        // Process and normalize posts, in Bluesky's feed order
        $processed_posts = $this->process_posts(array_values($filteredFeed));
        if ($shape !== null) {
            $processed_posts = $shape($processed_posts);
        }

        // 7. CIRCUIT BREAKER ON SUCCESS
        if ($circuit_breaker) {
            $circuit_breaker->record_success();
        }

        // 8. STORE IN CACHES
        if ($cache_duration > 0) {
            // Store in transient with extended TTL (2x) for stale-while-revalidate
            set_transient($cache_key, $processed_posts, $cache_duration * 2);
            // Set freshness marker with normal TTL
            set_transient($freshness_key, time(), $cache_duration);
        }

        // Store in request cache
        BlueSky_Request_Cache::set($request_cache_key, $processed_posts);

        return $processed_posts;
    }

    /**
     * Cached profile, or false. A cached value that is not a profile (an
     * error response stored by an earlier version) is deleted.
     *
     * @param string $cache_key Profile transient key
     * @return array|false
     */
    public static function get_cached_profile($cache_key)
    {
        $cached = get_transient($cache_key);
        if ($cached === false) {
            return false;
        }
        if (!BlueSky_Helpers::is_profile($cached)) {
            delete_transient($cache_key);
            delete_transient($cache_key . '_fresh');
            return false;
        }
        return $cached;
    }

    /**
     * Fetch BlueSky profile
     * @return array|false Profile data or false on failure
     */
    public function get_bluesky_profile()
    {
        $helpers = new BlueSky_Helpers();

        // Get cache duration from options (default 10 minutes / 600 seconds)
        $cache_duration = $this->options["cache_duration"]["total_seconds"] ?? 600;

        // 1. REQUEST CACHE CHECK (first layer - zero DB queries)
        $request_cache_key = BlueSky_Request_Cache::build_key('profile', [
            'account_id' => $this->account_id,
        ]);

        if (BlueSky_Request_Cache::has($request_cache_key)) {
            return BlueSky_Request_Cache::get($request_cache_key);
        }

        // 2. TRANSIENT CACHE CHECK (second layer - database)
        $cache_key = $helpers->get_profile_transient_key($this->account_id);
        $freshness_key = $cache_key . '_fresh';

        // Also drops a cached error, so the stale fallbacks below never serve one
        $cached_profile = self::get_cached_profile($cache_key);

        // Skip cache if duration is 0
        if ($cache_duration > 0) {
            if ($cached_profile !== false) {
                // Store in request cache for subsequent calls
                BlueSky_Request_Cache::set($request_cache_key, $cached_profile);
                return $cached_profile;
            }
        }

        // 3. CIRCUIT BREAKER CHECK (before API call)
        $circuit_breaker = $this->get_circuit_breaker();
        if ($circuit_breaker && !$circuit_breaker->is_available()) {
            // Circuit is open - return stale cached data if available
            $stale_data = $this->get_stale_cache($cache_key);
            if ($stale_data !== false) {
                BlueSky_Request_Cache::set($request_cache_key, $stale_data);
                return $stale_data;
            }
            return false;
        }

        // 4. RATE LIMITER CHECK (before API call)
        $account_id_for_limiter = $this->account_id ?? 'default';
        if ($this->rate_limiter->is_rate_limited($account_id_for_limiter)) {
            // Rate limited - return stale cached data if available
            $stale_data = $this->get_stale_cache($cache_key);
            if ($stale_data !== false) {
                BlueSky_Request_Cache::set($request_cache_key, $stale_data);
                return $stale_data;
            }
            return false;
        }

        if (!$this->authenticate()) {
            return false;
        }

        // 5. MAKE API CALL
        $response = $this->xrpc_get("app.bsky.actor.getProfile", [
            "actor" => $this->did,
        ]);

        // 6. RATE LIMITER ON RESPONSE (check for 429)
        if ($this->rate_limiter->check_rate_limit($response, $account_id_for_limiter)) {
            // Got rate limited - return stale cached data if available
            if ($circuit_breaker) {
                $circuit_breaker->record_failure();
            }
            $stale_data = $this->get_stale_cache($cache_key);
            if ($stale_data !== false) {
                BlueSky_Request_Cache::set($request_cache_key, $stale_data);
                return $stale_data;
            }
            return false;
        }

        if (is_wp_error($response)) {
            // 7. CIRCUIT BREAKER ON FAILURE
            if ($circuit_breaker) {
                $circuit_breaker->record_failure();
            }
            return false;
        }

        $decoded = json_decode(wp_remote_retrieve_body($response), true);

        // An error body ({"error": ...}) is not a profile: never cache it
        if (
            wp_remote_retrieve_response_code($response) !== 200 ||
            !BlueSky_Helpers::is_profile($decoded)
        ) {
            if ($circuit_breaker) {
                $circuit_breaker->record_failure();
            }
            return false;
        }

        // 7. CIRCUIT BREAKER ON SUCCESS
        if ($circuit_breaker) {
            $circuit_breaker->record_success();
        }

        // 8. STORE IN CACHES
        if ($cache_duration > 0) {
            // Store in transient with extended TTL (2x) for stale-while-revalidate
            set_transient($cache_key, $decoded, $cache_duration * 2);
            // Set freshness marker with normal TTL
            set_transient($freshness_key, time(), $cache_duration);
        }

        // Store in request cache
        BlueSky_Request_Cache::set($request_cache_key, $decoded);

        return $decoded;
    }

    /**
     * Image types Bluesky accepts as blobs.
     */
    const ALLOWED_IMAGE_MIME_TYPES = [
        "image/jpeg",
        "image/png",
        "image/gif",
        "image/webp",
    ];

    /**
     * Maximum image size read before upload (bytes).
     */
    const MAX_IMAGE_BYTES = 5242880; // 5 MB

    /**
     * Upload an image to Bluesky as a blob
     * @param string $image_url Absolute http(s) URL of the image
     * @return array|false Blob data on success, false on failure
     */
    private function upload_image_blob($image_url)
    {
        if (!$this->authenticate()) {
            return false;
        }

        $image = $this->load_image_for_upload($image_url);
        if ($image === false) {
            return false;
        }
        $image_data = $image["data"];
        $mime_type = $image["mime"];

        // Upload blob to Bluesky
        $response = wp_safe_remote_post(
            $this->bluesky_api_url . "com.atproto.repo.uploadBlob",
            [
                "timeout" => 30,
                "headers" => [
                    "Authorization" => "Bearer " . $this->access_token,
                    "Content-Type" => $mime_type,
                ],
                "body" => $image_data,
            ],
        );

        if (is_wp_error($response)) {
            return false;
        }

        $response_code = wp_remote_retrieve_response_code($response);
        if ($response_code !== 200) {
            return false;
        }

        $body = json_decode(wp_remote_retrieve_body($response), true);

        if (!isset($body["blob"])) {
            return false;
        }

        return $body["blob"];
    }

    /**
     * Load image bytes for upload, safely.
     *
     * The URL comes from post content (first <img> src), so it is untrusted:
     * - only absolute http(s) URLs are accepted, never filesystem paths;
     * - images under this site's uploads directory are read from disk,
     *   confined to that directory;
     * - other URLs go through wp_safe_remote_get(), which refuses private
     *   and loopback hosts, including after redirects;
     * - the bytes themselves must be an allowed image type.
     *
     * @param string $image_url Image URL
     * @return array{data:string,mime:string}|false
     */
    private function load_image_for_upload($image_url)
    {
        $image_url = is_string($image_url) ? trim($image_url) : "";
        if (
            $image_url === "" ||
            !wp_http_validate_url($image_url) ||
            !in_array(
                strtolower((string) wp_parse_url($image_url, PHP_URL_SCHEME)),
                ["http", "https"],
                true,
            )
        ) {
            return false;
        }

        $local_path = $this->resolve_uploads_path($image_url);
        if ($local_path !== false) {
            if (filesize($local_path) > self::MAX_IMAGE_BYTES) {
                return false;
            }
            $image_data = file_get_contents($local_path);
        } else {
            $response = wp_safe_remote_get($image_url, [
                "timeout" => 15,
                "redirection" => 3,
                "limit_response_size" => self::MAX_IMAGE_BYTES,
            ]);
            if (
                is_wp_error($response) ||
                wp_remote_retrieve_response_code($response) !== 200
            ) {
                return false;
            }
            $image_data = wp_remote_retrieve_body($response);
        }

        if (empty($image_data)) {
            return false;
        }

        // Trust the bytes, not the extension or the Content-Type header.
        $info = @getimagesizefromstring($image_data);
        $mime_type = is_array($info) && !empty($info["mime"]) ? $info["mime"] : "";
        if (!in_array($mime_type, self::ALLOWED_IMAGE_MIME_TYPES, true)) {
            return false;
        }

        return ["data" => $image_data, "mime" => $mime_type];
    }

    /**
     * Map a URL under this site's uploads directory to its file on disk.
     * @param string $image_url Absolute image URL
     * @return string|false Real path inside the uploads directory, or false
     */
    private function resolve_uploads_path($image_url)
    {
        $uploads = wp_get_upload_dir();
        if (!empty($uploads["error"]) || empty($uploads["basedir"])) {
            return false;
        }

        // Compare without scheme so http/https variants both match.
        $strip_scheme = function ($url) {
            return preg_replace("#^https?:#i", "", $url);
        };
        $base_url = trailingslashit($strip_scheme($uploads["baseurl"]));
        $url_path = $strip_scheme(strtok($image_url, "?#"));

        if (strpos($url_path, $base_url) !== 0) {
            return false;
        }

        $relative = rawurldecode(substr($url_path, strlen($base_url)));
        $base_dir = realpath($uploads["basedir"]);
        $real_path = realpath($uploads["basedir"] . "/" . $relative);

        if (
            $base_dir === false ||
            $real_path === false ||
            !is_file($real_path) ||
            strpos($real_path, $base_dir . DIRECTORY_SEPARATOR) !== 0
        ) {
            return false;
        }

        return $real_path;
    }

    /**
     * Syndicate a post to BlueSky with rich media
     * @param string $title Post title
     * @param string $permalink Post URL
     * @param string $excerpt Post excerpt (optional)
     * @param string $image_url Post thumbnail or first image URL (optional)
     * @return array|false Post information array on success, false on failure
     */
    public function syndicate_post_to_bluesky(
        $title,
        $permalink,
        $excerpt = "",
        $image_url = "",
    ) {
        // CIRCUIT BREAKER CHECK (before API call)
        $circuit_breaker = $this->get_circuit_breaker();
        if ($circuit_breaker && !$circuit_breaker->is_available()) {
            return false;
        }

        // RATE LIMITER CHECK (before API call)
        $account_id_for_limiter = $this->account_id ?? 'default';
        if ($this->rate_limiter->is_rate_limited($account_id_for_limiter)) {
            return false;
        }

        if (!$this->authenticate()) {
            return false;
        }

        // Bluesky character limit
        $char_limit = 300;

        // Build the post text respecting character limits
        // Format: Title + Excerpt (if space allows)
        $text = "";
        $title_trimmed = wp_trim_words($title, 20, "...");

        // Calculate space for URL (will be in card, but we'll add it to text too)
        $url_length = strlen($permalink);

        // Build text with title
        $text = $title_trimmed;

        // Add excerpt if there's space and it's provided
        if (!empty($excerpt)) {
            $excerpt_clean = wp_strip_all_tags($excerpt);
            $excerpt_clean = preg_replace("/\s+/", " ", $excerpt_clean); // Normalize whitespace

            // Calculate remaining space for excerpt
            // Account for: current text + newlines + URL + some buffer
            $space_for_excerpt = $char_limit - strlen($text) - $url_length - 10; // 10 for spacing and buffer

            if ($space_for_excerpt > 50) {
                // Only add excerpt if meaningful space available
                $excerpt_trimmed = mb_substr(
                    $excerpt_clean,
                    0,
                    $space_for_excerpt,
                );
                // Trim to last complete word
                $last_space = mb_strrpos($excerpt_trimmed, " ");
                if ($last_space !== false && $last_space > 30) {
                    $excerpt_trimmed = mb_substr(
                        $excerpt_trimmed,
                        0,
                        $last_space,
                    );
                }
                $excerpt_trimmed = trim($excerpt_trimmed) . "...";
                $text .= "\n\n" . $excerpt_trimmed;
            }
        }

        // Ensure text doesn't exceed limit
        if (strlen($text) > $char_limit - 10) {
            $text = mb_substr($text, 0, $char_limit - 13) . "...";
        }

        // Post data structure
        $post_data = [
            '$type' => "app.bsky.feed.post",
            "text" => $text,
            "createdAt" => gmdate("c"),
        ];

        // If we have an image, create an external embed (link card with thumbnail)
        if (!empty($image_url)) {
            $blob = $this->upload_image_blob($image_url);

            if ($blob !== false) {
                // Create external embed with thumbnail
                $post_data["embed"] = [
                    '$type' => "app.bsky.embed.external",
                    "external" => [
                        "uri" => $permalink,
                        "title" => wp_trim_words($title, 15, "..."),
                        "description" => !empty($excerpt)
                            ? wp_trim_words(
                                wp_strip_all_tags($excerpt),
                                30,
                                "...",
                            )
                            : "",
                        "thumb" => $blob,
                    ],
                ];
            }
        }

        // If no image embed was created, fall back to adding URL with facets
        if (!isset($post_data["embed"])) {
            $text_with_url = $text . "\n\n" . $permalink;
            $link_start = strlen($text) + 2; // Position after text and newlines
            $link_end = $link_start + strlen($permalink);

            $post_data["text"] = $text_with_url;
            $post_data["facets"] = [
                [
                    "index" => [
                        "byteStart" => $link_start,
                        "byteEnd" => $link_end,
                    ],
                    "features" => [
                        [
                            '$type' => "app.bsky.richtext.facet#link",
                            "uri" => $permalink,
                        ],
                    ],
                ],
            ];
        }

        $response = wp_safe_remote_post(
            $this->bluesky_api_url . "com.atproto.repo.createRecord",
            [
                "timeout" => 15,
                "headers" => [
                    "Authorization" => "Bearer " . $this->access_token,
                    "Content-Type" => "application/json",
                ],
                "body" => wp_json_encode([
                    "repo" => $this->did,
                    "collection" => "app.bsky.feed.post",
                    "record" => $post_data,
                ]),
            ],
        );

        // RATE LIMITER ON RESPONSE (check for 429)
        if ($this->rate_limiter->check_rate_limit($response, $account_id_for_limiter)) {
            if ($circuit_breaker) {
                $circuit_breaker->record_failure();
            }
            return false;
        }

        if (is_wp_error($response)) {
            // CIRCUIT BREAKER ON FAILURE
            if ($circuit_breaker) {
                $circuit_breaker->record_failure();
            }
            return false;
        }

        $response_code = wp_remote_retrieve_response_code($response);
        if ($response_code !== 200) {
            if ($circuit_breaker) {
                $circuit_breaker->record_failure();
            }
            return false;
        }

        $body = json_decode(wp_remote_retrieve_body($response), true);

        if (!isset($body["uri"])) {
            if ($circuit_breaker) {
                $circuit_breaker->record_failure();
            }
            return false;
        }

        // CIRCUIT BREAKER ON SUCCESS
        if ($circuit_breaker) {
            $circuit_breaker->record_success();
        }

        // Extract post information from the response
        $uri_parts = explode("/", $body["uri"]);
        $post_rkey = end($uri_parts);

        // Get the handle from options, or fetch from profile if not available
        $handle = $this->options["handle"] ?? "";
        if (empty($handle)) {
            $profile = $this->get_bluesky_profile();
            $handle = $profile["handle"] ?? "";
        }

        // Construct the Bluesky post URL
        // If handle is still not available, use DID-based URL format
        if (!empty($handle)) {
            $bluesky_post_url =
                "https://bsky.app/profile/" . $handle . "/post/" . $post_rkey;
        } else {
            // Fallback: construct URL using DID (though handle-based is preferred)
            $bluesky_post_url =
                "https://bsky.app/profile/" .
                $this->did .
                "/post/" .
                $post_rkey;
        }

        // Build comprehensive post info array
        $post_info = [
            "uri" => $body["uri"],
            "cid" => $body["cid"] ?? "",
            "url" => $bluesky_post_url,
            "created_at" => $body["record"]["createdAt"] ?? gmdate("c"),
            "text" => $body["record"]["text"] ?? $text,
            "rkey" => $post_rkey,
            "handle" => $handle,
            "did" => $this->did,
        ];

        return $post_info;
    }

    /**
     * Process raw BlueSky posts into a normalized format
     * @param array $raw_posts Raw posts from BlueSky API
     * @return array Processed posts
     */
    private function process_posts($raw_posts)
    {
        return array_map(function ($post) {
            $post = $post["post"];

            // Images and link cards live in the embed itself, or, for a
            // quote post with attached media (app.bsky.embed.recordWithMedia),
            // in embed.media while embed.record holds the quoted post.
            $media = $post["embed"] ?? [];
            if (isset($media["media"]) && is_array($media["media"])) {
                $media = $media["media"];
            }

            // Extract embedded images
            $images = [];
            if (!empty($media["images"]) && is_array($media["images"])) {
                foreach ($media["images"] as $image) {
                    // Detect GIF images via MIME type from Bluesky API
                    $is_gif = isset($image["image"]["mimeType"]) &&
                              $image["image"]["mimeType"] === "image/gif";

                    $images[] = [
                        "url" => $image["fullsize"] ?? ($image["thumb"] ?? ""),
                        "alt" => $image["alt"] ?? "",
                        "width" => $image["aspectRatio"]["width"] ?? 0,
                        "height" => $image["aspectRatio"]["height"] ?? 0,
                        "is_gif" => $is_gif,
                    ];
                }
            }

            // Extract external media (link card)
            $external_media = null;
            if (!empty($media["external"]["uri"])) {
                $external = $media["external"];
                $external_media = [
                    "uri" => $external["uri"],
                    "title" => $external["title"] ?? "",
                    "alt" => $external["alt"] ?? "",
                    "thumb" => $external["thumb"] ?? "",
                    "description" => $external["description"] ?? "",
                ];
            }

            // Video attached to a quote post (recordWithMedia): the quoted
            // post goes to embedded_media, the video is kept alongside.
            $attached_video = null;
            if (
                isset($post["embed"]["media"]) &&
                $this->is_video_view($post["embed"]["media"])
            ) {
                $attached_video = $this->format_video_view($post["embed"]["media"]);
            }

            // Check for video embed
            $embedded_media = $this->extract_embedded_media($post);

            $end0fPostURI = isset($post["uri"])
                ? explode("/", $post["uri"])
                : [];
            return [
                "text" => $post["record"]["text"] ?? "No text",
                "langs" => $post["record"]["langs"] ?? ["en"],
                "url" =>
                    "https://bsky.app/profile/" .
                    ($post["author"]["handle"] ?? "") .
                    "/post/" .
                    (isset($post["uri"]) ? end($end0fPostURI) : ""),
                "created_at" => $post["record"]["createdAt"] ?? "",
                "account" => [
                    "did" => $post["author"]["did"] ?? "",
                    "handle" => $post["author"]["handle"] ?? "",
                    "display_name" => $post["author"]["displayName"] ?? "",
                    "avatar" => $post["author"]["avatar"] ?? "",
                ],
                "images" => $images,
                "external_media" => $external_media,
                "embedded_media" => $embedded_media,
                "attached_video" => $attached_video,
                "counts" => [
                    "reply" => $post["replyCount"] ?? "",
                    "repost" => $post["repostCount"] ?? "",
                    "like" => $post["likeCount"] ?? "",
                    "quote" => $post["quoteCount"] ?? "",
                ],
                "facets" => $post["record"]["facets"] ?? [],
            ];
        }, $raw_posts);
    }

    /**
     * Get Bluesky post thread with replies and stats
     * @param string $post_uri The AT Protocol URI of the post
     * @return array|false Thread data or false on failure
     */
    public function get_post_thread($post_uri)
    {
        if (!$this->authenticate()) {
            return false;
        }

        $response = $this->xrpc_get("app.bsky.feed.getPostThread", [
            "uri" => $post_uri,
            "depth" => 10, // Get up to 10 levels of replies
        ]);

        if (is_wp_error($response)) {
            return false;
        }

        $response_code = wp_remote_retrieve_response_code($response);
        if ($response_code !== 200) {
            return false;
        }

        $body = json_decode(wp_remote_retrieve_body($response), true);

        if (!isset($body["thread"])) {
            return false;
        }

        return $body["thread"];
    }

    /**
     * Get Bluesky post statistics and details
     * @param string $post_uri The AT Protocol URI of the post
     * @return array|false Post data with stats or false on failure
     */
    public function get_post_stats($post_uri)
    {
        if (!$this->authenticate()) {
            return false;
        }

        $response = $this->xrpc_get("app.bsky.feed.getPosts", [
            "uris" => [$post_uri],
        ]);

        if (is_wp_error($response)) {
            return false;
        }

        $response_code = wp_remote_retrieve_response_code($response);
        if ($response_code !== 200) {
            return false;
        }

        $body = json_decode(wp_remote_retrieve_body($response), true);

        if (!isset($body["posts"]) || empty($body["posts"])) {
            return false;
        }

        return $body["posts"][0];
    }

    /**
     * Extract embedded media from post
     * @param array $post Post data
     * @return array|null Embedded media details
     */
    private function extract_embedded_media($post)
    {
        $embedded_media = null;
        // Video embed
        if (
            isset($post["embed"]["video"]) ||
            (isset($post["embed"]['$type']) &&
                strstr($post["embed"]['$type'], "app.bsky.embed.video"))
        ) {
            $embedded_media = $this->format_video_view($post["embed"]);
        }

        // Record (embedded post) embed
        elseif (
            isset($post["embed"]["record"]) ||
            (isset($post["embed"]['$type']) &&
                strstr($post["embed"]['$type'], "app.bsky.embed.record"))
        ) {
            // For some reasons, sometimes the API returns record in the record array. (multi embedded items?)
            $record_embed = isset($post["embed"]["record"]["record"])
                ? $post["embed"]["record"]["record"]
                : $post["embed"]["record"];

            if ("app.bsky.graph.starterpack" == $record_embed['$type']) {
                $end0fURI = explode("/", $post["embed"]["record"]["uri"]);
                $author = $post["embed"]["record"]["creator"];
                $embedded_media = [
                    "type" => "starterpack",
                    "author" => [
                        "did" => $author["did"] ?? "",
                        "handle" => $author["handle"] ?? "",
                        "display_name" => $author["displayName"] ?? "",
                    ],
                    "title" => $record_embed["name"] ?? "",
                    "text" => $record_embed["description"] ?? "",
                    "created_at" => $record_embed["createdAt"] ?? "",
                    "like_count" => $record_embed["likeCount"] ?? 0,
                    "reply_count" => $record_embed["replyCount"] ?? 0,
                    "url" =>
                        "https://bsky.app/starter-pack/" .
                        ($author["handle"] ?? "") .
                        "/" .
                        end($end0fURI),
                ];
            } else {
                $end0fURI = explode("/", $record_embed["uri"]);
                $embedded_media = [
                    "type" => "record",
                    "author" => [
                        "did" => $record_embed["author"]["did"] ?? "",
                        "handle" => $record_embed["author"]["handle"] ?? "",
                        "display_name" =>
                            $record_embed["author"]["displayName"] ?? "",
                    ],
                    "text" => $record_embed["value"]["text"] ?? "",
                    "created_at" => $record_embed["value"]["createdAt"] ?? "",
                    "like_count" => $record_embed["likeCount"] ?? 0,
                    "reply_count" => $record_embed["replyCount"] ?? 0,
                    "url" =>
                        "https://bsky.app/profile/" .
                        ($record_embed["author"]["handle"] ?? "") .
                        "/post/" .
                        ($record_embed["uri"] ? end($end0fURI) : ""),
                ];
            }

            // Check if the embedded record has its own media (like a video)
            if (isset($record_embed["value"]["embed"]["video"])) {
                $embedvideo = $record_embed["value"]["embed"];
                $embedded_media["embedded_video"] = [
                    "type" => "video",
                    "alt" => $embedvideo["alt"] ?? "",
                    "width" => $embedvideo["aspectRatio"]["width"] ?? null,
                    "height" => $embedvideo["aspectRatio"]["height"] ?? null,
                    "playlist_url" => $embedvideo["playlist"] ?? "",
                    "thumbnail_url" => $embedvideo["thumbnail"] ?? "",
                ];
            }
        }

        return $embedded_media;
    }

    /**
     * Whether an embed view is a video (app.bsky.embed.video#view).
     * @param array $view Embed view
     * @return bool
     */
    private function is_video_view($view)
    {
        return is_array($view) &&
            isset($view['$type']) &&
            strpos($view['$type'], "app.bsky.embed.video") === 0;
    }

    /**
     * Normalize a video embed view for the templates.
     * @param array $view Video embed view
     * @return array Video data
     */
    private function format_video_view($view)
    {
        return [
            "type" => "video",
            "alt" => $view["alt"] ?? "",
            "width" => $view["aspectRatio"]["width"] ?? null,
            "height" => $view["aspectRatio"]["height"] ?? null,
            "playlist_url" => $view["playlist"] ?? "",
            "thumbnail_url" => $view["thumbnail"] ?? "",
        ];
    }

    /**
     * Background cache refresh callback (Action Scheduler hook)
     *
     * @param array $args Job arguments with 'cache_key', 'account_id', and 'params'
     * @return void
     */
    public static function background_refresh_cache($args)
    {
        $cache_key = $args['cache_key'] ?? '';
        $account_id = $args['account_id'] ?? '';
        $params = $args['params'] ?? [];

        if (empty($cache_key)) {
            return;
        }

        // Determine cache type from key
        if (strpos($cache_key, '-profile') !== false) {
            // Profile refresh
            self::refresh_profile_cache($cache_key, $account_id);
        } elseif (strpos($cache_key, '-posts-') !== false) {
            // Posts refresh
            self::refresh_posts_cache($cache_key, $account_id, $params);
        }

        // Clear refreshing lock
        $refreshing_key = $cache_key . '_refreshing';
        delete_transient($refreshing_key);
    }

    /**
     * Refresh profile cache in background
     *
     * @param string $cache_key Cache transient key
     * @param string $account_id Account UUID
     * @return void
     */
    private static function refresh_profile_cache($cache_key, $account_id)
    {
        $options = get_option(BLUESKY_PLUGIN_OPTIONS, []);
        $cache_duration = $options['cache_duration']['total_seconds'] ?? 600;

        // Create API handler for the account
        $api_handler = null;
        if (!empty($account_id)) {
            // Multi-account case
            $account_manager = new BlueSky_Account_Manager();
            $account = $account_manager->get_account($account_id);
            if ($account) {
                $api_handler = self::create_for_account($account);
            }
        }

        if (!$api_handler) {
            // Single account fallback
            $api_handler = new self($options);
        }

        // Fetch fresh data (bypasses request cache, uses transient)
        $profile = $api_handler->get_bluesky_profile();

        if ($profile !== false) {
            // Update transient with fresh data (2x TTL for stale fallback)
            set_transient($cache_key, $profile, $cache_duration * 2);
            // Set freshness marker transient (normal TTL)
            $freshness_key = $cache_key . '_fresh';
            set_transient($freshness_key, time(), $cache_duration);
        }
    }

    /**
     * Refresh posts cache in background
     *
     * @param string $cache_key Cache transient key
     * @param string $account_id Account UUID
     * @param array $params Fetch parameters
     * @return void
     */
    private static function refresh_posts_cache($cache_key, $account_id, $params)
    {
        $options = get_option(BLUESKY_PLUGIN_OPTIONS, []);
        $cache_duration = $options['cache_duration']['total_seconds'] ?? 600;

        // Create API handler for the account
        $api_handler = null;
        if (!empty($account_id)) {
            // Multi-account case
            $account_manager = new BlueSky_Account_Manager();
            $account = $account_manager->get_account($account_id);
            if ($account) {
                $api_handler = self::create_for_account($account);
            }
        }

        if (!$api_handler) {
            // Single account fallback
            $api_handler = new self($options);
        }

        // Fetch fresh data
        $limit = $params['limit'] ?? 5;
        $no_replies = $params['no_replies'] ?? true;
        $no_reposts = $params['no_reposts'] ?? true;

        $posts = $api_handler->fetch_bluesky_posts($limit, $no_replies, $no_reposts);

        if ($posts !== false) {
            // Update transient with fresh data (2x TTL for stale fallback)
            set_transient($cache_key, $posts, $cache_duration * 2);
            // Set freshness marker transient (normal TTL)
            $freshness_key = $cache_key . '_fresh';
            set_transient($freshness_key, time(), $cache_duration);
        }
    }
}

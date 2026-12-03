<?php
// Prevent direct access to the plugin
if (!defined("ABSPATH")) {
    exit();
}

/**
 * Finds the server (PDS, Personal Data Server) hosting an AT Protocol account.
 *
 * Bluesky is one network on the AT Protocol: accounts can be hosted by other
 * providers (eurosky.social, W Social, a self-hosted server...). Signing in and
 * posting must go to the account's own server, found like the Bluesky app does:
 * handle → DID → DID document → "#atproto_pds" service.
 *
 * Every URL read from the network is checked (https only, no local or private
 * address) and requested with wp_safe_remote_*, so a crafted DID document
 * cannot make the site call its own network.
 */
class BlueSky_PDS_Resolver
{
    /** Server used when the account's server cannot be found (e-mail sign-in). */
    const DEFAULT_SERVICE = "https://bsky.social";

    /** Public API resolving any handle, whatever its server. */
    const HANDLE_RESOLVER = "https://public.api.bsky.app/xrpc/com.atproto.identity.resolveHandle";

    /** Directory of did:plc identities. */
    const PLC_DIRECTORY = "https://plc.directory/";

    /** A found server is remembered for a day: it changes only when the account moves. */
    const CACHE_TTL = DAY_IN_SECONDS;

    /**
     * Server hosting the account of a handle or DID.
     *
     * @param string $identifier Handle, DID or e-mail address.
     * @return string|null Server URL ("https://host"), or null when it cannot be
     *                     found (e-mail address, unknown handle, network error).
     */
    public static function resolve_service($identifier)
    {
        $identifier = strtolower(trim((string) $identifier));
        if ($identifier === "" || strpos($identifier, "@") !== false) {
            return null; // An e-mail address says nothing about the server
        }

        $cache_key = BLUESKY_PLUGIN_TRANSIENT . "-pds-" . md5($identifier);
        $cached = get_transient($cache_key);
        if (is_string($cached) && $cached !== "") {
            return $cached;
        }

        $did = strpos($identifier, "did:") === 0 ? $identifier : self::resolve_handle($identifier);
        $document = $did ? self::get_did_document($did) : null;
        $service = $document ? self::service_from_did_document($document) : null;

        // Accounts hosted by Bluesky live on internal servers (*.host.bsky.network):
        // they keep signing in through bsky.social, as they always did.
        if ($service && preg_match('/\.bsky\.network(:\d+)?$/', $service)) {
            $service = self::DEFAULT_SERVICE;
        }

        if ($service) {
            set_transient($cache_key, $service, self::CACHE_TTL);
        }
        return $service;
    }

    /**
     * DID of a handle. Asks the public Bluesky API, which resolves every
     * AT Protocol handle, then the handle's own domain (/.well-known/atproto-did).
     *
     * @param string $handle
     * @return string|null
     */
    public static function resolve_handle($handle)
    {
        $handle = strtolower(trim((string) $handle));
        if (!self::is_valid_handle($handle)) {
            return null;
        }

        $body = self::get_json(add_query_arg("handle", rawurlencode($handle), self::HANDLE_RESOLVER));
        if (isset($body["did"]) && self::is_valid_did($body["did"])) {
            return $body["did"];
        }

        $response = wp_safe_remote_get("https://" . $handle . "/.well-known/atproto-did", [
            "timeout" => 10,
            "redirection" => 0,
        ]);
        if (!is_wp_error($response) && wp_remote_retrieve_response_code($response) === 200) {
            $did = trim(wp_remote_retrieve_body($response));
            if (self::is_valid_did($did)) {
                return $did;
            }
        }
        return null;
    }

    /**
     * DID document of a did:plc (PLC directory) or did:web (its domain).
     *
     * @param string $did
     * @return array|null
     */
    public static function get_did_document($did)
    {
        if (!self::is_valid_did($did)) {
            return null;
        }
        if (strpos($did, "did:plc:") === 0) {
            return self::get_json(self::PLC_DIRECTORY . $did);
        }
        // did:web:example.com (only the domain form, no path)
        $host = substr($did, strlen("did:web:"));
        if (!self::is_valid_handle($host)) {
            return null;
        }
        return self::get_json("https://" . $host . "/.well-known/did.json");
    }

    /**
     * Server declared in a DID document (also returned by createSession).
     *
     * @param mixed $document
     * @return string|null
     */
    public static function service_from_did_document($document)
    {
        if (!is_array($document) || empty($document["service"]) || !is_array($document["service"])) {
            return null;
        }
        foreach ($document["service"] as $service) {
            $id = isset($service["id"]) ? (string) $service["id"] : "";
            if (
                substr($id, -strlen("#atproto_pds")) === "#atproto_pds" &&
                ($service["type"] ?? "") === "AtprotoPersonalDataServer" &&
                isset($service["serviceEndpoint"])
            ) {
                return self::sanitize_service_url($service["serviceEndpoint"]);
            }
        }
        return null;
    }

    /**
     * Keep a server URL only if it is safe to call: https, a public host,
     * nothing but the origin ("https://host[:port]").
     *
     * @param mixed $url
     * @return string|null
     */
    public static function sanitize_service_url($url)
    {
        if (!is_string($url)) {
            return null;
        }
        $parts = wp_parse_url(trim($url));
        if (
            !$parts ||
            ($parts["scheme"] ?? "") !== "https" ||
            empty($parts["host"]) ||
            isset($parts["user"]) || isset($parts["pass"]) || isset($parts["query"]) ||
            (isset($parts["path"]) && $parts["path"] !== "/")
        ) {
            return null;
        }
        $origin = "https://" . strtolower($parts["host"]) . (isset($parts["port"]) ? ":" . (int) $parts["port"] : "");
        // Rejects local and private addresses (and resolves the host to check it)
        return wp_http_validate_url($origin) ? $origin : null;
    }

    /**
     * XRPC base URL of a server.
     *
     * @param string|null $service
     * @return string
     */
    public static function xrpc_url($service)
    {
        return ($service ?: self::DEFAULT_SERVICE) . "/xrpc/";
    }

    /**
     * Whether a server is not Bluesky's default one.
     *
     * @param string|null $service
     * @return bool
     */
    public static function is_custom_service($service)
    {
        return $service && $service !== self::DEFAULT_SERVICE;
    }

    /**
     * @param string $handle
     * @return bool
     */
    private static function is_valid_handle($handle)
    {
        // Domain name: labels of letters, digits and hyphens, at least one dot
        return (bool) preg_match('/^(?=.{3,253}$)([a-z0-9]([a-z0-9-]{0,61}[a-z0-9])?\.)+[a-z][a-z0-9-]{0,61}[a-z0-9]$/', $handle);
    }

    /**
     * @param mixed $did
     * @return bool
     */
    private static function is_valid_did($did)
    {
        return is_string($did) && (bool) preg_match('/^did:(plc:[a-z2-7]{24}|web:[a-z0-9.-]+)$/', $did);
    }

    /**
     * GET a JSON document with the safe HTTP API.
     *
     * @param string $url
     * @return array|null
     */
    private static function get_json($url)
    {
        $response = wp_safe_remote_get($url, [
            "timeout" => 10,
            "redirection" => 0,
            "headers" => ["Accept" => "application/json"],
        ]);
        if (is_wp_error($response) || wp_remote_retrieve_response_code($response) !== 200) {
            return null;
        }
        $body = json_decode(wp_remote_retrieve_body($response), true);
        return is_array($body) ? $body : null;
    }
}

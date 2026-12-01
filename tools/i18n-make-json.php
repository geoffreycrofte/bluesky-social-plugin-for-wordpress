<?php
/**
 * Generate JavaScript translation files (Jed JSON) from the plugin's .po files.
 *
 * Equivalent of `wp i18n make-json languages --no-purge`, for machines
 * without WP-CLI. The strings of each JS file are read from the source
 * itself (__, _x, _n, _nx calls with this text domain), so stale "#:"
 * references in the .po files do not matter. For every .po in languages/,
 * each JS file with at least one translated string gets its own file:
 *
 *   languages/{domain}-{locale}-{md5(relative/path.js)}.json
 *
 * which is the name WordPress' load_script_textdomain() looks up when the
 * script is wired with wp_set_script_translations() (see
 * classes/BlueSky_Script_Translations.php).
 *
 * Usage (from the plugin root):  php tools/i18n-make-json.php
 */

if (PHP_SAPI !== "cli") {
    exit(1);
}

const DOMAIN = "social-integration-for-bluesky";

$languages_dir = dirname(__DIR__) . "/languages";

/**
 * Decode a PO quoted string body.
 */
function po_unquote($s)
{
    return stripcslashes(substr($s, 1, -1));
}

/**
 * Parse a .po file into header data and entries.
 *
 * @return array{headers:array<string,string>,entries:array<int,array>}
 */
function parse_po($file)
{
    $entries = [];
    $entry = null;
    $field = null;

    $flush = function () use (&$entry, &$entries) {
        if ($entry !== null && isset($entry["msgid"])) {
            $entries[] = $entry;
        }
        $entry = null;
    };

    foreach (file($file, FILE_IGNORE_NEW_LINES) as $line) {
        $line = rtrim($line, "\r");

        if ($line === "") {
            $flush();
            $field = null;
            continue;
        }
        if (strpos($line, "#~") === 0) {
            continue; // Obsolete entry.
        }
        if ($entry === null) {
            $entry = ["refs" => [], "fuzzy" => false, "msgstr" => []];
        }
        if (strpos($line, "#:") === 0) {
            foreach (preg_split('/\s+/', trim(substr($line, 2))) as $ref) {
                $entry["refs"][] = preg_replace('/:\d+$/', "", $ref);
            }
            continue;
        }
        if (strpos($line, "#,") === 0) {
            $entry["fuzzy"] = $entry["fuzzy"] || strpos($line, "fuzzy") !== false;
            continue;
        }
        if ($line[0] === "#") {
            continue;
        }
        if (preg_match('/^(msgctxt|msgid_plural|msgid|msgstr(?:\[(\d+)\])?)\s+(".*")$/', $line, $m)) {
            $field = $m[1];
            $value = po_unquote($m[3]);
            if (strpos($field, "msgstr") === 0) {
                $index = $m[2] === "" ? 0 : (int) $m[2];
                $entry["msgstr"][$index] = $value;
                $field = ["msgstr", $index];
            } else {
                $entry[$field] = $value;
            }
            continue;
        }
        if ($line[0] === '"' && $field !== null) {
            $value = po_unquote($line);
            if (is_array($field)) {
                $entry["msgstr"][$field[1]] .= $value;
            } else {
                $entry[$field] .= $value;
            }
        }
    }
    $flush();

    $headers = [];
    foreach ($entries as $i => $e) {
        if ($e["msgid"] === "" && !isset($e["msgctxt"])) {
            foreach (explode("\n", $e["msgstr"][0] ?? "") as $h) {
                if (strpos($h, ":") !== false) {
                    [$k, $v] = explode(":", $h, 2);
                    $headers[trim($k)] = trim($v);
                }
            }
            unset($entries[$i]);
        }
    }

    return ["headers" => $headers, "entries" => array_values($entries)];
}

/**
 * Decode a JS string literal body (without its quotes).
 */
function js_unquote($body, $quote)
{
    if ($quote === "'") {
        // Re-quote as a JSON string so \uXXXX and friends decode alike.
        $body = str_replace(["\\'", '"'], ["'", '\\"'], $body);
    }
    $decoded = json_decode('"' . $body . '"');
    return is_string($decoded) ? $decoded : stripcslashes($body);
}

/**
 * Collect the msgid keys (context-prefixed when needed) used by a JS file.
 *
 * @return string[]
 */
function js_strings($file)
{
    $src = file_get_contents($file);
    $str = '(["\'])((?:\\\\.|(?!\1).)*)\1';
    $keys = [];

    // __( 'text', 'domain' ) and _n( 'single', 'plural', n, 'domain' )
    preg_match_all('/\b(?:__|_n)\(\s*' . $str . '/s', $src, $m, PREG_SET_ORDER);
    foreach ($m as $hit) {
        $keys[] = js_unquote($hit[2], $hit[1]);
    }
    // _x( 'text', 'context', 'domain' ) and _nx( 'single', 'plural', n, 'context', 'domain' )
    preg_match_all('/\b_x\(\s*' . $str . '\s*,\s*' . str_replace('\1', '\3', $str) . '/s', $src, $m, PREG_SET_ORDER);
    foreach ($m as $hit) {
        $keys[] = js_unquote($hit[4], $hit[3]) . "\x04" . js_unquote($hit[2], $hit[1]);
    }

    return array_unique($keys);
}

$plugin_dir = dirname(__DIR__);
$js_files = array_merge(
    glob($plugin_dir . "/blocks/*.js"),
    glob($plugin_dir . "/assets/js/*.js"),
);
$js_sources = [];
foreach ($js_files as $file) {
    if (substr($file, -7) === ".min.js") {
        continue;
    }
    if (strpos(file_get_contents($file), DOMAIN) === false) {
        continue;
    }
    $relative = substr($file, strlen($plugin_dir) + 1);
    $js_sources[$relative] = js_strings($file);
}

$po_files = glob($languages_dir . "/" . DOMAIN . "-*.po");
if (!$po_files) {
    fwrite(STDERR, "No .po files found in $languages_dir\n");
    exit(1);
}

$written = 0;
foreach ($po_files as $po_file) {
    $locale = substr(basename($po_file, ".po"), strlen(DOMAIN) + 1);
    $po = parse_po($po_file);

    // Index translated, non-fuzzy entries.
    $catalog = [];
    foreach ($po["entries"] as $e) {
        $translations = array_values(array_filter($e["msgstr"], "strlen"));
        if ($e["fuzzy"] || !$translations) {
            continue;
        }
        $key = isset($e["msgctxt"]) ? $e["msgctxt"] . "\x04" . $e["msgid"] : $e["msgid"];
        $catalog[$key] = $e["msgstr"];
    }

    // Keep, for each JS file, the strings it actually uses.
    $by_source = [];
    foreach ($js_sources as $source => $keys) {
        foreach ($keys as $key) {
            if (isset($catalog[$key])) {
                $by_source[$source][$key] = $catalog[$key];
            }
        }
    }

    foreach ($by_source as $source => $messages) {
        ksort($messages);
        $json = [
            "translation-revision-date" => $po["headers"]["PO-Revision-Date"] ?? "",
            "generator" => "social-integration-for-bluesky/tools/i18n-make-json.php",
            "source" => $source,
            "domain" => "messages",
            "locale_data" => [
                "messages" => [
                    "" => [
                        "domain" => "messages",
                        "lang" => $po["headers"]["Language"] ?? $locale,
                        "plural-forms" => $po["headers"]["Plural-Forms"] ?? "nplurals=2; plural=(n != 1);",
                    ],
                ] + array_map("array_values", $messages),
            ],
        ];
        $target = sprintf("%s/%s-%s-%s.json", $languages_dir, DOMAIN, $locale, md5($source));
        file_put_contents(
            $target,
            json_encode($json, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
        );
        $written++;
        printf("%-6s %-38s %3d strings -> %s\n", $locale, $source, count($messages), basename($target));
    }
}

printf("%d JSON files written.\n", $written);

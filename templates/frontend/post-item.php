<?php
/**
 * One post of the Post Feed list (<li>), shared by the feed and the
 * "Load more" button.
 *
 * Variables available from the including scope:
 * $post - Processed post data
 * $display_embeds - Boolean for displaying embeds
 * $no_counters - Boolean for hiding counters
 * $this - BlueSky_Render_Front instance for method calls
 */

if (!defined("ABSPATH")) {
    exit();
}

            do_action(
                "bluesky_before_post_list_item_markup",
                $post,
            ); ?>

        <li class="bluesky-social-integration-last-post-item">

            <?php do_action(
                "bluesky_before_post_list_item_content",
                $post,
            ); ?>

            <?php
            $post_link_label = sprintf(
                /* translators: %s is the post author's display name */
                __("View post by %s on Bluesky", "social-integration-for-bluesky"),
                $post["account"]["display_name"]
            );
            ?>
            <a title="<?php echo esc_attr($post_link_label); ?>" href="<?php echo esc_url(
   $post["url"],
); ?>" class="bluesky-social-integration-last-post-link"><span class="screen-reader-text"><?php echo esc_html($post_link_label); ?></span></a>
            <div class="bluesky-social-integration-last-post-header">
                <?php
            // phpcs:ignore PluginCheck.CodeAnalysis.ImageFunctions.NonEnqueuedImage
            ?>
                <img src="<?php echo esc_url(
                    $post["account"]["avatar"],
                ); ?>" width="42" height="42" alt="" class="avatar post-avatar">
            </div>
            <div class="bluesky-social-integration-last-post-content">
                <p class="bluesky-social-integration-post-account-info-names">
                    <?php
            //TODO: should I use aria-hidden on the name and handle to make it lighter for screenreaders?
            ?>
                    <span class="bluesky-social-integration-post-account-info-name"><?php echo esc_html(
                        $post["account"]["display_name"],
                    ); ?></span>
                    <span class="bluesky-social-integration-post-account-info-handle"><?php echo esc_html(
                        "@" . $post["account"]["handle"],
                    ); ?></span>
                    <span class="bluesky-social-integration-post-account-info-date"><?php echo str_replace(
                        " ",
                        " ",
                        esc_html(
                            human_time_diff(
                                strtotime($post["created_at"]),
                                current_time("U"),
                            ),
                        ),
                    ); ?></span>
                </p>

                <div class="bluesky-social-integration-post-content-text"<?php echo isset(
                    $post["langs"],
                ) && is_array($post["langs"])
                    ? ' lang="' . esc_attr($post["langs"][0]) . '"'
                    : ""; ?>>

                <?php
                echo $this->render_bluesky_post_content($post);

                // print the gallery of images if any
                if (!empty($post["images"]) && $display_embeds):

                    wp_enqueue_style(
                        "bluesky-social-lightbox",
                        BLUESKY_PLUGIN_FOLDER .
                            "assets/css/bluesky-social-lightbox.css",
                        [],
                        BLUESKY_PLUGIN_VERSION,
                    );
                    wp_enqueue_script(
                        "bluesky-social-lightbox",
                        BLUESKY_PLUGIN_FOLDER .
                            "assets/js/bluesky-social-lightbox.js",
                        [],
                        BLUESKY_PLUGIN_VERSION,
                        [
                            "in_footer" => true,
                            "strategy" => "defer",
                        ],
                    );
                    ?>
                    <div class="bluesky-social-integration-post-gallery" style="--bluesky-gallery-nb: <?php echo esc_attr(
                        count($post["images"]),
                    ); ?>">
                        <?php foreach (
                            $post["images"]
                            as $image
                        ):
                            $is_gif = !empty($image["is_gif"]);
                            $gallery_classes = "bluesky-gallery-image";
                            if ($is_gif) {
                                $gallery_classes .= " is-gif";
                            }
                        ?>
                        <a href="<?php echo esc_url(
                            $image["url"],
                        ); ?>" class="<?php echo esc_attr($gallery_classes); ?>"<?php echo $is_gif ? ' data-no-lightbox="true"' : ''; ?>><?php
                            // phpcs:ignore PluginCheck.CodeAnalysis.ImageFunctions.NonEnqueuedImage
                            ?><img src="<?php echo esc_url(
   $image["url"],
); ?>" alt="<?php echo isset($image["alt"])
   ? esc_attr($image["alt"])
   : ""; ?>" <?php echo !empty($image["width"]) && $image["width"] != "0"
   ? ' width="' . esc_attr($image["width"]) . '"'
   : ""; ?> <?php echo !empty($image["height"]) && $image["height"] != "0"
    ? ' height="' . esc_attr($image["height"]) . '"'
    : ""; ?><?php echo $is_gif ? '' : ' loading="lazy"'; ?>></a>
                        <?php endforeach; ?>
                    </div>

                <?php
                endif;
                ?>

                </div>

                <?php
                // displays potential media
                if (
                    !empty($post["external_media"]) &&
                    $display_embeds
                ):
                    $ext_uri   = $post["external_media"]["uri"] ?? "";
                    $ext_thumb = $post["external_media"]["thumb"] ?? "";
                    $ext_title = $post["external_media"]["title"] ?? "";
                    $ext_desc  = $post["external_media"]["description"] ?? "";

                    // YouTube: override thumb with maxres image
                    if ($ext_uri && strpos($ext_uri, "youtu") !== false) {
                        $helpers    = new BlueSky_Helpers();
                        $youtube_id = $helpers->get_youtube_id($ext_uri);
                        if ($youtube_id) {
                            $ext_thumb = "https://i.ytimg.com/vi/" . $youtube_id . "/maxresdefault.jpg";
                        }
                    }

                    // Detect file attachments (PDF, Office docs, archives…)
                    $uri_path      = parse_url($ext_uri, PHP_URL_PATH) ?? "";
                    $file_ext      = strtolower(pathinfo($uri_path, PATHINFO_EXTENSION));
                    $file_ext_list = ["pdf", "doc", "docx", "xls", "xlsx", "ppt", "pptx", "zip", "rar"];
                    $is_file       = in_array($file_ext, $file_ext_list, true);
                    $filename      = $is_file ? basename($uri_path) : "";

                    $record_classes = "bluesky-social-integration-embedded-record is-external_media";
                    if ($is_file) {
                        $record_classes .= " is-file";
                    } elseif (!empty($ext_thumb)) {
                        $record_classes .= " has-image";
                    }
                ?>
                <?php if ($ext_uri): ?>
                <a href="<?php echo esc_url($ext_uri); ?>" class="<?php echo esc_attr($record_classes); ?>">
                <?php endif; ?>
                <div class="bluesky-social-integration-last-post-content">
                    <?php if ($is_file): ?>
                    <div class="bluesky-social-integration-external-content">
                        <p class="bluesky-social-integration-external-content-title">
                            <svg aria-hidden="true" xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-linecap="round" stroke-linejoin="round" width="20" height="20" stroke-width="2"><path d="M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8z"/><polyline points="14 2 14 8 20 8"/><line x1="16" y1="13" x2="8" y2="13"/><line x1="16" y1="17" x2="8" y2="17"/><polyline points="10 9 9 9 8 9"/></svg>
                            <?php echo esc_html($filename ?: $ext_title); ?>
                        </p>
                    </div>
                    <?php else: ?>
                    <?php if (!empty($ext_thumb)): ?>
                    <div class="bluesky-social-integration-external-image">
                        <?php // phpcs:ignore PluginCheck.CodeAnalysis.ImageFunctions.NonEnqueuedImage ?>
                        <img src="<?php echo esc_url($ext_thumb); ?>" loading="lazy" alt="<?php echo esc_attr($ext_title); ?>">
                    </div>
                    <?php endif; ?>
                    <div class="bluesky-social-integration-external-content">
                        <?php if (!empty($ext_title)): ?>
                        <p class="bluesky-social-integration-external-content-title"><?php echo esc_html($ext_title); ?></p>
                        <?php endif; ?>
                        <?php if (!empty($ext_desc)): ?>
                        <p class="bluesky-social-integration-external-content-description"><?php echo esc_html($ext_desc); ?></p>
                        <?php endif; ?>
                        <?php if ($ext_uri): ?>
                        <p class="bluesky-social-integration-external-content-url"><svg aria-hidden="true" xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-linecap="round" stroke-linejoin="round" width="16" height="16" stroke-width="2"><path d="M3 12a9 9 0 1 0 18 0a9 9 0 0 0 -18 0"></path><path d="M3.6 9h16.8"></path><path d="M3.6 15h16.8"></path><path d="M11.5 3a17 17 0 0 0 0 18"></path><path d="M12.5 3a17 17 0 0 1 0 18"></path></svg><?php echo esc_html(parse_url($ext_uri, PHP_URL_HOST) ?? ""); ?></p>
                        <?php endif; ?>
                    </div>
                    <?php endif; ?>
                </div>
                <?php if ($ext_uri): ?>
                </a>
                <?php endif; ?>
                <?php endif;

                // video attached to a quote post, shown before the quoted post
                if (!empty($post["attached_video"]) && $display_embeds) {
                    $video = $post["attached_video"];
                    include __DIR__ . "/embedded-video.php";
                }

                // displays potential embeds
                if (
                    !empty($post["embedded_media"]) &&
                    $display_embeds
                ):
                    if (
                        $post["embedded_media"]["type"] === "video"
                    ):
                        $video = $post["embedded_media"];
                        include __DIR__ . "/embedded-video.php";
                    elseif (
                        $post["embedded_media"]["type"] === "record"
                    ):
                        $hasURL =
                            isset($post["embedded_media"]["url"]) &&
                            !empty(
                                $post["embedded_media"]["url"]
                            ); ?>
                    <<?php echo $hasURL
                        ? 'a href="' .
                            esc_url(
                                $post["embedded_media"]["url"],
                            ) .
                            '"'
                        : "div"; ?> class="bluesky-social-integration-embedded-record is-embedded_media">
                        <div class="bluesky-social-integration-last-post-content">
                            <p><small class="bluesky-social-integration-post-account-info-name"><?php echo esc_html(
                                $post["embedded_media"]["author"][
                                    "display_name"
                                ],
                            ); ?></small></p>
                            <p><?php echo nl2br(
                                esc_html(
                                    $post["embedded_media"]["text"],
                                ),
                            ); ?></p>
                        </div>
                    </<?php echo $hasURL ? "a" : "div"; ?>>
                <?php
                    elseif (
                        $post["embedded_media"]["type"] ===
                        "starterpack"
                    ):
                        $hasURL =
                            isset($post["embedded_media"]["url"]) &&
                            !empty(
                                $post["embedded_media"]["url"]
                            ); ?>
                <<?php echo $hasURL
                    ? 'a href="' .
                        esc_url($post["embedded_media"]["url"]) .
                        '"'
                    : "div"; ?> class="bluesky-social-integration-embedded-record">
                    <div class="bluesky-social-integration-external-image">
                        <svg aria-hidden="true" fill="none" width="40" viewBox="0 0 24 24" height="40"><defs><linearGradient x1="0" y1="0" x2="100%" y2="0" gradientTransform="rotate(45)" id="sky_gkpWQFtGs17eaqFdD5GTv"><stop offset="0" stop-color="#0A7AFF"></stop><stop offset="1" stop-color="#59B9FF"></stop></linearGradient></defs><path fill="url(#sky_gkpWQFtGs17eaqFdD5GTv)" fill-rule="evenodd" clip-rule="evenodd" d="M11.26 5.227 5.02 6.899c-.734.197-1.17.95-.973 1.685l1.672 6.24c.197.734.951 1.17 1.685.973l6.24-1.672c.734-.197 1.17-.951.973-1.685L12.945 6.2a1.375 1.375 0 0 0-1.685-.973Zm-6.566.459a2.632 2.632 0 0 0-1.86 3.223l1.672 6.24a2.632 2.632 0 0 0 3.223 1.861l6.24-1.672a2.631 2.631 0 0 0 1.861-3.223l-1.672-6.24a2.632 2.632 0 0 0-3.223-1.861l-6.24 1.672Z"></path><path fill="url(#sky_gkpWQFtGs17eaqFdD5GTv)" fill-rule="evenodd" clip-rule="evenodd" d="M15.138 18.411a4.606 4.606 0 1 0 0-9.211 4.606 4.606 0 0 0 0 9.211Zm0 1.257a5.862 5.862 0 1 0 0-11.724 5.862 5.862 0 0 0 0 11.724Z"></path></svg>
                    </div>
                    <div class="bluesky-social-integration-last-post-content">
                        <p>
                            <span class="bluesky-social-integration-post-starterpack-name"><?php echo esc_html(
                                $post["embedded_media"]["title"],
                            ); ?></span> • <small class="bluesky-social-integration-post-account-info-name"><?php echo esc_html(
   $post["embedded_media"]["author"]["display_name"],
); ?></small></p>
                        <p><?php echo nl2br(
                            esc_html(
                                $post["embedded_media"]["text"],
                            ),
                        ); ?></p>
                    </div>
                </<?php echo $hasURL ? "a" : "div"; ?>>
            <?php
                    endif;
                endif;
                ?>
            </div>

            <?php if (
                !$no_counters &&
                !empty($post["counts"]) &&
                ($post["counts"]["like"] > 0 ||
                    $post["counts"]["repost"] > 0 ||
                    $post["counts"]["reply"] > 0 ||
                    $post["counts"]["quote"] > 0)
            ): ?>
                <div class="bluesky-social-integration-post-counters">
                    <?php if ($post["counts"]["like"] > 0): ?>
                        <span class="bluesky-counter bluesky-counter-likes" title="<?php echo esc_attr(
                            sprintf(
                                _n(
                                    "%s like",
                                    "%s likes",
                                    $post["counts"]["like"],
                                    "social-integration-for-bluesky",
                                ),
                                number_format_i18n(
                                    $post["counts"]["like"],
                                ),
                            ),
                        ); ?>">
                            <span class="bluesky-counter-icon" aria-hidden="true">❤️</span>
                            <span class="bluesky-counter-value"><?php echo esc_html(
                                number_format_i18n(
                                    $post["counts"]["like"],
                                ),
                            ); ?></span>
                        </span>
                    <?php endif; ?>
                    <?php if ($post["counts"]["repost"] > 0): ?>
                        <span class="bluesky-counter bluesky-counter-reposts" title="<?php echo esc_attr(
                            sprintf(
                                _n(
                                    "%s repost",
                                    "%s reposts",
                                    $post["counts"]["repost"],
                                    "social-integration-for-bluesky",
                                ),
                                number_format_i18n(
                                    $post["counts"]["repost"],
                                ),
                            ),
                        ); ?>">
                            <span class="bluesky-counter-icon" aria-hidden="true">🔄</span>
                            <span class="bluesky-counter-value"><?php echo esc_html(
                                number_format_i18n(
                                    $post["counts"]["repost"],
                                ),
                            ); ?></span>
                        </span>
                    <?php endif; ?>
                    <?php if ($post["counts"]["reply"] > 0): ?>
                        <span class="bluesky-counter bluesky-counter-replies" title="<?php echo esc_attr(
                            sprintf(
                                _n(
                                    "%s reply",
                                    "%s replies",
                                    $post["counts"]["reply"],
                                    "social-integration-for-bluesky",
                                ),
                                number_format_i18n(
                                    $post["counts"]["reply"],
                                ),
                            ),
                        ); ?>">
                            <span class="bluesky-counter-icon" aria-hidden="true">💬</span>
                            <span class="bluesky-counter-value"><?php echo esc_html(
                                number_format_i18n(
                                    $post["counts"]["reply"],
                                ),
                            ); ?></span>
                        </span>
                    <?php endif; ?>
                    <?php if ($post["counts"]["quote"] > 0): ?>
                        <span class="bluesky-counter bluesky-counter-quotes" title="<?php echo esc_attr(
                            sprintf(
                                _n(
                                    "%s quote",
                                    "%s quotes",
                                    $post["counts"]["quote"],
                                    "social-integration-for-bluesky",
                                ),
                                number_format_i18n(
                                    $post["counts"]["quote"],
                                ),
                            ),
                        ); ?>">
                            <span class="bluesky-counter-icon" aria-hidden="true">💭</span>
                            <span class="bluesky-counter-value"><?php echo esc_html(
                                number_format_i18n(
                                    $post["counts"]["quote"],
                                ),
                            ); ?></span>
                        </span>
                    <?php endif; ?>
                </div>
            <?php endif; ?>

            <?php do_action(
                "bluesky_after_post_list_item_content",
                $post,
            ); ?>

        </li>

        <?php do_action(
            "bluesky_after_post_list_item_markup",
            $post,
        );

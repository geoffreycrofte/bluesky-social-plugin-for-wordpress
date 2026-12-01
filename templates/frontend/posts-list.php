<?php
// Prevent direct access
if (!defined("ABSPATH")) {
    exit();
}

// Variables available from including method:
// $posts - Array of posts data
// $classes - CSS classes string
// $layout - Layout type (default or layout_2)
// $display_embeds - Boolean for displaying embeds
// $no_counters - Boolean for hiding counters
// $profile - Profile data array (layout_2 only, null otherwise)
// $load_more_params - JSON params for the "Load more" button, or "" when disabled
// $this - BlueSky_Render_Front instance for method calls
?>

<?php if (isset($posts) && is_array($posts) && count($posts) > 0): ?>

<aside class="bluesky-social-integration-last-post<?php echo esc_attr(
    $classes,
); ?>" aria-label="<?php esc_attr_e(
   "List of the latest Bluesky Posts",
   "social-integration-for-bluesky",
); ?>">

    <?php if ($layout === "layout_2" && !empty($profile)) { ?>
    <div class="bluesky-social-integration-profile-card-embedded">
        <div class="bluesky-social-integration-image" style="--bluesky-social-integration-banner: url(<?php echo isset(
            $profile["banner"],
        )
            ? esc_url($profile["banner"])
            : BLUESKY_PLUGIN_FOLDER .
                "/assets/img/banner@2x.png"; ?>)">
            <?php
        // phpcs:ignore PluginCheck.CodeAnalysis.ImageFunctions.NonEnqueuedImage
        ?>
            <img class="avatar bluesky-social-integration-avatar" width="40" height="40" src="<?php echo esc_url(
                $profile["avatar"],
            ); ?>" alt="">

            <div class="bluesky-social-integration-content">
                <div class="bluesky-social-integration-content-names">
                    <p class="bluesky-social-integration-name"><?php echo esc_html(
                        $profile["displayName"],
                    ); ?></p>
                    <p class="bluesky-social-integration-handle"><span>@</span><?php echo esc_html(
                        $profile["handle"],
                    ); ?></p>
                </div>
                <a class="bluesky-social-integration-profile-button" href="https://bsky.app/profile/<?php echo esc_attr(
                    $profile["handle"],
                ); ?>"><span class="screen-reader-text"><?php esc_html_e(
   "See Bluesky Profile",
   "social-integration-for-bluesky",
); ?></span><svg aria-hidden="true" width="27" height="24" viewBox="0 0 27 24" fill="none" xmlns="http://www.w3.org/2000/svg"><path d="M21.1474 1.77775C18.0519 4.08719 14.7224 8.76976 13.4999 11.2827C12.2774 8.76994 8.94803 4.08714 5.85245 1.77775C3.61891 0.111357 -7.41864e-07 -1.17801 -7.41864e-07 2.92481C-7.41864e-07 3.7442 0.47273 9.80811 0.749991 10.7926C1.71375 14.2152 5.22563 15.0881 8.34952 14.5598C2.88903 15.4834 1.49994 18.5426 4.49985 21.6018C10.1973 27.4118 12.6887 20.144 13.3274 18.2817C13.4444 17.9403 13.4992 17.7806 13.5 17.9164C13.5008 17.7806 13.5556 17.9403 13.6726 18.2817C14.311 20.144 16.8024 27.412 22.5002 21.6018C25.5001 18.5426 24.1111 15.4832 18.6505 14.5598C21.7745 15.0881 25.2864 14.2152 26.25 10.7926C26.5273 9.80801 27 3.74411 27 2.92481C27 -1.17801 23.381 0.111357 21.1476 1.77775H21.1474Z" fill="currentColor"/>
</svg></a>
            </div>
        </div>
    </div>
    <?php } ?>

    <ul class="bluesky-social-integration-last-post-list">

        <?php
        do_action("bluesky_before_post_list_content", $posts);

        foreach ($posts as $post):
            include __DIR__ . "/post-item.php";
        endforeach;

        do_action("bluesky_after_post_list_content", $posts);
        ?>

    </ul>

    <?php if (!empty($load_more_params)): ?>
    <div class="bluesky-social-integration-load-more">
        <button type="button" class="bluesky-social-integration-load-more-button" data-bluesky-load-more="<?php echo esc_attr(
            $load_more_params,
        ); ?>"><?php esc_html_e(
            "Load more posts",
            "social-integration-for-bluesky",
        ); ?></button>
        <p class="bluesky-social-integration-load-more-status" role="status"></p>
    </div>
    <?php endif; ?>
</aside>

<?php else: ?>

<div class="bluesky-social-integration-last-post<?php echo esc_attr(
    $classes,
); ?> bluesky-social-integration-empty-state">
    <svg aria-hidden="true" fill="none" width="64" viewBox="0 0 24 24" height="64" class="bluesky-butterfly-icon">
        <path fill="currentColor" fill-rule="evenodd" clip-rule="evenodd" d="M3 4a1 1 0 0 1 1-1h1a8.003 8.003 0 0 1 7.75 6.006A7.985 7.985 0 0 1 19 6h1a1 1 0 0 1 1 1v1a8 8 0 0 1-8 8v4a1 1 0 1 1-2 0v-7a8 8 0 0 1-8-8V4Zm2 1a6 6 0 0 1 6 6 6 6 0 0 1-6-6Zm8 9a6 6 0 0 1 6-6 6 6 0 0 1-6 6Z"></path>
    </svg>
    <p class="bluesky-empty-state-message"><?php esc_html_e(
        "No posts yet",
        "social-integration-for-bluesky",
    ); ?></p>
</div>

<?php endif; ?>

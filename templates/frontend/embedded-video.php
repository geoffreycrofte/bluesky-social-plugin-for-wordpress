<?php
/**
 * Bluesky video player, for a video post or a video attached to a quote post.
 *
 * Expects $video: array with playlist_url, thumbnail_url and alt
 * (see BlueSky_API_Handler::format_video_view()).
 */

if (!defined("ABSPATH")) {
    exit();
}

$video_alt = isset($video["alt"]) ? (string) $video["alt"] : "";
?>
                    <div class="blueksy-social-integration-embedded-video">
                        <?php
                        // phpcs:ignore PluginCheck.CodeAnalysis.ImageFunctions.NonEnqueuedImage
                        ?>

                        <video controls playsinline poster="<?php echo esc_url(
                            $video["thumbnail_url"],
                        ); ?>"<?php if ($video_alt !== ""): ?> aria-label="<?php echo esc_attr($video_alt); ?>"<?php endif; ?>>
                            <?php
                        // returns a .m3u8 playlist with at least 2 video quality 480p and 720p
                        ?>
                            <source src="<?php echo esc_url(
                                $video["playlist_url"],
                            ); ?>" type="application/x-mpegURL">
                            <?php
                        // phpcs:ignore PluginCheck.CodeAnalysis.ImageFunctions.NonEnqueuedImage
                        ?>
                            <img src="<?php echo esc_url(
                                $video["thumbnail_url"],
                            ); ?>"  alt="<?php echo esc_attr($video_alt); ?>">
                        </video>
                    </div>

<?php
/**
 * Style editor tools, above the font size fields of a preview (#19, #20):
 * - a switch to compare the preview with the default styles (not saved);
 * - a button to restore the default sizes in the fields (saved with the form).
 * Behaviour in assets/js/bluesky-social-admin.js.
 *
 * Expected variable:
 * $style_tools_type - "profile" or "posts"
 */

if (!defined("ABSPATH")) {
    exit();
}
?>
<div class="bluesky-style-tools" data-bluesky-style-tools="<?php echo esc_attr($style_tools_type); ?>" data-reset-message="<?php esc_attr_e("Default sizes restored. Save your changes to keep them.", "social-integration-for-bluesky"); ?>">
    <div class="bluesky-style-tools-actions">
        <button type="button" class="bluesky-style-switch" role="switch" aria-checked="true">
            <span class="bluesky-style-switch-track" aria-hidden="true"></span>
            <span class="bluesky-style-switch-label"><?php esc_html_e("Custom font sizes", "social-integration-for-bluesky"); ?></span>
        </button>
        <button type="button" class="button bluesky-style-reset"><?php esc_html_e("Reset to default sizes", "social-integration-for-bluesky"); ?></button>
    </div>
    <p class="bluesky-style-tools-status" role="status"></p>
</div>

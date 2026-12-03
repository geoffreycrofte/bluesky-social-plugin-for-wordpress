<?php
// Prevent direct access
if (!defined("ABSPATH")) {
    exit();
}

// Variables available from including method:
// $this (the BlueSky_Settings_Service instance)

// Get accounts
$accounts = $this->account_manager ? $this->account_manager->get_accounts() : [];

// Filter to only auto-syndicate accounts
$syndicate_accounts = array_filter($accounts, function ($account) {
    return !empty($account['auto_syndicate']);
});

// One sub-section per syndicated content type that has categories (or category-like taxonomies)
$type_labels = BlueSky_Helpers::get_content_type_choices();
$rule_types = BlueSky_Helpers::get_rule_post_types();
$types_without_rules = array_intersect_key(
    $type_labels,
    array_flip(array_diff(BlueSky_Helpers::get_syndication_post_types(), $rule_types))
);

// Terms of each taxonomy, read once for all accounts
$rule_taxonomies = [];
$taxonomy_terms = [];
foreach ($rule_types as $rule_type) {
    $rule_taxonomies[$rule_type] = BlueSky_Helpers::get_rule_taxonomies($rule_type);
    foreach ($rule_taxonomies[$rule_type] as $taxonomy) {
        if (!isset($taxonomy_terms[$taxonomy->name])) {
            $terms = get_terms(['taxonomy' => $taxonomy->name, 'hide_empty' => false]);
            $taxonomy_terms[$taxonomy->name] = is_wp_error($terms) ? [] : $terms;
        }
    }
}

// Descriptions name "posts" for posts, and stay generic for the other content types
$rule_modes = [
    'include' => [
        'legend' => __('Include Categories', 'social-integration-for-bluesky'),
        'description' => __('Only syndicate posts with at least one of these categories (OR logic).', 'social-integration-for-bluesky'),
        'description_other' => __('Only syndicate the content with at least one of these terms (OR logic).', 'social-integration-for-bluesky'),
    ],
    'exclude' => [
        'legend' => __('Exclude Categories', 'social-integration-for-bluesky'),
        'description' => __('Never syndicate posts with any of these categories (higher priority than include).', 'social-integration-for-bluesky'),
        'description_other' => __('Never syndicate the content with any of these terms (higher priority than include).', 'social-integration-for-bluesky'),
    ],
];
?>

<div class="bluesky-category-rules-section">
    <?php if (empty($accounts)) : ?>
        <p class="description">
            <?php esc_html_e('Connect at least one Bluesky account to configure category rules.', 'social-integration-for-bluesky'); ?>
        </p>
    <?php elseif (empty($syndicate_accounts)) : ?>
        <p class="description">
            <?php esc_html_e('Enable auto-syndicate on at least one account to configure category rules.', 'social-integration-for-bluesky'); ?>
        </p>
    <?php else : ?>
        <?php if (empty($rule_types)) : ?>
            <p class="description">
                <?php esc_html_e('None of the syndicated content types uses categories.', 'social-integration-for-bluesky'); ?>
            </p>
        <?php endif; ?>

        <?php if (!empty($types_without_rules)) : ?>
            <p class="description">
                <?php echo esc_html(sprintf(
                    /* translators: %s: list of content type names, e.g. "Pages, Recipes" */
                    __('These content types have no categories, so they are always sent: %s.', 'social-integration-for-bluesky'),
                    implode(', ', $types_without_rules)
                )); ?>
            </p>
        <?php endif; ?>

        <?php foreach ($rule_types ? $syndicate_accounts : [] as $account_id => $account) :
            $account_name = $account['name'] ?? __('Unknown Account', 'social-integration-for-bluesky');
            $account_handle = $account['handle'] ?? '';
        ?>
            <div class="bluesky-category-rules-account">
                <h4>
                    <?php echo esc_html($account_name); ?>
                    <?php if ($account_handle) : ?>
                        <span class="account-handle">
                            (<?php echo esc_html($account_handle); ?>)
                        </span>
                    <?php endif; ?>
                </h4>

                <?php foreach ($rule_types as $rule_type) :
                    $type_label = $type_labels[$rule_type] ?? $rule_type;
                    $type_rules = BlueSky_Helpers::get_category_rules_for_type($account['category_rules'] ?? [], $rule_type);
                    $taxonomies = $rule_taxonomies[$rule_type];
                    // Name each taxonomy when it is not plainly "Categories"
                    $show_taxonomy_names = count($taxonomies) > 1 || !isset($taxonomies['category']);
                ?>
                    <div class="bluesky-category-rules-type">
                        <h5>
                            <?php echo BlueSky_Helpers::get_content_type_icon_html($rule_type); // phpcs:ignore WordPress.Security.EscapeOutput -- escaped in the helper ?>
                            <?php echo esc_html($type_label); ?>
                        </h5>
                        <div class="category-include-exclude-container">
                            <?php foreach ($rule_modes as $mode => $mode_texts) : ?>
                                <fieldset class="bluesky-category-fieldset">
                                    <legend>
                                        <?php echo esc_html($mode_texts['legend']); ?>
                                        <span class="screen-reader-text"><?php echo esc_html(' (' . $type_label . ')'); ?></span>
                                    </legend>
                                    <p class="description">
                                        <?php echo esc_html('post' === $rule_type ? $mode_texts['description'] : $mode_texts['description_other']); ?>
                                    </p>
                                    <div class="categories-container">
                                        <?php foreach ($taxonomies as $taxonomy) : ?>
                                            <?php if ($show_taxonomy_names) : ?>
                                                <p class="bluesky-category-taxonomy" aria-hidden="true"><?php echo esc_html($taxonomy->labels->name); ?></p>
                                            <?php endif; ?>
                                            <?php if (empty($taxonomy_terms[$taxonomy->name])) : ?>
                                                <p class="small-description">
                                                    <?php echo esc_html(sprintf(
                                                        /* translators: %s: taxonomy name, e.g. "Categories" */
                                                        __('Nothing in “%s” yet.', 'social-integration-for-bluesky'),
                                                        $taxonomy->labels->name
                                                    )); ?>
                                                </p>
                                            <?php endif; ?>
                                            <?php foreach ($taxonomy_terms[$taxonomy->name] as $term) : ?>
                                                <label class="bluesky-category-label">
                                                    <input
                                                        type="checkbox"
                                                        name="bluesky_category_rules[<?php echo esc_attr($account_id); ?>][<?php echo esc_attr($rule_type); ?>][<?php echo esc_attr($mode); ?>][]"
                                                        value="<?php echo esc_attr($term->term_id); ?>"
                                                        <?php checked(in_array((int) $term->term_id, $type_rules[$mode], true)); ?>
                                                    />
                                                    <?php echo esc_html($term->name); ?>
                                                    <?php if ($show_taxonomy_names) : ?>
                                                        <span class="screen-reader-text"><?php echo esc_html('(' . $taxonomy->labels->singular_name . ')'); ?></span>
                                                    <?php endif; ?>
                                                    <span class="small-description">(<?php echo esc_html($term->count); ?>)</span>
                                                </label>
                                            <?php endforeach; ?>
                                        <?php endforeach; ?>
                                    </div>
                                </fieldset>
                            <?php endforeach; ?>
                        </div>
                    </div>
                <?php endforeach; ?>
            </div>
        <?php endforeach; ?>
    <?php endif; ?>
</div>

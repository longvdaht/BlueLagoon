<?php
/**
 * Call-to-action buttons below the content of a single project.
 *
 * Editors add any number of buttons (label, link, style, new tab) in the "Project Details" box.
 * Projects that were never saved with buttons show the defaults: "Contact us" and "Discover the Xpert-Series".
 * A link that starts with "/" points to the matching page in the visitor's language (Polylang).
 */

if (! defined('ABSPATH')) {
    exit;
}

const XCLEAR_PROJECT_BUTTONS_META = '_project_buttons';

/** Button styles from assets/scss/_button.scss. */
function xclear_project_button_styles(): array
{
    return [
        'primary'   => ['label' => __('Primary', 'xclear'), 'class' => 'btn'],
        'outline'   => ['label' => __('Outline', 'xclear'), 'class' => 'btn btn-outline'],
        'secondary' => ['label' => __('Secondary', 'xclear'), 'class' => 'btn btn-secondary'],
        'link'      => ['label' => __('Link', 'xclear'), 'class' => 'btn btn-link'],
    ];
}

/** Default buttons, labels translated with the given translate callback. */
function xclear_project_default_buttons(?callable $translate = null): array
{
    $t = $translate ?: fn(string $text): string => __($text, 'xclear'); // phpcs:ignore WordPress.WP.I18n

    return [
        ['label' => $t('Contact us'), 'url' => '/contact-us/', 'style' => 'primary', 'new_tab' => 0],
        ['label' => $t('Discover the Xpert-Series'), 'url' => '/product/', 'style' => 'outline', 'new_tab' => 0],
    ];
}

/** Buttons of a project; defaults when the project was never saved with buttons. */
function xclear_get_project_buttons(int $postId): array
{
    if (! metadata_exists('post', $postId, XCLEAR_PROJECT_BUTTONS_META)) {
        return xclear_project_default_buttons();
    }
    $buttons = get_post_meta($postId, XCLEAR_PROJECT_BUTTONS_META, true);

    return is_array($buttons) ? $buttons : [];
}

/** Resolves "/contact-us/" or "/product/" to the URL in the current language. */
function xclear_project_button_url(string $url): string
{
    if ($url === '' || $url[0] !== '/' || str_starts_with($url, '//')) {
        return $url;
    }

    $parts = explode('#', $url, 2);
    $path  = trim(strtok($parts[0], '?'), '/');
    $query = strpos($parts[0], '?') !== false ? '?' . substr($parts[0], strpos($parts[0], '?') + 1) : '';
    $hash  = isset($parts[1]) ? '#' . $parts[1] : '';

    $page = $path !== '' ? get_page_by_path($path) : null;
    if ($page) {
        $pageId = function_exists('pll_get_post') ? (pll_get_post($page->ID) ?: $page->ID) : $page->ID;
        return get_permalink($pageId) . $query . $hash;
    }

    foreach (get_post_types(['has_archive' => true], 'objects') as $type) {
        $slug = is_string($type->has_archive) ? $type->has_archive : ($type->rewrite['slug'] ?? $type->name);
        if ($path === trim($slug, '/')) {
            return get_post_type_archive_link($type->name) . $query . $hash;
        }
    }

    $home = function_exists('pll_home_url') ? pll_home_url() : home_url('/');

    return trailingslashit($home) . ltrim($url, '/');
}

/** Front end: the buttons below the project content. */
function xclear_render_project_buttons(int $postId): void
{
    $buttons = array_filter(xclear_get_project_buttons($postId), fn($b) => ! empty($b['label']) && ! empty($b['url']));
    if (! $buttons) {
        return;
    }
    $styles = xclear_project_button_styles();

    echo '<div class="project-buttons">';
    foreach ($buttons as $button) {
        $class = $styles[$button['style'] ?? '']['class'] ?? 'btn';
        printf(
            '<a class="%s" href="%s"%s>%s</a>',
            esc_attr($class),
            esc_url(xclear_project_button_url($button['url'])),
            ! empty($button['new_tab']) ? ' target="_blank" rel="noopener"' : '',
            esc_html($button['label'])
        );
    }
    echo '</div>';
}

/** Translates a theme string into the language of the post being edited (admin defaults). */
function xclear_project_translator(int $postId): callable
{
    $locale = function_exists('pll_get_post_language') ? pll_get_post_language($postId, 'locale') : '';
    $mo     = new MO();
    if ($locale) {
        $mo->import_from_file(get_template_directory() . "/languages/xclear-{$locale}.mo");
    }

    return fn(string $text): string => $mo->translate($text);
}

/** Admin: one table row for the button repeater inside the "Project Details" box. */
function xclear_project_buttons_field(WP_Post $post): void
{
    $buttons = metadata_exists('post', $post->ID, XCLEAR_PROJECT_BUTTONS_META)
        ? xclear_get_project_buttons($post->ID)
        : xclear_project_default_buttons(xclear_project_translator($post->ID));
    $styles  = xclear_project_button_styles();

    $row = function ($index, array $button) use ($styles): string {
        $name = 'project_buttons[' . $index . ']';
        ob_start(); ?>
        <div class="xclear-project-button" style="display:flex;gap:8px;align-items:center;margin-bottom:8px;flex-wrap:wrap;">
            <span class="dashicons dashicons-menu xclear-project-button-handle" style="cursor:move;color:#999;" title="<?php esc_attr_e('Drag to reorder', 'xclear'); ?>"></span>
            <input type="text" name="<?php echo esc_attr($name); ?>[label]" value="<?php echo esc_attr($button['label'] ?? ''); ?>" placeholder="<?php esc_attr_e('Label', 'xclear'); ?>" style="width:220px;" />
            <input type="text" name="<?php echo esc_attr($name); ?>[url]" value="<?php echo esc_attr($button['url'] ?? ''); ?>" placeholder="/contact-us/ or https://…" style="width:260px;" />
            <select name="<?php echo esc_attr($name); ?>[style]">
                <?php foreach ($styles as $key => $style) : ?>
                    <option value="<?php echo esc_attr($key); ?>" <?php selected($button['style'] ?? 'primary', $key); ?>><?php echo esc_html($style['label']); ?></option>
                <?php endforeach; ?>
            </select>
            <label><input type="checkbox" name="<?php echo esc_attr($name); ?>[new_tab]" value="1" <?php checked(! empty($button['new_tab'])); ?> /> <?php esc_html_e('New tab', 'xclear'); ?></label>
            <button type="button" class="button-link button-link-delete xclear-project-button-remove"><?php esc_html_e('Remove', 'xclear'); ?></button>
        </div>
        <?php
        return ob_get_clean();
    };
    ?>
    <tr>
        <th><label><?php esc_html_e('Buttons', 'xclear'); ?></label></th>
        <td>
            <input type="hidden" name="project_buttons_present" value="1" />
            <div id="xclear-project-buttons">
                <?php foreach (array_values($buttons) as $i => $button) {
                    echo $row($i, $button); // phpcs:ignore WordPress.Security.EscapeOutput -- escaped in $row
                } ?>
            </div>
            <script type="text/html" id="tmpl-xclear-project-button"><?php echo $row('__i__', ['style' => 'primary']); // phpcs:ignore WordPress.Security.EscapeOutput ?></script>
            <button type="button" class="button" id="xclear-project-button-add"><?php esc_html_e('Add button', 'xclear'); ?></button>
            <p class="description"><?php esc_html_e('Shown below the project content. A link starting with "/" (e.g. /contact-us/ or /product/) opens the page in the visitor\'s language. Remove all buttons to show none.', 'xclear'); ?></p>
            <script>
                jQuery(function ($) {
                    var $list = $('#xclear-project-buttons');
                    var next = $list.children().length;
                    $('#xclear-project-button-add').on('click', function () {
                        $list.append($('#tmpl-xclear-project-button').html().replace(/__i__/g, 'n' + (next++)));
                    });
                    $list.on('click', '.xclear-project-button-remove', function () {
                        $(this).closest('.xclear-project-button').remove();
                    });
                    if ($.fn.sortable) {
                        $list.sortable({ handle: '.xclear-project-button-handle' });
                    }
                });
            </script>
        </td>
    </tr>
    <?php
}

/** Admin: save the buttons (called from xclear_save_project_details after the nonce check). */
function xclear_save_project_buttons(int $postId): void
{
    if (empty($_POST['project_buttons_present'])) {
        return;
    }
    $styles  = xclear_project_button_styles();
    $buttons = [];
    foreach ((array) wp_unslash($_POST['project_buttons'] ?? []) as $button) {
        $label = sanitize_text_field($button['label'] ?? '');
        $url   = trim((string) ($button['url'] ?? ''));
        $url   = $url !== '' && $url[0] === '/' ? sanitize_text_field($url) : esc_url_raw($url);
        if ($label === '' || $url === '') {
            continue;
        }
        $buttons[] = [
            'label'   => $label,
            'url'     => $url,
            'style'   => isset($styles[$button['style'] ?? '']) ? $button['style'] : 'primary',
            'new_tab' => empty($button['new_tab']) ? 0 : 1,
        ];
    }
    update_post_meta($postId, XCLEAR_PROJECT_BUTTONS_META, $buttons);
}

add_action('admin_enqueue_scripts', function ($hook) {
    if (in_array($hook, ['post.php', 'post-new.php'], true) && get_post_type() === 'project') {
        wp_enqueue_script('jquery-ui-sortable');
    }
});

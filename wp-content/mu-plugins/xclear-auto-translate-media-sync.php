<?php
/**
 * Auto Translate add-on: copy images/media from the English content to its
 * translations. Texts are never touched and no API is called.
 */

defined('ABSPATH') || exit;

class XclearMediaSync
{
    private const AJAX_ACTION  = 'xclear_media_sync';
    private const NONCE_ACTION = 'xclear_media_sync_nonce';

    private const MEDIA_EXT = ['jpg', 'jpeg', 'png', 'gif', 'webp', 'avif', 'svg', 'mp4', 'webm', 'mov', 'ogv'];
    private const DOC_EXT   = ['pdf', 'doc', 'docx', 'xls', 'xlsx', 'ppt', 'pptx', 'zip'];

    /** Non-media settings that decide which media is displayed. */
    private const SWITCH_KEYS = ['bg_type'];

    private const PRODUCT_IMAGE_FIELDS = [
        'product_gallery',
        'product_specs_image',
        'product_specs_image_mobile',
        'product_spare_parts_image',
        'product_spare_parts_image_mobile',
        'product_data_table_image',
        'product_data_table_image_mobile',
    ];
    private const PRODUCT_FILE_FIELDS = ['product_manuals_file', 'product_leaflet_file'];
    private const TERM_IMAGE_FIELDS   = ['product_category_image', 'product_category_banner_image'];

    private bool $docs = false;
    private array $changes = [];
    private array $notes = [];

    public function __construct()
    {
        add_action('xclear_autotranslate_after_translate_area', [$this, 'renderBox']);
        add_action('wp_ajax_' . self::AJAX_ACTION, [$this, 'ajaxHandler']);
    }

    // ── AJAX ──────────────────────────────────────────────────────────────────

    public function ajaxHandler(): void
    {
        check_ajax_referer(self::NONCE_ACTION, 'nonce');

        if (! current_user_can('manage_options')) {
            wp_send_json_error(['message' => 'Unauthorized.']);
        }
        if (! function_exists('pll_get_post_translations')) {
            wp_send_json_error(['message' => 'Polylang not available.']);
        }

        $langs      = array_intersect(
            array_filter(explode(',', sanitize_text_field($_POST['langs'] ?? ''))),
            $this->targetLanguages()
        );
        $dryRun     = ! empty($_POST['dry_run']);
        $this->docs = ! empty($_POST['include_docs']);

        if (empty($langs)) {
            wp_send_json_error(['message' => 'Select at least one language.']);
        }

        @set_time_limit(300);

        if (! empty($_POST['categories'])) {
            wp_send_json_success(['log' => $this->syncCategoryImages($langs, $dryRun)]);
        }

        $post = get_post((int) ($_POST['post_id'] ?? 0));
        if (! $post || pll_get_post_language($post->ID) !== pll_default_language()) {
            wp_send_json_error(['message' => 'English source post not found.']);
        }

        $log          = ["▸ [{$post->ID}] " . ($post->post_title ?: '(no title)')];
        $translations = pll_get_post_translations($post->ID);

        foreach ($langs as $lang) {
            $targetId = (int) ($translations[$lang] ?? 0);
            if (! $targetId || ! get_post($targetId)) {
                $log[] = "  [{$lang}] No translation yet — skipped.";
                continue;
            }

            $this->changes = $this->notes = [];

            $this->syncElementor($post->ID, $targetId, $dryRun);
            $this->syncPostMedia($post, $targetId, $dryRun);

            if ($this->changes && ! $dryRun) {
                clean_post_cache($targetId);
            }

            $count = count($this->changes);
            $log[] = "  [{$lang}] → post #{$targetId}: " . ($count
                ? ($dryRun ? "[DRY RUN] {$count} item(s) would change" : "✓ {$count} item(s) updated")
                : 'already in sync');
            foreach ($this->changes as $line) {
                $log[] = "      • {$line}";
            }
            foreach (array_unique($this->notes) as $line) {
                $log[] = "      ⚠ {$line}";
            }
        }

        $cssDir = wp_upload_dir()['basedir'] . '/elementor/css';
        if (! $dryRun && is_dir($cssDir) && ! wp_is_writable($cssDir)) {
            $log[] = '  ✘ uploads/elementor/css is not writable — the layout of synced pages may break. Fix the folder permissions.';
        }

        wp_send_json_success(['log' => $log]);
    }

    // ── Elementor content ─────────────────────────────────────────────────────

    private function syncElementor(int $sourceId, int $targetId, bool $dryRun): void
    {
        $source = json_decode((string) get_post_meta($sourceId, '_elementor_data', true), true);
        if (! is_array($source) || ! $source) {
            return;
        }
        $target = json_decode((string) get_post_meta($targetId, '_elementor_data', true), true);
        if (! is_array($target) || ! $target) {
            $this->notes[] = 'The translation has no Elementor content — translate this page first.';
            return;
        }

        $sourceFlat = $this->flatten($source);
        $targetFlat = $this->flatten($target);
        // Copies whose element ids were regenerated can only be paired by
        // position, which is safe only when both trees have the same shape.
        $sameShape = array_column($sourceFlat, 'type') === array_column($targetFlat, 'type');

        $byId = [];
        foreach ($sourceFlat as $i => $el) {
            $byId[$el['id']] = $i;
        }

        $used   = [];
        $index  = 0;
        $before = count($this->changes);

        $walk = function (array &$elements) use (&$walk, &$index, &$used, $byId, $sourceFlat, $sameShape): void {
            foreach ($elements as &$el) {
                $position = $index++;
                $match    = $byId[$el['id'] ?? ''] ?? ($sameShape ? $position : null);

                if ($match !== null) {
                    $used[$match] = true;
                    $settings     = is_array($el['settings'] ?? null) ? $el['settings'] : [];
                    $changed      = count($this->changes);
                    $this->mergeMedia($settings, $sourceFlat[$match]['settings'], $sourceFlat[$match]['name']);
                    if (count($this->changes) > $changed) {
                        $el['settings'] = $settings;
                    }
                }
                if (! empty($el['elements']) && is_array($el['elements'])) {
                    $walk($el['elements']);
                }
            }
        };
        $walk($target);

        $missing = count($sourceFlat) - count($used);
        if ($missing > 0) {
            $this->notes[] = "{$missing} section(s)/widget(s) of the English page do not exist in this translation. Their images were not copied — translate the page again to add them.";
        }

        if (count($this->changes) > $before && ! $dryRun) {
            update_post_meta($targetId, '_elementor_data', wp_slash(wp_json_encode($target, JSON_UNESCAPED_UNICODE)));
            delete_post_meta($targetId, '_elementor_css');
            delete_post_meta($targetId, '_elementor_element_cache');
        }
    }

    private function flatten(array $elements, array &$out = []): array
    {
        foreach ($elements as $el) {
            $name  = $el['widgetType'] ?? $el['elType'] ?? '';
            $out[] = [
                'id'       => $el['id'] ?? '',
                'name'     => $name,
                'type'     => ($el['elType'] ?? '') . '/' . $name . '/' . count($el['elements'] ?? []),
                'settings' => is_array($el['settings'] ?? null) ? $el['settings'] : [],
            ];
            if (! empty($el['elements']) && is_array($el['elements'])) {
                $this->flatten($el['elements'], $out);
            }
        }
        return $out;
    }

    /** Copy only media values from $source into $target; everything else stays. */
    private function mergeMedia(array &$target, array $source, string $label): void
    {
        foreach (array_unique(array_merge(array_keys($source), array_keys($target))) as $key) {
            if ($key === '__dynamic__' || $key === '__globals__') {
                continue;
            }
            $s    = $source[$key] ?? null;
            $t    = $target[$key] ?? null;
            $path = "{$label} › {$key}";

            if (in_array($key, self::SWITCH_KEYS, true)) {
                if ($s !== $t) {
                    $this->replace($target, $key, $s, $path, (string) ($t ?? 'default'), (string) ($s ?? 'default'));
                }
                continue;
            }

            if ($this->isMedia($s) || $this->isMedia($t)) {
                // A link that now points to a page (or the reverse) is a link
                // change, not a media change.
                if (! $this->isReplaceable($s) || ! $this->isReplaceable($t)) {
                    continue;
                }
                $old = $this->urls($t);
                $new = $this->urls($s);
                if ($old === $new) {
                    continue;
                }
                if (! $this->docs && array_filter(array_merge($old, $new), [$this, 'isDoc'])) {
                    continue;
                }
                $this->replace($target, $key, $s, $path, $this->names($old), $this->names($new));
                continue;
            }

            if (! is_array($s) || ! is_array($t)) {
                continue;
            }

            if ($this->isRepeater($s) || $this->isRepeater($t)) {
                $this->mergeRepeater($t, $s, $path);
            } else {
                $this->mergeMedia($t, $s, $path);
            }
            $target[$key] = $t;
        }
    }

    private function mergeRepeater(array &$target, array $source, string $label): void
    {
        $byId = [];
        foreach ($source as $i => $item) {
            if (! empty($item['_id'])) {
                $byId[$item['_id']] = $i;
            }
        }
        $sameCount = count($source) === count($target);
        $used      = [];

        foreach ($target as $i => &$item) {
            $match = $byId[$item['_id'] ?? ''] ?? ($sameCount ? $i : null);
            if ($match === null || ! isset($source[$match]) || ! is_array($item)) {
                continue;
            }
            $used[$match] = true;
            $this->mergeMedia($item, $source[$match], $label . ' #' . ($i + 1));
        }
        unset($item);

        if (count($used) < count($source)) {
            $this->notes[] = "{$label}: English has item(s) that the translation does not have. Translate the page again to add them.";
        }
    }

    private function replace(array &$target, $key, $value, string $path, string $old, string $new): void
    {
        $this->changes[] = "{$path}: {$old} → {$new}";
        if ($value === null) {
            unset($target[$key]);
        } else {
            $target[$key] = $value;
        }
    }

    /** Media control, uploaded/library icon, or media gallery. */
    private function isMedia($value): bool
    {
        if (! is_array($value) || ! $value) {
            return false;
        }
        if (array_key_exists('library', $value) && array_key_exists('value', $value)) {
            return true;
        }
        if (array_key_exists('url', $value)) {
            $ext = $this->ext((string) $value['url']);
            // Link controls have no "id", so they only count when they point at a file.
            return array_key_exists('id', $value) || in_array($ext, self::MEDIA_EXT, true) || in_array($ext, self::DOC_EXT, true);
        }
        foreach ($value as $key => $item) {
            if (! is_int($key) || ! is_array($item) || isset($item['_id']) || ! array_key_exists('url', $item)) {
                return false;
            }
        }
        return true;
    }

    private function isReplaceable($value): bool
    {
        return $value === null || $value === [] || $value === '' || $this->isMedia($value)
            || (is_array($value) && array_key_exists('url', $value) && $value['url'] === '');
    }

    private function isRepeater(array $value): bool
    {
        $first = reset($value);
        return is_array($first) && isset($first['_id']);
    }

    private function urls($value): array
    {
        if (! is_array($value) || ! $value) {
            return [];
        }
        if (array_key_exists('library', $value)) {
            $icon = $value['value'] ?? '';
            return array_filter([is_array($icon) ? (string) ($icon['url'] ?? '') : (string) $icon]);
        }
        if (array_key_exists('url', $value)) {
            return array_filter([(string) $value['url']]);
        }
        return array_values(array_filter(array_map(fn($item) => (string) ($item['url'] ?? ''), $value)));
    }

    private function ext(string $url): string
    {
        return strtolower(pathinfo((string) parse_url($url, PHP_URL_PATH), PATHINFO_EXTENSION));
    }

    private function isDoc(string $url): bool
    {
        return in_array($this->ext($url), self::DOC_EXT, true);
    }

    private function names(array $urls): string
    {
        return $urls ? implode(', ', array_map('basename', $urls)) : '(none)';
    }

    // ── Featured image, product and project fields ────────────────────────────

    private function syncPostMedia(\WP_Post $source, int $targetId, bool $dryRun): void
    {
        $this->syncMeta('post', $source->ID, $targetId, '_thumbnail_id', 'Featured image', $dryRun);

        if ($source->post_type === 'project') {
            $this->syncMeta('post', $source->ID, $targetId, '_project_image', 'Project image', $dryRun);
        }

        if ($source->post_type !== 'product') {
            return;
        }

        $fields = array_merge(self::PRODUCT_IMAGE_FIELDS, $this->docs ? self::PRODUCT_FILE_FIELDS : []);
        foreach ($fields as $field) {
            $this->syncMeta('post', $source->ID, $targetId, $field, $field, $dryRun);
        }

        // Video rows are paired by position; captions are translated, so keep them.
        $rows = (int) get_post_meta($source->ID, 'product_installation_videos', true);
        if ($rows !== (int) get_post_meta($targetId, 'product_installation_videos', true)) {
            $this->notes[] = 'Installation videos: the number of rows differs from English — translate the product again.';
            return;
        }
        for ($i = 0; $i < $rows; $i++) {
            foreach (['video_thumbnail', 'video_url'] as $sub) {
                $field = "product_installation_videos_{$i}_{$sub}";
                $this->syncMeta('post', $source->ID, $targetId, $field, 'Installation video #' . ($i + 1) . " {$sub}", $dryRun);
            }
        }
    }

    private function syncMeta(string $type, int $sourceId, int $targetId, string $key, string $label, bool $dryRun): void
    {
        $new = get_metadata($type, $sourceId, $key, true);
        $old = get_metadata($type, $targetId, $key, true);

        // Loose on int/string ids inside galleries, and '' equals "not set".
        if ($this->normalize($new) === $this->normalize($old)) {
            return;
        }

        $this->changes[] = "{$label}: {$this->describe($old)} → {$this->describe($new)}";

        if ($dryRun) {
            return;
        }
        if ($this->normalize($new) === '') {
            delete_metadata($type, $targetId, $key);
            return;
        }
        update_metadata($type, $targetId, $key, wp_slash($new));

        // ACF's field-key reference, so ACF recognises the value.
        $reference = get_metadata($type, $sourceId, "_{$key}", true);
        if (is_string($reference) && strpos($reference, 'field_') === 0) {
            update_metadata($type, $targetId, "_{$key}", $reference);
        }
    }

    private function normalize($value)
    {
        if (is_array($value)) {
            return $value ? array_map('strval', $value) : '';
        }
        return (string) $value;
    }

    private function describe($value): string
    {
        if ($this->normalize($value) === '') {
            return '(none)';
        }
        $names = array_map(function ($item) {
            if (is_numeric($item)) {
                $file = get_attached_file((int) $item);
                return $file ? basename($file) : "#{$item}";
            }
            return basename((string) $item) ?: (string) $item;
        }, (array) $value);

        return implode(', ', $names);
    }

    // ── Product category images ───────────────────────────────────────────────

    private function syncCategoryImages(array $langs, bool $dryRun): array
    {
        $log   = ['▸ Product category images'];
        $terms = get_terms(['taxonomy' => 'product_category', 'hide_empty' => false, 'lang' => pll_default_language()]);

        if (is_wp_error($terms)) {
            $log[] = '  ✘ ' . $terms->get_error_message();
            return $log;
        }

        $total = 0;
        foreach ($terms as $term) {
            foreach ($langs as $lang) {
                $targetId = (int) pll_get_term($term->term_id, $lang);
                if (! $targetId || $targetId === $term->term_id) {
                    continue;
                }
                $this->changes = [];
                foreach (self::TERM_IMAGE_FIELDS as $field) {
                    $this->syncMeta('term', $term->term_id, $targetId, $field, $field, $dryRun);
                }
                foreach ($this->changes as $line) {
                    $log[] = "  [{$lang}] {$term->name} — {$line}";
                    $total++;
                }
            }
        }

        $log[] = $total
            ? ($dryRun ? "  [DRY RUN] {$total} category image(s) would change." : "  ✓ {$total} category image(s) updated.")
            : '  Category images already in sync.';

        return $log;
    }

    // ── Admin box ─────────────────────────────────────────────────────────────

    private function targetLanguages(): array
    {
        return array_values(array_diff(pll_languages_list(), [pll_default_language()]));
    }

    public function renderBox(): void
    {
        if (! function_exists('pll_get_post_translations')) {
            return;
        }

        $types = [
            'page'              => 'Pages',
            'product'           => 'Products',
            'project'           => 'Projects',
            'post'              => 'Posts',
            'elementor_library' => 'Elementor templates',
        ];
        $groups = [];
        foreach ($types as $type => $label) {
            $args = [
                'post_type'   => $type,
                'post_status' => 'publish',
                'numberposts' => -1,
                'lang'        => pll_default_language(),
                'orderby'     => 'title',
                'order'       => 'ASC',
            ];
            if ($type === 'elementor_library') {
                $args['meta_query'] = [[
                    'key'     => '_elementor_template_type',
                    'value'   => ['header', 'footer', 'archive'],
                    'compare' => 'IN',
                ]];
            }
            $posts = get_posts($args);
            if ($posts) {
                $groups[$label] = $posts;
            }
        }
        ?>
        <div class="postbox" id="ms-box" style="padding:0 20px 20px">
            <h2 class="hndle" style="padding:12px 0"><span>🖼️ Sync images</span></h2>
            <p class="description" style="margin-top:0">
                Use this after changing only images on the English version. Images, background videos and icons are copied to the translations; texts are not changed.
                <strong>English replaces the images of the translations.</strong> No API calls, no cost.
            </p>

            <p>
                <strong style="margin-right:10px">Languages:</strong>
                <?php foreach ($this->targetLanguages() as $lang): ?>
                    <label style="margin-right:14px"><input type="checkbox" class="ms-lang" value="<?php echo esc_attr($lang); ?>" checked> <?php echo esc_html(strtoupper($lang)); ?></label>
                <?php endforeach; ?>
            </p>
            <p>
                <label style="display:block"><input type="checkbox" id="ms-dryrun" checked> Dry run <span style="color:#999">(only list what would change — untick to apply)</span></label>
                <label style="display:block"><input type="checkbox" id="ms-categories"> Also sync product category images</label>
                <label style="display:block"><input type="checkbox" id="ms-docs"> Also sync downloadable files <span style="color:#999">(PDF manuals, leaflets…)</span></label>
            </p>

            <p style="display:flex;gap:8px;align-items:center;flex-wrap:wrap">
                <input type="search" id="ms-filter" placeholder="Search by title…" style="min-width:280px">
                <button type="button" class="button" id="ms-select-all">Select all shown</button>
                <button type="button" class="button" id="ms-deselect-all">Deselect all</button>
            </p>
            <div style="max-height:320px;overflow-y:auto;border:1px solid #dcdcde;border-radius:4px;padding:4px 12px">
                <?php foreach ($groups as $label => $posts): ?>
                    <div class="ms-group">
                        <p style="margin:8px 0 4px"><strong><?php echo esc_html($label); ?></strong></p>
                        <?php foreach ($posts as $p): ?>
                            <label class="ms-item" style="display:block;padding:2px 0">
                                <input type="checkbox" class="ms-post" value="<?php echo (int) $p->ID; ?>">
                                <?php echo esc_html($p->post_title ?: '(no title)'); ?> <span style="color:#999">#<?php echo (int) $p->ID; ?></span>
                            </label>
                        <?php endforeach; ?>
                    </div>
                <?php endforeach; ?>
            </div>

            <p style="display:flex;gap:8px;align-items:center;margin-bottom:0">
                <button type="button" class="button button-primary" id="ms-run">▶ Sync images</button>
                <span id="ms-status" style="color:#666;font-size:13px"></span>
            </p>
        </div>

        <script>
        jQuery(function ($) {
            function log(msg) {
                const el   = document.getElementById('at-log');
                const line = document.createElement('span');
                document.getElementById('at-log-wrap').style.display = 'block';
                if (msg.includes('✘')) line.style.color = '#f86368';
                else if (msg.includes('⚠') || msg.includes('DRY RUN')) line.style.color = '#dba617';
                else if (msg.includes('✓')) line.style.color = '#46b450';
                line.textContent = msg + '\n';
                el.appendChild(line);
                el.scrollTop = el.scrollHeight;
            }

            $('#ms-filter').on('input', function () {
                const term = this.value.toLowerCase();
                $('#ms-box .ms-item').each(function () {
                    $(this).toggle($(this).text().toLowerCase().includes(term));
                });
                $('#ms-box .ms-group').each(function () {
                    $(this).show().toggle($(this).find('.ms-item').filter(function () { return this.style.display !== 'none'; }).length > 0);
                });
            });
            $('#ms-select-all').on('click', function () {
                $('#ms-box .ms-item').filter(function () { return this.style.display !== 'none'; }).find('input').prop('checked', true);
            });
            $('#ms-deselect-all').on('click', function () { $('#ms-box .ms-post').prop('checked', false); });

            $('#ms-run').on('click', function () {
                const button = $(this);
                const base = {
                    action:       <?php echo wp_json_encode(self::AJAX_ACTION); ?>,
                    nonce:        <?php echo wp_json_encode(wp_create_nonce(self::NONCE_ACTION)); ?>,
                    langs:        $('.ms-lang:checked').map(function () { return this.value; }).get().join(','),
                    dry_run:      $('#ms-dryrun').is(':checked') ? 1 : 0,
                    include_docs: $('#ms-docs').is(':checked') ? 1 : 0
                };
                const jobs = $('.ms-post:checked').map(function () { return { post_id: this.value }; }).get();
                if ($('#ms-categories').is(':checked')) jobs.unshift({ categories: 1 });

                if (!base.langs) { alert('Select at least one language.'); return; }
                if (!jobs.length) { alert('Select at least one item.'); return; }

                button.prop('disabled', true);
                log('── Sync images' + (base.dry_run ? ' (DRY RUN)' : '') + ' ──');
                let done = 0, failed = 0;

                (function next() {
                    if (done === jobs.length) {
                        button.prop('disabled', false);
                        $('#ms-status').text(failed ? '✘ Finished with ' + failed + ' error(s)' : '✓ Done');
                        return;
                    }
                    $('#ms-status').text('Syncing ' + (done + 1) + ' / ' + jobs.length + '…');
                    $.post(ajaxurl, $.extend({}, base, jobs[done]))
                        .done(function (res) {
                            if (res.success) {
                                res.data.log.forEach(log);
                            } else {
                                failed++;
                                log('  ✘ ' + (res.data && res.data.message ? res.data.message : 'Unknown error'));
                            }
                        })
                        .fail(function (xhr) { failed++; log('  ✘ HTTP ' + xhr.status); })
                        .always(function () { done++; next(); });
                }());
            });
        });
        </script>
        <?php
    }
}

new XclearMediaSync();

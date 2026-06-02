<?php
/**
 * Plugin Name: WP Preload Manager
 * Plugin URI: https://github.com/PedramDev/wp-preload-manager
 * Description: Manage image preload rules for the homepage, exact URLs, URL patterns, post types, categories, taxonomy archives, WooCommerce terms, and custom page conditions. Built for improving LCP on WordPress and WooCommerce sites.
 * Version: 1.1.0
 * Requires at least: 5.8
 * Requires PHP: 7.4
 * Author: Pedram Karimi
 * Author URI: https://github.com/PedramDev/
 * License: GPLv2 or later
 * License URI: https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain: wp-preload-manager
 * Domain Path: /languages
 * Update URI: https://github.com/PedramDev/wp-preload-manager
 */

if (!defined('ABSPATH')) {
    exit;
}

final class WP_Preload_Manager
{
    private const VERSION = '1.1.0';
    private const OPTION_KEY = 'wp_preload_manager_rules';
    private const LEGACY_OPTION_KEY = 'ghaborg_preload_manager_rules';
    private const SETTINGS_GROUP = 'wp_preload_manager_group';
    private const MENU_SLUG = 'wp-preload-manager';

    public function __construct()
    {
        add_action('plugins_loaded', [$this, 'load_textdomain']);
        add_action('admin_init', [$this, 'maybe_migrate_legacy_rules']);
        add_action('admin_menu', [$this, 'add_settings_page']);
        add_action('admin_init', [$this, 'register_settings']);
        add_filter('plugin_action_links_' . plugin_basename(__FILE__), [$this, 'add_plugin_action_links']);
        add_action('wp_head', [$this, 'print_preload_links'], 1);
    }

    public function load_textdomain(): void
    {
        load_plugin_textdomain('wp-preload-manager', false, dirname(plugin_basename(__FILE__)) . '/languages');
    }

    public function maybe_migrate_legacy_rules(): void
    {
        if (get_option(self::OPTION_KEY, null) !== null) {
            return;
        }

        $legacy_rules = get_option(self::LEGACY_OPTION_KEY, null);
        if (is_array($legacy_rules) && !empty($legacy_rules)) {
            update_option(self::OPTION_KEY, $legacy_rules, false);
        }
    }

    public function add_settings_page(): void
    {
        add_options_page(
            __('WP Preload Manager', 'wp-preload-manager'),
            __('WP Preload Manager', 'wp-preload-manager'),
            'manage_options',
            self::MENU_SLUG,
            [$this, 'render_settings_page']
        );
    }

    public function register_settings(): void
    {
        register_setting(
            self::SETTINGS_GROUP,
            self::OPTION_KEY,
            [
                'type'              => 'array',
                'sanitize_callback' => [$this, 'sanitize_rules'],
                'default'           => [],
            ]
        );
    }

    public function add_plugin_action_links(array $links): array
    {
        $settings_link = sprintf(
            '<a href="%s">%s</a>',
            esc_url(admin_url('options-general.php?page=' . self::MENU_SLUG)),
            esc_html__('Settings', 'wp-preload-manager')
        );

        array_unshift($links, $settings_link);
        return $links;
    }

    public function sanitize_rules($input): array
    {
        if (!is_array($input)) {
            return [];
        }

        $clean = [];
        $valid_conditions = array_keys($this->get_conditions());
        $allowed_fetchpriority = ['', 'high', 'low', 'auto'];
        $allowed_types = ['', 'image/avif', 'image/webp', 'image/jpeg', 'image/png', 'image/svg+xml'];

        foreach ($input as $rule) {
            if (!is_array($rule)) {
                continue;
            }

            $enabled = !empty($rule['enabled']) ? 1 : 0;
            $condition = isset($rule['condition']) ? sanitize_key((string) $rule['condition']) : '';
            $value = isset($rule['value']) ? sanitize_text_field(wp_unslash((string) $rule['value'])) : '';
            $media = isset($rule['media']) ? sanitize_text_field(wp_unslash((string) $rule['media'])) : '';
            $type = isset($rule['type']) ? sanitize_text_field(wp_unslash((string) $rule['type'])) : '';
            $fetchpriority = isset($rule['fetchpriority']) ? sanitize_key((string) $rule['fetchpriority']) : '';
            $urls_raw = isset($rule['urls']) ? wp_unslash((string) $rule['urls']) : '';
            $imagesrcset_raw = isset($rule['imagesrcset']) ? wp_unslash((string) $rule['imagesrcset']) : '';
            $imagesizes = isset($rule['imagesizes']) ? sanitize_text_field(wp_unslash((string) $rule['imagesizes'])) : '';

            if (!in_array($condition, $valid_conditions, true)) {
                continue;
            }

            $urls = $this->sanitize_multiline_urls($urls_raw);
            if (empty($urls)) {
                continue;
            }

            $imagesrcset = $this->sanitize_srcset($imagesrcset_raw);

            if (!in_array($fetchpriority, $allowed_fetchpriority, true)) {
                $fetchpriority = '';
            }

            if (!in_array($type, $allowed_types, true)) {
                $type = '';
            }

            $clean[] = [
                'enabled'       => $enabled,
                'condition'     => $condition,
                'value'         => $value,
                'urls'          => implode("\n", array_unique($urls)),
                'media'         => $media,
                'type'          => $type,
                'fetchpriority' => $fetchpriority,
                'imagesrcset'   => $imagesrcset,
                'imagesizes'    => $imagesizes,
            ];
        }

        return $clean;
    }

    private function sanitize_multiline_urls(string $input): array
    {
        $urls = [];
        $lines = preg_split('/\r\n|\r|\n/', $input);

        foreach ($lines as $line) {
            $url = trim((string) $line);
            if ($url === '') {
                continue;
            }

            $url = esc_url_raw($url);
            if ($url !== '') {
                $urls[] = $url;
            }
        }

        return $urls;
    }

    private function sanitize_srcset(string $input): string
    {
        $input = trim($input);
        if ($input === '') {
            return '';
        }

        $items = array_map('trim', explode(',', $input));
        $clean_items = [];

        foreach ($items as $item) {
            if ($item === '') {
                continue;
            }

            $parts = preg_split('/\s+/', $item);
            if (empty($parts[0])) {
                continue;
            }

            $url = esc_url_raw($parts[0]);
            if ($url === '') {
                continue;
            }

            $descriptor = isset($parts[1]) ? sanitize_text_field($parts[1]) : '';
            $clean_items[] = trim($url . ' ' . $descriptor);
        }

        return implode(', ', $clean_items);
    }

    private function get_conditions(): array
    {
        return [
            'front_page'       => __('Homepage / front page', 'wp-preload-manager'),
            'blog_home'        => __('Posts page / blog home', 'wp-preload-manager'),
            'exact_path'       => __('Exact URL path, for example /shop/', 'wp-preload-manager'),
            'path_contains'    => __('URL path contains text', 'wp-preload-manager'),
            'path_regex'       => __('Regex match on URL path', 'wp-preload-manager'),
            'singular_id'      => __('Specific post, page, or product by ID', 'wp-preload-manager'),
            'post_type'        => __('All single items of a post type', 'wp-preload-manager'),
            'post_category'    => __('Blog posts inside a category', 'wp-preload-manager'),
            'category_archive' => __('Blog category archive page', 'wp-preload-manager'),
            'taxonomy_archive' => __('Taxonomy archive page, for example product_cat:iphone', 'wp-preload-manager'),
            'has_term'         => __('Single item with a taxonomy term, for example product_cat:iphone', 'wp-preload-manager'),
            'all_singular'     => __('All single pages/posts/products', 'wp-preload-manager'),
            'all_archives'     => __('All archive pages', 'wp-preload-manager'),
        ];
    }

    public function render_settings_page(): void
    {
        if (!current_user_can('manage_options')) {
            return;
        }

        $rules = get_option(self::OPTION_KEY, []);
        if (!is_array($rules)) {
            $rules = [];
        }

        $conditions = $this->get_conditions();
        ?>
        <div class="wrap wppm-wrap">
            <h1><?php echo esc_html__('WP Preload Manager', 'wp-preload-manager'); ?></h1>
            <p>
                <?php echo esc_html__('Create targeted preload rules for LCP images, hero banners, Elementor background slides, WooCommerce category headers, and other critical images.', 'wp-preload-manager'); ?>
            </p>
            <p>
                <?php echo wp_kses_post(__('Each matching rule prints a controlled <code>&lt;link rel="preload" as="image"&gt;</code> tag in the page head.', 'wp-preload-manager')); ?>
            </p>

            <form method="post" action="options.php">
                <?php settings_fields(self::SETTINGS_GROUP); ?>

                <table class="widefat fixed striped" id="wppm-rules-table">
                    <thead>
                    <tr>
                        <th style="width:72px;"><?php echo esc_html__('Enabled', 'wp-preload-manager'); ?></th>
                        <th style="width:230px;"><?php echo esc_html__('Condition', 'wp-preload-manager'); ?></th>
                        <th><?php echo esc_html__('Condition value', 'wp-preload-manager'); ?></th>
                        <th><?php echo esc_html__('Image URL(s)', 'wp-preload-manager'); ?></th>
                        <th style="width:155px;"><?php echo esc_html__('Media', 'wp-preload-manager'); ?></th>
                        <th style="width:132px;"><?php echo esc_html__('MIME type', 'wp-preload-manager'); ?></th>
                        <th style="width:120px;"><?php echo esc_html__('Priority', 'wp-preload-manager'); ?></th>
                        <th style="width:82px;"><?php echo esc_html__('Remove', 'wp-preload-manager'); ?></th>
                    </tr>
                    </thead>
                    <tbody>
                    <?php
                    if (empty($rules)) {
                        $rules[] = $this->default_rule();
                    }

                    foreach ($rules as $index => $rule) {
                        $this->render_rule_row((string) $index, $rule, $conditions);
                    }
                    ?>
                    </tbody>
                </table>

                <p>
                    <button type="button" class="button" id="wppm-add-row"><?php echo esc_html__('Add new rule', 'wp-preload-manager'); ?></button>
                </p>

                <details class="wppm-advanced-note">
                    <summary><?php echo esc_html__('Optional responsive image fields', 'wp-preload-manager'); ?></summary>
                    <p><?php echo esc_html__('For normal image tags you can also store imagesrcset and imagesizes. For Elementor background images, the main Image URL field is usually enough.', 'wp-preload-manager'); ?></p>
                    <p><?php echo esc_html__('These optional fields are shown inside each row after expanding the advanced section with the browser inspector is not required.', 'wp-preload-manager'); ?></p>
                </details>

                <?php submit_button(__('Save settings', 'wp-preload-manager')); ?>
            </form>

            <hr>
            <h2><?php echo esc_html__('Examples', 'wp-preload-manager'); ?></h2>
            <table class="widefat striped" style="max-width: 1100px;">
                <tbody>
                <tr><td><code>exact_path</code></td><td><code>/shop/</code> <?php echo esc_html__('or', 'wp-preload-manager'); ?> <code>https://example.com/shop/</code></td></tr>
                <tr><td><code>path_contains</code></td><td><code>/brand/youngkit</code></td></tr>
                <tr><td><code>path_regex</code></td><td><code>^/product/.*iphone</code></td></tr>
                <tr><td><code>singular_id</code></td><td><code>123</code></td></tr>
                <tr><td><code>post_type</code></td><td><code>product</code>, <code>post</code>, <code>page</code></td></tr>
                <tr><td><code>post_category</code></td><td><?php echo esc_html__('Blog category slug or ID, for example', 'wp-preload-manager'); ?> <code>news</code></td></tr>
                <tr><td><code>category_archive</code></td><td><?php echo esc_html__('Blog category slug or ID, for example', 'wp-preload-manager'); ?> <code>mobile-accessories</code></td></tr>
                <tr><td><code>taxonomy_archive</code></td><td><code>product_cat:iphone</code></td></tr>
                <tr><td><code>has_term</code></td><td><code>product_cat:iphone</code></td></tr>
                <tr><td><code>media</code></td><td><code>(min-width: 768px)</code> <?php echo esc_html__('or', 'wp-preload-manager'); ?> <code>(max-width: 767px)</code></td></tr>
                </tbody>
            </table>
        </div>

        <template id="wppm-row-template">
            <?php $this->render_rule_row('__INDEX__', $this->default_rule(), $conditions); ?>
        </template>

        <style>
            .wppm-wrap textarea { width: 100%; min-height: 74px; direction: ltr; }
            .wppm-wrap input[type="text"] { width: 100%; direction: ltr; }
            .wppm-wrap select { width: 100%; }
            .wppm-wrap code { direction: ltr; display: inline-block; }
            .wppm-wrap .wppm-field-help { color: #646970; font-size: 12px; margin: 4px 0 0; }
            .wppm-wrap .wppm-advanced { margin-top: 8px; }
            .wppm-wrap .wppm-advanced summary { cursor: pointer; }
            .wppm-wrap .wppm-advanced-note { max-width: 1000px; margin: 16px 0; }
        </style>

        <script>
            (function () {
                const tableBody = document.querySelector('#wppm-rules-table tbody');
                const template = document.querySelector('#wppm-row-template');
                const addButton = document.querySelector('#wppm-add-row');

                if (!tableBody || !template || !addButton) return;

                addButton.addEventListener('click', function () {
                    const index = Date.now().toString();
                    const html = template.innerHTML.replaceAll('__INDEX__', index);
                    const wrapper = document.createElement('tbody');
                    wrapper.innerHTML = html.trim();
                    tableBody.appendChild(wrapper.firstElementChild);
                });

                tableBody.addEventListener('click', function (event) {
                    const button = event.target.closest('.wppm-remove-row');
                    if (!button) return;
                    const row = button.closest('tr');
                    if (row) row.remove();
                });
            })();
        </script>
        <?php
    }

    private function default_rule(): array
    {
        return [
            'enabled'       => 1,
            'condition'     => 'front_page',
            'value'         => '',
            'urls'          => '',
            'media'         => '',
            'type'          => 'image/webp',
            'fetchpriority' => 'high',
            'imagesrcset'   => '',
            'imagesizes'    => '',
        ];
    }

    private function render_rule_row(string $index, array $rule, array $conditions): void
    {
        $enabled = !empty($rule['enabled']);
        $condition = isset($rule['condition']) ? (string) $rule['condition'] : 'front_page';
        $value = isset($rule['value']) ? (string) $rule['value'] : '';
        $urls = isset($rule['urls']) ? (string) $rule['urls'] : '';
        $media = isset($rule['media']) ? (string) $rule['media'] : '';
        $type = isset($rule['type']) ? (string) $rule['type'] : '';
        $fetchpriority = isset($rule['fetchpriority']) ? (string) $rule['fetchpriority'] : 'high';
        $imagesrcset = isset($rule['imagesrcset']) ? (string) $rule['imagesrcset'] : '';
        $imagesizes = isset($rule['imagesizes']) ? (string) $rule['imagesizes'] : '';
        ?>
        <tr>
            <td>
                <label>
                    <input type="checkbox" name="<?php echo esc_attr(self::OPTION_KEY); ?>[<?php echo esc_attr($index); ?>][enabled]" value="1" <?php checked($enabled); ?>>
                    <?php echo esc_html__('Yes', 'wp-preload-manager'); ?>
                </label>
            </td>
            <td>
                <select name="<?php echo esc_attr(self::OPTION_KEY); ?>[<?php echo esc_attr($index); ?>][condition]">
                    <?php foreach ($conditions as $key => $label): ?>
                        <option value="<?php echo esc_attr($key); ?>" <?php selected($condition, $key); ?>><?php echo esc_html($label); ?></option>
                    <?php endforeach; ?>
                </select>
            </td>
            <td>
                <input type="text" name="<?php echo esc_attr(self::OPTION_KEY); ?>[<?php echo esc_attr($index); ?>][value]" value="<?php echo esc_attr($value); ?>" placeholder="<?php echo esc_attr__('For example /shop/ or product_cat:iphone', 'wp-preload-manager'); ?>">
            </td>
            <td>
                <textarea name="<?php echo esc_attr(self::OPTION_KEY); ?>[<?php echo esc_attr($index); ?>][urls]" placeholder="<?php echo esc_attr__('One image URL per line', 'wp-preload-manager'); ?>"><?php echo esc_textarea($urls); ?></textarea>
                <details class="wppm-advanced">
                    <summary><?php echo esc_html__('Advanced responsive preload attributes', 'wp-preload-manager'); ?></summary>
                    <p class="wppm-field-help"><label><?php echo esc_html__('imagesrcset', 'wp-preload-manager'); ?></label></p>
                    <input type="text" name="<?php echo esc_attr(self::OPTION_KEY); ?>[<?php echo esc_attr($index); ?>][imagesrcset]" value="<?php echo esc_attr($imagesrcset); ?>" placeholder="https://example.com/image-768.webp 768w, https://example.com/image-1280.webp 1280w">
                    <p class="wppm-field-help"><label><?php echo esc_html__('imagesizes', 'wp-preload-manager'); ?></label></p>
                    <input type="text" name="<?php echo esc_attr(self::OPTION_KEY); ?>[<?php echo esc_attr($index); ?>][imagesizes]" value="<?php echo esc_attr($imagesizes); ?>" placeholder="(max-width: 767px) 100vw, 1280px">
                </details>
            </td>
            <td>
                <input type="text" name="<?php echo esc_attr(self::OPTION_KEY); ?>[<?php echo esc_attr($index); ?>][media]" value="<?php echo esc_attr($media); ?>" placeholder="<?php echo esc_attr__('For example (min-width: 768px)', 'wp-preload-manager'); ?>">
            </td>
            <td>
                <select name="<?php echo esc_attr(self::OPTION_KEY); ?>[<?php echo esc_attr($index); ?>][type]">
                    <?php
                    $types = [
                        ''              => __('No type', 'wp-preload-manager'),
                        'image/avif'    => 'image/avif',
                        'image/webp'    => 'image/webp',
                        'image/jpeg'    => 'image/jpeg',
                        'image/png'     => 'image/png',
                        'image/svg+xml' => 'image/svg+xml',
                    ];
                    foreach ($types as $type_key => $type_label):
                        ?>
                        <option value="<?php echo esc_attr($type_key); ?>" <?php selected($type, $type_key); ?>><?php echo esc_html($type_label); ?></option>
                    <?php endforeach; ?>
                </select>
            </td>
            <td>
                <select name="<?php echo esc_attr(self::OPTION_KEY); ?>[<?php echo esc_attr($index); ?>][fetchpriority]">
                    <?php
                    $priorities = [
                        ''     => __('None', 'wp-preload-manager'),
                        'high' => 'high',
                        'auto' => 'auto',
                        'low'  => 'low',
                    ];
                    foreach ($priorities as $priority_key => $priority_label):
                        ?>
                        <option value="<?php echo esc_attr($priority_key); ?>" <?php selected($fetchpriority, $priority_key); ?>><?php echo esc_html($priority_label); ?></option>
                    <?php endforeach; ?>
                </select>
            </td>
            <td>
                <button type="button" class="button wppm-remove-row"><?php echo esc_html__('Remove', 'wp-preload-manager'); ?></button>
            </td>
        </tr>
        <?php
    }

    public function print_preload_links(): void
    {
        if (is_admin()) {
            return;
        }

        $rules = get_option(self::OPTION_KEY, []);
        if (empty($rules) || !is_array($rules)) {
            return;
        }

        $printed = [];

        foreach ($rules as $rule) {
            if (empty($rule['enabled']) || empty($rule['condition']) || empty($rule['urls'])) {
                continue;
            }

            if (!$this->rule_matches($rule)) {
                continue;
            }

            $urls = preg_split('/\r\n|\r|\n/', (string) $rule['urls']);
            foreach ($urls as $url) {
                $url = trim((string) $url);
                if ($url === '') {
                    continue;
                }

                $url = esc_url($url);
                if ($url === '') {
                    continue;
                }

                $media = isset($rule['media']) ? trim((string) $rule['media']) : '';
                $type = isset($rule['type']) ? trim((string) $rule['type']) : '';
                $fetchpriority = isset($rule['fetchpriority']) ? trim((string) $rule['fetchpriority']) : '';
                $imagesrcset = isset($rule['imagesrcset']) ? trim((string) $rule['imagesrcset']) : '';
                $imagesizes = isset($rule['imagesizes']) ? trim((string) $rule['imagesizes']) : '';

                $dedupe_key = md5($url . '|' . $media . '|' . $imagesrcset);
                if (isset($printed[$dedupe_key])) {
                    continue;
                }
                $printed[$dedupe_key] = true;

                $attrs = [
                    'rel'  => 'preload',
                    'as'   => 'image',
                    'href' => $url,
                ];

                if ($media !== '') {
                    $attrs['media'] = $media;
                }

                if ($type !== '') {
                    $attrs['type'] = $type;
                }

                if (in_array($fetchpriority, ['high', 'low', 'auto'], true)) {
                    $attrs['fetchpriority'] = $fetchpriority;
                }

                if ($imagesrcset !== '') {
                    $attrs['imagesrcset'] = $imagesrcset;
                }

                if ($imagesizes !== '') {
                    $attrs['imagesizes'] = $imagesizes;
                }

                echo $this->build_link_tag($attrs) . "\n"; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
            }
        }
    }

    private function build_link_tag(array $attrs): string
    {
        $parts = [];
        foreach ($attrs as $name => $value) {
            $parts[] = sprintf('%s="%s"', esc_attr($name), esc_attr($value));
        }
        return '<link ' . implode(' ', $parts) . '>';
    }

    private function rule_matches(array $rule): bool
    {
        $condition = isset($rule['condition']) ? (string) $rule['condition'] : '';
        $value = isset($rule['value']) ? trim((string) $rule['value']) : '';
        $path = $this->current_path();

        switch ($condition) {
            case 'front_page':
                return is_front_page();

            case 'blog_home':
                return is_home();

            case 'exact_path':
                return $this->normalize_path($value) === $this->normalize_path($path);

            case 'path_contains':
                return $value !== '' && stripos($path, $value) !== false;

            case 'path_regex':
                if ($value === '') {
                    return false;
                }
                $pattern = '~' . str_replace('~', '\\~', $value) . '~i';
                return @preg_match($pattern, $path) === 1;

            case 'singular_id':
                return is_singular() && absint($value) === get_queried_object_id();

            case 'post_type':
                return $value !== '' && is_singular($value);

            case 'post_category':
                return is_singular('post') && $value !== '' && has_category($this->term_value($value), get_queried_object_id());

            case 'category_archive':
                return $value !== '' && is_category($this->term_value($value));

            case 'taxonomy_archive':
                [$taxonomy, $term] = $this->split_taxonomy_value($value);
                return $taxonomy !== '' && $term !== '' && is_tax($taxonomy, $this->term_value($term));

            case 'has_term':
                [$taxonomy, $term] = $this->split_taxonomy_value($value);
                return is_singular() && $taxonomy !== '' && $term !== '' && has_term($this->term_value($term), $taxonomy, get_queried_object_id());

            case 'all_singular':
                return is_singular();

            case 'all_archives':
                return is_archive();
        }

        return false;
    }

    private function current_path(): string
    {
        $request_uri = isset($_SERVER['REQUEST_URI']) ? sanitize_text_field(wp_unslash((string) $_SERVER['REQUEST_URI'])) : '/';
        $path = (string) parse_url($request_uri, PHP_URL_PATH);
        return $path !== '' ? $path : '/';
    }

    private function normalize_path(string $value): string
    {
        $value = trim($value);
        if ($value === '') {
            return '/';
        }

        $parsed = parse_url($value, PHP_URL_PATH);
        $path = is_string($parsed) && $parsed !== '' ? $parsed : $value;
        $path = '/' . ltrim($path, '/');
        $path = strtok($path, '?') ?: $path;

        if ($path !== '/') {
            $path = untrailingslashit($path);
        }

        return $path;
    }

    /**
     * Converts a numeric string to int, otherwise returns the slug/name string.
     *
     * @return int|string
     */
    private function term_value(string $value)
    {
        $value = trim($value);
        return ctype_digit($value) ? absint($value) : $value;
    }

    private function split_taxonomy_value(string $value): array
    {
        $value = trim($value);
        if ($value === '' || strpos($value, ':') === false) {
            return ['', ''];
        }

        [$taxonomy, $term] = explode(':', $value, 2);
        return [sanitize_key($taxonomy), sanitize_text_field($term)];
    }
}

new WP_Preload_Manager();

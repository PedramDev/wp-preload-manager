<?php
/**
 * Plugin Name: Image Preload Rules
 * Description: Manage image preload rules for the homepage, exact URLs, URL patterns, post types, categories, taxonomy archives, WooCommerce terms, and custom page conditions. Built for improving LCP on WordPress and WooCommerce sites.
 * Version: 1.2.1
 * Requires at least: 5.8
 * Requires PHP: 7.4
 * Author: Pedram Karimi
 * Author URI: https://github.com/PedramDev/
 * License: GPLv2 or later
 * License URI: https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain: image-preload-rules
 * Domain Path: /languages
 */

if (!defined('ABSPATH')) {
    exit;
}

final class Image_Preload_Rules_Plugin
{
    private const VERSION = '1.2.1';
    private const OPTION_KEY = 'image_preload_rules';
    private const LEGACY_OPTION_KEYS = ['wp_preload_manager_rules', 'ghaborg_preload_manager_rules'];
    private const SETTINGS_GROUP = 'image_preload_rules_group';
    private const MENU_SLUG = 'image-preload-rules';

    /** @var string */
    private $settings_page_hook = '';

    public function __construct()
    {
        add_action('admin_init', [$this, 'maybe_migrate_legacy_rules']);
        add_action('admin_enqueue_scripts', [$this, 'enqueue_admin_assets']);
        add_action('admin_menu', [$this, 'add_settings_page']);
        add_action('admin_init', [$this, 'register_settings']);
        add_filter('plugin_action_links_' . plugin_basename(__FILE__), [$this, 'add_plugin_action_links']);
        add_action('wp_head', [$this, 'print_preload_links'], 1);
    }

    public static function activate(): void
    {
        self::migrate_legacy_rules();
    }

    public function maybe_migrate_legacy_rules(): void
    {
        self::migrate_legacy_rules();
    }

    private static function migrate_legacy_rules(): void
    {
        if (get_option(self::OPTION_KEY, null) !== null) {
            return;
        }

        foreach (self::LEGACY_OPTION_KEYS as $legacy_option_key) {
            $legacy_rules = get_option($legacy_option_key, null);
            if (!is_array($legacy_rules) || empty($legacy_rules)) {
                continue;
            }

            update_option(self::OPTION_KEY, $legacy_rules, false);
            return;
        }
    }

    public function add_settings_page(): void
    {
        $this->settings_page_hook = (string) add_options_page(
            __('Image Preload Rules', 'image-preload-rules'),
            __('Image Preload Rules', 'image-preload-rules'),
            'manage_options',
            self::MENU_SLUG,
            [$this, 'render_settings_page']
        );
    }

    public function enqueue_admin_assets(string $hook_suffix): void
    {
        if ($hook_suffix !== $this->settings_page_hook) {
            return;
        }

        wp_enqueue_style(
            'image-preload-rules-admin',
            plugin_dir_url(__FILE__) . 'assets/admin.css',
            [],
            self::VERSION
        );

        wp_enqueue_script(
            'image-preload-rules-admin',
            plugin_dir_url(__FILE__) . 'assets/admin.js',
            [],
            self::VERSION,
            true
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
            esc_html__('Settings', 'image-preload-rules')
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
            'front_page'       => __('Homepage / front page', 'image-preload-rules'),
            'blog_home'        => __('Posts page / blog home', 'image-preload-rules'),
            'exact_path'       => __('Exact URL path, for example /shop/', 'image-preload-rules'),
            'path_contains'    => __('URL path contains text', 'image-preload-rules'),
            'path_regex'       => __('Regex match on URL path', 'image-preload-rules'),
            'singular_id'      => __('Specific post, page, or product by ID', 'image-preload-rules'),
            'post_type'        => __('All single items of a post type', 'image-preload-rules'),
            'post_category'    => __('Blog posts inside a category', 'image-preload-rules'),
            'category_archive' => __('Blog category archive page', 'image-preload-rules'),
            'taxonomy_archive' => __('Taxonomy archive page, for example product_cat:iphone', 'image-preload-rules'),
            'has_term'         => __('Single item with a taxonomy term, for example product_cat:iphone', 'image-preload-rules'),
            'all_singular'     => __('All single pages/posts/products', 'image-preload-rules'),
            'all_archives'     => __('All archive pages', 'image-preload-rules'),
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
        <div class="wrap ipr-wrap">
            <h1><?php echo esc_html__('Image Preload Rules', 'image-preload-rules'); ?></h1>
            <p>
                <?php echo esc_html__('Create targeted preload rules for LCP images, hero banners, Elementor background slides, WooCommerce category headers, and other critical images.', 'image-preload-rules'); ?>
            </p>
            <p>
                <?php echo wp_kses_post(__('Each matching rule prints a controlled <code>&lt;link rel="preload" as="image"&gt;</code> tag in the page head.', 'image-preload-rules')); ?>
            </p>

            <form method="post" action="options.php">
                <?php settings_fields(self::SETTINGS_GROUP); ?>

                <table class="widefat fixed striped" id="ipr-rules-table">
                    <thead>
                    <tr>
                        <th style="width:72px;"><?php echo esc_html__('Enabled', 'image-preload-rules'); ?></th>
                        <th style="width:230px;"><?php echo esc_html__('Condition', 'image-preload-rules'); ?></th>
                        <th><?php echo esc_html__('Condition value', 'image-preload-rules'); ?></th>
                        <th><?php echo esc_html__('Image URL(s)', 'image-preload-rules'); ?></th>
                        <th style="width:155px;"><?php echo esc_html__('Media', 'image-preload-rules'); ?></th>
                        <th style="width:132px;"><?php echo esc_html__('MIME type', 'image-preload-rules'); ?></th>
                        <th style="width:120px;"><?php echo esc_html__('Priority', 'image-preload-rules'); ?></th>
                        <th style="width:82px;"><?php echo esc_html__('Remove', 'image-preload-rules'); ?></th>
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
                    <button type="button" class="button" id="ipr-add-row"><?php echo esc_html__('Add new rule', 'image-preload-rules'); ?></button>
                </p>

                <details class="ipr-advanced-note">
                    <summary><?php echo esc_html__('Optional responsive image fields', 'image-preload-rules'); ?></summary>
                    <p><?php echo esc_html__('For normal image tags you can also store imagesrcset and imagesizes. For Elementor background images, the main Image URL field is usually enough.', 'image-preload-rules'); ?></p>
                    <p><?php echo esc_html__('These optional fields appear inside each rule after expanding the advanced section; the browser inspector is not required.', 'image-preload-rules'); ?></p>
                </details>

                <?php submit_button(__('Save settings', 'image-preload-rules')); ?>
            </form>

            <hr>
            <h2><?php echo esc_html__('Examples', 'image-preload-rules'); ?></h2>
            <table class="widefat striped" style="max-width: 1100px;">
                <tbody>
                <tr><td><code>exact_path</code></td><td><code>/shop/</code> <?php echo esc_html__('or', 'image-preload-rules'); ?> <code>https://example.com/shop/</code></td></tr>
                <tr><td><code>path_contains</code></td><td><code>/brand/youngkit</code></td></tr>
                <tr><td><code>path_regex</code></td><td><code>^/product/.*iphone</code></td></tr>
                <tr><td><code>singular_id</code></td><td><code>123</code></td></tr>
                <tr><td><code>post_type</code></td><td><code>product</code>, <code>post</code>, <code>page</code></td></tr>
                <tr><td><code>post_category</code></td><td><?php echo esc_html__('Blog category slug or ID, for example', 'image-preload-rules'); ?> <code>news</code></td></tr>
                <tr><td><code>category_archive</code></td><td><?php echo esc_html__('Blog category slug or ID, for example', 'image-preload-rules'); ?> <code>mobile-accessories</code></td></tr>
                <tr><td><code>taxonomy_archive</code></td><td><code>product_cat:iphone</code></td></tr>
                <tr><td><code>has_term</code></td><td><code>product_cat:iphone</code></td></tr>
                <tr><td><code>media</code></td><td><code>(min-width: 768px)</code> <?php echo esc_html__('or', 'image-preload-rules'); ?> <code>(max-width: 767px)</code></td></tr>
                </tbody>
            </table>
        </div>

        <template id="ipr-row-template">
            <?php $this->render_rule_row('__INDEX__', $this->default_rule(), $conditions); ?>
        </template>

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
                    <?php echo esc_html__('Yes', 'image-preload-rules'); ?>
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
                <input type="text" name="<?php echo esc_attr(self::OPTION_KEY); ?>[<?php echo esc_attr($index); ?>][value]" value="<?php echo esc_attr($value); ?>" placeholder="<?php echo esc_attr__('For example /shop/ or product_cat:iphone', 'image-preload-rules'); ?>">
            </td>
            <td>
                <textarea name="<?php echo esc_attr(self::OPTION_KEY); ?>[<?php echo esc_attr($index); ?>][urls]" placeholder="<?php echo esc_attr__('One image URL per line', 'image-preload-rules'); ?>"><?php echo esc_textarea($urls); ?></textarea>
                <details class="ipr-advanced">
                    <summary><?php echo esc_html__('Advanced responsive preload attributes', 'image-preload-rules'); ?></summary>
                    <p class="ipr-field-help"><label><?php echo esc_html__('imagesrcset', 'image-preload-rules'); ?></label></p>
                    <input type="text" name="<?php echo esc_attr(self::OPTION_KEY); ?>[<?php echo esc_attr($index); ?>][imagesrcset]" value="<?php echo esc_attr($imagesrcset); ?>" placeholder="https://example.com/image-768.webp 768w, https://example.com/image-1280.webp 1280w">
                    <p class="ipr-field-help"><label><?php echo esc_html__('imagesizes', 'image-preload-rules'); ?></label></p>
                    <input type="text" name="<?php echo esc_attr(self::OPTION_KEY); ?>[<?php echo esc_attr($index); ?>][imagesizes]" value="<?php echo esc_attr($imagesizes); ?>" placeholder="(max-width: 767px) 100vw, 1280px">
                </details>
            </td>
            <td>
                <input type="text" name="<?php echo esc_attr(self::OPTION_KEY); ?>[<?php echo esc_attr($index); ?>][media]" value="<?php echo esc_attr($media); ?>" placeholder="<?php echo esc_attr__('For example (min-width: 768px)', 'image-preload-rules'); ?>">
            </td>
            <td>
                <select name="<?php echo esc_attr(self::OPTION_KEY); ?>[<?php echo esc_attr($index); ?>][type]">
                    <?php
                    $types = [
                        ''              => __('No type', 'image-preload-rules'),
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
                        ''     => __('None', 'image-preload-rules'),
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
                <button type="button" class="button ipr-remove-row"><?php echo esc_html__('Remove', 'image-preload-rules'); ?></button>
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
                return $value !== '' && $this->regex_matches($value, $path);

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

    private function regex_matches(string $expression, string $subject): bool
    {
        if ($expression === '' || strlen($expression) > 500 || strpos($expression, "\0") !== false) {
            return false;
        }

        $pattern = '~(*LIMIT_MATCH=100000)' . str_replace('~', '\~', $expression) . '~i';
        $result = preg_match($pattern, $subject);

        return $result === 1;
    }

    private function current_path(): string
    {
        $request_uri = isset($_SERVER['REQUEST_URI']) ? sanitize_text_field(wp_unslash((string) $_SERVER['REQUEST_URI'])) : '/';
        $path = (string) wp_parse_url($request_uri, PHP_URL_PATH);
        return $path !== '' ? $path : '/';
    }

    private function normalize_path(string $value): string
    {
        $value = trim($value);
        if ($value === '') {
            return '/';
        }

        $parsed = wp_parse_url($value, PHP_URL_PATH);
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

register_activation_hook(__FILE__, [Image_Preload_Rules_Plugin::class, 'activate']);

new Image_Preload_Rules_Plugin();

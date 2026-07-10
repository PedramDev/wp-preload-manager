=== Image Preload Rules ===
Contributors: noonegandom
Tags: preload, lcp, performance, images, core web vitals
Requires at least: 5.8
Tested up to: 7.0
Requires PHP: 7.4
Stable tag: 1.2.1
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Create targeted image preload rules for pages, paths, post types, categories, taxonomies, WooCommerce terms, and responsive LCP images.

== Description ==

Image Preload Rules is a lightweight performance utility for controlling image preload tags on a per-page basis.

It is useful when the Largest Contentful Paint image is not a normal `<img>` element, such as an Elementor hero slider, CSS background banner, WooCommerce category hero, or a custom theme background image. Instead of adding preload markup manually to a theme, you can manage targeted rules from the WordPress dashboard.

Features:

* Preload images only on matching pages.
* Target the front page or posts page.
* Target an exact URL path, a path fragment, or a regular expression.
* Target a specific post, page, or product by ID.
* Target all singular items of a post type.
* Target posts in a category or category archive pages.
* Target taxonomy archives and singular content assigned to a taxonomy term.
* Add optional `media`, `type`, `fetchpriority`, `imagesrcset`, and `imagesizes` attributes.
* Avoid duplicate preload output on the same page.
* Preserve rules created by earlier WP Preload Manager or Ghaborg Preload Manager versions.
* Translation-ready, with a Persian translation included.

== Installation ==

1. Upload the plugin ZIP through **Plugins > Add New > Upload Plugin**, or install it from the WordPress Plugin Directory.
2. Activate **Image Preload Rules**.
3. Go to **Settings > Image Preload Rules**.
4. Add one or more preload rules.
5. Save the settings.
6. Purge any page cache or CDN cache.

== Usage Examples ==

= Homepage hero image =

* Condition: Homepage / front page
* Condition value: leave empty
* Image URL(s): enter the hero image URL
* MIME type: select the actual image format, such as `image/webp`
* Priority: `high`

= Shop page =

* Condition: Exact URL path
* Condition value: `/shop/`

= WooCommerce product category archive =

* Condition: Taxonomy archive page
* Condition value: `product_cat:iphone`

= Products inside a WooCommerce category =

* Condition: Single item with a taxonomy term
* Condition value: `product_cat:iphone`

= Responsive desktop and mobile hero images =

Create two rules with the same page condition:

* Desktop media: `(min-width: 768px)`
* Mobile media: `(max-width: 767px)`

== Frequently Asked Questions ==

= Does this plugin disable lazy loading? =

No. It only prints image preload links. If another optimization plugin lazy-loads the same hero or background image, exclude that image or section from lazy loading separately.

= Does it work with Elementor background images? =

Yes. Enter the final image URL used by the background or slider. For responsive layouts, create separate rules with suitable `media` conditions.

= Does it require WooCommerce or Elementor? =

No. The plugin works independently. WooCommerce and Elementor are only examples of common use cases.

= What happens to rules created by the old plugin name? =

Version 1.2.1 automatically copies compatible rules from the previous `wp_preload_manager_rules` or `ghaborg_preload_manager_rules` option when the new option is empty.

== Changelog ==

= 1.2.1 =

* Renamed the main class to use the plugin-specific `Image_Preload_Rules` prefix.
* Removed the temporary PHP error handler from regular-expression matching.
* Added a maximum expression length and a PCRE match limit for safer runtime evaluation.

= 1.2.0 =

* Renamed the plugin to Image Preload Rules and changed the directory-compatible slug.
* Added migration for settings stored by both previous plugin names.
* Removed the external update header for WordPress.org compatibility.
* Replaced `parse_url()` with `wp_parse_url()`.
* Removed manual translation loading and retained WordPress just-in-time translations.
* Moved admin CSS and JavaScript into dedicated asset files.
* Updated the WordPress compatibility header and reduced tags to five.
* Removed development repository metadata from the release package.

= 1.1.0 =

* Added translation-ready strings and Persian language files.
* Added a settings link in the plugin list.
* Added optional `imagesrcset` and `imagesizes` fields.
* Added migration from the original Ghaborg option key.

= 1.0.0 =

* Initial release.

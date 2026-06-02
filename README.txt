=== WP Preload Manager ===
Contributors: PedramDev
Tags: preload, lcp, performance, elementor, woocommerce, images, core web vitals
Requires at least: 5.8
Tested up to: 6.8
Requires PHP: 7.4
Stable tag: 1.1.0
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Manage image preload rules for specific WordPress pages, paths, post types, categories, taxonomy archives, WooCommerce terms, and hero/LCP images.

== Description ==

WP Preload Manager is a lightweight WordPress performance utility for controlling image preload tags on a per-page basis.

It is useful when the LCP image is not a normal `<img>` tag, such as an Elementor hero slider, CSS background banner, WooCommerce category hero, or a custom theme background image. Instead of adding preload code manually inside `functions.php`, you can manage rules from the WordPress dashboard.

Features:

* Preload images only on matching pages.
* Target the homepage/front page.
* Target the posts/blog page.
* Target an exact URL path such as `/shop/`.
* Target URLs containing a specific path fragment.
* Target URL paths with regex.
* Target a specific post, page, or product by ID.
* Target all single items of a post type, such as `product`, `post`, or `page`.
* Target blog posts inside a category.
* Target blog category archive pages.
* Target taxonomy archive pages, such as `product_cat:iphone`.
* Target single products/posts with a specific taxonomy term, such as `product_cat:iphone`.
* Add optional `media`, `type`, `fetchpriority`, `imagesrcset`, and `imagesizes` attributes.
* Avoid duplicate preload output on the same page.
* Translation-ready with Persian/Farsi language files included.

Author: Pedram Karimi  
GitHub: https://github.com/PedramDev/  
Plugin repository: https://github.com/PedramDev/wp-preload-manager

== Installation ==

1. Upload the ZIP file from **Plugins > Add New > Upload Plugin**.
2. Activate **WP Preload Manager**.
3. Go to **Settings > WP Preload Manager**.
4. Add one or more preload rules.
5. Save settings.
6. Purge your page cache/CDN cache.

== Usage Examples ==

Homepage hero image:

* Condition: Homepage / front page
* Condition value: leave empty
* Image URL(s): paste the first hero/banner image URL
* MIME type: `image/webp` if the file is WebP
* Priority: `high`

Shop page:

* Condition: Exact URL path
* Condition value: `/shop/`

WooCommerce product category archive:

* Condition: Taxonomy archive page
* Condition value: `product_cat:iphone`

Products inside a WooCommerce category:

* Condition: Single item with a taxonomy term
* Condition value: `product_cat:iphone`

Blog posts inside a category:

* Condition: Blog posts inside a category
* Condition value: category slug or ID

Responsive desktop/mobile hero preload:

Create two rules with the same condition:

* Desktop media: `(min-width: 768px)`
* Mobile media: `(max-width: 767px)`

== Notes ==

This plugin prints preload tags in `wp_head` with high priority. It does not disable lazy loading by itself. If your optimization plugin lazy-loads background images, exclude the hero section/class there as well.

For Elementor background sliders, find the real image URL from Chrome DevTools: Inspect the slide background element, then check the computed `background-image` value.

== Changelog ==

= 1.1.0 =
* Renamed plugin to WP Preload Manager.
* Added Pedram Karimi author metadata and GitHub links.
* Added translation-ready strings and Persian/Farsi language files.
* Added settings link in the plugin list.
* Added migration from the previous Ghaborg Preload Manager option key.
* Added optional `imagesrcset` and `imagesizes` fields.

= 1.0.0 =
* Initial release.

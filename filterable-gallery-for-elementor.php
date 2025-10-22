<?php
/**
 * Plugin Name: Filterable Gallery for Elementor
 * Description: Adds a filterable gallery widget for Elementor with category filters, live search, and AJAX pagination.
 * Version: 2.1.3
 * Author: Indranil Mondal
 * Author URI: https://www.linkedin.com/in/indranil-mondal-26b053a7/
 * Text Domain: filterable-gallery-for-elementor
 * Domain Path: /languages
 *
 * This plugin registers a custom Elementor widget that renders a gallery of images or other media
 * attachments. The gallery includes a category filter bar (including an “All” tab), a search box
 * for live searching across item titles, and numeric pagination. Filtering, searching and
 * pagination all happen via AJAX so the page never fully reloads. Images are lazy‑loaded for
 * better performance.
 */

// Abort if this file is called directly.
if (!defined('ABSPATH')) {
    exit;
}

// Main plugin class wrapper – currently unused but reserved for future extension.
//
// Guard against redeclaring the class if another plugin with the same
// class name is loaded. This prevents fatal errors on activation.
if (!class_exists('FGEP_Plugin')) :
class FGEP_Plugin {

    /**
     * Initialize plugin hooks.
     */
    public static function init() {
        // Activation hook for setting up post type.
        register_activation_hook(__FILE__, [__CLASS__, 'activate']);
        // Load plugin textdomain for translation.
        add_action('plugins_loaded', [__CLASS__, 'load_textdomain']);
        // Register custom post type and taxonomy.
        add_action('init', [__CLASS__, 'setup_post_type']);
        // Add meta box for video URL.
        add_action('add_meta_boxes', [__CLASS__, 'add_video_url_meta_box']);
        add_action('save_post', [__CLASS__, 'save_video_url_meta_box']);
        // Add admin menu for guide.
        add_action('admin_menu', [__CLASS__, 'add_guide_menu']);
        // Register Elementor widget once Elementor is loaded. Hook into both hooks for
        // backwards compatibility with older Elementor versions.
        add_action('elementor/widgets/register', [__CLASS__, 'register_widget']);
        add_action('elementor/widgets/widgets_registered', [__CLASS__, 'register_widget']);
        // Enqueue scripts and styles on the front‑end.
        add_action('wp_enqueue_scripts', [__CLASS__, 'enqueue_assets']);
        // Register AJAX handlers for filtering/search/pagination.
        add_action('wp_ajax_fgep_filter_items', [__CLASS__, 'ajax_filter_items']);
        add_action('wp_ajax_nopriv_fgep_filter_items', [__CLASS__, 'ajax_filter_items']);
    }

    /**
     * Plugin activation callback.
     */
    public static function activate() {
        // Register post type and taxonomy, then flush rewrite rules.
        self::setup_post_type();
        flush_rewrite_rules();
    }

    /**
     * Register the custom post type and taxonomy.
     */
    public static function setup_post_type() {
        // Register Post Type.
        register_post_type('fgep_gallery_item', [
            'label' => __('Gallery Items', 'filterable-gallery-for-elementor'),
            'public' => true,
            'supports' => ['title', 'editor', 'thumbnail', 'excerpt'],
            'menu_icon' => 'dashicons-format-gallery',
        ]);

        // Register Taxonomy.
        register_taxonomy('fgep_gallery_category', 'fgep_gallery_item', [
            'label' => __('Gallery Categories', 'filterable-gallery-for-elementor'),
            'hierarchical' => true,
        ]);
    }

    /**
     * Adds a 'How to Use' submenu page.
     */
    public static function add_guide_menu() {
        add_submenu_page(
            'edit.php?post_type=fgep_gallery_item',
            __('How to Use', 'filterable-gallery-for-elementor'),
            __('How to Use', 'filterable-gallery-for-elementor'),
            'manage_options',
            'fgep-how-to-use',
            [__CLASS__, 'render_guide_page']
        );
    }

    /**
     * Renders the 'How to Use' guide page.
     */
    public static function render_guide_page() {
        ?>
        <div class="wrap">
            <h1><?php esc_html_e('How to Use Filterable Gallery for Elementor', 'filterable-gallery-for-elementor'); ?></h1>
            <p><?php esc_html_e('Follow these steps to create your filterable gallery:', 'filterable-gallery-for-elementor'); ?></p>
            <ol>
                <li><?php esc_html_e('Go to "Gallery Items" -> "Add New" to create your first gallery item.', 'filterable-gallery-for-elementor'); ?></li>
                <li><?php esc_html_e('Add a title, description, and featured image.', 'filterable-gallery-for-elementor'); ?></li>
                <li><?php esc_html_e('Use the "Video URL" box to add a video to the item (optional).', 'filterable-gallery-for-elementor'); ?></li>
                <li><?php esc_html_e('Assign your item to a category using the "Gallery Categories" box.', 'filterable-gallery-for-elementor'); ?></li>
                <li><?php esc_html_e('Repeat for all your gallery items.', 'filterable-gallery-for-elementor'); ?></li>
                <li><?php esc_html_e('Go to the page where you want to display the gallery and edit it with Elementor.', 'filterable-gallery-for-elementor'); ?></li>
                <li><?php esc_html_e('Drag the "Filterable Gallery" widget onto the page.', 'filterable-gallery-for-elementor'); ?></li>
                <li><?php esc_html_e('The gallery should now display your items. Use the widget settings to customize it further.', 'filterable-gallery-for-elementor'); ?></li>
            </ol>
        </div>
        <?php
    }

    /**
     * Adds a meta box for the video URL.
     */
    public static function add_video_url_meta_box() {
        add_meta_box(
            'fgep_video_url',
            __('Video URL', 'filterable-gallery-for-elementor'),
            [__CLASS__, 'render_video_url_meta_box'],
            'fgep_gallery_item',
            'side'
        );
    }

    /**
     * Renders the video URL meta box.
     */
    public static function render_video_url_meta_box($post) {
        wp_nonce_field('fgep_video_url_nonce', 'fgep_video_url_nonce');
        $video_url = get_post_meta($post->ID, '_fgep_video_url', true);
        ?>
        <p>
            <label for="fgep_video_url"><?php esc_html_e('Enter the full URL for the video.', 'filterable-gallery-for-elementor'); ?></label>
            <input type="url" id="fgep_video_url" name="fgep_video_url" value="<?php echo esc_url($video_url); ?>" style="width:100%;" />
        </p>
        <?php
    }

    /**
     * Saves the video URL meta box data.
     */
    public static function save_video_url_meta_box($post_id) {
        if (!isset($_POST['fgep_video_url_nonce']) || !wp_verify_nonce($_POST['fgep_video_url_nonce'], 'fgep_video_url_nonce')) {
            return;
        }
        if (defined('DOING_AUTOSAVE') && DOING_AUTOSAVE) {
            return;
        }
        if (!current_user_can('edit_post', $post_id)) {
            return;
        }
        if (isset($_POST['fgep_video_url'])) {
            update_post_meta($post_id, '_fgep_video_url', esc_url_raw($_POST['fgep_video_url']));
        }
    }

    /**
     * Load the plugin's text domain for translation.
     */
    public static function load_textdomain() {
        load_plugin_textdomain(
            'filterable-gallery-for-elementor',
            false,
            dirname(plugin_basename(__FILE__)) . '/languages'
        );
    }

    /**
     * Register the Elementor widget class.
     *
     * @param \Elementor\Widgets_Manager $widgets_manager
     */
    public static function register_widget($widgets_manager) {
        // Only include our widget if Elementor is active.
        if (!did_action('elementor/loaded')) {
            return;
        }
        require_once plugin_dir_path(__FILE__) . 'widgets/filterable-gallery-for-elementor-widget.php';
        // Register the widget type with Elementor using our unique class name.
        $widgets_manager->register(new \FGEP_Filterable_Gallery_Widget());
    }

    /**
     * Enqueue JavaScript and CSS for the gallery.
     */
    public static function enqueue_assets() {
        // Register but don’t enqueue immediately; the widget will enqueue when needed.
        wp_register_style(
            'fgep-gallery-css',
            plugin_dir_url(__FILE__) . 'assets/css/filterable-gallery.css',
            [],
            '2.1.3'
        );
        wp_register_script(
            'fgep-gallery-js',
            plugin_dir_url(__FILE__) . 'assets/js/filterable-gallery.js',
            ['jquery'],
            '2.1.3',
            true
        );
    }

    /**
     * Helper to render a single gallery item's HTML.
     *
     * @param string $taxonomy The taxonomy slug for terms.
     * @param string $meta_key The meta key for the video URL.
     * @return string The HTML for one item.
     */
    public static function get_item_html($taxonomy = 'category', $meta_key = '') {
        $post_id = get_the_ID();
        // Determine category slugs for data attribute.
        $cat_slugs = '';
        if ($taxonomy && taxonomy_exists($taxonomy)) {
            $post_terms = wp_get_post_terms($post_id, $taxonomy, ['fields' => 'slugs']);
            if (!is_wp_error($post_terms) && !empty($post_terms)) {
                $cat_slugs = implode(' ', $post_terms);
            }
        }
        // Featured image.
        $thumb_url = get_the_post_thumbnail_url($post_id, 'large');
        // Video URL from meta.
        $video_url = $meta_key ? get_post_meta($post_id, $meta_key, true) : '';
        // Description/excerpt.
        $desc = has_excerpt() ? get_the_excerpt() : wp_trim_words(get_the_content(), 30, '');
        // Tags list.
        $tags_list = wp_get_post_terms($post_id, $taxonomy, ['fields' => 'names']);
        $tags_str = (!is_wp_error($tags_list) && !empty($tags_list)) ? implode(', ', $tags_list) : '';

        ob_start();
        ?>
        <div class="fgep-item" data-categories="<?php echo esc_attr($cat_slugs); ?>" data-video="<?php echo esc_url($video_url); ?>" data-title="<?php echo esc_attr(get_the_title()); ?>" data-description="<?php echo esc_attr($desc); ?>" data-tags="<?php echo esc_attr($tags_str); ?>">
            <?php if ($thumb_url) { ?>
                <img src="<?php echo esc_url($thumb_url); ?>" alt="<?php echo esc_attr(get_the_title()); ?>" loading="lazy" />
            <?php } else { ?>
                <div class="fgep-placeholder"></div>
            <?php } ?>
            <h4 class="fgep-title"><?php echo esc_html(get_the_title()); ?></h4>
        </div>
        <?php
        return ob_get_clean();
    }

    /**
     * AJAX callback for returning filtered gallery markup.
     *
     * Expects POST parameters:
     * - nonce: a security nonce that must be verified
     * - category: a taxonomy term slug or 'all'
     * - search: a search string
     * - page: the desired page number (integer >= 1)
     */
    public static function ajax_filter_items() {
        // Verify nonce for security.
        $nonce = isset($_POST['nonce']) ? sanitize_text_field($_POST['nonce']) : '';
        if (!wp_verify_nonce($nonce, 'fgep_nonce')) {
            wp_send_json_error('Invalid nonce');
        }

        // Sanitize inputs from the request.
        $term_slug = isset($_POST['term']) ? sanitize_text_field($_POST['term']) : 'all';
        $search    = isset($_POST['search']) ? sanitize_text_field($_POST['search']) : '';
        $paged     = isset($_POST['page']) ? absint($_POST['page']) : 1;
        if ($paged < 1) {
            $paged = 1;
        }
        $per_page  = isset($_POST['per_page']) ? absint($_POST['per_page']) : 6;
        if ($per_page < 1) {
            $per_page = 6;
        }
        $post_type = isset($_POST['post_type']) ? sanitize_key($_POST['post_type']) : 'post';
        $taxonomy  = isset($_POST['taxonomy']) ? sanitize_key($_POST['taxonomy']) : '';
        $meta_key  = isset($_POST['meta_key']) ? sanitize_key($_POST['meta_key']) : '';
        $template_id = isset($_POST['template_id']) ? absint($_POST['template_id']) : 0;

        // Build query arguments for retrieving posts.
        $args = [
            'post_type'      => $post_type,
            'posts_per_page' => $per_page,
            'paged'          => $paged,
            'post_status'    => 'publish',
        ];
        // Apply taxonomy filter if a specific term is selected and taxonomy exists.
        if ($term_slug && $term_slug !== 'all' && $taxonomy && taxonomy_exists($taxonomy)) {
            $args['tax_query'] = [
                [
                    'taxonomy' => $taxonomy,
                    'field'    => 'slug',
                    'terms'    => $term_slug,
                ],
            ];
        }
        // Apply search filter if provided.
        if ($search) {
            $args['s'] = $search;
        }

        $query = new WP_Query($args);

        // Build items HTML.
        ob_start();
        if ($query->have_posts()) {
            echo '<div class="fgep-items">';
            while ($query->have_posts()) {
                $query->the_post();
                if ($template_id) {
                    echo \Elementor\Plugin::$instance->frontend->get_builder_content_for_display($template_id);
                } else {
                    echo self::get_item_html($taxonomy, $meta_key);
                }
            }
            echo '</div><!-- .fgep-items -->';
        } else {
            echo '<p class="fgep-no-results">' . esc_html__('No items found.', 'filterable-gallery-for-elementor') . '</p>';
        }
        $items_html = ob_get_clean();
        wp_reset_postdata();

        // Build pagination HTML.
        $pagination_html = '';
        $total_pages = $query->max_num_pages;
        if ($total_pages > 1) {
            ob_start();
            echo '<div class="fgep-pagination">';
            for ($i = 1; $i <= $total_pages; $i++) {
                $active = ($i === $paged) ? ' active' : '';
                echo '<a href="#" class="fgep-page' . $active . '" data-page="' . esc_attr($i) . '">' . esc_html($i) . '</a>';
            }
            echo '</div><!-- .fgep-pagination -->';
            $pagination_html = ob_get_clean();
        }

        // Determine which terms to return for the filter bar. If a specific term is selected
        // and taxonomy exists, return its child terms; otherwise return top‑level terms.
        $terms_html = '';
        if ($taxonomy && taxonomy_exists($taxonomy)) {
            $term_args = [
                'taxonomy'   => $taxonomy,
                'hide_empty' => false,
            ];
            if ($term_slug && $term_slug !== 'all') {
                $selected_term = get_term_by('slug', $term_slug, $taxonomy);
                if ($selected_term && !is_wp_error($selected_term)) {
                    $term_args['parent'] = $selected_term->term_id;
                }
            } else {
                $term_args['parent'] = 0;
            }
            $term_list = get_terms($term_args);
            ob_start();
            echo '<a href="#" class="fgep-term' . (($term_slug === 'all') ? ' active' : '') . '" data-term="all">' . esc_html__('All', 'filterable-gallery-for-elementor') . '</a>';
            if (!is_wp_error($term_list) && !empty($term_list)) {
                foreach ($term_list as $t) {
                    $active = ($term_slug === $t->slug) ? ' active' : '';
                    echo '<a href="#" class="fgep-term' . $active . '" data-term="' . esc_attr($t->slug) . '">' . esc_html($t->name) . '</a>';
                }
            }
            $terms_html = ob_get_clean();
        }

        // Construct JSON response with separate segments.
        wp_send_json_success([
            'items_html'      => $items_html,
            'pagination_html' => $pagination_html,
            'terms_html'      => $terms_html,
        ]);
    }
}
endif; // end class_exists check

// Kick things off only if the class is defined.
if (class_exists('FGEP_Plugin')) {
    FGEP_Plugin::init();
}
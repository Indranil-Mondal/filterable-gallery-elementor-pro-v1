<?php
/**
 * Elementor widget for the filterable gallery.
 *
 * This widget outputs a gallery of media attachments and exposes controls within the Elementor
 * editor to select the number of items per page and the taxonomy used for filtering. It uses
 * the AJAX handler registered in the main plugin file to fetch data when the user interacts with
 * the filter bar, search input or pagination links.
 */

if (!defined('ABSPATH')) {
    exit;
}

use Elementor\Widget_Base;
use Elementor\Controls_Manager;
use Elementor\Group_Control_Typography;
use Elementor\Group_Control_Color;

class FGEP_Filterable_Gallery_Widget extends Widget_Base {
    /**
     * Get widget name.
     *
     * @return string Widget name.
     */
    public function get_name() {
        return 'filterable_gallery_widget';
    }

    /**
     * Get widget title.
     *
     * @return string Widget title.
     */
    public function get_title() {
        return __('Filterable Gallery', 'filterable-gallery-elementor-pro');
    }

    /**
     * Get widget icon.
     *
     * @return string Icon CSS class.
     */
    public function get_icon() {
        return 'eicon-gallery-grid';
    }

    /**
     * Get widget categories.
     *
     * @return array Categories.
     */
    public function get_categories() {
        return ['general'];
    }

    /**
     * Register controls for the Elementor editor.
     */
    protected function register_controls() {
        // Content section.
        $this->start_controls_section(
            'section_content',
            [
                'label' => __('Content', 'filterable-gallery-elementor-pro'),
                'tab'   => Controls_Manager::TAB_CONTENT,
            ]
        );

        $this->add_control(
            'items_per_page',
            [
                'label'   => __('Items per page', 'filterable-gallery-elementor-pro'),
                'type'    => Controls_Manager::NUMBER,
                'default' => 6,
                'min'     => 1,
            ]
        );

        // Allow users to pick which post type to query.
        $post_types = get_post_types(['public' => true], 'objects');
        $post_type_options = [];
        foreach ($post_types as $pt) {
            $post_type_options[$pt->name] = $pt->label;
        }
        $this->add_control(
            'post_type',
            [
                'label'   => __('Post Type', 'filterable-gallery-elementor-pro'),
                'type'    => Controls_Manager::SELECT,
                'options' => $post_type_options,
                'default' => 'post',
            ]
        );

        // Control to specify which taxonomy key to use for categories/terms.
        $this->add_control(
            'taxonomy_key',
            [
                'label'       => __('Taxonomy Slug', 'filterable-gallery-elementor-pro'),
                'type'        => Controls_Manager::TEXT,
                'default'     => 'category',
                'description' => __('Enter the taxonomy slug used for categories (e.g., category, genre).', 'filterable-gallery-elementor-pro'),
            ]
        );

        // Control for meta key storing video URL.
        $this->add_control(
            'meta_key',
            [
                'label'       => __('Video Meta Key', 'filterable-gallery-elementor-pro'),
                'type'        => Controls_Manager::TEXT,
                'default'     => '',
                'description' => __('Enter the custom field key that stores the video URL for each post.', 'filterable-gallery-elementor-pro'),
            ]
        );

        // Optional control for Elementor loop template ID (not currently implemented).
        $this->add_control(
            'loop_id',
            [
                'label'       => __('Loop Template ID', 'filterable-gallery-elementor-pro'),
                'type'        => Controls_Manager::NUMBER,
                'default'     => '',
                'description' => __('Optional: supply an Elementor loop template ID for card design (not used in this version).', 'filterable-gallery-elementor-pro'),
            ]
        );

        $this->end_controls_section();

        // Style section for filter bar.
        $this->start_controls_section(
            'section_filter_style',
            [
                'label' => __('Filter Bar', 'filterable-gallery-elementor-pro'),
                'tab'   => Controls_Manager::TAB_STYLE,
            ]
        );
        $this->add_control(
            'filter_color',
            [
                'label'     => __('Filter Text Color', 'filterable-gallery-elementor-pro'),
                'type'      => Controls_Manager::COLOR,
                'selectors' => [
                    '{{WRAPPER}} .fgep-filter a' => 'color: {{VALUE}}',
                ],
            ]
        );
        $this->add_group_control(
            Group_Control_Typography::get_type(),
            [
                'name'     => 'filter_typography',
                'selector' => '{{WRAPPER}} .fgep-filter a',
            ]
        );
        $this->end_controls_section();

        // Style section for items.
        $this->start_controls_section(
            'section_items_style',
            [
                'label' => __('Items', 'filterable-gallery-elementor-pro'),
                'tab'   => Controls_Manager::TAB_STYLE,
            ]
        );
        $this->add_group_control(
            Group_Control_Typography::get_type(),
            [
                'name'     => 'item_title_typography',
                'selector' => '{{WRAPPER}} .fgep-item h4',
            ]
        );
        $this->add_control(
            'item_title_color',
            [
                'label'     => __('Title Color', 'filterable-gallery-elementor-pro'),
                'type'      => Controls_Manager::COLOR,
                'selectors' => [
                    '{{WRAPPER}} .fgep-item h4' => 'color: {{VALUE}}',
                ],
            ]
        );
        $this->end_controls_section();
    }

    /**
     * Render the widget on the front end.
     */
    protected function render() {
        // Get the settings specified in the Elementor editor.
        $settings     = $this->get_settings_for_display();
        $per_page     = !empty($settings['items_per_page']) ? absint($settings['items_per_page']) : 6;
        $post_type    = !empty($settings['post_type']) ? sanitize_key($settings['post_type']) : 'post';
        $taxonomy     = !empty($settings['taxonomy_key']) ? sanitize_key($settings['taxonomy_key']) : 'category';
        $meta_key     = !empty($settings['meta_key']) ? sanitize_key($settings['meta_key']) : '';

        // Enqueue our assets. They were registered in the main plugin file.
        wp_enqueue_style('fgep-gallery-css');
        wp_enqueue_script('fgep-gallery-js');
        // Pass data to JS for AJAX calls.
        wp_localize_script(
            'fgep-gallery-js',
            'fgep_ajax',
            [
                'ajax_url'  => admin_url('admin-ajax.php'),
                'nonce'     => wp_create_nonce('fgep_nonce'),
                'per_page'  => $per_page,
                'post_type' => $post_type,
                'taxonomy'  => $taxonomy,
                'meta_key'  => $meta_key,
            ]
        );

        // Fetch top‑level terms for the filter bar. If taxonomy does not exist, leave empty.
        $terms = [];
        if (taxonomy_exists($taxonomy)) {
            $terms = get_terms([
                'taxonomy'   => $taxonomy,
                'parent'     => 0,
                'hide_empty' => false,
            ]);
        }

        // Generate initial list of posts. We query the selected post type.
        $query_args = [
            'post_type'      => $post_type,
            'posts_per_page' => $per_page,
            'post_status'    => 'publish',
            'paged'          => 1,
        ];
        // Fetch posts.
        $query = new \WP_Query($query_args);

        ?>
        <div class="fgep-wrapper" data-items-per-page="<?php echo esc_attr($per_page); ?>">
            <div class="fgep-filter">
				<div class="filters-and-reset">
					<div class="fgep-terms">
						<a href="#" class="fgep-term active" data-term="all"><?php esc_html_e('All', 'filterable-gallery-elementor-pro'); ?></a>
						<?php if (!empty($terms) && !is_wp_error($terms)) : ?>
							<?php foreach ($terms as $term) : ?>
								<a href="#" class="fgep-term" data-term="<?php echo esc_attr($term->slug); ?>">
									<?php echo esc_html($term->name); ?>
								</a>
							<?php endforeach; ?>
						<?php endif; ?>

					</div><!-- .fgep-terms -->
					<div class="fgep-reset-wrap">
							<a href="#" class="fgep-reset" title="Reset filter" role="button">
								<span>&#x21BA;</span> <!-- Unicode for a reset/refresh symbol -->
							</a>
					</div>
				</div>
                <input type="text" id="fgep-search" placeholder="<?php esc_attr_e('Search...', 'filterable-gallery-elementor-pro'); ?>" />
            </div><!-- .fgep-filter -->
            <div class="fgep-container">
                <?php
                if ($query->have_posts()) {
                    echo '<div class="fgep-items">';
                    while ($query->have_posts()) {
                        $query->the_post();
                        // Category slugs for data attribute.
                        $cat_slugs = '';
                        if (taxonomy_exists($taxonomy)) {
                            $item_terms = wp_get_post_terms(get_the_ID(), $taxonomy, ['fields' => 'slugs']);
                            if (!is_wp_error($item_terms) && !empty($item_terms)) {
                                $cat_slugs = implode(' ', $item_terms);
                            }
                        }
                        // Featured image URL.
                        $thumb_url = get_the_post_thumbnail_url(get_the_ID(), 'large');
                        // Video URL from meta.
                        $video_url = $meta_key ? get_post_meta(get_the_ID(), $meta_key, true) : '';
                        // Description/excerpt.
                        $desc = has_excerpt() ? get_the_excerpt() : wp_trim_words(get_the_content(), 30, '');
                        // Tags list (names).
                        $tags_list = wp_get_post_terms(get_the_ID(), $taxonomy, ['fields' => 'names']);
                        $tags_str  = !empty($tags_list) && !is_wp_error($tags_list) ? implode(', ', $tags_list) : '';
                        ?>
                        <div class="fgep-item" data-categories="<?php echo esc_attr($cat_slugs); ?>" data-video="<?php echo esc_attr($video_url); ?>" data-title="<?php echo esc_attr(get_the_title()); ?>" data-description="<?php echo esc_attr($desc); ?>" data-tags="<?php echo esc_attr($tags_str); ?>">
                            <?php if ($thumb_url) { ?>
                                <img src="<?php echo esc_url($thumb_url); ?>" alt="<?php echo esc_attr(get_the_title()); ?>" loading="lazy" />
                            <?php } else { ?>
                                <div class="fgep-placeholder"></div>
                            <?php } ?>
                            <h4 class="fgep-title"><?php echo esc_html(get_the_title()); ?></h4>
                        </div>
                        <?php
                    }
                    echo '</div><!-- .fgep-items -->';
                    // Pagination controls.
                    $total_pages = $query->max_num_pages;
                    if ($total_pages > 1) {
                        echo '<div class="fgep-pagination">';
                        for ($i = 1; $i <= $total_pages; $i++) {
                            $active = ($i === 1) ? ' active' : '';
                            echo '<a href="#" class="fgep-page' . $active . '" data-page="' . esc_attr($i) . '">' . esc_html($i) . '</a>';
                        }
                        echo '</div><!-- .fgep-pagination -->';
                    }
                } else {
                    echo '<p class="fgep-no-results">' . esc_html__('No items found.', 'filterable-gallery-elementor-pro') . '</p>';
                }
                wp_reset_postdata();
                ?>
            </div><!-- .fgep-container -->
        </div><!-- .fgep-wrapper -->
        <?php
    }
}
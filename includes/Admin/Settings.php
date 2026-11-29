<?php

namespace WPSP\Admin;

use WPSP\API\Settings as APISettings;
use WPSP\Helper;

class Settings
{
    protected $builder;
    protected $settings;
    protected $data;
    protected $slug;
    protected $option_name;

    public function __construct($pageSlug, $option_name)
    {
        $this->slug = $pageSlug;
        $this->option_name = $option_name;
        $this->load_dependency();
    }

    public function load_dependency()
    {
        new Settings\Assets($this->slug, $this);
        add_action('wpsp_save_settings_default_value', array($this, 'save_option_value'));
        add_action('wpsp_backfill_missing_defaults', array($this, 'backfill_missing_defaults'));
        add_filter('wpsp_settings_before_save', [$this, 'wpsp_update_settings']);
        // Last, so tabs that extensions add (Pro's Google Business) get the same look.
        add_filter('wpsp_social_template_tabs', [$this, 'restyle_template_tabs'], PHP_INT_MAX);
    }

    /**
     * Social Templates in the new design: one card per network, the template field becomes the editor
     * with tags and a preview, and each option gets a one-line hint instead of the (i) tooltip.
     * Only labels, hints, types and order change; names and defaults stay, so nothing saved moves.
     *
     * @param array $tabs Network tabs keyed by tab name.
     * @return array
     */
    public function restyle_template_tabs($tabs)
    {
        if (!is_array($tabs)) {
            return $tabs;
        }
        $logos = [
            'facebook'        => 'facebook.svg',
            'twitter'         => 'twitter.svg',
            'linkedin'        => 'linkedin.svg',
            'pinterest'       => 'pinterest.svg',
            'instagram'       => 'instagram.png',
            'medium'          => 'medium.svg',
            'threads'         => 'threads.svg',
            'bluesky'         => 'bluesky.svg',
            'mastodon'        => 'mastodon.svg',
            'google_business' => 'google-my-business-logo.svg',
        ];
        foreach ($tabs as $key => &$tab) {
            if (!is_array($tab) || empty($tab['fields']) || !is_array($tab['fields'])) {
                continue;
            }
            $network = preg_replace('/^layouts_/', '', isset($tab['name']) ? $tab['name'] : (string) $key);
            $label   = isset($tab['label']) ? $tab['label'] : ucfirst($network);
            if (empty($tab['icon']) && isset($logos[$network])) {
                $tab['icon'] = WPSP_ASSETS_URI . 'images/' . $logos[$network];
            }
            foreach ($tab['fields'] as &$section) {
                if (!is_array($section) || (isset($section['type']) && 'section' !== $section['type'])) {
                    continue;
                }
                $docs = '';
                if (!empty($section['sub_title']) && preg_match('/href="([^"]+)"/', $section['sub_title'], $match)) {
                    $docs = $match[1];
                }
                /* translators: %s: social network name */
                $line = sprintf(__('How your posts read when SchedulePress shares them to %s.', 'wp-scheduled-posts'), $label);
                if ($docs) {
                    $line .= ' <a target="_blank" href="' . esc_url($docs) . '">' . esc_html__('Read the docs', 'wp-scheduled-posts') . '</a>';
                }
                $section['label']     = $label;
                $section['sub_title'] = $line;
                $has_group            = false;
                foreach ((array) (isset($section['fields']) ? $section['fields'] : []) as $index => $group) {
                    if (is_array($group) && isset($group['type']) && 'group' === $group['type'] && !empty($group['fields'])) {
                        $section['fields'][$index]['fields'] = $this->restyle_template_fields($group['fields'], $network, $label);
                        $has_group = true;
                    }
                }
                // Free's locked Google Business tab holds only the upgrade text.
                $section['classes'] = 'wpsp-group wpsp-tpl' . ($has_group ? '' : ' wpsp-tpl-locked');
            }
            unset($section);
        }
        unset($tab);
        return $tabs;
    }

    /**
     * @param array  $fields  One network's template fields.
     * @param string $network e.g. `facebook`.
     * @param string $label   e.g. `Facebook`.
     * @return array
     */
    private function restyle_template_fields($fields, $network, $label)
    {
        // The character limit field is named differently per network (status_limit, tweet_limit, note_limit).
        $limit_name = '';
        $limit_max  = 0;
        foreach ($fields as $field) {
            $name = isset($field['name']) ? $field['name'] : '';
            if (isset($field['type']) && 'number' === $field['type'] && 'post_share_limit' !== $name && '_limit' === substr($name, -6)) {
                $limit_name = $name;
                $limit_max  = (int) (isset($field['max']) ? $field['max'] : (isset($field['default']) ? $field['default'] : 0));
            }
        }
        $hints = [
            'is_show_meta'            => __('Adds Open Graph tags to your pages, so Facebook shows the right title, image and text.', 'wp-scheduled-posts'),
            'is_category_as_tags'     => __("Adds the post's categories to {tags} as hashtags.", 'wp-scheduled-posts'),
            'content_source'          => __('Which text fills {content}.', 'wp-scheduled-posts'),
            'post_share_limit'        => __('How many times one post can be shared to each profile. 0 = no limit.', 'wp-scheduled-posts'),
            'remove_css_from_content' => __('Leaves out style code when the post content is shared.', 'wp-scheduled-posts'),
            'is_show_post_thumbnail'  => __('Attaches the featured image to the post.', 'wp-scheduled-posts'),
            'is_set_image_link'       => __('Uses the featured image as the Pin image.', 'wp-scheduled-posts'),
        ];
        if ('facebook' === $network) {
            $hints['content_type'] = __('Link: only the link preview, the template is not used. Status: only the text. Status + Link: the text with a link preview.', 'wp-scheduled-posts');
        } elseif ('linkedin' === $network) {
            $hints['content_type'] = __('Link: the text with a link card. Status: only the text. Media: the text with the featured image.', 'wp-scheduled-posts');
        }
        if ($limit_name) {
            $hints[$limit_name] = 'twitter' === $network
                /* translators: %s: highest allowed number of characters */
                ? sprintf(__('Longest shared text, in characters (up to %s). X counts a link as 23.', 'wp-scheduled-posts'), number_format_i18n($limit_max))
                /* translators: %s: highest allowed number of characters */
                : sprintf(__('Longest shared text, in characters (up to %s).', 'wp-scheduled-posts'), number_format_i18n($limit_max));
        }
        foreach ($fields as &$field) {
            if (!is_array($field)) {
                continue;
            }
            $name = isset($field['name']) ? $field['name'] : '';
            unset($field['info']);
            if (isset($field['label']) && is_string($field['label'])) {
                $field['label'] = rtrim(trim($field['label']), ':');
            }
            if ('template_structure' === $name) {
                $field['type']          = 'social-template';
                $field['label']         = __('Share template', 'wp-scheduled-posts');
                $field['help']          = __('Click a tag to add it. Each tag starts a new line in the shared text.', 'wp-scheduled-posts');
                $field['priority']      = 1;
                $field['network']       = $network;
                $field['network_label'] = $label;
                $field['limit_name']    = $limit_name;
                $field['limit_default'] = $limit_max;
            } elseif (isset($hints[$name])) {
                $field['help'] = $hints[$name];
            }
        }
        unset($field);
        return $fields;
    }

    public function wpsp_update_settings($settings)
    {
        $limits = [
            'facebook' => [
                'status_limit' => 63206,
            ],
            'twitter' => [
                'tweet_limit' => 280,
            ],
            'linkedin' => [
                'status_limit' => 1300,
            ],
            'pinterest' => [
                'note_limit' => 500,
            ],
            'instagram' => [
                'note_limit' => 2100,
            ],
            'medium' => [
                'note_limit' => 45000,
            ],
            'threads' => [
                'note_limit' => 480,
            ],
            'bluesky' => [
                'note_limit' => 300,
            ],
            'mastodon' => [
                'note_limit' => 500,
            ],
        ];
        foreach (\WPSP\Social\Platforms::registered() as $extension_slug => $extension) {
            $limit_key = !empty($extension['limit_key']) ? $extension['limit_key'] : 'note_limit';
            $limits[$extension_slug] = [
                $limit_key => isset($extension['char_limit']) ? (int) $extension['char_limit'] : 0,
            ];
        }
        foreach ($limits as $platform => $platform_limits) {
            if (isset($settings['social_templates'][$platform]) && is_array($settings['social_templates'][$platform])) {
                foreach ($platform_limits as $key => $limit) {
                    if (isset($settings['social_templates'][$platform][$key]) && $settings['social_templates'][$platform][$key] > $limit) {
                        $settings['social_templates'][$platform][$key] = $limit;
                    }
                }
            }
        }
        return $settings;
    }


    /**
     * Convert `fields` associative array to numeric array recursively.
     * @todo improve implementation.
     *
     * @param array $arr
     * @return array
     */
    public function normalize($arr)
    {

        if (!empty($arr['fields'])) {
            $arr['fields'] = array_values($arr['fields']);
        }

        if (!empty($arr['options'])) {
            $arr['options'] = array_values($arr['options']);
        }

        if (!empty($arr['tabs'])) {
            $arr['tabs'] = array_values($arr['tabs']);
        }

        if (is_array($arr)) {
            foreach ($arr as $key => $value) {
                if (is_array($value)) {
                    $arr[$key] = $this->normalize($value);
                }
            }
        }
        return $arr;
    }

    public static function normalize_options($fields, $key = '', $value = [], $return = [])
    {

        foreach ($fields as $val => $label) {
            if (empty($return[$val]) && !is_array($label)) {
                $return[$val] = [
                    'value' => $val,
                    'label' => $label,
                ];
            } elseif (empty($return[$val])) {
                $return[$val] = $label;
            }
            if (!empty($key)) {
                $return[$val] = Rules::includes($key, $value, false, $return[$val]);
            }
        }

        return $return;
    }

    public function get_settings_array()
    {
        $wpsp_option = get_option($this->option_name);
        $wpsp_option = json_decode($wpsp_option);

        $settings = $this->normalize($this->apply_platform_filters([
            'id' => 'tab-sidebar-layout',
            'name' => 'tab_sidebar_layout',
            'label' => __('Layout', 'wp-scheduled-posts'),
            'classes' => 'tab-layout',
            'type' => "tab",
            'completionTrack' => true,
            'sidebar' => false,
            'title' => false,
            'is_pro_active' => (defined('WPSP_PRO_VERSION') ? WPSP_PRO_VERSION : ''),
            'savedValues' => $wpsp_option,
            'values' => $wpsp_option,
            'submit' => [
                'show' => false,
            ],
            'step' => [
                'show' => false
            ],
            'config' => [
                'active' => 'layout_general',
            ],
            'tabs' => apply_filters('wpsp_layout_tabs', [
                'layout_general' => [
                    'id' => 'layout_general',
                    'name' => 'layout_general',
                    'label' => __('General', 'wp-scheduled-posts'),
                    'priority' => 5,
                    'fields' => apply_filters('wpsp_general_fields', [
                        // Five groups, as in the new General page design. Values are stored by field name, so moving a
                        // field between groups changes nothing saved. Changes save on their own (SettingsInner), no Save button.
                        'general_visibility' => [
                            'name' => 'general_visibility',
                            'type' => 'section',
                            'label' => __('Visibility & Dashboard Display', 'wp-scheduled-posts'),
                            'sub_title' => __('Where scheduled posts appear inside the WP admin.', 'wp-scheduled-posts'),
                            'classes' => 'wpsp-group',
                            'priority' => 6,
                            'fields' => [
                                // this is critical for the default settings value to work
                                // includes/Installer.php:is_settings_empty()
                                'is_show_dashboard_widget' => [
                                    'name' => 'is_show_dashboard_widget',
                                    'type' => 'toggle',
                                    'label' => __('Show Scheduled Posts in Dashboard Widget', 'wp-scheduled-posts'),
                                    'help' => __('Display a quick widget on the WordPress dashboard.', 'wp-scheduled-posts'),
                                    'default' => 1,
                                    'priority' => 3,
                                ],
                                'is_show_sitewide_bar_posts' => [
                                    'name' => 'is_show_sitewide_bar_posts',
                                    'type' => 'toggle',
                                    'label' => __('Show Scheduled Posts in Sitewide Admin Bar', 'wp-scheduled-posts'),
                                    'help' => __('Appears on the front-end admin bar across the site.', 'wp-scheduled-posts'),
                                    'default' => 1,
                                    'priority' => 5,
                                ],
                                'is_show_admin_bar_posts' => [
                                    'name' => 'is_show_admin_bar_posts',
                                    'type' => 'toggle',
                                    'label' => __('Show Scheduled Posts in Admin Bar', 'wp-scheduled-posts'),
                                    'help' => __('Quick access dropdown inside the WP admin top bar.', 'wp-scheduled-posts'),
                                    'default' => 1,
                                    'priority' => 6,
                                ],
                                'adminbar_list_structure' => [
                                    'name' => 'adminbar_list_structure',
                                    'type' => 'section',
                                    'label' => __('Custom Item Template for Admin Bar', 'wp-scheduled-posts'),
                                    'collapsible' => true,
                                    'collapsed' => true,
                                    'classes' => 'section-collapsible wpsp-collapsible',
                                    'default' => 1,
                                    'priority' => 15,
                                    'fields' => [
                                        'adminbar_list_structure_template' => [
                                            'id' => 'adminbar_list_structure_template',
                                            'name' => 'adminbar_list_structure_template',
                                            'type' => 'text',
                                            'label' => __('Item template', 'wp-scheduled-posts'),
                                            'help' => __('Use %TITLE% for the post title, %AUTHOR% for the author and %DATE% for the scheduled time. HTML is allowed.', 'wp-scheduled-posts'),
                                            'default' => '<strong>%TITLE%</strong> / %AUTHOR% / %DATE%',
                                            'priority' => 5,
                                        ],
                                        'adminbar_list_structure_title_length' => [
                                            'id' => 'adminbar_list_structure_title_length',
                                            'name' => 'adminbar_list_structure_title_length',
                                            'type' => 'text',
                                            'label' => __('Title length', 'wp-scheduled-posts'),
                                            'help' => __('Maximum characters shown per item.', 'wp-scheduled-posts'),
                                            'default' => '45',
                                            'priority' => 10,
                                        ],
                                        'adminbar_list_structure_date_format' => [
                                            'id' => 'adminbar_list_structure_date_format',
                                            'name' => 'adminbar_list_structure_date_format',
                                            'type' => 'text',
                                            'label' => __('Date format', 'wp-scheduled-posts'),
                                            'help' => __('PHP date format for the scheduled time.', 'wp-scheduled-posts'),
                                            'default' => 'M-d h:i:a',
                                            'priority' => 15,
                                        ],
                                    ]
                                ],
                            ],
                        ],
                        'general_content' => [
                            'name' => 'general_content',
                            'type' => 'section',
                            'label' => __('Content & Taxonomy Filters', 'wp-scheduled-posts'),
                            'sub_title' => __('Pick which post types and taxonomies SchedulePress should manage.', 'wp-scheduled-posts'),
                            'classes' => 'wpsp-group',
                            'priority' => 7,
                            'fields' => [
                                'allow_post_types' => [
                                    'name' => 'allow_post_types',
                                    'label' => __('Show Post Types', 'wp-scheduled-posts'),
                                    'help' => __('SchedulePress will load for the selected post types only.', 'wp-scheduled-posts'),
                                    'type' => 'checkbox-select',
                                    'multiple' => true,
                                    'priority' => 7,
                                    'icon_classes' => 'wpsp-icon wpsp-close',
                                    'option' => self::normalize_options(\WPSP\Helper::get_all_post_type()),
                                    'default' => ['post'],
                                ],
                                'allow_taxonomy_as_tags' => [
                                    'name' => 'allow_taxonomy_as_tags',
                                    'label' => __('Allow Taxonomy as Tags', 'wp-scheduled-posts'),
                                    'help' => __('Terms of these taxonomies are added as hashtags when a post is shared.', 'wp-scheduled-posts'),
                                    'type' => 'checkbox-select',
                                    'multiple' => true,
                                    'priority' => 7.5,
                                    'icon_classes' => 'wpsp-icon wpsp-close',
                                    'option' => self::normalize_options(\WPSP\Helper::get_all_taxonomies()),
                                    'default' => ['category', 'post_tag'],
                                ],
                                'allow_categories' => [
                                    'name' => 'allow_categories',
                                    'label' => __('Show Categories', 'wp-scheduled-posts'),
                                    'help' => __('Limit the categories offered in the Calendar.', 'wp-scheduled-posts'),
                                    'type' => 'checkbox-select-async',
                                    'multiple' => true,
                                    'default' => ['all'],
                                    'priority' => 8,
                                    'icon_classes' => 'wpsp-icon wpsp-close',
                                ],
                            ],
                        ],
                        'general_elementor' => [
                            'name' => 'general_elementor',
                            'type' => 'section',
                            'label' => __('Elementor Integration', 'wp-scheduled-posts'),
                            'sub_title' => __('Behavior of SchedulePress inside the Elementor editor.', 'wp-scheduled-posts'),
                            'classes' => 'wpsp-group',
                            'priority' => 8,
                            'fields' => [
                                'show_on_elementor_editor' => [
                                    'name' => 'show_on_elementor_editor',
                                    'type' => 'toggle',
                                    'label' => __('Show Scheduled Posts in Elementor', 'wp-scheduled-posts'),
                                    'help' => __('Adds the SchedulePress panel to the Elementor editor.', 'wp-scheduled-posts'),
                                    'priority' => 25,
                                    'default' => 1,
                                ],
                                'show_elementor_section_schedule' => [
                                    'name' => 'show_elementor_section_schedule',
                                    'type' => 'toggle',
                                    'label' => __('Show Elementor Section Schedule', 'wp-scheduled-posts'),
                                    'help' => __('Schedule any section of a page or post in Elementor.', 'wp-scheduled-posts'),
                                    'priority' => 26,
                                    'default' => false,
                                    'description' => __('Upgrade to Premium', 'wp-scheduled-posts'),
                                    'is_pro' => true,
                                ],
                            ],
                        ],
                        'general_publishing' => [
                            'name' => 'general_publishing',
                            'type' => 'section',
                            'label' => __('Publishing Controls', 'wp-scheduled-posts'),
                            'sub_title' => __('Fine-tune how and when content goes live, and manage republishing behaviour.', 'wp-scheduled-posts'),
                            'classes' => 'wpsp-group',
                            'priority' => 9,
                            'fields' => [
                                'post_republish_unpublish' => [
                                    'name' => 'post_republish_unpublish',
                                    'type' => 'toggle',
                                    'label' => __('Post Republish and Unpublish', 'wp-scheduled-posts'),
                                    'help' => __('Schedule a post to be republished or taken down at a set time.', 'wp-scheduled-posts'),
                                    'priority' => 30,
                                    'description' => __('Upgrade to Premium', 'wp-scheduled-posts'),
                                    'default' => true,
                                    'is_pro' => true,
                                ],
                                'is_republish_social_share' => [
                                    'name' => 'is_republish_social_share',
                                    'type' => 'toggle',
                                    'label' => __('Active Republish Social Share', 'wp-scheduled-posts'),
                                    'help' => __('Share the post to your social profiles again each time it is republished.', 'wp-scheduled-posts'),
                                    'description' => __('Upgrade to Premium', 'wp-scheduled-posts'),
                                    'priority' => 35,
                                    'default' => true,
                                    'is_pro' => true,
                                ],
                                'show_publish_post_button' => [
                                    'name' => 'show_publish_post_button',
                                    'type' => 'toggle',
                                    'label' => __('Show Publish Post Immediately Button', 'wp-scheduled-posts'),
                                    'help' => __('Adds a one-click "Publish now" button to scheduled posts.', 'wp-scheduled-posts'),
                                    'default' => 1,
                                    'priority' => 20,
                                ],
                                'utm_tags_on_shared_links' => [
                                    'name' => 'utm_tags_on_shared_links',
                                    'type' => 'toggle',
                                    'label' => __('Add UTM Tags to Shared Links', 'wp-scheduled-posts'),
                                    'help' => __('Tags each shared link so Google Analytics shows which network sent the visit. Links that already have UTM tags are left as they are.', 'wp-scheduled-posts'),
                                    'default' => 1,
                                    'priority' => 20.5,
                                ],
                                'post_publishing_and_sharing_option' => [
                                    'name' => 'post_publishing_and_sharing_option',
                                    'type' => 'section',
                                    'label' => __('Enhanced Post Publishing & Sharing Options', 'wp-scheduled-posts'),
                                    'classes' => 'wpsp-subgroup',
                                    'default' => 1,
                                    'priority' => 40,
                                    'fields' => [
                                        'set_future_date_on_post_publish' => [
                                            'name' => 'set_future_date_on_post_publish',
                                            'type' => 'toggle',
                                            'label' => __('Publish Now with Future Date', 'wp-scheduled-posts'),
                                            'help' => __('Publish the post now while it shows the future date you picked.', 'wp-scheduled-posts'),
                                            'description' => __('Upgrade to Premium', 'wp-scheduled-posts'),
                                            'priority' => 10,
                                            'default' => false,
                                            'is_pro' => true,
                                        ],
                                        'is_share_on_post_publish' => [
                                            'name' => 'is_share_on_post_publish',
                                            'type' => 'toggle',
                                            'label' => __('Auto-Share upon Publishing', 'wp-scheduled-posts'),
                                            'help' => __('Share to your connected social profiles when a post goes live.', 'wp-scheduled-posts'),
                                            'description' => __('Upgrade to Premium', 'wp-scheduled-posts'),
                                            'priority' => 20,
                                            'default' => false,
                                            'is_pro' => true,
                                        ],
                                        'allow_post_type_for_future_date_and_published_share' => [
                                            'name' => 'allow_post_type_for_future_date_and_published_share',
                                            'label' => __('Show Post Types', 'wp-scheduled-posts'),
                                            'help' => __('The two options above work for these post types.', 'wp-scheduled-posts'),
                                            'type' => 'checkbox-select',
                                            'multiple' => true,
                                            'priority' => 55,
                                            'icon_classes' => 'wpsp-icon wpsp-close',
                                            'option' => self::normalize_options(\WPSP\Helper::get_all_post_type()),
                                            'default' => ['post'],
                                            'rules' => Rules::logicalRule([
                                                Rules::is('set_future_date_on_post_publish', true),
                                                Rules::is('is_share_on_post_publish', true),
                                            ], 'OR'),
                                        ],
                                    ]
                                ],
                            ],
                        ],
                        'general_defaults' => [
                            'name' => 'general_defaults',
                            'type' => 'section',
                            'label' => __('Defaults & Permissions', 'wp-scheduled-posts'),
                            'sub_title' => __('Default schedule timing and who can use SchedulePress.', 'wp-scheduled-posts'),
                            'classes' => 'wpsp-group',
                            'priority' => 10,
                            'fields' => [
                                'allow_user_by_role' => [
                                    'name' => 'allow_user_by_role',
                                    'label' => __('Allow Users', 'wp-scheduled-posts'),
                                    'help' => __('User roles that can access SchedulePress features.', 'wp-scheduled-posts'),
                                    'type' => 'checkbox-select',
                                    'multiple' => true,
                                    'priority' => 9,
                                    'icon_classes' => 'wpsp-icon wpsp-close',
                                    'option' => self::normalize_options(\WPSP\Helper::get_all_roles()),
                                    'default' => ['administrator'],
                                ],
                                'calendar_schedule_time' => [
                                    'id' => 'calendar_schedule_time',
                                    'name' => 'calendar_schedule_time',
                                    'label' => __('Calendar Default Schedule Time', 'wp-scheduled-posts'),
                                    'help' => __('New posts on the Calendar use this time by default.', 'wp-scheduled-posts'),
                                    'type' => 'time',
                                    'default' => '00:00',
                                    'priority' => 10,
                                ],
                            ],
                        ],
                    ])
                ],
                'layout_calendar' => [
                    'id' => 'layout_calendar',
                    'name' => 'layout_calendar',
                    'label' => __('Calendar', 'wp-scheduled-posts'),
                    'priority' => 10,
                    'fields' => [
                        [
                            'name' => 'calendar_section',
                            'type' => 'section',
                            'label' => null,
                            'priority' => 2,
                            'fields' => [
                                [
                                    'name' => 'calendar',
                                    'type' => 'calendar',
                                    'label' => null,
                                    'priority' => 5,
                                    'schedule_time' => Helper::get_settings('calendar_schedule_time'),
                                    'start_of_week' => (int) get_option('start_of_week', 0),
                                    'rest_route' => '/wpscp/v1/calendar',
                                    'timeZone' => wp_timezone_string(),
                                    'post_types' => array_values(self::normalize_options(\WPSP\Helper::get_allow_post_types())),
                                ]
                            ],
                        ]
                    ]
                ],
                'layout_email_notify' => [
                    'id' => 'layout_email_notify',
                    'name' => 'layout_email_notify',
                    'label' => __('Email Notify', 'wp-scheduled-posts'),
                    'priority' => 15,
                    'fields' => [
                        // Two groups of rules, as in the new design; each rule is a toggle, and the rules that email other
                        // people open a "Send to" box. Values are stored by field name, so nothing saved moves.
                        'email_workflow' => [
                            'name' => 'email_workflow',
                            'type' => 'section',
                            'label' => __('Editorial Workflow', 'wp-scheduled-posts'),
                            'sub_title' => __('Alerts triggered while a post moves through review.', 'wp-scheduled-posts'),
                            'classes' => 'wpsp-group wpsp-rules',
                            'priority' => 1,
                            'fields' => [
                                'email_notify_under_review_section' => [
                                    'name' => 'email_notify_under_review_section',
                                    'type' => 'section',
                                    'label' => false,
                                    'priority' => 5,
                                    'classes' => 'wpsp-rule',
                                    'fields' => [
                                        'notify_author_post_is_review' => [
                                            'name' => 'notify_author_post_is_review',
                                            'type' => 'toggle',
                                            'label' => __('Post submitted for Review', 'wp-scheduled-posts'),
                                            'help' => __('Emails the people below when a post is submitted for review.', 'wp-scheduled-posts'),
                                            'priority' => 5,
                                            'default' => false,
                                        ],
                                        'email_notify_review_recipients' => [
                                            'name' => 'email_notify_review_recipients',
                                            'type' => 'section',
                                            'label' => __('Send to', 'wp-scheduled-posts'),
                                            'classes' => 'wpsp-recipients',
                                            'priority' => 9,
                                            'fields' => [
                                                'notify_author_post_review_by_role' => [
                                                    'id' => 'notify_author_post_review_by_role',
                                                    'name' => 'notify_author_post_review_by_role',
                                                    'label' => __('Roles', 'wp-scheduled-posts'),
                                                    'help' => __('Everyone with these roles.', 'wp-scheduled-posts'),
                                                    'type' => 'checkbox-select',
                                                    'multiple' => true,
                                                    'priority' => 10,
                                                    'icon_classes' => 'wpsp-icon wpsp-close',
                                                    'option' => self::normalize_options(\WPSP\Helper::get_all_roles()),
                                                    'default' => [],
                                                    'rules' => Rules::logicalRule([
                                                        Rules::is('notify_author_post_is_review', true),
                                                    ]),
                                                ],
                                                'notify_author_post_review_by_username' => [
                                                    'id' => 'notify_author_post_review_by_username',
                                                    'name' => 'notify_author_post_review_by_username',
                                                    'label' => __('Specific users', 'wp-scheduled-posts'),
                                                    'help' => __('Users picked by username.', 'wp-scheduled-posts'),
                                                    'type' => 'checkbox-select',
                                                    'multiple' => true,
                                                    'priority' => 11,
                                                    'icon_classes' => 'wpsp-icon wpsp-close',
                                                    'option' => self::normalize_options(\wp_list_pluck(\get_users(array('fields' => array('user_login', 'user_email'))), 'user_login', 'user_login')),
                                                    'default' => [],
                                                    'rules' => Rules::logicalRule([
                                                        Rules::is('notify_author_post_is_review', true),
                                                    ]),
                                                ],
                                                'notify_author_post_review_by_email' => [
                                                    'id' => 'notify_author_post_review_by_email',
                                                    'name' => 'notify_author_post_review_by_email',
                                                    'label' => __('Emails', 'wp-scheduled-posts'),
                                                    'help' => __('Users picked by email address.', 'wp-scheduled-posts'),
                                                    'type' => 'checkbox-select',
                                                    'multiple' => true,
                                                    'priority' => 12,
                                                    'icon_classes' => 'wpsp-icon wpsp-close',
                                                    'option' => self::normalize_options(\wp_list_pluck(\get_users(array('fields' => array('user_login', 'user_email'))), 'user_email', 'user_email')),
                                                    'default' => [],
                                                    'rules' => Rules::logicalRule([
                                                        Rules::is('notify_author_post_is_review', true),
                                                    ]),
                                                ],
                                            ],
                                        ],
                                    ],
                                ],
                                'notify_author_post_is_rejected' => [
                                    'name' => 'notify_author_post_is_rejected',
                                    'type' => 'toggle',
                                    'label' => __('Post Rejected after Review', 'wp-scheduled-posts'),
                                    'help' => __('Emails the author when a post under review is moved to the trash.', 'wp-scheduled-posts'),
                                    'priority' => 15,
                                    'default' => false,
                                ],
                            ],
                        ],
                        'email_publishing' => [
                            'name' => 'email_publishing',
                            'type' => 'section',
                            'label' => __('Scheduling & Publishing', 'wp-scheduled-posts'),
                            'sub_title' => __('Alerts triggered when content is queued or goes live.', 'wp-scheduled-posts'),
                            'classes' => 'wpsp-group wpsp-rules',
                            'priority' => 2,
                            'fields' => [
                                'notify_author_post_is_scheduled_section' => [
                                    'name' => 'notify_author_post_is_scheduled_section',
                                    'type' => 'section',
                                    'label' => false,
                                    'priority' => 20,
                                    'classes' => 'wpsp-rule',
                                    'fields' => [
                                        'notify_author_post_is_scheduled' => [
                                            'id' => 'notify_author_post_is_scheduled',
                                            'name' => 'notify_author_post_is_scheduled',
                                            'type' => 'toggle',
                                            'label' => __('Post Scheduled', 'wp-scheduled-posts'),
                                            'help' => __('Emails the people below and the author when a post is scheduled.', 'wp-scheduled-posts'),
                                            'priority' => 20,
                                            'default' => false,
                                        ],
                                        'email_notify_schedule_recipients' => [
                                            'name' => 'email_notify_schedule_recipients',
                                            'type' => 'section',
                                            'label' => __('Send to', 'wp-scheduled-posts'),
                                            'classes' => 'wpsp-recipients',
                                            'priority' => 24,
                                            'fields' => [
                                                'notify_author_post_scheduled_by_role' => [
                                                    'id' => 'notify_author_post_scheduled_by_role',
                                                    'name' => 'notify_author_post_scheduled_by_role',
                                                    'label' => __('Roles', 'wp-scheduled-posts'),
                                                    'help' => __('Everyone with these roles.', 'wp-scheduled-posts'),
                                                    'type' => 'checkbox-select',
                                                    'multiple' => true,
                                                    'priority' => 25,
                                                    'icon_classes' => 'wpsp-icon wpsp-close',
                                                    'option' => self::normalize_options(\WPSP\Helper::get_all_roles()),
                                                    'default' => [],
                                                    'rules' => Rules::logicalRule([
                                                        Rules::is('notify_author_post_is_scheduled', true),
                                                    ]),
                                                ],
                                                'notify_author_post_scheduled_by_username' => [
                                                    'id' => 'notify_author_post_scheduled_by_username',
                                                    'name' => 'notify_author_post_scheduled_by_username',
                                                    'label' => __('Specific users', 'wp-scheduled-posts'),
                                                    'help' => __('Users picked by username.', 'wp-scheduled-posts'),
                                                    'type' => 'checkbox-select',
                                                    'multiple' => true,
                                                    'priority' => 26,
                                                    'icon_classes' => 'wpsp-icon wpsp-close',
                                                    'option' => self::normalize_options(\wp_list_pluck(\get_users(array('fields' => array('user_login', 'user_email'))), 'user_login', 'user_login')),
                                                    'default' => [],
                                                    'rules' => Rules::logicalRule([
                                                        Rules::is('notify_author_post_is_scheduled', true),
                                                    ]),
                                                ],
                                                'notify_author_post_scheduled_by_email' => [
                                                    'id' => 'notify_author_post_scheduled_by_email',
                                                    'name' => 'notify_author_post_scheduled_by_email',
                                                    'label' => __('Emails', 'wp-scheduled-posts'),
                                                    'help' => __('Users picked by email address.', 'wp-scheduled-posts'),
                                                    'type' => 'checkbox-select',
                                                    'multiple' => true,
                                                    'priority' => 27,
                                                    'icon_classes' => 'wpsp-icon wpsp-close',
                                                    'option' => self::normalize_options(\wp_list_pluck(\get_users(array('fields' => array('user_login', 'user_email'))), 'user_email', 'user_email')),
                                                    'default' => [],
                                                    'rules' => Rules::logicalRule([
                                                        Rules::is('notify_author_post_is_scheduled', true),
                                                    ]),
                                                ],
                                            ],
                                        ],
                                    ],
                                ],
                                'notify_author_post_scheduled_to_publish' => [
                                    'name' => 'notify_author_post_scheduled_to_publish',
                                    'type' => 'toggle',
                                    'label' => __('Scheduled Post went Live', 'wp-scheduled-posts'),
                                    'help' => __('Emails the author when a scheduled post goes live.', 'wp-scheduled-posts'),
                                    'priority' => 40,
                                    'default' => false,
                                ],
                                'notify_author_post_is_publish' => [
                                    'name' => 'notify_author_post_is_publish',
                                    'type' => 'toggle',
                                    'label' => __('Post Published', 'wp-scheduled-posts'),
                                    'help' => __('Emails the author whenever a post is published.', 'wp-scheduled-posts'),
                                    'priority' => 45,
                                    'default' => false,
                                ],
                            ],
                        ],
                    ]
                ],
                'layout_social_profile' => [
                    'id' => 'layout_social_profile',
                    'name' => 'layout_social_profile',
                    'label' => __('Social Profile', 'wp-scheduled-posts'),
                    'priority' => 20,
                    'fields' => [
                        'social_profile_wrapper' => [
                            'id' => 'social_profile_wrapper',
                            'name' => 'social_profile_wrapper',
                            'type' => 'section',
                            'label' => __('Social Profile', 'wp-scheduled-posts'),
                            'classes' => 'wpsp-social-grid',
                            'priority' => 5,
                            'fields' => [
                                'facebook_profile_list' => [
                                    'id' => 'facebook_profile_list',
                                    'name' => 'facebook_profile_list',
                                    'type' => 'facebook',
                                    'label' => __('Facebook', 'wp-scheduled-posts'),
                                    'default' => [],
                                    'logo' => WPSP_ASSETS_URI . 'images/facebook.svg',
                                    // translators: %s is the URL of the documentation page for configuring Facebook Social Profile.
                                    'desc' => sprintf(__('You can enable/disable Facebook social share. To configure Facebook Social Profile, check out this <a target="_blank" href="%s">Doc</a>', 'wp-scheduled-posts'), 'https://wpdeveloper.com/docs/share-scheduled-posts-facebook/'),
                                    'modal' => [
                                        'logo' => WPSP_ASSETS_URI . 'images/facebook.svg',
                                        'redirect_url_desc' => __('Copy this and paste it in your facebook app Callback url field.', 'wp-scheduled-posts'),
                                        'desc' => sprintf(
                                            /* translators:
                                             * 1: URL of the documentation page for Facebook configuration.
                                             * 2: URL of the Facebook Developers page to retrieve API keys.
                                             */
                                            __('For details on Facebook configuration, check out this <a target="_blank" href="%1$s">Doc</a>.<br> <a target="_blank" href="%2$s">Click here</a> to Retrieve Your API Keys from your Facebook account.', 'wp-scheduled-posts'),
                                            'https://wpdeveloper.com/docs/share-scheduled-posts-facebook/',
                                            'https://developers.facebook.com/'
                                        ),
                                    ],
                                    'priority' => 5,
                                ],
                                'twitter_profile_list' => [
                                    'id' => 'twitter_profile_list',
                                    'name' => 'twitter_profile_list',
                                    'type' => 'twitter',
                                    'label' => __('Twitter', 'wp-scheduled-posts'),
                                    'default' => [],
                                    'logo' => WPSP_ASSETS_URI . 'images/twitter.svg',
                                    'desc' => sprintf(
                                        /* translators: %s is the URL of the documentation page for configuring Twitter Social Profile. */
                                        __('You can enable/disable Twitter social share. To configure Twitter Social Profile, check out this <a target="__blank" href="%s">Doc</a>', 'wp-scheduled-posts'),
                                        'https://wpdeveloper.com/docs/automatically-tweet-wordpress-posts/'
                                    ),
                                    'modal' => [
                                        'logo' => WPSP_ASSETS_URI . 'images/twitter.svg',
                                        'redirect_url_desc' => __('Copy this and paste it in your twitter app Callback url field.', 'wp-scheduled-posts'),
                                        'desc' => sprintf(
                                            /* translators:
                                             * 1: URL of the documentation page for Twitter configuration.
                                             * 2: URL of the Twitter Developers page to retrieve API keys.
                                             */
                                            __('For details on Twitter configuration, check out this <a href="%1$s" target="_blank">Doc</a>.<br> <a href="%2$s" target="_blank">Click here</a> to Retrieve Your API Keys from your Twitter account.', 'wp-scheduled-posts'),
                                            'https://wpdeveloper.com/docs/automatically-tweet-wordpress-posts/',
                                            'https://developers.twitter.com/'
                                        ),
                                    ],
                                    'priority' => 10,
                                ],
                                'linkedin_profile_list' => [
                                    'id' => 'linkedin_profile_list',
                                    'name' => 'linkedin_profile_list',
                                    'type' => 'linkedin',
                                    'label' => __('LinkedIn', 'wp-scheduled-posts'),
                                    'default' => [],
                                    'logo' => WPSP_ASSETS_URI . 'images/linkedin.svg',
                                    /* translators: %s: Link to documentation for LinkedIn social share */
                                    'desc' => sprintf(__('You can enable/disable LinkedIn social share. To configure LinkedIn Social Profile, check out this <a target="__blank" href="%s">Doc</a>', 'wp-scheduled-posts'), 'https://wpdeveloper.com/docs/share-wordpress-posts-on-linkedin/'),
                                    'modal' => [
                                        'logo' => WPSP_ASSETS_URI . 'images/linkedin.svg',
                                        'redirect_url_desc' => __('Copy this and paste it in your linkedin app Callback url field.', 'wp-scheduled-posts'),
                                        /* translators: 1: Link to documentation for LinkedIn configuration, 2: Link to LinkedIn developer portal */
                                        'desc' => sprintf(__('For details on LinkedIn configuration, check out this <a href="%1$s" target="_blank">Doc</a>.<br> <a href="%2$s" target="_blank">Click here</a> to Retrieve Your API Keys from your LinkedIn account.', 'wp-scheduled-posts'), 'https://wpdeveloper.com/docs/share-wordpress-posts-on-linkedin/', 'https://developer.linkedin.com/'),
                                    ],
                                    'priority' => 15,
                                ],
                                'pinterest_profile_list' => [
                                    'id' => 'pinterest_profile_list',
                                    'name' => 'pinterest_profile_list',
                                    'type' => 'pinterest',
                                    'label' => __('Pinterest', 'wp-scheduled-posts'),
                                    'default' => [],
                                    'logo' => WPSP_ASSETS_URI . 'images/pinterest.svg',
                                    /* translators: %s: Link to documentation for Pinterest social share */
                                    'desc' => sprintf(__('You can enable/disable Pinterest social share. To configure Pinterest Social Profile, check out this <a target="__blank" href="%s">Doc</a>', 'wp-scheduled-posts'), 'https://wpdeveloper.com/docs/wordpress-posts-on-pinterest/'),
                                    'modal' => [
                                        'logo' => WPSP_ASSETS_URI . 'images/pinterest.svg',
                                        'redirect_url_desc' => __('Add this URL in the Redirect URLs field of your Pinterest app.', 'wp-scheduled-posts'),
                                        /* translators: 1: Link to documentation for Pinterest configuration, 2: Link to Pinterest developer portal */
                                        'desc' => sprintf(__('For details on Pinterest configuration, check out this <a href="%1$s" target="_blank">Doc</a>.<br> <a href="%2$s" target="_blank">Click here</a> to Retrieve Your API Keys from your Pinterest account.', 'wp-scheduled-posts'), 'https://wpdeveloper.com/docs/wordpress-posts-on-pinterest/', 'https://developers.pinterest.com/'),
                                    ],
                                    'priority' => 20,
                                ],
                                'instagram_profile_list' => [
                                    'id' => 'instagram_profile_list',
                                    'name' => 'instagram_profile_list',
                                    'type' => 'instagram',
                                    'label' => __('Instagram', 'wp-scheduled-posts'),
                                    'default' => [],
                                    'logo' => WPSP_ASSETS_URI . 'images/instagram.png',
                                    /* translators: %s: Link to documentation for Instagram social share */
                                    'desc' => sprintf(__('You can enable/disable Instagram social share. To configure Instagram Social Profile, check out this <a target="__blank" href="%s">Doc</a>', 'wp-scheduled-posts'), 'https://wpdeveloper.com/docs/share-scheduled-wordpress-posts-on-instagram/'),
                                    'modal' => [
                                        'logo' => WPSP_ASSETS_URI . 'images/instagram.png',
                                        'redirect_url_desc' => __('Add this URL as the redirect URL of your Meta app\'s Unified Login configuration, and to Facebook Login for Business › Valid OAuth Redirect URIs.', 'wp-scheduled-posts'),
                                        /* translators: 1: Link to documentation for Instagram configuration, 2: Link to Facebook developer portal */
                                        'desc' => sprintf(__('For details on Instagram configuration, check out this <a href="%1$s" target="_blank">Doc</a>.<br> <a href="%2$s" target="_blank">Click here</a> to Retrieve Your API Keys from your Instagram account.', 'wp-scheduled-posts'), 'https://wpdeveloper.com/docs/share-scheduled-wordpress-posts-on-instagram/', 'https://developers.facebook.com/'),
                                    ],
                                    'priority' => 25,
                                ],
                                'medium_profile_list' => [
                                    'id' => 'medium_profile_list',
                                    'name' => 'medium_profile_list',
                                    'type' => 'medium',
                                    'label' => __('Medium', 'wp-scheduled-posts'),
                                    'default' => [],
                                    'logo' => WPSP_ASSETS_URI . 'images/medium.svg',
                                    /* translators: %s: Link to documentation for Medium social share */
                                    'desc' => sprintf(__('You can enable/disable Medium social share. To configure Medium Social Profile, check out this <a target="__blank" href="%s">Doc</a>', 'wp-scheduled-posts'), 'https://wpdeveloper.com/docs/automatically-share-wordpress-posts-on-medium/'),
                                    'modal' => [
                                        'logo' => WPSP_ASSETS_URI . 'images/medium.svg',
                                        'redirect_url_desc' => __('Add this URL in the Redirect URLs field of your Medium app.', 'wp-scheduled-posts'),
                                        /* translators: 1: Link to documentation for Medium configuration, 2: Link to Medium settings */
                                        'desc' => sprintf(__('Medium no longer issues new integration tokens, so only an account that already has one can connect. For details on Medium configuration, check out this <a href="%1$s" target="_blank">Doc</a>.<br> <a href="%2$s" target="_blank">Click here</a> to find your existing integration token in your Medium settings.', 'wp-scheduled-posts'), 'https://wpdeveloper.com/docs/automatically-share-wordpress-posts-on-medium/', 'https://medium.com/me/settings/security/'),
                                    ],
                                    'priority' => 30,
                                ],
                                'threads_profile_list' => [
                                    'id' => 'threads_profile_list',
                                    'name' => 'threads_profile_list',
                                    'type' => 'threads',
                                    'label' => __('Threads', 'wp-scheduled-posts'),
                                    'default' => [],
                                    'logo' => WPSP_ASSETS_URI . 'images/threads.svg',
                                    /* translators: %s: Link to documentation for Threads social share */
                                    'desc' => sprintf(__('You can enable/disable Threads social share. To configure Threads Social Profile, check out this <a target="__blank" href="%s">Doc</a>', 'wp-scheduled-posts'), 'https://wpdeveloper.com/docs/automatically-share-wordpress-posts-on-threads/'),
                                    'modal' => [
                                        'logo' => WPSP_ASSETS_URI . 'images/threads.svg',
                                        'redirect_url_desc' => __('Add this URL in the Redirect URLs field of your Medium app.', 'wp-scheduled-posts'),
                                        /* translators: 1: Link to documentation for Threads configuration, 2: Link to Facebook developer portal */
                                        'desc' => sprintf(__('For details on Threads configuration, check out this <a href="%1$s" target="_blank">Doc</a>.<br> <a href="%2$s" target="_blank">Click here</a> to Retrieve Your API Keys from your Threads account.', 'wp-scheduled-posts'), 'https://wpdeveloper.com/docs/automatically-share-wordpress-posts-on-threads/', 'https://developers.facebook.com/'),
                                    ],
                                    'priority' => 35,
                                ],
                                'google_business_profile_list' => [
                                    'id' => 'google_business_profile_list',
                                    'name' => 'google_business_profile_list',
                                    // Replaced wholesale by SchedulePress Pro through
                                    // `wpsp_social_profile_fields`. Until then this is the
                                    // locked card: a name, a logo and a way to buy it.
                                    'type' => 'pro-social-platform',
                                    'platform' => 'google_business',
                                    'is_pro' => true,
                                    'label' => __('Google Business Profile', 'wp-scheduled-posts'),
                                    'default' => [],
                                    'logo' => WPSP_ASSETS_URI . 'images/google-my-business-logo.svg',
                                    'badge' => WPSP_ASSETS_URI . 'images/google-business-pro.svg',
                                    /* translators: %s: Link to documentation for Google Business Profile social share */
                                    'desc' => sprintf(__('Share your posts to Google Business Profile automatically with SchedulePress Pro. <a target="__blank" href="%s">Learn more</a>', 'wp-scheduled-posts'), 'https://wpdeveloper.com/docs/share-wordpress-posts-on-google-business-profile/'),
                                    'priority' => 40,
                                ],
                                'bluesky_profile_list'  => [
                                    'id'       => 'bluesky_profile_list',
                                    'name'     => 'bluesky_profile_list',
                                    'type'     => 'bluesky',
                                    'label'    => __('Bluesky', 'wp-scheduled-posts'),
                                    'default'  => [],
                                    'logo'     => WPSP_ASSETS_URI . 'images/bluesky.svg',
                                    /* translators: %s: Link to documentation for Bluesky social share */
                                    'desc'     => sprintf( __('You can enable/disable Bluesky social share. To configure your Bluesky Social Profile, check out this <a target="__blank" href="%s">Doc</a>','wp-scheduled-posts'), 'https://wpdeveloper.com/docs/automatically-share-wordpress-posts-on-bluesky/' ),
                                    'modal'    => [
                                        'logo'               => WPSP_ASSETS_URI . 'images/bluesky.svg',
                                        'redirect_url_desc'  => __('Connect using your Bluesky handle and an App Password.','wp-scheduled-posts'),
                                        /* translators: 1: Link to documentation for Bluesky configuration, 2: Link to Bluesky App Passwords settings */
                                        'desc'               => sprintf( __('Enter your Bluesky handle (e.g. <strong>name.bsky.social</strong>) and an <strong>App Password</strong>. For details, check out this <a href="%1$s" target="_blank">Doc</a>.<br> <a href="%2$s" target="_blank">Click here</a> to create an App Password from your Bluesky account settings.','wp-scheduled-posts'), 'https://wpdeveloper.com/docs/automatically-share-wordpress-posts-on-bluesky/','https://bsky.app/settings/app-passwords' ),
                                    ],
                                    'priority' => 45,
                                ],
                                'mastodon_profile_list'  => [
                                    'id'       => 'mastodon_profile_list',
                                    'name'     => 'mastodon_profile_list',
                                    'type'     => 'mastodon',
                                    'label'    => __('Mastodon', 'wp-scheduled-posts'),
                                    'default'  => [],
                                    'logo'     => WPSP_ASSETS_URI . 'images/mastodon.svg',
                                    /* translators: %s: Link to documentation for Mastodon social share */
                                    'desc'     => sprintf( __('You can enable/disable Mastodon social share. To configure your Mastodon Social Profile, check out this <a target="__blank" href="%s">Doc</a>','wp-scheduled-posts'), 'https://wpdeveloper.com/docs/automatically-share-wordpress-posts-on-mastodon/' ),
                                    'modal'    => [
                                        'logo'               => WPSP_ASSETS_URI . 'images/mastodon.svg',
                                        'redirect_url_desc'  => __('Copy this and paste it in your mastodon app Callback url field.','wp-scheduled-posts'),
                                        /* translators: 1: Link to documentation for Mastodon configuration, 2: Link to the Mastodon docs on creating an access token */
                                        'desc'               => sprintf( __('Enter your Mastodon instance URL (e.g. <strong>https://mastodon.social</strong>) and an <strong>access token</strong>. For details, check out this <a href="%1$s" target="_blank">Doc</a>.<br> <a href="%2$s" target="_blank">Click here</a> to create a token from <strong>Preferences &rarr; Development</strong>.','wp-scheduled-posts'), 'https://wpdeveloper.com/docs/automatically-share-wordpress-posts-on-mastodon/','https://docs.joinmastodon.org/client/token/' ),
                                    ],
                                    'priority' => 50,
                                ],
                            ]
                        ]

                    ]
                ],

                'layout_social_template' => [
                    'id' => 'layout_social_template',
                    'name' => 'layout_social_template',
                    'label' => __('Social Templates', 'wp-scheduled-posts'),
                    'priority' => 25,
                    'fields' => [
                        'section_social_template' => [
                            'id' => 'section_social_template',
                            'name' => 'section_social_template',
                            'type' => 'section',
                            // The page header already says "Social Templates"; changes save on their own.
                            'label' => false,
                            'classes' => 'wpsp-templates',
                            'priority' => 5,
                            'fields' => [
                                'tab_social_template' => [
                                    'id' => 'tab_social_template',
                                    'name' => 'tab_social_template',
                                    'type' => 'tab',
                                    'priority' => 25,
                                    'completionTrack' => true,
                                    'sidebar' => true,
                                    'title' => false,
                                    'default' => 'layouts_facebook',
                                    'submit' => [
                                        'show' => false
                                    ],
                                    'step' => [
                                        'show' => false
                                    ],
                                    'fields' => [
                                        'layouts_facebook' => [
                                            'id' => 'layouts_facebook',
                                            'name' => 'layouts_facebook',
                                            'label' => __('Facebook', 'wp-scheduled-posts'),
                                            'priority' => 10,
                                            'fields' => [
                                                'facebook_wrapper' => [
                                                    'id' => 'facebook_wrapper',
                                                    'type' => 'section',
                                                    'name' => 'facebook_wrapper',
                                                    'label' => __('Facebook Status Settings', 'wp-scheduled-posts'),
                                                    'priority' => 10,
                                                    /* translators: %s: Link to documentation for Facebook configuration */
                                                    'sub_title' => sprintf(__('To configure the Facebook Status Settings, check out this <a target="_blank" href="%s">Doc.</a>', 'wp-scheduled-posts'), 'https://wpdeveloper.com/docs/share-scheduled-posts-facebook/'),
                                                    'fields' => [
                                                        'facebook' => [
                                                            'name' => "facebook",
                                                            'parent' => "social_templates",
                                                            // 'parenttype' => "group",
                                                            'type' => "group",
                                                            'priority' => 10,
                                                            'fields' => [
                                                                'is_show_meta' => [
                                                                    'id' => 'facebook_show_meta',
                                                                    'name' => 'is_show_meta',
                                                                    'type' => 'toggle',
                                                                    'label' => __('Facebook Meta Data', 'wp-scheduled-posts'),
                                                                    'info' => __('Add Open Graph metadata to your site head section and other social networks use this data when your pages are shared.', 'wp-scheduled-posts'),
                                                                    'priority' => 5,
                                                                    'default' => true,
                                                                ],
                                                                'content_type' => [
                                                                    'label' => __('Content Type:', 'wp-scheduled-posts'),
                                                                    'name' => "content_type",
                                                                    'type' => "radio-card",
                                                                    'default' => "statuswithlink",
                                                                    'priority' => 6,
                                                                    'options' => [
                                                                        [
                                                                            'label' => __('Link', 'wp-scheduled-posts'),
                                                                            'value' => 'link',
                                                                        ],
                                                                        [
                                                                            'label' => __('Status', 'wp-scheduled-posts'),
                                                                            'value' => 'status',
                                                                        ],
                                                                        [
                                                                            'label' => __('Status + Link', 'wp-scheduled-posts'),
                                                                            'value' => 'statuswithlink',
                                                                        ],
                                                                    ],
                                                                ],
                                                                'is_category_as_tags' => [
                                                                    'id' => 'facebook_cat_tags',
                                                                    'name' => 'is_category_as_tags',
                                                                    'type' => 'toggle',
                                                                    'info' => __('The categories you select will be used as tags.', 'wp-scheduled-posts'),
                                                                    'label' => __('Add Category as tags', 'wp-scheduled-posts'),
                                                                    'priority' => 10,
                                                                    'default' => false,
                                                                ],
                                                                'content_source' => [
                                                                    'label' => __('Content Source:', 'wp-scheduled-posts'),
                                                                    'name' => "content_source",
                                                                    'type' => "radio-card",
                                                                    'default' => "excerpt",
                                                                    'priority' => 11,
                                                                    'options' => [
                                                                        [
                                                                            'label' => __('Excerpt', 'wp-scheduled-posts'),
                                                                            'value' => 'excerpt',
                                                                        ],
                                                                        [
                                                                            'label' => __('Content', 'wp-scheduled-posts'),
                                                                            'value' => 'content',
                                                                        ],
                                                                    ],
                                                                ],
                                                                'template_structure' => [
                                                                    'id' => 'facebook_structure',
                                                                    'name' => 'template_structure',
                                                                    'type' => 'text',
                                                                    'label' => __('Status Template Settings', 'wp-scheduled-posts'),
                                                                    'info' => 'Define how to share the content on Facebook by setting the template. <strong>Default Structure: {title}{content}{url}{tags}</strong>',
                                                                    'default' => '{title}{content}{url}{tags}',
                                                                    'priority' => 15,
                                                                ],
                                                                'status_limit' => [
                                                                    'id' => 'facebook_status_limit',
                                                                    'name' => 'status_limit',
                                                                    'type' => 'number',
                                                                    'label' => __('Status Limit', 'wp-scheduled-posts'),
                                                                    'priority' => 20,
                                                                    'default' => 63206,
                                                                    'max' => 63206,
                                                                    'help' => __('Max: 63206', 'wp-scheduled-posts'),
                                                                ],
                                                                'post_share_limit' => [
                                                                    'id' => 'facebook_post_share_limit',
                                                                    'name' => 'post_share_limit',
                                                                    'type' => 'number',
                                                                    'label' => __('How often to share a post?', 'wp-scheduled-posts'),
                                                                    'priority' => 21,
                                                                    'default' => 0,
                                                                    'help' => __('Keep zero for no limit', 'wp-scheduled-posts'),
                                                                ],
                                                                'remove_css_from_content' => [
                                                                    'id' => 'facebook_remove_css_from_content',
                                                                    'name' => 'remove_css_from_content',
                                                                    'type' => 'toggle',
                                                                    'label' => __('Remove CSS from content', 'wp-scheduled-posts'),
                                                                    'priority' => 30,
                                                                    'default' => true,
                                                                ],
                                                            ]
                                                        ]

                                                    ]
                                                ]
                                            ]
                                        ],
                                        'layouts_twitter' => [
                                            'id' => 'layouts_twitter',
                                            'name' => 'layouts_twitter',
                                            'label' => __('Twitter', 'wp-scheduled-posts'),
                                            'priority' => 20,
                                            'fields' => [
                                                'twitter_wrapper' => [
                                                    'id' => 'twitter_wrapper',
                                                    'type' => 'section',
                                                    'name' => 'twitter_wrapper',
                                                    'priority' => 10,
                                                    /* translators: %s: Link to documentation for Twitter configuration */
                                                    'sub_title' => sprintf(__('To configure the Twitter Tweet Settings, check out this <a target="_blank" href="%s">Doc.</a>', 'wp-scheduled-posts'), 'https://wpdeveloper.com/docs/automatically-tweet-wordpress-posts/'),
                                                    'label' => __('Twitter Tweet Settings', 'wp-scheduled-posts'),
                                                    'fields' => [
                                                        'twitter' => [
                                                            'name' => "twitter",
                                                            'parent' => "social_templates",
                                                            'type' => "group",
                                                            'priority' => 10,
                                                            'fields' => [
                                                                'template_structure' => [
                                                                    'id' => 'twitter_template',
                                                                    'name' => 'template_structure',
                                                                    'type' => 'text',
                                                                    'label' => __('Tweet Template Settings', 'wp-scheduled-posts'),
                                                                    'info' => __('Define how to share the content on Twitter by setting the template. <strong>Default Structure: {title}{content}{url}{tags}</strong>', 'wp-scheduled-posts'),
                                                                    'default' => '{title}{content}{url}{tags}',
                                                                    'priority' => 5,
                                                                ],
                                                                'is_category_as_tags' => [
                                                                    'id' => 'twitter_cat_tags',
                                                                    'name' => 'is_category_as_tags',
                                                                    'type' => 'toggle',
                                                                    'info' => __('The categories you select will be used as tags.', 'wp-scheduled-posts'),
                                                                    'label' => __('Add Category as tags', 'wp-scheduled-posts'),
                                                                    'priority' => 10,
                                                                    'default' => false,
                                                                ],
                                                                'is_show_post_thumbnail' => [
                                                                    'id' => 'twitter_post_thumbnail',
                                                                    'name' => 'is_show_post_thumbnail',
                                                                    'type' => 'toggle',
                                                                    'label' => __('Show Post Thumbnail', 'wp-scheduled-posts'),
                                                                    'default' => false,
                                                                    'priority' => 11,
                                                                ],
                                                                'content_source' => [
                                                                    'label' => __('Content Source:', 'wp-scheduled-posts'),
                                                                    'name' => "content_source",
                                                                    'type' => "radio-card",
                                                                    'default' => "excerpt",
                                                                    'priority' => 15,
                                                                    'options' => [
                                                                        [
                                                                            'label' => __('Excerpt', 'wp-scheduled-posts'),
                                                                            'value' => 'excerpt',
                                                                        ],
                                                                        [
                                                                            'label' => __('Content', 'wp-scheduled-posts'),
                                                                            'value' => 'content',
                                                                        ],
                                                                    ],
                                                                ],
                                                                'status_limit' => [
                                                                    'id' => 'twitter_status_limit',
                                                                    'name' => 'tweet_limit',
                                                                    'type' => 'number',
                                                                    'label' => __('Tweet Limit', 'wp-scheduled-posts'),
                                                                    'priority' => 20,
                                                                    'default' => 280,
                                                                    'max' => 280,
                                                                    'help' => __('Max: 280', 'wp-scheduled-posts'),
                                                                ],
                                                                'post_share_limit' => [
                                                                    'id' => 'twitter_post_share_limit',
                                                                    'name' => 'post_share_limit',
                                                                    'type' => 'number',
                                                                    'label' => __('How often to share a post?', 'wp-scheduled-posts'),
                                                                    'priority' => 21,
                                                                    'default' => 0,
                                                                    'help' => __('Keep zero for no limit', 'wp-scheduled-posts'),
                                                                ],
                                                                // 'remove_css_from_content'  => [
                                                                //     'id'            => 'twitter_remove_css_from_content',
                                                                //     'name'          => 'remove_css_from_content',
                                                                //     'type'          => 'toggle',
                                                                //     'label'         => __('Remove CSS from content', 'wp-scheduled-posts'),
                                                                //     'priority'      => 30,
                                                                //     'default'       => true,
                                                                // ],
                                                            ]
                                                        ]

                                                    ]
                                                ]
                                            ]
                                        ],
                                        'layouts_linkedin' => [
                                            'id' => 'layouts_linkedin',
                                            'name' => 'layouts_linkedin',
                                            'label' => __('LinkedIn', 'wp-scheduled-posts'),
                                            'priority' => 30,
                                            'fields' => [
                                                'linkedin_wrapper' => [
                                                    'id' => 'linkedin_wrapper',
                                                    'type' => 'section',
                                                    'name' => 'linkedin_wrapper',
                                                    'label' => __('LinkedIn Status Settings', 'wp-scheduled-posts'),
                                                    /* translators: %s: Link to documentation for LinkedIn configuration */
                                                    'sub_title' => sprintf(__('To configure the LinkedIn Status Settings, check out this <a target="_blank" href="%s">Doc.</a>', 'wp-scheduled-posts'), 'https://wpdeveloper.com/docs/share-wordpress-posts-on-linkedin/'),
                                                    'priority' => 10,
                                                    'fields' => [
                                                        'linkedin' => [
                                                            'name' => "linkedin",
                                                            'parent' => "social_templates",
                                                            'type' => "group",
                                                            'priority' => 10,
                                                            'fields' => [
                                                                'content_type' => [
                                                                    'label' => __('Content Type:', 'wp-scheduled-posts'),
                                                                    'name' => "content_type",
                                                                    'type' => "radio-card",
                                                                    'default' => "link",
                                                                    'priority' => 6,
                                                                    'options' => [
                                                                        [
                                                                            'label' => __('Link', 'wp-scheduled-posts'),
                                                                            'value' => 'link',
                                                                        ],
                                                                        [
                                                                            'label' => __('Status', 'wp-scheduled-posts'),
                                                                            'value' => 'status',
                                                                        ],
                                                                        [
                                                                            'label' => __('Media', 'wp-scheduled-posts'),
                                                                            'value' => 'media',
                                                                        ],
                                                                    ],
                                                                ],
                                                                'is_category_as_tags' => [
                                                                    'id' => 'linkedin_cat_tags',
                                                                    'name' => 'is_category_as_tags',
                                                                    'type' => 'toggle',
                                                                    'info' => __('The categories you select will be used as tags.', 'wp-scheduled-posts'),
                                                                    'label' => __('Add Category as tags', 'wp-scheduled-posts'),
                                                                    'priority' => 10,
                                                                    'default' => false,
                                                                ],
                                                                'linkedin_content_source' => [
                                                                    'label' => __('Content Source:', 'wp-scheduled-posts'),
                                                                    'name' => "content_source",
                                                                    'type' => "radio-card",
                                                                    'default' => "excerpt",
                                                                    'priority' => 12,
                                                                    'options' => [
                                                                        [
                                                                            'label' => __('Excerpt', 'wp-scheduled-posts'),
                                                                            'value' => 'excerpt',
                                                                        ],
                                                                        [
                                                                            'label' => __('Content', 'wp-scheduled-posts'),
                                                                            'value' => 'content',
                                                                        ],
                                                                    ],
                                                                ],
                                                                'template_structure' => [
                                                                    'id' => 'linkedin_template',
                                                                    'name' => 'template_structure',
                                                                    'type' => 'text',
                                                                    'label' => __('Status Template Settings', 'wp-scheduled-posts'),
                                                                    'default' => '{title}{content}{url}{tags}',
                                                                    'info' => __('Define how to share the content on LinkedIn by setting the template. <strong>Default Structure: {title}{content}{url}{tags}</strong>', 'wp-scheduled-posts'),
                                                                    'priority' => 15,
                                                                ],
                                                                'status_limit' => [
                                                                    'id' => 'linkedin_status_limit',
                                                                    'name' => 'status_limit',
                                                                    'type' => 'number',
                                                                    'label' => __('Status Limit', 'wp-scheduled-posts'),
                                                                    'priority' => 20,
                                                                    'default' => 1300,
                                                                    'max' => 1300,
                                                                    'help' => __('Max: 1300', 'wp-scheduled-posts'),
                                                                ],
                                                                'post_share_limit' => [
                                                                    'id' => 'linkedin_post_share_limit',
                                                                    'name' => 'post_share_limit',
                                                                    'type' => 'number',
                                                                    'label' => __('How often to share a post?', 'wp-scheduled-posts'),
                                                                    'priority' => 21,
                                                                    'default' => 0,
                                                                    'help' => __('Keep zero for no limit', 'wp-scheduled-posts'),
                                                                ],
                                                                // 'remove_css_from_content'  => [
                                                                //     'id'            => 'linkedin_remove_css_from_content',
                                                                //     'name'          => 'remove_css_from_content',
                                                                //     'type'          => 'toggle',
                                                                //     'label'         => __('Remove CSS from content', 'wp-scheduled-posts'),
                                                                //     'priority'      => 30,
                                                                //     'default'       => true,
                                                                // ],
                                                            ]
                                                        ]

                                                    ]
                                                ]
                                            ]
                                        ],
                                        'layouts_pinterest' => [
                                            'id' => 'layouts_pinterest',
                                            'name' => 'layouts_pinterest',
                                            'label' => __('Pinterest', 'wp-scheduled-posts'),
                                            'priority' => 40,
                                            'fields' => [
                                                'pinterest_wrapper' => [
                                                    'id' => 'pinterest_wrapper',
                                                    'type' => 'section',
                                                    'name' => 'pinterest_wrapper',
                                                    'label' => __('Pinterest Pin Settings', 'wp-scheduled-posts'),
                                                    /* translators: %s: Link to documentation for Pinterest configuration */
                                                    'sub_title' => sprintf(__('To configure the Pinterest Pin Settings, check out this <a target="_blank" href="%s">Doc.</a>', 'wp-scheduled-posts'), 'https://wpdeveloper.com/docs/wordpress-posts-on-pinterest/'),
                                                    'priority' => 10,
                                                    'fields' => [
                                                        'pinterest' => [
                                                            'name' => "pinterest",
                                                            'parent' => "social_templates",
                                                            'type' => "group",
                                                            'priority' => 10,
                                                            'fields' => [
                                                                'is_set_image_link' => [
                                                                    'id' => 'pinterest_image_link',
                                                                    'name' => 'is_set_image_link',
                                                                    'type' => 'toggle',
                                                                    'label' => __('Add Image Link', 'wp-scheduled-posts'),
                                                                    'info' => __('Enable if you want to add the Image link on Pinterest. ', 'wp-scheduled-posts'),
                                                                    'priority' => 5,
                                                                    'default' => true,
                                                                ],
                                                                'is_category_as_tags' => [
                                                                    'id' => 'pinterest_cat_tags',
                                                                    'name' => 'is_category_as_tags',
                                                                    'type' => 'toggle',
                                                                    'label' => __('Add Category as tags', 'wp-scheduled-posts'),
                                                                    'info' => __('The categories you select will be used as tags.', 'wp-scheduled-posts'),
                                                                    'priority' => 10,
                                                                    'default' => true,
                                                                ],
                                                                'content_source' => [
                                                                    'label' => __('Content Source:', 'wp-scheduled-posts'),
                                                                    'name' => "content_source",
                                                                    'type' => "radio-card",
                                                                    'default' => "excerpt",
                                                                    'priority' => 11,
                                                                    'options' => [
                                                                        [
                                                                            'label' => __('Excerpt', 'wp-scheduled-posts'),
                                                                            'value' => 'excerpt',
                                                                        ],
                                                                        [
                                                                            'label' => __('Content', 'wp-scheduled-posts'),
                                                                            'value' => 'content',
                                                                        ],
                                                                    ],
                                                                ],
                                                                'template_structure' => [
                                                                    'id' => 'template_structure',
                                                                    'name' => 'template_structure',
                                                                    'type' => 'text',
                                                                    'label' => __('Status Template Settings', 'wp-scheduled-posts'),
                                                                    'info' => __('Define how to share the content on Pinterest by setting the template. <strong>Default Structure: {title}{content}{url}{tags}</strong>', 'wp-scheduled-posts'),
                                                                    'default' => '{title}{content}{url}{tags}',
                                                                    'priority' => 15,
                                                                ],
                                                                'note_limit' => [
                                                                    'id' => 'pinterest_note_limit',
                                                                    'name' => 'note_limit',
                                                                    'type' => 'number',
                                                                    'label' => __('Status Limit', 'wp-scheduled-posts'),
                                                                    'priority' => 20,
                                                                    'default' => '500',
                                                                    'max' => '500',
                                                                    'help' => __('Max: 500', 'wp-scheduled-posts'),
                                                                ],
                                                                'post_share_limit' => [
                                                                    'id' => 'pinterest_post_share_limit',
                                                                    'name' => 'post_share_limit',
                                                                    'type' => 'number',
                                                                    'label' => __('How often to share a post?', 'wp-scheduled-posts'),
                                                                    'priority' => 21,
                                                                    'default' => 0,
                                                                    'help' => __('Keep zero for no limit', 'wp-scheduled-posts'),
                                                                ],
                                                                // 'remove_css_from_content'  => [
                                                                //     'id'            => 'pinterest_remove_css_from_content',
                                                                //     'name'          => 'remove_css_from_content',
                                                                //     'type'          => 'toggle',
                                                                //     'label'         => __('Remove CSS from content', 'wp-scheduled-posts'),
                                                                //     'priority'      => 30,
                                                                //     'default'       => true,
                                                                // ],
                                                            ]
                                                        ]

                                                    ]
                                                ]
                                            ]
                                        ],
                                        'layouts_instagram' => [
                                            'id' => 'layouts_instagram',
                                            'name' => 'layouts_instagram',
                                            'label' => __('Instagram', 'wp-scheduled-posts'),
                                            'priority' => 40,
                                            'fields' => [
                                                'instagram_wrapper' => [
                                                    'id' => 'instagram_wrapper',
                                                    'type' => 'section',
                                                    'name' => 'instagram_wrapper',
                                                    'label' => __('Instagram Settings', 'wp-scheduled-posts'),
                                                    /* translators: %s: Link to documentation for Instagram configuration */
                                                    'sub_title' => sprintf(__('To configure the Instagram Settings, check out this <a target="_blank" href="%s">Doc.</a>', 'wp-scheduled-posts'), 'https://wpdeveloper.com/docs/share-scheduled-wordpress-posts-on-instagram/'),
                                                    'priority' => 10,
                                                    'fields' => [
                                                        'instagram' => [
                                                            'name' => "instagram",
                                                            'parent' => "social_templates",
                                                            'type' => "group",
                                                            'priority' => 10,
                                                            'fields' => [
                                                                'is_category_as_tags' => [
                                                                    'id' => 'instagram_cat_tags',
                                                                    'name' => 'is_category_as_tags',
                                                                    'type' => 'toggle',
                                                                    'label' => __('Add Category as tags', 'wp-scheduled-posts'),
                                                                    'info' => __('The categories you select will be used as tags.', 'wp-scheduled-posts'),
                                                                    'priority' => 10,
                                                                    'default' => true,
                                                                ],
                                                                'content_source' => [
                                                                    'label' => __('Content Source:', 'wp-scheduled-posts'),
                                                                    'name' => "content_source",
                                                                    'type' => "radio-card",
                                                                    'default' => "excerpt",
                                                                    'priority' => 11,
                                                                    'options' => [
                                                                        [
                                                                            'label' => __('Excerpt', 'wp-scheduled-posts'),
                                                                            'value' => 'excerpt',
                                                                        ],
                                                                        [
                                                                            'label' => __('Content', 'wp-scheduled-posts'),
                                                                            'value' => 'content',
                                                                        ],
                                                                    ],
                                                                ],
                                                                'template_structure' => [
                                                                    'id' => 'template_structure',
                                                                    'name' => 'template_structure',
                                                                    'type' => 'text',
                                                                    'label' => __('Status Template Settings', 'wp-scheduled-posts'),
                                                                    'info' => __('Define how to share the content on Instagram by setting the template. <strong>Default Structure: {title}{content}{url}{tags}</strong>', 'wp-scheduled-posts'),
                                                                    'default' => '{title}{content}{url}{tags}',
                                                                    'priority' => 15,
                                                                ],
                                                                'note_limit' => [
                                                                    'id' => 'instagram_note_limit',
                                                                    'name' => 'note_limit',
                                                                    'type' => 'number',
                                                                    'label' => __('Status Limit', 'wp-scheduled-posts'),
                                                                    'priority' => 20,
                                                                    'default' => '2100',
                                                                    'max' => '2100',
                                                                    'help' => __('Max: 2100', 'wp-scheduled-posts'),
                                                                ],
                                                                'post_share_limit' => [
                                                                    'id' => 'instagram_post_share_limit',
                                                                    'name' => 'post_share_limit',
                                                                    'type' => 'number',
                                                                    'label' => __('How often to share a post?', 'wp-scheduled-posts'),
                                                                    'priority' => 21,
                                                                    'default' => 0,
                                                                    'help' => __('Keep zero for no limit', 'wp-scheduled-posts'),
                                                                ],
                                                                'remove_css_from_content' => [
                                                                    'id' => 'instagram_remove_css_from_content',
                                                                    'name' => 'remove_css_from_content',
                                                                    'type' => 'toggle',
                                                                    'label' => __('Remove CSS from content', 'wp-scheduled-posts'),
                                                                    'priority' => 30,
                                                                    'default' => true,
                                                                ],
                                                            ]
                                                        ]

                                                    ]
                                                ]
                                            ]
                                        ],
                                        'layouts_medium' => [
                                            'id' => 'layouts_medium',
                                            'name' => 'layouts_medium',
                                            'label' => __('Medium', 'wp-scheduled-posts'),
                                            'priority' => 40,
                                            'fields' => [
                                                'medium_wrapper' => [
                                                    'id' => 'medium_wrapper',
                                                    'type' => 'section',
                                                    'name' => 'medium_wrapper',
                                                    'label' => __('Medium Settings', 'wp-scheduled-posts'),
                                                    /* translators: %s: Link to documentation for Medium configuration */
                                                    'sub_title' => sprintf(__('To configure the Medium Settings, check out this <a target="_blank" href="%s">Doc.</a>', 'wp-scheduled-posts'), 'https://wpdeveloper.com/docs/automatically-share-wordpress-posts-on-medium/'),
                                                    'priority' => 10,
                                                    'fields' => [
                                                        'medium' => [
                                                            'name' => "medium",
                                                            'parent' => "social_templates",
                                                            'type' => "group",
                                                            'priority' => 10,
                                                            'fields' => [
                                                                'is_category_as_tags' => [
                                                                    'id' => 'medium_cat_tags',
                                                                    'name' => 'is_category_as_tags',
                                                                    'type' => 'toggle',
                                                                    'label' => __('Add Category as tags', 'wp-scheduled-posts'),
                                                                    'info' => __('The categories you select will be used as tags.', 'wp-scheduled-posts'),
                                                                    'priority' => 10,
                                                                    'default' => true,
                                                                ],
                                                                'content_source' => [
                                                                    'label' => __('Content Source:', 'wp-scheduled-posts'),
                                                                    'name' => "content_source",
                                                                    'type' => "radio-card",
                                                                    'default' => "excerpt",
                                                                    'priority' => 11,
                                                                    'options' => [
                                                                        [
                                                                            'label' => __('Excerpt', 'wp-scheduled-posts'),
                                                                            'value' => 'excerpt',
                                                                        ],
                                                                        [
                                                                            'label' => __('Content', 'wp-scheduled-posts'),
                                                                            'value' => 'content',
                                                                        ],
                                                                    ],
                                                                ],
                                                                'template_structure' => [
                                                                    'id' => 'template_structure',
                                                                    'name' => 'template_structure',
                                                                    'type' => 'text',
                                                                    'label' => __('Status Template Settings', 'wp-scheduled-posts'),
                                                                    'info' => __('Define how to share the content on Instagram by setting the template. <strong>Default Structure: {title}{content}{url}{tags}</strong>', 'wp-scheduled-posts'),
                                                                    'default' => '{title}{content}{url}{tags}',
                                                                    'priority' => 15,
                                                                ],
                                                                'note_limit' => [
                                                                    'id' => 'medium_note_limit',
                                                                    'name' => 'note_limit',
                                                                    'type' => 'number',
                                                                    'label' => __('Status Limit', 'wp-scheduled-posts'),
                                                                    'priority' => 20,
                                                                    'default' => '45000',
                                                                    'max' => '45000',
                                                                    'help' => __('Max: 45000', 'wp-scheduled-posts'),
                                                                ],
                                                                'post_share_limit' => [
                                                                    'id' => 'medium_post_share_limit',
                                                                    'name' => 'post_share_limit',
                                                                    'type' => 'number',
                                                                    'label' => __('How often to share a post?', 'wp-scheduled-posts'),
                                                                    'priority' => 21,
                                                                    'default' => 0,
                                                                    'help' => __('Keep zero for no limit', 'wp-scheduled-posts'),
                                                                ],
                                                                // 'remove_css_from_content'  => [
                                                                //     'id'            => 'medium_remove_css_from_content',
                                                                //     'name'          => 'remove_css_from_content',
                                                                //     'type'          => 'toggle',
                                                                //     'label'         => __('Remove CSS from content', 'wp-scheduled-posts'),
                                                                //     'priority'      => 30,
                                                                //     'default'       => true,
                                                                // ],
                                                            ]
                                                        ]

                                                    ]
                                                ]
                                            ]
                                        ],
                                        'layouts_threads' => [
                                            'id' => 'layouts_threads',
                                            'name' => 'layouts_threads',
                                            'label' => __('Threads', 'wp-scheduled-posts'),
                                            'priority' => 40,
                                            'fields' => [
                                                'threads_wrapper' => [
                                                    'id' => 'threads_wrapper',
                                                    'type' => 'section',
                                                    'name' => 'threads_wrapper',
                                                    'label' => __('Threads Settings', 'wp-scheduled-posts'),
                                                    /* translators: %s: Link to documentation for Threads configuration */
                                                    'sub_title' => sprintf(__('To configure the Threads Settings, check out this <a target="_blank" href="%s">Doc.</a>', 'wp-scheduled-posts'), 'https://wpdeveloper.com/docs/automatically-share-wordpress-posts-on-threads/'),
                                                    'priority' => 10,
                                                    'fields' => [
                                                        'threads' => [
                                                            'name' => "threads",
                                                            'parent' => "social_templates",
                                                            'type' => "group",
                                                            'priority' => 10,
                                                            'fields' => [
                                                                'is_category_as_tags' => [
                                                                    'id' => 'threads_cat_tags',
                                                                    'name' => 'is_category_as_tags',
                                                                    'type' => 'toggle',
                                                                    'label' => __('Add Category as tags', 'wp-scheduled-posts'),
                                                                    'info' => __('The categories you select will be used as tags.', 'wp-scheduled-posts'),
                                                                    'priority' => 10,
                                                                    'default' => true,
                                                                ],
                                                                'content_source' => [
                                                                    'label' => __('Content Source:', 'wp-scheduled-posts'),
                                                                    'name' => "content_source",
                                                                    'type' => "radio-card",
                                                                    'default' => "excerpt",
                                                                    'priority' => 11,
                                                                    'options' => [
                                                                        [
                                                                            'label' => __('Excerpt', 'wp-scheduled-posts'),
                                                                            'value' => 'excerpt',
                                                                        ],
                                                                        [
                                                                            'label' => __('Content', 'wp-scheduled-posts'),
                                                                            'value' => 'content',
                                                                        ],
                                                                    ],
                                                                ],
                                                                'template_structure' => [
                                                                    'id' => 'template_structure',
                                                                    'name' => 'template_structure',
                                                                    'type' => 'text',
                                                                    'label' => __('Status Template Settings', 'wp-scheduled-posts'),
                                                                    'info' => __('Define how to share the content on Instagram by setting the template. <strong>Default Structure: {title}{content}{url}{tags}</strong>', 'wp-scheduled-posts'),
                                                                    'default' => '{title}{content}{url}{tags}',
                                                                    'priority' => 15,
                                                                ],
                                                                'note_limit' => [
                                                                    'id' => 'threads_note_limit',
                                                                    'name' => 'note_limit',
                                                                    'type' => 'number',
                                                                    'label' => __('Status Limit', 'wp-scheduled-posts'),
                                                                    'priority' => 20,
                                                                    'default' => '480',
                                                                    'max' => '480',
                                                                    'help' => __('Max: 480', 'wp-scheduled-posts'),
                                                                ],
                                                                'post_share_limit' => [
                                                                    'id' => 'threads_post_share_limit',
                                                                    'name' => 'post_share_limit',
                                                                    'type' => 'number',
                                                                    'label' => __('How often to share a post?', 'wp-scheduled-posts'),
                                                                    'priority' => 21,
                                                                    'default' => 0,
                                                                    'help' => __('Keep zero for no limit', 'wp-scheduled-posts'),
                                                                ],
                                                                // 'remove_css_from_content'  => [
                                                                //     'id'            => 'threads_remove_css_from_content',
                                                                //     'name'          => 'remove_css_from_content',
                                                                //     'type'          => 'toggle',
                                                                //     'label'         => __('Remove CSS from content', 'wp-scheduled-posts'),
                                                                //     'priority'      => 30,
                                                                //     'default'       => true,
                                                                // ],
                                                            ]
                                                        ]
                                                    ]
                                                ]
                                            ]
                                        ],
                                        'layouts_bluesky'  => [
                                            'id'            => 'layouts_bluesky',
                                            'name'          => 'layouts_bluesky',
                                            'label'         => __('Bluesky', 'wp-scheduled-posts'),
                                            'priority'      => 40,
                                            'fields'        => [
                                                'bluesky_wrapper'     => [
                                                    'id'            => 'bluesky_wrapper',
                                                    'type'          => 'section',
                                                    'name'          => 'bluesky_wrapper',
                                                    'label'         => __('Bluesky Settings', 'wp-scheduled-posts'),
                                                    /* translators: %s: Link to documentation for Bluesky configuration */
                                                    'sub_title'     => sprintf( __('To configure the Bluesky Settings, check out this <a target="_blank" href="%s">Doc.</a>','wp-scheduled-posts'), 'https://wpdeveloper.com/docs/automatically-share-wordpress-posts-on-bluesky/' ),
                                                    'priority'      => 10,
                                                    'fields'        => [
                                                        'bluesky'  => [
                                                            'name'     => "bluesky",
                                                            'parent'     => "social_templates",
                                                            'type'     => "group",
                                                            'priority' => 10,
                                                            'fields'    => [
                                                                'is_category_as_tags'  => [
                                                                    'id'            => 'bluesky_cat_tags',
                                                                    'name'          => 'is_category_as_tags',
                                                                    'type'          => 'toggle',
                                                                    'label'         => __('Add Category as tags', 'wp-scheduled-posts'),
                                                                    'info'          => __('The categories you select will be used as tags.','wp-scheduled-posts'),
                                                                    'priority'      => 10,
                                                                    'default'       => true,
                                                                ],
                                                                'is_show_post_thumbnail'  => [
                                                                    'id'            => 'bluesky_show_post_thumbnail',
                                                                    'name'          => 'is_show_post_thumbnail',
                                                                    'type'          => 'toggle',
                                                                    'label'         => __('Show Featured Image', 'wp-scheduled-posts'),
                                                                    'info'          => __('Attach the featured image to the Bluesky post.','wp-scheduled-posts'),
                                                                    'priority'      => 11,
                                                                    'default'       => true,
                                                                ],
                                                                'content_source' => [
                                                                    'label'         => __('Content Source:','wp-scheduled-posts'),
                                                                    'name'          => "content_source",
                                                                    'type'          => "radio-card",
                                                                    'default'       => "excerpt",
                                                                    'priority'      => 12,
                                                                    'options' => [
                                                                        [
                                                                            'label' => __( 'Excerpt','wp-scheduled-posts' ),
                                                                            'value' => 'excerpt',
                                                                        ],
                                                                        [
                                                                            'label' => __( 'Content','wp-scheduled-posts' ),
                                                                            'value' => 'content',
                                                                        ],
                                                                    ],
                                                                ],
                                                                'template_structure'  => [
                                                                    'id'            => 'template_structure',
                                                                    'name'          => 'template_structure',
                                                                    'type'          => 'text',
                                                                    'label'         => __('Status Template Settings', 'wp-scheduled-posts'),
                                                                    'info'          => __( 'Define how to share the content on Bluesky by setting the template. <strong>Default Structure: {title}{content}{url}{tags}</strong>','wp-scheduled-posts' ),
                                                                    'default'       => '{title}{content}{url}{tags}',
                                                                    'priority'      => 15,
                                                                ],
                                                                'note_limit'  => [
                                                                    'id'            => 'bluesky_note_limit',
                                                                    'name'          => 'note_limit',
                                                                    'type'          => 'number',
                                                                    'label'         => __('Status Limit', 'wp-scheduled-posts'),
                                                                    'priority'      => 20,
                                                                    'default'       => '300',
                                                                    'max'           => '300',
                                                                    'help'          => __('Max: 300', 'wp-scheduled-posts'),
                                                                ],
                                                                'post_share_limit'  => [
                                                                    'id'            => 'bluesky_post_share_limit',
                                                                    'name'          => 'post_share_limit',
                                                                    'type'          => 'number',
                                                                    'label'         => __('How often to share a post?', 'wp-scheduled-posts'),
                                                                    'priority'      => 21,
                                                                    'default'       => 0,
                                                                    'help'          => __('Keep zero for no limit', 'wp-scheduled-posts'),
                                                                ],
                                                            ]
                                                        ]
                                                    ]
                                                ]
                                            ]
                                        ],
                                        'layouts_mastodon'  => [
                                            'id'            => 'layouts_mastodon',
                                            'name'          => 'layouts_mastodon',
                                            'label'         => __('Mastodon', 'wp-scheduled-posts'),
                                            'priority'      => 45,
                                            'fields'        => [
                                                'mastodon_wrapper'     => [
                                                    'id'            => 'mastodon_wrapper',
                                                    'type'          => 'section',
                                                    'name'          => 'mastodon_wrapper',
                                                    'label'         => __('Mastodon Settings', 'wp-scheduled-posts'),
                                                    /* translators: %s: Link to documentation for Mastodon configuration */
                                                    'sub_title'     => sprintf( __('To configure the Mastodon Settings, check out this <a target="_blank" href="%s">Doc.</a>','wp-scheduled-posts'), 'https://wpdeveloper.com/docs/automatically-share-wordpress-posts-on-mastodon/' ),
                                                    'priority'      => 10,
                                                    'fields'        => [
                                                        'mastodon'  => [
                                                            'name'     => "mastodon",
                                                            'parent'     => "social_templates",
                                                            'type'     => "group",
                                                            'priority' => 10,
                                                            'fields'    => [
                                                                'is_category_as_tags'  => [
                                                                    'id'            => 'mastodon_cat_tags',
                                                                    'name'          => 'is_category_as_tags',
                                                                    'type'          => 'toggle',
                                                                    'label'         => __('Add Category as tags', 'wp-scheduled-posts'),
                                                                    'info'          => __('The categories you select will be used as tags.','wp-scheduled-posts'),
                                                                    'priority'      => 10,
                                                                    'default'       => true,
                                                                ],
                                                                'is_show_post_thumbnail'  => [
                                                                    'id'            => 'mastodon_show_post_thumbnail',
                                                                    'name'          => 'is_show_post_thumbnail',
                                                                    'type'          => 'toggle',
                                                                    'label'         => __('Show Featured Image', 'wp-scheduled-posts'),
                                                                    'info'          => __('Attach the featured image to the Mastodon post.','wp-scheduled-posts'),
                                                                    'priority'      => 11,
                                                                    'default'       => true,
                                                                ],
                                                                'content_source' => [
                                                                    'label'         => __('Content Source:','wp-scheduled-posts'),
                                                                    'name'          => "content_source",
                                                                    'type'          => "radio-card",
                                                                    'default'       => "excerpt",
                                                                    'priority'      => 12,
                                                                    'options' => [
                                                                        [
                                                                            'label' => __( 'Excerpt','wp-scheduled-posts' ),
                                                                            'value' => 'excerpt',
                                                                        ],
                                                                        [
                                                                            'label' => __( 'Content','wp-scheduled-posts' ),
                                                                            'value' => 'content',
                                                                        ],
                                                                    ],
                                                                ],
                                                                'template_structure'  => [
                                                                    'id'            => 'template_structure',
                                                                    'name'          => 'template_structure',
                                                                    'type'          => 'text',
                                                                    'label'         => __('Status Template Settings', 'wp-scheduled-posts'),
                                                                    'info'          => __( 'Define how to share the content on Mastodon by setting the template. <strong>Default Structure: {title}{content}{url}{tags}</strong>','wp-scheduled-posts' ),
                                                                    'default'       => '{title}{content}{url}{tags}',
                                                                    'priority'      => 15,
                                                                ],
                                                                'note_limit'  => [
                                                                    'id'            => 'mastodon_note_limit',
                                                                    'name'          => 'note_limit',
                                                                    'type'          => 'number',
                                                                    'label'         => __('Status Limit', 'wp-scheduled-posts'),
                                                                    'priority'      => 20,
                                                                    'default'       => '500',
                                                                    'max'           => '500',
                                                                    'help'          => __('Max: 500', 'wp-scheduled-posts'),
                                                                ],
                                                                'post_share_limit'  => [
                                                                    'id'            => 'mastodon_post_share_limit',
                                                                    'name'          => 'post_share_limit',
                                                                    'type'          => 'number',
                                                                    'label'         => __('How often to share a post?', 'wp-scheduled-posts'),
                                                                    'priority'      => 21,
                                                                    'default'       => 0,
                                                                    'help'          => __('Keep zero for no limit', 'wp-scheduled-posts'),
                                                                ],
                                                            ]
                                                        ]
                                                    ]
                                                ]
                                            ]
                                        ],
                                        'layouts_google_business'  => [
                                            'id'            => 'layouts_google_business',
                                            'name'          => 'layouts_google_business',
                                            'label'         => __('Google Business', 'wp-scheduled-posts'),
                                            'priority'      => 40,
                                            'is_pro'        => true,
                                            'classes'       => 'pro_feature',
                                            // SchedulePress Pro replaces this whole tab through
                                            // `wpsp_social_template_tabs`.
                                            'fields'        => [
                                                'google_business_upsell' => [
                                                    'id'       => 'google_business_upsell',
                                                    'name'     => 'google_business_upsell',
                                                    'type'     => 'section',
                                                    'label'    => __('Google Business Settings', 'wp-scheduled-posts'),
                                                    'priority' => 10,
                                                    'fields'   => [
                                                        'google_business_upsell_content' => [
                                                            'id'       => 'google_business_upsell_content',
                                                            'name'     => 'google_business_upsell_content',
                                                            'type'     => 'html',
                                                            'priority' => 10,
                                                            /* translators: %s: SchedulePress pricing page */
                                                            // `html`, the key the Html field prints (`content` showed an empty box).
                                                            'html'     => sprintf(__('<p>Google Business Profile templates are part of SchedulePress Pro. <a target="_blank" href="%s">Check pricing plans</a> to share your posts there automatically.</p>', 'wp-scheduled-posts'), 'https://schedulepress.com/#pricing'),
                                                        ],
                                                    ],
                                                ],
                                            ]
                                        ],
                                    ]
                                ],
                            ],
                        ],
                    ]
                ],
                'layout_ai' => [
                    'id' => 'layout_ai',
                    'name' => 'layout_ai',
                    'label' => __('Write With AI', 'wp-scheduled-posts'),
                    'priority' => 27,
                    'fields' => apply_filters('wpsp_ai_fields', [
                        'ai_section' => [
                            'id' => 'ai_section',
                            'name' => 'ai_section',
                            'type' => 'section',
                            'label' => __('AI Caption Writing', 'wp-scheduled-posts'),
                            'sub_title' => __('In a post, open Manage Social Sharing and click Write With AI to get a caption for each network.', 'wp-scheduled-posts'),
                            'classes' => 'wpsp-group wpsp-ai',
                            'priority' => 5,
                            'fields' => [
                                'openai_api_key' => [
                                    'id' => 'openai_api_key',
                                    'name' => 'openai_api_key',
                                    'type' => 'openai',
                                    'label' => __('OpenAI API key', 'wp-scheduled-posts'),
                                    'help' => __('Saved on this site and sent only to OpenAI when captions are written.', 'wp-scheduled-posts'),
                                    'default' => '',
                                    'priority' => 5,
                                ],
                            ],
                        ],
                    ]),
                ],
                'layout_scheduling_hub' => [
                    'id' => 'layout_scheduling_hub',
                    'name' => 'layout_scheduling_hub',
                    'label' => __('Scheduling Hub', 'wp-scheduled-posts'),
                    'priority' => 30,
                    'is_pro' => true,
                    'classes' => !defined('WPSP_PRO_VERSION') ? 'pro_feature' : '',
                    'fields' => apply_filters('wpsp_schedule_hub_fields', [
                        'schedule_hub_features' => [
                            'name' => 'schedule_hub_features',
                            'type' => 'schedule-hub-features',
                            'label' => null,
                            'is_pro' => true,
                            'fields' => []
                        ],
                        'section_scheduling_hub' => [
                            'id' => 'section_scheduling_hub',
                            'name' => 'section_scheduling_hub',
                            'type' => 'section',
                            'priority' => 5,
                            'showSubmit' => true,
                            'fields' => [
                                'tab_scheduling_hub' => [
                                    'id' => 'tab_scheduling_hub',
                                    'name' => 'tab_scheduling_hub',
                                    'type' => 'tab',
                                    'priority' => 25,
                                    'completionTrack' => true,
                                    'sidebar' => false,
                                    'title' => false,
                                    'default' => 'layout_advance_schedule',
                                    'submit' => [
                                        'show' => false
                                    ],
                                    'step' => [
                                        'show' => false
                                    ],
                                    'fields' => [
                                        'layout_advance_schedule' => [
                                            'id' => 'layout_advance_schedule',
                                            'name' => 'layout_advance_schedule',
                                            'type' => 'section',
                                            'label' => __('Advanced Schedule', 'wp-scheduled-posts'),
                                            'priority' => 25,
                                            'classes' => 'pro_feature',
                                            'fields' => [
                                                'advance_schedule_wrapper' => [
                                                    'id' => 'advance_schedule_wrapper',
                                                    'name' => 'advance_schedule_wrapper',
                                                    'type' => 'section',
                                                    'label' => false,
                                                    'priority' => 5,
                                                    'fields' => [
                                                        'advance_switcher' => [
                                                            'id' => 'advance_schedule_switcher',
                                                            'name' => 'advance_schedule_switcher',
                                                            'type' => 'section',
                                                            'label' => false,
                                                            'fields' => [
                                                                'is_delayed_schedule_active' => [
                                                                    'id' => 'is_delayed_schedule_active',
                                                                    'name' => 'is_delayed_schedule_active',
                                                                    'type' => 'pro-toggle',
                                                                    'title' => __('Advanced Schedule', 'wp-scheduled-posts'),
                                                                    'sub_title' => __('Enable to get options of scheduling a published post while updating it.', 'wp-scheduled-posts'),
                                                                    'default' => false,
                                                                    'is_pro' => true,
                                                                    'disabled_status' => "true",
                                                                    'priority' => 5,
                                                                ],
                                                                'advance_switcher_desc' => [
                                                                    'id' => 'advance_switcher_desc',
                                                                    'name' => 'advance_switcher_desc',
                                                                    'type' => 'html',
                                                                    'html' => __('Get options to set the published post status when scheduling it. Keep the post published and the updated content will be published according to schedule, or move the post to Draft until it is published.', 'wp-scheduled-posts'),
                                                                    'priority' => 10,
                                                                ],
                                                                'advance_switcher_list' => [
                                                                    'id' => 'advance_switcher_list',
                                                                    'name' => 'advance_switcher_list',
                                                                    'type' => 'list',
                                                                    'priority' => 15,
                                                                    'label' => __('Read Detailed Documentation:', 'wp-scheduled-posts'),
                                                                    'content' => [
                                                                        [
                                                                            'link' => esc_url('https://wpdeveloper.com/docs/advanced-schedule-in-elementor/'),
                                                                            'text' => __('How To Configure SchedulerPress Advanced Schedule In Elementor?', 'wp-scheduled-posts'),
                                                                            'target' => '_blank',
                                                                        ],
                                                                        [
                                                                            'link' => esc_url('https://wpdeveloper.com/docs/advanced-schedule-update-published-posts/'),
                                                                            'text' => __('How To Configure SchedulerPress Advanced Schedule In Gutenberg?', 'wp-scheduled-posts'),
                                                                            'target' => '_blank',
                                                                        ],
                                                                        [
                                                                            'link' => esc_url('https://wpdeveloper.com/docs/advanced-schedule-in-classic-editor/'),
                                                                            'text' => __('How to Configure SchedulePress Advanced Schedule in Classic Editor?', 'wp-scheduled-posts'),
                                                                            'target' => '_blank',
                                                                        ],
                                                                    ],
                                                                ],
                                                            ],
                                                        ],
                                                        'advance_video' => [
                                                            'id' => 'advance_video',
                                                            'name' => 'advance_video',
                                                            'type' => 'section',
                                                            'label' => false,
                                                            'priority' => 5,
                                                            'fields' => [
                                                                'advance_schedule_video' => [
                                                                    'id' => 'advance_schedule_video',
                                                                    'name' => 'advance_schedule_video',
                                                                    'type' => 'video',
                                                                    'label' => __('Watch The Video Walkthrough', 'wp-scheduled-posts'),
                                                                    'priority' => 5,
                                                                    'url' => esc_url('https://www.youtube.com/embed/1ohEsDzTJkA'),
                                                                    'width' => 554,
                                                                    'height' => 345,
                                                                ],
                                                            ],
                                                        ],
                                                    ]
                                                ]
                                            ]
                                        ],
                                        'layout_manage_schedule' => [
                                            'id' => 'manage-schedule',
                                            'name' => 'layout_manage_schedule',
                                            'type' => 'section',
                                            'label' => __('Manage Schedule', 'wp-scheduled-posts'),
                                            'priority' => 30,
                                            'is_pro' => true,
                                            'classes' => 'pro_feature',
                                            'fields' => [
                                                'manage_schedule_wrapper' => [
                                                    'id' => 'manage-schedule-wrapper',
                                                    'type' => 'section',
                                                    'name' => 'manage-schedule',
                                                    'label' => false,
                                                    'fields' => [
                                                        'auto_scheduler_section' => [
                                                            'id' => 'auto_scheduler',
                                                            'name' => 'auto_scheduler',
                                                            'type' => 'section',
                                                            'label' => false,
                                                            'fields' => [
                                                                'auto_scheduler' => [
                                                                    'id' => 'auto_scheduler',
                                                                    'name' => 'auto_schedule',
                                                                    'type' => 'auto-scheduler',
                                                                    'priority' => 5,
                                                                ],
                                                            ],
                                                        ],
                                                        'manual_scheduler_section' => [
                                                            'id' => 'manual_scheduler',
                                                            'name' => 'manual_scheduler',
                                                            'type' => 'section',
                                                            'label' => false,
                                                            'priority' => 5,
                                                            'fields' => [
                                                                'manual_scheduler' => [
                                                                    'id' => 'manual_scheduler',
                                                                    'name' => 'manual_schedule',
                                                                    'type' => 'manual-scheduler',
                                                                    'priority' => 5,
                                                                ],
                                                            ],
                                                        ],
                                                    ]
                                                ]
                                            ]
                                        ],
                                        'layout_missed_schedule' => [
                                            'id' => 'layout_missed_schedule',
                                            'name' => 'layout_missed_schedule',
                                            'type' => 'section',
                                            'label' => __('Missed Schedule', 'wp-scheduled-posts'),
                                            'priority' => 40,
                                            'classes' => 'pro_feature',
                                            'fields' => [
                                                'missed_schedule_wrapper' => [
                                                    'id' => 'missed_schedule_wrapper',
                                                    'name' => 'missed_schedule_wrapper',
                                                    'type' => 'section',
                                                    'label' => false,
                                                    'priority' => 5,
                                                    'classes' => 'pro_feature',
                                                    'fields' => [
                                                        'missed_switcher' => [
                                                            'id' => 'missed_schedule_switcher',
                                                            'name' => 'missed_schedule_switcher',
                                                            'type' => 'section',
                                                            'label' => false,
                                                            'fields' => [
                                                                'is_active_missed_schedule' => [
                                                                    'id' => 'is_active_missed_schedule',
                                                                    'name' => 'is_active_missed_schedule',
                                                                    'type' => 'pro-toggle',
                                                                    'title' => __('Missed Schedule', 'wp-scheduled-posts'),
                                                                    'sub_title' => __('Enable to publish posts randomly', 'wp-scheduled-posts'),
                                                                    'default' => 0,
                                                                    'is_pro' => true,
                                                                    'disabled_status' => "true",
                                                                    'priority' => 5,
                                                                    'is_pro' => true,
                                                                ],
                                                                'missed_switcher_desc' => [
                                                                    'id' => 'missed_switcher_desc',
                                                                    'name' => 'missed_switcher_desc',
                                                                    'type' => 'html',
                                                                    'html' => __('WordPress might miss the schedule for a post for various reasons. Turn on this option to let SchedulePress take care of this and publish the missed schedule.', 'wp-scheduled-posts'),
                                                                    'priority' => 10,
                                                                ],
                                                                'missed_switcher_list' => [
                                                                    'id' => 'missed_switcher_list',
                                                                    'name' => 'missed_switcher_list',
                                                                    'type' => 'list',
                                                                    'priority' => 15,
                                                                    'label' => __('Read Detailed Documentation:', 'wp-scheduled-posts'),
                                                                    'content' => [
                                                                        [
                                                                            'link' => esc_url('https://wpdeveloper.com/manage-missed-schedule-wordpress/'),
                                                                            'text' => __('How To Manage The Missed Schedule Error In WordPress?', 'wp-scheduled-posts'),
                                                                        ],
                                                                        [
                                                                            'link' => esc_url('https://wpdeveloper.com/docs/wp-scheduled-posts/how-to-handle-the-missed-schedule-error-using-wp-scheduled-post/'),
                                                                            'text' => __('How To Configure SchedulePress To Handle Missed Schedule Errors?', 'wp-scheduled-posts'),
                                                                        ],
                                                                    ],
                                                                ],
                                                            ],
                                                        ],
                                                        'missed_video' => [
                                                            'id' => 'missed_video',
                                                            'name' => 'missed_video',
                                                            'type' => 'section',
                                                            'label' => false,
                                                            'priority' => 5,
                                                            'fields' => [
                                                                'advance_schedule_video' => [
                                                                    'id' => 'advance_schedule_video',
                                                                    'name' => 'advance_schedule_video',
                                                                    'type' => 'video',
                                                                    'label' => __('Watch The Video Walkthrough', 'wp-scheduled-posts'),
                                                                    'priority' => 5,
                                                                    'url' => esc_url('https://www.youtube.com/embed/t0zVpg5ALos'),
                                                                    'width' => 554,
                                                                    'height' => 345,
                                                                ],
                                                            ],
                                                        ],
                                                    ]
                                                ],

                                            ]
                                        ],
                                    ],
                                ],
                            ],
                        ],
                    ]),
                ],
            ])
        ]));

        return $this->open_requested_tab($settings);
    }

    /**
     * `?page=schedulepress&tab=layout_email_notify` opens that tab (the Dashboard sidebar links use it).
     * Only a tab that exists in this build is accepted; anything else keeps the default.
     */
    private function open_requested_tab($settings)
    {
        $tab = isset($_GET['tab']) ? sanitize_key(wp_unslash($_GET['tab'])) : '';
        if ('' === $tab || empty($settings['tabs'])) {
            return $settings;
        }
        foreach ($settings['tabs'] as $item) {
            if (isset($item['id']) && $item['id'] === $tab) {
                $settings['config']['active'] = $tab;
                break;
            }
        }
        return $settings;
    }

    /**
     * Let extensions add or replace the per-platform settings surfaces.
     *
     * Both hooks hand over one keyed field array. An extension replaces its own
     * locked placeholder by returning an entry under the same key, which is why
     * the placeholder and the real card share a name.
     *
     * Runs before normalize(), which array_values() every `fields` map: after
     * that the string keys are gone and a replacement would append a second
     * card instead of taking the placeholder's place.
     *
     * @param array $settings
     * @return array
     */
    private function apply_platform_filters($settings)
    {
        $this->filter_fields_of($settings, 'social_profile_wrapper', 'wpsp_social_profile_fields');
        $this->filter_fields_of($settings, 'tab_social_template', 'wpsp_social_template_tabs');

        return $settings;
    }

    /**
     * Run $hook over the `fields` of the first node named $name.
     *
     * @param array  $node Walked by reference.
     * @param string $name
     * @param string $hook
     * @return bool True once the node has been found and filtered.
     */
    private function filter_fields_of(&$node, $name, $hook)
    {
        if (!is_array($node)) {
            return false;
        }

        if (isset($node['name']) && $node['name'] === $name && isset($node['fields']) && is_array($node['fields'])) {
            $filtered = apply_filters($hook, $node['fields']);
            if (is_array($filtered)) {
                $node['fields'] = $filtered;
            }
            return true;
        }

        foreach ($node as &$child) {
            if (is_array($child) && $this->filter_fields_of($child, $name, $hook)) {
                return true;
            }
        }

        return false;
    }

    public function save_option_value()
    {
        $settings = json_decode(get_option(WPSP_SETTINGS_NAME, '{}'));
        if ((is_object($settings) && isset($settings->is_show_dashboard_widget))) {
            return true;
        }
        $settings = $this->get_settings_array();
        $defaults = $this->get_field_names($settings['tabs']);

        // wp_send_json([$defaults, $settings]);die;

        update_option(WPSP_SETTINGS_NAME, json_encode($defaults));
    }

    // Fill schema defaults for keys missing from the stored option, so toggles added
    // after a site was seeded (e.g. show_publish_post_button) are not stuck reading null.
    public function backfill_missing_defaults()
    {
        $stored = json_decode(get_option(WPSP_SETTINGS_NAME, '{}'), true);
        if (!is_array($stored)) {
            $stored = [];
        }
        $defaults = $this->get_field_names($this->get_settings_array()['tabs']);
        $merged   = self::with_missing_defaults($stored, $defaults);
        if ($merged !== $stored) {
            update_option(WPSP_SETTINGS_NAME, json_encode($merged));
        }
        update_option('wpsp_defaults_backfilled_version', WPSP_VERSION);
    }

    // Add only the default keys the stored settings are missing; stored values always win.
    public static function with_missing_defaults(array $stored, array $defaults)
    {
        return array_merge($stored, array_diff_key($defaults, $stored));
    }


    public function get_field_names($fields, $names = [])
    {
        foreach ($fields as $key => $field) {
            if (empty($field))
                continue;
            if (empty($field['type']) || 'tab' === $field['type']) {
                $names = $this->get_field_names($field['fields'], $names);
            } else if ($field['type'] == 'section' || $field['type'] == 'group') { //
                if ($field['type'] == 'section')
                    $names = $this->get_field_names($field['fields'], $names);
                else {
                    $_names = $this->get_field_names($field['fields'], []);
                    foreach ($_names as $key => $value) {
                        if (empty($field['parent'])) {
                            $names[$field['name']][$key] = $value;
                        } else {
                            $names[$field['parent']][$field['name']][$key] = $value;
                        }
                    }
                }
            } elseif (!empty($field['name']) && isset($field['default'])) {
                $names[$field['name']] = $field['default'];
            }
        }

        return $names;
    }

}

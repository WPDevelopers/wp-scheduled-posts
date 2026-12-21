<?php

namespace WPSP\Social;

use WPSP\Helper;
use WPSP\Traits\SocialHelper;

class Facebook
{
    use SocialHelper;
    private $is_show_meta;
    private $content_type;
    private $is_category_as_tags;
    private $content_source;
    private $template_structure;
    private $status_limit;
    private $post_share_limit;
    private $remove_css_from_content;
    private $current_profile_id;

    public function __construct()
    {
        $settings = \WPSP\Helper::get_settings('social_templates');
        $settings = json_decode(json_encode($settings->facebook), true);
        $this->is_show_meta = (isset($settings['is_show_meta']) ? $settings['is_show_meta'] : '');
        $this->content_type = (isset($settings['content_type']) ? $settings['content_type'] : '');
        $this->is_category_as_tags = (isset($settings['is_category_as_tags']) ? $settings['is_category_as_tags'] : '');
        $this->content_source = (isset($settings['content_source']) ? $settings['content_source'] : '');
        $this->template_structure = (isset($settings['template_structure']) ? $settings['template_structure'] : '{title}{content}{url}{tags}');
        $this->status_limit = (isset($settings['status_limit']) ? $settings['status_limit'] : 63206);
        $this->post_share_limit = (isset($settings['post_share_limit']) ? $settings['post_share_limit'] : 0);
        $this->remove_css_from_content = (isset($settings['remove_css_from_content']) ? $settings['remove_css_from_content'] : true);
        $this->facebook_head_meta_data();
    }

    public function instance()
    {
        // hook
        add_action('wpsp_publish_future_post', array($this, 'WpScp_Facebook_post_event'), 30, 1);
        add_action('WpScp_Facebook_post', array($this, 'WpScp_Facebook_post'), 15, 1);
        // republish hook
        $this->schedule_republish_social_share_hook();
    }

    /**
     * Schedule Republish Social Share
     * @since 2.5.0
     * @return hooks
     */
    public function schedule_republish_social_share_hook()
    {
        if (\WPSP\Helper::get_settings('is_republish_social_share')) {
            add_action('wpscp_pro_schedule_republish_share', array($this, 'wpscp_pro_republish_facebook_post'), 15, 1);
        }
    }

    /**
     * 'WpScp_Facebook_post_event' should be triggered by 'publish_future_post' action
     *
     */
    public function WpScp_Facebook_post_event($post_id)
    {
        //post data
        $post_details = $post_id;
        if ( !is_object( $post_id ) ){
            $post_details = get_post($post_id);
        }

        if ($post_details->post_status == 'publish') {
            // Schedule the actual event
            wp_schedule_single_event(time(), 'WpScp_Facebook_post', array($post_details->ID));
        }
    }




    public function facebook_head_meta_data()
    {
        if ($this->is_show_meta) {
            add_filter('language_attributes', array($this, 'set_opengraph_doctype'));
            add_action('wp_head', array($this, 'meta_head'), 5);
        }
    }

    /**
     * Saved Post Meta info
     */
    public function save_metabox_social_share_metabox($post_id, $response, $profile_key, $ID)
    {
        $meta_name = '__wpscppro_facebook_share_log';
        $count_meta_key = '__wpsp_facebook_share_count_'.$ID;
        $oldData = get_post_meta($post_id, $meta_name, true);
        if ($oldData != "") {
            $oldData[$profile_key] = $response;
            $updateData = $oldData;
            update_post_meta($post_id, $meta_name, $updateData);
        } else {
            add_post_meta($post_id, $meta_name, array($profile_key => $response));
        }
        $old_share_count = get_post_meta( $post_id, $count_meta_key, true );
        if( $old_share_count != '' ) {
            update_post_meta($post_id, $count_meta_key, intval( $old_share_count ) + 1);
        }else{
            add_post_meta($post_id, $count_meta_key, 1);
        }
    }


    //Adding the Open Graph in the Language Attributes
    public function set_opengraph_doctype($output)
    {
        return $output . ' xmlns:og="http://opengraphprotocol.org/schema/" xmlns:fb="http://www.facebook.com/2008/fbml"';
    }

    //Lets add Open Graph Meta Info
    public function meta_head()
    {
        global $post;
        if (!is_singular()) // work only single pages
        {
            return;
        }
        // If a known SEO plugin is handling Open Graph tags, avoid duplicate output
        if ( !$this->is_third_party_seo_active() ) {
            echo '<meta property="og:title" content="' . get_the_title() . '"/>';
            echo '<meta property="og:type" content="article"/>';
            echo '<meta property="og:url" content="' . get_permalink() . '"/>';
            echo '<meta property="og:site_name" content=" ' . get_bloginfo() . ' "/>';
        }

        $socialShareImage = get_post_meta($post->ID, '_wpscppro_custom_social_share_image', true);
        if ($socialShareImage != "" && $socialShareImage != 0) {
            $thumbnail_src = wp_get_attachment_image_src($socialShareImage, 'full');
            if( !empty( $thumbnail_src[0] ) ) {
                echo '<meta property="og:image" content="' . esc_attr($thumbnail_src[0]) . '"/>';
            }
        } else {
            if (has_post_thumbnail($post->ID)) { //the post does not have featured image, use a default image
                $thumbnail_src = wp_get_attachment_image_src(get_post_thumbnail_id($post->ID), 'large');
                echo '<meta property="og:image" content="' . esc_attr($thumbnail_src[0]) . '"/>';
            }else {
                $featured_image_id = Helper::get_featured_image_id_from_request();
                if( !empty( $featured_image_id ) ) {
                    $thumbnail_src = wp_get_attachment_image_src($featured_image_id, 'full');
                    echo '<meta property="og:image" content="' . esc_attr($thumbnail_src[0]) . '"/>';
                }
            }
        }
        echo "";
    }

    /**
     * Detect common third-party SEO plugins that may already output Open Graph tags
     * @return bool
     */
    private function is_third_party_seo_active()
    {
        // Yoast SEO
        if ( defined('WPSEO_VERSION') || class_exists('WPSEO_Frontend') || function_exists('wpseo_init') ) {
            return true;
        }

        // All in One SEO / AIOSEO
        if ( defined('AIOSEO_VERSION') || function_exists('aioseo') || class_exists('AIOSEO\\Plugin') ) {
            return true;
        }

        // Rank Math
        if ( defined('RANK_MATH_VERSION') || class_exists('RankMath\\RankMath') || function_exists('rank_math') ) {
            return true;
        }

        // SEOPress
        if ( defined('SEOPRESS_VERSION') || class_exists('SEOPress') ) {
            return true;
        }

        // SEOPress
        if ( defined('THINKRANK_VERSION') || class_exists('ThinkRank') ) {
            return true;
        }

        // The SEO Framework
        if ( defined('THE_SEO_FRAMEWORK_VERSION') || class_exists('The_SEO_Framework') ) {
            return true;
        }

        return false;
    }

    /**
     * Build share content args
     * @param post_id
     * @return array
     * @since 2.5.1
     */
    public function get_share_content_args($post_id)
    {
        //post data
        $post_details = get_post($post_id);
        // post permalink
        $title = get_the_title($post_id);
        $post_link = \WPSP\Helpers\ShareUrl::for_post($post_id, 'facebook');
        if ($this->content_source === 'excerpt' && has_excerpt($post_details->ID)) {
            $desc = wp_strip_all_tags($post_details->post_excerpt);
        } else {
            // $desc = wp_strip_all_tags($post_details->post_content);
            $desc =  $this->remove_css_from_content ? Helper::format_post_content($post_id, true) : Helper::format_post_content($post_id);
            if( is_visual_composer_post($post_id) && class_exists('WPBMap') ){
                \WPBMap::addAllMappedShortcodes();
                $desc = Helper::strip_all_html_and_keep_single_breaks(do_shortcode($desc));
            }
        }


        $hashTags = (($this->getPostHasTags($post_id, 'facebook', $this->is_category_as_tags) != false) ? $this->getPostHasTags($post_id, 'facebook', $this->is_category_as_tags) : '');
        if ($this->is_category_as_tags == true) {
            $hashTags .= ' ' . $this->getPostHasCats($post_id);
        }
        if ($this->content_type == 'status' || $this->content_type == 'statuswithlink') {
            // text formated
            $formatedText = $this->social_share_content_template_structure(
                $this->template_structure,
                $title,
                $desc,
                $post_link,
                $hashTags,
                $this->status_limit,
                null,
                'facebook',
                $post_id,
                $this->current_profile_id ?? null
            );
            if ($this->content_type == 'status') {
                $linkData = [
                    'message' => $formatedText,
                ];
            } else if ($this->content_type == 'statuswithlink') {
                $linkData = [
                    'message' => $formatedText,
                    'link' => $post_link,
                ];
            }
        } else {
            $linkData = [
                'link' => $post_link,
            ];
        }
        return $linkData;
    }

    /**
     * Main share method
     * all logic witten here
     * @since 2.5.0
     * @return array
     */
    public function remote_post($app_id, $app_secret, $app_access_token, $type, $ID, $post_id, $profile_key, $force_share = false)
    {
        // Set current profile ID for custom template resolution
        $this->current_profile_id = $ID;

        // get share count
        $count_meta_key = '__wpsp_facebook_share_count_'.$ID;
        $dont_share     = get_post_meta($post_id, '_wpscppro_dont_share_socialmedia', true);

        // get social share type 
        $get_share_type =   get_post_meta($post_id, '_facebook_share_type', true);
        if( $get_share_type === 'custom' ) {
            $get_all_selected_profile     = Helper::get_selected_social_profiles($post_id);
            $check_profile_exists         = Helper::is_profile_exits( $ID, $get_all_selected_profile );
            if( !$check_profile_exists ) {
                return;
            }
        }

        // get long lived access token 
        $facebook = \WPSP\Helper::get_social_profile(WPSCP_FACEBOOK_OPTION_NAME);
        $long_lived_access_token = !empty( $facebook[$profile_key]->long_lived_access_token ) ? $facebook[$profile_key]->long_lived_access_token : '';

        $is_enabled_custom_template = get_post_meta($post_id, '_wpsp_enable_custom_social_template', true);
        // if enabled custom template then check current social profile is selected or not
        if( $is_enabled_custom_template ) {
            $templates = get_post_meta($post_id, '_wpsp_custom_templates', true);
            $platform_data = isset($templates['facebook']) ? $templates['facebook'] : null;
            $profiles = is_array($platform_data) && isset($platform_data['profiles']) ? $platform_data['profiles'] : [];
            if ( is_array($profiles) && !in_array($ID, $profiles) ) {
                return;
            }
        }

        // check post is skip social sharing
        if (empty($app_id) || empty($app_secret) || $dont_share  == 'on' || $dont_share == 1 ) {
            return;
        }
        
        if( ( get_post_meta( $post_id, $count_meta_key, true ) ) && $this->post_share_limit != 0 && get_post_meta( $post_id, $count_meta_key, true ) >= $this->post_share_limit ) {
            return array(
                'success' => false,
                'log' => __('Your max share post limit has been executed!!','wp-scheduled-posts')
            );
        }
        
        if(get_post_meta($post_id, '_wpsp_is_facebook_share', true) == 'on' || $force_share) {
            // Meta removed the Groups API on 22 Apr 2024, so a group post can only fail (6797).
            if ($type === 'group') {
                return array(
                    'success' => false,
                    'log' => __('Meta shut down its Facebook Groups API on April 22, 2024, so SchedulePress can no longer post to Facebook Groups. Turn this group off or delete it in SchedulePress > Settings > Social Profile.', 'wp-scheduled-posts')
                );
            }

            $errorFlag = false;
            $response = '';

            $fb = new \Facebook\Facebook([
                'app_id'        => $app_id,
                'app_secret'    => $app_secret,
                'default_graph_version' => 'v6.0',
            ]);

            $linkData = $this->get_share_content_args($post_id);

            // Have Facebook read the link before posting, so the post gets the full
            // preview card. Runs on every share, not just re-shares: the link may carry
            // UTM tags, which makes it a URL Facebook has never seen. If Facebook cannot
            // read the tagged link, the share uses the clean permalink instead.
            $share_link = isset($linkData['link']) ? $linkData['link'] : \WPSP\Helpers\ShareUrl::for_post($post_id, 'facebook');
            $linkData   = \WPSP\Helpers\FacebookLinkPreview::prepare(
                $app_id,
                $app_secret,
                $linkData,
                $share_link,
                esc_url_raw(get_permalink($post_id))
            );

            // page api
            if ($type === 'page') {
                try {
                    // Returns a `Facebook\FacebookResponse` object
                    $response = $fb->post('/' . $ID . '/feed', $linkData, $app_access_token);
                    $isError = $response->isError();
                    if(  $isError == true ) {
                        $page_access_token = $fb->get('/' . $ID . '?fields=access_token', $long_lived_access_token)->getGraphNode()->getField('access_token');
                        if( !empty( $page_access_token ) ) {
                            Helper::update_access_token( 'facebook', $profile_key, $page_access_token );
                            $response = $fb->post('/' . $ID . '/feed', $linkData, $page_access_token);
                            $isError = $response->isError();
                        }
                    }
                    if( $isError == false ) {
                        $graphNode = $response->getGraphNode();
                        $shareInfo = array(
                            'share_id' => $graphNode['id'],
                            'publish_date' => time(),
                        );
                        // save shareinfo in metabox
                        $this->save_metabox_social_share_metabox($post_id, $shareInfo, $profile_key, $ID);
                        $errorFlag = true;
                        $response = $shareInfo;
                    }
                } catch (\Facebook\Exceptions\FacebookSDKException $e) {
                    // Covers FacebookResponseException too; the helper tells them apart.
                    $errorFlag = false;
                    $response = self::graph_error_message($e);
                }
            }

            // old user option
            if ($type == 'oldAccount') {
                try {
                    // Returns a `Facebook\FacebookResponse` object
                    $response = $fb->post('/me/feed', $linkData, $app_access_token);
                    $isError = $response->isError();
                    if ($isError == false) {
                        $graphNode = $response->getGraphNode();
                        $shareInfo = array(
                            'post_id'           => $graphNode['id'],
                            'publish_date'      => time()
                        );
                        // save shareinfo in metabox
                        $this->save_metabox_social_share_metabox($post_id, $shareInfo, $profile_key, $ID);
                        $errorFlag = true;
                        $response = $shareInfo;
                    }
                } catch (\Facebook\Exceptions\FacebookSDKException $e) {
                    // Covers FacebookResponseException too; the helper tells them apart.
                    $errorFlag = false;
                    $response = self::graph_error_message($e);
                }
            }

            return array(
                'success' => $errorFlag,
                'log' => $response
            );
        }
        return;
    }


    /**
     * Ask Facebook to re-read a URL's Open Graph data.
     *
     * @param string $app_id
     * @param string $app_secret
     * @param string $url
     * @return bool True when Facebook read the page.
     */
    public function refresh_facebook_cache($app_id, $app_secret, $url) {
        return \WPSP\Helpers\FacebookLinkPreview::scrape($app_id, $app_secret, $url);
    }

    /**
     * Schedule Republish social share hook
     * @since 2.5.0
     * @return void
     */
    public function wpscp_pro_republish_facebook_post($post_id)
    {
        $profiles = \WPSP\Helper::get_social_profile(WPSCP_FACEBOOK_OPTION_NAME);
        if (is_array($profiles) && count($profiles) > 0) {
            foreach ($profiles as $profile_key => $profile) {
                // skip if status is false
                if ($profile->status == false) {
                    continue;
                }
                // call social share method
                $this->remote_post(
                    $profile->app_id,
                    $profile->app_secret,
                    $profile->access_token,
                    $profile->type,
                    $profile->id,
                    $post_id,
                    $profile_key,
                    true
                );
            }
        }
    }

    /**
     * Schedule Future post publish
     * @since 2.5.0
     * @return void
     */
    public function WpScp_Facebook_post($post_id)
    {
        $profiles = \WPSP\Helper::get_social_profile(WPSCP_FACEBOOK_OPTION_NAME);
        if (is_array($profiles) && count($profiles) > 0) {
            foreach ($profiles as $profile_key => $profile) {
                if ($profile->status == false) {
                    continue;
                }
                // call social share method
                $this->remote_post(
                    $profile->app_id,
                    $profile->app_secret,
                    $profile->access_token,
                    $profile->type,
                    $profile->id,
                    $post_id,
                    $profile_key,
                    true
                );
            }
        }
    }


    /**
     * Error text for a failed post through the Facebook Graph SDK: Meta's reason, and what to do.
     *
     * Also used by Instagram accounts connected through Facebook. A FacebookResponseException
     * carries Meta's answer (Graph code, user-facing message); any other FacebookSDKException
     * means no usable answer came back (network error, timeout, missing token).
     *
     * @param \Facebook\Exceptions\FacebookSDKException $e       The SDK exception.
     * @param string                                    $network 'Facebook' or 'Instagram'.
     * @return string
     */
    public static function graph_error_message($e, $network = 'Facebook')
    {
        $is_instagram = 'Instagram' === $network;
        $label        = $is_instagram ? __('Instagram', 'wp-scheduled-posts') : __('Facebook', 'wp-scheduled-posts');
        /* translators: %s: social network name (Facebook or Instagram). */
        $message = sprintf(__('%s did not publish the post.', 'wp-scheduled-posts'), $label);

        if (!($e instanceof \Facebook\Exceptions\FacebookResponseException)) {
            $reason = rtrim(sanitize_text_field($e->getMessage()), '.');
            return $message . ($reason !== '' ? ' ' . $reason . '.' : '') . ' ' . __('Please try sharing again. If it keeps failing, reconnect this profile in SchedulePress > Settings > Social Profile.', 'wp-scheduled-posts');
        }

        $data   = $e->getResponseData();
        $error  = (is_array($data) && isset($data['error']) && is_array($data['error'])) ? $data['error'] : array();
        $code   = (int) $e->getCode();
        $status = (int) $e->getHttpStatusCode();
        $reason = '';
        // Meta's user-facing message is clearer than the developer one when it is sent.
        if (!empty($error['error_user_msg']) && is_string($error['error_user_msg'])) {
            $reason = sanitize_text_field($error['error_user_msg']);
        } elseif (is_string($e->getMessage())) {
            $reason = sanitize_text_field($e->getMessage());
        }
        if ($reason !== '' && !preg_match('/[.!?]$/', $reason)) {
            $reason .= '.';
        }
        if ($status) {
            /* translators: %d: HTTP status code from Facebook or Instagram. */
            $message .= ' ' . sprintf(__('Error code: %d.', 'wp-scheduled-posts'), $status);
        }
        $message .= ' ' . ($reason !== '' ? $reason : __('The answer gave no reason.', 'wp-scheduled-posts'));

        if (190 === $code || 102 === $code || 401 === $status) {
            /* translators: %s: social network name (Facebook or Instagram). */
            $message .= ' ' . sprintf(__('The %s connection has expired or was revoked. Reconnect this profile in SchedulePress > Settings > Social Profile, then share again.', 'wp-scheduled-posts'), $label);
        } elseif (10 === $code || ($code >= 200 && $code <= 299) || 403 === $status) {
            $message .= ' ' . ($is_instagram
                ? __('Instagram did not allow this post. Reconnect the profile and allow SchedulePress to publish; the account must be a Business or Creator account.', 'wp-scheduled-posts')
                : __('Facebook did not allow this post. Reconnect the page and allow SchedulePress to publish; you must be an admin of the page.', 'wp-scheduled-posts'));
        } elseif (in_array($code, array(4, 17, 32, 613), true) || 429 === $status) {
            /* translators: %s: social network name (Facebook or Instagram). */
            $message .= ' ' . sprintf(__('%s\'s rate or posting limit was reached. Please try again later.', 'wp-scheduled-posts'), $label);
        } elseif (506 === $code) {
            /* translators: %s: social network name (Facebook or Instagram). */
            $message .= ' ' . sprintf(__('%s does not accept the same post twice. Change the text, then share again.', 'wp-scheduled-posts'), $label);
        } elseif (368 === $code) {
            /* translators: %s: social network name (Facebook or Instagram). */
            $message .= ' ' . sprintf(__('%s blocked this post for its rules. Check the post and the link, then try again later.', 'wp-scheduled-posts'), $label);
        } elseif ($is_instagram && in_array($code, array(100, 9004, 36003), true)) {
            $message .= ' ' . __('Instagram could not use the post\'s image. Check that the featured image is a public JPEG, then share again.', 'wp-scheduled-posts');
        }

        return $message;
    }

    /**
     * This method Call for Instant social share - it will be happend by ajax call
     * @since 2.5.0
     * @return ajax response
     */
    public function socialMediaInstantShare($app_id, $app_secret, $app_access_token, $type, $ID, $post_id, $profile_key, $is_share_on_publish = false)
    {
        $response = $this->remote_post($app_id, $app_secret, $app_access_token, $type, $ID, $post_id, $profile_key, true);
        if( $is_share_on_publish ) {
            return;
        }
        // remote_post() bails with a bare `return;` on its skip conditions, so this can be
        // null. Without the guard the array access warns and the UI shows a blank error.
        if ( !is_array($response) ) {
            wp_send_json_error(__('Sharing was skipped for this profile. Check the post\'s social share settings.', 'wp-scheduled-posts'));
        }
        if ($response['success'] == false) {
            wp_send_json_error($response['log']);
        } else {
            wp_send_json_success($response['log']);
        }
    }

}

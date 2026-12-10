# Hooks & Filters

The extensibility surface of SchedulePress Free — the actions and filters that
integrations, and especially the sibling `wp-scheduled-posts-pro` plugin, hook
into. Pro adds its advanced scheduling, republish/unpublish, and per-platform
features by listening on these hooks and the shared subsystems; the free plugin
never contains Pro-only logic — it exposes seams instead. Hook names use the
`wpsp_` / `wpscp_` prefixes (older code) plus the newer `schedulepress_` prefix.

All paths below are relative to the plugin root ([../../](../../)).

## Actions

| Action | Fires when / where | Args |
| --- | --- | --- |
| `wpsp_publish_future_post` | The social auto-share trigger. Fired by `Social::publish_future_post()` ([includes/Social.php:31](../../includes/Social.php)) when a scheduled post goes live (WP core `publish_future_post`) or when a `wpsp_custom_social_template` cron event runs. Every social platform class listens on it (Facebook, Twitter, LinkedIn, Pinterest, Instagram, Medium, Threads, GoogleBusiness) to push the post. Also dispatched from `Social\SocialProfile` for per-profile shares. | `$post_id` (int) — or a profile object `{ ID, ... }` when fired for a single selected profile. |
| `schedulepress_after_free_settings_save` | After the Post Panel REST endpoint has saved its free-tier fields ([includes/API/PostPanel.php:174](../../includes/API/PostPanel.php)). This is the primary seam for Pro to persist its own post-panel fields (unpublish/republish, advanced schedule). Handlers must **not** touch free-tier fields such as `schedule_date`. | `$post_id` (int), `$request` (`WP_REST_Request` — read any extra params from it). |
| `wpsp_pro_update_post` | After a future-dated post is force-published via "publish immediately (future date)" ([includes/API/PostPanel.php:282](../../includes/API/PostPanel.php)). Lets Pro reschedule its unpublish/republish cron jobs. | `$post_id` (int) |
| `wpsp_instant_social_single_profile_share` | The `instant-social-share` REST route ([includes/API/Settings.php:240](../../includes/API/Settings.php)). `Social\InstantShare` listens and shares the post to a single profile on demand. | `$params` (array — the request params) |
| `wpsp_profile_reconnect_{$platform}` | Per profile in the `save-profile` REST route ([includes/API/Settings.php:396](../../includes/API/Settings.php)); dynamic — the platform slug is appended (e.g. `wpsp_profile_reconnect_facebook`). | `['id' => $profile]` |
| `social_profile_fetch_pinterest_section` | The `fetch_pinterest_section` REST route ([includes/API/Settings.php:409](../../includes/API/Settings.php)) — fetches Pinterest board sections. | `$params` (array) |
| `wpscp_calender_the_post` | Inside the Calendar's post loop while building calendar events ([includes/Admin/Calendar.php](../../includes/Admin/Calendar.php)). Lets extensions augment each rendered calendar item. | none (uses the global post) |
| `wpsp_elementor_linkedin_tabs` | Inside the Elementor schedule modal's LinkedIn tab bar, after the Profile tab ([includes/Admin.php:855](../../includes/Admin.php)). Pro prints its Page tab here. | none |
| `wpsp_elementor_linkedin_panels` | After the LinkedIn Profile panel of the Elementor schedule modal ([includes/Admin.php:914](../../includes/Admin.php)). Pro prints its Page panel here. | `$selected` (array — profile names picked for the post) |
| `wpsp_el_action_before` | Before the Elementor schedule modal's form is saved ([includes/Admin.php:1286](../../includes/Admin.php)). Pro saves its own fields from it (e.g. the LinkedIn Page share type). | `$args` (array — the posted form) |
| `wpsp_save_settings_default_value` | On install/upgrade from `Installer` ([includes/Installer.php:45](../../includes/Installer.php)) so extensions can seed their own default settings. | `WPSP_VERSION` (string) |

Note: `publish_future_post` (WordPress core) and `wpsp_custom_social_template` (an
internal cron event) both feed into `wpsp_publish_future_post` — integrations
should hook the `wpsp_publish_future_post` action rather than the raw core hook.

## Filters

| Filter | Modifies | Args |
| --- | --- | --- |
| `wpsp_settings_before_save` | The full settings array just before it is JSON-encoded into the `wpsp_settings_v5` option ([includes/API/Settings.php:456](../../includes/API/Settings.php)). Pro uses this to persist its own settings keys. | `$settings` (array) |
| `wpsp_rest_endpoint` | The settings REST route path (default `/settings/`) ([includes/API/Settings.php:326](../../includes/API/Settings.php)). | `'/settings/'` (string) |
| `wpsp_openai_model` | The OpenAI model used for AI caption generation (default `gpt-4o-mini`) ([includes/Abilities/Social/CaptionGenerator.php:57](../../includes/Abilities/Social/CaptionGenerator.php)). | `'gpt-4o-mini'` (string) |
| `wpsp_layout_tabs` | The Settings React app's tab layout ([includes/Admin/Settings.php:146](../../includes/Admin/Settings.php)). Pro injects its tabs here. | `$tabs` (array) |
| `wpsp_general_fields` | The General settings tab's field definitions ([includes/Admin/Settings.php:152](../../includes/Admin/Settings.php)). | `$fields` (array) |
| `wpsp_ai_fields` | The AI settings tab's fields ([includes/Admin/Settings.php:1587](../../includes/Admin/Settings.php)). | `$fields` (array) |
| `wpsp_schedule_hub_fields` | The Schedule Hub settings fields ([includes/Admin/Settings.php:1616](../../includes/Admin/Settings.php)). | `$fields` (array) |
| `wpsp_settings_global` / `wpsp_settings_calendar` | The `wpspSettingsGlobal` JS data localized into the admin apps ([includes/Admin/Settings/Assets.php:54](../../includes/Admin/Settings/Assets.php)). | `$data` (array) |
| `wpsp_social_share_title` | The title used when composing a social share ([includes/Traits/SocialHelper.php:150](../../includes/Traits/SocialHelper.php); also Pinterest). | `$title`, `$class`, `$post_link` (+ `$post_id` on Pinterest) |
| `wpsp_social_share_desc` | The description/body of a social share ([includes/Traits/SocialHelper.php:181](../../includes/Traits/SocialHelper.php)). | `$desc`, `$platform` |
| `wpsp_filter_social_content_tags` | The template placeholder tags available in social message templates ([includes/Traits/SocialHelper.php:160](../../includes/Traits/SocialHelper.php)). | `$tags` (array), `$platform` |
| `wpsp_social_share_content_template_line_break` | The line-break replacement in template content ([includes/Traits/SocialHelper.php:194](../../includes/Traits/SocialHelper.php)). | `"\n"`, `func_get_args()` |
| `wpsp_social_share_profiles` | The profiles a post is shared to on one network ([includes/Helper.php:573](../../includes/Helper.php)). Free passes the first switched-on profile; Pro returns every switched-on one. Keys are the stored positions, which the sharers use to look up tokens. | `$share` (array), `$list_key` (e.g. `facebook_profile_list`), `$profile` (every profile of the list) |
| `wpsp_social_shareable_account` | Whether posts can be shared to one kind of account ([includes/Helper.php:594](../../includes/Helper.php)). False for LinkedIn Pages in Free; Pro returns true for them. | `$shareable` (bool), `$list_key`, `$profile` (object) |
| `wpsp_social_can_add_profile` | Whether one more profile may be connected, or switched on, on a network ([includes/Helper.php:617](../../includes/Helper.php); also the settings save, [includes/API/Settings.php:628](../../includes/API/Settings.php)). Free: only on an empty network. Pro returns true. | `false`, `$platform`, `$list` (saved profiles) |
| `wpsp_linkedin_auth_scope` | The scopes asked for when connecting LinkedIn ([includes/Social/SocialProfile.php:1012](../../includes/Social/SocialProfile.php)). Free asks for member scopes only; Pro adds the Page scopes for the Page account type. | `$scope` (string), `$account_type` (`profile` / `page`), `$is_openid` (bool) |
| `wpsp_linkedin_pages` | The LinkedIn Pages offered after a LinkedIn connect ([includes/Social/SocialProfile.php:535](../../includes/Social/SocialProfile.php)). Free offers none; Pro fetches the member's Pages. | `[]`, `$access_token`, `$member` (the connected person) |
| `wpsp_linkedin_share_to_account` | Whether one LinkedIn account gets this post ([includes/Social/Linkedin.php:206](../../includes/Social/Linkedin.php)). Pro applies the post's custom Page pick here. | `true`, `$profile`, `$post_id` |
| `wpsp_elementor_selected_social_profiles` | The profile names saved from the Elementor schedule modal ([includes/Admin.php:1418](../../includes/Admin.php)). Pro adds the picked LinkedIn Pages. | `$selected` (array), `$args` (the posted form) |
| `wpsp_admin_bar_menu_posts` | The scheduled posts shown in the admin-bar menu ([includes/functions.php:58](../../includes/functions.php)). | `$result`, `$post_types` |
| `wpsp_calendar_events` | The Calendar's entries for one view ([includes/Admin/Calendar.php:465](../../includes/Admin/Calendar.php)). Free lists scheduled and published posts; Pro adds Republish and Advanced Schedule entries, built from the same query (post types, dates, taxonomy, author). | `$events` (array, each shaped like `get_post_data()`), `$query_args` (the `WP_Query` args) |
| `wpsp_calendar_post_status` | The status label on a Calendar entry ([includes/Admin/Calendar.php:550](../../includes/Admin/Calendar.php)). Free: Scheduled, Published or the WordPress status. Pro marks scheduled posts with an Advanced Schedule. | `$label`, `$post_id`, `$status` (WordPress status) |
| `wpsp_pre_eventDrop` | Short-circuits / customizes a Calendar drag-and-drop reschedule ([includes/Admin/Calendar.php:665](../../includes/Admin/Calendar.php)). Pro moves a republish date or a scheduled update here. | `null`, `$postid`, `$postdateformat`, `$postdate_gmt` |
| `wpsp_eventDrop_posts` | The post the Calendar's quick edit opens ([includes/Admin/Calendar.php:884](../../includes/Admin/Calendar.php)). Pro shows a republish date or a scheduled update. | `[$post]`, `$post_id` |
| `wpsp_calendar_delete_event` | Deleting an "Adv. Scheduled" Calendar entry ([includes/Admin/Calendar.php:919](../../includes/Admin/Calendar.php)). Pro clears the Advanced Schedule; unanswered, Free refuses and never trashes the post. | `null`, `$postId`, `$status` |
| `schedulepress_skip_no_conflict` | Whether to skip the "no-conflict" asset-loading guard ([includes/Admin/Settings/Assets.php:29](../../includes/Admin/Settings/Assets.php)). | `false` (bool) |

### JavaScript filters (`wp.hooks`)

The Settings app and the post panel read these through the shared `wp.hooks`
(dependency `wp-hooks`), so a separate script can answer them. Each handler
filter returns a function; Free passes its own rule as the default.

| Filter | Where | Free default | Args |
| --- | --- | --- | --- |
| `wpsp_social_profile_switch` | Switching a saved profile on or off in Settings ([helper.ts:644](../../includes/Admin/Settings/app/Settings/helper/helper.ts)). | One profile on per network (asks first); refuses LinkedIn Pages. | `{ platform, profiles, item, checked }` — the handler resolves to the new list or `null` |
| `wpsp_social_profile_add` | Adding a newly connected profile to a card ([helper.ts:657](../../includes/Admin/Settings/app/Settings/helper/helper.ts)). | Only on an empty network. | `{ platform, profiles, item }` — the handler returns the new list or `null` |
| `wpsp_social_profile_shared` | Whether a switched-on profile gets posts; drives the "Not shared" badge ([helper.ts:688](../../includes/Admin/Settings/app/Settings/helper/helper.ts)). | The first switched-on profile, never a LinkedIn Page. | `{ platform, profiles, item }` |
| `wpsp_social_account_types` | Account types offered when connecting a network ([helper.ts:665](../../includes/Admin/Settings/app/Settings/helper/helper.ts)). | LinkedIn: Profile only. | `options` (array), `{ platform }` |
| `wpsp_social_default_profiles` | Profiles a new post starts with in the post panel ([src/helper/helper.js:84](../../src/helper/helper.js)). | The first switched-on profile, never a LinkedIn Page. | `picked` (array), `{ platform, enabled }` |

The plugin also fires the shared WPDeveloper notice/insights hooks
(`wpdeveloper_*`, `wpins_*`) that the bundled notice library relies on — these are
infrastructure rather than a public extensibility surface.

## How Pro hooks in

`wp-scheduled-posts-pro` is a separate plugin. It does not fork the free code; it
integrates through:

- **The Post Panel seam** — `schedulepress_after_free_settings_save` (persist Pro
  post-panel fields) and `wpsp_pro_update_post` (reschedule Pro cron jobs).
- **The settings surface** — `wpsp_layout_tabs`, `wpsp_general_fields`,
  `wpsp_ai_fields`, `wpsp_schedule_hub_fields`, and `wpsp_settings_before_save` to
  add tabs/fields and persist their values into `wpsp_settings_v5`.
- **The social-share pipeline** — the `wpsp_publish_future_post` action and the
  `wpsp_social_share_*` / `wpsp_filter_social_content_tags` filters.
- **Profile rules** — Free shares to one profile per network and never to a
  LinkedIn Page. Pro widens that through `wpsp_social_share_profiles`,
  `wpsp_social_shareable_account`, `wpsp_social_can_add_profile`, the LinkedIn
  filters and the JavaScript filters above. The old
  `wpsp_social_profile_limit_checkpoint` gate is no longer read.
- **The Calendar** — `wpsp_calendar_events` and `wpsp_calendar_post_status` for
  Pro's entries and labels, `wpsp_pre_eventDrop` / `wpsp_eventDrop_posts` for
  dragging and quick-editing them, `wpsp_calendar_delete_event` for removing one.

When adding a Pro-facing feature, expose a hook here rather than adding Pro-only
branches to the free repo. See [../../CLAUDE.md](../../CLAUDE.md) ("Conventions worth
knowing").

## Source

- Grep the tree: `grep -rn "do_action(\|apply_filters(" includes/ | grep -v includes/Deps/`
- [rest-endpoints.md](rest-endpoints.md) — the REST routes that fire many of these hooks.
- [../../CLAUDE.md](../../CLAUDE.md)

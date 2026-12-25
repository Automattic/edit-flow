# Hooks

Every action and filter Edit Flow offers, module by module. For worked examples of the most common changes, see [Customizing Edit Flow](customizing.md). For who can do what by default, see [Capabilities](capabilities.md).

Add your callbacks in a small plugin, or in your theme's `functions.php` if you maintain the theme yourself. A module's hooks only run while that module is enabled under **Edit Flow → Features**, unless a hook's description says otherwise.

- [Plugin and modules](#plugin-and-modules)
- [Calendar](#calendar)
- [Custom statuses](#custom-statuses)
- [Dashboard widgets](#dashboard-widgets)
- [Editorial comments](#editorial-comments)
- [Editorial metadata](#editorial-metadata)
- [Notifications](#notifications)
- [Story Budget](#story-budget)
- [User groups](#user-groups)

## Plugin and modules

Edit Flow is a set of modules loaded by one core object. This part covers how to reach that object from your own code, the actions that mark each stage of loading, and the hooks in the code all modules share.

### Reaching Edit Flow from code

`EditFlow()` returns the single Edit Flow instance, an object of class `edit_flow`. The first call creates it, and Edit Flow makes that call itself on `plugins_loaded`. The same object is also available as `global $edit_flow`, which is set straight after the instance is created and kept for backward compatibility. Check that the plugin is active with `function_exists( 'EditFlow' )` before you use either.

Edit Flow creates its modules on `init` at priority 10. Before then the module properties below don't exist, so use them on `init` at a later priority, or in a callback on `ef_init`.

| Property | Module | Class |
|---|---|---|
| `EditFlow()->calendar` | Calendar | `EF_Calendar` |
| `EditFlow()->custom_status` | Custom Statuses | `EF_Custom_Status` |
| `EditFlow()->dashboard` | Dashboard Widgets | `EF_Dashboard` |
| `EditFlow()->editorial_comments` | Editorial Comments | `EF_Editorial_Comments` |
| `EditFlow()->editorial_metadata` | Editorial Metadata | `EF_Editorial_Metadata` |
| `EditFlow()->notifications` | Notifications | `EF_Notifications` |
| `EditFlow()->settings` | Settings | `EF_Settings` |
| `EditFlow()->story_budget` | Story Budget | `EF_Story_Budget` |
| `EditFlow()->user_groups` | User Groups | `EF_User_Groups` |

Every module object exists whether or not the module is enabled. To check, call `EditFlow()->custom_status->is_enabled()`, or `EditFlow()->helpers->module_enabled( 'custom_status' )` with the module's property name. Each module's settings, including whether it's enabled, are in `EditFlow()->modules->{name}->options`, for example `EditFlow()->modules->calendar->options`.

These public methods are the ones older recipes use:

- `EditFlow()->custom_status->is_whitelisted_page()` takes no arguments and returns `true` when the current admin screen is the post editor or the Posts list (`post.php`, `post-new.php` or `edit.php`) for a post type enabled for Custom Statuses, and the current user has that post type's `edit_posts` capability. Otherwise it returns `false`. It doesn't check whether the Custom Statuses module is enabled. Call it on admin hooks that run after WordPress knows the current post type, such as `admin_head` or `admin_enqueue_scripts`.
- `EditFlow()->user_groups->get_usergroups_for_user( $user_id_or_login, $ids_or_objects = 'ids' )` returns the user groups a user belongs to. Pass a user ID, or the login of an existing user. With `'ids'` it returns an array of term IDs as integers. With `'objects'` it returns user group objects, the same ones `ef_usergroup_object` filters. It returns an empty array if the user is in no group, and `false` if the site has no user groups at all, so use `?: array()` if you need an array. Only call it while the User Groups module is enabled.
- `EditFlow()->notifications->follow_post_usergroups( $post, $usergroups = 0, $append = true )` makes user groups follow a post, so their members get its notifications. `$post` is a post ID as an integer, or a `WP_Post`. `$usergroups` is a user group term ID or an array of them. With `$append` set to `true` the groups are added to those already following; with `false` they replace them. It returns nothing, doesn't check the current user's capabilities, and does nothing if the User Groups module is disabled.

### Loading

These actions fire in the order listed.

#### `editflow_after_setup_actions`

Action. Fires once, while the Edit Flow instance is being created on `plugins_loaded`, after Edit Flow has added its own `init` and `admin_init` callbacks. No modules are loaded yet, and `global $edit_flow` isn't set yet, so use the object passed to the callback. A theme's `functions.php` loads too late for this action; hook it from a plugin.

| Parameter | Type | Description |
|---|---|---|
| `$edit_flow` | `edit_flow` | The Edit Flow instance, passed by reference. |

#### `ef_module_registered`

Action. Fires once for each module as it registers itself, during `init` at priority 10. The built-in modules register in alphabetical order of their folder names. At this point the module's settings haven't been loaded, and its property on the Edit Flow object (for example `EditFlow()->calendar`) isn't set yet.

| Parameter | Type | Description |
|---|---|---|
| `$name` | `string` | The module's name, for example `'custom_status'` or `'user_groups'`. |

#### `ef_modules_loaded`

Action. Fires on `init` once every module object has been created and registered, before any module settings are loaded from the database. This action has no parameters.

#### `ef_module_options_loaded`

Action. Fires on `init` once every module's settings have been loaded and missing settings filled in with defaults, before the enabled modules start. Changes you make to `EditFlow()->modules->{name}->options` here apply for the rest of the request without being saved. This action has no parameters.

This turns off the Story Budget module in code, whatever its setting:

```php
add_action(
	'ef_module_options_loaded',
	function () {
		EditFlow()->modules->story_budget->options->enabled = 'off';
	}
);
```

The change isn't saved, so the **Edit Flow → Features** screen shows the module as off, and turning it on there has no effect while this code runs.

#### `ef_init`

Action. Fires on `init`, on every request, after every enabled module has started. Use it for code that relies on Edit Flow's modules being ready. This action has no parameters.

### Post types

#### `edit_flow_supported_module_post_types_args`

Filter. Decides which custom post types Edit Flow offers on each module's post type settings, and which ones a module can stay enabled for. Posts and Pages are always offered. Late on `init`, Edit Flow drops any post type that isn't in this list from each module's settings for the rest of the request. A post type in the list is turned on for a module if it declares support with `add_post_type_support()`, for example `add_post_type_support( 'book', 'ef_custom_statuses' )`.

| Parameter | Type | Description |
|---|---|---|
| `$args` | `array` | Arguments for `get_post_types()`. Default: `[ '_builtin' => false, 'public' => true ]`. |
| `$module` | `object\|null` | The module the post types are for. Edit Flow currently always passes `null`, so the filter applies to every module alike. |

Return: an array of `get_post_types()` arguments. Edit Flow asks for post type objects and uses each one's `label`.

### User lists

#### `ef_users_select_form_get_users_args`

Filter. Changes which users appear in the checklist of users: the Notifications box on the post edit screen, and the user list on the user group edit screen. Notifications applies it a second time, with the same defaults, to check the user IDs submitted when followers are saved, and drops any user who isn't in the result.

| Parameter | Type | Description |
|---|---|---|
| `$args` | `array` | Arguments for `get_users()`. Default: `[ 'capability' => 'publish_posts', 'fields' => [ 'ID', 'display_name', 'user_nicename', 'user_email' ], 'orderby' => 'display_name' ]`. |

Return: an array of `get_users()` arguments. Keep `ID`, `display_name` and `user_nicename` in `fields`, as the checklist uses them. Return the same arguments in every context, otherwise users shown in the Notifications box may be dropped when followers are saved.

#### `ef_user_subscribe_actions`

Action. Fires for each user in the checklist of users, inside the user's label and before their checkbox. Anything you print appears there. Notifications uses it to show a warning badge for users who won't receive notifications.

| Parameter | Type | Description |
|---|---|---|
| `$user_id` | `string\|int` | The user's ID. With the default `fields`, this is a numeric string. |
| `$checked` | `bool` | Whether the user is ticked: following the post, or a member of the user group. |

#### `ef_user_secondary_identifier`

Filter. Changes the text shown after each user's display name in the checklist of users. Since 0.10.0 the default is the user's nicename, so email addresses aren't shown.

| Parameter | Type | Description |
|---|---|---|
| `$identifier` | `string` | The text to show. Default: the user's `user_nicename`. |
| `$user` | `object` | The user, with the fields requested in `ef_users_select_form_get_users_args`. With the default fields this is a `stdClass` with `ID`, `display_name`, `user_nicename` and `user_email`. |

Return: a string. Edit Flow escapes it for output. Return `$user->user_email` to show email addresses, or an empty string to show nothing.

### Role capabilities

#### `ef_kill_add_caps_to_role`

Filter. Runs before Edit Flow adds one of its capabilities to a role. Edit Flow does this once per module, on the first admin page load after the module is installed, whether or not the module is enabled: `ef_view_calendar` and `ef_view_story_budget` go to Administrator, Editor, Author and Contributor, `edit_post_subscriptions` to Administrator, Editor and Author, and `edit_usergroups` to Administrator. Return `true` to stop Edit Flow changing roles, for example when you manage capabilities yourself. On WordPress VIP and WordPress.com, Edit Flow returns `true` and maps its capability filters to core capabilities instead.

| Parameter | Type | Description |
|---|---|---|
| `$kill` | `bool` | Whether to skip adding the capabilities. Default: `false`. |
| `$role` | `string` | The role name, for example `'editor'`. |
| `$caps` | `array` | The capability names about to be added. |

Return: a boolean. Returning `true` later doesn't remove capabilities already added; add the filter before the modules are first installed.

### Per-user settings

The Calendar and Story Budget read and save each user's screen settings and filters through two wrappers around user meta. The keys start with `ef_calendar_` or `ef_story_budget_`, and include `ef_calendar_ics_secret`, the secret in each user's iCal feed address. User meta is shared across a multisite network, so these filters can, for example, store the settings per site instead.

#### `ef_get_user_meta`

Filter. Runs before Edit Flow reads one of these user meta values. Return anything other than `null` to use that value instead of reading user meta.

| Parameter | Type | Description |
|---|---|---|
| `$value` | `mixed` | The value to use. Default: `null`, which means read user meta as usual. |
| `$user_id` | `int` | The user's ID. |
| `$key` | `string` | The meta key. |
| `$single` | `bool` | Whether a single value is wanted, as in `get_user_meta()`. |

Return: `null` to read user meta, or the value to use. If you handle `ef_calendar_ics_secret`, return the same secret that `ef_update_user_meta` stored, or iCal feed addresses stop working.

#### `ef_update_user_meta`

Filter. Runs before Edit Flow saves one of these user meta values. Return anything other than `null` to skip saving to user meta; Edit Flow returns your value to its caller.

| Parameter | Type | Description |
|---|---|---|
| `$result` | `mixed` | The result to return. Default: `null`, which means save to user meta as usual. |
| `$user_id` | `int` | The user's ID. |
| `$key` | `string` | The meta key. |
| `$value` | `mixed` | The value to save. |
| `$previous` | `mixed` | The previous value to replace, as in `update_user_meta()`. Default: `null`. |

Return: `null` to save to user meta, or the result to return in its place, usually `true`.

## Calendar

### Permissions

#### `ef_view_calendar_cap`

Filter. Sets the capability a user needs to use the calendar. It is checked when the module starts up for each request, when the Calendar menu item is added, when a user regenerates their own iCal feed secret, and when the iCal feed checks that the feed's user may still view the calendar. If the current user lacks the capability, none of the calendar's screens or AJAX handlers are registered for them, apart from the iCal feed handler.

| Parameter | Type | Description |
|---|---|---|
| `$cap` | `string` | Capability name. Default: `ef_view_calendar` |

Return: a capability name. Return the same value from every call; the four checks don't pass any context to tell them apart.

The first check runs on `init` at priority 10, so add your callback before then (from a plugin, or a theme's `functions.php`).

```php
add_filter( 'ef_view_calendar_cap', function () {
	return 'edit_posts';
} );
```

#### `ef_calendar_create_post_cap`

Filter. Sets the capability a user needs to create posts from the calendar. It controls whether the "+" quick-create form appears on each day and whether the quick-create AJAX request is allowed. It runs once per request, after the `ef_view_calendar_cap` check passes.

| Parameter | Type | Description |
|---|---|---|
| `$cap` | `string` | Capability name. Default: the `create_posts` capability of the post type chosen under "Post type to create directly from calendar" (`edit_posts` for posts, `edit_pages` for pages), or `edit_posts` if that post type isn't registered. |

Return: a capability name as a string. Since 0.11.2, anything else, such as `null` or an empty string, is ignored and the default is used; before that, it caused a fatal error.

### Date range and filters

#### `ef_calendar_total_weeks`

Filter. Sets how many weeks the calendar shows, or how many weeks of posts the iCal feed includes. It runs once per calendar page load and once per feed request.

| Parameter | Type | Description |
|---|---|---|
| `$total_weeks` | `int` | Number of weeks. On the calendar screen, the user's "Number of weeks" filter value (default `6`; values from the URL are limited to 1 to 12). In the iCal feed, `6`. |
| `$context` | `string` | `dashboard` for the calendar screen, `ics_subscription` for the iCal feed. |

Return: a positive integer. It sets the number of week rows on the calendar screen and the number of weeks the feed covers. The return value isn't limited to 12. On the calendar screen, the Previous and Next buttons still move by the user's own "Number of weeks" value, not by the filtered one.

#### `ef_calendar_filter_values`

Filter. Runs each time the calendar reads the current user's filter selections (status, post type, category, author, number of weeks, start date), after values from the URL have been sanitized and merged with the user's saved values. It runs twice on each calendar page load.

| Parameter | Type | Description |
|---|---|---|
| `$filters` | `array` | The filter values to use, with keys `post_status`, `cpt`, `cat`, `author`, `num_weeks` and `start_date`. `start_date` is a `Y-m-d` date already moved back to the start of its week. |
| `$old_filters` | `array` | The user's previously saved filter values, merged over the defaults, with the same keys. |

Return: an array with the same keys. It is saved to the user's meta as their filter selections, used to build the calendar query and start date, and passed to the calendar's React filter controls.

#### `ef_calendar_post_stati`

Filter. Sets the post statuses the calendar knows about. The list populates the status filter dropdown, validates the status filter value, sets the order of posts within each day, and defines which statuses the "Unpublished" filter option covers.

| Parameter | Type | Description |
|---|---|---|
| `$statuses` | `array` | Post status objects, as returned by `get_post_stati( array(), 'object' )`. Default: Edit Flow's custom statuses, plus `future` and `publish`, in the order WordPress registered them. |

Return: an array of post status objects, each with at least `name` and `label`. Posts within a day are sorted in the order of this array; posts with a status not in the list are shown after the rest.

#### `ef_calendar_dropdown_users_args`

Filter. Changes the `get_users()` arguments used to build the author filter dropdown on the calendar screen.

| Parameter | Type | Description |
|---|---|---|
| `$args` | `array` | `get_users()` arguments. Default: `array( 'orderby' => 'display_name', 'order' => 'ASC', 'blog_id' => get_current_blog_id() )` |

Return: an array of `get_users()` arguments. The calendar reads `ID` and `display_name` from each result, so don't set `fields` to a single field.

#### `ef_calendar_frontend_config`

Filter. Changes the configuration passed to the calendar's React header and filter controls. It runs when the calendar screen's scripts are enqueued, and the result is printed as the `EF_CALENDAR` JavaScript global.

| Parameter | Type | Description |
|---|---|---|
| `$config` | `array` | Keys: `POST_STATI` (status objects), `USERS` (arrays with `id` and `display_name`), `CATEGORIES` (category term objects), `POST_TYPES` (post type objects enabled for the calendar), `NUM_WEEKS` (`MAX` of `12` and `DEFAULT` of `6`), `BEGINNING_OF_WEEK` (`Y-m-d`), `FILTERS` (the user's filter values), `PAGE_URL` and `WP_VERSION`. |

Return: an array that can be encoded as JSON. The React controls read the keys listed above, so keep them.

### Query

#### `ef_calendar_posts_query_args`

Filter. Changes the `WP_Query` arguments used to fetch posts. The query runs once per week shown, both on the calendar screen and in the iCal feed.

| Parameter | Type | Description |
|---|---|---|
| `$args` | `array` | `WP_Query` arguments: `post_status`, `cat`, `author`, `post_type`, `posts_per_page` (default `200`) and a `date_query` covering one week. On the calendar screen, `post_status`, `cat`, `author` and `post_type` come from the user's filters. In the iCal feed, `post_status` and `author` are always `null` and only `cat` can be set from the feed URL. |
| `$context` | `string` | `dashboard` for the calendar screen, `ics_subscription` for the iCal feed. |

Return: an array of `WP_Query` arguments. In the iCal feed, if the feed's user can't `edit_others_posts`, `author` is set to that user after this filter runs, so the filter can't widen the feed to other authors' posts. On the calendar screen, posts from outside the week aren't shown in that week's row. In the iCal feed every returned post becomes an event, so widening `date_query` produces duplicate events.

```php
add_filter( 'ef_calendar_posts_query_args', function ( $args, $context ) {
	// Only put scheduled posts in the iCal feed.
	if ( 'ics_subscription' === $context ) {
		$args['post_status'] = 'future';
	}
	return $args;
}, 10, 2 );
```

#### `ef_show_scheduled_as_unpublished`

Filter. Decides whether the "Unpublished" status filter includes scheduled (`future`) posts. It only runs when a user picks "Unpublished" on the calendar screen. The Story Budget module applies the same filter.

| Parameter | Type | Description |
|---|---|---|
| `$show` | `bool` | Default: `false` |

Return: `true` to include scheduled posts in the "Unpublished" filter.

#### `ef_calendar_posts_for_week`

Filter. Changes the posts shown on a single day of the calendar screen, after they have been sorted by status. Despite its name, it runs once per day, and only for days that have at least one post. It doesn't affect the iCal feed.

| Parameter | Type | Description |
|---|---|---|
| `$posts` | `WP_Post[]` | The day's posts, in display order. |
| `$date` | `string` | The day, as `Y-m-d`. |

Return: an array of `WP_Post` objects to render for that day, in order.

### Calendar layout

#### `ef_calendar_weekend_days`

Filter. Sets which days of the week get the `weekend-day` class on the calendar screen.

| Parameter | Type | Description |
|---|---|---|
| `$days` | `string[]` | Three-letter English day abbreviations, as produced by `date( 'D' )`. Default: `array( 'Sat', 'Sun' )` |

Return: an array of three-letter English day abbreviations (`Mon` to `Sun`). These aren't translated.

#### `ef_calendar_table_classes`

Filter. Changes the CSS classes on the calendar's `<table>`.

| Parameter | Type | Description |
|---|---|---|
| `$classes` | `string[]` | Default: `one-week-showing`, `two-weeks-showing` or `three-weeks-showing` when that many weeks are shown, otherwise an empty array. |

Return: an array of class names. They are joined with spaces and escaped.

#### `ef_calendar_table_td_classes`

Filter. Changes the CSS classes on each day's table cell.

| Parameter | Type | Description |
|---|---|---|
| `$classes` | `string[]` | Always includes `day-unit`; also `weekend-day`, `today` and `last-day` where they apply. |
| `$date` | `string` | The day, as `Y-m-d`. |

Return: an array of class names. They are joined with spaces and escaped. The calendar's scripts rely on `day-unit` for dragging, inline edits and "Show more", so keep it.

#### `ef_calendar_max_visible_posts_per_date`

Filter. Sets how many posts a day shows before the rest are hidden behind a "Show more" link. Posts are only hidden when the calendar shows more than two weeks.

| Parameter | Type | Description |
|---|---|---|
| `$max` | `int` | Default: `4` |

Return: an integer. Positions count from zero, so with the default of `4` the fifth and later posts of a day get the `hidden` class.

### Post items

#### `ef_pre_calendar_single_date_item_html`

Filter. Short-circuits the HTML for a single post on the calendar screen. It runs for each post before the default list item is built.

| Parameter | Type | Description |
|---|---|---|
| `$html` | `string` | Default: `''` |
| `$calendar` | `EF_Calendar` | The calendar module instance. |
| `$index` | `int` | The post's position in the day's list, starting at `0`. |
| `$post` | `WP_Post` | The post. |
| `$date` | `string` | The day, as `Y-m-d`. |

Return: a non-empty string to replace the default `<li>` for this post, or an empty value to keep the default. The string is printed without escaping, so escape it yourself. A replaced item doesn't count towards the "Show more" link. The item returned after quick-creating a post doesn't go through this filter.

#### `ef_calendar_table_td_li_classes`

Filter. Changes the CSS classes on a post's `<li>` in the calendar. It runs for every post item, including the one returned after quick-creating a post.

| Parameter | Type | Description |
|---|---|---|
| `$classes` | `string[]` | Always includes `day-item` and `custom-status-{status}`. Also `sortable` if the user can drag the post, `is-published` for published and private posts, and `hidden` if the post is past the visible limit. |
| `$date` | `string` | The day, as `Y-m-d`. |
| `$post_id` | `int` | The post ID. |

Return: an array of class names. They are joined with spaces and escaped. Removing `sortable` stops the post from being dragged. The server still checks permissions on every move, so adding `sortable` doesn't let a user move a post they can't edit.

#### `ef_calendar_item_html`

Action. Fires inside each post's always-visible area on the calendar screen, after the status and title. Print any extra markup you want shown on the item.

| Parameter | Type | Description |
|---|---|---|
| `$post_id` | `int` | The post ID. |

#### `ef_calendar_item_additional_html`

Action. Fires at the end of the details table in each post's pop-up, after the information fields. The output goes inside a `<table>`, so print `<tr>` rows.

| Parameter | Type | Description |
|---|---|---|
| `$post_id` | `int` | The post ID. |

#### `ef_calendar_item_actions`

Filter. Changes the action links at the bottom of each post's pop-up on the calendar screen.

| Parameter | Type | Description |
|---|---|---|
| `$actions` | `array` | Link HTML keyed by CSS class. If the user can modify the post: `edit`, `trash`, `view` (a preview link for unpublished posts) and `save hidden` (the Save link for inline edits). Otherwise an empty array. |
| `$post_id` | `int` | The post ID. |

Return: an array of link HTML keyed by class name. Each link is printed without escaping inside a `<span>` with the key as its class, so escape the link yourself. `save hidden` is printed separately and shown only while a field is being edited; removing it stops inline edits from being saved. The Notifications module uses this filter to add a Follow link.

#### `ef_calendar_item_information_fields`

Filter. Changes the details shown for each post: the rows in the calendar pop-up, and the `DESCRIPTION` of each event in the iCal feed. The Editorial Metadata module uses it to add its visible fields. On the calendar screen it runs twice per post.

| Parameter | Type | Description |
|---|---|---|
| `$fields` | `array` | Fields keyed by name. Each field is an array with `label` and `value`, and optionally `type` and `editable`. Default keys: `author`; `post_type` when the calendar shows more than one post type; `post_date` for scheduled, published and private posts; and `tax_{taxonomy}` for each public taxonomy with terms on the post. |
| `$post_id` | `int` | The post ID. |

Return: an array of fields in the same shape. `label` and `value` must be strings; they are escaped as plain text, so HTML won't render. Only set `editable` on a field whose `type` the calendar can save (non-hierarchical taxonomies and Editorial Metadata fields). Fields with an empty `value` are hidden by default; see the next two hooks.

#### `ef_calendar_hide_empty_item_information_fields`

Filter. Decides whether fields with an empty value are left out of a post's details. It runs once for each field of each post.

| Parameter | Type | Description |
|---|---|---|
| `$hide` | `bool` | Default: `true` |
| `$post_id` | `int` | The post ID. |

Return: `false` to keep empty fields, shown as "None" on the calendar screen. A value is empty if PHP's `empty()` says so, which includes `'0'`.

#### `ef_calendar_hide_{$field}_item_information_field`

Filter. Hides one named field from a post's details, on the calendar screen and in the iCal feed. `{$field}` is the field's key: `author`, `post_type`, `post_date`, `tax_{taxonomy}` (for example `tax_post_tag` or `tax_category`), `editorial-metadata-{term slug}` for Editorial Metadata fields, or any key you add through `ef_calendar_item_information_fields`. It isn't called for a field already hidden for being empty.

| Parameter | Type | Description |
|---|---|---|
| `$hide` | `bool` | Default: `false` |
| `$post_id` | `int` | The post ID. |

Return: `true` to hide the field for this post.

```php
add_filter( 'ef_calendar_hide_author_item_information_field', '__return_true' );
```

### Drag and drop and quick create

#### `ef_calendar_allow_ajax_to_set_timestamp`

Filter. Decides whether the calendar may give a post a fixed publish time. By default a post with a floating date ("publish immediately") keeps that floating date when it is dragged to another day, and posts created from the calendar get a floating date. Returning `true` sets the post's GMT date in both cases, which fixes its publish time. Posts that already have a fixed publish time, such as scheduled posts, always keep it in step with the new date when dragged, whatever this filter returns.

| Parameter | Type | Description |
|---|---|---|
| `$allow` | `bool` | Default: `false` |

Return: `true` to set the publish timestamp when posts are dragged or created on the calendar.

### iCal feed

#### `ef_calendar_ics_subscription_start_date`

Filter. Sets the first day the iCal feed covers. The feed runs from this date for the number of weeks set by `ef_calendar_total_weeks` (default `6`), so posts before it aren't in the feed.

| Parameter | Type | Description |
|---|---|---|
| `$start_date` | `string` | Default: the start of the current week, as `Y-m-d`, using the site's "Week Starts On" setting. |

Return: a date string `strtotime()` can parse. It is moved back to the start of its week before the query runs.

#### `ef_calendar_filter_names`

Filter. Sets which query string parameters the iCal feed reads from its URL to narrow the posts it includes. The calendar screen doesn't use it.

| Parameter | Type | Description |
|---|---|---|
| `$names` | `array` | Default: `array( 'post_status' => 'post_status', 'cat' => 'cat', 'author' => 'author', 'type' => 'cpt' )`. The values are the parameter names. |

Return: an array of parameter names. The feed always ignores `post_status` and `author`, and it ignores any name it has no sanitizer for, so this filter can remove parameters but can't add new ones.

## Custom statuses

Custom Statuses replaces WordPress's Draft and Pending Review with your own statuses, stored as terms in the `post_status` taxonomy and registered as post statuses.

### Status list

#### `ef_custom_status_list`

Filter. Changes the custom statuses offered in the status dropdown. It runs in two places:

- In the block editor, when its scripts load. The result is the list the editor's status control offers.
- In the classic editor and on the Posts screen, when the admin page header prints. The result becomes the custom statuses in the status dropdown, and in Quick Edit and Bulk Edit on the Posts screen. Published, Privately Published and Scheduled are added after the filter runs, so you can't remove them here.

It only changes what the dropdown offers. Edit Flow doesn't check the list when a post is saved, and the calendar, story budget and other screens still list every status.

| Parameter | Type | Description |
|---|---|---|
| `$custom_statuses` | `array` | Status objects in their saved order. Each is a copy of the status term with `name`, `slug`, `description`, `position` and the other term fields. Default: every custom status. Since 0.11.2, terms whose slug matches one of WordPress's own statuses, such as `publish` or `future`, are left out. |
| `$post` | `WP_Post\|null` | In the editors, the post being edited. On the Posts screen it's whichever post WordPress set up first for the list, or `null`, so don't rely on it there. |

Return: an array of status objects. The block editor uses `name` and `slug`; the classic editor also uses `description`. Keys don't matter, as Edit Flow re-indexes the array.

### Previews

#### `ef_preview_template_post_name`

Filter. Custom statuses leave a post's slug empty until it's published, so templates that depend on the slug, such as `page-{slug}.php` or `single-{post_type}-{slug}.php`, aren't picked when the post is previewed. Since 0.11.0, when a single post in a custom status with an empty slug and a title is viewed, Edit Flow sets a slug on the post in memory, for that request only, so the template hierarchy can find those templates. Nothing is saved.

| Parameter | Type | Description |
|---|---|---|
| `$post_name` | `string` | The slug to use. Default: the post title run through `sanitize_title()`. |
| `$post` | `WP_Post` | The post being viewed. |

Return: the slug as a string. Return an empty string to leave the slug empty for this post.

## Dashboard widgets

The Dashboard Widgets module adds an Unpublished Content widget per post type, a Notepad widget and a Posts I'm Following widget to the WordPress dashboard. Each widget can be turned on or off in the module's settings. Posts I'm Following also needs the Notifications module.

### Unpublished Content widgets

#### `ef_dashboard_psw_post_types`

Filter. Sets which post types get an Unpublished Content widget. It runs on `wp_dashboard_setup`, for users with `edit_posts`, when the widget is turned on.

| Parameter | Type | Description |
|---|---|---|
| `$post_types` | `array` | Post type name => label. Default: `post`, `page`, and every public custom post type. |

Return: an array keyed by post type name. One widget is added for each key, in order; the values aren't used. Each key must be a registered post type. Return an empty array to show no Unpublished Content widgets.

#### `ef_dashboard_psw_title`

Filter. Changes the title of an Unpublished Content widget.

| Parameter | Type | Description |
|---|---|---|
| `$title` | `string` | Widget title. Default: `'Unpublished Content'` for posts, `'Unpublished Content: {plural post type name}'` for other post types. |
| `$post_type` | `string` | The post type name. |

Return: the title. WordPress prints dashboard widget titles as HTML without escaping, so escape any text you add.

#### `ef_dashboard_post_status_widget_statuses`

Filter. Sets the statuses counted in an Unpublished Content widget. It runs each time a widget is displayed, once per post type.

| Parameter | Type | Description |
|---|---|---|
| `$statuses` | `object[]` | Status objects with `name`, `slug` and `description`. Default: Edit Flow's statuses (custom statuses when that module is on, otherwise Draft and Pending Review), plus Scheduled. |

Return: an array of status objects. Each needs `slug` (a registered post status) and `name` (the label). The widget shows a linked count per status, in array order. The filter doesn't receive the post type, so the same list applies to every widget.

### Notepad widget

#### `ef_dashboard_notepad_edit_cap`

Filter. Sets the capability needed to write the shared dashboard notepad. Users who can see dashboard widgets but lack this capability see the note read-only.

| Parameter | Type | Description |
|---|---|---|
| `$cap` | `string` | Capability name. Default: `'edit_others_posts'` |

Return: a capability name. It decides who gets the editable form and who can save a note.

Since 0.11.2, the filter runs before the `dashboard-note` post type is registered, and every capability of that post type (creating, editing, publishing, reading private and deleting notes) resolves to the returned value. One setting now controls who manages notes, wherever the request comes from. The widget also shows the newest note whose author holds this capability, so notes written by users who don't hold it aren't shown.

The filter runs while Edit Flow sets up its modules on `init`, and only when the Notepad widget is on. Add your callback before then.

```php
add_filter( 'ef_dashboard_notepad_edit_cap', function () {
	return 'publish_posts';
} );
```

## Editorial comments

Editorial comments are private comments on a post, shown in the Editorial Comments box on the post edit screen. They're stored as comments of type `editorial-comment` with `comment_approved` set to `editorial-comment`, which keeps them out of the normal comment lists. Comments are added through the `editflow_ajax_insert_comment` admin-ajax action.

### Adding a comment

#### `ef_pre_insert_editorial_comment`

Filter. Runs when someone submits an editorial comment, after Edit Flow has checked the request and built the comment data, just before the comment is saved with `wp_insert_comment()`.

| Parameter | Type | Description |
|---|---|---|
| `$data` | `array` | The comment data. Default: `comment_post_ID`, the current user's name, email and URL as `comment_author`, `comment_author_email` and `comment_author_url`, `comment_content` limited to links, `b`, `i`, `strong`, `em`, `u`, `del`, `blockquote`, `sub` and `sup`, `comment_type` and `comment_approved` both `'editorial-comment'`, `comment_parent`, `user_id`, `comment_author_IP`, `comment_agent`, and `comment_date` and `comment_date_gmt`, both set to the site's local time. |

Return: an array of comment data for `wp_insert_comment()`. Edit Flow doesn't sanitize it again, so sanitize anything you add or change. Keep `comment_type` and `comment_approved` as they are, or the comment won't show in the Editorial Comments box.

#### `ef_post_insert_editorial_comment`

Action. Fires after an editorial comment is saved, and after the list of people notified has been stored with it. Notifications uses this action to send its emails. It runs inside an admin-ajax request, so don't print anything.

| Parameter | Type | Description |
|---|---|---|
| `$comment` | `WP_Comment` | The new comment. |

### Display

#### `ef_editorial_comments_show_notified_users`

Filter. Decides whether each editorial comment records and shows who was notified about it, as a "Notified:" line under the comment. It only applies while the Notifications module is enabled. It runs in two places: when a comment is saved, to decide whether to store the list, and when each comment is shown, to decide whether to show it. Returning `false` doesn't stop notifications being sent.

This filter has no parameters other than the value being filtered.

| Parameter | Type | Description |
|---|---|---|
| `$show` | `bool` | Whether to record and show who was notified. Default: `true`. |

Return: a boolean. Return the same value in both places. If you return `false` when saving, later comments have no list to show.

#### `ef_editorial_comment_show_email_link`

Filter. Decides whether a comment author's name links to their email address. Since 0.10.0, email addresses are hidden by default.

| Parameter | Type | Description |
|---|---|---|
| `$show_email` | `bool` | Whether to link to the author's email address. Default: `false`. |
| `$user_id` | `string` | The comment author's user ID, as a numeric string. |

Return: a boolean. Returning `true` doesn't work correctly at present: the email link is printed above the comment, and the author's name is left out of the heading.

## Editorial metadata

Editorial Metadata adds fields to posts, such as a due date or an assignment, shown in the Editorial Metadata box on the post edit screen. Each field is a term in the `ef_editorial_meta` taxonomy, and each post's values are stored as post meta.

### Fields

#### `ef_editorial_metadata_term_order`

Filter. Changes the order in which Edit Flow fetches the fields. Fields are then sorted by the position set by dragging them on the settings screen, so this order only affects fields with no position or with the same position as another field, which go at the end. Edit Flow keeps the field list for the rest of the request, so add your callback before `init`.

| Parameter | Type | Description |
|---|---|---|
| `$orderby` | `string` | The `orderby` value for `get_terms()`. Default: `'name'`. |

Return: an `orderby` value that `get_terms()` accepts, such as `'name'`, `'slug'` or `'term_id'`.

### Post edit screen

#### `ef_editorial_metadata_user_dropdown_args`

Filter. Changes the user dropdown shown for each User field in the Editorial Metadata box. It receives no field object, so check `$args['name']`, the field's meta key, to change one field only.

| Parameter | Type | Description |
|---|---|---|
| `$args` | `array` | Arguments for `wp_dropdown_users()`. Default: `[ 'show_option_all' => '-- Select a user --', 'name' => $meta_key, 'selected' => $current_value ]`, which lists every user on the site. |

Return: an array of `wp_dropdown_users()` arguments. Keep `name` unchanged, or the value won't be saved from the classic editor.

This limits every User field to users who can edit posts, and keeps a user who was chosen earlier in the list even if they no longer qualify:

```php
add_filter(
	'ef_editorial_metadata_user_dropdown_args',
	function ( $args ) {
		$args['capability']       = 'edit_posts';
		$args['include_selected'] = true;
		return $args;
	}
);
```

#### `ef_editorial_metadata_field_updated`

Action. Fires for each field when the Editorial Metadata box is submitted with a post: on save in the classic editor, and in the block editor when it saves the post's meta boxes. It fires for every field, whether or not its value changed, after Edit Flow has saved or deleted the value. It doesn't fire when values are written another way, such as a REST API request from another client, `update_post_meta()` or WP-CLI.

| Parameter | Type | Description |
|---|---|---|
| `$key` | `string` | The field's meta key, for example `_ef_editorial_meta_date_first-draft-date`. |
| `$value` | `string` | The value Edit Flow saved, as a string: a Unix timestamp for dates, a whole number for numbers, otherwise the submitted text with tags removed. When the field was cleared and its meta deleted, it's the submitted empty value, usually an empty string. The stored value can still differ, as the field's registered sanitizing runs when it's saved. |
| `$post_id` | `int` | The post's ID. |
| `$type` | `string` | The field type: `checkbox`, `date`, `location`, `number`, `paragraph`, `text` or `user`. |

### Posts screen

#### `ef_editorial_metadata_manage_posts_css_rules`

Filter. Changes the CSS Edit Flow adds to the Posts screen to size its columns, when at least one field is set to show there.

| Parameter | Type | Description |
|---|---|---|
| `$css_rules` | `array` | CSS selectors mapped to arrays of declarations. Default: a minimum width of `7em` for the Author, Tags and Categories columns, and a minimum width for each field's column: `6em` for checkbox, number and date fields, `7em` for location, text and user fields, and `8em` for paragraph fields. |

Return: an array in the same shape. Edit Flow strips HTML tags from selectors and declarations before printing them.

### REST API

Edit Flow registers each field's post meta so the block editor can save it through the REST API. For each field, and each post type the module is enabled for, it calls `register_post_meta()` with:

- The meta key `_ef_editorial_meta_{type}_{slug}`. The default fields use `_ef_editorial_meta_date_first-draft-date`, `_ef_editorial_meta_paragraph_assignment`, `_ef_editorial_meta_checkbox_needs-photo` and `_ef_editorial_meta_number_word-count`.
- `show_in_rest` set to `true`, `single` set to `true` and `type` set to `string`.
- A sanitize callback for the field type. Paragraph fields keep line breaks; text and location fields are single lines. Since 0.11.2, checkbox fields are saved as `'1'` or `'0'`, date fields as a Unix timestamp, number fields as an integer, and user fields as the ID of an existing user, with any other value saved as an empty string. In 0.11.1 those types were only sanitized as text.
- An `auth_callback` that allows writes from users who can `edit_post` the post.

The values appear in the `meta` field of post responses. WordPress only includes `meta` for post types that support `custom-fields`. Because `show_in_rest` would let anyone who can read a post read its values, Edit Flow removes every field's key from `meta` in each post's response, on single and collection requests, unless the current user can `edit_post` that post. Anonymous visitors to a published post see none of them.

Fields are registered on `init`, so a field added on the settings screen is available over REST from the next request.

## Notifications

The Notifications module sends an email to everyone following a post when its status changes or someone adds an editorial comment. It can also post the same events to a webhook. The hooks below only run while the Notifications module is enabled, and only for the post types selected on its settings screen (except where noted).

### Turning notifications off

#### `ef_notification_status_change`

Filter. Runs on every post status transition, before Edit Flow checks whether the post type has notifications enabled. Return a falsy value to stop the status-change email and webhook for this transition.

| Parameter | Type | Description |
|---|---|---|
| `$new_status` | `string` | The post's new status. This is also the value being filtered. Default: the new status slug, which is always truthy. |
| `$old_status` | `string` | The post's previous status. |
| `$post` | `WP_Post` | The post that changed status. |

Return: any falsy value (for example `false`) cancels the notification. Any truthy value lets it continue. Edit Flow only checks whether the value is truthy; it doesn't use the returned value as a status.

#### `ef_notification_{$post_type}_status_change`

Filter. The same kill switch for a single post type, where `{$post_type}` is the post type slug: `ef_notification_post_status_change`, `ef_notification_page_status_change` and so on. It runs straight after `ef_notification_status_change`, and only if that filter returned a truthy value.

| Parameter | Type | Description |
|---|---|---|
| `$new_status` | `string` | The post's new status. Also the value being filtered. Default: the new status slug. |
| `$old_status` | `string` | The post's previous status. |
| `$post` | `WP_Post` | The post that changed status. |

Return: any falsy value cancels the notification for this post type. For example, `add_filter( 'ef_notification_page_status_change', '__return_false' );` stops status-change notifications for pages but keeps them for posts.

#### `ef_notification_ignored_statuses`

Filter. Runs after the two kill switches and the post type check. If the post's new status is in the returned list, no status-change notification is sent.

| Parameter | Type | Description |
|---|---|---|
| `$ignored_statuses` | `array` | Status slugs that don't trigger a notification. Default: `[ $old_status, 'inherit', 'auto-draft' ]`, so saving a post without changing its status sends nothing, and neither do revisions or auto-drafts. |
| `$post_type` | `string` | The post type slug. |

Return: an array of status slugs. If you remove the old status from the list, every save sends a notification, even when the status stays the same.

#### `ef_notification_editorial_comment`

Filter. Runs when an editorial comment is added to a post of a supported post type, before anything else happens. Return a falsy value to stop everything this module does for the comment: auto-subscribing the commenter and the post author, the email and the webhook.

| Parameter | Type | Description |
|---|---|---|
| `$comment` | `WP_Comment` | The new editorial comment. This is also the value being filtered. Default: the comment object, which is truthy. |
| `$post` | `WP_Post` | The post the comment belongs to. |

Return: any falsy value cancels the notification. Edit Flow only checks whether the value is truthy; it keeps using the original comment, not the returned value.

### Who gets notified

The recipient list for a notification is built from:

1. The site's administration email address, if "Always notify blog admin" is enabled on the Notifications settings screen.
2. Users following the post who are members of the current site and pass `ef_notification_user_can_be_notified`.
3. Members of user groups following the post who pass `ef_notification_user_can_be_notified`, when the User Groups module is enabled.

Duplicate and empty addresses are removed, then the person who made the change is removed unless `ef_notification_email_current_user` says otherwise. Each recipient gets their own email. The recipient list doesn't affect the webhook.

#### `ef_notification_recipients`

Filter. Runs once per notification, after the list above is built and the person who made the change has been removed. Use it to add or remove addresses.

| Parameter | Type | Description |
|---|---|---|
| `$recipients` | `array` | Recipient email addresses. Keys may not be sequential. |
| `$post` | `WP_Post` | The post the notification is about. |
| `$return_string` | `bool` | Whether the list is converted to a comma-separated string after the filter. Edit Flow always passes `true`. |

Return: an array of email addresses (a comma-separated string also works). Edit Flow sends one email to each address.

#### `ef_notification_user_can_be_notified`

Filter. Decides whether a following user, or a member of a following user group, receives notifications about a post. It also decides whether the "No Access" badge appears next to a user in the post's Notifications box. It doesn't apply to the site administration address.

| Parameter | Type | Description |
|---|---|---|
| `$can_be_notified` | `bool` | Whether the user can be notified. Default: `true` if the user is a member of the current site and can edit the post, otherwise `false`. |
| `$user` | `WP_User\|false` | The user, or `false` if the user couldn't be found. |
| `$post_id` | `int` | The post the user would be notified about. |

Return: a boolean (the value is cast to `bool`). `false` removes the user from the recipients.

#### `ef_notification_email_current_user`

Filter. By default the person who changed the status or wrote the comment isn't emailed about their own action. Return `true` to email them too. It runs once for each address in the recipient list, and it also covers the site administration address when that matches the current user's email.

| Parameter | Type | Description |
|---|---|---|
| `$email_current_user` | `bool` | Whether to keep the current user in the recipient list. Default: `false`. |

Return: a boolean. Edit Flow compares the value strictly with `false`, so return `false` to keep the default. Any other value, including `null`, `0` or an empty string, keeps the current user in the list.

### Auto-subscription

Edit Flow adds people to a post's followers automatically in two places: when the post's followers are saved from its Notifications box, and when someone adds an editorial comment. Both filters below receive a `$context` argument so you can tell these apart.

#### `ef_notification_auto_subscribe_post_author`

Filter. Decides whether the post author is subscribed to the post automatically. It's called in four places:

- When the followers are saved, either when the post is saved with the Notifications box or when a user is ticked or unticked in that box. Context `'subscription_action'`. If the value is truthy, the author is added to the followers. The saved list replaces the old one, so the author is added back on every save.
- When an editorial comment is added. Context `'comment'`. If the value is truthy, the author is added to the existing followers.
- When the post edit screen loads. Context `'subscription_action'`. The value tells the Notifications box script whether to show the "Auto-subscribed" badge on the author after a change.
- When each user row in the Notifications box is shown. Context `'subscription_action'`. The value decides whether the author's row shows the "Auto-subscribed" badge.

| Parameter | Type | Description |
|---|---|---|
| `$auto_subscribe` | `bool` | Whether to subscribe the post author. Default: `true`. |
| `$context` | `string` | `'subscription_action'` or `'comment'`, as listed above. |

Return: a boolean. For the badges to match what's saved, return the same value every time the context is `'subscription_action'`.

```php
// Subscribe the author when followers are saved, but not when someone comments.
add_filter(
	'ef_notification_auto_subscribe_post_author',
	function ( $auto_subscribe, $context ) {
		return 'comment' === $context ? false : $auto_subscribe;
	},
	10,
	2
);
```

#### `ef_notification_auto_subscribe_current_user`

Filter. Decides whether the logged-in user is subscribed to the post automatically. It's called in two places:

- When the followers are saved. Context `'subscription_action'`. If the value is truthy, the current user is added to the followers.
- When the current user adds an editorial comment. Context `'comment'`. If the value is truthy, the commenter is added to the existing followers.

| Parameter | Type | Description |
|---|---|---|
| `$auto_subscribe` | `bool` | Whether to subscribe the current user. Default: `true`. |
| `$context` | `string` | `'subscription_action'` or `'comment'`. |

Return: a boolean.

When someone ticks or unticks a user in the Notifications box, the change is saved straight away in a separate request. For that request only, Edit Flow adds `__return_false` to this filter at priority `PHP_INT_MAX`, so the person making the change isn't subscribed again after unticking themselves. Your own callbacks can't override that, because they run earlier. When the whole post is saved with the Notifications box, the filter runs without that override.

### Email content

Notification emails are plain text. People are identified by display name only; the emails don't include anyone's email address.

A status-change email has the subject `[Site name] {Post type} Published: "{Title}"`, where the middle part depends on the change: `New {Post type} Created`, `Trashed`, `Restored (from Trash)`, `Scheduled`, `Published`, `Unpublished`, or `Status Changed for` for any other change. The body contains:

- A line saying what happened to the post (with its ID and title) and the display name of the person who did it. Scheduled posts also show the publish date.
- The date and time the email was prepared, followed by the old and new status labels, for example `Draft => Pending`.
- The post's title and its author's display name.
- Links to add an editorial comment, edit the post and view it (a preview link until the post is published).
- A footer explaining that the recipient is subscribed to the post, when the email was sent, and the site name, home URL and admin URL.

An editorial-comment email has the subject `[Site name] New Editorial Comment: "{Title}"`. The body contains the commenter's display name, the date and time, and the comment text. If the commenter's screen listed who would be notified, the list of display names and user group names follows. Then come links to reply, add an editorial comment, edit and view the post, a link to all editorial comments on the post, and the same footer.

The three filters below run once per notification, before the emails are sent or scheduled. They run even when there are no recipients.

#### `ef_notification_send_email_subject`

Filter. Changes the subject line of a notification email.

| Parameter | Type | Description |
|---|---|---|
| `$subject` | `string` | The subject line, as described above. |
| `$action` | `string` | `'status-change'` or `'comment'`. |
| `$post` | `WP_Post` | The post the notification is about. |

Return: the subject as a string. It's passed to `wp_mail()`.

#### `ef_notification_send_email_message`

Filter. Changes the body of a notification email.

| Parameter | Type | Description |
|---|---|---|
| `$message` | `string` | The plain-text body, as described above, with `\r\n` line endings. |
| `$action` | `string` | `'status-change'` or `'comment'`. |
| `$post` | `WP_Post` | The post the notification is about. |

Return: the body as a string. It's passed to `wp_mail()`. If you return HTML, also set a `Content-Type: text/html` header with `ef_notification_send_email_message_headers`.

#### `ef_notification_send_email_message_headers`

Filter. Adds headers to notification emails, such as `From`, `Reply-To` or `Content-Type`.

| Parameter | Type | Description |
|---|---|---|
| `$message_headers` | `string` | The email headers. Default: `''` (no extra headers). |
| `$action` | `string` | `'status-change'` or `'comment'`. |
| `$post` | `WP_Post` | The post the notification is about. |

Return: headers in any form `wp_mail()` accepts, a string or an array of header lines.

### Constants

**`EF_NOTIFICATION_USE_CRON`**

Default: `false`. Emails are sent with `wp_mail()` during the request that changed the post or added the comment, one recipient at a time.

When `true`, Edit Flow schedules each email as a single WP-Cron event instead, which keeps a large recipient list from slowing down saving a post. The first email is scheduled for the current time and each one after it a second later. They go out the next time cron runs, so the site needs WP-Cron or a system cron job running. The subject, body and headers are filtered before scheduling.

Each event uses the action hook `ef_send_scheduled_email` with four arguments: the recipient address, subject, message and headers. Edit Flow's own callback passes them to `wp_mail()`.

Define the constant in `wp-config.php`, above the line that says to stop editing. It must be defined before Edit Flow loads, because Edit Flow sets it to `false` if it isn't already defined.

```php
define( 'EF_NOTIFICATION_USE_CRON', true );
```

### Webhooks

To send notifications to a webhook, such as a Slack incoming webhook, go to the Notifications settings screen, set "Send to Webhook" to Enabled and enter a "Webhook URL". If WordPress's URL sanitizing would change the URL, it's saved as empty and nothing is sent.

Every status-change and editorial-comment notification is posted to the webhook as well as emailed. The webhook ignores followers and user groups: it receives every notification that passes the filters above, even if no one is following the post.

Edit Flow sends a `POST` request with a `Content-Type: application/json` header. The body is a JSON object with a single `text` key. The text uses Slack's message formatting (`*bold*` and `<url|link text>`):

- Status change: `*{Display name}* changed the status of *{Post type} #{ID} - <{edit link}|{Title}>* from *{Old status}* to *{New status}*`
- Editorial comment: `*{Display name}* left a comment on *{Post type} #{ID} - <{edit link}|{Title}>*`, then a blank line and the comment text.

The request uses `wp_safe_remote_post()`, which refuses URLs that resolve to private, loopback or link-local addresses. To send to an internal host, allow it with WordPress's `http_request_host_is_external` filter. A failed request never stops the post from saving or the comment from being added.

#### `ef_notification_send_to_webhook_payload`

Filter. Changes the data sent to the webhook. Use it to add fields your service supports, or to reshape the payload for a service that expects a different format.

| Parameter | Type | Description |
|---|---|---|
| `$payload` | `array` | The data to send. Default: `[ 'text' => $message ]`, with the message described above. |
| `$action` | `string` | `'status-change'` or `'comment'`. |
| `$user` | `WP_User` | The user who made the change or wrote the comment. |
| `$post` | `WP_Post\|WP_Comment` | The post for `'status-change'`, or the editorial comment for `'comment'`. |

Return: a value that can be encoded as JSON, usually an array. Edit Flow encodes it with `wp_json_encode()` and sends it as the request body.

#### `ef_notification_webhook_failed`

Action. Fires when the webhook request fails, for example when the host can't be reached, the request times out or the URL is refused. Since 0.11.2, it also fires when the webhook answers with a status outside the 2xx range, such as 403 from a revoked Slack webhook or 500. The error code is then `ef_webhook_http_error`, and the error data's `response` key holds the HTTP response.

| Parameter | Type | Description |
|---|---|---|
| `$response` | `WP_Error` | The error returned by the request, or an `ef_webhook_http_error` error for an HTTP error status. |
| `$action` | `string` | `'status-change'` or `'comment'`. |
| `$user` | `WP_User` | The user who made the change or wrote the comment. |
| `$post` | `WP_Post\|WP_Comment` | The post for `'status-change'`, or the editorial comment for `'comment'`. |

```php
// Send a service that expects a "content" key, and log failures.
add_filter(
	'ef_notification_send_to_webhook_payload',
	function ( $payload ) {
		return [ 'content' => $payload['text'] ];
	}
);

add_action(
	'ef_notification_webhook_failed',
	function ( $error, $action ) {
		error_log( sprintf( 'Edit Flow %s webhook failed: %s', $action, $error->get_error_message() ) );
	},
	10,
	2
);
```

### Following posts

#### `ef_edit_post_subscriptions_cap`

Filter. Changes the capability a user needs to manage who follows a post (see Capabilities below). It's applied once when the module starts up on `init`, so add your callback before then, for example in a plugin or your theme's `functions.php`. Edit Flow's helper files for WordPress VIP and WordPress.com, which those platforms load, change it to `edit_others_posts`.

| Parameter | Type | Description |
|---|---|---|
| `$cap` | `string` | The capability name. Default: `'edit_post_subscriptions'`. |

Return: a capability name as a string.

The users listed in the Notifications box, and the users who can be saved as followers, come from [`ef_users_select_form_get_users_args`](#ef_users_select_form_get_users_args).

#### `ef_notifications_show_follow_link`

Filter. Decides whether the "Follow" and "Following" links appear. It's applied once when the module starts up on `init`. Return `false` to remove the link from the row actions on the Posts and Pages screens, and from items on the Calendar and Story Budget. Users with the right capability can still choose followers in the Notifications box on the post edit screen.

| Parameter | Type | Description |
|---|---|---|
| `$show` | `bool` | Whether to show the link. Default: `true`. |

Return: a boolean.

#### `ef_user_following_posts_query_args`

Filter. Changes the query for the posts a user is following, which the "Posts I'm Following" dashboard widget lists.

| Parameter | Type | Description |
|---|---|---|
| `$post_args` | `array` | Arguments for `get_posts()`. Default: a `tax_query` matching the user in the followers taxonomy, `'posts_per_page' => '10'`, `'orderby' => 'modified'`, `'order' => 'DESC'` and `'post_status' => 'any'`. |

Return: an array of `get_posts()` arguments. The user isn't passed separately, so keep the `tax_query` if you want the results to stay limited to that user's posts. To show more posts, change `posts_per_page`.

## Story Budget

The Story Budget lists posts grouped by the top-level terms of a taxonomy (categories by default), for a date range and set of filters each user chooses. Its hooks change who can see it, how it's laid out, which columns and row actions each post gets, which filters appear, and the query behind each term.

Edit Flow sets up its modules on `init`. Add callbacks for hooks that run during module setup (the capability, column count and taxonomy filters) before then, for example from a plugin file or `plugins_loaded`.

### Access

#### `ef_view_story_budget_cap`

Filter. Sets the capability a user needs to use the Story Budget. It's checked when the module starts up: a user without it gets no Story Budget menu item, page, Screen Options panel or form handling. The same value is used as the capability for the Dashboard > Story Budget menu item.

| Parameter | Type | Description |
|---|---|---|
| `$cap` | `string` | Capability name. Default: `'ef_view_story_budget'` |

Return: a capability name. It's passed to `current_user_can()` during `init` and to `add_submenu_page()`. The filter is applied in both places with the same argument, so return the same value each time.

The default `ef_view_story_budget` capability is added to the Administrator, Editor, Author and Contributor roles the first time the module loads (unless `ef_kill_add_caps_to_role` returns true). If you change roles later, or your platform doesn't store custom capabilities, return a core capability such as `'edit_posts'` instead.

### Layout and terms

#### `ef_story_budget_max_num_columns`

Filter. Sets the largest number of columns a user can pick under Screen Options. The panel shows one radio button per column count from 1 up to this number, and the page prints layout CSS for each count.

| Parameter | Type | Description |
|---|---|---|
| `$max` | `int` | Maximum number of columns. Default: `3` |

Return: a positive integer. It bounds the Screen Options choices and the generated CSS. A user's saved column count isn't reduced if you lower this later.

#### `ef_story_budget_taxonomy_used`

Filter. Changes the taxonomy that groups the Story Budget. Each top-level term of this taxonomy gets its own box, and each box lists posts in that term or any of its child terms. The term dropdown in the filter bar lists terms from this taxonomy too.

| Parameter | Type | Description |
|---|---|---|
| `$taxonomy` | `string` | Taxonomy name. Default: `'category'` |

Return: the name of a registered taxonomy. It's used for the term boxes, for each box's `tax_query`, and for the term dropdown.

A post in more than one top-level term appears in each of those boxes. Choosing a term in the dropdown shows only that term's box, with posts in that term or its children. Before 0.11.2, the dropdown only filtered correctly with categories, and every box was shown.

#### `ef_story_budget_filter_terms`

Filter. Runs on each Story Budget page load, after Edit Flow has fetched the terms to show as boxes. Use it to reorder, remove or add boxes.

| Parameter | Type | Description |
|---|---|---|
| `$terms` | `WP_Term[]` | Top-level terms of the Story Budget taxonomy, ordered by name, including empty ones. When a term is chosen in the term dropdown, only that term (since 0.11.2). |

Return: an array of term objects. A box is printed for each, in array order, and each needs `term_id` and `name`. The posts in each box come from that term and its children.

### Columns and row actions

#### `ef_story_budget_term_columns`

Filter. Sets the columns of the table inside each term box. It runs on `admin_init` on every admin request for users who can see the Story Budget, so keep callbacks cheap.

| Parameter | Type | Description |
|---|---|---|
| `$columns` | `array` | Column key => column heading. Default: `array( 'title' => 'Title', 'status' => 'Status', 'author' => 'Author', 'post_date' => 'Post Date', 'post_modified' => 'Last Modified' )` (headings are translated). |

Return: an array of column key => heading. Headings are escaped as plain text. Keys are used in the header's `id` and `class` attributes after `sanitize_key()`. Edit Flow fills `title`, `status`, `author`, `post_date` and `post_modified` itself. Fill any other column with `ef_story_budget_term_column_value`.

When the Editorial Metadata module is on, it uses this filter to add a column for each viewable editorial metadata field.

#### `ef_story_budget_term_column_value`

Filter. Supplies the cell content for a column, once per post per column. It runs for every column except `title`.

| Parameter | Type | Description |
|---|---|---|
| `$column_name` | `string` | The column key. This is also the value being filtered. |
| `$post` | `WP_Post` | The post in this row. |
| `$parent_term` | `WP_Term` | The term whose box this row is in. |

Return: the cell's HTML, or the unchanged column name to let Edit Flow (or another callback) handle it. If the return value is `null` or equal to the column name, Edit Flow falls back to its own output for `status`, `author`, `post_date` and `post_modified`, and leaves other cells empty. Anything else is printed after `wp_kses_post()`.

Add a column and fill it:

```php
add_filter( 'ef_story_budget_term_columns', function ( $columns ) {
	$columns['word_count'] = __( 'Words', 'my-plugin' );
	return $columns;
} );

add_filter( 'ef_story_budget_term_column_value', function ( $value, $post, $parent_term ) {
	if ( 'word_count' !== $value ) {
		return $value; // Not this column, or another callback already filled it.
	}
	return (string) str_word_count( wp_strip_all_tags( $post->post_content ) );
}, 10, 3 );
```

#### `ef_story_budget_excerpt_length`

Filter. Sets how many words of the post content to show as an excerpt in the title column, for posts without a manual excerpt. Excerpts are shown only when the user turns on Show post excerpts under Screen Options.

| Parameter | Type | Description |
|---|---|---|
| `$length` | `int` | Number of words. Default: `20` |

Return: an integer word count, passed to `wp_trim_words()`. It isn't used for password-protected posts, posts with a manual excerpt, or posts the current user can't read.

#### `ef_story_budget_item_actions`

Filter. Sets the row action links under each post title, such as Edit and Trash.

| Parameter | Type | Description |
|---|---|---|
| `$actions` | `array` | Action key => link HTML. Default, depending on the user's capabilities and the post: `edit`, `trash`, and either `view` (published posts) or `previewpost` (other posts). |
| `$post_id` | `int` | The post ID. |

Return: an array of key => HTML. Each key becomes the `class` of the link's wrapping `<span>`, and links are joined with ` | `. Return an empty array to show no actions. The output goes through `wp_kses_post()`.

When the Notifications module is on, it uses this filter to add a Follow or Unfollow link.

### Filter bar

The filter bar above the boxes has a status dropdown, a term dropdown and an author dropdown. A user's choices are saved to their user meta when they submit the filter form, and reused on later visits.

#### `ef_story_budget_filter_names`

Filter. Sets which controls appear in the filter bar, in order.

| Parameter | Type | Description |
|---|---|---|
| `$filter_names` | `array` | Filter ID => filter name. Default: `array( 'post_status' => 'post_status', 'cat' => 'cat', 'author' => 'author' )` |

Return: an array of ID => name. Edit Flow prints its own controls for `post_status`, `cat` and `author`. For any other ID it fires `ef_story_budget_filter_display`, where you print the control.

#### `ef_story_budget_filter_display`

Action. Fires inside the filter form for each filter ID that Edit Flow doesn't print itself. Echo your control here.

| Parameter | Type | Description |
|---|---|---|
| `$select_id` | `string` | The filter ID (array key from `ef_story_budget_filter_names`). |
| `$select_name` | `string` | The filter name (array value from `ef_story_budget_filter_names`). |
| `$filters` | `array` | The current user's filter values, after `ef_story_budget_filter_values`. |

The form is submitted with `GET`, so your control's `name` becomes a query argument. Edit Flow doesn't read it: use `ef_story_budget_filter_values` to pick it up, and `ef_story_budget_posts_query_args` to apply it. The Reset button appears only when the status, term or author filter is set, and it clears only those three.

Add a tag filter:

```php
add_filter( 'ef_story_budget_filter_names', function ( $names ) {
	$names['my_tag'] = 'my_tag';
	return $names;
} );

add_action( 'ef_story_budget_filter_display', function ( $select_id, $select_name, $filters ) {
	if ( 'my_tag' !== $select_id ) {
		return;
	}
	echo '<label for="my_tag"><span class="screen-reader-text">' . esc_html__( 'Filter by tag', 'my-plugin' ) . '</span>';
	wp_dropdown_categories( array(
		'taxonomy'        => 'post_tag',
		'name'            => 'my_tag',
		'show_option_all' => __( 'View all tags', 'my-plugin' ),
		'hide_empty'      => 0,
		'selected'        => $filters['my_tag'] ?? 0,
	) );
	echo '</label>';
}, 10, 3 );

// Use the submitted value, or the one saved with the user's filters.
add_filter( 'ef_story_budget_filter_values', function ( $filters, $saved ) {
	if ( isset( $_GET['my_tag'] ) ) {
		$filters['my_tag'] = absint( $_GET['my_tag'] );
	} else {
		$filters['my_tag'] = is_array( $saved ) && isset( $saved['my_tag'] ) ? absint( $saved['my_tag'] ) : 0;
	}
	return $filters;
}, 10, 2 );

add_filter( 'ef_story_budget_posts_query_args', function ( $args ) {
	if ( ! empty( $args['my_tag'] ) ) {
		$args['tag_id'] = $args['my_tag'];
	}
	return $args;
} );
```

#### `ef_story_budget_filter_values`

Filter. Runs on each Story Budget page load, after Edit Flow has worked out the current user's filters from the request and their saved filters.

| Parameter | Type | Description |
|---|---|---|
| `$filters` | `array` | Keys `post_status`, `cat`, `author`, `start_date` and `number_days`. Values from the request (after `sanitize_key()`) take priority over saved ones. A filter that isn't set is `null`. Default `start_date`: today's date as `Y-m-d`. Default `number_days`: `10`. |
| `$saved_filters` | `array\|string` | The filters saved in the user's meta, or an empty string if none are saved. |

Return: the filters array. It's used three ways: to set the controls' selected values, as the base of the query arguments for every term box (so any key you add reaches `ef_story_budget_posts_query_args`, and is passed to `WP_Query`), and, when the filter form was submitted with a valid nonce, saved to the user's meta.

#### `ef_story_budget_users_dropdown_args`

Filter. Changes the arguments for the author dropdown in the filter bar.

| Parameter | Type | Description |
|---|---|---|
| `$args` | `array` | Arguments for `wp_dropdown_users()`. Default: `array( 'show_option_all' => 'View all users', 'name' => 'author', 'selected' => <current author filter>, 'who' => 'authors' )` |

Return: an array of `wp_dropdown_users()` arguments. Keep `name` as `'author'`, because Edit Flow reads the author filter from that query argument.

#### `ef_budget_post_stati`

Filter. Sets the post statuses the Story Budget knows about. They fill the status dropdown and make up the Unpublished option.

| Parameter | Type | Description |
|---|---|---|
| `$statuses` | `object[]` | Registered post status objects (as from `get_post_stati()`), in registration order: Edit Flow's statuses (custom statuses when that module is on, otherwise Draft and Pending), plus Scheduled and Published. |

Return: an array of post status objects. The dropdown uses each object's `name` and `label`. Choosing Unpublished queries every status in this list except `publish`, and except `future` unless `ef_show_scheduled_as_unpublished` returns true.

The Unpublished option in the status filter leaves out scheduled posts unless [`ef_show_scheduled_as_unpublished`](#ef_show_scheduled_as_unpublished) returns `true`. The same filter applies to the calendar.

### Query

#### `ef_story_budget_max_query`

Filter. Sets the most posts shown in each term box.

| Parameter | Type | Description |
|---|---|---|
| `$limit` | `int` | Posts per term box. Default: `200` |

Return: an integer, used as `posts_per_page` for each term's query. `ef_story_budget_posts_query_args` can still change it.

#### `ef_story_budget_posts_query_args`

Filter. Changes the `WP_Query` arguments for one term box. It runs once per box on each page load.

| Parameter | Type | Description |
|---|---|---|
| `$args` | `array` | Query arguments. Includes the user's filters (`post_status`, `author` and any keys added through `ef_story_budget_filter_values`; since 0.11.2, not `cat`, which the term's box already applies), `posts_per_page`, a `tax_query` for the term and its children, and a `date_query` for the chosen date range. |

Return: an array of `WP_Query` arguments. The term isn't passed separately; read it from `$args['tax_query']`. After this filter, Edit Flow sets `author` to the current user if they lack `edit_others_posts`, so the filter can't show other people's posts to those users.

### Screen options

The Story Budget adds these options to the Screen Options tab. Each is saved per user and takes effect as soon as it changes, without reloading.

| Option | What it does | Default |
|---|---|---|
| Number of Columns | Lays the term boxes out in 1 to N columns, where N comes from `ef_story_budget_max_num_columns`. | 1 |
| Show post excerpts | Shows an excerpt under each post title: the manual excerpt, or the first words of the content (see `ef_story_budget_excerpt_length`). | Off |
| Hide empty categories | Hides term boxes with no posts in the current date range and filters. The label says "categories" even if you change the taxonomy. | Off |

You don't need custom CSS to hide empty term boxes: turn on Hide empty categories.

## User groups

User groups collect users, for example by team, so a whole group can follow a post and receive its notifications. Each group is a term in the `ef_usergroup` taxonomy. The group's description and its members' user IDs are stored, encoded, in the term's description. A post's following user groups are its terms in that taxonomy.

#### `ef_manage_usergroups_cap`

Filter. Changes the capability a user needs to manage user groups. It's applied once per request when the User Groups module starts on `init`, so add your callback before then, for example in a plugin or your theme's `functions.php`. Since 0.11.2, it's applied just before the `ef_usergroup` taxonomy is registered, and the taxonomy's capabilities to manage, edit, delete and assign terms are all set to the result. In 0.11.1 the filter ran after the taxonomy was registered, and the taxonomy used WordPress's defaults: `manage_categories`, and `edit_posts` to assign. On WordPress VIP and WordPress.com, Edit Flow changes it to `manage_options`.

| Parameter | Type | Description |
|---|---|---|
| `$cap` | `string` | The capability name. Default: `'edit_usergroups'`. |

Return: a capability name as a string. If no role has it, nobody can manage user groups.

#### `ef_usergroup_object`

Filter. Runs every time Edit Flow loads a user group, including when it lists groups, works out a user's groups, or works out who to notify. It doesn't run when the group doesn't exist.

| Parameter | Type | Description |
|---|---|---|
| `$usergroup` | `WP_Term` | The group's term, with `description` replaced by the group's decoded description and a `user_ids` property added: the members' user IDs as an array of integers. Since 0.11.2, only the description and user IDs are read from the stored data, and `user_ids` only holds positive integers; in 0.11.1 every key in the stored data was copied onto the object as it was. |

Return: the user group object. Changes to `user_ids` change who Edit Flow treats as a member, including for notifications. Edit Flow also reads `description` and `user_ids` from this object when it updates a group, for example when a user's profile is saved, so your changes can be saved to the database.

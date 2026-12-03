# Capabilities

Edit Flow checks WordPress capabilities to decide who can see and change what. Most checks use core capabilities, such as `edit_post` or `manage_options`. Four capabilities are Edit Flow's own:

| Capability | What it allows | Given to | Filter to change it |
|---|---|---|---|
| `ef_view_calendar` | Using the calendar. | Administrator, Editor, Author, Contributor | `ef_view_calendar_cap` |
| `ef_view_story_budget` | Using the Story Budget. | Administrator, Editor, Author, Contributor | `ef_view_story_budget_cap` |
| `edit_post_subscriptions` | Choosing who follows a post. | Administrator, Editor, Author | `ef_edit_post_subscriptions_cap` |
| `edit_usergroups` | Managing user groups. | Administrator | `ef_manage_usergroups_cap` |

Edit Flow adds each capability to those roles once, on the first admin page load after the module is installed, whether or not the module is enabled. It doesn't add them again, so a role you remove one from keeps it removed. To stop Edit Flow changing roles at all, return `true` from [`ef_kill_add_caps_to_role`](hooks.md#ef_kill_add_caps_to_role) before the modules are first installed. On WordPress VIP and WordPress.com, Edit Flow does this itself and maps the four filters to core capabilities instead.

Each filter returns the name of the capability to check, so a site can use another capability, such as `edit_others_posts`, rather than editing roles. The [hook reference](hooks.md) has the details of each filter.

The tables below list every check, module by module.

## Settings

| Capability | What it gates |
|---|---|
| `manage_options` | The **Edit Flow** admin menu and every module's settings screen, turning modules on and off, and saving module settings. |

## Calendar

| Capability | What it gates |
|---|---|
| `ef_view_calendar`, or the value of `ef_view_calendar_cap` | Everything in the module for that user: the Calendar menu item and screen, dragging, quick create, inline field edits and regenerating their own feed secret. The feed's user must also have it for their iCal feed to work. Edit Flow grants it to administrators, editors, authors and contributors when the module is first loaded, unless `ef_kill_add_caps_to_role` returns `true`. The calendar query isn't limited by author, so anyone with this capability sees every author's posts of the enabled post types. |
| `ef_calendar_create_post_cap` value (default: the quick-create post type's `create_posts` capability) | The "+" quick-create form on each day and the request that creates the post. |
| The post type's `edit_others_posts` | Modifying any post on the calendar: dragging it, inline field edits, and the Edit, Trash, Preview and Save links. |
| `edit_post` on the post, as its author | Modifying your own posts while they are unpublished. |
| The post type's `publish_posts`, as the post's author | Modifying your own posts, including published ones. Published and private posts still can't be dragged. |
| `edit_post` on the post | Saving an inline field edit, and showing a taxonomy field as editable. |
| The taxonomy's `assign_terms` | Saving a taxonomy field from the calendar. |
| `edit_others_posts` | In the iCal feed: without it, the feed only includes the feed user's own posts. |
| `manage_options` | Regenerating the iCal feed secrets of every user on the site. |

## Custom statuses

| Capability | What it gates |
|---|---|
| `manage_options` | Adding, editing, deleting and reordering statuses, choosing the default status, and moving posts from one status to another. Since 0.11.2, it's also the capability to manage, edit, delete and assign terms in the `post_status` taxonomy; in 0.11.1 that taxonomy used WordPress's defaults (`manage_categories`, and `edit_posts` to assign). |
| `edit_posts` (for the post type) | Loading the custom status dropdown in the classic editor and on the Posts screen. |
| `publish_posts` and `edit_published_posts` (for the post type) | Which publishing options the classic editor's status dropdown shows. |
| `edit_post` (for the post) | Edit Flow's fix that keeps a publish date from being stuck at the time a post first got a custom status, on the post editor and in Bulk Edit. |

## Dashboard widgets

| Capability | What it gates |
|---|---|
| `edit_posts` | Seeing any Edit Flow dashboard widget. |
| `edit_others_posts` (filter with `ef_dashboard_notepad_edit_cap`) | Editing and saving the notepad, and every capability of the `dashboard-note` post type. Whose notes the widget shows. |


## Editorial comments

| Capability | What it gates |
|---|---|
| `edit_post` (for the post) | Adding an editorial comment or a reply, and seeing the Reply link on comments. Anyone who can open the post edit screen can read the comments. |

## Editorial metadata

| Capability | What it gates |
|---|---|
| `manage_options` | Adding, editing, deleting, reordering and choosing which fields show on the Posts screen, and the Configure link in the Editorial Metadata box. Since 0.11.2, it's also the capability to manage, edit, delete and assign terms in the `ef_editorial_meta` taxonomy; in 0.11.1 that taxonomy used WordPress's defaults (`manage_categories`, and `edit_posts` to assign). |
| `edit_post` (for the post) | Saving field values from the Editorial Metadata box or the REST API, and reading them over the REST API. |

## Notifications

| Capability | What it gates |
|---|---|
| `edit_post_subscriptions` | Seeing the Notifications box on the post edit screen, saving followers when the post is saved, ticking users or user groups in the box, and the Follow link with its follow and unfollow requests. Filterable with `ef_edit_post_subscriptions_cap`. When the module is first installed, Edit Flow grants it to the Administrator, Editor and Author roles, unless `ef_kill_add_caps_to_role` returns `true` (Edit Flow's WordPress VIP and WordPress.com helper files return `true` and use `edit_others_posts` instead). |
| `edit_post` (for the post) | Needed as well as the capability above for the Follow link, following or unfollowing, and ticking users or user groups in the box. It's also the default test for whether a follower receives notifications about the post (`ef_notification_user_can_be_notified`). |
| `publish_posts` | The users listed in the Notifications box, and so the users who can be saved as followers. Filterable with `ef_users_select_form_get_users_args`. |
| `manage_options` | Managing, editing and deleting terms in the followers taxonomy. Assigning those terms to posts is mapped to `do_not_allow`, so followers can only be set through Edit Flow's own code. |

## Story Budget

| Capability | What it gates |
|---|---|
| `ef_view_story_budget` (filter with `ef_view_story_budget_cap`) | Everything in the Story Budget: the menu item, the page, Screen Options and the form handlers. |
| `edit_others_posts` | Seeing other users' posts. Without it, every term box shows only the user's own posts, whatever the filters say. |
| The post type's `edit_post` | The linked title and the Edit and Preview row actions for that post. |
| The post type's `delete_post` | The Trash row action (also needs trash to be enabled). |
| `read_post` | The excerpt for that post. |

## User groups

| Capability | What it gates |
|---|---|
| `edit_usergroups` | Adding, editing and deleting user groups, editing them inline, and seeing and saving the user groups section on a user's profile. Since 0.11.2, also managing, editing, deleting and assigning terms in the `ef_usergroup` taxonomy. Filterable with `ef_manage_usergroups_cap`. When the module is first installed, Edit Flow grants it to the Administrator role, unless `ef_kill_add_caps_to_role` returns `true`. |
| `manage_options` | Reaching the User Groups settings screen, like every Edit Flow settings screen. |
| `edit_post_subscriptions` | Choosing which user groups follow a post, in the Notifications box. See [Notifications](#notifications). |

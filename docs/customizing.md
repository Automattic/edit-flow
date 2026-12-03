# Customizing Edit Flow

Edit Flow works without any code, but its [hooks](hooks.md) let a site change how it behaves. These recipes cover the changes people ask for most often. Add them to a small plugin, or to your theme's `functions.php` if you maintain the theme yourself. Don't edit Edit Flow's own files: an update replaces them.

Each recipe needs the module it customizes to be enabled under **Edit Flow** in the admin menu.

## Notifications

### Stop automatically subscribing people to posts

When someone saves a post or leaves an editorial comment, Edit Flow subscribes them to that post's notifications. To turn that off everywhere:

```php
add_filter( 'ef_notification_auto_subscribe_current_user', '__return_false' );
```

The filter's second argument says why the subscription is happening: `'subscription_action'` when a post is saved, and `'comment'` when an editorial comment is added. To stop it for editorial comments only:

```php
add_filter(
	'ef_notification_auto_subscribe_current_user',
	function ( $auto_subscribe, $subscription_type ) {
		if ( 'comment' === $subscription_type ) {
			return false;
		}

		return $auto_subscribe;
	},
	10,
	2
);
```

Use `'subscription_action'` instead to stop it when a post is saved, and leave editorial comments alone.

The post's author is subscribed separately. To stop that too, use the `ef_notification_auto_subscribe_post_author` filter in the same way.

### Subscribe user groups to a post automatically

Edit Flow has no setting for subscribing user groups automatically, but you can do it when a post changes status. This example subscribes all of the author's user groups when a post is saved as a draft, and a fixed list of user groups when it moves to a `copy-edit` custom status. It needs the User Groups module enabled as well as Notifications.

```php
add_filter(
	'ef_notification_status_change',
	function ( $new_status, $old_status, $post ) {
		$edit_flow = EditFlow();

		if ( 'draft' === $new_status ) {
			// False when the site has no user groups.
			$usergroup_ids = $edit_flow->user_groups->get_usergroups_for_user( (int) $post->post_author ) ?: array();
			$edit_flow->notifications->follow_post_usergroups( $post->ID, $usergroup_ids, true );
		}

		if ( 'copy-edit' === $new_status ) {
			// The term IDs of the user groups to subscribe.
			$usergroup_ids = array( 18, 21 );
			$edit_flow->notifications->follow_post_usergroups( $post->ID, $usergroup_ids, true );
		}

		// Return the new status unchanged, so the status change email is still sent.
		return $new_status;
	},
	10,
	3
);
```

`ef_notification_status_change` runs before Edit Flow works out who to email about the status change, so the groups subscribed here receive that email. Its first argument is the new status, and returning a falsy value cancels the email. The filter runs on every save, even when the status hasn't changed, which is harmless here because subscribing a group twice has no effect. Find a user group's term ID in the link to edit it, under **Edit Flow → User Groups**.

## Custom statuses

### Limit the statuses a role can choose

Since 0.7.2, users who can't publish can choose any custom status, not only Draft and Pending Review. To offer contributors a shorter list, remove statuses from `ef_custom_status_list`:

```php
add_filter(
	'ef_custom_status_list',
	function ( $custom_statuses ) {
		if ( ! in_array( 'contributor', wp_get_current_user()->roles, true ) ) {
			return $custom_statuses;
		}

		$permitted = array( 'pitch', 'draft', 'in-progress' );

		return array_filter(
			$custom_statuses,
			function ( $status ) use ( $permitted ) {
				return in_array( $status->slug, $permitted, true );
			}
		);
	}
);
```

This changes which statuses the editor offers. A contributor can still edit a post that's already in a status they can't choose.

### Hide the Publish button until a post reaches a certain status

To make accidental publishing less likely, hide the Publish button until a post has been saved in one of a few statuses. This hides it until the post is Pending Review, or already scheduled, published or private:

```php
add_action(
	'admin_head',
	function () {
		if ( ! function_exists( 'EditFlow' ) || ! EditFlow()->custom_status->is_whitelisted_page() ) {
			return;
		}

		$show_publish_button_for = array( 'pending', 'future', 'publish', 'private' );

		if ( in_array( get_post_status(), $show_publish_button_for, true ) ) {
			return;
		}
		?>
		<style>
			/* Classic editor */
			#publishing-action { display: none; }
			/* Block editor */
			.editor-post-publish-panel__toggle,
			.editor-post-publish-button__button { display: none; }
		</style>
		<?php
	}
);
```

This only hides the button. Anyone with the `publish_posts` capability can still publish in other ways, such as Quick Edit or the REST API, so use roles and capabilities to decide who may publish.

## Calendar

### Change the order of posts on a day

The calendar lists each day's posts in the order of your custom statuses, so posts earliest in your workflow come first. To list them by time instead, sort them in `ef_calendar_posts_for_week`:

```php
add_filter(
	'ef_calendar_posts_for_week',
	function ( $day_posts ) {
		usort(
			$day_posts,
			function ( $a, $b ) {
				return strcmp( $a->post_date, $b->post_date );
			}
		);

		return $day_posts;
	}
);
```

Despite its name, the filter runs once for each day on the calendar, with that day's posts and, as its second argument, the date in `Y-m-d` format.

### Add CSS classes to posts on the calendar

Each post on the calendar is a list item with a few classes, such as `custom-status-draft`. To add your own, use `ef_calendar_table_td_li_classes`. This adds each of the post's categories:

```php
add_filter(
	'ef_calendar_table_td_li_classes',
	function ( $post_classes, $post_date, $post_id ) {
		foreach ( wp_get_post_categories( $post_id, array( 'fields' => 'slugs' ) ) as $category ) {
			$post_classes[] = 'category-' . $category;
		}

		return $post_classes;
	},
	10,
	3
);
```

### Stop some users dragging posts on the calendar

A post can be dragged to another day when the user can edit it and it isn't published. Edit Flow marks those posts with a `sortable` class, so removing the class takes the drag handle away. This lets only the listed users drag posts:

```php
add_filter(
	'ef_calendar_table_td_li_classes',
	function ( $post_classes ) {
		$permitted_users = array( 'jane', 'sam' );

		if ( in_array( wp_get_current_user()->user_login, $permitted_users, true ) ) {
			return $post_classes;
		}

		return array_values( array_diff( $post_classes, array( 'sortable' ) ) );
	}
);
```

To decide by capability instead, check something like `current_user_can( 'publish_posts' )`. This changes the calendar only: the request that moves a post still accepts a move from anyone who can edit that post.

## Story Budget

### Hide categories with no posts

Since 0.10.0, this is built in. Open **Screen Options** at the top of the Story Budget and tick **Hide empty categories**. The setting is saved for each user.

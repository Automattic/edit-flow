# Edit Flow

Contributors: batmoo, danielbachhuber, sbressler, automattic, garyj  
Donate link: http://editflow.org/contribute/  
Tags: workflow, editorial, editorial calendar, custom status, newsroom  
Requires at least: 6.4  
Requires PHP: 7.4  
Tested up to: 7.1  
Stable tag: 0.11.2  
License: GPLv2 or later  
License URI: https://www.gnu.org/licenses/gpl-2.0.html  

Redefining your editorial workflow.

## Description

Edit Flow empowers you to collaborate with your editorial team inside WordPress. We've made it modular so you can customize it to your needs:

* [Calendar](http://editflow.org/features/calendar/) - A convenient month-by-month look at your content.
* [Custom Statuses](http://editflow.org/features/custom-statuses/) - Define the key stages to your workflow.
* Dashboard Widgets - Track your content from the WordPress dashboard, and share notes with your team.
* [Editorial Comments](http://editflow.org/features/editorial-comments/) - Threaded commenting in the admin for private discussion between writers and editors.
* [Editorial Metadata](http://editflow.org/features/editorial-metadata/) - Keep track of the important details.
* [Notifications](http://editflow.org/features/notifications/) - Receive timely updates on the content you're following.
* [Story Budget](http://editflow.org/features/story-budget/) - View your upcoming content budget.
* [User Groups](http://editflow.org/features/user-groups/) - Keep your users organized by department or function.

Turn each module on or off under **Edit Flow** in the admin menu.

Developers can change how Edit Flow behaves with [recipes for common changes](https://github.com/Automattic/Edit-Flow/blob/main/docs/customizing.md), a full [list of hooks](https://github.com/Automattic/Edit-Flow/blob/main/docs/hooks.md), and [WP-CLI commands](https://github.com/Automattic/Edit-Flow/blob/main/docs/wp-cli.md) for managing custom statuses. The [documentation index](https://github.com/Automattic/Edit-Flow/blob/main/docs/README.md) lists every guide.

We'd love to hear from you! For support questions, feedback and ideas, please use the [WordPress.org forums](https://wordpress.org/support/plugin/edit-flow/), which we look at often. If you'd like to contribute code, read the [contributing guide](https://github.com/Automattic/Edit-Flow/blob/main/CONTRIBUTING.md).

## Installation

The easiest way to install this plugin is to go to **Plugins → Add New Plugin** in your site's admin and search for "Edit Flow". Click **Install Now** on the Edit Flow card, then **Activate**.

If the automatic process above fails, follow these simple steps to do a manual install:

1. Extract the contents of the zip file into your `/wp-content/plugins/` directory
2. Activate the plugin through the 'Plugins' menu in WordPress
3. Write and enjoy the merits of a structured editorial workflow!

Every module is on by default. Turn off the ones you don't need, and configure the rest, under **Edit Flow** in the admin menu.

## Frequently Asked Questions

### Does Edit Flow work with multisite?

Yep, in the sense that you can activate Edit Flow on each subsite. Edit Flow doesn't yet offer the ability to manage content across a network of sites.

### Edit Flow doesn't do X, Y, and Z. That makes me sad.

Many changes need only a few lines of code: see the [recipes for customizing Edit Flow](https://github.com/Automattic/Edit-Flow/blob/main/docs/customizing.md). All development happens on [GitHub](https://github.com/Automattic/Edit-Flow).

For support questions, feedback and ideas, please use the [WordPress.org forums](https://wordpress.org/support/plugin/edit-flow/), which we look at often. For everything else, say [hello@editflow.org](mailto:hello@editflow.org).

## Screenshots

1. The calendar is a convenient month-by-month look at your content. Filter to specific statuses or categories to drill down.
2. Custom statuses allow you to define the key stages of your workflow.
3. Editorial comments allow for private discussion between writers and editors on a post-by-post basis.
4. Keep track of the important details with editorial metadata.
5. View all of your upcoming posts with the more traditional story budget view, and print it to take to your planning meeting.

## Changelog

The highlights of recent releases are below. Every change, including older releases, is listed in [CHANGELOG.md](https://github.com/Automattic/edit-flow/blob/main/CHANGELOG.md).

### 0.11.2

- **Security:** Tighter capability checks on Edit Flow's statuses, editorial metadata fields, user groups, followers and dashboard notes, and safer handling of their stored settings.
- **Changed:** Notification emails identify people by display name, without their email address.
- **New:** Calendar users can regenerate their own feed URL from Screen Options, it changes when their password changes, and administrators can regenerate everyone's.
- **Changed:** The calendar, Story Budget and Posts list run far fewer database queries on large sites.
- **Fixed:** Followers are notified again when a scheduled post is published.
- **Fixed:** Notification emails arrive in each recipient's language, the calendar and block editor panel are translated, and the admin screens work in right-to-left languages.
- **Fixed:** Several calendar, Story Budget and editorial comment bugs.

## Upgrade Notice

### 0.11.2

Security and bug fix release. Calendar feed URLs change when a user's password changes, and notification emails no longer include email addresses. See the changelog for changes developers should check.

# Changelog

All notable changes to this project will be documented in this file.

The format is based on [Keep a Changelog](https://keepachangelog.com/en/1.1.0/), and this project adheres to [Semantic Versioning](https://semver.org/spec/v2.0.0.html).

## [0.11.2] - 2026-12-03

A security, bug fix and translation release. It tightens how Edit Flow checks capabilities and reads its stored settings, fixes a long list of bugs found in a pre-release audit, and makes the plugin work properly in other languages, including right-to-left ones. All users are encouraged to update.

A few changes may need a site owner or developer to act:

* Edit Flow's internal taxonomies (`post_status`, `ef_editorial_meta`, `ef_usergroup` and `following_users`) now need Edit Flow's own capabilities when they're managed or assigned through WordPress's term screens, REST, XML-RPC or `tax_input`. Followers can no longer be set through `tax_input`; use the notifications module's `follow_post_user()` or `wp_set_object_terms()`. A non-public taxonomy added as an editable calendar field no longer saves. Edit Flow's own screens and meta boxes work as before.
* Notification emails identify people by display name, without their email address.
* A user's calendar feed URL changes when their password changes, so they'll need to subscribe again with the new URL from Screen Options.
* The Dashboard Notepad only shows a note written by someone who can edit it, so a note by a user who has since left or changed role is hidden until an editor saves a new one.
* Editorial metadata values saved through REST, XML-RPC or `update_post_meta()` are now stored the way the meta box stores them: dates as timestamps, numbers as integers and users as existing user IDs. Fields without a supported type are no longer shown.
* Several strings were reworded so they can be translated properly, so some existing translations will need updating.

### Security

* Custom status terms can no longer replace or hide WordPress's own post statuses, and managing or assigning terms in the `post_status` taxonomy needs `manage_options` by @GaryJones in [#1125](https://github.com/Automattic/edit-flow/pull/1125)
* Custom status names are always shown as text, and a status reads only its description and position from its stored data by @GaryJones in [#1129](https://github.com/Automattic/edit-flow/pull/1129)
* Editorial metadata fields read only their known properties from stored data, fields without a supported type are skipped, and field names and types are escaped wherever they're printed by @GaryJones in [#1124](https://github.com/Automattic/edit-flow/pull/1124)
* Managing or assigning editorial metadata field terms in the `ef_editorial_meta` taxonomy needs `manage_options` by @GaryJones in [#1131](https://github.com/Automattic/edit-flow/pull/1131)
* Editorial metadata values are sanitized by field type on every save path, and a date that can't be formatted shows as blank instead of causing an error by @GaryJones in [#1128](https://github.com/Automattic/edit-flow/pull/1128)
* The Posts list only sorts by the editorial metadata columns it offers as sortable by @GaryJones in [#1126](https://github.com/Automattic/edit-flow/pull/1126)
* User groups read only their description and member IDs from stored data by @GaryJones in [#1122](https://github.com/Automattic/edit-flow/pull/1122)
* Managing or assigning user groups through WordPress's term handling needs the user group capability (`edit_usergroups` by default, filtered by `ef_manage_usergroups_cap`) by @GaryJones in [#1133](https://github.com/Automattic/edit-flow/pull/1133)
* The calendar only changes terms in public taxonomies the user can assign, and followers can't be assigned through WordPress's term handling by @GaryJones in [#1123](https://github.com/Automattic/edit-flow/pull/1123)
* Calendar users can regenerate their feed URL from Screen Options, a password change renews it, and administrators can regenerate every user's feed URL from the Calendar settings by @GaryJones in [#1134](https://github.com/Automattic/edit-flow/pull/1134)
* The Story Budget's Undo link is built only from numeric post IDs by @GaryJones in [#1127](https://github.com/Automattic/edit-flow/pull/1127)
* Status change and editorial comment emails identify people by display name, without their email address by @GaryJones in [#1130](https://github.com/Automattic/edit-flow/pull/1130)
* Dashboard notes use the notepad capability for every action, and the widget only shows a note by someone who holds it by @GaryJones in [#1132](https://github.com/Automattic/edit-flow/pull/1132)
* The calendar escapes the URLs and text of each item's action links by @thisismyurl in [#1016](https://github.com/Automattic/edit-flow/pull/1016)

### Changed

* The calendar, Story Budget and Posts list run far fewer database queries, especially on sites with many posts or users by @GaryJones in [#1140](https://github.com/Automattic/edit-flow/pull/1140)

### Fixed

* Followers are notified again when WP-Cron publishes a scheduled post, and when a status changes with no user logged in by @GaryJones in [#1141](https://github.com/Automattic/edit-flow/pull/1141)
* Deleting, renaming or migrating a custom status clears the moved posts' caches, instead of none or the whole object cache by @GaryJones in [#1146](https://github.com/Automattic/edit-flow/pull/1146)
* The iCal feed respects its post type filter, an invalid `ef_calendar_create_post_cap` value no longer causes a fatal error, and `ef_notification_webhook_failed` fires for webhook HTTP errors by @GaryJones in [#1145](https://github.com/Automattic/edit-flow/pull/1145)
* The Story Budget shows Draft when custom statuses are off, covers the right number of days, shows the real Last Modified time, and filters correctly by a taxonomy other than categories by @GaryJones in [#1144](https://github.com/Automattic/edit-flow/pull/1144)
* The `ef_editorial_comment_show_email_link` filter links the author's name as intended, and editorial comments store the correct GMT date by @GaryJones in [#1142](https://github.com/Automattic/edit-flow/pull/1142)
* The calendar keeps Draft in its status list when custom statuses are off by @GaryJones in [#1111](https://github.com/Automattic/edit-flow/pull/1111)
* Calendar weeks no longer overlap, so the iCal feed doesn't repeat events by @GaryJones in [#1076](https://github.com/Automattic/edit-flow/pull/1076)
* Calendar statuses such as "Pending Review" stay on one line inside their item, and opening an item no longer moves the calendar rows below it by @GaryJones in [#1152](https://github.com/Automattic/edit-flow/pull/1152)
* The calendar header and block editor status panel load their translations, more strings can be translated, dates and numbers follow the site's language, and the calendar's checkbox fields keep their value on translated sites by @GaryJones in [#1139](https://github.com/Automattic/edit-flow/pull/1139)
* Notification emails are sent in each recipient's language, custom statuses with non-Latin names work, and ambiguous strings have translator context by @GaryJones in [#1148](https://github.com/Automattic/edit-flow/pull/1148)
* Edit Flow's admin screens are mirrored in right-to-left languages by @GaryJones in [#1147](https://github.com/Automattic/edit-flow/pull/1147)
* The list of people notified of an editorial comment is worked out on the server and shown in each reader's language by @GaryJones in [#1150](https://github.com/Automattic/edit-flow/pull/1150)
* The "Posts I'm Following" widget shows the last updated date, the custom status edit form and Story Budget show their notices, and the block editor shows "Save" for posts in a custom status by @GaryJones in [#1149](https://github.com/Automattic/edit-flow/pull/1149)

### Documentation

* Add developer documentation for hooks, capabilities and WP-CLI, and correct the README and contributing guide by @GaryJones in [#1138](https://github.com/Automattic/edit-flow/pull/1138)
* Add DocBlocks to every hook by @GaryJones in [#1143](https://github.com/Automattic/edit-flow/pull/1143)
* Standardize the security policy and move it to `.github` by @GaryJones in [#1061](https://github.com/Automattic/edit-flow/pull/1061)
* Tell contributors that commits must be signed by @GaryJones in [#1060](https://github.com/Automattic/edit-flow/pull/1060)
* Correct and update the agent instructions by @GaryJones in [#1107](https://github.com/Automattic/edit-flow/pull/1107) and [#1110](https://github.com/Automattic/edit-flow/pull/1110)

### Maintenance

* Upgrade `@wordpress/scripts` to 36 and move the JavaScript tests to Vitest by @GaryJones in [#1067](https://github.com/Automattic/edit-flow/pull/1067)
* Update `@automattic/eslint-plugin-wpvip` to 2.0 by @GaryJones in [#1082](https://github.com/Automattic/edit-flow/pull/1082)
* Refresh vulnerable development dependencies in the lockfile by @GaryJones in [#1069](https://github.com/Automattic/edit-flow/pull/1069)
* Test WordPress 7.1, trunk on PHP 8.6, and each job on the PHP version it names in CI by @GaryJones in [#1106](https://github.com/Automattic/edit-flow/pull/1106), [#1113](https://github.com/Automattic/edit-flow/pull/1113), and [#1105](https://github.com/Automattic/edit-flow/pull/1105)
* Run wp-env as one environment on WordPress master by @GaryJones in [#1109](https://github.com/Automattic/edit-flow/pull/1109) and [#1112](https://github.com/Automattic/edit-flow/pull/1112)
* Fix tests that failed against WordPress trunk, depended on test order, or broke when the E2E suite ran twice by @GaryJones in [#1108](https://github.com/Automattic/edit-flow/pull/1108), [#1075](https://github.com/Automattic/edit-flow/pull/1075), and [#1137](https://github.com/Automattic/edit-flow/pull/1137)
* Routine dependency updates for npm packages and GitHub Actions by @dependabot

## [0.11.1] - 2026-08-18

A maintenance and compatibility release. It closes an information-disclosure issue in the Editorial Metadata module, corrects calendar date handling, declares compatibility with WordPress 7.1, and takes a batch of dependency updates including several security fixes. All users are encouraged to update.

### Security

* fix: stop editorial metadata leaking to unauthorised REST readers by @GaryJones in [#1036](https://github.com/Automattic/edit-flow/pull/1036)

### Fixed

* fix: keep post_date_gmt in sync when dragging posts on the calendar, and convert the quick-create timestamp to GMT when opted in by @GaryJones in [#1009](https://github.com/Automattic/edit-flow/pull/1009)

### Documentation

* docs: declare compatibility with WordPress 7.1 by @GaryJones in [#1039](https://github.com/Automattic/edit-flow/pull/1039)
* docs: declare WordPress 7.0 compatibility and add a wp.org asset-update workflow by @GaryJones in [#1007](https://github.com/Automattic/edit-flow/pull/1007)

### Maintenance

* ci: silence two newly-flagged VIPCS sniffs on custom-status code by @GaryJones in [#1037](https://github.com/Automattic/edit-flow/pull/1037)
* Routine dependency updates for npm packages and GitHub Actions, including security fixes for brace-expansion, axios, postcss, and shell-quote

## [0.11.0] - 2026-06-10

This release completes the security-review remediation begun in 0.10.4. It resolves the remaining issues from a full audit of the plugin's authenticated code paths — the headline stored XSS in the editorial-metadata location field, two information-disclosure issues (the iCal feed and the Story Budget), and a long tail of defence-in-depth hardening across access control, input handling, deserialisation, output escaping, and client-side code. None are known to be exploited in the wild, but all users are encouraged to update.

**Breaking:** the iCal subscription feed now uses a per-user, revocable secret instead of a single site-wide key. Existing calendar-subscription URLs will stop working, and each user must copy their new feed URL from the calendar's Screen Options. This is the reason for the minor version bump.

### Security

* fix: escape the editorial metadata location field to close a stored XSS by @GaryJones in [#970](https://github.com/Automattic/edit-flow/pull/970)
* fix: restrict Story Budget to a user's own posts when they cannot edit others' by @GaryJones in [#972](https://github.com/Automattic/edit-flow/pull/972)
* fix: escape the custom status name in the Custom Statuses list table by @GaryJones in [#973](https://github.com/Automattic/edit-flow/pull/973)
* fix: stop the calendar metadata AJAX creating arbitrary taxonomy terms by @GaryJones in [#974](https://github.com/Automattic/edit-flow/pull/974)
* fix: secure the calendar iCal feed against unauthenticated disclosure by @GaryJones in [#975](https://github.com/Automattic/edit-flow/pull/975)
* fix: harden the settings and screen-options save handlers by @GaryJones in [#984](https://github.com/Automattic/edit-flow/pull/984)
* fix: require a nonce to change Story Budget filters by @GaryJones in [#985](https://github.com/Automattic/edit-flow/pull/985)
* fix: restrict notification subscriptions and harden the webhook sender by @GaryJones in [#987](https://github.com/Automattic/edit-flow/pull/987)
* fix: gate calendar quick-create on the post type's create capability by @GaryJones in [#988](https://github.com/Automattic/edit-flow/pull/988)
* fix: harden custom status migration and the publish-timestamp workaround by @GaryJones in [#989](https://github.com/Automattic/edit-flow/pull/989)
* fix: block PHP object injection when decoding term descriptions by @GaryJones in [#990](https://github.com/Automattic/edit-flow/pull/990)
* fix: harden admin form and AJAX input handling by @GaryJones in [#992](https://github.com/Automattic/edit-flow/pull/992)
* fix: escape admin screen output consistently by @GaryJones in [#993](https://github.com/Automattic/edit-flow/pull/993)
* refactor: tidy up bootstrap and select-form code quality by @GaryJones in [#995](https://github.com/Automattic/edit-flow/pull/995)
* fix: harden client-side JS DOM and selector handling by @GaryJones in [#996](https://github.com/Automattic/edit-flow/pull/996)

### Fixed

* fix: prevent a critical error on the user groups dashboard when no groups exist by @Morpheus636 in [#982](https://github.com/Automattic/edit-flow/pull/982)
* fix: correct checkbox-attribute escaping and the "no one notified" message in the user-select form by @jerclarke in [#980](https://github.com/Automattic/edit-flow/pull/980)
* fix: use the slug-specific template when previewing custom statuses by @GaryJones in [#994](https://github.com/Automattic/edit-flow/pull/994)
* fix: correct stale URLs in the module help sidebar panels by @thisismyurl in [#967](https://github.com/Automattic/edit-flow/pull/967)

### Documentation

* docs: correct GitHub brand capitalisation across modules and docs by @GaryJones in [#971](https://github.com/Automattic/edit-flow/pull/971)
* docs: fix the broken CHANGELOG.md link in the plugin readme by @GaryJones in [#983](https://github.com/Automattic/edit-flow/pull/983)

### Maintenance

* ci: speed up CI with targeted caching and fewer jobs by @GaryJones in [#951](https://github.com/Automattic/edit-flow/pull/951)
* ci: stop the integration test suite terminating early by @GaryJones in [#991](https://github.com/Automattic/edit-flow/pull/991)
* ci: guard against non-npmjs registry URLs in the lockfile by @GaryJones in [#1000](https://github.com/Automattic/edit-flow/pull/1000)
* ci: hold React-19-blocking @wordpress updates in Dependabot by @GaryJones in [#1004](https://github.com/Automattic/edit-flow/pull/1004)
* Routine dependency updates for npm packages and GitHub Actions

## [0.10.4] - 2026-04-24

This release is dominated by defence-in-depth hardening following a security review of the plugin's authenticated code paths. None of the issues are known to be exploited in the wild, but all users are encouraged to update.

### Security

* fix: require `manage_options` on the Add Custom Status form handler by @GaryJones in [#940](https://github.com/Automattic/edit-flow/pull/940)
* fix: correct ICS text escaping per RFC 5545 (semicolons, commas, backslashes, newlines) by @GaryJones in [#941](https://github.com/Automattic/edit-flow/pull/941)
* fix: stop double-escaping editorial comment author fields by @GaryJones in [#942](https://github.com/Automattic/edit-flow/pull/942)
* fix: use correct `wp_kses` arguments in inline-save error paths by @GaryJones in [#943](https://github.com/Automattic/edit-flow/pull/943)
* fix: harden calendar trashed-message Undo URL construction against query-arg injection by @GaryJones in [#944](https://github.com/Automattic/edit-flow/pull/944)
* fix: strip HTML from filter-supplied editorial metadata CSS to prevent `</style>` breakout by @GaryJones in [#945](https://github.com/Automattic/edit-flow/pull/945)
* fix: validate metadata term in calendar AJAX update handler by @GaryJones in [#946](https://github.com/Automattic/edit-flow/pull/946)
* fix: require `edit_post` access on notification subscription AJAX handlers by @GaryJones in [#931](https://github.com/Automattic/edit-flow/pull/931)

### Fixed

* fix: show "Immediately" for custom status posts in the block editor by @GaryJones in [#938](https://github.com/Automattic/edit-flow/pull/938)
* fix: stop passing `null` to `wp_kses_post` in list-table `single_row` (removes five PHP 8.1+ deprecations per row) by @GaryJones in [#947](https://github.com/Automattic/edit-flow/pull/947)
* fix: stop passing `null` to `wp_kses_post` on inline-save success (removes deprecations on Quick Edit) by @GaryJones in [#948](https://github.com/Automattic/edit-flow/pull/948)

### Documentation

* docs: add AGENTS.md with structured agent guidance by @GaryJones in [#906](https://github.com/Automattic/edit-flow/pull/906)
* docs: add missing license fields to readme by @GaryJones in [#889](https://github.com/Automattic/edit-flow/pull/889)
* docs: update WordPress forums link in README by @GaryJones in [#929](https://github.com/Automattic/edit-flow/pull/929)

### Maintenance

* chore: exclude `eslint` from the Dependabot `dev-dependencies` group by @GaryJones in [#919](https://github.com/Automattic/edit-flow/pull/919)
* Routine dependency updates for npm packages and GitHub Actions

## [0.10.3] - 2026-01-12

### Added

* feat: add WordPress Playground blueprint for live preview by @GaryJones in [#885](https://github.com/Automattic/Edit-Flow/pull/885)

### Fixed

* fix: prevent Edit Flow nonce checks from killing unrelated forms by @GaryJones in [#883](https://github.com/Automattic/Edit-Flow/pull/883)
* fix: add missing imports for Extended Post Status block editor panel by @GaryJones in [#884](https://github.com/Automattic/Edit-Flow/pull/884)

### Documentation

* docs: move Development section from README to CONTRIBUTING by @GaryJones in [#880](https://github.com/Automattic/Edit-Flow/pull/880)

### Maintenance

* ci: optimise CI workflows with path filters and split tests by @GaryJones in [#881](https://github.com/Automattic/Edit-Flow/pull/881)
* test: add integration test for revision nonce handling by @GaryJones in [#879](https://github.com/Automattic/Edit-Flow/pull/879)

## [0.10.2] - 2026-01-07

### Fixed

* fix: skip revisions in notifications save to prevent nonce verification failure by @GaryJones

### Changed

* build: add .gitattributes to exclude dev files from release archives by @GaryJones

## [0.10.1] - 2026-01-07

### Fixed

* fix: correct nonce action for Classic Editor post saves by @GaryJones in [#873](https://github.com/Automattic/Edit-Flow/pull/873)
* fix: return JSON response for user group subscription AJAX saves by @GaryJones in [#874](https://github.com/Automattic/Edit-Flow/pull/874)

## [0.10.0] - 2026-01-02

This is a major update with significant bug fixes, new features, and modernised infrastructure.

**PHP Compatibility:** Minimum PHP version has been lowered from 8.0 to 7.4 for broader compatibility.

### Fixed

* fix(story-budget): respect `ef_story_budget_taxonomy_used` filter in dropdown by @GaryJones in [#861](https://github.com/Automattic/Edit-Flow/pull/861)
* fix: prevent spurious "Leave site?" warning on new posts with custom statuses by @GaryJones in [#860](https://github.com/Automattic/Edit-Flow/pull/860)
* fix: scope module asset loading to relevant pages only by @GaryJones in [#858](https://github.com/Automattic/Edit-Flow/pull/858)
* fix: allow text selection in calendar overlay without triggering drag by @GaryJones in [#857](https://github.com/Automattic/Edit-Flow/pull/857)
* fix: update post date to current time when publishing from custom status by @GaryJones in [#856](https://github.com/Automattic/Edit-Flow/pull/856)
* fix: resolve calendar drag-and-drop not persisting post date changes by @GaryJones in [#854](https://github.com/Automattic/Edit-Flow/pull/854)
* fix: guard against null return from get_edit_post_link() and get_permalink() by @GaryJones in [#853](https://github.com/Automattic/Edit-Flow/pull/853)
* fix: prevent get_custom_statuses() from corrupting WordPress's term cache by @GaryJones in [#852](https://github.com/Automattic/Edit-Flow/pull/852)
* fix: add Private option to bulk edit status dropdown by @GaryJones in [#851](https://github.com/Automattic/Edit-Flow/pull/851)
* fix: resolve stale cache causing incorrect display in custom status Quick Edit by @GaryJones in [#849](https://github.com/Automattic/Edit-Flow/pull/849)
* fix: add type guard to prevent PHP warning in preview link filter by @GaryJones in [#834](https://github.com/Automattic/Edit-Flow/pull/834)

### Added

* feat(custom-status): add status migration tool and WP-CLI commands by @GaryJones in [#859](https://github.com/Automattic/Edit-Flow/pull/859)
* feat(notifications): add Post Author and Auto-subscribed badges by @GaryJones in [#847](https://github.com/Automattic/Edit-Flow/pull/847)
* feat(story-budget): improve UX with Screen Options and collapsible categories by @GaryJones in [#846](https://github.com/Automattic/Edit-Flow/pull/846)

### Changed

* style(story-budget): refresh print stylesheet for modern WordPress by @GaryJones in [#848](https://github.com/Automattic/Edit-Flow/pull/848)

### Maintenance

* chore: remove unused VIP feature flag setting and related code by @GaryJones in [#862](https://github.com/Automattic/Edit-Flow/pull/862)
* chore: rename workflow to match plugin standards by @GaryJones in [#850](https://github.com/Automattic/Edit-Flow/pull/850)
* chore: migrate build system from webpack to wp-scripts by @GaryJones in [#845](https://github.com/Automattic/Edit-Flow/pull/845)
* chore: simplify ESLint config after eslint-plugin-wpvip fix by @GaryJones in [#844](https://github.com/Automattic/Edit-Flow/pull/844)
* ci: standardise test matrix and update readme by @GaryJones in [#840](https://github.com/Automattic/Edit-Flow/pull/840)
* chore: migrate to ESLint 9 with flat config by @GaryJones in [#839](https://github.com/Automattic/Edit-Flow/pull/839)
* chore: migrate dependabot reviewers to CODEOWNERS by @GaryJones in [#836](https://github.com/Automattic/Edit-Flow/pull/836)
* ci: Improve CI infrastructure and expand PHP compatibility by @GaryJones in [#835](https://github.com/Automattic/Edit-Flow/pull/835)
* ci: pin E2E tests to Ubuntu 22.04 for Playwright compatibility by @GaryJones in [#833](https://github.com/Automattic/Edit-Flow/pull/833)

## [0.9.9] - 2024-05-24

* Enhancements: bump lowest supported PHP version to 8.0 and lowest WordPress version to 6.0 ([#727](https://github.com/Automattic/Edit-Flow/pull/727))
* Test fix: Update ESLint configuration and format JS files ([#723](https://github.com/Automattic/Edit-Flow/pull/723))
* Enhancements: Move JS environment to node 20, upgrade packages ([#725](https://github.com/Automattic/Edit-Flow/pull/725))

## [0.9.8] - 2024-04-10

* Fix WP 5.9 deprecation notice with `who` in `WP_User_Query` ([#701](https://github.com/Automattic/Edit-Flow/pull/701))
* Add PHP 8.2 fixes ([#700](https://github.com/Automattic/Edit-Flow/pull/700))
* Bump @babel/traverse from 7.1.6 to 7.23.2 ([#714](https://github.com/Automattic/Edit-Flow/pull/714))

## [0.9.7] - 2022-08-26

* Bug fix: Allow scheduled posts to be shifted around on calendar ([#614](https://github.com/Automattic/Edit-Flow/pull/614))
* Bug fix: Add back unpublish status, small css tweak for statuses ([#613](https://github.com/Automattic/Edit-Flow/pull/613))
* Enhancements: Renaming some frontend calendar configuration variable ([#615](https://github.com/Automattic/Edit-Flow/pull/615))
* Bug fix: Swap join() with implode() for PHP 8 compatibility ([#627](https://github.com/Automattic/Edit-Flow/pull/627))
* Enhancements: Give each attribute in Edit Flow settings page a different id ([#650](https://github.com/Automattic/Edit-Flow/pull/650))
* Bug fix: Fix test_story_budget_set_number_days_filter_invalid in PHP 8.0 ([#644](https://github.com/Automattic/Edit-Flow/pull/644))
* Bug fix: Allow updating post slugs in Quick Edit and Classic Editor with a different status from published ([#648](https://github.com/Automattic/Edit-Flow/pull/648))
* Bug fix: Fix jQuery warnings as WordPress upgraded it from 1.12.4-wp to 3.5.1 ([#649](https://github.com/Automattic/Edit-Flow/pull/649))
* Enhancements: Remove redundant jQuery selector #the-list a.editinline ([#668](https://github.com/Automattic/Edit-Flow/pull/668))
* Enhancements: Remove redundant jQuery selector #toggle_details ([#669](https://github.com/Automattic/Edit-Flow/pull/669))
* Bug fix: Fixes non-variable being passed by reference ([#667](https://github.com/Automattic/Edit-Flow/pull/667))

## [0.9.6] - 2020-04-26

* Bug fix: Fix bug causing error on save button click for post after hovering over button ([#604](https://github.com/Automattic/Edit-Flow/pull/604))
* Enhancements: Bring Gutenberg to Calendar filters ([#603](https://github.com/Automattic/Edit-Flow/pull/603))
* Enhancements: Tweak styling on Calendar ([#605](https://github.com/Automattic/Edit-Flow/pull/605))

## [0.9.5] - 2020-04-08

* Bug fix: Fix bug preventing previewing posts authored by other users ([#597](https://github.com/Automattic/Edit-Flow/pull/597) -- props mallorydxw)
* Improvement: Status dropdowns are now be Edit Flow specific but filterable ([#595](https://github.com/Automattic/Edit-Flow/pull/595))
* Improvement: Support i18n in Story Budget date picker ([#569](https://github.com/Automattic/Edit-Flow/pull/569))
* Bug fix: Prevent multiple custom fields from being created ([#591](https://github.com/Automattic/Edit-Flow/pull/591))
* Bug fix: Fix slug behavior ([#575](https://github.com/Automattic/Edit-Flow/pull/575))

## [0.9.4] - 2020-02-04

* Bug fix: Move 'Customize' link in metadata metabox to inside metabox ([#590](https://github.com/Automattic/Edit-Flow/pull/590) -- props jsit)
* Bug fix: Fix ef_custom_status_list filter on get_custom_statuses ([#587](https://github.com/Automattic/Edit-Flow/pull/587) -- props jsit)
* Bug fix: Keep save button text updated, without errors ([#585](https://github.com/Automattic/Edit-Flow/pull/585) -- props WPprodigy)
* Bug fix: Add ef_week_first_day as script data to prevent echoing script tags ([#582](https://github.com/Automattic/Edit-Flow/pull/582) -- props ryelle)
* Improvement: Deprecate ef_get_comments_plus ([#581](https://github.com/Automattic/Edit-Flow/pull/581) -- props WPprodigy)
* Improvement: Cleanup block editor compatibility logic ([#580](https://github.com/Automattic/Edit-Flow/pull/580) -- props WPprodigy)
* Improvement: Display custom statuses in post states ([#579](https://github.com/Automattic/Edit-Flow/pull/579) -- props WPprodigy)
* Improvement: Clean up dashboard-note logic ([#578](https://github.com/Automattic/Edit-Flow/pull/578) -- props WPprodigy)

## [0.9.3] - 2019-12-18

* Bug fix: parse date time from numeric string instead of textual date ([#546](https://github.com/Automattic/Edit-Flow/pull/546) -- props batmoo, cojennin)
* Bug fix: ensure status friendly names are used in notifications ([#560](https://github.com/Automattic/Edit-Flow/pull/560) -- props batmoo, cojennin)
* Bug fix: fix WP Menu post title notice ([#552](https://github.com/Automattic/Edit-Flow/pull/552) -- props batmoo, cojennin)
* Updates to tests, build pipeline (props batmoo, dchymko, cojennin)

## [0.9.2] - 2019-11-24

* Bug fix: Prevent issues with scheduling and trashing posts when using the block editor ([#556](https://github.com/Automattic/Edit-Flow/pull/556) -- props cojennin, davisshaver, batmoo)

## [0.9.1] - 2019-11-04

* Bug fix: Prevent custom status from being reverted when using Gutenberg ([#521](https://github.com/Automattic/Edit-Flow/pull/521) -- props mikeyarce, batmoo)
* Bug fix: Don't break post previews when using custom statuses ([#515](https://github.com/Automattic/Edit-Flow/pull/515) -- props rebeccahum)
* Bug fix: Don't auto-subscribe the current user when notification settings are changed ([#540](https://github.com/Automattic/Edit-Flow/pull/540) -- props dchymko, jerclarke, mikeyarce)
* Bug fix: prevent fatals when editing posts on the frontend via certain plugins ([#538](https://github.com/Automattic/Edit-Flow/pull/538) -- props kjohnson, dchymko)
* Bug fix: Don't break classic editor when custom statuses are disabled ([#537](https://github.com/Automattic/Edit-Flow/pull/537) -- props batmoo, thesquaremedia)
* Bug fix: Prevent `count()` warning on PHP 7.2 ([#534](https://github.com/Automattic/Edit-Flow/pull/534) -- props batmoo, NeilWJames)
* Bug fix: Prevent multiple plugin entries on the plugins page ([#530](https://github.com/Automattic/Edit-Flow/pull/530) -- props batmoo, mboynes, joshbetz)
* Bug fix: jQuery compatibility issues ([#499](https://github.com/Automattic/Edit-Flow/pull/499) -- props jameslesliemiller)
* Dev: Fix Travis CI Tests (props dchymko)

## [0.9] - 2018-01-10

* Feature: Block Editor compatibility for Custom Status module. Props rinatkhaziev. See BLOCKS.md for details.
* Feature: new filter `ef_calendar_item_html` for Calendar module that allows to print custom markup for each day.
* UI Improvement: start removing arbitrary colors and conform to WP Color guide.
* UI Improvement: Add [NO ACCESS] and [NO EMAIL] to the list of notified users.

## [0.8.3] - 2018-06-14

* UI Improvement: Made primary buttons on Settings screen consistent with WordPress UI. Props cojennin.
* UI Improvement: Display who particularly was notified about an editorial comment. Props goodguyry, WPprodigy.
* Improvement: Updated Russian translation and documentation. Props achumakov.
* Improvement: Eliminate a few cases of raw SQL queries in favor of `date_query`. Props justnorris.
* Improvement: Cache calendar items for each user individually to prevent potential cache pollution. Props justnorris.
* Improvement: various i18n updates.
* Improvement: Move ef_story_budget_posts_query_args filter down to allow overriding the date query in Story Budget module.
* Improvement: Limit results in Calendar to 200 per page.
* Improvement: Don't generate rewrite rules for notepad as they're unused.
* Improvement: Support modifying HTML output of a Calendar day via ef_pre_calendar_single_date_item_html filter. Props cklosowski.
* Improvement: show custom post statuses in Calendar and Story Budget. Props mikeyarce.
* WordPress Coding Standards improvements and code cleanup. Props justnorris.
* Bug fix: Prevent user from removing "Draft" post status.
* Bug fix: Fix ef_pre_insert_editorial_comment filter. Props sudar.
* Bug fix: Fix PHP Warning: array_map(): Argument #2 should be an array.
* Bug fix: Always offset post times to UTC+0 for Calendars. Props justnorris.
* Bug fix: Use taxonomy when checking for term existence. Props shadyvb.
* Bug fix: Correctly handle screen options update for Story Budget columns. Props raduconst.
* Bug fix: EF_Calendar::get_beginning_of_week and EF_Calendar::get_ending_of_week should respect DST. Props FewKinG.
* Bug fix: Build home_url() previews with trailing slash. Props jeremyfelt.

## [0.8.2] - 2016-09-16

* Improvement: Updated Spanish localization. Props moucho.
* Improvement: New Swedish localization. Props Warpsmith.
* Improvement: Japanese localization 100% on translate.wordpress.org.
* Improvement: Updated Brazilian Portuguese translation. Props arthurdapaz.
* Improvement: Internationalization improvements in settings and calendar. Props robertsky.
* Improvement: Updates Travis CI to support containerization, PHP 7 and HHVM.
* Bug fix: Fix PHP warning in class-module.php. Props jerclarke.
* Bug fix: Add label to Dashboard Notes so it displays as "Dashboard Notes" when exporting.
* Bug fix: Clean up PHP code to comply with PHP Strict Standards.
* Bug fix: Removed deprecated get_currentuserinfo. Props kraftbj.
* Bug fix: Adding $post param to preview_post_link filter. Props micahwave.
* Bug fix: Calendar current_user_can capability check corrected. Props keg.
* Bug fix: Clean up custom status timestamp fix and add unit tests.
* Bug fix: Fix error messaging for module settings pages. Props natebot.
* Bug fix: Add check on user-settings.php to prevent error. Props paulabbott.
* Bug fix: Add check for empty author when sending notification. Props petenelson.
* Bug fix: Remove PHP4 constructor from screen options. Props mjangda.

## [0.8.1] - 2016-04-13

* New German localization. Props Circleview.
* New Spanish localization. Props Andrew Kurtis.
* Performance improvements for the calendar, custom statuses, and editorial metadata.
* Bug fix: Show "(no title)" on the calendar when a post doesn't have a title.
* Bug fix: Persist the future date position of a post on the calendar when a post is updated.

## [0.8] - 2013-12-19

* New feature: Dashboard Notepad.
* New feature: Double-click to create a new post on the calendar. Props bbrooks, cojennin.
* Post subscriptions are now saved via AJAX. Props cojennin.
* Subscribe to a post's updates using a quick "Follow" link.
* Assign a date and time to editorial metadata's date field. Props cojennin.
* Modify which filters are used on the calendar and story budget. Props cojennin.
* Scheduled publication time is now included in relevant email notifications. Props mattoperry.
* Calendar and story budget module descriptions link to their respective pages. Props rgalindo05.
* New Russian localization. Props te-st.ru.
* Updated Japanese localization. Props naokomc.
* Updated Dutch localization. Props kardotim.
* Bug fix: User group selection no longer appears in network admin.
* Improved slug generation when changing title of Drafts. Props natebot.
* Bug fix: Permalink slugs are now editable after initial save. Props nickdaugherty.
* Bug fix: Permit calendar filters to be properly reset.
* Bug fix: Posts, pages, custom post types can now be previewed correctly.
* Bug fix: Fix Strict Standards PHP notice with add_caps_to_role(). Props azizur.
* Bug fix: PHP compatibility issue. Props ziz.
* Bug fix: Correct calendar encoding. Props willvanwazer.
* Bug fix: Check for $screen in filter_manage_posts_column. Props styledev.
* Bug fix: Correct Edit Flow icon size. Props Fstop.
* Improvement: Add editorial metadata to the Posts screen. Props drrobotnik.
* Improvement: Visual support for MP6. Props keoshi.
* Bug fix: Catch WP_Error returning with get_terms(). Props paulgibbs.
* Improvement: Better unit testing with PHPUnit. Props willvanwazer, mbijon.
* Bug fix: Correctly close out list item in editorial comments. Props jkovis.

## [0.7.6] - 2013-01-30

* Bug fix for 3.4.2 compatibility.

## [0.7.5] - 2013-01-29

* New Japanese localization. Props naokomc.
* New French localization. Props boris-hocde.
* Allow custom post statuses to be completely disabled for a post type.
* Better implementation of editable slugs hack. Props cojennin.
* Editorial metadata names can now be up to 200 characters. Props cojennin.
* Bug fix: Load modules on 'init' for proper translation.
* Bug fix: Pagination functional again when filtering to a post type.
* Bug fix: Pre-PHP 5.2.9 array_unique() compatibility.
* Bug fix: Respect the timezone when indicating which day is Today.
* Bug fix: Calendar should work for all post types.

## [0.7.4] - 2012-11-21

* Added 'Scheduled' as one of the statuses you see in the 'Posts At A Glance' widget.
* Sort posts on the Manage Posts view by visible editorial metadata date fields.
* Modify email notifications with two filters.
* Bug fix: Proper support for unicode characters in custom status and editorial metadata descriptions.
* Bug fix: Show the proper last modified value on the story budget. Props danls.
* Bug fix: Make the jQuery UI theme more specific. Props danls.
* Bug fix: Use the proper singular label for a post type when generating notification text.
* Bug fix: Post slug now updates when the post has a custom status.
* Bug fix: When determining whether a user can change a post's status, check the 'edit_posts' cap.

## [0.7.3] - 2012-07-03

* Bug fix: Support PHP 5.2.x by removing anonymous functions.
* Bug fix: Only update user's Story Budget saved filters when the Story Budget is being viewed.

## [0.7.2] - 2012-07-03

* Users without the 'publish_posts' capability can now use and change custom statuses. Props Daniel Chesterton.
* Support for trashing posts from the calendar. Props Dan York.
* Updated codebase to use PHP5-style OOP references.
* Fixed some script and stylesheet references that had a double '//' in the URI path.
* New `edit_flow_supported_module_post_types_args` filter.

## [0.7.1] - 2012-04-11

* Show the year on the calendar and story budget if it's not the current year.
* Allow users to save post subscriptions the first time they save the post.
* Changed the behavior of notifications for the user changing a status or leaving a comment.
* New Italian localization. Props Luca Patane.
* Bug fix: Auto-subscribe the post author to their posts by default.
* Bug fix: Only show authors in the user dropdown for the calendar and the story budget.
* Bug fix: Metaboxes are registered with proper priority. Props benbalter.
* Bug fix: If a user hasn't ever opened the calendar before, the date should default to today.
* Bug fix: Prevent editorial metadata filters from stomping on others' uses.
* Bug fix: Specify a max-width on `<select>` dropdowns.

## [0.7] - 2012-01-09

* Entire plugin was rewritten into a modular architecture.
* Calendar is far more functional with drag and drop.
* Custom statuses can be drag and drop ordered with AJAX.
* Editorial Metadata terms can be ordered with AJAX.
* Story Budget shows "viewable" editorial metadata.
* Notifications/subscriptions are filtered.
* Important note: If upgrading from pre-v0.6, please upgrade to v0.6.5 first.

## [0.6.5] - 2011-09-19

* Bug fix: Workaround for a bug in core where the timestamp is set when a post is saved with a custom status.

## [0.6.4] - 2011-07-22

* Display unpublished custom statuses inline with the post title.
* New number type for editorial metadata.
* Dropped the admin option for disabling custom statuses on posts.
* Add a 'Clear' link to editorial metadata date fields.
* Bug fix: Proper support for bulk editing custom statuses.
* Bug fix: Contributor saving a new post respects the default custom status.
* Bug fix: Better respect for user roles and capabilities in Story Budget.
* Bug fix: Custom statuses in Quick Edit now work as expected.
* Bug fix: Show all taxonomy terms on the Story Budget.
* Bug fix: Display message if there are no editorial metadata fields.

## [0.6.3] - 2011-03-21

* Restored email notifications to old delivery method.
* Better approach to including files for Windows systems.
* Option to see all unpublished content on story budget and editorial calendar.

## [0.6.2] - 2011-01-26

* Bug fix: Post Titles were broken in email notifications.
* Bug fix: Bulk editing would cause editorial metadata to occasionally be deleted.

## [0.6.1] - 2011-01-09

* Custom Post Type support for custom post statuses, editorial metadata, editorial comments, notifications.
* Added search and filtering tools for user and usergroup lists.
* Email notifications are now queued to improve performance.
* Posts in calendar now have a unique classname based on the status.
* The "Posts I'm Following" widget has a cleaner look.
* Various bug fixes.

## [0.6] - 2010-11-09

* New feature: Editorial Metadata with customizable field types.
* New feature: Story Budget.
* Completely rewritten calendar view.
* Temporarily disabled QuickPitch widget.
* Bug fix: Editorial comments should no longer show up in the stock Recent Comments widget.
* Bug fix: Duplicate custom post statuses and usergroups are handled in more sane ways.

## [0.5.3] - 2010-10-06

* Fixes issue where default Custom Statuses and User Groups were returning even after being deleted.

## [0.5.1] - 2010-07-29

* Editorial calendar improvements: filter by category or author.
* QuickPitch stories get default status instead of pitch status.
* No email notifications for "Auto Draft" post status.
* Backwards compatibility with WordPress 2.9.x.

## [0.5] - 2010-07-03

* Calendar view for visualizing and spec assignments at a glance.
* Improvements for WordPress 3.0 compatibility.

## [0.4]

* Users that edit a post automatically get subscribed to that post.
* Edit Flow automatically hides editorial comments if the plugin is disabled.
* Moved default custom status additions to upgrade function.
* Bug fix: remove editorial comments from comments feed.

## [0.3.3] - 2010-02-04

* Added tooltips with descriptions to the Status dropdown and Status Filter links.
* Fixed the issue where subscribed users/usergroups were not receiving notifications.

## [0.3.2] - 2010-01-28

* Fixed fatal error if notifications were disabled.

## [0.3.1]

* Small bug fixes.

## [0.3]

* Edit Flow now requires 2.9+.
* Notification emails on status change now have specific subject lines.
* Usergroups!
* Added "Always notify admin option".
* Added option to hide the status dropdown on Post and Page edit pages.
* Added option to globally disable QuickPitch widget.
* Bug fix: Custom Status names cannot be longer than 20 chars.
* Bug fix: Deleted users are removed as subscribers from posts.

## [0.2]

* Custom Statuses are now supported for pages.
* Editorial Comments (with threading).
* Email Notifications (on post status change and editorial comment).
* Additional Post metadata.
* Quick Pitch Dashboard widget.
* Bug fix: sorting issue on Manage Posts page.

## [0.1.5]

* Ability to assign custom statuses to posts.

[0.11.2]: https://github.com/Automattic/Edit-Flow/compare/0.11.1...0.11.2
[0.11.1]: https://github.com/Automattic/Edit-Flow/compare/0.11.0...0.11.1
[0.11.0]: https://github.com/Automattic/Edit-Flow/compare/0.10.4...0.11.0
[0.10.4]: https://github.com/Automattic/Edit-Flow/compare/0.10.3...0.10.4
[0.10.3]: https://github.com/Automattic/Edit-Flow/compare/0.10.2...0.10.3
[0.10.2]: https://github.com/Automattic/Edit-Flow/compare/0.10.1...0.10.2
[0.10.1]: https://github.com/Automattic/Edit-Flow/compare/0.10.0...0.10.1
[0.10.0]: https://github.com/Automattic/Edit-Flow/compare/0.9.9...0.10.0
[0.9.9]: https://github.com/Automattic/Edit-Flow/compare/0.9.8...0.9.9
[0.9.8]: https://github.com/Automattic/Edit-Flow/compare/0.9.7...0.9.8
[0.9.7]: https://github.com/Automattic/Edit-Flow/compare/0.9.6...0.9.7
[0.9.6]: https://github.com/Automattic/Edit-Flow/compare/0.9.5...0.9.6
[0.9.5]: https://github.com/Automattic/Edit-Flow/compare/0.9.4...0.9.5
[0.9.4]: https://github.com/Automattic/Edit-Flow/compare/0.9.3...0.9.4
[0.9.3]: https://github.com/Automattic/Edit-Flow/compare/0.9.2...0.9.3
[0.9.2]: https://github.com/Automattic/Edit-Flow/compare/0.9.1...0.9.2
[0.9.1]: https://github.com/Automattic/Edit-Flow/compare/0.9...0.9.1
[0.9]: https://github.com/Automattic/Edit-Flow/compare/0.8.3...0.9
[0.8.3]: https://github.com/Automattic/Edit-Flow/compare/0.8.2...0.8.3
[0.8.2]: https://github.com/Automattic/Edit-Flow/compare/0.8.1...0.8.2
[0.8.1]: https://github.com/Automattic/Edit-Flow/compare/0.8...0.8.1
[0.8]: https://github.com/Automattic/Edit-Flow/compare/0.7.6...0.8
[0.7.6]: https://github.com/Automattic/Edit-Flow/compare/0.7.5...0.7.6
[0.7.5]: https://github.com/Automattic/Edit-Flow/compare/0.7.4...0.7.5
[0.7.4]: https://github.com/Automattic/Edit-Flow/compare/0.7.3...0.7.4
[0.7.3]: https://github.com/Automattic/Edit-Flow/compare/0.7.2...0.7.3
[0.7.2]: https://github.com/Automattic/Edit-Flow/compare/0.7.1...0.7.2
[0.7.1]: https://github.com/Automattic/Edit-Flow/compare/0.7...0.7.1
[0.7]: https://github.com/Automattic/Edit-Flow/compare/0.6.5...0.7
[0.6.5]: https://github.com/Automattic/Edit-Flow/compare/0.6.4...0.6.5
[0.6.4]: https://github.com/Automattic/Edit-Flow/compare/0.6.3...0.6.4
[0.6.3]: https://github.com/Automattic/Edit-Flow/compare/0.6.2...0.6.3
[0.6.2]: https://github.com/Automattic/Edit-Flow/compare/0.6.1...0.6.2
[0.6.1]: https://github.com/Automattic/Edit-Flow/compare/0.6...0.6.1
[0.6]: https://github.com/Automattic/Edit-Flow/compare/0.5.3...0.6
[0.5.3]: https://github.com/Automattic/Edit-Flow/compare/0.5.1...0.5.3
[0.5.1]: https://github.com/Automattic/Edit-Flow/compare/0.5...0.5.1
[0.5]: https://github.com/Automattic/Edit-Flow/compare/0.4...0.5
[0.4]: https://github.com/Automattic/Edit-Flow/compare/0.3.3...0.4
[0.3.3]: https://github.com/Automattic/Edit-Flow/compare/0.3.2...0.3.3
[0.3.2]: https://github.com/Automattic/Edit-Flow/compare/0.3.1...0.3.2
[0.3.1]: https://github.com/Automattic/Edit-Flow/compare/0.3...0.3.1
[0.3]: https://github.com/Automattic/Edit-Flow/compare/0.2...0.3
[0.2]: https://github.com/Automattic/Edit-Flow/compare/0.1.5...0.2
[0.1.5]: https://github.com/Automattic/Edit-Flow/releases/tag/0.1.5

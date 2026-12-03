# WP-CLI commands

Since 0.10.0, Edit Flow adds a `wp edit-flow custom-status` command to [WP-CLI](https://wp-cli.org/) for inspecting custom statuses and moving posts between statuses. The command is only registered while the Custom Statuses module is enabled. Run `wp help edit-flow custom-status <command>` for every option.

| Command | What it does |
| ------- | ------------ |
| `wp edit-flow custom-status list` | List the custom statuses with their slug, name, description, position and the number of posts in each. `--format=table\|csv\|json\|yaml`. |
| `wp edit-flow custom-status counts` | Count the posts of one post type in every status that has any, core statuses included, highest first. `--post-type=<type>` (default `post`) and `--format=table\|csv\|json\|yaml`. |
| `wp edit-flow custom-status migrate --from=<status> --to=<status>` | Move every post in one status to another. `--post-type=<type>` limits it to one post type, `--dry-run` reports what would move, and `--yes` skips the confirmation prompt. |

## Counting posts

The `post_count` column in `list` counts posts of every post type in that status, so it can differ from `counts`, which looks at one post type at a time.

## Migrating posts between statuses

`migrate` is for retiring a status, or merging two: move the posts out first, then delete the status on the Custom Statuses settings screen.

```bash
# See what would move.
wp edit-flow custom-status migrate --from=pitch --to=draft --dry-run

# Move them.
wp edit-flow custom-status migrate --from=pitch --to=draft --yes
```

The target must be a core status (`publish`, `pending`, `draft`, `private`, `trash` or `future`) or one of Edit Flow's custom statuses. The source isn't checked, so a mistyped `--from` finds no posts and reports that there was nothing to migrate.

Before running it on a live site, know that `migrate` changes the status directly in the database:

- No status-change hooks fire, so Edit Flow sends no notifications, and other plugins that react to status changes don't see the move.
- Moving posts to `publish` or `future` this way doesn't set their publish dates or schedule them. Publish posts from the editor, or with `wp post update`, instead.
- Without `--post-type`, posts of every post type in the source status move, not only the post types Edit Flow is enabled for.
- The whole object cache is flushed afterwards.

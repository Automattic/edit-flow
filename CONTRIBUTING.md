# Want to contribute?

So you’ve taken a liking to Edit Flow and decided you want to give back. That's awesome! We'd love to have you help.

Bug Reports
------

Find a bug in Edit Flow? Let us know about it by creating a [new issue](https://github.com/Automattic/Edit-Flow/issues). Some recommendations for filing great bug reports below.

###### Great Bug Reports

**1. Is it really a bug?**

Before filing a bug report, make sure you're running the latest versions of Edit Flow and WordPress. 

Turn off all other plugins and switch to the default WordPress theme. If you still encounter the issue then you might have found a bug.

If the issue disappears, it was probably a conflict with one of your plugins or themes. Try activating only Edit Flow and that theme or plugin to eliminate other variables. When the issue reappears, you've found the guilty party.

**2. Has the issue already been reported?**

To check if a bug has already been reported, try:
 * Checking the current [list of opened issues](https://github.com/Automattic/Edit-Flow/issues?q=is%3Aopen)
 * Looking through the [Edit Flow Support Forums](https://wordpress.org/support/plugin/edit-flow)

Not mentioned in either of those places? Doesn't appear to be caused by a conflict with another plugin or theme? You've found a bug!

**3. It's all in the details**

The more specific you can be, the easier it will be for someone to tackle the bug. 

When creating a new issue a concise summary and clear description are key. If it's been mentioned by someone else, like on the [Edit Flow Support Forums](https://wordpress.org/support/plugin/edit-flow), include a link.

Here's a sample of what a great summary looks like:

	Summary of the issue: The Edit Flow Calendar module is stuck on February 2

	Steps to reproduce:

	1. *Activate the Calendar module*
	2. *Click the "Calendar" link in the sidebar*

	Expected behavior: *The calendar should highlight today's date*

	Actual behavior: *The calendar highlights February 2 as today's date*

	Screenshots: *screenshot of behavior/error goes here*

Development Setup
------

This plugin uses `wp-env` for development and is required to run the tests written for the plugin. `wp-env` requires Docker so please ensure you have that installed on your system first. To install `wp-env`, use the following command:

```
npm -g i @wordpress/env
```

Read more about `wp-env` [here](https://www.npmjs.com/package/@wordpress/env).

This plugin also uses Composer to manage PHP dependencies. Composer can be downloaded [here](https://getcomposer.org/download/).

###### Getting started

1. Clone the plugin repo: `git clone git@github.com:Automattic/Edit-Flow.git`
2. Change to cloned directory: `cd /path/to/repo`
3. Install PHP dependencies: `composer install`
4. Install NPM dependencies: `npm install`
5. Start dev environment: `wp-env start`

###### Running tests

Ensure that the dev environment has already been started with `wp-env start`.

**PHP Integration Tests:**
1. Integration test: `composer test:integration`
2. Multisite integration test: `composer test:integration-ms`

**E2E Tests (Playwright):**
1. Run E2E tests: `npm run test-e2e`
2. Run with visible browser: `npm run test-e2e:headed`
3. Debug mode: `npm run test-e2e:debug`

**JavaScript Tests:**
1. Run unit tests: `npm run test-js`

Creating and submitting Patches
------

###### Creating the patch

If you’re fixing a bug, start by forking [Edit Flow's repository](https://github.com/Automattic/Edit-Flow) and clone that new fork of Edit Flow to your computer. Create a branch for your change from `develop`.

When writing your patch, make sure your code conforms to the [WordPress coding standards](https://make.wordpress.org/core/handbook/best-practices/coding-standards/#language-specific-standards). This guide will be used when reviewing your patch. Before submitting, run `composer cs` (PHPCS) and `npm run lint-js` (ESLint), and fix anything they report.

Also, make sure that your patch is documented correctly. Please follow the [WordPress inline documentation standards](https://make.wordpress.org/core/handbook/best-practices/inline-documentation-standards/#language-specific-standards) when documenting the code in your patch.

###### Submitting the patch

To share the changes you’ve made, you’ll need to push your changes to your repository on GitHub, and submit a pull request.

Start the first line of your commit message with a [Conventional Commits](https://www.conventionalcommits.org/) prefix (`fix:`, `feat:`, `test:`, `docs:`, `ci:`, `chore:` and so on), followed by a brief, imperative summary of about 50 characters. Go into more detail on the following lines, explaining why the change was needed rather than what changed. Keep each commit to one concern.

Not sure what to include in your commit message? Take a look at the ["Description" section of the WordPress commit message documentation](https://make.wordpress.org/core/handbook/best-practices/commit-messages/#description). There is great advice for what should be included when writing a clear, concise and relevant commit message.

Your commits must be signed. The `develop` and `main` branches only accept commits with a verified signature, so a pull request containing an unsigned commit can't be merged until it's re-signed. See GitHub's guide to [signing commits](https://docs.github.com/en/authentication/managing-commit-signature-verification/signing-commits) to set this up.

After you've committed, push to your fork and create a pull request against the `develop` branch on GitHub. Title it with the outcome, in sentence case, without a conventional commit prefix, and explain the problem first, then how the pull request solves it.

Extending Edit Flow
------

Not sure you're ready to write a patch? Why not try extending Edit Flow? The [recipes for customizing Edit Flow](docs/customizing.md) and the [hook reference](docs/hooks.md) show what you can change without touching Edit Flow's own code.

The [Edit Flow Support Forums](https://wordpress.org/support/plugin/edit-flow) often have requests to add functionality to Edit Flow. Try and see if you can create this functionality by extending Edit Flow without modifying Edit Flow core. 

It's a great way to add functionality to existing Edit Flow installations without having to go through the process of patching Edit Flow core.

(Props to Jetpack. These contributing guidelines were based on the [Contribute](https://jetpack.com/contribute/#contribute) section on the Jetpack website and the [Contributing](https://github.com/Automattic/jetpack/blob/master/.github/CONTRIBUTING.md) section in the [Jetpack GitHub repository](https://github.com/Automattic/jetpack/))

## Releases

This section is for maintainers.

Cut releases from a `release/x.y.z` branch into `main`, then push a signed tag for the version on `main`. Pushing the tag is the only release action, and starts two workflows:

- `.github/workflows/release.yml` builds the assets and publishes the GitHub release, with the `CHANGELOG.md` entry as its notes and the plugin ZIP attached.
- `.github/workflows/deploy.yml` builds the assets and deploys the plugin to WordPress.org.

Don't publish the GitHub release by hand: `release.yml` fails if the release already exists, and publishing one doesn't deploy anything. Both workflows stop if the tag doesn't match the version numbers in the code. A tag with a hyphen, such as `0.12.0-rc.1`, becomes a GitHub pre-release and isn't deployed to WordPress.org.

If a deployment fails, run the "Deploy to WordPress.org" workflow by hand with the tag. It does a dry run unless you clear the "Build and diff against SVN without committing" box.

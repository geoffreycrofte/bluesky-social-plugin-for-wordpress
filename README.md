# Social Integration for BlueSky
- Contributors: Geoffrey Crofte (@creativejuiz)
- Donate link: https://paypal.me/crofte
- Tags: BlueSky, Syndicate, Profile, Feed
- Requires at least: 5.0
- Tested up to: 6.9.1
- Requires PHP: 7.4
- Stable tag: 2.6.1
- License: GPLv2 or later
- License URI: https://www.gnu.org/licenses/gpl-2.0.html
- Official WordPress link: https://wordpress.org/plugins/social-integration-for-bluesky/


> Auto-post to Bluesky and AT Protocol networks, show your profile and latest posts in blocks, and display Bluesky replies under your posts.

## Description

This plugin provides your website with Gutenberg blocks including a configurable profile banner (followers, posts and followings counts, banner, avatar, and name) and a list of your latest posts on BlueSky.
A Shortcodes (`[bluesky_profile]` and `[bluesky_last_posts]`) and Widgets are given as well for older sites.

An option is available for the syndication of your posts for BlueSky Social. This syndication allows you to display BlueSky discussions directly in the comment section of your WordPress posts. (it's an option)

Some other included features:

* **Configurable Bluesky Profile Card**
  * Choose to display a banner, or not
  * Choose to display an avatar, or not
  * Choose to display your bio, or not
  * Choose to display your counter, or not

* **Embedded posts in the feed**
  * Youtube URL detection
  * Embedded video
  * Quote embedded
  * Link reference (embedded card with image)
  * Starterpack display
  * Gallery of images (displaying an accessible lightbox)
  * Multiple available layouts
 
* **Auto-post new WordPress posts on BlueSky**
  * Preview the post for BlueSky on WordPress pre-post checks panel (if activated)
  * Edit the future BlueSky post right in the Gutenberg editor's sidebar if needed.
  * Syndication can be triggered based on post categories: associate one or multiple account to one or multiple categories. (Include/exclude mechanics)
  * You have a "stop all syndication" option, just in case.
  * In case you unlink, or wanna link former posts, a "Link to Bluesky" feature is available right from the post editor.
 
* **Make BlueSky discussions for syndicated posts visible**
  * Activate the "Discussions" option to display Bluesky discussion even if the comment section of your posts is deactivated.
  * Choose to display only first level, or multi-level comments.
  * Choose between collasped or visible multi-level comments.
  * Choose to include photos, videos and attachments.
  * Important: people you mute or block on Bluesky won't be visible in the discussions.

* Encrypted App Password for a more secure connection.
* Cache for a more performant display and avoid BlueSky request limitations.
* Asynchronous load of data from BlueSky for a better UX.
* Dark/Light mode (by default system/user choice).
* Custom font sizing for both blocks/shortcodes.

## Bluesky and other AT Protocol networks

Bluesky is the best-known network built on the AT Protocol, an open protocol. Other providers host accounts on the same protocol, and their accounts work with this plugin too, for example:

* **Eurosky** (eurosky.social), a European provider.
* **W Social**, a European social network for verified people.
* **Blacksky** (blacksky.app), a community-run network.
* Your own server (self-hosted PDS).

Sign in with your handle (e.g. `name.eurosky.social`) and your app password: the plugin finds the server hosting your account and talks to it directly. With an e-mail address, the plugin can only sign in to accounts hosted by Bluesky.

## Available Languages

* Arabic
* Chinese (traditional & simplified)
* English (default)
* French
* German
* Italian
* Japanese
* Korean
* Portuguese (Brazil)
* Spanish
* Thai 
* Turkish

## Shortcode usage

In the shortcodes below, the complete list of attributes is displayed. You can omit them if you want, as the default values or the global values will be used if you omit them.

### Display your profile card

`[bluesky_profile theme="system" layout="default" styleclass="" displaybanner="true" displayavatar="true" displaycounters="true" displaybio="true" account_id=""]`

- `theme`: displays a different set of colors supporting dark and light modes (values: `system`, `light`, `dark`)
- `layout`: choose the profile card layout (values: `default`, `compact`)
- `styleclass`: accept any string class-valid to customise the class attribute
- `displaybanner`: either you want to display your profile banner image or not (values: `true`, `false`)
- `displayavatar`: either you want to display your profile avatar or not (values: `true`, `false`)
- `displaycounters`: either you want to display your followers, following and posts, or not (values: `true`, `false`)
- `displaybio`: either you want to display your profile description or not (values: `true`, `false`)
- `account_id`: the UUID of a specific account to display. Leave empty to use the active account (multi-account feature)

### Display the last posts

`[bluesky_last_posts displayembeds="true" noreplies="true" noreposts="true" theme="system" numberofposts="5" layout="" account_id=""]`

- `displayembeds`: either you want to display only your posts, or include the embeds too (values: `true`, `false`)
- `noreplies`: either you want to hide your replies, or include them in your feed (values: `true`, `false`)
- `noreposts`: either you want to hide your reposts, or include them in your feed (values: `true`, `false`)
- `nocounters` - Whether to hide like, repost, reply, and quote counters (value: `true`, `false`)
- `theme`: displays a different set of colors supporting dark and light modes (values: `system`, `light`, `dark`)
- `numberofposts`: any number of posts to display. (advice, don't set a too high value)
- `layout`: override the default feed layout (values: `default`, `layout_2` or `compact`). Leave empty to use the global setting
- `account_id`: the UUID of a specific account to display. Leave empty to use the active account (multi-account feature)

## AI Used

This plugin is developed with the assistance of Claude, Anthropic's AI model, through Claude Code. Claude helps with writing code, investigating bugs, security reviews and translations.

All of this happens under human control: the maintainer, Geoffrey Crofte, decides what is built, reviews and tests the changes, and is responsible for every release.

Some translations are AI-assisted. If you spot a mistake in your language, please open an issue on GitHub.

## Installation

1. Install the plugin through the WordPress plugins screen directly.
2. Activate the plugin through the 'Plugins' screen in WordPress.
3. Use the settings screen in your WordPress admin area to configure the plugin with at least your BlueSky IDs.

## Frequently Asked Questions

### Is this plugin secure?

Yes, this plugin uses a mix of secret keys, salts and OpenSSL methods to secure your BlueSky IDs.

### Do you care for performance?

No I don't. Just kidding, I do care for performance. The plugin uses caching to reduce the number of calls to the BlueSky API. It also uses asynchronous loading states (accessibility compatible) to load data.

### What are the current options?

You have some options available like multiple ways to display your profile card and posts, the number of posts to display, whether to display embedded records or not, and the theme of the profile card and posts. Since version 2.0.0 you can also set up multiple accounts, auto-syndication with category matching, and add the BlueSky discussion near your comment area.

### How do I report issues?

The plugin is new.
Be patient, and report issues via the support forum or the GitHub repository: https://github.com/geoffreycrofte/bluesky-social-plugin-for-wordpress/issues

### How do I ask for a feature support?

The plugin is new, so feel free to ask for new features or better support at: https://github.com/geoffreycrofte/bluesky-social-plugin-for-wordpress/issues
The more info you give, the better the support will be. Be patient, I work alone.

### Is this an official BlueSky Plugin

No it is not. But I'm always happy when core team developers suggest new features, ideas, or code improvements. ;)

## Screenshots

1. [The profile card in light theme](https://github.com/geoffreycrofte/bluesky-social-plugin-for-wordpress/blob/main/screenshot-1.jpg)
2. [The list of posts in light theme](https://github.com/geoffreycrofte/bluesky-social-plugin-for-wordpress/blob/main/screenshot-2.jpg)
3. [The profile card in dark theme](https://github.com/geoffreycrofte/bluesky-social-plugin-for-wordpress/blob/main/screenshot-3.jpg)
4. [The list of posts in dark theme](https://github.com/geoffreycrofte/bluesky-social-plugin-for-wordpress/blob/main/screenshot-4.jpg)
5. [The Gutenberg block lists (the last one isn't ours)](https://github.com/geoffreycrofte/bluesky-social-plugin-for-wordpress/blob/main/screenshot-5.jpg)
6. [The BlueSky Posts Feed Gutenberg options](https://github.com/geoffreycrofte/bluesky-social-plugin-for-wordpress/blob/main/screenshot-6.jpg)
7. [The BlueSky Profile Gutenberg options](https://github.com/geoffreycrofte/bluesky-social-plugin-for-wordpress/blob/main/screenshot-7.jpg)
8. [The plugin settings screen](https://github.com/geoffreycrofte/bluesky-social-plugin-for-wordpress/blob/main/screenshot-8.jpg)
9. [A post automatically shared after a WordPress publication](https://github.com/geoffreycrofte/bluesky-social-plugin-for-wordpress/blob/main/screenshot-9.jpg)
10. [A gallery and a starterpack embedding](https://github.com/geoffreycrofte/bluesky-social-plugin-for-wordpress/blob/main/screenshot-10.jpg)
11. [The lightbox when gallery images are available](https://github.com/geoffreycrofte/bluesky-social-plugin-for-wordpress/blob/main/screenshot-11.jpg)
12. [The second layout of the Post Feed](https://github.com/geoffreycrofte/bluesky-social-plugin-for-wordpress/blob/main/screenshot-12.jpg)
13. [Some other plugin settings options](https://github.com/geoffreycrofte/bluesky-social-plugin-for-wordpress/blob/main/screenshot-13.jpg)
14. [The discussion on BlueSky added to the syndicated blog post](https://github.com/geoffreycrofte/bluesky-social-plugin-for-wordpress/blob/main/screenshot-14.jpg)
15. [The "Compact" layout for the BlueSky profile banner in light and dark modes.](https://github.com/geoffreycrofte/bluesky-social-plugin-for-wordpress/blob/main/screenshot-15.jpg)
16. [The syndication options to associate categories and auto-syndication by account.](https://github.com/geoffreycrofte/bluesky-social-plugin-for-wordpress/blob/main/screenshot-16.jpg)

## Changelog

### 2.6.1
* **Bug fix**
  * Profile Card: an error returned by the account's server (a refused token, for example) was cached and shown as an empty card for up to 20 minutes. Only a valid profile is cached now, and errors cached by earlier versions are dropped.
  * Accounts on other AT Protocol servers (W Social...): renewing the session failed, so the plugin signed in again each time the access token expired.
  * When the server refuses the access token, the session is renewed and the request sent once more.
  * Right after signing in, a request running in parallel could send the token to the wrong server.
  * Profile Card: no empty image for an account without an avatar, and the handle is shown when the account has no display name.

### 2.6.0
* **New Feature**
  * Accounts hosted outside Bluesky, on other AT Protocol providers (Eurosky, W Social, Blacksky, a self-hosted server...), can be connected: the plugin finds the server hosting the account from its handle, and signs in, posts and reads there.
* **Security**
  * Requests to Bluesky and to the account's server refuse local and private network addresses.
* **Improvements**
  * The Profile Card and Posts Feed blocks use the block API version 3: they work in the iframed block editor, with their styles, and the editor no longer logs deprecation warnings about the plugin's blocks and panels.
  * The account form says "Account handle" instead of "Bluesky Handle", with examples of handles from other providers, and explains where to create an app password in any AT Protocol app.
  * Add New Account: a "Save this account" button next to "Cancel". It checks the handle and app password are filled in, then saves the settings.
* **Accessibility**
  * Each account added in the account form gets its own help texts for screen readers (they all pointed to the first account's), and the app password link says it opens in a new tab.
  * Primary buttons of the settings page use a darker blue, for a 5.6:1 contrast with their text (AA).

### 2.5.0
* **New Feature**
  * Pages and custom content types can show their Bluesky discussion too: choose them in the Discussions settings, then link a page to a Bluesky post with the "Link to Bluesky" panel. (#65)
  * Custom content types (recipes, events, products...) can be syndicated to Bluesky: choose them in the Syndication settings. Category rules have a section per content type, with its own categories (job types...); types without categories are always sent.
* **Bug fix**
  * An empty font size field now keeps the layout's own default size. Saving the settings used to force the generic size, enlarging the text of the compact profile card.
* **Improvements**
  * The Styles settings preview the profile and feed layouts, and the theme, live, before saving.
  * The theme is now chosen with visual cards instead of a drop-down list.
  * Style editor: a "Custom font sizes" switch compares the preview with the default sizes. (#20)
  * Style editor: a "Reset to default sizes" button empties the font size fields. (#19)

### 2.4.0
* **New Feature**
  * A "Load more" button can be displayed below the Post Feed (plugin setting, block option or `loadmore` shortcode attribute). Focus moves to the first new post and the result is announced to screen readers. (#36)
* **Security**
  * The post language attribute is now escaped in the Post Feed markup.
* **Bug fix**
  * A failed sign-in (wrong password, email 2FA code required, rate limit) is no longer retried on every page load, and parallel requests share a single sign-in attempt. This stops the flood of Bluesky 2FA emails. (#43)
  * A handle entered with a leading "@" (@name.bsky.social) now works. (#35)
  * The video attached to a quote post is now displayed in the Post Feed.
  * The number of posts setting was ignored when only reposts were hidden.
  * Post Feeds loaded asynchronously ignored the selected layout.
  * The rate limit reset time is no longer displayed when it is already past.
* **Improvements**
  * Turkish translation: restored the missing diacritics.

### 2.3.0
* **Security**
  * Bluesky post text is now fully escaped when it contains links, hashtags or mentions (stored XSS).
  * Syndication image upload no longer reads local files or private network addresses, and only accepts real images.
  * The colour theme value is whitelisted before being used in the profile card markup.
* **Bug fix**
  * Editing a post already syndicated to Bluesky caused a fatal error (blank edit screen) on PHP 8. (#62, #63)
  * Per-account syndication errors are now displayed, and "Retry now" only retries the failed accounts.
  * Quote posts with an attached image now display the image in the Post Feed. (#60)
  * The global Theme setting was ignored by the Posts Feed and Profile Card blocks. (#61)
  * Mentions in posts now link to the mentioned profile.
  * The "Link to Bluesky" panel showed a literal "\u2026" instead of an ellipsis.
* **Improvements**
  * Blocks get a new "Plugin setting" theme option, used by default, that follows the global Theme setting.
  * The block editor UI (blocks and sidebar panels) is now translated in all 12 languages.
  * The "Link to Bluesky" panel is now translatable.

### 2.2.1
* **Bug fix**
  * Multi-account VS Simple account set up were not managing Category Rules the same way.
  * Improve the embedded "external-media" aspect of the media box in the Post Feed. (PDF, XLS, or any document shared in a BlueSky post)

### 2.2.0
* **New Feature**
  * In case you unlink, or wanna link former posts, a "Link to Bluesky" feature is available right from the post editor.
* **Bug fix**
  * In single account set up, the categories were never saved in some cases. This is now fixed.
  * The last-post widget/block was displaying an empty link-block with no image. This should be fixed.
  * Some themes were messing with the plugin's icons. This should be fixed now.
* **Improvements**
  * Admin UX improvement.

### 2.1.1
Minor CSS improvement for some theme compatibilities.

### 2.1.0
Major translation improvements with the inclusion of multiple languages:
* Arabic
* Chinese (traditional & simplified)
* English (default)
* French
* German
* Italian
* Japanese
* Korean
* Portuguese (Brazil)
* Spanish
* Thai 
* Turkish
These languages are added thanks to the power of AI translations. If you want to fine tune these, you [can contribute](https://translate.wordpress.org/projects/wp-plugins/social-integration-for-bluesky).

### 2.0.2
Testing the Playground Live preview of the plugin (not visible from your website)

### 2.0.0
* **NEW FEATURES**
  * **Multiple accounts**
    * Add multiple accounts (optional) to a single WordPress site.
    * Check the one used for auto-syndication to send new WordPress posts to multiple BlueSky accounts
    * Pick a primary account named "Active" that will served as default account for Last Posts & Profile blocks
    * Gutenberg Last Posts & Profile blocks now have an "accounts" option to let you pick one of the registered BlueSky profiles.
    * Associate auto-syndication of a specific category to a specific Bluesky account. (include/exclude mechanics)
    * Pause all syndication with one action (just in case, for maintenance or troubleshooting)
  * **Admin UX rework**
    * Setting page improvements (Shortcodes info has migrated into About section)
    * Site Health dedicated section for this plugin
    * Clearer error messages
    * Smoother ways to fix issues.
* **Improvements**
  * **Core functions**
    * Rework of the entire codebase for a more maintainable code.
    * Asynchronous loading to improve performance in the admin and in the front-end.
    * Better cache management for the front-end display.
    * Better BlueSky limit rate management in the admin and front-end.
    * Better error message and UX in the admin area.
  * **Auto-published new posts:**
    * Added the "rich card" support for syndication: now posts in BlueSky look better with image, title, excerpt and link, with an embedded media/card.
    * Added a preview of the syndicated post into the pre-post checks panel of WordPress.
  * **Latest BlueSky Posts**
    * Counters now have the option to be displayed (likes, comments, repost, bookmarks)
* **Compatibility**
  * Tested with WordPress 6.9.
  * Fixed the issue with Gutenberg blocks not being clickable for edit. (finally T.T)

### 1.5.0
* **BlueSky Discussions:**
    * Display the BlueSky Post in the WP Post Editor below the Gutenberg editor, including link to the post, comments (discussion), and counters.
    * Added the ability to display BlueSky discussion for syndicated posts below your blog posts, including options like the depth of the answers, their display, the image content, the counters, etc. (see `Settings > BlueSky Settings > Discussions`)
    * Check in the Post List if the syndication exists (BlueSky column)

### 1.4.5
* **Bug Fix**
  * Improved compatibility with PHP7+ (parse error and warnings should disappear)

### 1.4.4
* **Bug Fix**
  * Fix the block admin preview being broken in some cases.
  * Fix a bug in layout 2 where the banner would displays in 3:1 ratio too.
* **Improvement**
  * Rename the Account Name font-size setting into Name/Pseudo and add the Handle option.
* **Compatibility**
  * Tries fixing a Spectra block compatibility

### 1.4.3
Typo fix in the Profile Widget that would block the loading of your custom styles. (sorry I was tired when published the 1.4.2)

### 1.4.2
* **Improvements**
  * Design decision: some styles are applied by default when the container of the widget/block is really small (image, padding size reduction mostly)
  *  Banner on the profile card is now always 3:1 ratio.
* **Bug fix**
  * Widget wouldn't display styles. They are now displaying them inline as a degraded solution.
  * On the Widget in layer 2 of the feed, SVG button wouldn't display properly. It's fixed.

### 1.4.1
* **Bug fix**
  * Custom font-size works on Layout 2 display name.
  * Admin better styles on input numbers and buttons.

### 1.4.0
* **Features** 
  * Pick among two feed layouts.
  * Customize font-size.
  * Decide to display Reposts or hide them.
* **Improvements**
  * Better admin plugin user interface.
  * Default CSS improvements.
  * Debug your options using `&godmode` in the setting page URL
* **Bug fix**
  * Log out from your account.

### 1.3.0
* **Features**
  * Displays links for URL and hashtags.
  * Displays Open Graph Image for embedded link cards.
  * Better empty states for new accounts.
  * Default avatar and banner for empty accounts.
* **Improvements**
  * Auto-syndication only auto-post posts created after plugin activation (🚨 existing users: you need to save your settings again)

### 1.2.0
* **Bug fix**
  * Text wrap renders better now.
  * numberofposts shortcode attribute works now.
  * displayembeds shortcode attribute works now.
* **Features**
  * Decide if you want to include images, video, links and other embeds, or not, in your feed in the global params
  * Display an accessible lightbox to display embedded images. (mostly useful for galleries)
  * Support Starterpack embed in posts

### 1.1.1
WordPress still distributing 1.0.1 instead of 1.1.0. Forcing a version number update.

### 1.1.0
* **Bug fix**:
  * Connexion with bluesky should be more consistent now.
  * Light mode in non-system mode wasn't overriding the system preference.
* **Features**:
  * Deactivate syndication for a specific post before publishing your post
  * Remove the replies from the post feed
  * Display the 2 shortcodes in demo within the admin page

### 1.0.1
Adds the proper information about the shortcodes in the setting page, the plugin description and the mini-description.

### 1.0.0
* Initial release.

## Upgrade Notice

### 2.6.1
Fixes an empty Profile Card, mostly with accounts hosted outside Bluesky (W Social...), and session renewal on those servers.

### 2.6.0
Connect accounts hosted outside Bluesky, on other AT Protocol networks (Eurosky, W Social, Blacksky, self-hosted servers). The blocks now work in the iframed block editor.

### 2.5.0
Choose which content types (pages, custom post types) are syndicated to Bluesky and show their discussion, with category rules per content type. The Styles settings preview layouts and themes live.

### 2.4.0
This update stops repeated sign-in attempts (and the Bluesky 2FA e-mails they trigger) after a failed connection, and adds an optional "Load more" button to the Post Feed. Updating is recommended.

### 2.3.0
This update fixes two security issues and a fatal error on the edit screen of syndicated posts. Updating is recommended.

### 2.0.0
This is a major update with a completely different technical way of handling multiple account.
I suggest you update to this version only if you feel like beta testing it.
Wait for 2.0.1+ if you manage a big audience website.

### 1.5.0
This new version comes with new features, a bug fix on gutenberg blocks not being clickable, and some UI improvements here and there.

### 1.4.0
Be careful, this version comes with multiple new options and behavior. Try in a safe environment before upgrading or wait for the 1.4.1.

### 1.3.0
Existing users: you need to save your settings again to ensure proper auto-syndication function.

### 1.2.0
Smalm breaking change on the shortcode attributes. Use lower cases on all the name from now on.

### 1.1.0
Important bug fix on maintaining the connexion with Bluesky Services

### 1.0.0
Initial release. Please backup your site before installing.

## Notes

This plugin is open source and licensed under GPLv2 or later. Contributions are welcome via GitHub.

## Known Bugs & Improvements

### Known Bugs
* On the Gutenberg editor, the blocks are not clickable. You need to open the block layers panel to select them. I'm working on it.

### Planned Improvements

Follow the roadmap on [Github Project](https://github.com/users/geoffreycrofte/projects/1/views/2).
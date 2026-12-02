# Annotate Source Hints

A WordPress plugin for [annotate](https://github.com/XVE-BV/rust-binary-annotate-visual-feedback-mcp), the visual feedback tool for Claude Code. You point at something on a page in the annotate window and say what should change. This plugin tells Claude which file or database record that element comes from, so it edits the right place instead of guessing.

It is for block themes. Each block's outermost element gets `data-annotate-*` attributes:

| Block | Attributes |
|---|---|
| Any block | `data-annotate-block` (the innermost block name) and `data-annotate-post` inside a post's context |
| Template part | `data-annotate-part` and `data-annotate-source`: `parts/<slug>.html` of the theme, or the database when a Site Editor copy overrides that file |
| Pattern | `data-annotate-pattern` and `data-annotate-source`: the pattern's PHP file |
| Post content | `data-annotate-source`: "database: post 12 content", so Claude edits the post rather than a theme file |

The page as a whole gets `<script type="application/json" id="annotate-context">` with the theme, the template and its file (or database copy), and the post on singular pages.

## Only where it belongs

Hints are added only when both hold:

- `wp_get_environment_type()` is `local`.
- The request has the `annotate` cookie, which the annotate window sets for the sites it opens.

Normal browsing gets the HTML untouched, and staging and production never get hints, wherever the plugin is installed.

## Install

The plugin is one PHP file with no dependencies. Pick whichever fits the site.

**Without Composer**

- As a plugin: download the [latest release](https://github.com/XVE-BV/wordpress-plugin-annotate-source-hints/releases/latest) zip and upload it under Plugins → Add New → Upload, or put this folder in `wp-content/plugins/`. Then activate it.
- As a must-use plugin, with no activation step: copy `annotate-source-hints.php` into `wp-content/mu-plugins/`.

**With Composer**

The package isn't on Packagist; add the repository and require it:

```sh
composer config repositories.annotate-source-hints vcs https://github.com/XVE-BV/wordpress-plugin-annotate-source-hints
composer require --dev xve-bv/annotate-source-hints
```

It has the type `wordpress-plugin`, so [composer/installers](https://github.com/composer/installers) puts it in `wp-content/plugins/annotate-source-hints/`. In a Bedrock project that is `web/app/plugins/`. `--dev` keeps it off production deploys that install with `--no-dev`, although the environment check already keeps it silent there.

If it is installed both ways (a plugin and a must-use copy), the first one loaded wins and the other does nothing.

## Settings

**Environment.** Hints need `WP_ENVIRONMENT_TYPE` set to `local`, in `wp-config.php` or the environment. Most local tools set it (wp-env, Local, DDEV, Lando). If yours sets nothing, WordPress reports `production` and the plugin stays quiet.

**Paths.** Paths are relative to the project root, the folder Claude Code runs in. The plugin takes the nearest folder at or above WordPress that holds a `.git` directory, which works for WordPress at the repository root, in `public/`, and in Bedrock's `web/wp`. When that guess is wrong, set the root, for example in a container that mounts WordPress without the repository around it:

```php
define( 'ANNOTATE_SOURCE_HINTS_ROOT', '/var/www/html' );
```

**Filters.**
- `annotate_source_hints_enabled` (bool) overrides when hints are added.
- `annotate_source_hints_root` (string) overrides the project root.

## Requirements

WordPress 6.2 or later and PHP 7.4 or later. A block theme gives the most hints; with a classic theme only the page template file is reported.

## License

GPL-2.0-or-later.

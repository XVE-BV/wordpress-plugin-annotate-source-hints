<?php
/**
 * Plugin Name:       Annotate Source Hints
 * Plugin URI:        https://github.com/XVE-BV/wordpress-plugin-annotate-source-hints
 * Description:       Tags each block with the file or database record it comes from, so annotate (visual feedback for Claude Code) points Claude at the right place to edit. Local environment only, and only in the annotate browser window.
 * Version:           1.0.0
 * Requires at least: 6.2
 * Requires PHP:      7.4
 * Author:            XVE
 * Author URI:        https://github.com/XVE-BV
 * License:           GPL-2.0-or-later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       annotate-source-hints
 *
 * One file, no dependencies: works as a regular plugin, as a must-use plugin
 * (drop this file into wp-content/mu-plugins) and installed with Composer.
 */

defined( 'ABSPATH' ) || exit;

// Installed twice (a plugin and a must-use copy): only the first copy loads.
// The functions are declared inside this block on purpose: PHP declares
// top-level functions when it compiles the file, before an early return
// could skip them, and a second copy would then be a fatal redeclaration.
if ( ! defined( 'ANNOTATE_SOURCE_HINTS_VERSION' ) ) {
	define( 'ANNOTATE_SOURCE_HINTS_VERSION', '1.0.0' );

	/**
	 * Whether to add hints to this request: a local environment, and the cookie
	 * the annotate window sets on the sites it opens. Normal browsing, and every
	 * environment other than local, gets the HTML untouched.
	 *
	 * Filter `annotate_source_hints_enabled` to decide differently, e.g. for a
	 * local setup that doesn't set WP_ENVIRONMENT_TYPE to 'local'.
	 */
	function annotate_source_hints_enabled(): bool {
		// Decided on first use, during rendering, so a theme's functions.php can
		// hook the filter too.
		static $enabled = null;
		if ( null === $enabled ) {
			$enabled = 'local' === wp_get_environment_type() && ! empty( $_COOKIE['annotate'] );
			$enabled = (bool) apply_filters( 'annotate_source_hints_enabled', $enabled );
		}
		return $enabled;
	}

	/**
	 * The project root, which hint paths are relative to: the folder Claude Code
	 * runs in. The nearest folder at or above WordPress that holds a .git
	 * directory, else the WordPress folder itself.
	 *
	 * Set ANNOTATE_SOURCE_HINTS_ROOT in wp-config.php, or filter
	 * `annotate_source_hints_root`, when that guess is wrong, e.g. in a container
	 * that mounts WordPress without the repository around it.
	 */
	function annotate_source_hints_root(): string {
		static $root = null;
		if ( null === $root ) {
			if ( defined( 'ANNOTATE_SOURCE_HINTS_ROOT' ) ) {
				$root = (string) ANNOTATE_SOURCE_HINTS_ROOT;
			} else {
				$root = ABSPATH;
				for ( $dir = rtrim( ABSPATH, '/\\' ); '' !== $dir && dirname( $dir ) !== $dir; $dir = dirname( $dir ) ) {
					if ( is_dir( $dir . '/.git' ) ) {
						$root = $dir;
						break;
					}
				}
			}
			$root = trailingslashit( wp_normalize_path( (string) apply_filters( 'annotate_source_hints_root', $root ) ) );
		}
		return $root;
	}

	/**
	 * A path relative to the project root, e.g. public/wp-content/themes/acme/parts/header.html.
	 */
	function annotate_source_hints_relative( string $path ): string {
		$path = wp_normalize_path( $path );
		$root = annotate_source_hints_root();
		return 0 === strpos( $path, $root ) ? substr( $path, strlen( $root ) ) : $path;
	}

	/**
	 * Where a block template or template part lives: the theme file, or the
	 * database when the Site Editor saved a copy (which then wins over the file).
	 */
	function annotate_source_hints_template_source( string $id, string $type ): string {
		$template = get_block_template( $id, $type );
		if ( $template && 'custom' === $template->source && $template->wp_id ) {
			return "database: {$type} post {$template->wp_id} (Site Editor copy, overrides the theme file)";
		}
		$folders = get_block_theme_folders();
		$slug    = substr( $id, strpos( $id, '//' ) + 2 );
		$file    = get_theme_file_path( $folders[ $type ] . '/' . $slug . '.html' );
		return file_exists( $file ) ? annotate_source_hints_relative( $file ) : $id;
	}

	/**
	 * Tags the outermost element of each block: the block name, and where its
	 * markup comes from for template parts, patterns and post content.
	 *
	 * @param string   $content  Block HTML.
	 * @param array    $block    Parsed block.
	 * @param WP_Block $instance Block instance.
	 */
	function annotate_source_hints_tag_block( $content, $block, $instance ) {
		if ( ! annotate_source_hints_enabled() || empty( $block['blockName'] ) || '' === trim( (string) $content ) ) {
			return $content;
		}
		$tags = new WP_HTML_Tag_Processor( $content );
		if ( ! $tags->next_tag() ) {
			return $content;
		}
		// Inner blocks render first, so the innermost block name wins.
		if ( null === $tags->get_attribute( 'data-annotate-block' ) ) {
			$tags->set_attribute( 'data-annotate-block', $block['blockName'] );
		}
		$attrs = $block['attrs'] ?? array();
		switch ( $block['blockName'] ) {
			case 'core/template-part':
				$theme = $attrs['theme'] ?? get_stylesheet();
				$tags->set_attribute( 'data-annotate-part', $attrs['slug'] ?? '' );
				$tags->set_attribute( 'data-annotate-source', annotate_source_hints_template_source( $theme . '//' . ( $attrs['slug'] ?? '' ), 'wp_template_part' ) );
				break;
			case 'core/pattern':
				$slug    = $attrs['slug'] ?? '';
				$pattern = WP_Block_Patterns_Registry::get_instance()->get_registered( $slug );
				$tags->set_attribute( 'data-annotate-pattern', $slug );
				// The registry doesn't always carry filePath at render time; theme
				// patterns live in patterns/<name>.php of the (child or parent) theme.
				$file = $pattern['filePath'] ?? get_theme_file_path( 'patterns/' . substr( $slug, strpos( $slug, '/' ) + 1 ) . '.php' );
				if ( $file && file_exists( $file ) ) {
					$tags->set_attribute( 'data-annotate-source', annotate_source_hints_relative( $file ) );
				}
				break;
			case 'core/post-content':
				$tags->set_attribute( 'data-annotate-source', 'database: post ' . get_the_ID() . ' content (edit the post, not a theme file)' );
				break;
		}
		if ( isset( $instance->context['postId'] ) ) {
			$tags->set_attribute( 'data-annotate-post', (string) $instance->context['postId'] );
		}
		return $tags->get_updated_html();
	}

	/**
	 * The page as a whole: theme, template and its source, and the post on singular pages.
	 */
	function annotate_source_hints_page_context() {
		if ( ! annotate_source_hints_enabled() ) {
			return;
		}
		global $_wp_current_template_id, $template;
		$context = array( 'theme' => get_stylesheet() );
		if ( $_wp_current_template_id ) {
			$context['template']        = $_wp_current_template_id;
			$context['template_source'] = annotate_source_hints_template_source( $_wp_current_template_id, 'wp_template' );
		} elseif ( $template ) {
			$context['template_source'] = annotate_source_hints_relative( $template );
		}
		if ( is_singular() ) {
			$context['post'] = get_queried_object_id();
		}
		printf(
			'<script type="application/json" id="annotate-context">%s</script>',
			wp_json_encode( $context, JSON_HEX_TAG | JSON_UNESCAPED_SLASHES )
		);
	}

	add_filter( 'render_block', 'annotate_source_hints_tag_block', 10, 3 );
	add_action( 'wp_footer', 'annotate_source_hints_page_context', 999 );
}

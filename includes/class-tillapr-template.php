<?php
/**
 * Template loader.
 *
 * @package All_Product_Reviews
 */

defined( 'ABSPATH' ) || exit;

/**
 * Loads plugin templates, allowing themes to override them.
 *
 * A theme can override any template by creating a file with the same name in
 * `your-theme/all-product-reviews/`, e.g. `your-theme/all-product-reviews/review.php`.
 */
class TILLAPR_Template {

	/**
	 * Theme directory that may contain overrides.
	 *
	 * @var string
	 */
	const THEME_DIR = 'all-product-reviews';

	/**
	 * Render a template and return its markup.
	 *
	 * @param string $template Template name without extension.
	 * @param array  $args     Data made available to the template as `$args`.
	 * @return string
	 */
	public static function get( $template, array $args = array() ) { // phpcs:ignore Generic.CodeAnalysis.UnusedFunctionParameter.FoundAfterLastUsed -- $args is exposed to the included template.
		$located = self::locate( $template );

		if ( ! $located ) {
			return '';
		}

		// Make the data available to the template as $args.
		ob_start();
		include $located;

		return (string) ob_get_clean();
	}

	/**
	 * Find a template, preferring the theme override.
	 *
	 * Sub directories are supported (`partials/head`, `items/cards`), but every
	 * path segment is validated so a template name can never escape the plugin
	 * or theme directory.
	 *
	 * @param string $template Template name without extension, optionally with a sub directory.
	 * @return string Absolute path or an empty string when not found.
	 */
	public static function locate( $template ) {
		$segments = self::safe_segments( $template );

		if ( ! $segments ) {
			return '';
		}

		$template = implode( '/', $segments );

		$override = locate_template( array( self::THEME_DIR . '/' . $template . '.php' ) );

		if ( $override ) {
			return $override;
		}

		$default = TILLAPR_PATH . 'templates/' . $template . '.php';

		return file_exists( $default ) ? $default : '';
	}

	/**
	 * Split a template name into safe path segments.
	 *
	 * @param string $template Template name.
	 * @return string[] Empty when the name is unusable.
	 */
	private static function safe_segments( $template ) {
		$template = str_replace( '\\', '/', (string) $template );
		$segments = array();

		foreach ( explode( '/', $template ) as $segment ) {
			if ( '' === $segment || '.' === $segment || '..' === $segment ) {
				continue;
			}

			if ( ! preg_match( '/^[A-Za-z0-9_-]+$/', $segment ) ) {
				return array();
			}

			$segments[] = $segment;
		}

		return $segments;
	}

	/**
	 * Render one review with the item template of a layout.
	 *
	 * @param string $layout Layout slug.
	 * @param array  $args   Data made available to the template as `$args`.
	 * @return string
	 */
	public static function get_review( $layout, array $args = array() ) { // phpcs:ignore Generic.CodeAnalysis.UnusedFunctionParameter.FoundAfterLastUsed -- $args is exposed to the included template.
		$located = self::locate_review( $layout );

		if ( ! $located ) {
			return '';
		}

		ob_start();
		include $located;

		return (string) ob_get_clean();
	}

	/**
	 * Find the review item template for a layout.
	 *
	 * Themes can override any layout at
	 * `your-theme/all-product-reviews/items/<layout>.php`. The pre-1.2
	 * `your-theme/all-product-reviews/review.php` override is still honoured
	 * for the list layout.
	 *
	 * @param string $layout Layout slug.
	 * @return string Absolute path or an empty string when not found.
	 */
	public static function locate_review( $layout ) {
		/*
		 * Derived template names such as `journal-featured` are legitimate here
		 * (they are not layouts), so validate the name as a file name rather
		 * than against the layout whitelist.
		 */
		$layout = strtolower( (string) preg_replace( '/[^A-Za-z0-9_-]/', '', (string) $layout ) );

		if ( '' === $layout ) {
			$layout = 'list';
		}

		if ( 'list' === $layout ) {
			$legacy = locate_template( array( self::THEME_DIR . '/review.php' ) );

			if ( $legacy ) {
				return $legacy;
			}
		}

		$override = locate_template( array( self::THEME_DIR . '/items/' . $layout . '.php' ) );

		if ( $override ) {
			return $override;
		}

		$default = TILLAPR_PATH . 'templates/items/' . $layout . '.php';

		if ( file_exists( $default ) ) {
			return $default;
		}

		$fallback = TILLAPR_PATH . 'templates/items/list.php';

		return file_exists( $fallback ) ? $fallback : '';
	}
}

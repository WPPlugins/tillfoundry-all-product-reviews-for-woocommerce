<?php
/**
 * Review photo support.
 *
 * Photo-review plugins commonly attach media to a review through the
 * `reviews-images` comment meta. The value is an array
 * whose entries are either media library attachment IDs (normal uploads) or
 * plain URLs (reviews imported from marketplaces such as AliExpress or Shopee).
 * Entries can be images, videos, or an embeddable link.
 *
 * The helpers below normalise both forms into a single shape so the rest of the
 * plugin never has to know which of them it is dealing with.
 *
 * @package All_Product_Reviews
 */

defined( 'ABSPATH' ) || exit;

/**
 * Comment meta key that holds the media attached to a review.
 *
 * Filter this to integrate a different photo review plugin.
 *
 * @return string
 */
function tillapr_get_review_images_meta_key() {
	/**
	 * Filters the comment meta key used to find review media.
	 *
	 * @param string $meta_key Meta key.
	 */
	return (string) apply_filters( 'tillapr_review_images_meta_key', 'reviews-images' );
}

/**
 * Get the media attached to a review.
 *
 * @param WP_Comment|int $comment Review or review ID.
 * @return array<int, array{type: string, id: int, thumb: string, full: string, alt: string}>
 */
function tillapr_get_review_images( $comment ) {
	/*
	 * Request-local memo. The featured-selection loops call this repeatedly for
	 * the same reviews, and normalising a URL entry is the expensive half of the
	 * work, so a review's media is normalised at most once per request. The key
	 * includes the raw meta hash so a meta update during the same request (an
	 * import writing media, a test changing the value) cannot serve a stale
	 * normalisation.
	 */
	static $memo = array();

	$comment = get_comment( $comment );

	if ( ! $comment ) {
		return array();
	}

	$raw = get_comment_meta( $comment->comment_ID, tillapr_get_review_images_meta_key(), true );

	if ( empty( $raw ) ) {
		return array();
	}

	$raw      = is_array( $raw ) ? $raw : array( $raw );
	$memo_key = (int) $comment->comment_ID . ':' . (int) $comment->comment_post_ID . ':' . md5( maybe_serialize( $raw ) );

	if ( ! isset( $memo[ $memo_key ] ) ) {
		$product_title = $comment->comment_post_ID ? (string) get_the_title( (int) $comment->comment_post_ID ) : '';
		$media         = array();

		foreach ( $raw as $entry ) {
			if ( is_array( $entry ) || is_object( $entry ) ) {
				continue;
			}

			$entry = is_string( $entry ) ? trim( $entry ) : $entry;
			$item  = tillapr_normalize_review_media( $entry, $product_title );

			if ( $item ) {
				$media[] = $item;
			}
		}

		$memo[ $memo_key ] = $media;
	}

	/**
	 * Filters the media found for a review.
	 *
	 * @param array      $media   Normalised media items.
	 * @param WP_Comment $comment Review.
	 */
	return (array) apply_filters( 'tillapr_review_images', $memo[ $memo_key ], $comment );
}

/**
 * Whether a stored media URL is safe to render, without resolving its host.
 *
 * `wp_http_validate_url()` performs a `gethostbyname()` lookup whenever the URL
 * host differs from the site host, which on a page of imported marketplace
 * reviews means blocking DNS during render. This check keeps the security
 * properties that matter on the render path — only http(s) and never a local or
 * literal-address host — while remaining a pure string test. A URL that passes
 * here is still subject to the provider whitelist before it can become an
 * iframe, and the templates keep their `onerror` fallback for a URL that turns
 * out to be unreachable in the browser.
 *
 * @param string $url URL to test.
 * @return bool
 */
function tillapr_is_safe_review_media_url( $url ) {
	$url = is_string( $url ) ? $url : '';

	if ( '' === $url ) {
		return false;
	}

	$parts = wp_parse_url( $url );

	if ( ! is_array( $parts ) ) {
		return false;
	}

	$scheme = isset( $parts['scheme'] ) ? strtolower( (string) $parts['scheme'] ) : '';

	if ( ! in_array( $scheme, array( 'http', 'https' ), true ) ) {
		return false;
	}

	$host = isset( $parts['host'] ) ? strtolower( (string) $parts['host'] ) : '';

	/*
	 * A trailing dot is the DNS root label: `localhost.` and `127.0.0.1.`
	 * resolve exactly like their dotless forms, but the dot makes them slip
	 * past the single-label guard and the suffix checks below. Strip it first
	 * so every later test sees the canonical name.
	 */
	$host = rtrim( $host, '.' );

	if ( '' === $host ) {
		return false;
	}

	// The bare loopback name is never a public media host.
	if ( 'localhost' === $host ) {
		return false;
	}

	// A literal IPv4/IPv6 address is never a media CDN host we want to fetch.
	$literal = trim( $host, '[]' );

	if ( false !== filter_var( $literal, FILTER_VALIDATE_IP ) ) {
		return false;
	}

	// Single-label and reserved local names cannot be a public media host.
	if ( false === strpos( $host, '.' ) ) {
		return false;
	}

	if ( '.local' === substr( $host, -6 ) || '.localhost' === substr( $host, -10 ) || '.internal' === substr( $host, -9 ) ) {
		return false;
	}

	/*
	 * FILTER_VALIDATE_IP accepts only the canonical dotted-quad, but browsers
	 * also resolve the shorthand forms `127.1`, octal `0177.0.0.1` and hex
	 * `0x7f.0.0.1`. Refuse any host whose dot-separated labels are entirely
	 * numeric or hex-shorthand before the generic hostname regex can accept
	 * them. A real hostname has at least one alphabetic label, e.g. `cdn2`,
	 * so this stays DNS-free and false-positive free.
	 */
	if ( preg_match( '/^(?:0x[0-9a-f]+|[0-9]+)(?:\.(?:0x[0-9a-f]+|[0-9]+))*$/', $host ) ) {
		return false;
	}

	// Hostnames are letters, digits, dots and hyphens; anything else is refused.
	if ( ! preg_match( '/^[a-z0-9.-]+$/', $host ) ) {
		return false;
	}

	return true;
}

/**
 * Whether a review has any displayable media.
 *
 * @param WP_Comment|int $comment Review or review ID.
 * @return bool
 */
function tillapr_review_has_images( $comment ) {
	return (bool) tillapr_get_review_images( $comment );
}

/**
 * Number of media items attached to a review.
 *
 * @param WP_Comment|int $comment Review or review ID.
 * @return int
 */
function tillapr_get_review_image_count( $comment ) {
	return count( tillapr_get_review_images( $comment ) );
}

/**
 * Normalise one stored value into a media item.
 *
 * @param mixed  $entry         Attachment ID or URL.
 * @param string $product_title Fallback alt text.
 * @return array{type: string, id: int, thumb: string, full: string, alt: string}|null
 */
function tillapr_normalize_review_media( $entry, $product_title = '' ) {
	if ( is_numeric( $entry ) ) {
		return tillapr_normalize_review_attachment( (int) $entry, $product_title );
	}

	if ( ! is_string( $entry ) || '' === $entry ) {
		return null;
	}

	return tillapr_normalize_review_url( $entry, $product_title );
}

/**
 * Normalise a media library attachment.
 *
 * @param int    $attachment_id Attachment ID.
 * @param string $product_title Fallback alt text.
 * @return array{type: string, id: int, thumb: string, full: string, alt: string}|null
 */
function tillapr_normalize_review_attachment( $attachment_id, $product_title = '' ) {
	if ( $attachment_id <= 0 || 'attachment' !== get_post_type( $attachment_id ) ) {
		return null;
	}

	$mime = (string) get_post_mime_type( $attachment_id );
	$alt  = (string) get_post_meta( $attachment_id, '_wp_attachment_image_alt', true );

	if ( '' === $alt ) {
		$alt = $product_title;
	}

	if ( 0 === strpos( $mime, 'video/' ) ) {
		$full = (string) wp_get_attachment_url( $attachment_id );

		if ( '' === $full ) {
			return null;
		}

		return array(
			'type'  => 'video',
			'id'    => $attachment_id,
			'thumb' => (string) wp_get_attachment_image_url( $attachment_id, 'medium' ),
			'full'  => $full,
			'alt'   => $alt,
		);
	}

	if ( 0 !== strpos( $mime, 'image/' ) ) {
		return null;
	}

	$full  = tillapr_get_attachment_large_url( $attachment_id );
	$thumb = (string) wp_get_attachment_image_url( $attachment_id, 'thumbnail' );

	if ( '' === $full ) {
		return null;
	}

	return array(
		'type'  => 'image',
		'id'    => $attachment_id,
		'thumb' => '' !== $thumb ? $thumb : $full,
		'full'  => $full,
		'alt'   => $alt,
	);
}

/**
 * Normalise a plain URL entry.
 *
 * @param string $url           URL.
 * @param string $product_title Fallback alt text.
 * @return array{type: string, id: int, thumb: string, full: string, alt: string}|null
 */
function tillapr_normalize_review_url( $url, $product_title = '' ) {
	$url = (string) esc_url_raw( $url );

	// Non-resolving scheme + host-shape check: no DNS lookup on the render path.
	if ( ! tillapr_is_safe_review_media_url( $url ) ) {
		return null;
	}

	$path = (string) wp_parse_url( $url, PHP_URL_PATH );
	$ext  = strtolower( (string) pathinfo( $path, PATHINFO_EXTENSION ) );

	/*
	 * A whitelisted provider link is classified before the extension branches.
	 * Every supported provider URL is extensionless (`/watch?v=...`, `/abc123`,
	 * `/123456`), so treating "no extension" as an image first made the embed
	 * branch unreachable for the links it was written for. The host whitelist
	 * still runs ahead of every embed/iframe render, so a URL stored in comment
	 * meta can never become an arbitrary iframe.
	 */
	$embed = tillapr_get_review_embed_url( $url );

	if ( '' !== $embed ) {
		return array(
			'type'  => 'embed',
			'id'    => 0,
			'thumb' => '',
			'full'  => $embed,
			'alt'   => $product_title,
		);
	}

	if ( in_array( $ext, array( 'mp4', 'm4v', 'webm', 'ogv', 'mov' ), true ) ) {
		return array(
			'type'  => 'video',
			'id'    => 0,
			'thumb' => '',
			'full'  => $url,
			'alt'   => $product_title,
		);
	}

	if ( '' === $ext || in_array( $ext, array( 'jpg', 'jpeg', 'png', 'gif', 'webp', 'avif', 'bmp' ), true ) ) {
		return array(
			'type'  => 'image',
			'id'    => 0,
			'thumb' => $url,
			'full'  => $url,
			'alt'   => $product_title,
		);
	}

	return null;
}

/**
 * Turn a whitelisted video link into an embeddable URL.
 *
 * Only known providers are accepted, so a URL stored in the comment meta can
 * never turn into an arbitrary iframe.
 *
 * @param string $url URL.
 * @return string Embed URL, or an empty string when the host is not allowed.
 */
function tillapr_get_review_embed_url( $url ) {
	$host = strtolower( (string) wp_parse_url( $url, PHP_URL_HOST ) );
	$host = (string) preg_replace( '/^www\./', '', $host );
	$path = (string) wp_parse_url( $url, PHP_URL_PATH );

	if ( 'youtu.be' === $host ) {
		$video_id = trim( $path, '/' );

		return $video_id ? 'https://www.youtube.com/embed/' . rawurlencode( $video_id ) : '';
	}

	if ( 'youtube.com' === $host || 'm.youtube.com' === $host ) {
		if ( preg_match( '#/embed/([A-Za-z0-9_-]+)#', $path, $matches ) ) {
			return 'https://www.youtube.com/embed/' . $matches[1];
		}

		parse_str( (string) wp_parse_url( $url, PHP_URL_QUERY ), $query );

		/*
		 * parse_str() turns an array-style `v[]=x` into an array, and casting
		 * that to string emits "Array to string conversion" on PHP 8 (a fatal
		 * under convertWarningsToExceptions). Refuse anything that is not a
		 * scalar before the cast, exactly as parse_args() does.
		 */
		if ( ! isset( $query['v'] ) || ! is_scalar( $query['v'] ) ) {
			return '';
		}

		return ! empty( $query['v'] ) ? 'https://www.youtube.com/embed/' . rawurlencode( (string) $query['v'] ) : '';
	}

	if ( 'vimeo.com' === $host || 'player.vimeo.com' === $host ) {
		return preg_match( '#(\d+)#', $path, $matches ) ? 'https://player.vimeo.com/video/' . $matches[1] : '';
	}

	return '';
}

/**
 * Best available URL for the large version of an attachment.
 *
 * Some photo-review plugins register a dedicated review-photo size for the
 * images they upload; use it when it exists.
 *
 * @param int $attachment_id Attachment ID.
 * @return string
 */
function tillapr_get_attachment_large_url( $attachment_id ) {
	$metadata = wp_get_attachment_metadata( $attachment_id );
	$sizes    = ( is_array( $metadata ) && ! empty( $metadata['sizes'] ) ) ? $metadata['sizes'] : array();

	foreach ( tillapr_get_review_image_large_sizes() as $size ) {
		if ( 'full' !== $size && empty( $sizes[ $size ] ) ) {
			continue;
		}

		$url = wp_get_attachment_image_url( $attachment_id, $size );

		if ( $url ) {
			return (string) $url;
		}
	}

	return (string) wp_get_attachment_url( $attachment_id );
}

/**
 * Image sizes to try, in order, for the large version of a review photo.
 *
 * @return string[]
 */
function tillapr_get_review_image_large_sizes() {
	/**
	 * Filters the image sizes used for the enlarged review photo.
	 *
	 * @param string[] $sizes Image size names.
	 */
	return (array) apply_filters( 'tillapr_review_image_large_sizes', array( 'wcpr-photo-reviews', 'medium_large', 'large', 'full' ) );
}

/**
 * Prime the caches used while rendering review media and product details.
 *
 * Without this, each attachment would cost its own database lookups (post,
 * mime type and the `_wp_attachment_metadata` meta row), and each distinct
 * product would cost term and post meta lookups for the category chips and the
 * thumbnail that the item templates ask for.
 *
 * @param WP_Comment[] $reviews Reviews about to be rendered.
 * @return void
 */
function tillapr_prime_review_image_caches( array $reviews ) {
	$meta_key       = tillapr_get_review_images_meta_key();
	$attachment_ids = array();
	$product_ids    = array();

	foreach ( $reviews as $review ) {
		if ( ! $review instanceof WP_Comment ) {
			continue;
		}

		if ( ! empty( $review->comment_post_ID ) ) {
			$product_ids[] = (int) $review->comment_post_ID;
		}

		$raw = get_comment_meta( $review->comment_ID, $meta_key, true );

		if ( empty( $raw ) || ! is_array( $raw ) ) {
			continue;
		}

		foreach ( $raw as $entry ) {
			if ( is_numeric( $entry ) ) {
				$attachment_ids[] = (int) $entry;
			}
		}
	}

	$attachment_ids = array_values( array_unique( array_filter( $attachment_ids ) ) );
	$product_ids    = array_values( array_unique( array_filter( $product_ids ) ) );

	/*
	 * Item templates call get_the_terms( $product_id, 'product_cat' ) and
	 * get_the_post_thumbnail_url(), neither of which WP_Comment_Query primes.
	 * Priming terms and post meta here is two queries for the whole page
	 * instead of roughly three per distinct product.
	 */
	if ( $product_ids ) {
		_prime_post_caches( $product_ids, true, true );

		/*
		 * get_the_post_thumbnail_url() first reads each product's
		 * `_thumbnail_id`, then asks wp_get_attachment_image_src() for the
		 * attachment. Priming the products above caches the meta, so the ids
		 * are collected without a query, and priming those attachments as a
		 * batch turns the two uncached lookups per distinct product into two
		 * queries for the whole page.
		 */
		$thumbnail_ids = array();

		foreach ( $product_ids as $product_id ) {
			$thumbnail_id = (int) get_post_meta( (int) $product_id, '_thumbnail_id', true );

			if ( $thumbnail_id > 0 ) {
				$thumbnail_ids[] = $thumbnail_id;
			}
		}

		$thumbnail_ids = array_values( array_unique( $thumbnail_ids ) );

		if ( $thumbnail_ids ) {
			_prime_post_caches( $thumbnail_ids, false, true );
		}
	}

	if ( $attachment_ids ) {
		_prime_post_caches( $attachment_ids, false, true );
	}
}

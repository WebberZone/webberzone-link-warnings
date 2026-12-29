<?php
/**
 * Affiliate Disclosure class.
 *
 * @package WebberZone\Link_Warnings
 * @since 1.8.0
 */

namespace WebberZone\Link_Warnings;

use WebberZone\Link_Warnings\Util\Hook_Registry;

// Exit if accessed directly.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Adds a disclosure notice to post content that has affiliate links.
 *
 * @since 1.8.0
 */
class Affiliate_Disclosure {

	/**
	 * Constructor.
	 *
	 * @since 1.8.0
	 */
	public function __construct() {
		Hook_Registry::add_filter( 'the_content', array( $this, 'add_slot' ), 9 );
		Hook_Registry::add_filter( 'the_content', array( $this, 'add_disclosure' ), 1000 );
	}

	/**
	 * Mark where the post text ends, before other plugins add their output below it.
	 *
	 * @since 1.8.0
	 * @param string $content Post content.
	 * @return string Content with the placeholder for a bottom disclosure.
	 */
	public function add_slot( $content ) {
		if ( 'bottom' !== wzlw_get_option( 'affiliate_disclosure_position', 'none' ) || ! $this->is_post_body() ) {
			return $content;
		}

		return $content . self::get_slot();
	}

	/**
	 * Add the disclosure to the content of a post with affiliate links.
	 *
	 * @since 1.8.0
	 * @param string $content Processed post content.
	 * @return string Content with the disclosure.
	 */
	public function add_disclosure( $content ) {
		$slot   = self::get_slot();
		$offset = strpos( $content, $slot );

		if ( false !== $offset ) {
			$content = str_replace( $slot, '', $content );
		}

		$position = wzlw_get_option( 'affiliate_disclosure_position', 'none' );
		$text     = trim( (string) wzlw_get_option( 'affiliate_disclosure_text', __( 'This post contains affiliate links. We may earn a commission if you buy through them, at no extra cost to you.', 'webberzone-link-warnings' ) ), " \f\n\r\t\v\0" );

		if ( 'none' === $position || '' === $text || ! $this->is_post_body() || 'disable' === get_post_meta( get_the_ID(), '_wzlw_disclosure', true ) ) {
			return $content;
		}

		$marker = strpos( $content, 'data-wzlw-affiliate="' . Content_Processor::get_exclusion_token() . '"' );

		if ( false === $marker ) {
			return $content;
		}

		$disclosure = '<div class="wzlw-disclosure">' . wpautop( wp_kses_post( $text ) ) . '</div>';

		if ( 'bottom' === $position ) {
			// Append if another filter rebuilt the content and dropped the placeholder.
			$offset = false === $offset ? strlen( $content ) : $offset;
		} else {
			$offset = 'before_link' === $position ? self::get_block_start( $content, $marker ) : 0;
		}

		return substr_replace( $content, $disclosure, $offset, 0 );
	}

	/**
	 * Get the placeholder for a bottom disclosure.
	 *
	 * @since 1.8.0
	 * @return string Empty element that authors cannot reproduce.
	 */
	private static function get_slot() {
		return '<div data-wzlw-slot="' . Content_Processor::get_exclusion_token() . '"></div>';
	}

	/**
	 * Check whether the content being filtered is the body of the post being viewed.
	 *
	 * Automatic excerpts and content filtered from within other post content are left alone.
	 *
	 * @since 1.8.0
	 * @return bool True for the post body.
	 */
	private function is_post_body() {
		global $wp_current_filter;

		return in_the_loop() && is_main_query() && get_the_ID() === get_queried_object_id() && ! doing_filter( 'get_the_excerpt' ) && count( array_keys( (array) $wp_current_filter, 'the_content', true ) ) < 2;
	}

	/**
	 * Get where the outermost block element around a link starts, so the notice never splits one.
	 *
	 * @since 1.8.0
	 * @param string $content Content.
	 * @param int    $marker  Offset of an attribute within the link tag.
	 * @return int Offset of the block, or of the link if no block contains it.
	 */
	private static function get_block_start( $content, $marker ) {
		$link  = (int) strrpos( substr( $content, 0, $marker ), '<' );
		$open  = array();
		$start = $link;

		preg_match_all(
			'/<!--.*?-->|<(script|style)\b.*?<\/\1>|<(\/?)(address|article|aside|blockquote|details|div|dl|figure|h[1-6]|ol|p|pre|section|table|ul)\b(?:"[^"]*"|\'[^\']*\'|[^>"\'])*>/is',
			substr( $content, 0, $link ),
			$tags,
			PREG_SET_ORDER | PREG_OFFSET_CAPTURE
		);

		foreach ( $tags as $tag ) {
			if ( empty( $tag[3][0] ) ) {
				continue;
			}

			$name = strtolower( $tag[3][0] );

			if ( '' === $tag[2][0] ) {
				if ( ! $open ) {
					$start = $tag[0][1];
				}
				$open[] = $name;
				continue;
			}

			$match = array_keys( $open, $name, true );
			if ( $match ) {
				$open = array_slice( $open, 0, end( $match ) );
			}
		}

		return $open ? $start : $link;
	}
}

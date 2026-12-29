<?php
/**
 * Content Processor class.
 *
 * Processes content to add accessibility features to links.
 *
 * @package WebberZone\Link_Warnings
 * @since 1.0.0
 */

namespace WebberZone\Link_Warnings;

// Exit if accessed directly.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

use WebberZone\Link_Warnings\Util\Hook_Registry;
use WebberZone\Link_Warnings\Util\Icon_Helper;

/**
 * Content Processor class.
 *
 * @since 1.0.0
 */
class Content_Processor {

	/**
	 * Allowed values of each per-post override, stored as _wzlw_{key} post meta.
	 *
	 * @since 1.8.0
	 * @var array<string, string[]>
	 */
	const POST_OVERRIDES = array(
		'warnings'  => array( 'disable', 'force_modal' ),
		'link_type' => array( 'external', 'affiliate' ),
	);

	/**
	 * Class that suppresses every warning on the link it is added to, on trusted content only.
	 *
	 * @since 1.8.0
	 * @var string
	 */
	const SKIP_CLASS = 'wzlw-skip-warning';

	/**
	 * Whether a link processed in this request forces the modal.
	 *
	 * @since 1.8.0
	 * @var bool
	 */
	private static $needs_modal = false;

	/**
	 * Plugin settings.
	 *
	 * @since 1.0.0
	 * @var array
	 */
	private $settings;

	/**
	 * Current site hostname.
	 *
	 * @since 1.0.0
	 * @var string
	 */
	private $site_host;

	/**
	 * Warning method that overrides every link's own while indicators are added.
	 *
	 * @since 1.7.0
	 * @var string
	 */
	private $method_override = '';

	/**
	 * Whether the content being processed comes from a source the site does not control.
	 *
	 * @since 1.7.0
	 * @var bool
	 */
	private $untrusted_source = false;

	/**
	 * Constructor.
	 *
	 * @since 1.0.0
	 */
	public function __construct() {
		$this->site_host = Link_Rules::site_host();

		Hook_Registry::add_filter( 'the_content', array( $this, 'mark_post_links' ), 12 );
		Hook_Registry::add_filter( 'the_excerpt', array( $this, 'mark_post_links' ), 12 );
		Hook_Registry::add_filter( 'the_content', array( $this, 'process_content' ), 999 );
		Hook_Registry::add_filter( 'the_excerpt', array( $this, 'process_content' ), 999 );
		Hook_Registry::add_filter( 'widget_block_content', array( $this, 'process_widget_content' ), 999, 3 );
		Hook_Registry::add_filter( 'widget_text', array( $this, 'process_widget_text' ), 999, 3 );
		Hook_Registry::add_filter( 'widget_text_content', array( $this, 'process_widget_content' ), 999, 3 );
		Hook_Registry::add_filter( 'widget_custom_html_content', array( $this, 'process_widget_content' ), 999, 3 );
		Hook_Registry::add_filter( 'wp_nav_menu', array( $this, 'process_nav_menu' ), 999, 2 );
		Hook_Registry::add_filter( 'comment_text', array( $this, 'process_comment_text' ), 999, 3 );
		Hook_Registry::add_filter( 'render_block', array( $this, 'process_template_part' ), 999, 2 );
	}

	/**
	 * Stamp the links of an overridden post, so that HTML appended later does not inherit its overrides.
	 *
	 * Runs after blocks and shortcodes. Links already owned by a nested post content pass are left alone.
	 *
	 * @since 1.8.0
	 * @param string $content Post content or excerpt.
	 * @return string Content with stamped links.
	 */
	public function mark_post_links( $content ) {
		if ( empty( $content ) || ! $this->is_post_type_enabled() || ! array_filter( self::get_post_overrides( get_the_ID() ) ) ) {
			return $content;
		}

		$token     = self::get_exclusion_token();
		$processor = new \WP_HTML_Tag_Processor( $content );

		while ( $processor->next_tag( array( 'tag_name' => 'A' ) ) ) {
			if ( empty( $processor->get_attribute( 'href' ) ) || in_array( $token, array( $processor->get_attribute( 'data-wzlw-override' ), $processor->get_attribute( 'data-wzlw-default' ), $processor->get_attribute( 'data-wzlw-token' ) ), true ) ) {
				continue;
			}
			$processor->set_attribute( 'data-wzlw-own', $token );
		}

		return $processor->get_updated_html();
	}

	/**
	 * Process content to add accessibility features.
	 *
	 * Post overrides apply only to links stamped by mark_post_links(), so a direct caller that
	 * skips it gets the site-wide behaviour.
	 *
	 * @since 1.0.0
	 * @param string $content                 Content to process.
	 * @param bool   $external_content       Whether to bypass the enabled post type check.
	 * @return string Modified content.
	 */
	public function process_content( $content, $external_content = false ) {
		if ( empty( $content ) ) {
			return $content;
		}

		// Check if current post type is enabled.
		if ( ! $external_content && ! $this->is_post_type_enabled() ) {
			return $content;
		}

		// Menus, widgets, comments and template parts must not inherit the current post's overrides.
		$overrides = self::get_post_overrides( $external_content ? 0 : get_the_ID() );

		// Load fresh settings on each content processing.
		$this->settings    = wzlw_get_settings();
		$warnings_disabled = wzlw_is_disabled_for_current_user();
		$has_disabled_link = false;
		$rules             = Link_Rules::get_rules( $this->settings );

		// Use WP_HTML_Tag_Processor to parse links.
		$processor            = new \WP_HTML_Tag_Processor( $content );
		$skip_depth           = 0;
		$force_external_depth = 0;
		$affiliate_depth      = 0;

		// Only content nested inside other post content can be claimed by an outer post's overrides.
		$is_nested = count( array_intersect( (array) $GLOBALS['wp_current_filter'], array( 'the_content', 'the_excerpt' ) ) ) > 1;

		while ( $processor->next_tag( array( 'tag_closers' => 'visit' ) ) ) {
			if ( $skip_depth > 0 ) {
				$skip_depth += $this->get_skip_depth_delta( $processor );

				if ( 0 >= $skip_depth ) {
					$skip_depth = 0;
				}
			} elseif ( $this->is_skip_wrapper_tag( $processor ) ) {
				if ( 1 === $this->get_skip_depth_delta( $processor ) ) {
					$skip_depth = 1;
				}
			}

			if ( $force_external_depth > 0 ) {
				$force_external_depth += $this->get_skip_depth_delta( $processor );

				if ( 0 >= $force_external_depth ) {
					$force_external_depth = 0;
				}
			} elseif ( $this->is_force_external_wrapper_tag( $processor ) ) {
				if ( 1 === $this->get_skip_depth_delta( $processor ) ) {
					$force_external_depth = 1;
				}
			}

			if ( $affiliate_depth > 0 ) {
				$affiliate_depth += $this->get_skip_depth_delta( $processor );

				if ( 0 >= $affiliate_depth ) {
					$affiliate_depth = 0;
				}
			} elseif ( $this->is_affiliate_wrapper_tag( $processor ) ) {
				if ( 1 === $this->get_skip_depth_delta( $processor ) ) {
					$affiliate_depth = 1;
				}
			}

			if ( 'A' !== $processor->get_tag() ) {
				continue;
			}

			// Skip closing </a> tags.
			if ( $processor->is_tag_closer() ) {
				continue;
			}

			$token  = self::get_exclusion_token();
			$is_own = $token === $processor->get_attribute( 'data-wzlw-own' );
			$processor->remove_attribute( 'data-wzlw-own' );

			$href = $processor->get_attribute( 'href' );

			// Skip if no href.
			if ( empty( $href ) ) {
				continue;
			}

			// A later pass must not reprocess a link owned by a post with an override.
			if ( $token === $processor->get_attribute( 'data-wzlw-override' ) ) {
				continue;
			}

			// The marker of an earlier pass counts even if the configured rel attributes have since added "ugc".
			$is_suppressed = $token === $processor->get_attribute( 'data-wzlw-disabled' )
				|| ( ! $this->untrusted_source
					&& $token !== $processor->get_attribute( 'data-wzlw-token' )
					&& $this->class_attribute_has_any( $processor->get_attribute( 'class' ), array( self::SKIP_CLASS ) )
					&& ! in_array( 'ugc', preg_split( '/\s+/', strtolower( (string) $processor->get_attribute( 'rel' ) ) ), true ) );

			foreach ( array( 'data-wzlw-override', 'data-wzlw-disabled', 'data-wzlw-force-modal' ) as $attribute ) {
				$processor->remove_attribute( $attribute );
			}

			// A default post's links stay open to later passes, but never take another post's override.
			if ( $token !== $processor->get_attribute( 'data-wzlw-default' ) ) {
				$processor->remove_attribute( 'data-wzlw-default' );
			}
			if ( ! $external_content && array_filter( $overrides ) ) {
				$processor->set_attribute( 'data-wzlw-override', $token );
			} elseif ( ! $external_content && $is_nested ) {
				$processor->set_attribute( 'data-wzlw-default', $token );
			}

			$check_href    = Link_Rules::normalize_href( $href );
			$link_disabled = $is_suppressed || ( $is_own && 'disable' === $overrides['warnings'] );

			if ( $link_disabled ) {
				$has_disabled_link = true;
				$processor->set_attribute( 'data-wzlw-disabled', $token );
				foreach ( array( 'data-wzlw-url', 'data-wzlw-external', 'data-wzlw-blank', 'data-wzlw-download', 'data-wzlw-redirect-url' ) as $attribute ) {
					$processor->remove_attribute( $attribute );
				}
			}

			$link_type = $is_own && $this->is_web_link( $check_href ) ? $overrides['link_type'] : '';

			// Determine if link should be processed.
			$is_affiliate = 'affiliate' === $link_type || $affiliate_depth > 0 || $this->link_has_affiliate_class( $processor );
			$is_forced    = 'external' === $link_type || $is_affiliate || $force_external_depth > 0 || $this->link_has_force_external_class( $processor );
			if ( $is_affiliate && 'none' !== ( $this->settings['affiliate_disclosure_position'] ?? 'none' ) ) {
				$processor->set_attribute( 'data-wzlw-affiliate', $token );
			}
			$rule        = Link_Rules::match( $check_href, $this->site_host, $rules );
			$rule_method = ( $rule && 'exclude' !== $rule['action'] ) ? $rule['action'] : '';
			$is_excluded = ! $is_forced && '' === $rule_method && ( null !== $rule || $this->is_excluded_domain( $check_href ) );
			$is_external = $is_forced || ( ! $is_excluded && $this->is_external_link( $check_href ) );
			$is_download = ! $is_excluded && ( $is_external || 'external' !== ( $this->settings['download_scope'] ?? 'all' ) ) && $this->is_download_link( $check_href );

			// Users with warnings disabled keep the link classification but get no rule method.
			if ( $warnings_disabled || $link_disabled ) {
				$rule_method = '';
			}

			if ( $is_excluded ) {
				$processor->set_attribute( 'data-wzlw-excluded', self::get_exclusion_token() );
				foreach ( array( 'data-wzlw-url', 'data-wzlw-external', 'data-wzlw-blank', 'data-wzlw-download', 'data-wzlw-redirect-url', 'data-wzlw-rule', 'data-wzlw-method' ) as $attribute ) {
					$processor->remove_attribute( $attribute );
				}
			} else {
				$processor->remove_attribute( 'data-wzlw-excluded' );
			}
			if ( '' === $rule_method ) {
				$processor->remove_attribute( 'data-wzlw-rule' );
				$processor->remove_attribute( 'data-wzlw-method' );
			}
			$this->apply_link_attributes( $processor, $is_external, $is_affiliate );
			$has_target     = $this->is_new_tab_target( $processor->get_attribute( 'target' ) );
			$should_process = '' !== $rule_method || $this->should_process_link( $is_external, $has_target, $is_download );

			// Inside a skip wrapper, target="_blank" links still need ARIA for accessibility
			// even when the visual icon/modal is suppressed.
			if ( ! $should_process ) {
				if ( $skip_depth > 0 && $has_target ) {
					$aria_label = $this->get_aria_label( $processor->get_attribute( 'aria-label' ) );
					if ( $aria_label ) {
						$processor->set_attribute( 'aria-label', $aria_label );
					}
				}
				continue;
			}

			// Excluded-domain links with target=_blank (scope=both): ARIA only, no icon, no modal.
			if ( $is_excluded && $has_target ) {
				$aria_label = $this->get_aria_label( $processor->get_attribute( 'aria-label' ) );
				if ( $aria_label ) {
					$processor->set_attribute( 'aria-label', $aria_label );
				}
				continue;
			}

			// A matching rule sets this link's own warning method. Users with warnings
			// disabled get none: only the screen reader text for new-tab links remains.
			$warning_method = $warnings_disabled || $link_disabled ? 'none' : ( $this->settings['warning_method'] ?? 'none' );
			if ( '' !== $rule_method ) {
				$warning_method = $rule_method;
				$processor->set_attribute( 'data-wzlw-rule', $rule['id'] );
				$processor->set_attribute( 'data-wzlw-method', $rule_method );
			}

			// A forced modal replaces the method, with an icon only if the link would have had one.
			if ( $is_own && 'force_modal' === $overrides['warnings'] && ! $warnings_disabled && ! $link_disabled ) {
				$warning_method = in_array( $warning_method, array( 'inline', 'inline_modal', 'inline_redirect' ), true ) ? 'inline_modal' : 'modal';
				$processor->set_attribute( 'data-wzlw-method', $warning_method );
				$processor->set_attribute( 'data-wzlw-force-modal', $token );
				$processor->remove_attribute( 'data-wzlw-redirect-url' );
				self::$needs_modal = true;
			}

			// Add data attributes for JavaScript handling.
			if ( in_array( $warning_method, array( 'modal', 'inline_modal', 'redirect', 'inline_redirect' ), true ) ) {
				$processor->set_attribute( 'data-wzlw-url', $check_href );
				if ( $is_external ) {
					$processor->set_attribute( 'data-wzlw-external', 'true' );
				} elseif ( $has_target ) {
					$processor->set_attribute( 'data-wzlw-blank', 'true' );
				}
				if ( $is_download ) {
					$processor->set_attribute( 'data-wzlw-download', 'true' );
				}
				if ( in_array( $warning_method, array( 'redirect', 'inline_redirect' ), true ) ) {
					// Links from untrusted sources must not become automatic open redirects. Comment
					// and user links carry rel="ugc", previews show unpublished content, and a
					// confirm-only signature from an earlier pass is never upgraded.
					$untrusted    = $this->untrusted_source
						|| ( function_exists( 'is_preview' ) && is_preview() )
						|| in_array( 'ugc', preg_split( '/\s+/', strtolower( (string) $processor->get_attribute( 'rel' ) ) ), true )
						|| false !== strpos( (string) $processor->get_attribute( 'data-wzlw-redirect-url' ), 'wzlw_confirm=1' );
					$confirm_only = $untrusted && ! Redirect_Handler::allows_auto_redirect( $check_href, $rules );
					$processor->set_attribute( 'data-wzlw-redirect-url', Redirect_Handler::get_redirect_url( $check_href, $confirm_only ) );
				}
			}

			// Add ARIA attributes for accessibility. Same-tab links don't open a new window.
			if ( $has_target ) {
				$aria_label = $this->get_aria_label( $processor->get_attribute( 'aria-label' ) );
				if ( $aria_label ) {
					$processor->set_attribute( 'aria-label', $aria_label );
				}
			}

			// Add class for styling.
			$new_classes = array( 'wzlw-processed' );
			if ( $is_external ) {
				$new_classes[] = 'wzlw-external';
			}
			if ( $is_download ) {
				$new_classes[] = 'wzlw-download';
			}
			if ( $skip_depth > 0 || $warnings_disabled || $link_disabled ) {
				$new_classes = array_merge( $new_classes, $this->parse_class_setting( 'no_icon_class', 'wzlw-no-icon' ) );
			}
			$processor->set_attribute( 'class', $this->merge_classes( $processor->get_attribute( 'class' ), $new_classes ) );
			// The marker class alone can be written by an author, so the scan also needs the token.
			$processor->set_attribute( 'data-wzlw-token', self::get_exclusion_token() );
		}

		$processed_content = $processor->get_updated_html();

		// Add visual indicators if the global method or any rule uses an inline method.
		// For users with warnings disabled, every processed link carries the no-icon class,
		// so an inline pass adds only the screen reader text for new-tab links.
		$inline_methods = array( 'inline', 'inline_modal', 'inline_redirect' );
		if ( $warnings_disabled || $has_disabled_link || in_array( $this->settings['warning_method'] ?? 'none', $inline_methods, true ) || Link_Rules::uses_action( $inline_methods, $rules ) ) {
			$this->method_override = $warnings_disabled ? 'inline' : '';
			$processed_content     = $this->add_visual_indicators( $processed_content );
			$this->method_override = '';
		}

		return $processed_content;
	}

	/**
	 * Get the whitelisted link warning overrides of a post.
	 *
	 * @since 1.8.0
	 * @param int|false $post_id Post ID.
	 * @return array{warnings: string, link_type: string} Empty strings mean the default.
	 */
	public static function get_post_overrides( $post_id ) {
		$overrides = array(
			'warnings'  => '',
			'link_type' => '',
		);

		if ( ! $post_id ) {
			return $overrides;
		}

		foreach ( self::POST_OVERRIDES as $key => $allowed ) {
			$value = get_post_meta( $post_id, '_wzlw_' . $key, true );
			if ( in_array( $value, $allowed, true ) ) {
				$overrides[ $key ] = $value;
			}
		}

		return $overrides;
	}

	/**
	 * Check whether the modal is needed for a link that forces it.
	 *
	 * @since 1.8.0
	 * @return bool True if a processed link forces the modal.
	 */
	public static function needs_modal() {
		return self::$needs_modal;
	}

	/**
	 * Check whether an href is a web page or file, not a fragment or another scheme such as mailto:.
	 *
	 * @since 1.8.0
	 * @param string $href Normalized href.
	 * @return bool True for http, https and relative URLs.
	 */
	private function is_web_link( $href ) {
		return 0 !== strpos( $href, '#' ) && ! preg_match( '/^(?!https?:)[a-z][a-z0-9+.\-]*:/i', $href );
	}

	/**
	 * Get the token that marks a link as excluded, processed or given an indicator by PHP.
	 *
	 * PHP can exclude domains through the wzlw_excluded_domains filter, which the
	 * JavaScript scan cannot repeat, so the scan trusts PHP's markers. A random token
	 * per request, also passed to the script, stops content authors from writing the
	 * markers themselves.
	 *
	 * @since 1.7.0
	 * @return string Token.
	 */
	public static function get_exclusion_token() {
		static $token = null;

		if ( null === $token ) {
			$token = bin2hex( random_bytes( 8 ) );
		}

		return $token;
	}

	/**
	 * Process block, text, and custom HTML widget output.
	 *
	 * @since 1.6.0
	 * @param string $content Widget content.
	 * @return string Modified content.
	 */
	public function process_widget_content( $content ) {
		return $this->process_external_content( $content, 'process_widgets' );
	}

	/**
	 * Process legacy Text widget output without processing it twice for visual or Custom HTML widgets.
	 *
	 * @since 1.6.0
	 * @param string $content  Widget content.
	 * @param array  $instance Widget instance settings.
	 * @param object $widget   Widget instance.
	 * @return string Modified content.
	 */
	public function process_widget_text( $content, $instance = array(), $widget = null ) {
		$is_visual = ! empty( $instance['visual'] ) && ! empty( $instance['filter'] );
		$is_visual = $is_visual || ( isset( $instance['filter'] ) && 'content' === $instance['filter'] );
		$is_custom = is_object( $widget ) && isset( $widget->id_base ) && 'custom_html' === $widget->id_base;

		if ( $is_visual || $is_custom ) {
			return $content;
		}

		return $this->process_external_content( $content, 'process_widgets' );
	}

	/**
	 * Process navigation menu output.
	 *
	 * @since 1.6.0
	 * @param string $nav_menu Navigation menu HTML.
	 * @return string Modified menu HTML.
	 */
	public function process_nav_menu( $nav_menu ) {
		return $this->process_external_content( $nav_menu, 'process_nav_menus' );
	}

	/**
	 * Process comment output.
	 *
	 * @since 1.6.0
	 * @param string $comment_text Comment HTML.
	 * @return string Modified comment HTML.
	 */
	public function process_comment_text( $comment_text ) {
		// Anyone can write a comment, and its author sees it before moderation.
		$this->untrusted_source = true;
		$comment_text           = $this->process_external_content( $comment_text, 'process_comments' );
		$this->untrusted_source = false;

		return $comment_text;
	}

	/**
	 * Process block-theme template part output.
	 *
	 * Only the complete template-part block is processed. Handling every `render_block`
	 * invocation would duplicate the post-content filter for ordinary post blocks.
	 *
	 * @since 1.6.0
	 * @param string $block_content Rendered block HTML.
	 * @param array  $block         Parsed block data.
	 * @return string Modified block HTML.
	 */
	public function process_template_part( $block_content, $block = array() ) {
		if ( 'core/template-part' !== ( $block['blockName'] ?? '' ) ) {
			return $block_content;
		}

		return $this->process_external_content( $block_content, 'process_template_parts' );
	}

	/**
	 * Process content from a non-post-content WordPress hook when enabled.
	 *
	 * @since 1.6.0
	 * @param mixed  $content    Content to process.
	 * @param string $setting_id Setting controlling this content source.
	 * @return mixed Processed content or the original value.
	 */
	private function process_external_content( $content, $setting_id ) {
		if ( ! is_string( $content ) || '' === $content || ! $this->is_frontend_request() || ! wzlw_get_option( $setting_id, true ) ) {
			return $content;
		}

		return $this->process_content( $content, true );
	}

	/**
	 * Check whether the current request renders the site frontend.
	 *
	 * Core also runs `comment_text` and `render_block` in wp-admin and in REST responses,
	 * which `is_post_type_enabled()` keeps the post content filters out of.
	 *
	 * @since 1.6.0
	 * @return bool True when the request is a frontend page load.
	 */
	private function is_frontend_request() {
		return ! is_admin() && ! wp_is_serving_rest_request();
	}

	/**
	 * Add visual indicators to processed links.
	 *
	 * @since 1.0.0
	 * @param string $content Processed content.
	 * @return string Content with visual indicators.
	 */
	private function add_visual_indicators( $content ) {
		// Use regex to find processed links and add indicators before closing tag.
		$pattern = '/<a\s+[^>]*class="[^"]*wzlw-processed[^"]*"[^>]*>(.*?)<\/a>/is';

		$content = preg_replace_callback(
			$pattern,
			array( $this, 'add_indicator_to_link' ),
			$content
		);

		return $content;
	}

	/**
	 * Check if the current tag starts a wrapper that should skip processing.
	 *
	 * @since 1.1.0
	 * @param \WP_HTML_Tag_Processor $processor HTML tag processor instance.
	 * @return bool True if the tag is a skip wrapper.
	 */
	private function is_skip_wrapper_tag( \WP_HTML_Tag_Processor $processor ) {
		if ( $processor->is_tag_closer() ) {
			return false;
		}

		$class_name = $processor->get_attribute( 'class' );

		if ( ! is_string( $class_name ) || '' === $class_name ) {
			return false;
		}

		return $this->has_skip_wrapper_class( $class_name );
	}

	/**
	 * Check if a class attribute contains the skip wrapper class.
	 *
	 * @since 1.1.0
	 * @param string $class_name Class attribute value.
	 * @return bool True if the class is present.
	 */
	private function has_skip_wrapper_class( $class_name ) {
		$wrapper_classes = $this->parse_class_setting( 'no_icon_wrapper_class', 'wzlw-no-icon-wrapper' );

		return $this->class_attribute_has_any( $class_name, $wrapper_classes );
	}

	/**
	 * Check if the current tag starts a wrapper that should force links to be treated as external.
	 *
	 * @since 1.2.0
	 * @param \WP_HTML_Tag_Processor $processor HTML tag processor instance.
	 * @return bool True if the tag is a force-external wrapper.
	 */
	private function is_force_external_wrapper_tag( \WP_HTML_Tag_Processor $processor ) {
		if ( $processor->is_tag_closer() ) {
			return false;
		}

		$class_name = $processor->get_attribute( 'class' );

		if ( ! is_string( $class_name ) || '' === $class_name ) {
			return false;
		}

		return $this->has_force_external_wrapper_class( $class_name );
	}

	/**
	 * Check if a class attribute contains the force-external wrapper class.
	 *
	 * @since 1.2.0
	 * @param string $class_name Class attribute value.
	 * @return bool True if the class is present.
	 */
	private function has_force_external_wrapper_class( $class_name ) {
		$wrapper_classes = $this->parse_class_setting( 'force_external_wrapper_class', 'wzlw-force-external-wrapper' );

		return $this->class_attribute_has_any( $class_name, $wrapper_classes );
	}

	/**
	 * Check if the current tag starts an affiliate wrapper.
	 *
	 * @since 1.5.0
	 * @param \WP_HTML_Tag_Processor $processor HTML tag processor instance.
	 * @return bool True if the tag is an affiliate wrapper.
	 */
	private function is_affiliate_wrapper_tag( \WP_HTML_Tag_Processor $processor ) {
		if ( $processor->is_tag_closer() ) {
			return false;
		}

		$class_name = $processor->get_attribute( 'class' );

		return is_string( $class_name ) && '' !== $class_name && $this->has_affiliate_wrapper_class( $class_name );
	}

	/**
	 * Check if a class attribute contains the affiliate wrapper class.
	 *
	 * @since 1.5.0
	 * @param string $class_name Class attribute value.
	 * @return bool True if the class is present.
	 */
	private function has_affiliate_wrapper_class( $class_name ) {
		$wrapper_classes = $this->parse_class_setting( 'affiliate_wrapper_class', 'wzlw-affiliate-wrapper' );

		return $this->class_attribute_has_any( $class_name, $wrapper_classes );
	}

	/**
	 * Check if an <a> tag has the force-external class directly applied.
	 *
	 * @since 1.2.0
	 * @param \WP_HTML_Tag_Processor $processor HTML tag processor instance.
	 * @return bool True if the class is present.
	 */
	private function link_has_force_external_class( \WP_HTML_Tag_Processor $processor ) {
		$force_classes = $this->parse_class_setting( 'force_external_class', 'wzlw-force-external' );

		if ( empty( $force_classes ) ) {
			return false;
		}

		return $this->class_attribute_has_any( $processor->get_attribute( 'class' ), $force_classes );
	}

	/**
	 * Check if an <a> tag has an affiliate class directly applied.
	 *
	 * @since 1.5.0
	 * @param \WP_HTML_Tag_Processor $processor HTML tag processor instance.
	 * @return bool True if the class is present.
	 */
	private function link_has_affiliate_class( \WP_HTML_Tag_Processor $processor ) {
		$affiliate_classes = $this->parse_class_setting( 'affiliate_class', 'wzlw-affiliate' );

		return $this->class_attribute_has_any( $processor->get_attribute( 'class' ), $affiliate_classes );
	}

	/**
	 * Check whether a class attribute contains any of the supplied classes.
	 *
	 * @since 1.5.0
	 * @param string|null $class_name Class attribute value.
	 * @param string[]    $classes    Classes to look for.
	 * @return bool True if a class is present.
	 */
	private function class_attribute_has_any( $class_name, array $classes ) {
		if ( empty( $classes ) || ! is_string( $class_name ) || '' === $class_name ) {
			return false;
		}

		$class_list = preg_split( '/\s+/', trim( $class_name, " \t\n\r\0\x0B" ) );

		return is_array( $class_list ) && ! empty( array_intersect( $classes, $class_list ) );
	}

	/**
	 * Get the nesting delta for skipped wrapper traversal.
	 *
	 * @since 1.1.0
	 * @param \WP_HTML_Tag_Processor $processor HTML tag processor instance.
	 * @return int Nesting delta.
	 */
	private function get_skip_depth_delta( \WP_HTML_Tag_Processor $processor ) {
		if ( $processor->is_tag_closer() ) {
			return -1;
		}

		if ( $this->tag_is_void( $processor->get_tag() ) || in_array( $processor->get_tag(), array( 'SCRIPT', 'STYLE', 'TEXTAREA', 'TITLE', 'IFRAME', 'NOEMBED', 'NOFRAMES', 'XMP' ), true ) ) {
			return 0;
		}

		return 1;
	}

	/**
	 * Check whether a tag is a void element.
	 *
	 * @since 1.1.0
	 * @param string|null $tag_name Tag name.
	 * @return bool True if the tag is a void element.
	 */
	private function tag_is_void( $tag_name ) {
		if ( ! is_string( $tag_name ) || '' === $tag_name ) {
			return false;
		}

		return in_array(
			strtoupper( $tag_name ),
			array( 'AREA', 'BASE', 'BR', 'COL', 'EMBED', 'HR', 'IMG', 'INPUT', 'LINK', 'META', 'SOURCE', 'TRACK', 'WBR' ),
			true
		);
	}

	/**
	 * Add indicator to a single link.
	 *
	 * @since 1.0.0
	 * @param array $matches Regex matches.
	 * @return string Modified link HTML.
	 */
	private function add_indicator_to_link( $matches ) {
		$link_html = $matches[0];

		// Read the opening tag's own attributes; the link text can contain anything.
		$tag = new \WP_HTML_Tag_Processor( $link_html );
		$tag->next_tag( array( 'tag_name' => 'A' ) );
		$has_target = $this->is_new_tab_target( $tag->get_attribute( 'target' ) );

		// A rule can give a link its own method; only inline methods get an indicator.
		$link_method    = $tag->get_attribute( 'data-wzlw-method' );
		$warning_method = is_string( $link_method ) && '' !== $link_method ? $link_method : ( $this->settings['warning_method'] ?? 'none' );
		$is_disabled    = self::get_exclusion_token() === $tag->get_attribute( 'data-wzlw-disabled' );
		if ( '' !== $this->method_override ) {
			$warning_method = $this->method_override;
		} elseif ( $is_disabled ) {
			$warning_method = 'inline';
		}
		if ( ! in_array( $warning_method, array( 'inline', 'inline_modal', 'inline_redirect' ), true ) ) {
			return $link_html;
		}

		// Only an indicator this request added counts as one: authors can write the same markup.
		if ( self::get_exclusion_token() === $tag->get_attribute( 'data-wzlw-indicator' ) ) {
			return $link_html;
		}
		$tag->set_attribute( 'data-wzlw-indicator', self::get_exclusion_token() );
		$marked_html = $tag->get_updated_html();

		// Check if link has the no-icon class — suppress visual indicator but
		// still add screen reader text for target="_blank" links.
		$no_icon_classes   = $this->parse_class_setting( 'no_icon_class', 'wzlw-no-icon' );
		$has_no_icon_class = false;
		if ( ! empty( $no_icon_classes ) && preg_match( '/class="([^"]*)"/', $link_html, $class_attr_match ) ) {
			$link_classes      = preg_split( '/\s+/', trim( $class_attr_match[1], " \t\n\r\0\x0B" ) );
			$has_no_icon_class = is_array( $link_classes ) && ! empty( array_intersect( $no_icon_classes, $link_classes ) );
		}
		if ( $has_no_icon_class || $is_disabled ) {
			return $has_target ? str_ireplace( '</a>', $this->get_screen_reader_text() . '</a>', $marked_html ) : $link_html;
		}

		// A visual indicator on an icon-only link breaks fixed-size icon layouts such as social buttons.
		if ( ! $this->link_has_visible_text( $matches[1] ?? '' ) ) {
			return $has_target ? str_ireplace( '</a>', $this->get_screen_reader_text() . '</a>', $marked_html ) : $link_html;
		}

		$is_download = (bool) preg_match( '/\bclass=["\'][^"\']*\bwzlw-download\b[^"\']*["\']/i', $link_html );
		$is_external = (bool) preg_match( '/\bclass=["\'][^"\']*\bwzlw-external\b[^"\']*["\']/i', $link_html );
		$indicator   = $this->get_visual_indicator( $is_download, $has_target, $is_external );

		if ( empty( $indicator ) ) {
			return $link_html;
		}

		// Insert indicator before closing </a> tag.
		return str_ireplace( '</a>', $indicator . '</a>', $marked_html );
	}

	/**
	 * Check whether a target attribute opens a new tab. HTML matches `_blank` case-insensitively.
	 *
	 * @since 1.7.0
	 * @param mixed $target Target attribute value.
	 * @return bool True if the link opens in a new tab.
	 */
	private function is_new_tab_target( $target ) {
		return is_string( $target ) && '_blank' === strtolower( $target );
	}

	/**
	 * Check whether a link's inner HTML contains visible text.
	 *
	 * @since 1.6.3
	 * @param string $inner_html Link inner HTML.
	 * @return bool True if the link has visible text.
	 */
	private function link_has_visible_text( $inner_html ) {
		$inner_html = preg_replace( '/<svg\b.*?<\/svg>/is', '', $inner_html );
		$inner_html = preg_replace( '/<span\b[^>]*class=["\'][^"\']*\bscreen-reader-text\b[^"\']*["\'][^>]*>.*?<\/span>/is', '', (string) $inner_html );
		$text       = html_entity_decode( wp_strip_all_tags( (string) $inner_html ), ENT_QUOTES, 'UTF-8' );

		return '' !== trim( $text, " \t\n\r\0\x0B\xC2\xA0" );
	}

	/**
	 * Apply configured attributes to an external or affiliate link.
	 *
	 * @since 1.5.0
	 * @param \WP_HTML_Tag_Processor $processor    HTML tag processor instance.
	 * @param bool                   $is_external  Whether the link is external.
	 * @param bool                   $is_affiliate Whether the link is an affiliate link.
	 * @return void
	 */
	private function apply_link_attributes( \WP_HTML_Tag_Processor $processor, $is_external, $is_affiliate ) {
		$attributes = array();

		if ( $is_external ) {
			$attributes = array_merge( $attributes, $this->get_link_attributes( 'external' ) );
		}

		if ( $is_affiliate ) {
			$attributes = array_merge( $attributes, $this->get_link_attributes( 'affiliate' ) );
		}

		$attributes = array_unique( $attributes );

		if ( in_array( 'target_blank', $attributes, true ) ) {
			$processor->set_attribute( 'target', '_blank' );
		}

		$rel_values = array();
		foreach ( array( 'nofollow', 'sponsored', 'ugc' ) as $rel ) {
			if ( in_array( $rel, $attributes, true ) ) {
				$rel_values[] = $rel;
			}
		}

		if ( $this->is_new_tab_target( $processor->get_attribute( 'target' ) ) ) {
			foreach ( array( 'noopener', 'noreferrer' ) as $rel ) {
				if ( in_array( $rel, $attributes, true ) ) {
					$rel_values[] = $rel;
				}
			}
		}

		if ( ! empty( $rel_values ) ) {
			$existing_rel = (string) $processor->get_attribute( 'rel' );
			$existing_rel = preg_split( '/\s+/', trim( $existing_rel, " \t\n\r\0\x0B" ) );
			if ( ! is_array( $existing_rel ) ) {
				$existing_rel = array();
			}
			$existing_rel = array_filter( $existing_rel );
			$known_rel    = array_map( 'strtolower', $existing_rel );
			foreach ( $rel_values as $rel_value ) {
				if ( ! in_array( strtolower( $rel_value ), $known_rel, true ) ) {
					$existing_rel[] = $rel_value;
					$known_rel[]    = strtolower( $rel_value );
				}
			}
			$processor->set_attribute( 'rel', implode( ' ', $existing_rel ) );
		}
	}

	/**
	 * Get the configured attributes for a link type.
	 *
	 * @since 1.5.0
	 * @param string $link_type External or affiliate.
	 * @return string[] Attribute identifiers.
	 */
	private function get_link_attributes( $link_type ) {
		$attributes = $this->settings[ 'link_attributes_' . $link_type ] ?? array();

		if ( ! is_array( $attributes ) ) {
			$attributes = wp_parse_list( $attributes );
		}

		return array_intersect( $attributes, array( 'nofollow', 'sponsored', 'ugc', 'target_blank', 'noopener', 'noreferrer' ) );
	}

	/**
	 * Get visual indicator HTML.
	 *
	 * @since 1.0.0
	 * @param bool $is_download Whether the link points to a configured download extension.
	 * @param bool $has_target  Whether the link opens in a new tab.
	 * @param bool $is_external Whether the link is external.
	 * @return string Indicator HTML.
	 */
	private function get_visual_indicator( $is_download = false, $has_target = true, $is_external = false ) {
		$visual             = $this->settings['visual_indicator'] ?? 'icon';
		$screen_reader_text = $has_target ? $this->get_screen_reader_text() : '';

		if ( 'none' === $visual ) {
			return $screen_reader_text;
		}

		$indicator = '';

		// Add screen reader text.
		$indicator .= $screen_reader_text;

		// Add visual elements.
		if ( 'icon' === $visual || 'both' === $visual ) {
			// Icon is added via CSS ::before pseudo-element using CSS variable.
			$icon_class = $is_download ? 'wzlw-icon wzlw-download-icon' : 'wzlw-icon';
			// New-tab links have screen reader text; on same-tab links the icon is the only cue.
			$label = '';
			if ( ! $has_target && $is_download ) {
				$label = __( 'Download', 'webberzone-link-warnings' );
			} elseif ( ! $has_target && $is_external ) {
				$label = __( 'External link', 'webberzone-link-warnings' );
			}
			$a11y       = '' === $label ? 'aria-hidden="true"' : 'role="img" aria-label="' . esc_attr( $label ) . '"';
			$indicator .= '<span class="' . $icon_class . '" ' . $a11y . '></span>';
		}

		if ( 'text' === $visual || 'both' === $visual ) {
			$text       = $this->settings['indicator_text'] ?? __( '(opens in new window)', 'webberzone-link-warnings' );
			$indicator .= '<span class="wzlw-text" aria-hidden="true">' . esc_html( $text ) . '</span>';
		}

		return $indicator;
	}

	/**
	 * Get screen reader text.
	 *
	 * @since 1.0.0
	 * @return string Screen reader HTML.
	 */
	private function get_screen_reader_text() {
		$text = $this->settings['screen_reader_text'] ?? __( 'Opens in a new window', 'webberzone-link-warnings' );
		return '<span class="screen-reader-text">' . esc_html( $text ) . '</span>';
	}

	/**
	 * Get ARIA label for link.
	 *
	 * @since 1.0.0
	 * @param string|null $existing_label Existing ARIA label.
	 * @return string|null ARIA label.
	 */
	private function get_aria_label( $existing_label ) {
		$screen_reader_text = $this->settings['screen_reader_text'] ?? __( 'Opens in a new window', 'webberzone-link-warnings' );

		if ( $existing_label ) {
			// The same markup can reach this more than once via nested content filters.
			if ( '' !== $screen_reader_text && substr( $existing_label, -strlen( $screen_reader_text ) ) === $screen_reader_text ) {
				return $existing_label;
			}

			return $existing_label . ', ' . $screen_reader_text;
		}

		return null; // Let the screen reader text span handle it.
	}

	/**
	 * Merge class names into an existing class attribute without duplicating them.
	 *
	 * @since 1.6.0
	 * @param string|null $existing_class Existing class attribute value.
	 * @param string[]    $new_classes    Class names to add.
	 * @return string Merged class attribute value.
	 */
	private function merge_classes( $existing_class, array $new_classes ) {
		$classes = array();

		if ( is_string( $existing_class ) && '' !== trim( $existing_class, " \t\n\r\0\x0B" ) ) {
			$classes = preg_split( '/\s+/', trim( $existing_class, " \t\n\r\0\x0B" ) );
			$classes = is_array( $classes ) ? $classes : array();
		}

		return implode( ' ', array_unique( array_merge( $classes, $new_classes ) ) );
	}

	/**
	 * Check if link is external.
	 *
	 * @since 1.0.0
	 * @param string $url URL to check.
	 * @return bool True if external.
	 */
	private function is_external_link( $url ) {
		// Handle relative URLs.
		if ( ( 0 === strpos( $url, '/' ) && 0 !== strpos( $url, '//' ) ) || 0 === strpos( $url, '#' ) || 0 === strpos( $url, '?' ) ) {
			return false;
		}

		// Parse URL.
		$parsed_url = wp_parse_url( $url );

		if ( ! isset( $parsed_url['host'] ) ) {
			return false;
		}

		$link_host = strtolower( rtrim( $parsed_url['host'], '.' ) );

		// Check if it's the same as site host.
		if ( $link_host === $this->site_host ) {
			return false;
		}

		return true;
	}

	/**
	 * Check if a URL's host matches the excluded domains list.
	 *
	 * Unlike is_external_link(), this does not check the site host — it only
	 * tests whether the domain is explicitly excluded. Used to detect
	 * excluded-domain target=_blank links under scope=both.
	 *
	 * @since 1.5.0
	 * @param string $url URL to check.
	 * @return bool True if the host matches an excluded domain entry.
	 */
	private function is_excluded_domain( string $url ): bool {
		if ( ( 0 === strpos( $url, '/' ) && 0 !== strpos( $url, '//' ) ) || 0 === strpos( $url, '#' ) || 0 === strpos( $url, '?' ) ) {
			return false;
		}

		$parsed_url = wp_parse_url( $url );
		if ( ! isset( $parsed_url['host'] ) ) {
			return false;
		}

		$link_host = strtolower( rtrim( $parsed_url['host'], '.' ) );

		// Check excluded domains.
		$excluded_domains = $this->settings['excluded_domains'] ?? '';

		if ( is_string( $excluded_domains ) ) {
			$excluded_domains = array_filter( array_map( 'trim', explode( "\n", $excluded_domains ) ) );
		}

		// Strip scheme and path — keep only the hostname for matching.
		$excluded_domains = array_filter(
			array_map(
				function ( $domain ) {
					$parsed = wp_parse_url( $domain );
					if ( ! empty( $parsed['host'] ) ) {
						return strtolower( $parsed['host'] );
					}
					// No scheme present; strip any trailing slashes/paths.
					return strtolower( strtok( rtrim( $domain, '/' ), '/' ) );
				},
				$excluded_domains
			)
		);

		/**
		 * Filter the excluded domains.
		 *
		 * @since 1.0.0
		 *
		 * @param array  $excluded_domains Array of excluded domains.
		 * @param string $link_host        The link host being checked.
		 */
		$excluded_domains = apply_filters( 'wzlw_excluded_domains', $excluded_domains, $link_host ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound

		foreach ( $excluded_domains as $domain ) {
			if ( 0 === strpos( $domain, '*.' ) ) {
				// *.example.com — matches subdomains only, not the base domain itself.
				$base = substr( $domain, 2 );
				if ( $base && substr( $link_host, -( strlen( $base ) + 1 ) ) === '.' . $base ) {
					return true;
				}
			} elseif ( $link_host === $domain ) {
				return true;
			}
		}

		return false;
	}

	/**
	 * Determine if link should be processed.
	 *
	 * @since 1.0.0
	 * @param bool $is_external Whether link is external.
	 * @param bool $has_target  Whether link has target="_blank".
	 * @param bool $is_download Whether link points to a configured download extension.
	 * @return bool True if should be processed.
	 */
	private function should_process_link( $is_external, $has_target, $is_download = false ) {
		$scope = isset( $this->settings['scope'] ) ? $this->settings['scope'] : 'external';

		switch ( $scope ) {
			case 'external':
				return $is_external || $is_download;

			case 'both':
				return $is_external || $is_download || $has_target;

			default:
				return $is_external;
		}
	}

	/**
	 * Check if a URL points to a configured downloadable file type.
	 *
	 * @since 1.6.0
	 * @param string $url URL to check.
	 * @return bool True if the URL ends with a configured file extension.
	 */
	private function is_download_link( string $url ): bool {
		$parsed_url = wp_parse_url( $url );

		if ( ! is_array( $parsed_url ) || empty( $parsed_url['path'] ) ) {
			return false;
		}

		if ( ! empty( $parsed_url['scheme'] ) && ! in_array( strtolower( $parsed_url['scheme'] ), array( 'http', 'https' ), true ) ) {
			return false;
		}

		if ( ! empty( $parsed_url['scheme'] ) && empty( $parsed_url['host'] ) ) {
			return false;
		}

		$path = rtrim( rawurldecode( (string) $parsed_url['path'] ), '/' );
		if ( ! preg_match( '/\.([a-z0-9]+)$/i', $path, $matches ) ) {
			return false;
		}

		return in_array( strtolower( $matches[1] ), $this->get_download_extensions(), true );
	}

	/**
	 * Get configured downloadable file extensions.
	 *
	 * @since 1.6.0
	 * @return string[] Normalized file extensions.
	 */
	private function get_download_extensions(): array {
		$raw = isset( $this->settings['download_extensions'] ) ? $this->settings['download_extensions'] : 'pdf, zip, doc, docx, xls, xlsx, exe, dmg';

		if ( ! is_string( $raw ) ) {
			return array();
		}

		$extensions = preg_split( '/[\s,]+/', strtolower( $raw ), -1, PREG_SPLIT_NO_EMPTY );
		if ( ! is_array( $extensions ) ) {
			return array();
		}

		$extensions = array_map(
			static function ( $extension ) {
				return ltrim( trim( $extension, " \t\n\r\0\x0B" ), '.' );
			},
			$extensions
		);

		return array_values(
			array_unique(
				array_filter(
					$extensions,
					static function ( $extension ) {
						return (bool) preg_match( '/^[a-z0-9]+$/', $extension );
					}
				)
			)
		);
	}

	/**
	 * Parse a comma-separated class setting into a trimmed array of class names.
	 *
	 * @since 1.5.0
	 * @param string $setting_key Setting key.
	 * @param string $fallback    Fallback value if setting is not set.
	 * @return string[]
	 */
	private function parse_class_setting( string $setting_key, string $fallback ): array {
		$raw = isset( $this->settings[ $setting_key ] ) ? $this->settings[ $setting_key ] : $fallback;
		return array_values( array_filter( array_map( 'trim', explode( ',', $raw ) ) ) );
	}

	/**
	 * Check if current post type is enabled.
	 *
	 * @since 1.0.0
	 * @return bool True if enabled.
	 */
	private function is_post_type_enabled() {
		if ( ! is_singular() ) {
			return false;
		}

		$settings = wzlw_get_settings();
		$enabled  = $settings['enabled_post_types'] ?? array( 'post', 'page' );

		if ( is_string( $enabled ) ) {
			$enabled = array_filter( array_map( 'trim', explode( ',', $enabled ) ) );
		}
		$current_type = get_post_type();

		return in_array( $current_type, $enabled, true );
	}
}

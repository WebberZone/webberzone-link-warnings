<?php
/**
 * Metabox class.
 *
 * @package WebberZone\Link_Warnings\Admin
 * @since 1.8.0
 */

namespace WebberZone\Link_Warnings\Admin;

use WebberZone\Link_Warnings\Admin\Settings\Metabox_API;
use WebberZone\Link_Warnings\Content_Processor;
use WebberZone\Link_Warnings\Util\Hook_Registry;

// Exit if accessed directly.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Meta box for the per-post link warning overrides.
 *
 * @since 1.8.0
 */
class Metabox {

	/**
	 * Key of the posted meta box fields.
	 *
	 * @since 1.8.0
	 * @var string
	 */
	const SETTINGS_KEY = 'wzlw_meta';

	/**
	 * Constructor.
	 *
	 * @since 1.8.0
	 */
	public function __construct() {
		Hook_Registry::add_action( 'admin_menu', array( $this, 'initialise_metaboxes' ) );
		Hook_Registry::add_filter( 'wzlw_meta_key', array( $this, 'sanitize_meta' ) );
	}

	/**
	 * Register the meta box for each enabled post type.
	 *
	 * @since 1.8.0
	 */
	public function initialise_metaboxes(): void {
		$post_types = wzlw_get_option( 'enabled_post_types', 'post,page' );
		if ( is_string( $post_types ) ) {
			$post_types = array_filter( array_map( 'trim', explode( ',', $post_types ) ) );
		}

		foreach ( (array) $post_types as $post_type ) {
			$metabox = new Metabox_API(
				array(
					'settings_key'        => self::SETTINGS_KEY,
					'prefix'              => 'wzlw',
					'post_type'           => $post_type,
					'title'               => esc_html__( 'Link Warnings', 'webberzone-link-warnings' ),
					'registered_settings' => $this->get_registered_settings(),
					'translation_strings' => array(
						'default_label'  => __( 'Default', 'webberzone-link-warnings' ),
						'default_none'   => __( 'None', 'webberzone-link-warnings' ),
						'modified_field' => __( 'Modified from default setting', 'webberzone-link-warnings' ),
					),
				)
			);

			// Two plain selects need none of the Settings API scripts and styles.
			remove_action( 'admin_enqueue_scripts', array( $metabox, 'admin_enqueue_scripts' ) );

			// Core does not fire save_post_attachment.
			if ( 'attachment' === $post_type ) {
				add_action( 'edit_attachment', array( $metabox, 'save' ) );
			}
		}
	}

	/**
	 * Whitelist the posted values. Runs after Metabox_API has checked the nonce and capability.
	 *
	 * @since 1.8.0
	 * @param array $post_meta Meta box values.
	 * @return array Meta box values.
	 */
	public function sanitize_meta( $post_meta ) {
		// phpcs:ignore WordPress.Security.NonceVerification.Missing, WordPress.Security.ValidatedSanitizedInput.InputNotSanitized
		$posted = isset( $_POST[ self::SETTINGS_KEY ] ) ? (array) wp_unslash( $_POST[ self::SETTINGS_KEY ] ) : array();

		foreach ( Content_Processor::POST_OVERRIDES as $key => $allowed ) {
			$value             = $posted[ $key ] ?? '';
			$post_meta[ $key ] = in_array( $value, $allowed, true ) ? $value : '';
		}

		$post_meta['disclosure'] = 'disable' === ( $posted['disclosure'] ?? '' ) ? 'disable' : '';

		return $post_meta;
	}

	/**
	 * Get the meta box fields.
	 *
	 * @since 1.8.0
	 * @return array Fields.
	 */
	private function get_registered_settings(): array {
		return array(
			array(
				'id'      => 'warnings',
				'name'    => esc_html__( 'Warnings', 'webberzone-link-warnings' ),
				'desc'    => esc_html__( 'Change how links in this content warn visitors.', 'webberzone-link-warnings' ),
				'type'    => 'select',
				'default' => '',
				'options' => array(
					''            => __( 'Default', 'webberzone-link-warnings' ),
					'disable'     => __( 'Disable', 'webberzone-link-warnings' ),
					'force_modal' => __( 'Force modal', 'webberzone-link-warnings' ),
				),
			),
			array(
				'id'      => 'link_type',
				'name'    => esc_html__( 'Treat links as', 'webberzone-link-warnings' ),
				'desc'    => esc_html__( 'Treat every web link in this content as this type.', 'webberzone-link-warnings' ),
				'type'    => 'select',
				'default' => '',
				'options' => array(
					''          => __( 'Default', 'webberzone-link-warnings' ),
					'external'  => __( 'External', 'webberzone-link-warnings' ),
					'affiliate' => __( 'Affiliate', 'webberzone-link-warnings' ),
				),
			),
			array(
				'id'      => 'disclosure',
				'name'    => esc_html__( 'Affiliate disclosure', 'webberzone-link-warnings' ),
				'desc'    => esc_html__( 'Show the disclosure notice set in the plugin settings.', 'webberzone-link-warnings' ),
				'type'    => 'select',
				'default' => '',
				'options' => array(
					''        => __( 'Default', 'webberzone-link-warnings' ),
					'disable' => __( 'Disable', 'webberzone-link-warnings' ),
				),
			),
		);
	}
}

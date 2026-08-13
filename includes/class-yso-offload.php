<?php
/**
 * Offload core class
 *
 * @package Yvanki_S3_Offload
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Yvanki_S3_Offload class
 */
class Yvanki_S3_Offload {

	/**
	 * S3 Client instance
	 *
	 * @var Yvanki_S3_Client|null
	 */
	private $s3_client = null;

	/**
	 * Constructor
	 */
	public function __construct() {
		add_action( 'add_attachment', array( $this, 'handle_new_attachment' ), 10, 1 );
		add_filter( 'wp_generate_attachment_metadata', array( $this, 'handle_generated_metadata' ), 10, 2 );
		add_action( 'delete_attachment', array( $this, 'handle_delete_attachment' ) );

		if ( ! is_admin() || ! $this->is_plugin_admin_page() ) {
			add_filter( 'wp_get_attachment_url', array( $this, 'filter_attachment_url' ), 10, 2 );
			add_filter( 'wp_get_attachment_image_src', array( $this, 'filter_attachment_image_src' ), 10, 4 );
			add_filter( 'wp_prepare_attachment_for_js', array( $this, 'filter_prepare_attachment_for_js' ), 10, 3 );
			add_filter( 'rest_prepare_attachment', array( $this, 'filter_rest_prepare_attachment' ), 10, 3 );
			// add_filter( 'the_content', array( $this, 'filter_the_content' ), 999 );
		}

		// Register content filter (check is done inside the filter method)
		add_filter( 'the_content', array( $this, 'filter_post_content' ), 999 );
		add_filter( 'rest_prepare_post', array( $this, 'filter_rest_post_content' ), 10, 3 );
		add_filter( 'the_editor_content', array( $this, 'filter_post_content' ), 999 );
	}

	/**
	 * Get settings
	 *
	 * @return array
	 */
	private function get_settings() {
		$defaults = array(
			'region'      => '',
			'bucket'      => '',
			'base_prefix' => '',
			'keep_local'  => true,
			'credentials' => array(
				'access_key_id'     => '',
				'secret_access_key' => '',
			),
		);

		$settings = get_option( 'yvanki_s3_settings', array() );
		return wp_parse_args( $settings, $defaults );
	}

	/**
	 * Get S3 client instance
	 *
	 * @return Yvanki_S3_Client
	 */
	private function get_s3_client() {
		if ( null === $this->s3_client ) {
			$settings           = $this->get_settings();
			$this->s3_client = new Yvanki_S3_Client( $settings );
		}
		return $this->s3_client;
	}

	/**
	 * Generate S3 key from file path
	 *
	 * @param string $file_path Local file path.
	 * @return string S3 key.
	 */
	private function generate_s3_key( $file_path ) {
		$settings     = $this->get_settings();
		$base_prefix  = trim( $settings['base_prefix'], '/' );
		$upload_dir   = wp_upload_dir();
		$relative_path = str_replace( $upload_dir['basedir'] . '/', '', $file_path );
		$key          = $relative_path;

		if ( ! empty( $base_prefix ) ) {
			$key = $base_prefix . '/' . $key;
		}

		return $key;
	}

	/**
	 * Generate S3 URL from relative path
	 *
	 * @param string $relative_path Relative path from uploads directory (e.g., 2024/02/image.jpg).
	 * @return string|null S3 URL or null if settings are incomplete.
	 */
	private function generate_s3_url_from_path( $relative_path ) {
		$settings = $this->get_settings();
		$bucket   = $settings['bucket'];
		$region   = $settings['region'];
		$base_prefix = trim( $settings['base_prefix'], '/' );

		if ( empty( $bucket ) || empty( $region ) ) {
			return null;
		}

		// Remove query string if exists
		$relative_path = strtok( $relative_path, '?' );
		
		// Build S3 key
		$s3_key = $relative_path;
		if ( ! empty( $base_prefix ) ) {
			$s3_key = $base_prefix . '/' . $relative_path;
		}

		// Generate S3 URL
		$s3_url = sprintf(
			'https://%s.s3.%s.amazonaws.com/%s',
			$bucket,
			$region,
			$s3_key
		);

		return $s3_url;
	}

	/**
	 * Handle new attachment
	 *
	 * @param int $attachment_id Attachment ID.
	 */
	public function handle_new_attachment( $attachment_id ) {
		error_log( '[Yvanki S3] handle_new_attachment() called for attachment ID: ' . $attachment_id );

		if ( get_post_meta( $attachment_id, '_yvanki_s3_processing', true ) ) {
			error_log( '[Yvanki S3] Attachment ' . $attachment_id . ' is already being processed, skipping' );
			return;
		}

		update_post_meta( $attachment_id, '_yvanki_s3_processing', true );

		$s3_client = $this->get_s3_client();
		if ( ! $s3_client->is_ready() ) {
			error_log( '[Yvanki S3] S3 client is not ready for attachment ' . $attachment_id );
			delete_post_meta( $attachment_id, '_yvanki_s3_processing' );
			return;
		}

		$file_path = wp_get_original_image_path( $attachment_id );
		if ( ! $file_path || ! file_exists( $file_path ) ) {
			$file_path = get_attached_file( $attachment_id );
		}
		if ( ! $file_path || ! file_exists( $file_path ) ) {
			error_log( '[Yvanki S3] File not found for attachment ' . $attachment_id );
			delete_post_meta( $attachment_id, '_yvanki_s3_processing' );
			return;
		}

		$s3_key = $this->generate_s3_key( $file_path );
		error_log( '[Yvanki S3] Generated S3 key for attachment ' . $attachment_id . ': ' . $s3_key );

		$s3_url = $s3_client->upload_file( $file_path, $s3_key );

		if ( $s3_url ) {
			error_log( '[Yvanki S3] Upload successful for attachment ' . $attachment_id . ', S3 URL: ' . $s3_url );
			update_post_meta( $attachment_id, '_yvanki_s3_url', $s3_url );
			error_log( '[Yvanki S3] Saved _yvanki_s3_url meta for attachment ' . $attachment_id );

			$settings = $this->get_settings();
			if ( ! $settings['keep_local'] ) {
				@unlink( $file_path );
				update_post_meta( $attachment_id, '_yvanki_local_removed', 1 );
				error_log( '[Yvanki S3] Deleted local file for attachment ' . $attachment_id );
			}
		} else {
			error_log( '[Yvanki S3] Upload FAILED for attachment ' . $attachment_id );
		}

		delete_post_meta( $attachment_id, '_yvanki_s3_processing' );
	}

	/**
	 * Handle generated metadata (thumbnails)
	 *
	 * @param array $metadata Metadata array.
	 * @param int   $attachment_id Attachment ID.
	 * @return array
	 */
	public function handle_generated_metadata( $metadata, $attachment_id ) {
		if ( ! wp_attachment_is_image( $attachment_id ) ) {
			return $metadata;
		}

		$original_s3_url = get_post_meta( $attachment_id, '_yvanki_s3_url', true );
		if ( empty( $original_s3_url ) ) {
			return $metadata;
		}

		if ( get_post_meta( $attachment_id, '_yvanki_s3_processing_thumbnails', true ) ) {
			return $metadata;
		}

		update_post_meta( $attachment_id, '_yvanki_s3_processing_thumbnails', true );

		$s3_client = $this->get_s3_client();
		if ( ! $s3_client->is_ready() ) {
			delete_post_meta( $attachment_id, '_yvanki_s3_processing_thumbnails' );
			return $metadata;
		}

		$upload_dir    = wp_upload_dir();
		$file_dir      = dirname( get_attached_file( $attachment_id ) );
		$settings      = $this->get_settings();
		$base_prefix   = trim( $settings['base_prefix'], '/' );
		$all_uploaded  = true;
		$files_to_delete = array();

		if ( ! empty( $metadata['sizes'] ) && is_array( $metadata['sizes'] ) ) {
			foreach ( $metadata['sizes'] as $size_name => $size_data ) {
				$thumb_path = $file_dir . '/' . $size_data['file'];
				if ( ! file_exists( $thumb_path ) ) {
					continue;
				}

				$relative_path = str_replace( $upload_dir['basedir'] . '/', '', $thumb_path );
				$s3_key        = $relative_path;
				if ( ! empty( $base_prefix ) ) {
					$s3_key = $base_prefix . '/' . $s3_key;
				}

				$thumb_s3_url = $s3_client->upload_file( $thumb_path, $s3_key );
				if ( $thumb_s3_url ) {
					if ( ! isset( $metadata['sizes'][ $size_name ]['s3_url'] ) ) {
						$metadata['sizes'][ $size_name ]['s3_url'] = $thumb_s3_url;
					}

					if ( ! $settings['keep_local'] ) {
						$files_to_delete[] = $thumb_path;
					}
				} else {
					$all_uploaded = false;
				}
			}
		}

		if ( ! $settings['keep_local'] && $all_uploaded ) {
			foreach ( $files_to_delete as $file_to_delete ) {
				@unlink( $file_to_delete );
			}
		}

		delete_post_meta( $attachment_id, '_yvanki_s3_processing_thumbnails' );

		return $metadata;
	}

	/**
	 * Check if current page is plugin admin page
	 *
	 * @return bool
	 */
	private function is_plugin_admin_page() {
		if ( ! is_admin() ) {
			return false;
		}

		// Check if we're on plugin admin pages
		if ( isset( $_GET['page'] ) && 'yvanki-s3-offload' === $_GET['page'] ) {
			return true;
		}

		return false;
	}

	/**
	 * Get S3 URL for attachment
	 *
	 * @param int $attachment_id Attachment ID.
	 * @return string|null S3 URL or null if not offloaded.
	 */
	private function get_s3_url( $attachment_id ) {
		static $cache = array();

		if ( isset( $cache[ $attachment_id ] ) ) {
			return $cache[ $attachment_id ];
		}

		$s3_url                      = get_post_meta( $attachment_id, '_yvanki_s3_url', true );
		$cache[ $attachment_id ] = ! empty( $s3_url ) ? $s3_url : null;

		return $cache[ $attachment_id ];
	}

	/**
	 * Filter attachment URL to use S3 URL
	 *
	 * @param string $url Original URL.
	 * @param int    $attachment_id Attachment ID.
	 * @return string
	 */
	public function filter_attachment_url( $url, $attachment_id ) {
		// Prevent URL replacement when the request is a REST API call
		if ( defined( 'REST_REQUEST' ) && REST_REQUEST ) {
			return $url;
		}

		static $processing = array();
		if ( isset( $processing[ $attachment_id ] ) || $this->is_plugin_admin_page() ) {
			return $url;
		}

		$processing[ $attachment_id ] = true;
		$s3_url                       = $this->get_s3_url( $attachment_id );
		unset( $processing[ $attachment_id ] );

		return $s3_url ? esc_url( $s3_url ) : $url;
	}

	/**
	 * Filter attachment image src
	 *
	 * @param array|false $image Array of image data, or false if no image.
	 * @param int         $attachment_id Attachment ID.
	 * @param string|int  $size Image size.
	 * @param bool        $icon Whether the image is an icon.
	 * @return array|false
	 */
	public function filter_attachment_image_src( $image, $attachment_id, $size, $icon ) {
		// Prevent URL replacement when the request is a REST API call
		if ( defined( 'REST_REQUEST' ) && REST_REQUEST ) {
			return $image;
		}

		static $processing = array();
		if ( isset( $processing[ $attachment_id ] ) || $this->is_plugin_admin_page() ) {
			return $image;
		}

		if ( false === $image || ! is_array( $image ) ) {
			return $image;
		}

		$processing[ $attachment_id ] = true;
		$s3_url                       = $this->get_s3_url( $attachment_id );
		unset( $processing[ $attachment_id ] );

		if ( $s3_url && isset( $image[0] ) ) {
			$image[0] = esc_url( $s3_url );
		}

		return $image;
	}

	/**
	 * Filter prepare attachment for JS (media library)
	 *
	 * @param array      $response Array of prepared attachment data.
	 * @param WP_Post    $attachment Attachment object.
	 * @param array|bool $meta Array of attachment meta data, or false if there is none.
	 * @return array
	 */
	public function filter_prepare_attachment_for_js( $response, $attachment, $meta ) {
		// Prevent URL replacement when the request is a REST API call
		if ( defined( 'REST_REQUEST' ) && REST_REQUEST ) {
			return $response;
		}

		static $processing = array();
		$attachment_id = $attachment->ID;

		if ( isset( $processing[ $attachment_id ] ) || $this->is_plugin_admin_page() ) {
			return $response;
		}

		$processing[ $attachment_id ] = true;
		$s3_url                       = $this->get_s3_url( $attachment_id );
		unset( $processing[ $attachment_id ] );

		if ( $s3_url ) {
			if ( isset( $response['url'] ) ) {
				$response['url'] = esc_url( $s3_url );
			}

			if ( isset( $response['sizes'] ) && is_array( $response['sizes'] ) ) {
				$metadata = wp_get_attachment_metadata( $attachment_id );
				foreach ( $response['sizes'] as $size_name => $size_data ) {
					if ( isset( $size_data['url'] ) ) {
						if ( isset( $metadata['sizes'][ $size_name ]['s3_url'] ) ) {
							$response['sizes'][ $size_name ]['url'] = esc_url( $metadata['sizes'][ $size_name ]['s3_url'] );
						} else {
							$response['sizes'][ $size_name ]['url'] = esc_url( $s3_url );
						}
					}
				}
			}
		}

		return $response;
	}

	/**
	 * Filter REST API attachment response
	 *
	 * @param WP_REST_Response $response The response object.
	 * @param WP_Post          $post     The original attachment post.
	 * @param WP_REST_Request  $request  Request object.
	 * @return WP_REST_Response
	 */
	public function filter_rest_prepare_attachment( $response, $post, $request ) {
		// Prevent URL replacement when the request is a REST API call
		// Note: This filter is specifically for REST API, but we still check to prevent conflicts
		if ( defined( 'REST_REQUEST' ) && REST_REQUEST ) {
			return $response;
		}

		static $processing = array();
		$attachment_id = $post->ID;

		if ( isset( $processing[ $attachment_id ] ) || $this->is_plugin_admin_page() ) {
			return $response;
		}

		$processing[ $attachment_id ] = true;
		$s3_url                       = $this->get_s3_url( $attachment_id );
		unset( $processing[ $attachment_id ] );

		if ( $s3_url && $response->data ) {
			if ( isset( $response->data['source_url'] ) ) {
				$response->data['source_url'] = esc_url( $s3_url );
			}

			if ( isset( $response->data['media_details']['sizes'] ) && is_array( $response->data['media_details']['sizes'] ) ) {
				$metadata = wp_get_attachment_metadata( $attachment_id );
				foreach ( $response->data['media_details']['sizes'] as $size_name => $size_data ) {
					if ( isset( $size_data['source_url'] ) ) {
						if ( isset( $metadata['sizes'][ $size_name ]['s3_url'] ) ) {
							$response->data['media_details']['sizes'][ $size_name ]['source_url'] = esc_url( $metadata['sizes'][ $size_name ]['s3_url'] );
						} else {
							$response->data['media_details']['sizes'][ $size_name ]['source_url'] = esc_url( $s3_url );
						}
					}
				}
			}
		}

		return $response;
	}

	/**
	 * Filter the content to replace image URLs
	 *
	 * @param string $content Post content.
	 * @return string
	 */
	public function filter_the_content( $content ) {
		// Prevent URL replacement when the request is a REST API call
		if ( defined( 'REST_REQUEST' ) && REST_REQUEST ) {
			return $content;
		}

		static $processing = false;
		if ( $processing || $this->is_plugin_admin_page() || is_admin() ) {
			return $content;
		}

		$processing = true;

		if ( preg_match_all( '/<img[^>]+src=["\']([^"\']*\/uploads\/[^"\']+)["\'][^>]*>/i', $content, $matches, PREG_SET_OFFSET_CAPTURE ) ) {
			$upload_dir = wp_upload_dir();
			$base_url   = $upload_dir['baseurl'];
			$matches[0] = array_reverse( $matches[0] );
			$matches[1] = array_reverse( $matches[1] );

			foreach ( $matches[1] as $index => $match ) {
				$original_url = $match[0];
				if ( strpos( $original_url, $base_url ) === false ) {
					continue;
				}

				$relative_path = str_replace( $base_url . '/', '', $original_url );
				$file_path     = $upload_dir['basedir'] . '/' . $relative_path;
				$attachment_id = $this->get_attachment_id_by_path( $file_path );

				if ( $attachment_id ) {
					$s3_url = $this->get_s3_url( $attachment_id );
					if ( $s3_url ) {
						$content = str_replace( $original_url, esc_url( $s3_url ), $content );
					}
				}
			}
		}

		$processing = false;
		return $content;
	}

	/**
	 * Get attachment ID by file path
	 *
	 * @param string $file_path File path.
	 * @return int|false Attachment ID or false if not found.
	 */
	public function get_attachment_id_by_path( $file_path ) {
		global $wpdb;

		$file_path     = wp_normalize_path( $file_path );
		$upload_dir    = wp_upload_dir();
		$relative_path = str_replace( $upload_dir['basedir'] . '/', '', $file_path );

		$attachment_id = $wpdb->get_var(
			$wpdb->prepare(
				"SELECT post_id FROM {$wpdb->postmeta} WHERE meta_key = '_wp_attached_file' AND meta_value = %s LIMIT 1",
				$relative_path
			)
		);

		return $attachment_id ? (int) $attachment_id : false;
	}

	/**
	 * Find attachment ID by filename (last resort method)
	 *
	 * @param string $filename Filename.
	 * @return int|false Attachment ID or false if not found.
	 */
	private function find_attachment_by_filename( $filename ) {
		global $wpdb;

		if ( empty( $filename ) ) {
			return false;
		}

		// Try to find by filename in _wp_attached_file meta
		$attachment_id = $wpdb->get_var(
			$wpdb->prepare(
				"SELECT post_id FROM {$wpdb->postmeta} WHERE meta_key = '_wp_attached_file' AND meta_value LIKE %s LIMIT 1",
				'%' . $wpdb->esc_like( $filename )
			)
		);

		return $attachment_id ? (int) $attachment_id : false;
	}

	/**
	 * Migrate existing attachment to S3
	 *
	 * @param int $attachment_id Attachment ID.
	 * @return bool
	 */
	public function migrate_attachment( $attachment_id ) {
		$existing_s3_url = get_post_meta( $attachment_id, '_yvanki_s3_url', true );
		if ( ! empty( $existing_s3_url ) ) {
			return true;
		}

		$this->handle_new_attachment( $attachment_id );

		if ( wp_attachment_is_image( $attachment_id ) ) {
			$metadata = wp_get_attachment_metadata( $attachment_id );
			if ( $metadata ) {
				$this->handle_generated_metadata( $metadata, $attachment_id );
				wp_update_attachment_metadata( $attachment_id, $metadata );
			}
		}

		$s3_url = get_post_meta( $attachment_id, '_yvanki_s3_url', true );
		return ! empty( $s3_url );
	}

	/**
	 * Handle attachment deletion - delete from S3
	 *
	 * @param int $attachment_id Attachment ID.
	 */
	public function handle_delete_attachment( $attachment_id ) {
		$client = $this->get_s3_client();
		if ( ! $client || ! $client->is_ready() ) {
			delete_post_meta( $attachment_id, '_yvanki_s3_url' );
			return;
		}

		$metadata         = wp_get_attachment_metadata( $attachment_id );
		$metadata_updated = false;

		if ( $metadata && ! empty( $metadata['sizes'] ) && is_array( $metadata['sizes'] ) ) {
			foreach ( $metadata['sizes'] as $size_name => $size_data ) {
				if ( ! empty( $size_data['s3_url'] ) ) {
					$thumb_key = $this->convert_url_to_key( $size_data['s3_url'] );
					if ( $thumb_key ) {
						$client->delete_file( $thumb_key );
					}
					unset( $metadata['sizes'][ $size_name ]['s3_url'] );
					$metadata_updated = true;
				}
			}
		}

		if ( $metadata_updated ) {
			wp_update_attachment_metadata( $attachment_id, $metadata );
		}

		$s3_url = get_post_meta( $attachment_id, '_yvanki_s3_url', true );
		if ( ! $s3_url ) {
			return;
		}

		$key = $this->convert_url_to_key( $s3_url );
		if ( ! $key ) {
			delete_post_meta( $attachment_id, '_yvanki_s3_url' );
			return;
		}

		$client->delete_file( $key );
		delete_post_meta( $attachment_id, '_yvanki_s3_url' );
	}

	/**
	 * Convert S3 URL to S3 key
	 *
	 * @param string $s3_url S3 URL.
	 * @return string|false S3 key or false on failure.
	 */
	private function convert_url_to_key( $s3_url ) {
		if ( empty( $s3_url ) ) {
			return false;
		}

		$settings = $this->get_settings();
		$bucket   = $settings['bucket'];
		$region   = $settings['region'];

		if ( empty( $bucket ) || empty( $region ) ) {
			return false;
		}

		$pattern = '/^https?:\/\/' . preg_quote( $bucket, '/' ) . '\.s3\.' . preg_quote( $region, '/' ) . '\.amazonaws\.com\/(.+)$/i';
		if ( preg_match( $pattern, $s3_url, $matches ) ) {
			return urldecode( $matches[1] );
		}

		$pattern2 = '/^https?:\/\/s3\.' . preg_quote( $region, '/' ) . '\.amazonaws\.com\/' . preg_quote( $bucket, '/' ) . '\/(.+)$/i';
		if ( preg_match( $pattern2, $s3_url, $matches ) ) {
			return urldecode( $matches[1] );
		}

		$url_parts = parse_url( $s3_url );
		if ( isset( $url_parts['path'] ) ) {
			$key = ltrim( $url_parts['path'], '/' );
			if ( strpos( $key, $bucket . '/' ) === 0 ) {
				$key = substr( $key, strlen( $bucket ) + 1 );
			}
			return urldecode( $key );
		}

		return false;
	}

	/**
	 * Check if content filter should be skipped
	 *
	 * @return bool
	 */
	private function should_skip_content_filter() {
		// Skip in admin pages (options or tools)
		if ( is_admin() ) {
			// Check GET parameter for options or tools page
			if ( isset( $_GET['page'] ) ) {
				$page = sanitize_text_field( wp_unslash( $_GET['page'] ) );
				if ( 'options' === $page || 'tools' === $page ) {
					return true;
				}
			}

			// Check screen ID
			$screen = get_current_screen();
			if ( $screen ) {
				if ( 'options' === $screen->id || 'tools' === $screen->id || 'options-general' === $screen->id || 'tools' === $screen->id ) {
					return true;
				}
			}

			// Check if we're on plugin admin pages
			if ( $this->is_plugin_admin_page() ) {
				return true;
			}
		}

		return false;
	}

	/**
	 * Filter post content to replace local uploads URLs with S3 URLs
	 *
	 * @param string $content Post content.
	 * @return string
	 */
	public function filter_post_content( $content ) {
		// Recursion protection
		static $processing = false;
		if ( $processing ) {
			return $content;
		}

		// Skip if should be skipped
		if ( $this->should_skip_content_filter() ) {
			return $content;
		}

		$processing = true;

		// Use the core replacement logic
		$content = $this->process_content_replacement( $content );

		$processing = false;
		return $content;
	}

	/**
	 * Filter REST API post content
	 *
	 * @param WP_REST_Response $response The response object.
	 * @param WP_Post          $post     The original post.
	 * @param WP_REST_Request  $request  Request object.
	 * @return WP_REST_Response
	 */
	public function filter_rest_post_content( $response, $post, $request ) {
		// Recursion protection
		static $processing = false;
		if ( $processing ) {
			return $response;
		}

		if ( ! $response->data || ! isset( $response->data['content'] ) ) {
			return $response;
		}

		$processing = true;

		// Process content.rendered using the core replacement logic
		if ( isset( $response->data['content']['rendered'] ) ) {
			$content = $response->data['content']['rendered'];
			$content = $this->process_content_replacement( $content );
			$response->data['content']['rendered'] = $content;
		}

		$processing = false;
		return $response;
	}

	/**
	 * Get S3 URL for content replacement
	 * Checks both post meta and metadata sizes
	 *
	 * @param int    $attachment_id Attachment ID.
	 * @param string $original_url  Original URL.
	 * @return string|null S3 URL or null if not found.
	 */
	public function get_s3_url_for_content( $attachment_id, $original_url ) {
		// Normalize URLs for comparison
		$original_url = untrailingslashit( $original_url );
		$upload_dir   = wp_upload_dir();
		$base_url     = untrailingslashit( $upload_dir['baseurl'] );

		// Get original attachment URL
		$file_path = get_attached_file( $attachment_id );
		if ( ! $file_path ) {
			return null;
		}

		$relative_path = str_replace( $upload_dir['basedir'] . '/', '', $file_path );
		$attachment_url = $base_url . '/' . $relative_path;
		$attachment_url = untrailingslashit( $attachment_url );

		// Check if this is the original image URL
		if ( $original_url === $attachment_url ) {
			$s3_url = get_post_meta( $attachment_id, '_yvanki_s3_url', true );
			return ! empty( $s3_url ) ? $s3_url : null;
		}

		// Check metadata sizes
		$metadata = wp_get_attachment_metadata( $attachment_id );
		if ( $metadata && ! empty( $metadata['sizes'] ) && is_array( $metadata['sizes'] ) ) {
			$file_dir = dirname( $file_path );
			
			foreach ( $metadata['sizes'] as $size_name => $size_data ) {
				if ( empty( $size_data['file'] ) ) {
					continue;
				}

				// Build size URL
				$size_file_path = $file_dir . '/' . $size_data['file'];
				$size_relative_path = str_replace( $upload_dir['basedir'] . '/', '', $size_file_path );
				$size_url = $base_url . '/' . $size_relative_path;
				$size_url = untrailingslashit( $size_url );

				// Check if URL matches this size
				if ( $original_url === $size_url ) {
					// Check if this size has S3 URL
					if ( ! empty( $size_data['s3_url'] ) ) {
						return $size_data['s3_url'];
					}
					// Fallback to original S3 URL
					$s3_url = get_post_meta( $attachment_id, '_yvanki_s3_url', true );
					return ! empty( $s3_url ) ? $s3_url : null;
				}
			}
		}

		// Fallback: return original S3 URL if available
		$s3_url = get_post_meta( $attachment_id, '_yvanki_s3_url', true );
		return ! empty( $s3_url ) ? $s3_url : null;
	}

	/**
	 * Replace URLs in srcset attributes
	 *
	 * @param string $content Post content.
	 * @return string
	 */
	private function replace_srcset_urls( $content ) {
		// Match srcset attributes: srcset="url1 300w, url2 600w"
		$pattern = '/srcset=["\']([^"\']+)["\']/i';
		
		if ( preg_match_all( $pattern, $content, $matches, PREG_OFFSET_CAPTURE ) ) {
			$upload_dir = wp_upload_dir();
			$base_url   = $upload_dir['baseurl'];
			$replacements = array();

			// Process matches in reverse order
			$matches_count = count( $matches[0] );
			for ( $i = $matches_count - 1; $i >= 0; $i-- ) {
				$full_match    = $matches[0][ $i ][0];
				$srcset_value  = $matches[1][ $i ][0];
				$offset        = $matches[0][ $i ][1];

				// Parse srcset value (format: "url1 300w, url2 600w")
				$srcset_parts = explode( ',', $srcset_value );
				$new_srcset_parts = array();
				$has_replacement = false;

				foreach ( $srcset_parts as $part ) {
					$part = trim( $part );
					if ( empty( $part ) ) {
						continue;
					}

					// Extract URL and descriptor (e.g., "300w")
					if ( preg_match( '/^(.+?)(\s+\d+w|\s+\d+\.\d+x)?$/i', $part, $part_matches ) ) {
						$url = trim( $part_matches[1] );
						$descriptor = isset( $part_matches[2] ) ? trim( $part_matches[2] ) : '';

						// Convert relative URL to absolute if needed
						$absolute_url = $url;
						if ( strpos( $url, 'http' ) !== 0 ) {
							$absolute_url = home_url( $url );
						}

						// Check if URL is from uploads directory (check for /wp-content/uploads/ regardless of domain)
						if ( strpos( $absolute_url, '/wp-content/uploads/' ) !== false ) {
							// Extract relative path from URL first (works regardless of domain)
							$relative_path = preg_replace( '/.*\/wp-content\/uploads\//', '', $absolute_url );
							$relative_path = strtok( $relative_path, '?' );
							
							// Find attachment ID - try multiple methods
							$attachment_id = null;
							
							// Method 1: Try by file path (most reliable, works regardless of domain)
							if ( ! empty( $relative_path ) ) {
								// Try URL decoded path first
								$decoded_path = urldecode( $relative_path );
								$file_path = $upload_dir['basedir'] . '/' . $decoded_path;
								
								if ( file_exists( $file_path ) ) {
									$attachment_id = $this->get_attachment_id_by_path( $file_path );
								}
								
								// If still not found, try original encoded path
								if ( ! $attachment_id && $decoded_path !== $relative_path ) {
									$file_path = $upload_dir['basedir'] . '/' . $relative_path;
									if ( file_exists( $file_path ) ) {
										$attachment_id = $this->get_attachment_id_by_path( $file_path );
									}
								}
								
								// Method 2: Search in database by relative path
								if ( ! $attachment_id ) {
									global $wpdb;
									$attachment_id = $wpdb->get_var(
										$wpdb->prepare(
											"SELECT post_id FROM {$wpdb->postmeta} WHERE meta_key = '_wp_attached_file' AND meta_value = %s LIMIT 1",
											$decoded_path
										)
									);
									if ( $attachment_id ) {
										$attachment_id = (int) $attachment_id;
									}
								}
								
								// Method 3: Search by filename pattern (last resort)
								if ( ! $attachment_id ) {
									$filename = basename( $decoded_path );
									$attachment_id = $this->find_attachment_by_filename( $filename );
								}
							}
							
							// Method 4: Try attachment_url_to_postid (only if domain matches)
							if ( ! $attachment_id && strpos( $absolute_url, $base_url ) !== false ) {
								$attachment_id = attachment_url_to_postid( $absolute_url );
								
								// If not found, try URL decoded version
								if ( ! $attachment_id ) {
									$decoded_url = urldecode( $absolute_url );
									if ( $decoded_url !== $absolute_url ) {
										$attachment_id = attachment_url_to_postid( $decoded_url );
									}
								}
							}
							
							if ( $attachment_id ) {
								$s3_url = $this->get_s3_url_for_content( $attachment_id, $absolute_url );
								if ( ! $s3_url ) {
									$s3_url = $this->generate_s3_url_from_path( $relative_path );
								}
								if ( $s3_url ) {
									$url = esc_url( $s3_url );
									$has_replacement = true;
								}
							} elseif ( ! empty( $relative_path ) ) {
								$s3_url = $this->generate_s3_url_from_path( $relative_path );
								if ( $s3_url ) {
									$url = esc_url( $s3_url );
									$has_replacement = true;
								}
							}
						}

						$new_srcset_parts[] = $url . ( ! empty( $descriptor ) ? ' ' . $descriptor : '' );
					} else {
						$new_srcset_parts[] = $part;
					}
				}

				// Replace if any URLs were replaced
				if ( $has_replacement ) {
					$new_srcset = implode( ', ', $new_srcset_parts );
					$quote = strpos( $full_match, '"' ) !== false ? '"' : "'";
					$replacement = 'srcset=' . $quote . $new_srcset . $quote;
					
					$replacements[] = array(
						'original'    => $full_match,
						'replacement' => $replacement,
						'offset'      => $offset,
						'length'      => strlen( $full_match ),
					);
				}
			}

			// Apply replacements in reverse order
			if ( ! empty( $replacements ) ) {
				krsort( $replacements );
				foreach ( $replacements as $replacement_data ) {
					$content = substr_replace(
						$content,
						$replacement_data['replacement'],
						$replacement_data['offset'],
						$replacement_data['length']
					);
				}
			}
		}

		return $content;
	}

	/**
	 * Process content replacement (core logic)
	 * This is the actual replacement logic without recursion protection
	 *
	 * @param string $content Original content.
	 * @return string Processed content.
	 */
	private function process_content_replacement( $content ) {
		// Match all wp-content/uploads/ URLs in the content
		$pattern = '/(["\']?)(https?:\/\/[^"\'\s>]*\/wp-content\/uploads\/[^"\'\s>]+|\/wp-content\/uploads\/[^"\'\s>]+)(["\']?)/i';
		
		if ( preg_match_all( $pattern, $content, $matches, PREG_OFFSET_CAPTURE ) ) {
			$replacements = array();
			$upload_dir   = wp_upload_dir();
			$base_url     = $upload_dir['baseurl'];

			// Process matches in reverse order to maintain offsets
			$matches_count = count( $matches[0] );
			for ( $i = $matches_count - 1; $i >= 0; $i-- ) {
				$full_match = $matches[0][ $i ][0];
				$url_match  = $matches[2][ $i ][0];
				$offset     = $matches[0][ $i ][1];

				// Skip if already processed
				if ( isset( $replacements[ $offset ] ) ) {
					continue;
				}

				// Normalize URL
				$original_url = $url_match;
				
				// Convert relative URL to absolute if needed
				if ( strpos( $original_url, 'http' ) !== 0 ) {
					$original_url = home_url( $original_url );
				}

				// Check if URL is from uploads directory (check for /wp-content/uploads/ regardless of domain)
				if ( strpos( $original_url, '/wp-content/uploads/' ) === false ) {
					continue;
				}

				// Extract relative path from URL first (works regardless of domain)
				$relative_path = '';
				$relative_path = preg_replace( '/.*\/wp-content\/uploads\//', '', $original_url );
				
				// Remove query string if exists
				$relative_path = strtok( $relative_path, '?' );
				
				// Find attachment ID - try multiple methods
				$attachment_id = null;
				
				// Method 1: Try by file path (most reliable, works regardless of domain)
				if ( ! empty( $relative_path ) ) {
					// Try URL decoded path first (most common case)
					$decoded_path = urldecode( $relative_path );
					$file_path = $upload_dir['basedir'] . '/' . $decoded_path;
					
					if ( file_exists( $file_path ) ) {
						$attachment_id = $this->get_attachment_id_by_path( $file_path );
					}
					
					// If still not found, try original encoded path
					if ( ! $attachment_id && $decoded_path !== $relative_path ) {
						$file_path = $upload_dir['basedir'] . '/' . $relative_path;
						if ( file_exists( $file_path ) ) {
							$attachment_id = $this->get_attachment_id_by_path( $file_path );
						}
					}
					
					// Method 2: Search in database by relative path
					if ( ! $attachment_id ) {
						global $wpdb;
						$attachment_id = $wpdb->get_var(
							$wpdb->prepare(
								"SELECT post_id FROM {$wpdb->postmeta} WHERE meta_key = '_wp_attached_file' AND meta_value = %s LIMIT 1",
								$decoded_path
							)
						);
						if ( $attachment_id ) {
							$attachment_id = (int) $attachment_id;
						}
					}
					
					// Method 3: Search by filename pattern (last resort)
					if ( ! $attachment_id ) {
						$filename = basename( $decoded_path );
						$attachment_id = $this->find_attachment_by_filename( $filename );
					}
				}
				
				// Method 4: Try attachment_url_to_postid (only if domain matches)
				if ( ! $attachment_id && strpos( $original_url, $base_url ) !== false ) {
					$attachment_id = attachment_url_to_postid( $original_url );
					
					// If not found, try URL decoded version
					if ( ! $attachment_id ) {
						$decoded_url = urldecode( $original_url );
						if ( $decoded_url !== $original_url ) {
							$attachment_id = attachment_url_to_postid( $decoded_url );
						}
					}
				}
				
				if ( ! $attachment_id ) {
					$s3_url = $this->generate_s3_url_from_path( $relative_path );
					if ( ! $s3_url ) {
						continue;
					}
				} else {
					$s3_url = $this->get_s3_url_for_content( $attachment_id, $original_url );
					if ( ! $s3_url ) {
						$s3_url = $this->generate_s3_url_from_path( $relative_path );
					}
					if ( ! $s3_url ) {
						continue;
					}
				}

				// Build replacement
				$quote_before = $matches[1][ $i ][0];
				$quote_after  = $matches[3][ $i ][0];
				$replacement  = $quote_before . esc_url( $s3_url ) . $quote_after;

				// Store replacement
				$replacements[ $offset ] = array(
					'original'    => $full_match,
					'replacement' => $replacement,
					'offset'      => $offset,
					'length'      => strlen( $full_match ),
				);
			}

			// Apply replacements in reverse order
			if ( ! empty( $replacements ) ) {
				krsort( $replacements );
				foreach ( $replacements as $replacement_data ) {
					$content = substr_replace(
						$content,
						$replacement_data['replacement'],
						$replacement_data['offset'],
						$replacement_data['length']
					);
				}
			}
		}

		// Handle srcset attributes separately
		$content = $this->replace_srcset_urls( $content );

		return $content;
	}

	/**
	 * Fix post content by replacing local URLs with S3 URLs
	 * This method directly updates the post content in database
	 *
	 * @param int $post_id Post ID.
	 * @return array Result array with 'updated', 'skipped' counts and 'debug_info'.
	 */
	public function fix_post_content( $post_id ) {
		$debug_info = array(
			'post_id' => $post_id,
			'steps' => array(),
		);

		$post = get_post( $post_id );
		if ( ! $post ) {
			$debug_info['steps'][] = '❌ Post not found';
			return array(
				'updated' => 0,
				'skipped' => 0,
				'debug_info' => $debug_info,
			);
		}

		$debug_info['post_title'] = $post->post_title;
		$debug_info['steps'][] = '✅ Post found: ' . $post->post_title;

		$original_content = $post->post_content;
		if ( empty( $original_content ) ) {
			$debug_info['steps'][] = '⚠️ Post content is empty';
			return array(
				'updated' => 0,
				'skipped' => 0,
				'debug_info' => $debug_info,
			);
		}

		$debug_info['content_length'] = strlen( $original_content );
		$debug_info['steps'][] = '✅ Post content length: ' . strlen( $original_content ) . ' characters';

		// Check if content contains uploads URLs
		$pattern = '/(["\']?)(https?:\/\/[^"\'\s>]*\/wp-content\/uploads\/[^"\'\s>]+|\/wp-content\/uploads\/[^"\'\s>]+)(["\']?)/i';
		$has_uploads_url = preg_match( $pattern, $original_content );
		
		if ( ! $has_uploads_url ) {
			$debug_info['steps'][] = '⚠️ No wp-content/uploads/ URLs found in content';
			return array(
				'updated' => 0,
				'skipped' => 1,
				'debug_info' => $debug_info,
			);
		}

		$debug_info['steps'][] = '✅ Found wp-content/uploads/ URLs in content';

		// Process content replacement with detailed logging
		$fixed_content = $this->process_content_replacement_with_debug( $original_content, $debug_info );

		// Check if content was actually changed
		if ( $fixed_content === $original_content ) {
			$debug_info['steps'][] = '⚠️ Content unchanged after processing';
			$debug_info['steps'][] = '   - Matched URLs: ' . ( isset( $debug_info['matched_urls_count'] ) ? $debug_info['matched_urls_count'] : 0 );
			$debug_info['steps'][] = '   - Found attachments: ' . ( isset( $debug_info['found_attachments'] ) ? $debug_info['found_attachments'] : 0 );
			$debug_info['steps'][] = '   - Found S3 URLs: ' . ( isset( $debug_info['found_s3_urls'] ) ? $debug_info['found_s3_urls'] : 0 );
			$debug_info['steps'][] = '   - Replaced URLs: ' . ( isset( $debug_info['replaced_urls'] ) ? $debug_info['replaced_urls'] : 0 );
			
			return array(
				'updated' => 0,
				'skipped' => 1,
				'debug_info' => $debug_info,
			);
		}

		$debug_info['steps'][] = '✅ Content changed, updating post';
		$debug_info['new_content_length'] = strlen( $fixed_content );

		// Update post content
		$update_result = wp_update_post(
			array(
				'ID'           => $post_id,
				'post_content' => $fixed_content,
			)
		);

		if ( is_wp_error( $update_result ) ) {
			$debug_info['steps'][] = '❌ Failed to update post: ' . $update_result->get_error_message();
			return array(
				'updated' => 0,
				'skipped' => 0,
				'debug_info' => $debug_info,
			);
		}

		$debug_info['steps'][] = '✅ Post updated successfully';
		return array(
			'updated' => 1,
			'skipped' => 0,
			'debug_info' => $debug_info,
		);
	}

	/**
	 * Process content replacement with detailed debug logging
	 *
	 * @param string $content Original content.
	 * @param array  $debug_info Debug info array (passed by reference).
	 * @return string Processed content.
	 */
	private function process_content_replacement_with_debug( $content, &$debug_info ) {
		// Match all wp-content/uploads/ URLs in the content
		$pattern = '/(["\']?)(https?:\/\/[^"\'\s>]*\/wp-content\/uploads\/[^"\'\s>]+|\/wp-content\/uploads\/[^"\'\s>]+)(["\']?)/i';
		
		if ( ! preg_match_all( $pattern, $content, $matches, PREG_OFFSET_CAPTURE ) ) {
			$debug_info['steps'][] = '⚠️ Pattern match failed';
			return $content;
		}

		$matched_count = count( $matches[0] );
		$debug_info['matched_urls_count'] = $matched_count;
		$debug_info['steps'][] = '✅ Pattern matched ' . $matched_count . ' URLs';

		$replacements = array();
		$upload_dir   = wp_upload_dir();
		$base_url     = $upload_dir['baseurl'];
		$found_attachments = 0;
		$found_s3_urls = 0;
		$replaced_urls = 0;

		// Process matches in reverse order to maintain offsets
		$matches_count = count( $matches[0] );
		for ( $i = $matches_count - 1; $i >= 0; $i-- ) {
			$full_match = $matches[0][ $i ][0];
			$url_match  = $matches[2][ $i ][0];
			$offset     = $matches[0][ $i ][1];

			// Skip if already processed
			if ( isset( $replacements[ $offset ] ) ) {
				continue;
			}

			$url_debug = array(
				'url' => $url_match,
				'steps' => array(),
			);

			// Normalize URL
			$original_url = $url_match;
			
			// Convert relative URL to absolute if needed
			if ( strpos( $original_url, 'http' ) !== 0 ) {
				$original_url = home_url( $original_url );
				$url_debug['steps'][] = 'Converted to absolute: ' . $original_url;
			}

			// Check if URL is from uploads directory (check for /wp-content/uploads/ regardless of domain)
			if ( strpos( $original_url, '/wp-content/uploads/' ) === false ) {
				$url_debug['steps'][] = '⚠️ Not an uploads URL, skipping';
				continue;
			}

			$url_debug['steps'][] = '✅ Is uploads URL';

			// Extract relative path from URL first (works regardless of domain)
			$relative_path = preg_replace( '/.*\/wp-content\/uploads\//', '', $original_url );
			$relative_path = strtok( $relative_path, '?' );
			$url_debug['relative_path'] = $relative_path;
			$url_debug['steps'][] = 'Extracted relative path: ' . $relative_path;
			
			// Find attachment ID - try multiple methods
			$attachment_id = null;
			
			// Method 1: Try by file path (most reliable, works regardless of domain)
			if ( ! empty( $relative_path ) ) {
				// Try URL decoded path first (most common case)
				$decoded_path = urldecode( $relative_path );
				$file_path = $upload_dir['basedir'] . '/' . $decoded_path;
				
				$url_debug['steps'][] = 'Method 1: Trying file path: ' . $file_path;
				if ( file_exists( $file_path ) ) {
					$url_debug['steps'][] = '✅ File exists';
					$attachment_id = $this->get_attachment_id_by_path( $file_path );
					$url_debug['steps'][] = $attachment_id ? '✅ Found attachment ID: ' . $attachment_id : '❌ No attachment ID found';
				} else {
					$url_debug['steps'][] = '❌ File does not exist';
				}
				
				// If still not found, try original encoded path
				if ( ! $attachment_id && $decoded_path !== $relative_path ) {
					$file_path = $upload_dir['basedir'] . '/' . $relative_path;
					$url_debug['steps'][] = 'Method 1b: Trying encoded path: ' . $file_path;
					if ( file_exists( $file_path ) ) {
						$url_debug['steps'][] = '✅ Encoded file exists';
						$attachment_id = $this->get_attachment_id_by_path( $file_path );
						$url_debug['steps'][] = $attachment_id ? '✅ Found attachment ID: ' . $attachment_id : '❌ No attachment ID found';
					}
				}
				
				// Method 2: Search in database by relative path
				if ( ! $attachment_id ) {
					global $wpdb;
					$url_debug['steps'][] = 'Method 2: Searching database by path: ' . $decoded_path;
					$attachment_id = $wpdb->get_var(
						$wpdb->prepare(
							"SELECT post_id FROM {$wpdb->postmeta} WHERE meta_key = '_wp_attached_file' AND meta_value = %s LIMIT 1",
							$decoded_path
						)
					);
					if ( $attachment_id ) {
						$attachment_id = (int) $attachment_id;
						$url_debug['steps'][] = '✅ Found attachment ID in database: ' . $attachment_id;
					} else {
						$url_debug['steps'][] = '❌ Not found in database';
					}
				}
				
				// Method 3: Search by filename pattern (last resort)
				if ( ! $attachment_id ) {
					$filename = basename( $decoded_path );
					$url_debug['steps'][] = 'Method 3: Searching by filename: ' . $filename;
					$attachment_id = $this->find_attachment_by_filename( $filename );
					$url_debug['steps'][] = $attachment_id ? '✅ Found attachment ID by filename: ' . $attachment_id : '❌ Not found by filename';
				}
			}
			
			// Method 4: Try attachment_url_to_postid (only if domain matches)
			if ( ! $attachment_id && strpos( $original_url, $base_url ) !== false ) {
				$url_debug['steps'][] = 'Method 4: Trying attachment_url_to_postid: ' . $original_url;
				$attachment_id = attachment_url_to_postid( $original_url );
				$url_debug['steps'][] = $attachment_id ? '✅ Found attachment ID: ' . $attachment_id : '❌ Not found';
				
				// If not found, try URL decoded version
				if ( ! $attachment_id ) {
					$decoded_url = urldecode( $original_url );
					if ( $decoded_url !== $original_url ) {
						$url_debug['steps'][] = 'Method 4b: Trying decoded URL: ' . $decoded_url;
						$attachment_id = attachment_url_to_postid( $decoded_url );
						$url_debug['steps'][] = $attachment_id ? '✅ Found attachment ID: ' . $attachment_id : '❌ Not found';
					}
				}
			}

			$url_debug['attachment_id'] = $attachment_id;
			if ( $attachment_id ) {
				$found_attachments++;
			}

			// Get S3 URL
			$s3_url = null;
			if ( $attachment_id ) {
				// Method A: Try to get S3 URL from attachment meta
				$url_debug['steps'][] = 'Getting S3 URL for attachment ' . $attachment_id;
				$s3_url = $this->get_s3_url_for_content( $attachment_id, $original_url );
				$url_debug['s3_url'] = $s3_url;
				$url_debug['steps'][] = $s3_url ? '✅ Found S3 URL from attachment: ' . $s3_url : '❌ No S3 URL found in attachment meta';
			}
			
			// Method B: If no S3 URL found, generate directly from path (direct replacement)
			if ( ! $s3_url && ! empty( $relative_path ) ) {
				$url_debug['steps'][] = 'Method B: Generating S3 URL directly from path: ' . $relative_path;
				$s3_url = $this->generate_s3_url_from_path( $relative_path );
				$url_debug['s3_url'] = $s3_url;
				$url_debug['steps'][] = $s3_url ? '✅ Generated S3 URL: ' . $s3_url : '❌ Failed to generate S3 URL (check settings)';
				$url_debug['direct_replacement'] = true;
			}
			
			if ( $s3_url ) {
				$found_s3_urls++;
			}

			// Build replacement
			if ( $s3_url ) {
				$quote_before = $matches[1][ $i ][0];
				$quote_after  = $matches[3][ $i ][0];
				$replacement  = $quote_before . esc_url( $s3_url ) . $quote_after;

				// Store replacement
				$replacements[ $offset ] = array(
					'original'    => $full_match,
					'replacement' => $replacement,
					'offset'      => $offset,
					'length'      => strlen( $full_match ),
				);
				$replaced_urls++;
				$replacement_method = isset( $url_debug['direct_replacement'] ) && $url_debug['direct_replacement'] ? ' (direct replacement)' : ' (from attachment)';
				$url_debug['steps'][] = '✅ Will replace: ' . $full_match . ' → ' . $replacement . $replacement_method;
			} else {
				$url_debug['steps'][] = '⚠️ Skipping replacement (no S3 URL available)';
			}

			$debug_info['urls'][] = $url_debug;
		}

		$debug_info['found_attachments'] = $found_attachments;
		$debug_info['found_s3_urls'] = $found_s3_urls;
		$debug_info['replaced_urls'] = $replaced_urls;

		// Apply replacements in reverse order
		if ( ! empty( $replacements ) ) {
			$debug_info['steps'][] = 'Applying ' . count( $replacements ) . ' replacements';
			krsort( $replacements );
			foreach ( $replacements as $replacement_data ) {
				$content = substr_replace(
					$content,
					$replacement_data['replacement'],
					$replacement_data['offset'],
					$replacement_data['length']
				);
			}
		} else {
			$debug_info['steps'][] = '⚠️ No replacements to apply';
		}

		// Handle srcset attributes separately
		$content = $this->replace_srcset_urls( $content );

		return $content;
	}
}

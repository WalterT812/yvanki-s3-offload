<?php
/**
 * S3 Client wrapper class
 *
 * @package Yvanki_S3_Offload
 */

// Exit if accessed directly
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Yvanki_S3_Client class
 */
class Yvanki_S3_Client {

	/**
	 * AWS S3 Client instance
	 *
	 * @var \Aws\S3\S3Client|null
	 */
	private $client = null;

	/**
	 * Configuration array
	 *
	 * @var array
	 */
	private $config = array();

	/**
	 * Whether SDK has been checked
	 *
	 * @var bool
	 */
	private $sdk_checked = false;

	/**
	 * Whether SDK is available
	 *
	 * @var bool
	 */
	private $sdk_available = false;

	/**
	 * Constructor
	 *
	 * @param array $config Configuration array with keys: region, bucket, base_prefix, credentials (access_key_id, secret_access_key).
	 */
	public function __construct( $config = array() ) {
		$defaults = array(
			'region'      => '',
			'bucket'      => '',
			'base_prefix' => '',
			'credentials' => array(
				'access_key_id'     => '',
				'secret_access_key' => '',
			),
		);

		$this->config = wp_parse_args( $config, $defaults );

		if ( defined( 'AS3CF_SETTINGS' ) ) {
			$as3cf_config = @unserialize( AS3CF_SETTINGS );
			if ( is_array( $as3cf_config ) ) {
				if ( isset( $as3cf_config['region'] ) ) {
					$this->config['region'] = $as3cf_config['region'];
				}
				if ( isset( $as3cf_config['bucket'] ) ) {
					$this->config['bucket'] = $as3cf_config['bucket'];
				}
				if ( isset( $as3cf_config['base-prefix'] ) ) {
					$this->config['base_prefix'] = $as3cf_config['base-prefix'];
				}
				if ( isset( $as3cf_config['access-key-id'] ) ) {
					$this->config['credentials']['access_key_id'] = $as3cf_config['access-key-id'];
				}
				if ( isset( $as3cf_config['secret-access-key'] ) ) {
					$this->config['credentials']['secret_access_key'] = $as3cf_config['secret-access-key'];
				}
			}
		}
	}

	/**
	 * Get AWS S3 Client instance (lazy loading)
	 *
	 * @return \Aws\S3\S3Client|null
	 */
	private function get_client() {
		if ( ! $this->sdk_checked ) {
			$this->sdk_checked = true;

			$autoload_path = YVANKI_S3_PLUGIN_DIR . 'vendor/autoload.php';
			if ( file_exists( $autoload_path ) ) {
				require_once $autoload_path;
			}

			if ( class_exists( '\Aws\S3\S3Client' ) ) {
				$this->sdk_available = true;
				error_log( '[Yvanki S3] AWS SDK is available' );
			} else {
				$this->sdk_available = false;
				error_log( '[Yvanki S3] AWS SDK is NOT available - class \Aws\S3\S3Client not found' );
				return null;
			}
		}

		if ( null !== $this->client ) {
			error_log( '[Yvanki S3] Returning cached AWS client instance' );
			return $this->client;
		}

		if ( ! $this->sdk_available ) {
			error_log( '[Yvanki S3] SDK not available, cannot create client' );
			return null;
		}

		if ( empty( $this->config['region'] ) || empty( $this->config['bucket'] ) ) {
			error_log( '[Yvanki S3] Missing required config - region: ' . ( empty( $this->config['region'] ) ? 'empty' : $this->config['region'] ) . ', bucket: ' . ( empty( $this->config['bucket'] ) ? 'empty' : $this->config['bucket'] ) );
			return null;
		}

		try {
			$client_config = array(
				'version' => 'latest',
				'region'  => $this->config['region'],
			);

			if ( ! empty( $this->config['credentials']['access_key_id'] ) &&
				 ! empty( $this->config['credentials']['secret_access_key'] ) ) {
				$client_config['credentials'] = array(
					'key'    => $this->config['credentials']['access_key_id'],
					'secret' => $this->config['credentials']['secret_access_key'],
				);
				error_log( '[Yvanki S3] Creating AWS client with credentials - region: ' . $this->config['region'] . ', bucket: ' . $this->config['bucket'] );
			} else {
				error_log( '[Yvanki S3] Creating AWS client without explicit credentials (using IAM role or env vars) - region: ' . $this->config['region'] . ', bucket: ' . $this->config['bucket'] );
			}

			$this->client = new \Aws\S3\S3Client( $client_config );
			error_log( '[Yvanki S3] AWS client created successfully' );
		} catch ( Exception $e ) {
			error_log( '[Yvanki S3] Failed to create AWS client: ' . $e->getMessage() );
			return null;
		}

		return $this->client;
	}

	/**
	 * Check if client is ready
	 *
	 * @return bool
	 */
	public function is_ready() {
		$client = $this->get_client();
		return null !== $client && ! empty( $this->config['bucket'] );
	}

	/**
	 * Upload file to S3
	 *
	 * @param string $local_path Local file path.
	 * @param string $key S3 object key.
	 * @return string|null S3 URL on success, null on failure.
	 */
	public function upload_file( $local_path, $key ) {
		error_log( '[Yvanki S3] upload_file() called - key: ' . $key . ', local_path: ' . $local_path );

		$client = $this->get_client();
		if ( null === $client ) {
			error_log( '[Yvanki S3] upload_file() failed - AWS client is null' );
			return null;
		}

		if ( ! file_exists( $local_path ) ) {
			error_log( '[Yvanki S3] upload_file() failed - local file does not exist: ' . $local_path );
			return null;
		}

		error_log( '[Yvanki S3] Calling putObject - bucket: ' . $this->config['bucket'] . ', key: ' . $key );

		try {
			$put_params = array(
				'Bucket'     => $this->config['bucket'],
				'Key'        => $key,
				'SourceFile' => $local_path,
			);

			$result = $client->putObject( $put_params );

			$object_url = $result->get( 'ObjectURL' );
			error_log( '[Yvanki S3] putObject SUCCESS - ObjectURL: ' . $object_url );

			return $object_url;
		} catch ( \Aws\S3\Exception\S3Exception $e ) {
			$error_code = $e->getAwsErrorCode();
			$error_message = $e->getAwsErrorMessage();
			error_log( '[Yvanki S3] putObject FAILED (S3Exception) - ErrorCode: ' . $error_code . ', ErrorMessage: ' . $error_message );

			if ( 'AccessControlListNotSupported' === $error_code ) {
				error_log( '[Yvanki S3] ERROR: Bucket has ACL disabled. This error should not occur as ACL parameter was removed.' );
			} elseif ( 'AccessDenied' === $error_code || 'InvalidAccessKeyId' === $error_code || 'SignatureDoesNotMatch' === $error_code ) {
				error_log( '[Yvanki S3] ERROR: Permission denied - check AWS credentials and bucket permissions' );
			}

			return null;
		} catch ( Exception $e ) {
			error_log( '[Yvanki S3] putObject FAILED (Exception) - Message: ' . $e->getMessage() . ', Type: ' . get_class( $e ) );
			return null;
		}
	}

	/**
	 * Delete file from S3
	 *
	 * @param string $key S3 object key.
	 * @return bool
	 */
	public function delete_file( $key ) {
		$client = $this->get_client();
		if ( null === $client ) {
			return false;
		}

		try {
			$client->deleteObject(
				array(
					'Bucket' => $this->config['bucket'],
					'Key'    => $key,
				)
			);
			return true;
		} catch ( Exception $e ) {
			return false;
		}
	}

	/**
	 * Check if file exists in S3
	 *
	 * @param string $key S3 object key.
	 * @return bool
	 */
	public function file_exists( $key ) {
		$client = $this->get_client();
		if ( null === $client ) {
			return false;
		}

		try {
			$client->headObject(
				array(
					'Bucket' => $this->config['bucket'],
					'Key'    => $key,
				)
			);
			return true;
		} catch ( Exception $e ) {
			return false;
		}
	}

	/**
	 * Generate S3 URL from key
	 *
	 * @param string $key S3 object key.
	 * @return string|null S3 URL or null if config is invalid.
	 */
	public function get_url( $key ) {
		if ( empty( $this->config['bucket'] ) || empty( $this->config['region'] ) ) {
			return null;
		}

		return sprintf(
			'https://%s.s3.%s.amazonaws.com/%s',
			$this->config['bucket'],
			$this->config['region'],
			$key
		);
	}

}


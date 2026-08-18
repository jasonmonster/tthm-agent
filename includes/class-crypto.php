<?php
/**
 * Symmetric encryption for the Anthropic API key.
 *
 * The key is encrypted with AES-256-CBC, keyed off the site's AUTH_KEY /
 * SECURE_AUTH_KEY salts from wp-config.php. Ciphertext is stored in an option;
 * plaintext exists only transiently at API-call time and is never sent to the
 * browser.
 *
 * @package TTHM_Agent
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Encrypt / decrypt helper.
 */
class TTHM_Agent_Crypto {

	const CIPHER = 'aes-256-cbc';

	/**
	 * Derive a 32-byte encryption key from the site's auth salts.
	 *
	 * Uses SHA-256 over AUTH_KEY . AUTH_SALT so the key is site-specific and
	 * never stored anywhere. If the salts are the wp-config defaults (i.e. not
	 * set), encryption still works but is weaker; the settings screen warns
	 * about that case.
	 *
	 * @return string 32 raw bytes.
	 */
	private static function derive_key() {
		$material = '';
		$material .= defined( 'AUTH_KEY' ) ? AUTH_KEY : '';
		$material .= defined( 'AUTH_SALT' ) ? AUTH_SALT : '';
		$material .= defined( 'SECURE_AUTH_KEY' ) ? SECURE_AUTH_KEY : '';

		if ( '' === $material ) {
			// Last resort so we never key off an empty string. Site-stable.
			$material = wp_salt( 'auth' );
		}

		return hash( 'sha256', $material, true );
	}

	/**
	 * Are the wp-config auth salts real (not placeholders)? Used to warn admins.
	 *
	 * @return bool
	 */
	public static function has_strong_salts() {
		if ( ! defined( 'AUTH_KEY' ) ) {
			return false;
		}
		$val = AUTH_KEY;
		return is_string( $val ) && strlen( $val ) >= 32 && 'put your unique phrase here' !== $val;
	}

	/**
	 * Encrypt a plaintext string.
	 *
	 * @param string $plaintext Raw secret.
	 * @return string|false Base64 "iv:ciphertext" bundle, or false on failure.
	 */
	public static function encrypt( $plaintext ) {
		if ( ! function_exists( 'openssl_encrypt' ) ) {
			return false;
		}
		$plaintext = (string) $plaintext;
		if ( '' === $plaintext ) {
			return '';
		}

		$key    = self::derive_key();
		$iv_len = openssl_cipher_iv_length( self::CIPHER );
		$iv     = openssl_random_pseudo_bytes( $iv_len );

		$ciphertext = openssl_encrypt( $plaintext, self::CIPHER, $key, OPENSSL_RAW_DATA, $iv );
		if ( false === $ciphertext ) {
			return false;
		}

		// Store IV alongside ciphertext; IV is not secret.
		return base64_encode( $iv . $ciphertext );
	}

	/**
	 * Decrypt a bundle produced by encrypt().
	 *
	 * @param string $bundle Base64 "iv.ciphertext" bundle.
	 * @return string|false Plaintext, or false on failure.
	 */
	public static function decrypt( $bundle ) {
		if ( ! function_exists( 'openssl_decrypt' ) ) {
			return false;
		}
		$bundle = (string) $bundle;
		if ( '' === $bundle ) {
			return '';
		}

		$raw = base64_decode( $bundle, true );
		if ( false === $raw ) {
			return false;
		}

		$key    = self::derive_key();
		$iv_len = openssl_cipher_iv_length( self::CIPHER );
		if ( strlen( $raw ) <= $iv_len ) {
			return false;
		}

		$iv         = substr( $raw, 0, $iv_len );
		$ciphertext = substr( $raw, $iv_len );

		$plaintext = openssl_decrypt( $ciphertext, self::CIPHER, $key, OPENSSL_RAW_DATA, $iv );

		return $plaintext; // false on failure.
	}

	/**
	 * Store an API key encrypted. Empty string clears it.
	 *
	 * @param string $plaintext Raw API key.
	 * @return bool True on success.
	 */
	public static function store_api_key( $plaintext ) {
		$plaintext = trim( (string) $plaintext );
		if ( '' === $plaintext ) {
			delete_option( TTHM_Agent_Settings::OPT_API_KEY );
			delete_option( TTHM_Agent_Settings::OPT_KEY_SET_AT );
			delete_option( TTHM_Agent_Settings::OPT_KEY_REJECTED );
			return true;
		}

		$bundle = self::encrypt( $plaintext );
		if ( false === $bundle ) {
			return false;
		}

		$stored = update_option( TTHM_Agent_Settings::OPT_API_KEY, $bundle, false );

		if ( $stored ) {
			// Storing a key starts the expiry clock, so rotating resets it without
			// anyone having to remember a date. Kept in its own option rather than
			// the settings array, which the settings form rebuilds from defaults
			// on every save and would otherwise wipe.
			// Same clock the expiry maths reads, so the two can never disagree.
			update_option( TTHM_Agent_Settings::OPT_KEY_SET_AT, TTHM_Agent_Settings::now(), false );

			// A fresh key deserves a fresh benefit of the doubt.
			delete_option( TTHM_Agent_Settings::OPT_KEY_REJECTED );
		}

		return $stored;
	}

	/**
	 * Retrieve and decrypt the stored API key.
	 *
	 * @return string Plaintext key, or '' if none / failure.
	 */
	public static function get_api_key() {
		$bundle = get_option( TTHM_Agent_Settings::OPT_API_KEY, '' );
		if ( '' === $bundle ) {
			return '';
		}
		$plain = self::decrypt( $bundle );
		return is_string( $plain ) ? $plain : '';
	}

	/**
	 * Whether a non-empty API key is stored.
	 *
	 * @return bool
	 */
	public static function has_api_key() {
		$bundle = get_option( TTHM_Agent_Settings::OPT_API_KEY, '' );
		return '' !== $bundle;
	}
}

<?php
// Brownie for WordPress: Extension API (for companion plugins).
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/* ===================== SECTION 04b: EXTENSION API (FOR COMPANION PLUGINS) ===================== */

final class Brownie_Extension_API {

	// Build a success envelope for companion plugin tools.
	public static function ok( $data ): array {
		return Brownie_Core::ok( $data );
	}

	// Build an error envelope for companion plugin tools.
	public static function error( string $code, string $message ): array {
		return Brownie_Core::error( $code, $message );
	}

	// Execute a verified, logged, undoable field change for an approved companion write tool.
	public static function change( array $context, array $change ) {
		$tool_id = isset( $context['tool'] ) ? (string) $context['tool'] : '';
		$tool    = '' !== $tool_id ? Brownie_Registry::get_tool( $tool_id ) : null;
		if ( ! is_array( $tool ) || empty( $tool['external'] ) || 'write' !== $tool['kind'] ) {
			return new WP_Error( 'invalid_context', __( 'Brownie_Extension_API::change() must be called from an approved companion write tool, with the context Brownie passed to it.', 'brownie' ) );
		}
		if ( ! isset( $context['job_id'], $context['ai_name'], $context['user_id'] ) || ! array_key_exists( 'dry_run', $context ) ) {
			return new WP_Error( 'invalid_context', __( 'The Brownie context is incomplete.', 'brownie' ) );
		}
		$object_type = isset( $change['object_type'] ) ? sanitize_key( (string) $change['object_type'] ) : '';
		$ext         = '' !== $object_type ? Brownie_Registry::get_extension_for_object_type( $object_type ) : null;
		if ( ! $ext || $ext['plugin'] !== $tool['extension'] ) {
			return new WP_Error( 'invalid_object_type', __( 'This object type is not registered by the extension that owns this tool.', 'brownie' ) );
		}
		$field = isset( $change['field'] ) ? (string) $change['field'] : '';
		if ( '' === $field || strlen( $field ) > 60 ) {
			return new WP_Error( 'invalid_field', __( 'Field must be 1 to 60 characters.', 'brownie' ) );
		}
		$object_key = isset( $change['object_key'] ) ? (string) $change['object_key'] : '';
		if ( strlen( $object_key ) > 191 ) {
			return new WP_Error( 'invalid_object_key', __( 'object_key must be at most 191 characters.', 'brownie' ) );
		}
		if ( empty( $change['read'] ) || ! is_callable( $change['read'] ) || empty( $change['write'] ) || ! is_callable( $change['write'] ) ) {
			return new WP_Error( 'invalid_callbacks', __( 'Both read and write callbacks are required.', 'brownie' ) );
		}
		if ( ! array_key_exists( 'new_value', $change ) || ! is_scalar( $change['new_value'] ) ) {
			return new WP_Error( 'invalid_value', __( 'new_value must be a string or number.', 'brownie' ) );
		}

		return Brownie_Core::apply_field_change(
			array(
				'context'      => $context,
				'object_type'  => $object_type,
				'object_id'    => isset( $change['object_id'] ) ? max( 0, (int) $change['object_id'] ) : 0,
				'object_key'   => $object_key,
				'field'        => $field,
				'new_value'    => (string) $change['new_value'],
				'has_expected' => array_key_exists( 'expected_old', $change ),
				'expected_old' => array_key_exists( 'expected_old', $change ) ? (string) $change['expected_old'] : '',
				'reader'       => $change['read'],
				'writer'       => $change['write'],
			)
		);
	}
}


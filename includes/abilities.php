<?php
// Brownie for WordPress: MCP door (WordPress abilities API).
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/* ===================== SECTION 10: MCP DOOR (WORDPRESS ABILITIES API) ===================== */

class Brownie_MCP {

	// Hook WordPress Abilities API category and ability registration.
	public static function init(): void {
		if ( ! function_exists( 'wp_register_ability' ) ) {
			return;
		}
		add_action( 'wp_abilities_api_categories_init', array( __CLASS__, 'register_category' ) );
		add_action( 'wp_abilities_api_init', array( __CLASS__, 'register_abilities' ) );
	}

	// Register the Brownie ability category.
	public static function register_category(): void {
		if ( ! function_exists( 'wp_register_ability_category' ) ) {
			return;
		}
		wp_register_ability_category(
			'brownie',
			array(
				'label'       => __( 'Brownie', 'brownie' ),
				'description' => __( "Your AI's little magic helper inside WordPress.", 'brownie' ),
			)
		);
	}

	// Register all currently available Brownie tools with the WordPress Abilities API.
	public static function register_abilities(): void {
		if ( ! function_exists( 'wp_register_ability' ) ) {
			return;
		}

		$available = Brownie_Registry::get_available_tools();

		foreach ( $available as $tool_id => $tool ) {
			$schema = $tool['input_schema'];
			$props  = isset( $schema['properties'] ) ? (array) $schema['properties'] : array();

			if ( 'write' === $tool['kind'] ) {
				if ( ! isset( $props['ai_name'] ) ) {
					$props['ai_name'] = array(
						'type'        => 'string',
						'description' => __( 'Optional name of the AI assistant.', 'brownie' ),
					);
				}
				if ( empty( $tool['manage_job'] ) ) {
					if ( ! isset( $props['job_id'] ) ) {
						$props['job_id'] = array(
							'type'        => 'string',
							'description' => __( 'Optional open Brownie job ID.', 'brownie' ),
						);
					}
					if ( ! isset( $props['dry_run'] ) ) {
						$props['dry_run'] = array(
							'type'        => 'boolean',
							'default'     => false,
							'description' => __( 'Preview changes without saving.', 'brownie' ),
						);
					}
				}
				$schema['properties'] = $props;
			}

			$capability = $tool['capability'];

			wp_register_ability(
				'brownie/' . $tool_id,
				array(
					'label'               => $tool['label'],
					'description'         => $tool['description'],
					'category'            => 'brownie',
					'input_schema'        => $schema,
					'output_schema'       => array( 'type' => 'object' ),
					'permission_callback' => static function () use ( $capability ): bool {
						return current_user_can( $capability );
					},
					'execute_callback'    => static function ( $input = array() ) use ( $tool_id ) {
						$input   = is_array( $input ) ? $input : array();
						$context = array(
							'ai_name' => isset( $input['ai_name'] ) && is_string( $input['ai_name'] ) ? $input['ai_name'] : 'Unknown AI',
							'job_id'  => isset( $input['job_id'] ) && is_string( $input['job_id'] ) ? $input['job_id'] : '',
							'dry_run' => ! empty( $input['dry_run'] ),
						);
						$result = Brownie_Core::run_tool( $tool_id, $input, $context );
						if ( empty( $result['ok'] ) ) {
							$code    = (string) ( $result['error']['code'] ?? 'tool_failed' );
							$message = (string) ( $result['error']['message'] ?? __( 'Tool execution failed.', 'brownie' ) );
							return new WP_Error(
								$code,
								$message,
								array(
									'status'  => Brownie_REST::status_for_error( $code ),
									'brownie' => $result,
								)
							);
						}
						return $result;
					},
					'meta'                => array(
						'annotations' => array(
							'readonly'    => ( 'read' === $tool['kind'] ),
							'destructive' => ! empty( $tool['destructive'] ),
							'idempotent'  => ! empty( $tool['idempotent'] ),
						),
						'mcp'         => array(
							'public' => true,
						),
						'show_in_rest' => true,
					),
				)
			);
		}
	}
}


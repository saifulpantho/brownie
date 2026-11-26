# Companion plugins (developer guide)

[← Back to README](../README.md)

## Zero-Trust Extension Gateway & Approved Plugins System

### Why This Was Added

Companion WordPress plugins (such as form builders like FumiForm or booking plugins) often want to expose safe AI tools without duplicating authentication, pairing keys, rate limiting, job tracking, Change Log auditing, or Undo infrastructure.

Brownie's Extension Gateway lets companion plugins plug into Brownie cleanly while keeping `brownie.php` completely generic and free of companion-specific code.

### Zero-Trust Guardrails

1. **Explicit Admin Allowlist (`approved_plugins`):** Calling `Brownie_Registry::register_extension()` only announces a plugin to Brownie. Its tools are **not** loaded into `Brownie_Registry::get_tools()`, REST `/tools` or `/run`, MCP `wp_register_ability()`, Undo, Watchdog, or speed-limit hooks until an Administrator explicitly clicks **Approve** in **Brownie → Connections → Companion plugins**.
2. **Immutable `wp-config.php` Lock (`BROWNIE_APPROVED_PLUGINS`):** Defining `BROWNIE_APPROVED_PLUGINS` in `wp-config.php` overrides the database allowlist and locks the **Approved Plugins** panel so no additional plugins can be approved or revoked from the admin UI:

       define( 'BROWNIE_APPROVED_PLUGINS', array(
           'fumiform/fumiform.php',
       ) );

3. **Every Companion Tool Starts OFF:** When an approved extension is first discovered, every external tool (read and write) defaults to **OFF** in `brownie_settings` until an Administrator turns it on in **Brownie → Tools**. The Approved Plugins table lists each tool with its kind, capability and whether it supports previews before you approve. Revoking an extension clears its saved tool switches (also for inactive plugins), so a future re-approval starts with everything OFF.
   - **Capability floor:** read tools must use a capability that subscribers and customers lack (e.g. `edit_posts`); write tools one that contributors and authors lack too (e.g. `edit_others_posts`). `read`, `exist` and `level_0` are always refused. Weaker tools are skipped with a `_doing_it_wrong` notice.
   - **Verified identity:** `plugin` must be the basename of an **active** plugin (or an mu-plugin), and every callback (tools, `can_undo`, `read_object`, `write_object`, `watchdog_urls`, `count_changes`) must be defined inside that plugin's own files. Built-in PHP functions are refused as callbacks. Otherwise the whole registration is refused.
   - **Inactive approvals:** approved plugins that are deactivated stay listed as *Approved, not active* with a **Revoke** button.
4. **Core Protection Against Collisions:** External extensions can never override or collide with any built-in Brownie tool ID or any built-in `object_type` (`post`, `attachment`, `redirect`, `option`, `cache`, `application`), nor hijack another extension's tool IDs or `object_types`. External tools cannot set `manage_job => true`.
5. **Fail-Closed Custom Undo:** When undoing a change whose `object_type` is owned by an extension, `Brownie_Core::undo_change()` requires the extension to be currently approved, requires `can_undo` to be callable and return strictly `true` (`=== true`) for `( $user_id, $object_type, $object_id, $field )`, and verifies restoration via `read_object` and `write_object`. If `can_undo` is missing or returns anything other than `true`, the undo is refused with a `forbidden` error.
6. **Strict Input Normalization with Opt-In `additionalProperties`:** `Brownie_Core::normalize_input()` strips undeclared keys by default. Only when a schema explicitly sets `'additionalProperties' => true` are extra keys accepted—with dynamic keys sanitized via `sanitize_key()` and recursion strictly capped at 5 levels.

---

### Developer Reference: Registering a Companion Plugin

Companion plugins should hook into `brownie_register_extensions` (fired on WordPress `init` at priority `5`, before `Brownie_MCP` registers abilities) and call `Brownie_Registry::register_extension()`. Custom `object_types` must be lowercase keys up to 20 characters (`varchar(20)` in `wp_brownie_log`). Tool IDs may only use lowercase letters, digits and single dashes (max 60 characters, e.g. `my-plugin-update`) so they work as MCP ability names; other IDs are skipped with a `_doing_it_wrong` notice.

    add_action( 'brownie_register_extensions', function () {
        if ( ! class_exists( 'Brownie_Registry' ) ) {
            return;
        }

        Brownie_Registry::register_extension( array(
            'plugin'        => plugin_basename( __FILE__ ),
            'name'          => 'My Companion Plugin',
            'description'   => 'Adds safe AI tools for custom records.',
            'object_types'  => array( 'my_record' ), // max 20 chars, non-builtin
            'can_undo'      => function ( int $user_id, string $object_type, int $object_id, string $field ): bool {
                // Return strictly true only when allowed (note: Watchdog passes $user_id = 0).
                if ( 0 === $user_id ) {
                    return true;
                }
                return user_can( $user_id, 'edit_others_posts' );
            },
            'read_object'   => function ( string $object_type, int $object_id, string $field ) {
                // Return current scalar string value or WP_Error.
                return get_my_record_field( $object_id, $field );
            },
            'write_object'  => function ( string $object_type, int $object_id, string $field, string $value ) {
                // Restore old value; return true or WP_Error/false.
                return update_my_record_field( $object_id, $field, $value );
            },
            'watchdog_urls' => function ( array $object_ids, string $job_id, string $object_type ): array {
                // Optional: return same-site frontend URLs for Watchdog to verify.
                return array(
                    array( 'url' => home_url( '/my-records/' ), 'must_exist' => true ),
                );
            },
            'count_changes' => function ( string $tool_id, array $args ): int {
                // Optional: return planned change count for rate limiting (defaults to 1).
                return 1;
            },
            'tools'         => array(
                array(
                    'id'           => 'my-plugin-list',
                    'section'      => 'My Plugin',
                    'label'        => 'List Records',
                    'description'  => 'Lists custom records.',
                    'kind'         => 'read',
                    'capability'   => 'edit_others_posts',
                    'idempotent'   => true,
                    'input_schema' => array(
                        'type'       => 'object',
                        'properties' => array(
                            'limit' => array( 'type' => 'integer', 'default' => 20, 'minimum' => 1, 'maximum' => 100 ),
                        ),
                    ),
                    'callback'     => 'my_plugin_tool_list',
                ),
                array(
                    'id'           => 'my-plugin-update',
                    'section'      => 'My Plugin',
                    'label'        => 'Update Record',
                    'description'  => 'Updates a custom record field with Undo support.',
                    'kind'         => 'write', // Defaults OFF in Brownie -> Tools
                    'supports_dry_run' => true, // Required for previews: your callback must check $context['dry_run'] and change nothing when it is true. Without this, Brownie refuses dry runs.
                    'capability'   => 'edit_others_posts',
                    'idempotent'   => true,
                    'input_schema' => array(
                        'type'                 => 'object',
                        'required'             => array( 'id' ),
                        'additionalProperties' => true, // Opt-in dynamic keys (sanitized & max depth 5)
                        'properties'           => array(
                            'id'    => array( 'type' => 'integer', 'minimum' => 1 ),
                            'title' => array( 'type' => 'string' ),
                        ),
                    ),
                    'callback'     => 'my_plugin_tool_update',
                ),
            ),
        ) );
    } );

#### Writing changes safely: Brownie_Extension_API::change()

Companion write tools should never write data directly. Instead, they call `Brownie_Extension_API::change( $context, $change )` with the `$context` their callback received.

The `$change` array uses these keys:

- `object_type` (string, required): must be one of the extension's own `object_types`.
- `object_id` (int, optional).
- `object_key` (string, up to 191 characters, optional): use it for things named by text, such as a menu location (`primary`), an option name, or a product SKU.
- `field` (1–60 characters).
- `new_value` (string or number).
- `expected_old` (optional): if the current value differs, the change is skipped with status `skipped_old_mismatch`.
- `read` (callable): returns the current value as a string.
- `write` (callable): takes the new string value.

Brownie then does the following:

1. Reads the current value.
2. Respects dry runs automatically. In a dry run, the status is `dry_run` and nothing is written.
3. Writes the new value.
4. Reads the value back.
5. If the read-back value is different, restores the old value and sets the status to `failed`.
6. Logs the change, so it can be undone and checked by the Watchdog.

`change()` returns an array with `field`, `old`, `new`, `read_back`, `status` and `change_id`. For bad input, such as an `object_type` that the tool's extension does not own, it returns a `WP_Error`.

Tools that use `change()` for every write can safely set `'supports_dry_run' => true`.

Tool callbacks must return `Brownie_Extension_API::ok( $data )` or `Brownie_Extension_API::error( $code, $message )`. These work the same as `Brownie_Core::ok()` and `Brownie_Core::error()`. If a callback returns a `WP_Error`, Brownie converts it to a Brownie error. Any other return value becomes the error `bad_tool_result`.

Example:

    function my_plugin_tool_update( array $args, array $context ): array {
        $res = Brownie_Extension_API::change( $context, array(
            'object_type' => 'my_record',
            'object_id'   => (int) $args['id'],
            'field'       => 'title',
            'new_value'   => (string) $args['title'],
            'read'        => function () use ( $args ) { return (string) get_my_record_field( (int) $args['id'], 'title' ); },
            'write'       => function ( string $v ) use ( $args ) { return update_my_record_field( (int) $args['id'], 'title', $v ); },
        ) );
        if ( is_wp_error( $res ) ) {
            return Brownie_Extension_API::error( $res->get_error_code(), $res->get_error_message() );
        }
        return Brownie_Extension_API::ok( array( 'changes' => array( $res ) ) );
    }

**Other rules for companion tools:**

- `object_key` is passed as an extra LAST argument to `can_undo( $user_id, $object_type, $object_id, $field, $object_key )`, `read_object( $object_type, $object_id, $field, $object_key )` and `write_object( $object_type, $object_id, $field, $value, $object_key )`. `watchdog_urls( $object_ids, $job_id, $object_type, $object_keys )` receives the list of keys as a 4th argument. Older callbacks with fewer parameters keep working.
- Write tools may set `'destructive' => true` (for example, delete tools). This is shown to MCP clients.
- Input nesting is limited to 5 levels. Send big nested data, such as Elementor JSON, as a string and decode it in your tool.
- With `'additionalProperties' => true`, extra input keys are kept exactly as written when they only use letters, digits, `_` or `-` (max 64 characters, for example `ProductSKU`). Other keys are cleaned with `sanitize_key()`.
- WPCode snippets cannot register as companions, because their code is not inside a plugin folder. Use a small plugin or a must-use plugin in `wp-content/mu-plugins/` instead.
- Revoking a plugin that still has undoable changes asks for confirmation first ("Revoke anyway"). After revoking, Brownie can no longer undo or Watchdog-check those changes.

---



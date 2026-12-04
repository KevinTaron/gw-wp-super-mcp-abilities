<?php
/**
 * Permission helpers for the abilities.
 *
 * Every ability checks the capabilities of the user authenticated via the MCP
 * transport (usually an application password). Object-level checks use the ID
 * from the ability input; if the object does not exist, the generic capability
 * applies and the execute callback returns its own not-found error.
 */

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

/**
 * Permission callback requiring a plain capability.
 */
function gw_mcp_cap( $cap ) {
    return static function ( $input = null ) use ( $cap ) {
        return current_user_can( $cap );
    };
}

/**
 * Permission callback requiring a meta capability on the post given in the input.
 */
function gw_mcp_cap_for_post( $meta_cap, $id_key, $fallback_cap ) {
    return static function ( $input = null ) use ( $meta_cap, $id_key, $fallback_cap ) {
        $id = ( is_array( $input ) && isset( $input[ $id_key ] ) ) ? absint( $input[ $id_key ] ) : 0;
        if ( $id && get_post( $id ) ) {
            return current_user_can( $meta_cap, $id );
        }
        return current_user_can( $fallback_cap );
    };
}

/**
 * Permission callback for creating content of a post type.
 * Publishing statuses additionally require the publish capability.
 *
 * @param string|null $post_type      Fixed post type, or null to read it from $input['post_type'].
 * @param string      $default_status Status the execute callback uses when none is given.
 */
function gw_mcp_can_create( $post_type, $default_status ) {
    return static function ( $input = null ) use ( $post_type, $default_status ) {
        $type = $post_type;
        if ( null === $type ) {
            $type = ( is_array( $input ) && isset( $input['post_type'] ) ) ? sanitize_key( $input['post_type'] ) : '';
        }
        $type_object = $type ? get_post_type_object( $type ) : null;
        if ( ! $type_object ) {
            return current_user_can( 'edit_posts' );
        }
        if ( ! current_user_can( $type_object->cap->create_posts ) ) {
            return false;
        }
        $status = ( is_array( $input ) && ! empty( $input['status'] ) ) ? sanitize_key( $input['status'] ) : $default_status;
        if ( in_array( $status, array( 'publish', 'future', 'private' ), true ) ) {
            return current_user_can( $type_object->cap->publish_posts );
        }
        return true;
    };
}

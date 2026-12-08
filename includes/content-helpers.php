<?php
/**
 * Content helpers: slug handling, revision snapshots, text search contexts.
 */

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

/**
 * Reads an optional slug from the ability input.
 *
 * @return string|null|WP_Error Sanitized slug, null if none was given, WP_Error if it sanitizes to nothing.
 */
function gw_mcp_slug_from_input( $input ) {
    if ( ! is_array( $input ) || ! isset( $input['slug'] ) || '' === trim( (string) $input['slug'] ) ) {
        return null;
    }

    $slug = sanitize_title( (string) $input['slug'] );

    if ( '' === $slug ) {
        return new WP_Error( 'invalid_slug', 'The slug is empty after sanitizing. Use letters, digits and hyphens.' );
    }

    return $slug;
}

/**
 * Slug part of a create/update response. Reports when WordPress changed the requested slug.
 */
function gw_mcp_slug_response( $post_id, $requested ) {
    clean_post_cache( $post_id );
    $post = get_post( $post_id );
    $out  = array( 'slug' => $post ? $post->post_name : '' );

    if ( null === $requested || ! $post ) {
        return $out;
    }

    if ( $post->post_name !== $requested ) {
        $out['slug_requested'] = $requested;
        $out['slug_note']      = 'WordPress adjusted the requested slug because it is already in use or reserved.';
    } elseif ( in_array( $post->post_status, array( 'draft', 'pending' ), true ) ) {
        $out['slug_note'] = 'Draft: WordPress checks slug uniqueness on publish and may append -2 then.';
    }

    return $out;
}
/**
 * Makes sure the current state of a post exists as a revision and returns its ID.
 *
 * Works for post types without revision support as well (the revision row is
 * created directly). Those revisions are not listed in the editor, but can be
 * restored by ID with wp_restore_post_revision().
 *
 * @return int|null Revision ID, or null if none could be created.
 */
function gw_mcp_snapshot_revision( $post ) {
    if ( ! function_exists( '_wp_put_post_revision' ) ) {
        require_once ABSPATH . WPINC . '/revision.php';
    }

    $candidates = get_posts(
        array(
            'post_type'        => 'revision',
            'post_status'      => 'inherit',
            'post_parent'      => $post->ID,
            'posts_per_page'   => 5,
            'orderby'          => 'ID',
            'order'            => 'DESC',
            'suppress_filters' => true,
        )
    );

    foreach ( $candidates as $candidate ) {
        if ( wp_is_post_autosave( $candidate ) ) {
            continue;
        }
        if ( $candidate->post_content === $post->post_content
            && $candidate->post_title === $post->post_title
            && $candidate->post_excerpt === $post->post_excerpt ) {
            return (int) $candidate->ID;
        }
        break;
    }

    $revision_id = _wp_put_post_revision( $post );

    return ( $revision_id && ! is_wp_error( $revision_id ) ) ? (int) $revision_id : null;
}

/**
 * Byte offsets of all non-overlapping occurrences (same semantics as str_replace()).
 */
function gw_mcp_find_offsets( $haystack, $needle ) {
    $offsets = array();
    $length  = strlen( $needle );
    $pos     = 0;

    if ( 0 === $length ) {
        return $offsets;
    }

    while ( false !== ( $pos = strpos( $haystack, $needle, $pos ) ) ) {
        $offsets[] = $pos;
        $pos      += $length;
    }

    return $offsets;
}

/**
 * UTF-8 safe byte cut.
 */
function gw_mcp_strcut( $string, $start, $length ) {
    if ( $length <= 0 ) {
        return '';
    }
    return function_exists( 'mb_strcut' ) ? mb_strcut( $string, $start, $length, 'UTF-8' ) : substr( $string, $start, $length );
}

/**
 * Context around a match: text before and after it.
 */
function gw_mcp_match_context( $haystack, $offset, $match_length, $radius = 60 ) {
    $from = max( 0, $offset - $radius );

    return array(
        'before' => gw_mcp_strcut( $haystack, $from, $offset - $from ),
        'after'  => gw_mcp_strcut( $haystack, $offset + $match_length, $radius ),
    );
}
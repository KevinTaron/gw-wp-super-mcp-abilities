<?php
/**
 * Targeted text replacement in post content.
 */

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

add_action( 'gw_mcp_register_abilities', 'gw_mcp_register_replace_abilities' );

function gw_mcp_register_replace_abilities() {

    if ( gw_mcp_is_ability_active( 'replace_in_post' ) && function_exists( 'wp_register_ability' ) ) {
        wp_register_ability(
            'gw/replace-in-post',
            array(
                'category'            => 'gw',
                'label'               => 'Replace Text in Content',
                'description'         => 'Replaces an exact text passage in the raw content (or title/excerpt) of any post, page or CPT entry instead of overwriting the whole content. Matching is exact, case-sensitive and works on the stored block markup as returned by gw/read-post-details (block attributes are JSON-escaped there, e.g. \u003c). Aborts without saving if the number of matches differs from expected_count. Use dry_run to preview. Before saving, the previous state is stored as a revision.',
                'input_schema'        => array(
                    'type'       => 'object',
                    'properties' => array(
                        'post_id' => array(
                            'type'        => 'integer',
                            'description' => 'ID of the post, page or CPT entry.',
                        ),
                        'search' => array(
                            'type'        => 'string',
                            'description' => 'Exact text to find (case-sensitive, whitespace counts).',
                        ),
                        'replace' => array(
                            'type'        => 'string',
                            'description' => 'Replacement text. May be empty to delete the passage.',
                        ),
                        'expected_count' => array(
                            'type'        => 'integer',
                            'description' => 'How many matches are expected. If the actual number differs, nothing is changed. Default 1.',
                            'default'     => 1,
                            'minimum'     => 1,
                        ),
                        'field' => array(
                            'type'        => 'string',
                            'description' => 'Which field to edit: content (default), title or excerpt.',
                            'enum'        => array( 'content', 'title', 'excerpt' ),
                            'default'     => 'content',
                        ),
                        'dry_run' => array(
                            'type'        => 'boolean',
                            'description' => 'If true, only report matches and previews, save nothing. Default false.',
                            'default'     => false,
                        ),
                        'if_modified_gmt' => array(
                            'type'        => 'string',
                            'description' => 'Optional modified_gmt value from gw/read-post-details. Aborts if the entry was changed after that.',
                        ),
                    ),
                    'required' => array( 'post_id', 'search', 'replace' ),
                ),
                'permission_callback' => gw_mcp_cap_for_post( 'edit_post', 'post_id', 'edit_posts' ),
                'execute_callback'    => 'gw_replace_in_post_execute',
                'meta' => array( 'mcp' => array( 'public' => true ) ),
            )
        );
    }
}
function gw_replace_in_post_execute( $input ) {
    $post_id = intval( $input['post_id'] );
    $post    = get_post( $post_id );

    if ( ! $post || 'auto-draft' === $post->post_status || 'revision' === $post->post_type ) {
        return new WP_Error( 'not_found', 'Content not found.' );
    }

    $columns = array(
        'content' => 'post_content',
        'title'   => 'post_title',
        'excerpt' => 'post_excerpt',
    );
    $field   = isset( $input['field'] ) && '' !== $input['field'] ? (string) $input['field'] : 'content';

    if ( ! isset( $columns[ $field ] ) ) {
        return new WP_Error( 'invalid_field', 'field must be content, title or excerpt.' );
    }

    $column   = $columns[ $field ];
    $search   = isset( $input['search'] ) ? (string) $input['search'] : '';
    $replace  = isset( $input['replace'] ) ? (string) $input['replace'] : '';
    $expected = isset( $input['expected_count'] ) ? (int) $input['expected_count'] : 1;
    $dry_run  = ! empty( $input['dry_run'] );

    if ( '' === $search ) {
        return new WP_Error( 'empty_search', 'search must not be empty.' );
    }
    if ( $expected < 1 ) {
        return new WP_Error( 'invalid_expected_count', 'expected_count must be at least 1.' );
    }
    if ( $search === $replace ) {
        return new WP_Error( 'nothing_to_change', 'search and replace are identical.' );
    }
    if ( ! empty( $input['if_modified_gmt'] ) && (string) $input['if_modified_gmt'] !== $post->post_modified_gmt ) {
        return new WP_Error(
            'modified_since_read',
            sprintf(
                'The entry was modified after %s (now %s). Read it again with gw/read-post-details before replacing. Nothing was changed.',
                $input['if_modified_gmt'],
                $post->post_modified_gmt
            )
        );
    }

    $haystack = (string) $post->$column;
    $offsets  = gw_mcp_find_offsets( $haystack, $search );
    $found    = count( $offsets );

    if ( $found !== $expected ) {
        $message = sprintf( 'Expected %d match(es) in %s, found %d. Nothing was changed.', $expected, $field, $found );

        if ( 0 === $found ) {
            $message .= ' Matching is exact and case-sensitive on the raw stored markup; check whitespace, line breaks, entities and JSON escapes such as \u003c in block attributes.';
        } else {
            $contexts = array();
            foreach ( array_slice( $offsets, 0, 5 ) as $offset ) {
                $ctx        = gw_mcp_match_context( $haystack, $offset, strlen( $search ), 40 );
                $contexts[] = '@' . $offset . ': …' . $ctx['before'] . '[[' . gw_mcp_strcut( $search, 0, 120 ) . ']]' . $ctx['after'] . '…';
            }
            $message .= ' Matches: ' . implode( ' | ', $contexts ) . ( $found > 5 ? ' (+' . ( $found - 5 ) . ' more)' : '' );
        }

        return new WP_Error( 'match_count_mismatch', $message, array( 'found' => $found, 'expected' => $expected ) );
    }

    $previews = array();
    foreach ( array_slice( $offsets, 0, 10 ) as $offset ) {
        $ctx        = gw_mcp_match_context( $haystack, $offset, strlen( $search ) );
        $previews[] = array(
            'offset' => $offset,
            'before' => $ctx['before'] . $search . $ctx['after'],
            'after'  => $ctx['before'] . $replace . $ctx['after'],
        );
    }

    $new_value = str_replace( $search, $replace, $haystack );
    $result = array(
        'post_id'      => $post_id,
        'type'         => $post->post_type,
        'field'        => $field,
        'matches'      => $found,
        'dry_run'      => $dry_run,
        'saved'        => false,
        'previews'     => $previews,
        'size_before'  => strlen( $haystack ),
        'size_after'   => strlen( $new_value ),
        'modified_gmt' => $post->post_modified_gmt,
    );

    if ( $dry_run ) {
        $result['message'] = sprintf( 'Dry run: %d match(es) would be replaced. Nothing was saved.', $found );
        return $result;
    }

    $revision_before = gw_mcp_snapshot_revision( $post );

    $updated = wp_update_post( wp_slash( array( 'ID' => $post_id, $column => $new_value ) ), true );

    if ( is_wp_error( $updated ) ) {
        return $updated;
    }

    clean_post_cache( $post_id );
    $saved = get_post( $post_id );

    $revision_after = null;
    if ( post_type_supports( $post->post_type, 'revisions' ) ) {
        $latest = wp_get_post_revisions( $post_id, array( 'posts_per_page' => 1 ) );
        if ( $latest ) {
            $latest_id = (int) key( $latest );
            if ( $latest_id !== $revision_before ) {
                $revision_after = $latest_id;
            }
        }
    }

    $stored_ok = ( (string) $saved->$column === $new_value );

    $result['saved']                   = true;
    $result['stored_matches_expected'] = $stored_ok;
    $result['revision_before_id']      = $revision_before;
    $result['revision_after_id']       = $revision_after;
    $result['modified_gmt']            = $saved->post_modified_gmt;
    $result['message']                 = sprintf( '%d match(es) replaced in %s.', $found, $field );

    if ( ! post_type_supports( $post->post_type, 'revisions' ) ) {
        $result['message'] .= ' This post type has no revision support: the backup revision is not listed in the editor, restore it by ID with wp_restore_post_revision().';
    }
    if ( ! $stored_ok ) {
        $result['message'] .= ' Warning: WordPress altered the content while saving (e.g. HTML filtering for users without unfiltered_html). Check the result with gw/read-post-details.';
    }

    return $result;
}
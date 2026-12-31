<?php
/**
 * ReviewMedia class file.
 *
 * @package VuloCart
 */

namespace VuloCart\Catalog;

defined( 'ABSPATH' ) || exit;

/**
 * Photos and videos a shopper attaches to a review. They are uploaded with the review (`POST /reviews`, multipart),
 * stored as Media Library attachments owned by the reviewer, and their ids kept in the review's `media` column.
 * Deleting the review deletes them.
 *
 * @class       ReviewMedia class
 * @version     1.0.0
 * @author      VuloLabs
 */
class ReviewMedia {

    /**
     * Most files on one review.
     *
     * @var int
     */
    const MAX_FILES = 5;

    /**
     * Largest file, in bytes.
     *
     * @var int
     */
    const MAX_BYTES = 10 * MB_IN_BYTES;

    /**
     * The file types a review accepts, as `wp_handle_upload()` takes them.
     *
     * @var array<string, string>
     */
    const MIMES = array(
        'jpg|jpeg|jpe' => 'image/jpeg',
        'png'          => 'image/png',
        'gif'          => 'image/gif',
        'webp'         => 'image/webp',
        'mp4|m4v'      => 'video/mp4',
        'webm'         => 'video/webm',
        'mov|qt'       => 'video/quicktime',
    );

    /**
     * Stores uploaded files as attachments of the reviewer. All or nothing: when one is refused, those already stored
     * are deleted again.
     *
     * @param mixed $files   The request's `media` file field: one file, or PHP's `media[]` arrays.
     * @param int   $user_id The reviewer.
     * @return int[] Attachment ids.
     * @throws \InvalidArgumentException When there are too many files, or one is too big or of a type not accepted.
     */
    public static function upload( $files, int $user_id ): array {
        $files = self::normalize( $files );

        if ( ! $files ) {
            return array();
        }

        if ( count( $files ) > self::MAX_FILES ) {
            /* translators: %d: most files allowed. */
            throw new \InvalidArgumentException( sprintf( __( 'Add at most %d photos or videos.', 'vulocart' ), self::MAX_FILES ) ); // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- escaped where shown (RestAPI\Controllers\Reviews).
        }

        require_once ABSPATH . 'wp-admin/includes/file.php';
        require_once ABSPATH . 'wp-admin/includes/image.php';
        require_once ABSPATH . 'wp-admin/includes/media.php';

        $ids = array();

        try {
            foreach ( $files as $file ) {
                $ids[] = self::store( $file, $user_id );
            }
        } catch ( \InvalidArgumentException $exception ) {
            self::delete( $ids );
            throw $exception;
        }

        return $ids;
    }

    /**
     * The media of a review, for the storefront and the admin: `{ id, type, url, thumb }`, leaving out deleted files.
     *
     * @param Review $review The review.
     * @return array<int, array{id: int, type: string, url: string, thumb: string}>
     */
    public static function of_review( Review $review ): array {
        $media = array();

        foreach ( (array) $review->media as $id ) {
            $url = wp_get_attachment_url( (int) $id );

            if ( ! $url ) {
                continue;
            }

            $is_video = 0 === strpos( (string) get_post_mime_type( (int) $id ), 'video/' );
            $thumb    = $is_video ? '' : wp_get_attachment_image_url( (int) $id, 'medium' );

            $media[] = array(
                'id'    => (int) $id,
                'type'  => $is_video ? 'video' : 'image',
                'url'   => $url,
                'thumb' => $thumb ? $thumb : ( $is_video ? '' : $url ),
            );
        }

        return $media;
    }

    /**
     * Deletes attachments, files included.
     *
     * @param int[] $ids Attachment ids.
     * @return void
     */
    public static function delete( array $ids ): void {
        foreach ( $ids as $id ) {
            wp_delete_attachment( (int) $id, true );
        }
    }

    /**
     * Stores one uploaded file as an attachment.
     *
     * @param array<string, mixed> $file One entry of `$_FILES`.
     * @param int                  $user_id The reviewer.
     * @return int Attachment id.
     * @throws \InvalidArgumentException When it is refused.
     */
    private static function store( array $file, int $user_id ): int {
        $name = sanitize_file_name( (string) ( $file['name'] ?? '' ) );

        if ( ! empty( $file['error'] ) || (int) ( $file['size'] ?? 0 ) <= 0 ) {
            /* translators: %s: file name. */
            throw new \InvalidArgumentException( sprintf( __( '%s could not be uploaded.', 'vulocart' ), $name ) ); // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- escaped where shown (RestAPI\Controllers\Reviews).
        }

        if ( (int) $file['size'] > self::MAX_BYTES ) {
            /* translators: 1: file name, 2: largest size allowed, e.g. 10 MB. */
            throw new \InvalidArgumentException( sprintf( __( '%1$s is larger than %2$s.', 'vulocart' ), $name, size_format( self::MAX_BYTES ) ) ); // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- escaped where shown (RestAPI\Controllers\Reviews).
        }

        // Checks the file's real type against MIMES, not only its name.
        $uploaded = wp_handle_upload(
            $file,
            array(
                'test_form' => false,
                'mimes'     => self::MIMES,
            )
        );

        if ( isset( $uploaded['error'] ) ) {
            /* translators: %s: file name. */
            throw new \InvalidArgumentException( sprintf( __( '%s is not a photo or video we can accept.', 'vulocart' ), $name ) ); // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- escaped where shown (RestAPI\Controllers\Reviews).
        }

        $id = wp_insert_attachment(
            array(
                'post_mime_type' => $uploaded['type'],
                'post_title'     => sanitize_text_field( pathinfo( $name, PATHINFO_FILENAME ) ),
                'post_status'    => 'inherit',
                'post_author'    => $user_id,
            ),
            $uploaded['file'],
            0,
            true
        );

        if ( is_wp_error( $id ) ) {
            wp_delete_file( $uploaded['file'] );
            /* translators: %s: file name. */
            throw new \InvalidArgumentException( sprintf( __( '%s could not be uploaded.', 'vulocart' ), $name ) ); // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- escaped where shown (RestAPI\Controllers\Reviews).
        }

        update_post_meta( $id, '_vulocart_review_media', 1 );
        wp_update_attachment_metadata( $id, wp_generate_attachment_metadata( $id, $uploaded['file'] ) );

        return (int) $id;
    }

    /**
     * Turns the `media` file field into a list of single files.
     *
     * @param mixed $files One file, or PHP's `media[]` arrays (`name => [...]`, `tmp_name => [...]`...).
     * @return array<int, array<string, mixed>>
     */
    private static function normalize( $files ): array {
        if ( ! is_array( $files ) || ! isset( $files['name'] ) ) {
            return array();
        }

        if ( ! is_array( $files['name'] ) ) {
            return UPLOAD_ERR_NO_FILE === (int) ( $files['error'] ?? 0 ) ? array() : array( $files );
        }

        $list = array();

        foreach ( array_keys( $files['name'] ) as $index ) {
            if ( UPLOAD_ERR_NO_FILE === (int) ( $files['error'][ $index ] ?? 0 ) ) {
                continue;
            }

            $list[] = array(
                'name'     => $files['name'][ $index ],
                'type'     => $files['type'][ $index ] ?? '',
                'tmp_name' => $files['tmp_name'][ $index ] ?? '',
                'error'    => $files['error'][ $index ] ?? 0,
                'size'     => $files['size'][ $index ] ?? 0,
            );
        }

        return $list;
    }
}

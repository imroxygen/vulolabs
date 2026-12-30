<?php
/**
 * ReviewService class file.
 *
 * @package VuloCart
 */

namespace VuloCart\Catalog;

use VuloCart\EventDispatcher;
use VuloCart\Product\ProductService;

defined( 'ABSPATH' ) || exit;

/**
 * VuloCart ReviewService.
 *
 * Where Review business logic lives - backs
 * `classes/RestAPI/Controllers/Reviews.php`.
 *
 * @class       ReviewService class
 * @version     1.0.0
 * @author      VuloLabs
 */
class ReviewService {

    /**
     * The bound repository implementation.
     *
     * @var ReviewRepositoryInterface Resolved via ServiceContainer, not `new`d directly.
     */
    private $repository;

    /**
     * Used to check that a review's product_id references a real product.
     *
     * @var ProductService
     */
    private $product_service;

    /**
     * Broadcasts what happened after each mutation.
     *
     * @var EventDispatcher
     */
    private $events;

    /**
     * ReviewService constructor.
     *
     * @param ReviewRepositoryInterface $repository    Resolved via ServiceContainer, not `new`d directly.
     * @param ProductService           $product_service  Used to check that a review's product_id references a real product.
     * @param EventDispatcher           $events         Broadcasts what happened; never decides what should happen.
     */
    public function __construct( ReviewRepositoryInterface $repository, ProductService $product_service, EventDispatcher $events ) {
        $this->repository       = $repository;
        $this->product_service = $product_service;
        $this->events           = $events;
    }

    /**
     * Returns a page of reviews, optionally filtered.
     *
     * @param array{page?: int, per_page?: int, product_id?: int, status?: string} $args Pagination/filter args, already sanitized by the caller.
     * @return array{data: Review[], total: int}
     */
    public function list_reviews( $args = array() ) {
        return $this->repository->paginate( $args );
    }

    /**
     * Counts reviews in each ReviewStatus bucket.
     *
     * @return array<string, int>
     */
    public function count_reviews_by_status() {
        return $this->repository->count_by_status();
    }

    /**
     * Rating figures the storefront shows for one product (approved reviews only).
     *
     * @param int $product_id Product id.
     * @return array{average: float, count: int, counts: array<int, int>}
     */
    public function rating_summary( $product_id ): array {
        return $this->repository->rating_summary( (int) $product_id );
    }

    /**
     * Submits a new review - public, no account required (class docblock).
     * Always created as `ReviewStatus::PENDING` regardless of what the
     * caller sends, so a review only ever appears on the storefront after
     * an admin explicitly approves it (moderate_review()).
     *
     * @param array{product_id: int, customer_name?: string, customer_email?: string, rating: int, title?: string, content?: string, user_id?: int, media?: int[]} $data Already-sanitized input.
     * @return Review
     * @throws \InvalidArgumentException If $data['product_id'] doesn't reference a real product, or $data['rating'] isn't 1-5.
     */
    public function submit_review( array $data ): Review {
        if ( ! $this->product_service->get_product( $data['product_id'] ) ) {
            throw new \InvalidArgumentException( 'Unknown product.' );
        }

        $rating = (int) $data['rating'];

        if ( $rating < 1 || $rating > 5 ) {
            throw new \InvalidArgumentException( 'Rating must be between 1 and 5.' );
        }

        $review = new Review(
            null,
            $data['product_id'],
            isset( $data['customer_name'] ) ? $data['customer_name'] : null,
            isset( $data['customer_email'] ) ? $data['customer_email'] : null,
            $rating,
            isset( $data['title'] ) ? $data['title'] : null,
            isset( $data['content'] ) ? $data['content'] : null,
            ReviewStatus::PENDING,
            null,
            null,
            isset( $data['user_id'] ) ? (int) $data['user_id'] : null,
            isset( $data['media'] ) ? $data['media'] : array()
        );

        $review = $this->repository->insert( $review );

        $this->events->dispatch( 'review_submitted', array( 'review' => $review ) );

        return $review;
    }

    /**
     * Moderates a review (approve/reject) and broadcasts
     * `review_moderated`.
     *
     * @param int    $id     Review id.
     * @param string $status One of ReviewStatus's constants.
     * @return Review|null Null if no review with this id exists.
     * @throws \InvalidArgumentException If $status isn't a known ReviewStatus.
     */
    public function moderate_review( $id, string $status ) {
        if ( ! in_array( $status, ReviewStatus::all(), true ) ) {
            throw new \InvalidArgumentException( 'Unknown review status.' );
        }

        $review = $this->repository->find( $id );

        if ( ! $review ) {
            return null;
        }

        $review->status = $status;
        $review         = $this->repository->update( $review );

        $this->events->dispatch( 'review_moderated', array( 'review' => $review ) );

        return $review;
    }

    /**
     * Deletes a review.
     *
     * @param int $id Review id.
     * @return bool True if a review was found and deleted.
     */
    public function delete_review( $id ): bool {
        $review = $this->repository->find( (int) $id );

        if ( $review && $review->media ) {
            ReviewMedia::delete( $review->media );
        }

        return $this->repository->delete( $id );
    }
}

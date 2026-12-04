<?php

declare(strict_types=1);

namespace Shortlist\Repository;

use Shortlist\Vendor\StorefrontKit\Wishlist\WishlistRepository;

defined('ABSPATH') || exit;

/**
 * Custom-table storage for the storefront-kit {@see WishlistRepository}.
 *
 * Items are addressed by product id plus exactly one owner: a logged-in
 * `$userId` or a guest `$sessionId`. The table (`{$prefix}shortlist_items`) is
 * created by the {@see \Shortlist\Migrator}. Newest items are returned first.
 */
final class WishlistTableRepository implements WishlistRepository
{
    public function table(): string
    {
        global $wpdb;

        return $wpdb->prefix . 'shortlist_items';
    }

    public function add(int $productId, ?int $userId, ?string $sessionId): void
    {
        global $wpdb;

        if ($this->exists($productId, $userId, $sessionId)) {
            return;
        }

        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- Custom plugin table.
        $wpdb->insert(
            $this->table(),
            [
                'product_id' => $productId,
                'user_id'    => $userId,
                'session_id' => $sessionId,
                'created_at' => current_time('mysql', true),
            ],
            ['%d', '%d', '%s', '%s'],
        );
    }

    public function remove(int $productId, ?int $userId, ?string $sessionId): void
    {
        global $wpdb;

        if ($userId !== null) {
            // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- Custom plugin table.
            $wpdb->delete($this->table(), ['product_id' => $productId, 'user_id' => $userId], ['%d', '%d']);
        } elseif ($sessionId !== null) {
            // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- Custom plugin table, prepared below.
            $wpdb->query(
                $wpdb->prepare(
                    'DELETE FROM %i WHERE product_id = %d AND session_id = %s AND user_id IS NULL',
                    $this->table(),
                    $productId,
                    $sessionId,
                ),
            );
        }
    }

    public function exists(int $productId, ?int $userId, ?string $sessionId): bool
    {
        global $wpdb;

        if ($userId !== null) {
            // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- Custom plugin table, prepared below.
            return (int) $wpdb->get_var(
                $wpdb->prepare(
                    'SELECT COUNT(*) FROM %i WHERE product_id = %d AND user_id = %d',
                    $this->table(),
                    $productId,
                    $userId,
                ),
            ) > 0;
        }

        if ($sessionId !== null) {
            // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- Custom plugin table, prepared below.
            return (int) $wpdb->get_var(
                $wpdb->prepare(
                    'SELECT COUNT(*) FROM %i WHERE product_id = %d AND session_id = %s AND user_id IS NULL',
                    $this->table(),
                    $productId,
                    $sessionId,
                ),
            ) > 0;
        }

        return false;
    }

    /**
     * Count stored items for the owner, without hydrating a single product.
     *
     * Joined to the posts table so the number matches what
     * {@see findProductIds()} can actually render: a row whose product has
     * since been deleted is not counted, exactly as `wc_get_product()` would
     * drop it from the list.
     */
    public function countProductIds(?int $userId, ?string $sessionId): int
    {
        global $wpdb;

        if ($userId !== null) {
            // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- Custom plugin table, prepared below.
            return (int) $wpdb->get_var(
                $wpdb->prepare(
                    'SELECT COUNT(DISTINCT i.product_id) FROM %i AS i INNER JOIN %i AS p ON p.ID = i.product_id WHERE i.user_id = %d',
                    $this->table(),
                    $wpdb->posts,
                    $userId,
                ),
            );
        }

        if ($sessionId !== null) {
            // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- Custom plugin table, prepared below.
            return (int) $wpdb->get_var(
                $wpdb->prepare(
                    'SELECT COUNT(DISTINCT i.product_id) FROM %i AS i INNER JOIN %i AS p ON p.ID = i.product_id WHERE i.session_id = %s AND i.user_id IS NULL',
                    $this->table(),
                    $wpdb->posts,
                    $sessionId,
                ),
            );
        }

        return 0;
    }

    /**
     * @return list<int>
     */
    public function findProductIds(?int $userId, ?string $sessionId): array
    {
        global $wpdb;

        if ($userId !== null) {
            // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- Custom plugin table, prepared below.
            $ids = $wpdb->get_col(
                $wpdb->prepare(
                    'SELECT product_id FROM %i WHERE user_id = %d GROUP BY product_id ORDER BY MAX(created_at) DESC',
                    $this->table(),
                    $userId,
                ),
            );
        } elseif ($sessionId !== null) {
            // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- Custom plugin table, prepared below.
            $ids = $wpdb->get_col(
                $wpdb->prepare(
                    'SELECT product_id FROM %i WHERE session_id = %s AND user_id IS NULL GROUP BY product_id ORDER BY MAX(created_at) DESC',
                    $this->table(),
                    $sessionId,
                ),
            );
        } else {
            return [];
        }

        return array_values(array_map('intval', is_array($ids) ? $ids : []));
    }

    /**
     * Hand a guest's items to the account that just signed in.
     *
     * The session id is cleared on the way, so the cookie that stays in the
     * browser after logout no longer reaches the account's items; it used to,
     * and the next person at that browser saw the list and could remove from
     * it. A product the account had already saved is dropped from the guest
     * side first, so the merged list holds it once.
     */
    public function transferSessionToUser(string $sessionId, int $userId): void
    {
        global $wpdb;

        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- Custom plugin table, prepared below.
        $wpdb->query(
            $wpdb->prepare(
                'DELETE g FROM %i AS g INNER JOIN %i AS u ON u.product_id = g.product_id AND u.user_id = %d WHERE g.session_id = %s AND g.user_id IS NULL',
                $this->table(),
                $this->table(),
                $userId,
                $sessionId,
            ),
        );

        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- Custom plugin table, prepared below.
        $wpdb->query(
            $wpdb->prepare(
                'UPDATE %i SET user_id = %d, session_id = NULL WHERE session_id = %s AND user_id IS NULL',
                $this->table(),
                $userId,
                $sessionId,
            ),
        );
    }

    /**
     * Delete guest rows (session id, no user) created before the given GMT time.
     */
    public function pruneGuestsOlderThan(string $gmt): int
    {
        global $wpdb;

        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- Custom plugin table, prepared below.
        return (int) $wpdb->query(
            $wpdb->prepare(
                'DELETE FROM %i WHERE session_id IS NOT NULL AND user_id IS NULL AND created_at < %s',
                $this->table(),
                $gmt,
            ),
        );
    }

    /**
     * @return list<array{id: int, product_id: int, created_at: string}>
     */
    public function findItemsByUser(int $userId, int $limit = 100, int $offset = 0): array
    {
        global $wpdb;

        $limit  = max(1, $limit);
        $offset = max(0, $offset);

        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
        $rows = $wpdb->get_results(
            $wpdb->prepare(
                'SELECT id, product_id, created_at FROM %i WHERE user_id = %d ORDER BY id ASC LIMIT %d OFFSET %d',
                $this->table(),
                $userId,
                $limit,
                $offset,
            ),
            ARRAY_A,
        );

        if (! is_array($rows)) {
            return [];
        }

        return array_map(
            static fn (array $r): array => [
                'id'         => (int) $r['id'],
                'product_id' => (int) $r['product_id'],
                'created_at' => (string) ($r['created_at'] ?? ''),
            ],
            $rows,
        );
    }

    public function deleteByUser(int $userId): int
    {
        global $wpdb;

        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
        $deleted = $wpdb->query(
            $wpdb->prepare(
                'DELETE FROM %i WHERE user_id = %d',
                $this->table(),
                $userId,
            ),
        );

        return is_int($deleted) ? $deleted : 0;
    }
}

<?php

declare(strict_types=1);

namespace Shortlist\Service;

use Shortlist\Contract\HasHooks;
use Shortlist\Repository\WishlistTableRepository;
use WP_User;

defined('ABSPATH') || exit;

/**
 * Personal data exporter and eraser for Shortlist wishlist items.
 */
final class ShortlistPrivacyService implements HasHooks
{
    private const PAGE_SIZE = 100;

    public const PRUNE_HOOK = 'shortlist_prune_guests';

    public function __construct(
        private readonly WishlistTableRepository $repository,
    ) {
    }

    public function registerHooks(): void
    {
        add_filter('wp_privacy_personal_data_exporters', [$this, 'registerExporters']);
        add_filter('wp_privacy_personal_data_erasers', [$this, 'registerErasers']);
        add_action('admin_init', [$this, 'addPrivacyPolicyContent']);
        add_action(self::PRUNE_HOOK, [$this, 'pruneGuests']);
        add_action('init', [$this, 'schedulePrune']);
    }

    /**
     * Guest rows are keyed by the cookie only, which lives six months.
     */
    public function schedulePrune(): void
    {
        if (! wp_next_scheduled(self::PRUNE_HOOK)) {
            wp_schedule_event(time() + HOUR_IN_SECONDS, 'daily', self::PRUNE_HOOK);
        }
    }

    public function pruneGuests(): void
    {
        $this->repository->pruneGuestsOlderThan(gmdate('Y-m-d H:i:s', time() - MONTH_IN_SECONDS * 6));
    }

    /**
     * @param array<string, array<string, mixed>> $exporters
     * @return array<string, array<string, mixed>>
     */
    public function registerExporters(array $exporters): array
    {
        $exporters['shortlist-items'] = [
            'exporter_friendly_name' => __('Shortlist Wishlist Items', 'plogins-shortlist'),
            'callback'               => [$this, 'exportWishlist'],
        ];

        return $exporters;
    }

    /**
     * @param array<string, array<string, mixed>> $erasers
     * @return array<string, array<string, mixed>>
     */
    public function registerErasers(array $erasers): array
    {
        $erasers['shortlist-items'] = [
            'eraser_friendly_name' => __('Shortlist Wishlist Items', 'plogins-shortlist'),
            'callback'             => [$this, 'eraseWishlist'],
        ];

        return $erasers;
    }

    /**
     * @return array{data: list<array<string, mixed>>, done: bool}
     */
    public function exportWishlist(string $email, int $page = 1): array
    {
        $user = get_user_by('email', $email);
        if (! $user instanceof WP_User) {
            return ['data' => [], 'done' => true];
        }

        $page   = max(1, $page);
        $offset = ($page - 1) * self::PAGE_SIZE;

        $items = [];
        $rows  = $this->repository->findItemsByUser((int) $user->ID, self::PAGE_SIZE, $offset);

        foreach ($rows as $r) {
            $product     = function_exists('wc_get_product') ? wc_get_product($r['product_id']) : null;
            /* translators: %d: Product ID */
            $productName = $product ? $product->get_name() : sprintf(__('Product #%d', 'plogins-shortlist'), $r['product_id']);

            $items[] = [
                'group_id'    => 'shortlist-items',
                'group_label' => __('Shortlist Wishlist Items', 'plogins-shortlist'),
                'item_id'     => 'wishlist-item-' . $r['id'],
                'data'        => [
                    ['name' => __('Product ID', 'plogins-shortlist'), 'value' => (string) $r['product_id']],
                    ['name' => __('Product', 'plogins-shortlist'), 'value' => $productName],
                    ['name' => __('Added At', 'plogins-shortlist'), 'value' => $r['created_at']],
                ],
            ];
        }

        return [
            'data' => $items,
            'done' => count($rows) < self::PAGE_SIZE,
        ];
    }

    /**
     * @return array{items_removed: int, items_retained: int, messages: list<string>, done: bool}
     */
    public function eraseWishlist(string $email, int $page = 1): array
    {
        $user = get_user_by('email', $email);
        if (! $user instanceof WP_User) {
            return [
                'items_removed'  => 0,
                'items_retained' => 0,
                'messages'       => [],
                'done'           => true,
            ];
        }

        $removed = $this->repository->deleteByUser((int) $user->ID);

        return [
            'items_removed'  => $removed,
            'items_retained' => 0,
            'messages'       => [],
            'done'           => true,
        ];
    }

    /**
     * Adds a pointer to the plugin's privacy notice to the Privacy Policy guide.
     */
    public function addPrivacyPolicyContent(): void
    {
        if (! function_exists('wp_add_privacy_policy_content')) {
            return;
        }

        wp_add_privacy_policy_content(
            'Shortlist - Wishlist for WooCommerce',
            wp_kses_post(wpautop(sprintf(
                /* translators: %s: link to the privacy notice */
                __('What this plugin stores and sends is described at %s.', 'plogins-shortlist'),
                '<a href="https://plogins.com/plogins-shortlist/privacy/">plogins.com/plogins-shortlist/privacy/</a>',
            ))),
        );
    }
}

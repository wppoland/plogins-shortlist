<?php

/**
 * The daily prune deletes guest rows older than the six month cookie.
 *
 * Run: php tests/guest-prune-check.php
 *
 * @package Shortlist
 */

declare(strict_types=1);

namespace Shortlist\Contract {
    interface HasHooks { public function registerHooks(): void; }
}

namespace Shortlist\Repository {
    final class WishlistTableRepository
    {
        public string $cutoff = '';
        public function pruneGuestsOlderThan(string $gmt): int { $this->cutoff = $gmt; return 0; }
    }
}

namespace {
    use Shortlist\Repository\WishlistTableRepository;
    use Shortlist\Service\ShortlistPrivacyService;

    define('ABSPATH', '/');
    const MONTH_IN_SECONDS = 2592000;
    class WP_User {}

    require dirname(__DIR__) . '/src/Service/ShortlistPrivacyService.php';
    $repo = new WishlistTableRepository();
    (new ShortlistPrivacyService($repo))->pruneGuests();
    assert(str_starts_with($repo->cutoff, gmdate('Y-m-d', time() - 6 * MONTH_IN_SECONDS)));
    echo "PASS\n";
}

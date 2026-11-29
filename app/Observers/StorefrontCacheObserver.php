<?php

namespace App\Observers;

use App\Services\StorefrontBootstrapService;

/**
 * Clears the cached /bootstrap body whenever storefront content changes.
 */
class StorefrontCacheObserver
{
    public function saved(): void
    {
        $this->flush();
    }

    public function deleted(): void
    {
        $this->flush();
    }

    private function flush(): void
    {
        app(StorefrontBootstrapService::class)->flush();
    }
}

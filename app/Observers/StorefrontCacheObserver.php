<?php

namespace App\Observers;

use App\Support\CatalogCache;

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

    public function restored(): void
    {
        $this->flush();
    }

    public function forceDeleted(): void
    {
        $this->flush();
    }

    private function flush(): void
    {
        app(CatalogCache::class)->bump();
    }
}

<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\Pivot;

/**
 * The collection_product pivot as a model, so attach/detach/sync (used by
 * the admin product form) fire model events and invalidate the catalog cache.
 */
class CollectionProduct extends Pivot
{
    protected $table = 'collection_product';

    public $timestamps = false;
}

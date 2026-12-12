<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;

/**
 * A storefront content page (about, shipping, returns, privacy, terms). The
 * rows are fixed: each slug is a storefront route, so staff only edit them.
 */
#[Fillable(['title', 'content'])]
class Page extends Model {}

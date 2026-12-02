<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;

#[Fillable(['customer_id', 'code_hash', 'expires_at', 'attempts'])]
class EmailVerificationCode extends Model
{
    public const MAX_ATTEMPTS = 5;

    public const TTL_MINUTES = 15;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return ['expires_at' => 'datetime', 'attempts' => 'integer'];
    }
}

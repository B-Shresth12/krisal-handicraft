<?php

namespace App\Services;

use App\Mail\EmailVerificationCodeMail;
use App\Models\Customer;
use App\Models\EmailVerificationCode;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Validation\ValidationException;

/**
 * Six-digit email verification codes. Only an HMAC of the code is stored;
 * a code dies after 15 minutes or 5 wrong attempts.
 */
class EmailVerificationService
{
    public function send(Customer $customer): void
    {
        $code = str_pad((string) random_int(0, 999999), 6, '0', STR_PAD_LEFT);

        DB::transaction(function () use ($customer, $code): void {
            EmailVerificationCode::query()->where('customer_id', $customer->id)->delete();

            EmailVerificationCode::query()->create([
                'customer_id' => $customer->id,
                'code_hash' => $this->hash($code),
                'expires_at' => now()->addMinutes(EmailVerificationCode::TTL_MINUTES),
                'attempts' => 0,
            ]);
        });

        Mail::to($customer->email)->queue(new EmailVerificationCodeMail($code));
    }

    public function verify(Customer $customer, string $code): void
    {
        $valid = DB::transaction(function () use ($customer, $code): bool {
            $record = EmailVerificationCode::query()
                ->where('customer_id', $customer->id)
                ->lockForUpdate()
                ->latest('id')
                ->first();

            if ($record === null
                || $record->expires_at->isPast()
                || $record->attempts >= EmailVerificationCode::MAX_ATTEMPTS) {
                return false;
            }

            if (! hash_equals($record->code_hash, $this->hash($code))) {
                $record->increment('attempts');

                return false;
            }

            $record->delete();
            $customer->forceFill(['email_verified_at' => now()])->save();

            return true;
        });

        if (! $valid) {
            throw ValidationException::withMessages(['code' => 'The verification code is invalid or has expired.']);
        }
    }

    private function hash(string $code): string
    {
        return hash_hmac('sha256', $code, (string) config('app.key'));
    }
}

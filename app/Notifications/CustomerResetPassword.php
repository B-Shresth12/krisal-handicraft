<?php

namespace App\Notifications;

use Illuminate\Auth\Notifications\ResetPassword;

/**
 * Password reset for storefront customers: the link opens the React app,
 * not a Laravel route. Scoped to customers so staff resets are untouched.
 */
class CustomerResetPassword extends ResetPassword
{
    protected function resetUrl($notifiable): string
    {
        return config('shop.frontend_url').'/reset-password?'.http_build_query([
            'token' => $this->token,
            'email' => $notifiable->getEmailForPasswordReset(),
        ]);
    }
}

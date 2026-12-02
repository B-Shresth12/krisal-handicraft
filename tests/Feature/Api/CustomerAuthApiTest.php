<?php

namespace Tests\Feature\Api;

use App\Mail\EmailVerificationCodeMail;
use App\Models\Customer;
use App\Models\EmailVerificationCode;
use App\Notifications\CustomerResetPassword;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Password;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

class CustomerAuthApiTest extends TestCase
{
    use RefreshDatabase;

    private const CUSTOMER_KEYS = ['id', 'name', 'email', 'phone', 'country', 'emailVerified', 'createdAt'];

    protected function setUp(): void
    {
        parent::setUp();
        Mail::fake();
    }

    private function register(array $overrides = []): TestResponse
    {
        return $this->postJson('/api/v1/auth/register', array_merge([
            'name' => 'Bijay Shrestha',
            'email' => ' Bijay@Example.com ',
            'password' => 'secret123',
            'passwordConfirmation' => 'secret123',
        ], $overrides));
    }

    private function codeFor(Customer $customer): string
    {
        $sent = null;
        Mail::assertQueued(EmailVerificationCodeMail::class, function (EmailVerificationCodeMail $mail) use (&$sent): bool {
            $sent = $mail->code;

            return true;
        });

        return $sent;
    }

    private function bearer(string $token): array
    {
        return ['Authorization' => "Bearer {$token}"];
    }

    public function test_register_creates_an_unverified_account_with_a_token_and_sends_a_code(): void
    {
        $response = $this->register()->assertCreated();

        $response->assertExactJsonStructure(['customer' => self::CUSTOMER_KEYS, 'token', 'tokenType', 'expiresAt', 'emailVerificationRequired', 'source'])
            ->assertJsonPath('customer.email', 'bijay@example.com')
            ->assertJsonPath('customer.phone', '')
            ->assertJsonPath('customer.emailVerified', false)
            ->assertJsonPath('tokenType', 'Bearer')
            ->assertJsonPath('emailVerificationRequired', true);

        $this->assertIsString($response->json('customer.id'));
        $this->assertNotNull($response->json('expiresAt'));
        Mail::assertQueued(EmailVerificationCodeMail::class);
        $this->assertNotSame('secret123', Customer::query()->sole()->password);
        $this->assertSame(['customer'], Customer::query()->sole()->tokens()->sole()->abilities);
    }

    public function test_register_rejects_an_existing_account_and_weak_passwords(): void
    {
        Customer::factory()->registered()->create(['email' => 'bijay@example.com']);

        $this->register()->assertStatus(422)->assertJsonPath('errors.email.0', 'This email is already registered.');
        $this->register(['email' => 'new@example.com', 'password' => 'abcdefgh', 'passwordConfirmation' => 'abcdefgh'])
            ->assertStatus(422)->assertJsonStructure(['errors' => ['password']]);
        $this->register(['email' => 'new@example.com', 'passwordConfirmation' => 'different1'])
            ->assertStatus(422)->assertJsonStructure(['errors' => ['password']]);
    }

    public function test_register_claims_a_guest_checkout_row(): void
    {
        $guest = Customer::factory()->create(['email' => 'bijay@example.com', 'phone' => '9841000000']);

        $this->register(['country' => 'Nepal'])->assertCreated()
            ->assertJsonPath('customer.id', (string) $guest->id)
            ->assertJsonPath('customer.country', 'NP')
            ->assertJsonPath('customer.phone', '9841000000');

        $this->assertSame(1, Customer::query()->count());
        $this->assertFalse($guest->fresh()->isGuest());
        $this->assertNull($guest->fresh()->email_verified_at);
    }

    public function test_login_uses_one_generic_error_and_guest_rows_cannot_log_in(): void
    {
        Customer::factory()->registered()->create(['email' => 'bijay@example.com']);
        Customer::factory()->create(['email' => 'guest@example.com']);

        $this->postJson('/api/v1/auth/login', ['email' => 'BIJAY@example.com', 'password' => 'secret123'])
            ->assertOk()
            ->assertJsonPath('emailVerificationRequired', false)
            ->assertJsonStructure(['customer', 'token', 'tokenType', 'expiresAt', 'emailVerificationRequired', 'source']);

        $expected = [
            'message' => 'These credentials do not match our records.',
            'errors' => ['email' => ['These credentials do not match our records.']],
            'source' => 'LARAVEL_API',
        ];

        foreach ([['bijay@example.com', 'wrong-pass1'], ['nobody@example.com', 'secret123'], ['guest@example.com', 'secret123']] as [$email, $password]) {
            $this->postJson('/api/v1/auth/login', ['email' => $email, 'password' => $password])
                ->assertStatus(422)->assertExactJson($expected);
        }
    }

    public function test_login_is_throttled_per_email_and_ip(): void
    {
        for ($i = 0; $i < 5; $i++) {
            $this->postJson('/api/v1/auth/login', ['email' => 'a@example.com', 'password' => 'x'])->assertStatus(422);
        }

        $this->postJson('/api/v1/auth/login', ['email' => 'a@example.com', 'password' => 'x'])->assertStatus(429);
        $this->postJson('/api/v1/auth/login', ['email' => 'b@example.com', 'password' => 'x'])->assertStatus(422);
    }

    public function test_a_customer_token_cannot_open_the_admin_panel_and_protected_routes_need_a_token(): void
    {
        $token = $this->register()->json('token');

        $this->get('/admin', $this->bearer($token))->assertRedirect();
        $this->assertGuest('web');

        $this->getJson('/api/v1/me')->assertUnauthorized()->assertJsonPath('source', 'LARAVEL_API');
        $this->getJson('/api/v1/me', $this->bearer('1|not-a-token'))->assertUnauthorized();
    }

    public function test_logout_revokes_the_current_token(): void
    {
        $token = $this->register()->json('token');

        $this->postJson('/api/v1/auth/logout', [], $this->bearer($token))->assertOk()->assertJsonPath('message', 'Logged out.');
        $this->assertSame(0, Customer::query()->sole()->tokens()->count());
    }

    public function test_email_verification_code_success(): void
    {
        $token = $this->register()->json('token');
        $customer = Customer::query()->sole();
        $this->assertSame(64, strlen(EmailVerificationCode::query()->sole()->code_hash));

        $this->postJson('/api/v1/auth/email/verify', ['code' => $this->codeFor($customer)], $this->bearer($token))
            ->assertOk()
            ->assertExactJsonStructure(['customer' => self::CUSTOMER_KEYS, 'source'])
            ->assertJsonPath('customer.emailVerified', true);

        $this->assertSame(0, EmailVerificationCode::query()->count());
    }

    public function test_email_verification_code_expires_and_locks_after_five_attempts(): void
    {
        $token = $this->register()->json('token');
        $code = $this->codeFor(Customer::query()->sole());
        $wrong = $code === '000000' ? '111111' : '000000';

        for ($i = 0; $i < 5; $i++) {
            $this->postJson('/api/v1/auth/email/verify', ['code' => $wrong], $this->bearer($token))
                ->assertStatus(422)->assertJsonStructure(['errors' => ['code']]);
        }

        // Even the right code is refused once the attempts are used up.
        $this->postJson('/api/v1/auth/email/verify', ['code' => $code], $this->bearer($token))->assertStatus(422);

        Mail::fake();
        $this->postJson('/api/v1/auth/email/send-code', [], $this->bearer($token))->assertOk();
        $fresh = $this->codeFor(Customer::query()->sole());

        $this->travel(16)->minutes();
        $this->postJson('/api/v1/auth/email/verify', ['code' => $fresh], $this->bearer($token))->assertStatus(422);
        $this->assertNull(Customer::query()->sole()->email_verified_at);
    }

    public function test_forgot_password_never_reveals_whether_the_email_exists(): void
    {
        Notification::fake();
        $customer = Customer::factory()->registered()->create(['email' => 'bijay@example.com']);
        $body = ['message' => 'If that email exists, a reset link has been sent.', 'source' => 'LARAVEL_API'];

        $this->postJson('/api/v1/auth/forgot-password', ['email' => 'nobody@example.com'])->assertOk()->assertExactJson($body);
        $this->postJson('/api/v1/auth/forgot-password', ['email' => 'Bijay@example.com'])->assertOk()->assertExactJson($body);

        Notification::assertSentTo($customer, CustomerResetPassword::class, function (CustomerResetPassword $notification) use ($customer): bool {
            $url = $notification->toMail($customer)->actionUrl;

            return str_starts_with($url, 'http://localhost:5173/reset-password?token=') && str_contains($url, 'email=bijay%40example.com');
        });
    }

    public function test_reset_password_sets_the_password_and_revokes_tokens(): void
    {
        $customer = Customer::factory()->registered()->create(['email' => 'bijay@example.com']);
        $customer->createToken('storefront', ['customer']);
        $token = Password::broker('customers')->createToken($customer);

        $this->postJson('/api/v1/auth/reset-password', ['email' => 'bijay@example.com', 'token' => 'bogus', 'password' => 'newpass123', 'passwordConfirmation' => 'newpass123'])
            ->assertStatus(422)->assertJsonStructure(['errors' => ['token']]);

        $this->postJson('/api/v1/auth/reset-password', ['email' => 'bijay@example.com', 'token' => $token, 'password' => 'newpass123', 'passwordConfirmation' => 'newpass123'])
            ->assertOk()->assertJsonPath('message', 'Password has been reset.');

        $this->assertSame(0, $customer->tokens()->count());
        $this->postJson('/api/v1/auth/login', ['email' => 'bijay@example.com', 'password' => 'newpass123'])->assertOk();
    }

    public function test_me_update_and_password_change_revokes_other_tokens(): void
    {
        $customer = Customer::factory()->registered()->create(['email' => 'bijay@example.com', 'phone' => null, 'country' => null]);
        $other = $customer->createToken('storefront', ['customer'])->plainTextToken;
        $current = $customer->createToken('storefront', ['customer'])->plainTextToken;

        $this->getJson('/api/v1/me', $this->bearer($current))->assertOk()
            ->assertExactJsonStructure(['customer' => self::CUSTOMER_KEYS, 'source'])
            ->assertJsonPath('customer.country', '');

        $this->patchJson('/api/v1/me', ['name' => 'Bijay S', 'phone' => '9841000000', 'country' => 'Nepal', 'email' => 'x@y.com'], $this->bearer($current))
            ->assertOk()
            ->assertJsonPath('customer.name', 'Bijay S')
            ->assertJsonPath('customer.country', 'NP')
            ->assertJsonPath('customer.email', 'bijay@example.com');

        $this->putJson('/api/v1/me/password', ['currentPassword' => 'wrong', 'password' => 'newpass123', 'passwordConfirmation' => 'newpass123'], $this->bearer($current))
            ->assertStatus(422)->assertJsonStructure(['errors' => ['currentPassword']]);

        $this->putJson('/api/v1/me/password', ['currentPassword' => 'secret123', 'password' => 'newpass123', 'passwordConfirmation' => 'newpass123'], $this->bearer($current))
            ->assertOk()->assertJsonPath('message', 'Password updated.');

        $this->assertSame(1, $customer->tokens()->count());
        $this->app['auth']->forgetGuards();
        $this->getJson('/api/v1/me', $this->bearer($other))->assertUnauthorized();
        $this->app['auth']->forgetGuards();
        $this->getJson('/api/v1/me', $this->bearer($current))->assertOk();
    }
}

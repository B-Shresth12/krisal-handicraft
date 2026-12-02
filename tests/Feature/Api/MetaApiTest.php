<?php

namespace Tests\Feature\Api;

use App\Enums\SubscriberStatus;
use App\Models\NewsletterSubscriber;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class MetaApiTest extends TestCase
{
    use RefreshDatabase;

    public function test_health_reports_ok_without_internals(): void
    {
        $response = $this->getJson('/api/v1/health')->assertOk();

        $response->assertExactJsonStructure(['status', 'time', 'source'])->assertJsonPath('status', 'ok');
    }

    public function test_currency_matches_the_bootstrap_logic(): void
    {
        $this->getJson('/api/v1/currency')->assertOk()->assertExactJson([
            'base' => 'USD', 'usdToNprRate' => 135, 'detectedCountry' => null, 'suggested' => 'USD', 'source' => 'LARAVEL_API',
        ]);

        $this->getJson('/api/v1/currency', ['CF-IPCountry' => 'np'])->assertOk()
            ->assertJsonPath('detectedCountry', 'NP')
            ->assertJsonPath('suggested', 'NPR');
    }

    public function test_unsubscribe_needs_the_hmac_token_and_always_answers_the_same(): void
    {
        $subscriber = NewsletterSubscriber::factory()->create(['email' => 'a@b.com', 'status' => SubscriberStatus::Subscribed]);
        $body = ['unsubscribed' => true, 'message' => 'You have been unsubscribed from Krisal Handicraft updates.', 'source' => 'LARAVEL_API'];

        $this->postJson('/api/v1/newsletter/unsubscribe', ['email' => 'a@b.com', 'token' => 'wrong'])->assertOk()->assertExactJson($body);
        $this->assertSame(SubscriberStatus::Subscribed, $subscriber->fresh()->status);

        $this->postJson('/api/v1/newsletter/unsubscribe', ['email' => 'nobody@b.com', 'token' => NewsletterSubscriber::unsubscribeToken('nobody@b.com')])
            ->assertOk()->assertExactJson($body);

        $this->postJson('/api/v1/newsletter/unsubscribe', ['email' => 'A@B.com', 'token' => NewsletterSubscriber::unsubscribeToken('a@b.com')])
            ->assertOk()->assertExactJson($body);
        $this->assertSame(SubscriberStatus::Unsubscribed, $subscriber->fresh()->status);
        $this->assertNotNull($subscriber->fresh()->unsubscribed_at);

        $this->postJson('/api/v1/newsletter/unsubscribe', [])->assertStatus(422);
    }
}

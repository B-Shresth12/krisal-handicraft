<?php

namespace Tests\Feature\Api;

use App\Enums\SubscriberSource;
use App\Enums\SubscriberStatus;
use App\Models\NewsletterSubscriber;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class NewsletterApiTest extends TestCase
{
    use RefreshDatabase;

    public function test_a_new_subscriber_is_created_with_201(): void
    {
        $response = $this->postJson('/api/v1/newsletter/subscribe', [
            'email' => '  A@B.com ',
            'source' => 'footer',
        ]);

        $response->assertCreated()->assertExactJson([
            'subscribed' => true,
            'message' => 'Thank you for subscribing to Krisal Handicraft updates.',
            'source' => 'LARAVEL_API',
        ]);

        $this->assertDatabaseHas('newsletter_subscribers', [
            'email' => 'a@b.com',
            'status' => SubscriberStatus::Subscribed->value,
            'source' => SubscriberSource::Footer->value,
        ]);
    }

    public function test_source_defaults_to_home(): void
    {
        $this->postJson('/api/v1/newsletter/subscribe', ['email' => 'a@b.com'])->assertCreated();

        $this->assertDatabaseHas('newsletter_subscribers', [
            'email' => 'a@b.com',
            'source' => SubscriberSource::Home->value,
        ]);
    }

    public function test_subscribing_twice_is_idempotent(): void
    {
        $this->postJson('/api/v1/newsletter/subscribe', ['email' => 'a@b.com'])->assertCreated();

        $response = $this->postJson('/api/v1/newsletter/subscribe', ['email' => 'A@B.COM']);

        $response->assertOk();
        $this->assertSame(1, NewsletterSubscriber::query()->count());
    }

    public function test_a_previously_unsubscribed_address_is_resubscribed(): void
    {
        NewsletterSubscriber::factory()->unsubscribed()->create(['email' => 'a@b.com']);

        $this->postJson('/api/v1/newsletter/subscribe', ['email' => 'a@b.com'])->assertOk();

        $subscriber = NewsletterSubscriber::query()->firstOrFail();

        $this->assertSame(SubscriberStatus::Subscribed, $subscriber->status);
        $this->assertNull($subscriber->unsubscribed_at);
        $this->assertNotNull($subscriber->subscribed_at);
    }

    public function test_an_invalid_email_returns_the_validation_contract(): void
    {
        $response = $this->postJson('/api/v1/newsletter/subscribe', ['email' => 'nope']);

        $response->assertStatus(422)
            ->assertJsonPath('source', 'LARAVEL_API')
            ->assertJsonStructure(['message', 'errors' => ['email'], 'source']);
    }

    public function test_the_newsletter_limiter_returns_a_json_429(): void
    {
        for ($i = 0; $i < 5; $i++) {
            $this->postJson('/api/v1/newsletter/subscribe', ['email' => "user{$i}@example.com"])->assertCreated();
        }

        $this->postJson('/api/v1/newsletter/subscribe', ['email' => 'user5@example.com'])
            ->assertStatus(429)
            ->assertJsonPath('source', 'LARAVEL_API');
    }
}

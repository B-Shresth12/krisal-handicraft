<?php

namespace App\Http\Controllers\Api;

use App\Enums\SubscriberSource;
use App\Enums\SubscriberStatus;
use App\Http\Controllers\Controller;
use App\Http\Requests\Api\SubscribeRequest;
use App\Models\NewsletterSubscriber;
use App\Support\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class NewsletterController extends Controller
{
    public function store(SubscribeRequest $request): JsonResponse
    {
        $data = $request->validated();
        $source = SubscriberSource::from($data['source'] ?? SubscriberSource::Home->value);

        $subscriber = NewsletterSubscriber::query()
            ->where('email', $data['email'])
            ->first();

        $created = $subscriber === null;
        $subscriber ??= new NewsletterSubscriber;

        $subscriber->email = $data['email'];
        $subscriber->status = SubscriberStatus::Subscribed;
        $subscriber->source = $source;
        $subscriber->subscribed_at ??= now();
        $subscriber->unsubscribed_at = null;
        $subscriber->save();

        return ApiResponse::make([
            'subscribed' => true,
            'message' => 'Thank you for subscribing to Krisal Handicraft updates.',
        ], $created ? 201 : 200);
    }

    /**
     * Always 200 with the same body, so the endpoint reveals nothing about
     * which addresses are subscribed or whether the token was right.
     */
    public function destroy(Request $request): JsonResponse
    {
        $data = $request->validate([
            'email' => ['required', 'string', 'email', 'max:190'],
            'token' => ['required', 'string', 'max:128'],
        ]);

        if (hash_equals(NewsletterSubscriber::unsubscribeToken($data['email']), $data['token'])) {
            NewsletterSubscriber::query()
                ->where('email', mb_strtolower(trim($data['email'])))
                ->update(['status' => SubscriberStatus::Unsubscribed->value, 'unsubscribed_at' => now()]);
        }

        return ApiResponse::make([
            'unsubscribed' => true,
            'message' => 'You have been unsubscribed from Krisal Handicraft updates.',
        ]);
    }
}

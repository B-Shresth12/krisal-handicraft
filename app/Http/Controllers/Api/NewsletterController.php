<?php

namespace App\Http\Controllers\Api;

use App\Enums\SubscriberSource;
use App\Enums\SubscriberStatus;
use App\Http\Controllers\Controller;
use App\Http\Requests\Api\SubscribeRequest;
use App\Models\NewsletterSubscriber;
use App\Support\ApiResponse;
use Illuminate\Http\JsonResponse;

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
}

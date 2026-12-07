<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\Api\ContactRequest;
use App\Models\ContactMessage;
use App\Support\ApiResponse;
use Illuminate\Http\JsonResponse;

class ContactController extends Controller
{
    public function store(ContactRequest $request): JsonResponse
    {
        ContactMessage::query()->create([...$request->validated(), 'ip_address' => $request->ip()]);

        return ApiResponse::make([
            'sent' => true,
            'message' => 'Thank you for reaching out. We will reply by email soon.',
        ], 201);
    }
}

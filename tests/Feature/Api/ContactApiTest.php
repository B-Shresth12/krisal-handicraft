<?php

namespace Tests\Feature\Api;

use App\Filament\Resources\ContactMessages\Pages\ListContactMessages;
use App\Models\ContactMessage;
use App\Models\User;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

class ContactApiTest extends TestCase
{
    use RefreshDatabase;

    public function test_a_contact_message_is_stored_and_listed_in_admin(): void
    {
        $this->postJson('/api/v1/contact', ['name' => ' Asha ', 'email' => 'asha@example.com', 'message' => 'Do you ship singing bowls to Canada?'])
            ->assertCreated()
            ->assertJsonPath('sent', true)
            ->assertJsonPath('source', 'LARAVEL_API');

        $message = ContactMessage::query()->sole();
        $this->assertSame('Asha', $message->name);
        $this->assertNull($message->read_at);

        Filament::setCurrentPanel(Filament::getPanel('admin'));
        $this->actingAs(User::factory()->create(['is_active' => true]));

        Livewire::test(ListContactMessages::class)
            ->loadTable()
            ->assertCanSeeTableRecords([$message])
            ->callTableAction('markRead', $message);

        $this->assertNotNull($message->fresh()->read_at);
    }

    public function test_contact_input_is_validated_and_throttled(): void
    {
        $this->postJson('/api/v1/contact', ['name' => 'A', 'email' => 'nope', 'message' => 'short', 'extra' => 'x'])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['name', 'email', 'message']);

        $this->postJson('/api/v1/contact', ['name' => 'Asha', 'email' => 'asha@example.com', 'message' => str_repeat('a', 5001)])
            ->assertJsonValidationErrors(['message']);

        $valid = ['name' => 'Asha', 'email' => 'asha@example.com', 'message' => 'Hello there, a question.'];

        // Two failed attempts above already count towards the 3/min limit.
        $this->postJson('/api/v1/contact', $valid)->assertCreated();
        $this->postJson('/api/v1/contact', $valid)->assertStatus(429);
        $this->assertSame(1, ContactMessage::query()->count());
    }
}

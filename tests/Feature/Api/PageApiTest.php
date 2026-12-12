<?php

namespace Tests\Feature\Api;

use App\Filament\Resources\Pages\Pages\EditPage;
use App\Filament\Resources\Pages\Pages\ListPages;
use App\Models\Page;
use App\Models\User;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;
use Tests\TestCase;

class PageApiTest extends TestCase
{
    use RefreshDatabase;

    public function test_the_migration_creates_every_storefront_page(): void
    {
        foreach (['about', 'shipping', 'returns', 'privacy', 'terms'] as $slug) {
            $this->getJson("/api/v1/pages/{$slug}")->assertOk()->assertJsonPath('page.slug', $slug);
        }

        $this->getJson('/api/v1/pages/terms')->assertExactJson([
            'page' => ['slug' => 'terms', 'title' => 'Terms & Conditions', 'content' => ''],
            'source' => 'LARAVEL_API',
        ]);
    }

    public function test_an_admin_edit_shows_up_in_the_api(): void
    {
        $this->getJson('/api/v1/pages/privacy')->assertJsonPath('page.content', '');

        Filament::setCurrentPanel(Filament::getPanel('admin'));
        $this->actingAs(User::factory()->create(['is_active' => true]));
        $page = Page::query()->where('slug', 'privacy')->sole();

        Livewire::test(ListPages::class)->loadTable()->assertCanSeeTableRecords([$page]);

        Livewire::test(EditPage::class, ['record' => $page->getKey()])
            ->fillForm(['title' => 'Privacy', 'content' => '<h2>Data</h2><p>We <strong>never</strong> sell it.</p>'])
            ->call('save')
            ->assertHasNoFormErrors();

        $response = $this->getJson('/api/v1/pages/privacy')->assertJsonPath('page.title', 'Privacy');
        $this->assertStringContainsString('<h2', $response->json('page.content'));
        $this->assertStringContainsString('<strong>never</strong>', $response->json('page.content'));
    }

    public function test_content_is_sanitized_and_uploaded_images_get_absolute_urls(): void
    {
        Storage::fake('public');
        Storage::disk('public')->put('pages/bowl.jpg', 'x');

        Page::query()->where('slug', 'terms')->sole()->update([
            'content' => '<p>Hi<script>alert(1)</script> <a href="javascript:alert(1)">x</a></p><img data-id="pages/bowl.jpg" src="stale" onerror="alert(1)">',
        ]);

        $content = $this->getJson('/api/v1/pages/terms')->assertOk()->json('page.content');

        $this->assertStringNotContainsString('<script', $content);
        $this->assertStringNotContainsString('javascript:', $content);
        $this->assertStringNotContainsString('onerror', $content);
        $this->assertStringContainsString(Storage::disk('public')->url('pages/bowl.jpg'), $content);
    }

    public function test_unknown_page_returns_the_contract_404_body(): void
    {
        $this->getJson('/api/v1/pages/nope')->assertNotFound()->assertExactJson([
            'page' => null,
            'message' => 'Page not found.',
            'source' => 'LARAVEL_API',
        ]);
    }
}

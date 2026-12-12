<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('pages', function (Blueprint $table) {
            $table->id();
            $table->string('slug')->unique();
            $table->string('title');
            $table->longText('content')->nullable();
            $table->timestamps();
        });

        // The rows are created here, not in a seeder, because production only runs migrations.
        // Slugs match the storefront routes; the texts carry over what those pages showed before.
        $pages = [
            'about' => ['About Us', $this->aboutContent()],
            'shipping' => ['Delivery Policy', '<p>Delivery is free on every order. Every piece is wrapped in multi-layer protective cushioning before it leaves our Kathmandu workshop.</p><h2>Tracking your order</h2><p>Use the Track Your Order page with the reference from your order confirmation and the email you ordered with.</p>'],
            'returns' => ['Exchange Policy', null],
            'privacy' => ['Privacy Policy', null],
            'terms' => ['Terms & Conditions', null],
        ];

        foreach ($pages as $slug => [$title, $content]) {
            DB::table('pages')->insert([
                'slug' => $slug,
                'title' => $title,
                'content' => $content,
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('pages');
    }

    private function aboutContent(): ?string
    {
        $story = json_decode((string) DB::table('store_settings')->value('about_story_paragraphs'), true) ?: [];
        $html = implode('', array_map(fn (string $paragraph): string => '<p>'.e($paragraph).'</p>', $story));

        $team = DB::table('team_members')->where('is_active', true)->orderBy('sort_order')->orderBy('id')->get();

        if ($team->isNotEmpty()) {
            $html .= '<h2>Our artisans</h2>'.$team
                ->map(fn (object $member): string => '<p><strong>'.e($member->name).'</strong>, '.e($member->role).'. '.e($member->bio).'</p>')
                ->implode('');
        }

        return $html ?: null;
    }
};

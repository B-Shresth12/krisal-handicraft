<?php

use App\Support\CatalogCache;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('store_settings', function (Blueprint $table) {
            $table->json('phone_numbers')->nullable()->after('support_email');
        });

        // The published pages came from a text template; only pages that still hold its placeholders change.
        $brand = e(DB::table('store_settings')->value('brand_name') ?: 'Krisal Handicraft');

        foreach (DB::table('pages')->whereNotNull('content')->get() as $page) {
            $content = $page->content;

            if ($page->slug === 'about' && str_contains($content, 'Your Company Name')) {
                // The whole About text was generic, so it goes back to the store's own story (content.json).
                $content = '<p>Welcome to Krisal Handicraft from Kathmandu, Nepal.</p>'
                    .'<p>We offer handmade singing bowls, gongs, bells, and tingshas, created by skilled local artisans using traditional methods. Each piece is unique and carefully selected for its sound quality and positive energy.</p>'
                    .'<p>Our products are perfect for meditation, sound healing, relaxation, and creating a peaceful space at home.</p>'
                    .'<p>We work closely with artisans to support their craft and make sure you receive authentic, high-quality spiritual tools.</p>';
            }

            // The storefront shows the contact details from Store settings below each policy.
            $content = preg_replace('~<li>(?:(?!</li>).)*\[Your [^\]]+\](?:(?!</li>).)*</li>~s', '', $content);
            $content = preg_replace('~<ul>\s*</ul>~', '', $content);
            $content = str_replace('Your Company Name', $brand, $content);

            if ($content !== $page->content) {
                DB::table('pages')->where('id', $page->id)->update(['content' => $content, 'updated_at' => now()]);
            }
        }

        app(CatalogCache::class)->bump();
    }

    /** The page texts are not restored: they were placeholders. */
    public function down(): void
    {
        Schema::table('store_settings', function (Blueprint $table) {
            $table->dropColumn('phone_numbers');
        });
    }
};

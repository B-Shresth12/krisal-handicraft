<?php

namespace Tests\Unit;

use App\Filament\Resources\NewsletterSubscribers\Pages\ListNewsletterSubscribers;
use PHPUnit\Framework\TestCase;

class NewsletterCsvSafeTest extends TestCase
{
    public function test_values_that_spreadsheets_would_run_as_formulas_are_neutralised(): void
    {
        foreach (['=HYPERLINK("x")', '+1', '-2+3', '@SUM(A1)', "\tcmd", "\rcmd"] as $value) {
            $this->assertSame("'".$value, ListNewsletterSubscribers::csvSafe($value), $value);
        }
    }

    public function test_ordinary_values_are_left_alone(): void
    {
        $this->assertSame('asha@example.test', ListNewsletterSubscribers::csvSafe('asha@example.test'));
        $this->assertSame('Ram Shrestha', ListNewsletterSubscribers::csvSafe('Ram Shrestha'));
        $this->assertNull(ListNewsletterSubscribers::csvSafe(null));
    }
}

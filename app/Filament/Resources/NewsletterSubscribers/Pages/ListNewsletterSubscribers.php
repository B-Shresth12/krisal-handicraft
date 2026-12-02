<?php

namespace App\Filament\Resources\NewsletterSubscribers\Pages;

use App\Filament\Resources\NewsletterSubscribers\NewsletterSubscriberResource;
use App\Models\NewsletterSubscriber;
use Filament\Actions\Action;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ListRecords;
use Filament\Support\Icons\Heroicon;

class ListNewsletterSubscribers extends ListRecords
{
    protected static string $resource = NewsletterSubscriberResource::class;

    protected function getHeaderActions(): array
    {
        return [
            Action::make('export')
                ->label('Export CSV')
                ->icon(Heroicon::OutlinedArrowDownTray)
                ->color('gray')
                ->action(fn () => response()->streamDownload(function (): void {
                    $handle = fopen('php://output', 'w');

                    fputcsv($handle, [
                        'Email',
                        'Name',
                        'Status',
                        'Source',
                        'Subscribed at',
                        'Unsubscribed at',
                    ]);

                    NewsletterSubscriber::query()
                        ->orderBy('email')
                        ->cursor()
                        ->each(function (NewsletterSubscriber $subscriber) use ($handle): void {
                            fputcsv($handle, [
                                self::csvSafe($subscriber->email),
                                self::csvSafe($subscriber->name),
                                $subscriber->status->value,
                                $subscriber->source?->value,
                                $subscriber->subscribed_at?->toDateTimeString(),
                                $subscriber->unsubscribed_at?->toDateTimeString(),
                            ]);
                        });

                    fclose($handle);
                }, 'newsletter-subscribers-'.now()->format('Y-m-d').'.csv')),
            CreateAction::make(),
        ];
    }

    /**
     * Email and name come from the public signup form: stop spreadsheet apps
     * from running them as formulas (CSV injection).
     */
    public static function csvSafe(?string $value): ?string
    {
        return $value !== null && preg_match('/^[=+\-@\t\r]/', $value) === 1 ? "'".$value : $value;
    }
}

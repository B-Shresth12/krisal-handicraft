<?php

namespace App\Filament\Resources\Orders\Pages;

use App\Enums\OrderStatus;
use App\Enums\PaymentStatus;
use App\Filament\Resources\Orders\OrderResource;
use App\Models\Order;
use App\Models\Payment;
use App\Services\StockService;
use Filament\Actions\Action;
use Filament\Forms\Components\Select;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\ViewRecord;
use Filament\Support\Icons\Heroicon;
use Illuminate\Support\Facades\DB;

class ViewOrder extends ViewRecord
{
    protected static string $resource = OrderResource::class;

    public function mount(int|string $record): void
    {
        parent::mount($record);

        $this->record->loadMissing(['customer', 'items', 'payments']);
    }

    protected function getHeaderActions(): array
    {
        return [
            Action::make('changeStatus')
                ->label('Change status')
                ->icon(Heroicon::OutlinedArrowPath)
                ->visible(fn (Order $record): bool => ! $record->status->isFinal())
                ->schema([
                    Select::make('status')
                        ->label('New status')
                        ->options(fn (Order $record): array => collect($record->status->allowedTransitions())
                            ->mapWithKeys(fn (OrderStatus $status): array => [$status->value => $status->label()])
                            ->all())
                        ->default(fn (Order $record): ?string => $record->status->allowedTransitions()[0]->value ?? null)
                        ->required(),
                ])
                ->action(function (Order $record, array $data): void {
                    $target = OrderStatus::from($data['status']);

                    if (! $record->status->canTransitionTo($target)) {
                        Notification::make()
                            ->danger()
                            ->title('That status change is not allowed')
                            ->send();

                        return;
                    }

                    $record->update(['status' => $target]);
                    $this->record->refresh();

                    Notification::make()
                        ->success()
                        ->title('Order status updated to '.$target->label())
                        ->send();
                }),
            Action::make('markPaid')
                ->label('Mark payment paid')
                ->icon(Heroicon::OutlinedBanknotes)
                ->color('success')
                ->visible(fn (Order $record): bool => $record->payment_status !== PaymentStatus::Paid)
                ->requiresConfirmation()
                ->action(function (Order $record): void {
                    DB::transaction(function () use ($record): void {
                        $payment = $record->payments()->latest('id')->first();

                        if ($payment !== null) {
                            $payment->update([
                                'status' => PaymentStatus::Paid,
                                'paid_at' => now(),
                            ]);
                        } else {
                            Payment::create([
                                'order_id' => $record->id,
                                'provider' => $record->payment_provider,
                                'status' => PaymentStatus::Paid,
                                'amount_usd' => $record->total_usd,
                                'amount_npr' => $record->total_npr,
                                'paid_at' => now(),
                            ]);
                        }

                        $record->update(['payment_status' => PaymentStatus::Paid]);
                    });

                    $this->record->refresh();

                    Notification::make()
                        ->success()
                        ->title('Order marked as paid')
                        ->send();
                }),
            Action::make('cancelRestock')
                ->label('Cancel & restock')
                ->icon(Heroicon::OutlinedArrowUturnLeft)
                ->color('danger')
                ->visible(fn (Order $record): bool => $record->status->canTransitionTo(OrderStatus::Cancelled))
                ->requiresConfirmation()
                ->modalHeading('Cancel this order and restore stock?')
                ->modalDescription('Every item on the order will be returned to stock exactly once. This cannot be undone.')
                ->action(function (Order $record): void {
                    $cancelled = DB::transaction(function () use ($record): bool {
                        /** @var Order $locked */
                        $locked = Order::query()
                            ->whereKey($record->getKey())
                            ->lockForUpdate()
                            ->firstOrFail();

                        if (! $locked->status->canTransitionTo(OrderStatus::Cancelled)) {
                            return false;
                        }

                        $locked->loadMissing('items');

                        $stock = app(StockService::class);

                        foreach ($locked->items as $item) {
                            if ($item->product_id === null) {
                                continue;
                            }

                            $product = $item->product()->first();

                            if ($product === null) {
                                continue;
                            }

                            $stock->increment($product, (int) $item->quantity, $locked);
                        }

                        $locked->update(['status' => OrderStatus::Cancelled]);

                        return true;
                    });

                    if (! $cancelled) {
                        Notification::make()
                            ->danger()
                            ->title('This order can no longer be cancelled')
                            ->send();

                        return;
                    }

                    $this->record->refresh();

                    Notification::make()
                        ->success()
                        ->title('Order cancelled and stock restored')
                        ->send();
                }),
        ];
    }
}

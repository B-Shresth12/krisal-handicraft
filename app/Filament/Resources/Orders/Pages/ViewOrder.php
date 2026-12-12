<?php

namespace App\Filament\Resources\Orders\Pages;

use App\Enums\OrderStatus;
use App\Enums\PaymentStatus;
use App\Enums\StockMovementReason;
use App\Exceptions\InsufficientStockException;
use App\Filament\Resources\Orders\OrderResource;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\Payment;
use App\Models\Product;
use App\Models\StockMovement;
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
                ->schema([
                    Select::make('status')
                        ->label('New status')
                        ->options(OrderStatus::class)
                        ->default(fn (Order $record): OrderStatus => $record->status)
                        ->helperText('Cancelling returns the items to stock. Reopening a cancelled order takes them out again.')
                        ->required(),
                ])
                ->action(function (Order $record, array $data): void {
                    $status = $data['status'];
                    $this->changeStatus($record, $status instanceof OrderStatus ? $status : OrderStatus::from($status));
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
                ->visible(fn (Order $record): bool => $record->status !== OrderStatus::Cancelled)
                ->requiresConfirmation()
                ->modalHeading('Cancel this order and restore stock?')
                ->modalDescription('Every item on the order will be returned to stock.')
                ->action(fn (Order $record) => $this->changeStatus($record, OrderStatus::Cancelled)),
        ];
    }

    /**
     * Staff may set any status. Stock follows: cancelling returns the items,
     * and reopening a cancelled order takes them out again.
     */
    private function changeStatus(Order $record, OrderStatus $target): void
    {
        try {
            DB::transaction(function () use ($record, $target): void {
                $order = Order::query()->whereKey($record->getKey())->lockForUpdate()->firstOrFail();

                if ($order->status === $target) {
                    return;
                }

                if ($target === OrderStatus::Cancelled) {
                    $this->moveStock($order, 1, StockMovementReason::OrderCancelled);
                } elseif ($order->status === OrderStatus::Cancelled && $this->wasRestocked($order)) {
                    $this->moveStock($order, -1, StockMovementReason::OrderPlaced);
                }

                $order->update(['status' => $target]);
            });
        } catch (InsufficientStockException $exception) {
            Notification::make()
                ->danger()
                ->title('The order cannot be reopened')
                ->body($exception->getMessage())
                ->send();

            return;
        }

        $this->record->refresh();

        Notification::make()
            ->success()
            ->title('Order status updated to '.$target->label())
            ->send();
    }

    /** Orders cancelled from the old status dropdown never gave their items back. */
    private function wasRestocked(Order $order): bool
    {
        return StockMovement::query()->where('order_id', $order->getKey())->latest('id')->first()?->reason
            === StockMovementReason::OrderCancelled;
    }

    private function moveStock(Order $order, int $sign, StockMovementReason $reason): void
    {
        $items = $order->items()->whereNotNull('product_id')->get();
        $products = Product::withTrashed()->whereIn('id', $items->pluck('product_id'))->orderBy('id')->lockForUpdate()->get()->keyBy('id');

        app(StockService::class)->adjustMany(
            $items
                ->filter(fn (OrderItem $item): bool => $products->has($item->product_id))
                ->map(fn (OrderItem $item): array => [$products->get($item->product_id), $sign * (int) $item->quantity])
                ->values()
                ->all(),
            $reason,
            $order,
        );
    }
}

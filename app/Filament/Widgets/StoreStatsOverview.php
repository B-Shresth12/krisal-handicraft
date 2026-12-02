<?php

namespace App\Filament\Widgets;

use App\Enums\Currency;
use App\Enums\OrderStatus;
use App\Models\Customer;
use App\Models\Order;
use App\Models\Product;
use Filament\Support\Icons\Heroicon;
use Filament\Widgets\StatsOverviewWidget;
use Filament\Widgets\StatsOverviewWidget\Stat;

class StoreStatsOverview extends StatsOverviewWidget
{
    protected static ?int $sort = 0;

    // Figures change only when orders or stock change; no need to re-query every 5 s.
    protected ?string $pollingInterval = null;

    protected int|array|null $columns = ['default' => 1, '@md' => 3, '@5xl' => 5, '!@md' => 3, '!@xl' => 5];

    protected function getStats(): array
    {
        $threshold = (int) config('shop.low_stock_threshold', 2);
        $cancelled = OrderStatus::Cancelled->value;

        $orders = Order::query()
            ->selectRaw('COUNT(*) as total_orders')
            ->selectRaw('SUM(CASE WHEN status = ? THEN 1 ELSE 0 END) as pending_orders', [OrderStatus::Pending->value])
            ->selectRaw('SUM(CASE WHEN status != ? THEN total_usd ELSE 0 END) as revenue_usd', [$cancelled])
            ->selectRaw('SUM(CASE WHEN status != ? THEN total_npr ELSE 0 END) as revenue_npr', [$cancelled])
            ->toBase()
            ->first();

        $pendingOrders = (int) $orders->pending_orders;

        // Same definition as the Products navigation badge and the low-stock table.
        $lowStock = Product::query()
            ->where('is_active', true)
            ->where('stock_quantity', '<=', $threshold)
            ->count();

        return [
            Stat::make('Revenue', Currency::Usd->symbol().number_format((float) $orders->revenue_usd, 2))
                ->description(Currency::Npr->symbol().' '.number_format((float) $orders->revenue_npr, 0).' · all time, excl. cancelled')
                ->descriptionIcon(Heroicon::OutlinedBanknotes)
                ->color('success'),
            Stat::make('Total orders', number_format((int) $orders->total_orders))
                ->description('All time')
                ->descriptionIcon(Heroicon::OutlinedShoppingBag)
                ->color('gray'),
            Stat::make('Pending orders', number_format($pendingOrders))
                ->description('Awaiting processing')
                ->descriptionIcon(Heroicon::OutlinedClock)
                ->color($pendingOrders > 0 ? 'warning' : 'gray'),
            Stat::make('Low stock', number_format($lowStock))
                ->description('Active, '.$threshold.' or fewer left')
                ->descriptionIcon(Heroicon::OutlinedArrowTrendingDown)
                ->color($lowStock > 0 ? 'danger' : 'gray'),
            Stat::make('New customers', number_format(Customer::query()
                ->where('created_at', '>=', now()->startOfMonth())
                ->count()))
                ->description('This month')
                ->descriptionIcon(Heroicon::OutlinedUserPlus)
                ->color('primary'),
        ];
    }
}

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

    protected function getStats(): array
    {
        $threshold = (int) config('shop.low_stock_threshold', 2);

        $revenueUsd = (float) Order::query()
            ->where('status', '!=', OrderStatus::Cancelled->value)
            ->sum('total_usd');

        $revenueNpr = (float) Order::query()
            ->where('status', '!=', OrderStatus::Cancelled->value)
            ->sum('total_npr');

        $pendingOrders = Order::query()
            ->where('status', OrderStatus::Pending->value)
            ->count();

        return [
            Stat::make('Revenue', Currency::Usd->symbol().number_format($revenueUsd, 2))
                ->description('Rs. '.number_format($revenueNpr, 0).' NPR · orders not cancelled')
                ->descriptionIcon(Heroicon::OutlinedBanknotes)
                ->color('success'),
            Stat::make('Total orders', number_format(Order::query()->count()))
                ->description($pendingOrders.' pending')
                ->descriptionIcon(Heroicon::OutlinedShoppingBag)
                ->color('info'),
            Stat::make('Pending orders', number_format($pendingOrders))
                ->description('Awaiting processing')
                ->descriptionIcon(Heroicon::OutlinedClock)
                ->color($pendingOrders > 0 ? 'warning' : 'gray'),
            Stat::make('Low stock', number_format(Product::query()
                ->where('stock_quantity', '>', 0)
                ->where('stock_quantity', '<=', $threshold)
                ->count()))
                ->description('1 to '.$threshold.' units left')
                ->descriptionIcon(Heroicon::OutlinedArrowTrendingDown)
                ->color('danger'),
            Stat::make('New customers', number_format(Customer::query()
                ->where('created_at', '>=', now()->startOfMonth())
                ->count()))
                ->description('This month')
                ->descriptionIcon(Heroicon::OutlinedUserPlus)
                ->color('primary'),
        ];
    }
}

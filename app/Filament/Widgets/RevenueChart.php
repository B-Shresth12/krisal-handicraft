<?php

namespace App\Filament\Widgets;

use App\Enums\OrderStatus;
use App\Models\Order;
use Carbon\CarbonInterface;
use Filament\Widgets\ChartWidget;

class RevenueChart extends ChartWidget
{
    protected static ?int $sort = 1;

    protected int|string|array $columnSpan = 'full';

    protected ?string $maxHeight = '280px';

    protected ?string $heading = 'Revenue · last 30 days';

    protected ?string $description = 'Orders that were not cancelled, grouped by placement date.';

    protected string $color = 'warning';

    public ?string $filter = 'usd';

    protected function getType(): string
    {
        return 'line';
    }

    /**
     * @return array<string, string>
     */
    protected function getFilters(): ?array
    {
        return [
            'usd' => 'USD',
            'npr' => 'NPR',
        ];
    }

    /**
     * @return array<string, mixed>
     */
    protected function getData(): array
    {
        $column = $this->filter === 'npr' ? 'total_npr' : 'total_usd';
        $start = now()->subDays(29)->startOfDay();

        $totals = Order::query()
            ->where('status', '!=', OrderStatus::Cancelled->value)
            ->where('placed_at', '>=', $start)
            ->selectRaw("DATE(placed_at) as order_day, SUM({$column}) as total")
            ->groupBy('order_day')
            ->pluck('total', 'order_day');

        $days = collect(range(29, 0))
            ->map(fn (int $daysAgo): CarbonInterface => now()->subDays($daysAgo)->startOfDay());

        return [
            'datasets' => [
                [
                    'label' => 'Revenue ('.strtoupper($this->filter).')',
                    'data' => $days->map(fn (CarbonInterface $day): float => (float) ($totals[$day->toDateString()] ?? 0))->all(),
                    'fill' => false,
                    'tension' => 0.3,
                ],
            ],
            'labels' => $days->map(fn (CarbonInterface $day): string => $day->format('M j'))->all(),
        ];
    }
}

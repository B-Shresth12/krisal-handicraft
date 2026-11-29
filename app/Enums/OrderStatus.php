<?php

namespace App\Enums;

use Filament\Support\Contracts\HasColor;
use Filament\Support\Contracts\HasLabel;

enum OrderStatus: string implements HasColor, HasLabel
{
    case Pending = 'pending';
    case Processing = 'processing';
    case Shipped = 'shipped';
    case Delivered = 'delivered';
    case Cancelled = 'cancelled';

    public function label(): string
    {
        return $this->getLabel();
    }

    public function getLabel(): string
    {
        return match ($this) {
            self::Pending => 'Pending',
            self::Processing => 'Processing',
            self::Shipped => 'Shipped',
            self::Delivered => 'Delivered',
            self::Cancelled => 'Cancelled',
        };
    }

    public function color(): string
    {
        return $this->getColor();
    }

    public function getColor(): string
    {
        return match ($this) {
            self::Pending => 'warning',
            self::Processing => 'info',
            self::Shipped => 'primary',
            self::Delivered => 'success',
            self::Cancelled => 'danger',
        };
    }

    /**
     * The statuses this status may move to. A delivered or cancelled order is
     * final, and a shipped order can only be delivered.
     *
     * @return array<int, OrderStatus>
     */
    public function allowedTransitions(): array
    {
        return match ($this) {
            self::Pending => [self::Processing, self::Cancelled],
            self::Processing => [self::Shipped, self::Cancelled],
            self::Shipped => [self::Delivered],
            self::Delivered, self::Cancelled => [],
        };
    }

    public function canTransitionTo(self $status): bool
    {
        return in_array($status, $this->allowedTransitions(), true);
    }

    public function isFinal(): bool
    {
        return $this->allowedTransitions() === [];
    }

    /**
     * The customer-facing status line shown by the storefront. The pending
     * wording is fixed by the frontend contract.
     */
    public function statusLabel(): string
    {
        return match ($this) {
            self::Pending => 'Order Placed — Hand-Packed in Kathmandu Atelier',
            self::Processing => 'Preparing Your Order in Kathmandu',
            self::Shipped => 'Shipped — On Its Way to You',
            self::Delivered => 'Delivered — Enjoy Your Practice',
            self::Cancelled => 'Order Cancelled',
        };
    }
}

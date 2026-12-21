<?php

namespace App\Http\Requests\Concerns;

use App\Models\Order;
use App\Support\ParsesMoneyValue;

trait NormalizesOrderDeliveryFee
{
    protected function normalizeOrderDeliveryFee(bool $fallbackToExistingOrder = false): void
    {
        if ($this->exists('deliveryAmount') && ! ParsesMoneyValue::isNumeric($this->input('delivery'))) {
            $this->merge(['delivery' => $this->input('deliveryAmount')]);
        }

        if ($this->exists('delivery')) {
            $parsed = ParsesMoneyValue::tryParse($this->input('delivery'));

            if ($parsed !== null) {
                $this->merge(['delivery' => $parsed]);
            }
        }

        if (! $fallbackToExistingOrder || $this->filled('delivery')) {
            return;
        }

        $orderId = $this->route('id') ?? $this->route('order');

        if (! filled($orderId)) {
            return;
        }

        $existing = Order::query()->whereKey($orderId)->value('delivery');

        if ($existing !== null) {
            $this->merge(['delivery' => $existing]);
        }
    }
}

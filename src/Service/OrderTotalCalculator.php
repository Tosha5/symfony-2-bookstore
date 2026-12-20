<?php

declare(strict_types=1);

namespace App\Service;

use App\Entity\Order;

/**
 * Сервис пересчёта итоговой суммы заказа.
 */
final class OrderTotalCalculator
{
    public function calculate(Order $order): string
    {
        $order->recalculateTotal();

        return $order->getTotalAmount();
    }

    public function recalculate(Order $order): void
    {
        $order->recalculateTotal();
    }
}

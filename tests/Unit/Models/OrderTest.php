<?php

namespace tests\Unit\Models;

use app\models\Order;
use Codeception\Test\Unit;

class OrderTest extends Unit
{
    public function testPendingOrderCanBeEditedByCustomer(): void
    {
        $order = new Order([
            'status' => Order::STATUS_PENDING,
        ]);

        self::assertTrue($order->isEditableByCustomer());
        self::assertTrue($order->canBeCancelledByCustomer());
    }

    public function testCompletedOrderCannotBeEditedOrCancelledByCustomer(): void
    {
        $order = new Order([
            'status' => Order::STATUS_COMPLETED,
        ]);

        self::assertFalse($order->isEditableByCustomer());
        self::assertFalse($order->canBeCancelledByCustomer());
        self::assertFalse($order->canBeCancelledByStaff());
    }

    public function testOrderStatusesHaveSharedLabelsAndSemanticTones(): void
    {
        $expected = [
            Order::STATUS_PENDING => ['Pending', 'pending', '#a56a00'],
            Order::STATUS_CONFIRMED => ['Confirmed', 'confirmed', '#2d6e9a'],
            Order::STATUS_PROCESSING => ['Processing', 'processing', '#b85e16'],
            Order::STATUS_READY_FOR_PICKUP => ['Ready for pickup', 'ready', '#087e8b'],
            Order::STATUS_COMPLETED => ['Completed', 'completed', '#2f7040'],
            Order::STATUS_CANCELLED => ['Cancelled', 'cancelled', '#a8321c'],
        ];

        foreach ($expected as $status => [$label, $tone, $color]) {
            self::assertSame($label, Order::statusLabel($status));
            self::assertSame($tone, Order::statusTone($status));
            self::assertSame($color, Order::statusColor($status));
        }
    }

    public function testStaffCanCancelConfirmedOrder(): void
    {
        $order = new Order([
            'status' => Order::STATUS_CONFIRMED,
        ]);

        self::assertTrue($order->canBeCancelledByStaff());
    }
}

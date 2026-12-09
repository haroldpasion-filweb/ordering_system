<?php

declare(strict_types=1);

use app\models\Order;
use app\services\Navigation;
use yii\helpers\Html;
use yii\helpers\Url;

/** @var list<Order> $queue */

$now = time();
$limit = 12;
$actionLabels = [
    Order::STATUS_PENDING => 'Confirm order',
    Order::STATUS_CONFIRMED => 'Start preparing',
    Order::STATUS_PROCESSING => 'Mark ready',
    Order::STATUS_READY_FOR_PICKUP => 'Mark completed',
];
$returnUrl = Url::to(Navigation::url(Navigation::STAFF_DASHBOARD));
$canView = Yii::$app->user->can('order.view');
$canProcess = Yii::$app->user->can('order.process');
?>
<section class="ops-queue" aria-labelledby="ops-queue-title">
    <h2 id="ops-queue-title" class="ops-section-title">Order queue, oldest first</h2>
    <?php if ($queue === []) : ?>
        <p class="ops-empty">No open orders. New orders show up here.</p>
    <?php else : ?>
        <ul class="list-unstyled mb-0">
            <?php foreach (array_slice($queue, 0, $limit) as $order) : ?>
                <?php
                $status = (string) $order->status;
                // Same clock as the kitchen board: counted from confirmation. Unconfirmed orders show their wait.
                $seconds = $order->queueElapsedSeconds($now) ?? $order->waitingSeconds($now);
                ?>
                <li class="ops-row" data-tone="<?= Html::encode(Order::statusTone($status)) ?>">
                    <p class="ops-age" data-level="<?= Html::encode($order->priorityLevel($now)) ?>">
                        <?php if ($seconds === null) : ?>
                            &ndash;
                        <?php else : ?>
                            <?= intdiv($seconds, 60) ?><small> min</small>
                        <?php endif; ?>
                    </p>
                    <div class="ops-row-main">
                        <strong>
                            <?= $canView
                                ? Html::a('#' . Html::encode($order->order_number), Navigation::url(Navigation::ORDER_VIEW, ['id' => $order->id]))
                                : '#' . Html::encode($order->order_number) ?>
                        </strong>
                        <span><?= Html::encode($order->user->full_name ?: $order->user->username) ?></span>
                        <small>
                            <?= Html::encode(implode(', ', array_map(
                                static fn($item): string => $item->quantity . '× ' . $item->product_name,
                                $order->items,
                            ))) ?>
                        </small>
                    </div>
                    <?= $this->render('../shared/_order_status_badge', ['status' => $status]) ?>
                    <div class="ops-row-action">
                        <?php if ($canProcess && $order->nextStatus() !== null) : ?>
                            <?= Html::beginForm(Navigation::url(Navigation::ORDER_PROCESS, ['id' => $order->id]), 'post') ?>
                            <?= Html::hiddenInput('returnUrl', $returnUrl) ?>
                            <?= Html::submitButton($actionLabels[$status] ?? 'Advance', ['class' => 'btn btn-sm btn-primary']) ?>
                            <?= Html::endForm() ?>
                        <?php endif; ?>
                    </div>
                </li>
            <?php endforeach; ?>
        </ul>
        <?php if (count($queue) > $limit) : ?>
            <p class="ops-empty"><?= count($queue) - $limit ?> more on the kitchen board.</p>
        <?php endif; ?>
    <?php endif; ?>
</section>

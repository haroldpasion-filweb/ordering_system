<?php

use app\services\Navigation;
use app\models\Order;
use yii\helpers\Html;

/** @var Order $model */

$this->title = "Receipt for {$model->order_number}";
$itemCount = 0;
foreach ($model->items as $line) {
    $itemCount += (int) $line->quantity;
}
?>

<div class="receipt-print-page">
    <div class="d-flex flex-wrap gap-2 mb-4 justify-content-between receipt-actions">
        <?= Html::a(
            'Back to order',
            Navigation::url(Navigation::ORDER_VIEW, ['id' => $model->id]),
            ['class' => 'btn btn-outline-secondary'],
        ) ?>
        <?= Html::button('Print or save as PDF', [
            'class' => 'btn btn-primary',
            'type' => 'button',
            'onclick' => 'window.print()',
        ]) ?>
    </div>

    <article class="order-receipt-paper" id="order-receipt" aria-label="Receipt for order <?= Html::encode($model->order_number) ?>">
        <header class="receipt-head">
            <?= Html::img(
                Yii::getAlias('@web/Cafebara_logo.png'),
                [
                    'class' => 'order-receipt-logo',
                    'alt' => 'Cafébara',
                ],
            ) ?>
            <p class="receipt-doc-title">Order receipt</p>
            <h1 class="receipt-number"><?= Html::encode($model->order_number) ?></h1>
            <?= $this->render('../shared/_order_status_badge', ['status' => (string) $model->status]) ?>
        </header>

        <dl class="receipt-meta">
            <div>
                <dt>Customer</dt>
                <dd><?= Html::encode($model->user->full_name ?: $model->user->username) ?></dd>
            </div>
            <div>
                <dt>Placed</dt>
                <dd><?= Yii::$app->formatter->asDatetime($model->created_at) ?></dd>
            </div>
        </dl>

        <ul class="receipt-lines list-unstyled" aria-label="Items in this order">
            <?php foreach ($model->items as $item) : ?>
                <li class="receipt-line">
                    <span class="receipt-line-qty"><?= Html::encode((string) $item->quantity) ?>&times;</span>
                    <span class="receipt-line-name">
                        <?= Html::encode($item->product_name) ?>
                        <?php if ($item->getOptionsLabel() !== '') : ?>
                            <small><?= Html::encode($item->getOptionsLabel()) ?></small>
                        <?php endif; ?>
                        <small><?= Yii::$app->formatter->asCurrency($item->unit_price) ?> each</small>
                    </span>
                    <span class="receipt-line-amount"><?= Yii::$app->formatter->asCurrency($item->subtotal) ?></span>
                </li>
            <?php endforeach; ?>
        </ul>

        <div class="receipt-total">
            <span>Total <small>(<?= $itemCount ?> <?= $itemCount === 1 ? 'item' : 'items' ?>)</small></span>
            <strong><?= Yii::$app->formatter->asCurrency($model->total_amount) ?></strong>
        </div>

        <p class="receipt-note">
            This receipt confirms the order and fulfillment status. Payment is not recorded by this system.
        </p>
        <p class="receipt-thanks">Thank you for ordering at Cafébara.</p>
    </article>
</div>

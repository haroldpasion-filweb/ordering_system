<?php

use app\services\Navigation;
/** @var yii\web\View $this */
/** @var int $completedTodayCount */
/** @var array<string, int> $queueCounts */
/** @var list<\app\models\Order> $queue */
/** @var float|null $averagePreparationMinutes */
/** @var int $lowStockCount */
/** @var \app\models\Inventory[] $lowStockItems */
/** @var array<string, int> $orderStatusCounts */

use app\models\Order;
use app\models\User;
use yii\helpers\Html;

$this->title = 'Staff dashboard';
$identity = Yii::$app->user->identity;
$displayName = $identity instanceof User
    ? ($identity->full_name ?: $identity->username)
    : 'there';
$avgPrep = $averagePreparationMinutes !== null ? $averagePreparationMinutes . ' min avg prep' : 'No prep data today';
?>

<header class="ops-strip">
    <div>
        <h1 class="ops-title">Welcome, <?= Html::encode($displayName) ?></h1>
        <p class="ops-sub">
            <?= Html::encode((string) $completedTodayCount) ?> completed today &middot; <?= Html::encode($avgPrep) ?>
        </p>
    </div>
    <div class="ops-actions">
        <?php if (Yii::$app->user->can('order.board')) : ?>
            <?= Html::a('Open kitchen board', Navigation::url(Navigation::KITCHEN_BOARD), ['class' => 'btn btn-primary']) ?>
        <?php endif; ?>
        <?php if (Yii::$app->user->can('order.index')) : ?>
            <?= Html::a('View all orders', Navigation::url(Navigation::ORDER_INDEX), ['class' => 'btn btn-outline-primary']) ?>
        <?php endif; ?>
    </div>
</header>

<nav class="ops-pills" aria-label="Orders by queue stage">
    <?php foreach ($queueCounts as $status => $count) : ?>
        <?php
        $content = '<span class="ops-figure">' . (int) $count . '</span><span>' . Html::encode(Order::statusLabel($status)) . '</span>';
        $options = ['class' => 'ops-pill', 'data-tone' => Order::statusTone($status)];
        echo Yii::$app->user->can('order.index')
            ? Html::a($content, Navigation::url(Navigation::ORDER_INDEX, ['status' => $status]), $options)
            : Html::tag('span', $content, $options);
        ?>
    <?php endforeach; ?>
</nav>

<?= $this->render('_queue', ['queue' => $queue]) ?>

<?= $this->render('../shared/_inventory_alert', ['lowStockItems' => $lowStockItems]) ?>

<div class="row g-4 mb-4">
    <div class="col-12">
        <?= $this->render('../shared/_order_status_chart', [
            'orderStatusCounts' => $orderStatusCounts,
        ]) ?>
    </div>
</div>

<div class="row g-4">
    <div class="col-12 col-xl-8">
        <?= $this->render('../shared/_product_highlights', [
            'featuredProducts' => $featuredProducts ?? [],
            'specialProducts' => $specialProducts ?? [],
            'favoriteIds' => $favoriteIds ?? [],
            'ratingSummaries' => $ratingSummaries ?? [],
        ]) ?>
    </div>
    <div class="col-12 col-xl-4 d-flex flex-column">
        <?= $this->render('../shared/_best_sellers', ['bestSellers' => $bestSellers ?? []]) ?>
    </div>
</div>

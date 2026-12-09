<?php

use app\services\Navigation;
/** @var yii\web\View $this */
/** @var int $userCount */
/** @var int $activeUserCount */
/** @var int $productCount */
/** @var int $pendingOrderCount */
/** @var int $inventoryCount */
/** @var int $lowStockCount */
/** @var int $outOfStockCount */
/** @var \app\models\Inventory[] $lowStockItems */
/** @var array<string, int> $orderStatusCounts */
/** @var array{revenue: float, orders: int, completed: int, cancelled: int, aov: float} $todaySales */

use app\models\User;
use yii\helpers\Html;

$this->title = 'Admin dashboard';
$identity = Yii::$app->user->identity;
$displayName = $identity instanceof User
    ? ($identity->full_name ?: $identity->username)
    : 'there';
?>

<header class="ops-strip">
    <div>
        <h1 class="ops-title">Welcome, <?= Html::encode($displayName) ?></h1>
        <p class="ops-sub">Administration &middot; <?= Html::encode(Yii::$app->formatter->asDate(time(), 'full')) ?></p>
    </div>
    <div class="ops-actions">
        <?php if (Yii::$app->user->can('user.index')) : ?>
            <?= Html::a('Manage people', Navigation::url(Navigation::ADMIN_USER_INDEX), ['class' => 'btn btn-primary']) ?>
        <?php elseif (Yii::$app->user->can('user.create')) : ?>
            <?= Html::a('Create account', Navigation::url(Navigation::ADMIN_USER_CREATE), ['class' => 'btn btn-primary']) ?>
        <?php endif; ?>
        <?php if (Yii::$app->user->can('user.assignRole')) : ?>
            <?= Html::a('Review roles', Navigation::url(Navigation::ADMIN_ROLE_INDEX), ['class' => 'btn btn-outline-primary']) ?>
        <?php endif; ?>
    </div>
</header>

<?= $this->render('../shared/_inventory_alert', ['lowStockItems' => $lowStockItems]) ?>

<dl class="ops-tiles">
    <?php foreach (
        [
            ["Today's revenue", Yii::$app->formatter->asCurrency($todaySales['revenue']), 'Completed orders today', 'revenue'],
            ["Today's orders", $todaySales['orders'], 'All statuses today', 'confirmed'],
            ['Pending orders', $pendingOrderCount, 'Need attention', 'pending'],
            ['Current low stock', $lowStockCount, 'Below minimum', 'cancelled'],
        ] as [$label, $value, $caption, $tone]
    ) : ?>
        <div class="ops-tile" data-tone="<?= $tone ?>">
            <dt><?= Html::encode($label) ?></dt>
            <dd class="ops-figure"><?= Html::encode((string) $value) ?></dd>
            <dd class="ops-caption"><?= Html::encode($caption) ?></dd>
        </div>
    <?php endforeach; ?>
</dl>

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

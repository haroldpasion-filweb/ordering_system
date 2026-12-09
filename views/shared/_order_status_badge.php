<?php

declare(strict_types=1);

use app\models\Order;
use yii\helpers\Html;

/** @var string $status */

$status = (string) ($status ?? '');
$tone = Order::statusTone($status);
?>
<span class="badge rounded-pill order-status-badge order-status-<?= Html::encode($tone) ?>" data-status="<?= Html::encode($tone) ?>">
    <?= Html::encode(Order::statusLabel($status)) ?>
</span>

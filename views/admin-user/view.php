<?php

use app\services\Navigation;
use app\models\User;
use yii\helpers\Html;
use yii\widgets\DetailView;

/** @var User $model */
/** @var string[] $roles */

$this->title = $model->full_name;
$statusLabels = [
    User::STATUS_INACTIVE => 'Inactive',
    User::STATUS_ACTIVE => 'Allowed',
    User::STATUS_DISABLED => 'Blocked',
];
?>

<div class="d-flex flex-wrap gap-3 mb-4 justify-content-between align-items-start">
    <div>
        <p class="mb-1 text-uppercase fw-semibold text-body-secondary small">Administration</p>
        <h1 class="mb-1 h3"><?= Html::encode($this->title) ?></h1>
        <p class="mb-0 text-body-secondary">Account details</p>
    </div>
    <div class="d-flex flex-wrap gap-2">
        <?php if (
            Yii::$app->user->can('user.update')
            && Yii::$app->user->can('user.view')
        ) : ?>
            <?= Html::a('Edit account', Navigation::url(Navigation::ADMIN_USER_UPDATE, ['id' => $model->id]), [
                'class' => 'btn btn-primary',
            ]) ?>
        <?php endif; ?>
        <?php if (Yii::$app->user->can('user.index')) : ?>
            <?= Html::a('Back to user list', Navigation::url(Navigation::ADMIN_USER_INDEX), [
                'class' => 'btn btn-outline-secondary',
            ]) ?>
        <?php endif; ?>
    </div>
</div>

<section class="card admin-panel">
    <div class="card-body">
        <?= DetailView::widget([
            'model' => $model,
            'attributes' => [
                [
                    'label' => 'Photo',
                    'format' => 'raw',
                    'value' => $model->getImageUrl() !== null
                        ? Html::img($model->getImageUrl(), ['alt' => 'Profile photo', 'class' => 'rounded-circle object-fit-cover', 'width' => 72, 'height' => 72, 'loading' => 'lazy'])
                        : '<span class="text-body-secondary">No photo</span>',
                ],
                'username',
                'email',
                ['attribute' => 'status', 'value' => $statusLabels[(int) $model->status] ?? 'Unknown'],
                ['label' => 'Role', 'value' => $roles === [] ? 'No role assigned' : implode(', ', $roles)],
                ['attribute' => 'created_at', 'format' => 'datetime'],
            ],
        ]) ?>
    </div>
</section>

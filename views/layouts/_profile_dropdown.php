<?php

declare(strict_types=1);

use app\services\Navigation;
use yii\helpers\Html;

/** @var string $class */

$class = $class ?? 'btn btn-outline-primary';
$identity = Yii::$app->user->identity;
$username = $identity?->username ?? 'Account';
$imageUrl = $identity instanceof \app\models\User ? $identity->getImageUrl() : null;
?>
<div class="dropdown">
    <?= Html::button(
        ($imageUrl !== null
            ? Html::img($imageUrl, ['alt' => '', 'class' => 'rounded-circle object-fit-cover', 'width' => 24, 'height' => 24, 'loading' => 'lazy', 'aria-hidden' => 'true'])
            : Html::tag('i', '', ['class' => 'bi bi-person-circle', 'aria-hidden' => 'true']))
            . Html::tag('span', Html::encode($username), ['class' => 'cafebara-btn-label d-none d-md-inline fw-bold']),
        [
            'class' => $class . ' dropdown-toggle cafebara-icon-btn',
            'type' => 'button',
            'data-bs-toggle' => 'dropdown',
            'data-bs-auto-close' => 'outside',
            'aria-haspopup' => 'true',
            'aria-expanded' => 'false',
            'aria-label' => 'Account: ' . $username,
        ],
    ) ?>
    <ul class="dropdown-menu dropdown-menu-end cafebara-account-menu cafebara-header-menu" data-bs-popper="static">
        <li>
            <div class="d-flex gap-2 dropdown-header align-items-center">
                <?php if ($imageUrl !== null) : ?>
                    <?= Html::img($imageUrl, ['alt' => '', 'class' => 'rounded-circle object-fit-cover', 'width' => 32, 'height' => 32, 'loading' => 'lazy']) ?>
                <?php else : ?>
                    <span class="fs-6 text-primary align-items-center bi bi-person-circle" aria-hidden="true"></span>
                <?php endif; ?>
                <span class="text-truncate">
                    <span class="fw-bold text-primary"><?= Html::encode($username) ?></span>
                    <span class="d-block text-body-secondary small">Your account</span>
                </span>
            </div>
        </li>
        <li>
            <hr class="dropdown-divider">
        </li>
        <li>
            <?= Html::a(
                '<i class="bi bi-person me-2" aria-hidden="true"></i>Profile',
                Navigation::url(Navigation::PROFILE),
                ['class' => 'dropdown-item cafebara-account-menu-item', 'encode' => false],
            ) ?>
        </li>
        <li>
            <?= Html::beginForm(Navigation::url(Navigation::LOGOUT), 'POST', ['class' => 'm-0']) ?>
            <?= Html::submitButton(
                '<i class="bi bi-box-arrow-right me-2" aria-hidden="true"></i>Sign out',
                ['class' => 'dropdown-item cafebara-account-menu-item', 'encode' => false],
            ) ?>
            <?= Html::endForm() ?>
        </li>
    </ul>
</div>
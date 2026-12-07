<?php

declare(strict_types=1);

use app\services\Navigation;

use app\services\LoyaltyService;
use yii\helpers\Html;
use yii\helpers\Url;
use yii\web\View;

$canAccessDashboard = Yii::$app->user->can('admin.access')
    || Yii::$app->user->can('staff.access')
    || Yii::$app->user->can('customer.access');
$brandRoute = match (true) {
    Yii::$app->user->can('admin.access') => Navigation::url(Navigation::ADMIN_DASHBOARD),
    Yii::$app->user->can('staff.access') => Navigation::url(Navigation::STAFF_DASHBOARD),
    Yii::$app->user->can('customer.access') => Navigation::url(Navigation::CUSTOMER_DASHBOARD),
    default => Navigation::url(Navigation::HOME),
};
$brandLabel = $canAccessDashboard ? 'Cafébara dashboard' : 'Cafébara home';
$isCustomer = Yii::$app->user->can('customer.access')
    && !Yii::$app->user->can('staff.access')
    && !Yii::$app->user->can('admin.access');
$showHeaderRewards = ($isCustomer || Yii::$app->user->can('admin.access'))
    && Yii::$app->user->can('loyalty.view');

$brand = Html::img(Yii::getAlias('@web/Cafebara_logo.png'), [
    'alt' => '',
    'class' => 'cafebara-brand-logo',
    'width' => 38,
    'height' => 38,
]) . Html::tag(
    'span',
    Html::tag('span', 'Cafébara', ['class' => 'cafebara-brand-name'])
        . Html::tag('span', 'Café & ordering', ['class' => 'cafebara-brand-caption']),
    ['class' => 'cafebara-brand-copy'],
);
?>
<nav class="navbar navbar-expand-md bg-body app-header" aria-label="Main navigation">
    <div class="container-fluid flex-wrap flex-md-nowrap">


        <?= Html::a($brand, $brandRoute, [
            'class' => 'navbar-brand cafebara-admin-brand cafebara-brand-lockup d-flex align-items-center gap-2',
            'aria-label' => $brandLabel,
        ]) ?>
        <ul class="flex-row gap-1 navbar-nav align-items-center cafebara-sidebar-nav">
            <li class="nav-item">
                <?= Html::button(
                    Html::tag('i', '', ['class' => 'bi bi-list', 'aria-hidden' => 'true']),
                    [
                        'class' => 'btn btn-outline-primary cafebara-icon-btn cafebara-sidebar-toggle',
                        'type' => 'button',
                        'data-lte-toggle' => 'sidebar',
                        'aria-label' => 'Toggle sidebar',
                    ],
                ) ?>
            </li>
        </ul>
        <ul class="flex-row gap-1 ms-md-0 navbar-nav align-items-center ms-auto">
            <li class="d-md-none nav-item">
                <?= Html::button(
                    Html::tag('i', '', ['class' => 'bi bi-three-dots-vertical', 'aria-hidden' => 'true']),
                    [
                        'class' => 'btn btn-outline-primary cafebara-icon-btn',
                        'type' => 'button',
                        'title' => 'Toggle account menu',
                        'data-bs-toggle' => 'collapse',
                        'data-bs-target' => '#cafebara-admin-nav',
                        'aria-controls' => 'cafebara-admin-nav',
                        'aria-expanded' => 'false',
                        'aria-label' => 'Toggle account menu',
                    ],
                ) ?>
            </li>
        </ul>

        <div class="collapse navbar-collapse" id="cafebara-admin-nav">
            <ul class="d-flex flex-row flex-wrap gap-2 ms-md-auto mb-0 list-unstyled align-items-center cafebara-admin-actions">
                <?php if (Yii::$app->user->isGuest): ?>
                    <li class="nav-item">
                        <?= Html::a(
                            '<i class="bi bi-box-arrow-in-right" aria-hidden="true"></i>'
                                . Html::tag('span', 'Sign in', ['class' => 'cafebara-btn-label d-none d-md-inline']),
                            Navigation::url(Navigation::LOGIN),
                            ['class' => 'btn btn-outline-primary cafebara-icon-btn', 'encode' => false, 'aria-label' => 'Sign in'],
                        ) ?>
                    </li>
                <?php else: ?>
                    <li class="nav-item">
                        <?= Html::a(
                            Html::tag('i', '', ['class' => 'bi bi-arrow-clockwise', 'aria-hidden' => 'true'])
                                . Html::tag('span', 'Refresh', ['class' => 'cafebara-btn-label d-none d-lg-inline']),
                            Url::current(),
                            [
                                'class' => 'btn btn-outline-primary cafebara-icon-btn',
                                'encode' => false,
                                'aria-label' => 'Refresh this page',
                                'title' => 'Refresh this page',
                            ],
                        ) ?>
                    </li>
                    <li class="nav-item">
                        <?= $this->render('_theme_toggle') ?>
                    </li>
                    <li class="nav-item">
                        <?= $this->render('_cart_button') ?>
                    </li>
                    <?php if ($showHeaderRewards): ?>
                        <?php $loyalty = LoyaltyService::summary((int) Yii::$app->user->id); ?>
                        <?php
                        $rewardCount = Yii::$app->user->can('loyalty.redeem')
                            ? LoyaltyService::affordableRewardCount($loyalty['current'])
                            : 0;
                        $this->params['redeemableRewardCount'] = $rewardCount;
                        $this->registerJsFile(Yii::getAlias('@web/js/rewards-live.js'), ['position' => View::POS_END]);
                        ?>
                        <li class="nav-item dropdown">
                            <?= Html::button(
                                Html::tag('i', '', ['class' => 'bi bi-gift', 'aria-hidden' => 'true'])
                                    . Html::tag('span', (string) $rewardCount, [
                                        'class' => 'badge rounded-pill text-bg-primary ms-1',
                                        'data-reward-count' => '',
                                        'hidden' => $rewardCount === 0,
                                        'aria-label' => $rewardCount . ' rewards available to redeem',
                                    ])
                                    . Html::tag('span', $this->render('../shared/_loyalty_badge', [
                                        'tier' => $loyalty['tier'],
                                    ]), ['class' => 'd-none d-md-inline', 'data-reward-tier' => ''])
                                    . Html::tag('span', Yii::$app->formatter->asInteger($loyalty['current']) . ' pts', [
                                        'class' => 'cafebara-btn-label d-none d-md-inline',
                                        'data-reward-points' => '',
                                    ]),
                                [
                                    'class' => 'btn btn-outline-primary dropdown-toggle cafebara-icon-btn',
                                    'type' => 'button',
                                    'data-bs-toggle' => 'dropdown',
                                    'data-bs-auto-close' => 'outside',
                                    'aria-haspopup' => 'true',
                                    'aria-expanded' => 'false',
                                    'aria-label' => 'My rewards: ' . $loyalty['current']
                                        . ' points, ' . LoyaltyService::tierLabel($loyalty['tier']) . ' tier',
                                    'data-rewards-live-url' => Url::to(Navigation::url(Navigation::REWARDS_LIVE)),
                                ],
                            ) ?>
                            <ul class="dropdown-menu dropdown-menu-end cafebara-header-menu" data-bs-popper="static">
                                <li>
                                    <span class="dropdown-header text-body-secondary">
                                        <i class="me-2 bi bi-gift" aria-hidden="true"></i>Your loyalty snapshot
                                    </span>
                                </li>
                                <?php foreach (
                                    [
                                        'current' => ['Current points', Yii::$app->formatter->asInteger($loyalty['current']) . ' pts'],
                                        'lifetimeEarned' => ['Lifetime earned', Yii::$app->formatter->asInteger($loyalty['lifetimeEarned']) . ' pts'],
                                        'lifetimeRedeemed' => ['Lifetime redeemed', Yii::$app->formatter->asInteger($loyalty['lifetimeRedeemed']) . ' pts'],
                                        'tier_label' => ['Tier', LoyaltyService::tierLabel($loyalty['tier'])],
                                    ] as $key => [$label, $value]
                                ): ?>
                                    <li class="border-bottom border-primary-subtle">
                                        <span class="d-flex gap-3 dropdown-item-text justify-content-between small">
                                            <span class="text-body-secondary"><?= Html::encode($label) ?></span>
                                            <span class="fw-semibold text-end" data-reward-summary="<?= Html::encode($key) ?>"><?= Html::encode($value) ?></span>
                                        </span>
                                    </li>
                                <?php endforeach; ?>
                                <li>
                                    <hr class="dropdown-divider">
                                </li>
                                <li><?= Html::a('Open My Rewards', Navigation::url(Navigation::REWARDS), ['class' => 'dropdown-item d-flex justify-content-center text-center']) ?></li>
                            </ul>
                        </li>
                    <?php endif; ?>

                    <?php if (Yii::$app->user->can('notification.index')): ?>
                        <li class="nav-item">
                            <?= $this->render('_notifications_link', [
                                'class' => 'btn btn-outline-primary cafebara-icon-btn',
                            ]) ?>
                        </li>
                    <?php endif ?>


                    <li class="nav-item">
                        <?= $this->render('_profile_dropdown', ['class' => 'btn btn-outline-primary']) ?>
                    </li>
                <?php endif ?>
            </ul>
        </div>
    </div>
</nav>
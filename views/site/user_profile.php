<?php

use app\services\Navigation;
use app\models\ProfileForm;
use app\models\User;
use app\widgets\AdminActiveForm;
use yii\helpers\Html;

/** @var User $user */
/** @var ProfileForm $model */
/** @var array{current: int, lifetimeEarned: int, lifetimeRedeemed: int, tier: string} $loyalty */

$this->title = 'My Profile';
?>

<div class="row justify-content-center">
    <div class="col-12 col-xl-8">
        <?php if (Yii::$app->user->can('loyalty.view')) : ?>
            <section class="mb-4 card admin-panel">
                <div class="d-flex flex-wrap gap-2 card-header justify-content-between align-items-center">
                    <h2 class="mb-0 h5">Loyalty snapshot</h2>
                    <?= Html::a('My rewards', Navigation::url(Navigation::REWARDS), ['class' => 'btn btn-outline-primary btn-sm ms-auto']) ?>
                </div>
                <div class="card-body">
                    <div class="row g-3 text-center">
                        <div class="col-6 col-md-3">
                            <p class="mb-1 text-body-secondary small">Current points</p>
                            <p class="mb-0 h4"><?= Yii::$app->formatter->asInteger($loyalty['current']) ?></p>
                        </div>
                        <div class="col-6 col-md-3">
                            <p class="mb-1 text-body-secondary small">Lifetime earned</p>
                            <p class="mb-0 h4"><?= Yii::$app->formatter->asInteger($loyalty['lifetimeEarned']) ?></p>
                        </div>
                        <div class="col-6 col-md-3">
                            <p class="mb-1 text-body-secondary small">Lifetime redeemed</p>
                            <p class="mb-0 h4"><?= Yii::$app->formatter->asInteger($loyalty['lifetimeRedeemed']) ?></p>
                        </div>
                        <div class="col-6 col-md-3">
                            <p class="mb-1 text-body-secondary small">Tier</p>
                            <?= $this->render('../shared/_loyalty_badge', ['tier' => $loyalty['tier']]) ?>
                        </div>
                    </div>
                </div>
            </section>
        <?php endif; ?>

        <div class="card">
            <div class="card-header">
                <h2 class="mb-0 card-title">Profile details</h2>
            </div>

            <div class="card-body">
                <dl class="row mb-4">
                    <dt class="col-sm-3">Photo</dt>
                    <dd class="col-sm-9">
                        <?php if ($user->getImageUrl() !== null) : ?>
                            <?= Html::img($user->getImageUrl(), ['alt' => 'Profile photo', 'class' => 'rounded-circle object-fit-cover', 'width' => 72, 'height' => 72, 'loading' => 'lazy']) ?>
                        <?php else : ?>
                            <span class="text-body-secondary">No photo</span>
                        <?php endif; ?>
                    </dd>

                    <dt class="col-sm-3">Full Name</dt>
                    <dd class="col-sm-9"><?= Html::encode($user->full_name) ?></dd>

                    <dt class="col-sm-3">Username</dt>
                    <dd class="col-sm-9"><?= Html::encode($user->username) ?></dd>

                    <dt class="col-sm-3">Email</dt>
                    <dd class="col-sm-9"><?= Html::encode($user->email) ?></dd>

                </dl>

                <?php $form = AdminActiveForm::begin(['id' => 'profile-form', 'options' => ['enctype' => 'multipart/form-data']]); ?>

                <?= $form->field($model, 'imageFile')->fileInput(['accept' => 'image/png,image/jpeg,image/webp,image/gif,image/avif']) ?>

                <?= $form->field($model, 'fullName')->textInput(['maxlength' => true]) ?>

                <?= $form->field($model, 'username')->textInput(['maxlength' => true]) ?>

                <?= $form->field($model, 'email')->textInput(['maxlength' => true]) ?>


                <?= Html::submitButton('Save profile', ['class' => 'btn btn-primary']) ?>

                <?php AdminActiveForm::end(); ?>
            </div>
        </div>

        <div class="mt-4 card">
            <div class="card-header">
                <h2 class="mb-0 card-title">Account actions</h2>
            </div>

            <div class="d-flex flex-wrap gap-2 card-body">
                <?= Html::a('Change password', Navigation::url(Navigation::CHANGE_PASSWORD), ['class' => 'btn btn-primary']) ?>

                <?= Html::a('Deactivate account', Navigation::url(Navigation::DEACTIVATE), ['class' => 'btn btn-outline-danger']) ?>

                <?= Html::beginForm(Navigation::url(Navigation::LOGOUT), 'POST', ['class' => 'd-inline']) ?>
                <?= Html::submitButton('Logout', ['class' => 'btn btn-outline-secondary']) ?>
                <?= Html::endForm() ?>
            </div>
        </div>
    </div>
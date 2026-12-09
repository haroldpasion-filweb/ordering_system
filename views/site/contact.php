<?php

/** @var yii\web\View $this */
/** @var yii\bootstrap5\ActiveForm $form */
/** @var app\models\ContactForm $model */

use yii\bootstrap5\ActiveForm;
use yii\bootstrap5\Html;
use yii\captcha\Captcha;
use yii\mail\BaseMailer;

$this->title = 'Contact Cafébara';
$this->params['meta_description'] = 'Contact Cafébara with questions about the menu, your account, or an order.';
$this->params['meta_keywords'] = 'Cafébara, contact, order help, cafe';
$labelOptions = ['class' => 'form-label fw-semibold'];
?>

<div class="container py-4 site-contact">
    <section class="p-4 p-lg-5 mb-4 cafebara-contact-hero">
        <div class="row g-4 align-items-center">
            <div class="col-lg-8">
                <p class="mb-2 cafebara-dashboard-kicker">We are here to help</p>
                <h1 class="mb-2 fw-bold display-6">Contact Cafébara</h1>
                <p class="mb-0 lead">
                    Send a note about the menu, your account, or an order.
                </p>
            </div>
            <div class="col-lg-4 text-center">
                <?= Html::img(Yii::getAlias('@web/Cafebara_logo.png'), [
                    'class' => 'cafebara-about-logo mb-3',
                    'alt' => 'Cafébara capybara mascot',
                ]) ?>
            </div>
        </div>
    </section>

    <?php if (Yii::$app->session->hasFlash('success')) : ?>
        <section class="p-4 p-lg-5 text-center cafebara-contact-form-card" role="status">
            <?= Html::img(Yii::getAlias('@web/Cafebara_logo.png'), [
                'class' => 'cafebara-about-logo mb-3',
                'alt' => '',
            ]) ?>
            <h2 class="fw-bold h3">Thanks for reaching out</h2>
            <p class="mb-4 text-body-secondary">
                Your message has been received.
            </p>
            <?php if (
                YII_DEBUG
                && Yii::$app->mailer instanceof BaseMailer
                && Yii::$app->mailer->useFileTransport
            ) : ?>
                <p class="mb-4 text-body-secondary small">
                    Development mode: the email was saved under
                    <code><?= Html::encode(Yii::getAlias(Yii::$app->mailer->fileTransportPath)) ?></code>.
                </p>
            <?php endif; ?>
            <?= Html::a('Send another message', ['contact'], ['class' => 'btn btn-primary']) ?>
        </section>
    <?php else : ?>
        <div class="row g-4 align-items-stretch">
            <div class="col-12 col-lg-4">
                <aside class="cafebara-contact-aside">
                    <!-- <?= Html::img(Yii::getAlias('@web/Cafebara_logo.png'), [
                                'class' => 'cafebara-about-logo mb-4',
                                'alt' => '',
                            ]) ?> -->
                    <h2 class="fw-bold h4">How can we help?</h2>
                    <p class="text-body-secondary">
                        A little context helps us understand what you need.
                    </p>
                    <ul class="mb-0 list-unstyled">
                        <li class="d-flex gap-3">
                            <i class="text-primary bi bi-receipt" aria-hidden="true"></i>
                            <span>
                                <strong class="d-block">Order question</strong>
                                <span class="text-body-secondary small">
                                    Include the order number shown on your order page.
                                </span>
                            </span>
                        </li>
                        <li class="d-flex gap-3">
                            <i class="text-primary bi bi-person-circle" aria-hidden="true"></i>
                            <span>
                                <strong class="d-block">Account question</strong>
                                <span class="text-body-secondary small">
                                    Tell us the username associated with your account.
                                </span>
                            </span>
                        </li>
                        <li class="d-flex gap-3">
                            <i class="text-primary bi bi-chat-dots" aria-hidden="true"></i>
                            <span>
                                <strong class="d-block">Something else</strong>
                                <span class="text-body-secondary small">
                                    Choose a clear subject and describe what happened.
                                </span>
                            </span>
                        </li>
                    </ul>
                </aside>
            </div>

            <div class="col-12 col-lg-8">
                <section class="p-4 p-lg-5 cafebara-contact-form-card">
                    <h2 class="mb-1 fw-bold h4">Send us a message</h2>
                    <p class="mb-4 text-body-secondary">
                        Complete the form below and we will review your message.
                    </p>

                    <?php $form = ActiveForm::begin(['id' => 'contact-form']); ?>
                    <div class="row g-3">
                        <div class="col-sm-6">
                            <?= $form->field($model, 'name')->textInput([
                                'placeholder' => 'Your name',
                                'autocomplete' => 'name',
                            ])->label('Name', $labelOptions) ?>
                        </div>
                        <div class="col-sm-6">
                            <?= $form->field($model, 'email')->input('email', [
                                'placeholder' => 'you@example.com',
                                'autocomplete' => 'email',
                            ])->label('Email', $labelOptions) ?>
                        </div>
                        <div class="col-12">
                            <?= $form->field($model, 'subject')->textInput([
                                'placeholder' => 'What is this about?',
                            ])->label('Subject', $labelOptions) ?>
                        </div>
                        <div class="col-12">
                            <?= $form->field($model, 'body')->textarea([
                                'rows' => 6,
                                'placeholder' => 'Share the details that will help us understand your question.',
                            ])->label('Message', $labelOptions) ?>
                        </div>
                        <div class="col-12 d-flex flex-wrap gap-3 align-items-end">
                            <?= $form->field($model, 'verifyCode', [
                                'options' => ['class' => 'mb-0'],
                            ])->widget(Captcha::class, [
                                'template' => '<div class="d-flex align-items-center gap-2">{image}{input}</div>',
                            ])->label('Verification code', $labelOptions) ?>
                            <?= Html::submitButton('Send message', [
                                'class' => 'btn btn-primary ms-auto',
                                'name' => 'contact-button',
                            ]) ?>
                        </div>
                    </div>
                    <?php ActiveForm::end(); ?>
                </section>
            </div>
        </div>
    <?php endif; ?>
</div>
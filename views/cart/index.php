<?php

use app\services\Navigation;
use app\models\Product;
use app\services\ShoppingCart;
use app\widgets\ToolTip;
use yii\helpers\Html;

/** @var array{lines: list<array{product: Product, quantity: int, subtotal: string}>, total: string, count: int} $summary */

$canViewProduct = Yii::$app->user->can("product.view");

$this->title = 'Shopping cart';
?>

<section class="shopping-cart-page" data-cart-page>
    <div class="d-flex flex-wrap gap-3 mb-4 justify-content-between align-items-center">
        <div>
            <p class="mb-1 text-uppercase fw-semibold text-body-secondary small">Your selection</p>
            <h1 class="mb-0 h3"><?= Html::encode($this->title) ?></h1>
        </div>
        <?php if (Yii::$app->user->can('product.index')) : ?>
            <?= Html::a('Continue shopping', Navigation::url(Navigation::PRODUCT_INDEX), ['class' => 'btn btn-primary']) ?>
        <?php endif; ?>
    </div>
    <div class="mb-3" data-cart-page-feedback role="status" aria-live="polite" hidden></div>

    <div class="card bg-transparent admin-panel cafebara-empty-state" data-cart-page-empty <?= $summary['lines'] === [] ? '' : 'hidden' ?>>
        <div class="py-5 card-body text-center">
            <span class="cafebara-empty-icon" aria-hidden="true"><i class="bi bi-cup-hot"></i></span>
            <h2 class="mt-3 h5">Your cart is waiting for its first drink.</h2>
            <p class="mb-3 text-body-secondary">Browse our menu to get started.</p>
            <?= Html::a('Browse Menu', Navigation::url(Navigation::PRODUCT_INDEX), ['class' => 'btn btn-primary']) ?>
        </div>
    </div>
    <div data-cart-page-filled <?= $summary['lines'] === [] ? 'hidden' : '' ?>>
        <div class="row g-4">
            <div class="col-12 col-lg-8 p-3 card bg-transparent admin-panel cart-items-panel">
                <?php foreach ($summary['lines'] as $line): ?>
                    <?php $product = $line['product']; ?>
                    <article class="mb-3 card bg-transparent admin-panel" data-cart-item="<?= (int) $product->id ?>">
                        <div class="card-body">
                            <div class="d-flex flex-wrap gap-3 align-items-center">
                                <?php if ($product->getImageUrl() !== null) : ?>
                                    <?php $image = Html::img($product->getImageUrl(), [
                                        'class' => 'cart-item-image',
                                        'alt' => $product->name,
                                        'loading' => 'lazy',
                                    ]) ?>
                                    <div class="cart-item-media">
                                        <?php if ($canViewProduct) : ?>
                                            <?= Html::a($image, Navigation::url(Navigation::PRODUCT_VIEW, ['id' => $product->id])) ?>
                                            <div class="cart-item-overlay" aria-hidden="true">
                                                <i class="bi bi-zoom-in cart-item-overlay-icon"></i>
                                                <span class="cart-item-overlay-label">View</span>
                                            </div>
                                        <?php else : ?>
                                            <?= $image ?>
                                        <?php endif; ?>
                                    </div>
                                <?php else : ?>
                                    <div class="cart-item-placeholder" aria-hidden="true">
                                        <i class="bi bi-cup-hot"></i>
                                    </div>
                                <?php endif; ?>
                                <div class="flex-grow-1">
                                    <h2 class="mb-1 h5"><?= Html::encode($product->name) ?></h2>
                                    <?php if (($line['options_label'] ?? '') !== '') : ?>
                                        <p class="mb-1 small text-body-secondary"><?= Html::encode($line['options_label']) ?></p>
                                    <?php endif; ?>
                                    <p class="mb-1 text-body-secondary">
                                        <?= Html::encode($product->categoryRecord?->name ?? 'Cafébara menu') ?>
                                    </p>
                                    <strong><?= Yii::$app->formatter->asCurrency($line['unit_price'] ?? $product->price) ?> each</strong>
                                </div>
                                <?php if (Yii::$app->user->can('cart.update')) : ?>
                                    <?= Html::beginForm(Navigation::url(Navigation::CART_UPDATE_QUANTITY, ['id' => $product->id]), 'POST', [
                                        'class' => 'd-flex align-items-end gap-2',
                                        'data-cart-ajax' => '1',
                                        'data-cart-page' => '1',
                                    ]) ?>
                                    <?= Html::hiddenInput('_cartPage', '1') ?>
                                    <?= Html::input('number', 'quantity', $line['quantity'], [
                                        'class' => 'form-control order-quantity-input',
                                        'data-cart-quantity' => '',
                                        'min' => 0,
                                        'max' => ShoppingCart::MAX_QUANTITY,
                                        'step' => 1,
                                        'aria-label' => 'Quantity of ' . $product->name,
                                    ]) ?>
                                    <?= Html::submitButton('Update', ['class' => 'btn btn-primary']) ?>
                                    <?= Html::endForm() ?>
                                <?php endif; ?>
                                <div class="text-end">
                                    <span class="d-block text-body-secondary small">Subtotal</span>
                                    <strong data-cart-subtotal><?= Yii::$app->formatter->asCurrency($line['subtotal']) ?></strong>
                                </div>
                                <?php if (Yii::$app->user->can('cart.remove')) : ?>
                                    <?= Html::beginForm(Navigation::url(Navigation::CART_REMOVE, ['id' => $product->id]), 'POST', [
                                        'class' => 'ms-lg-2',
                                        'data-cart-ajax' => '1',
                                        'data-cart-page' => '1',
                                    ]) ?>
                                    <?= Html::hiddenInput('_cartPage', '1') ?>
                                    <?= Html::submitButton('Remove', [
                                        'class' => 'btn btn-sm btn-outline-danger',
                                        'aria-label' => 'Remove ' . $product->name,
                                    ]) ?>
                                    <?= Html::endForm() ?>
                                <?php endif; ?>
                            </div>
                        </div>
                    </article>
                <?php endforeach; ?>
            </div>
            <div class="col-12 col-lg-4">
                <section class="card bg-transparent admin-panel">
                    <div class="card-body">
                        <h2 class="h5">Order summary</h2>
                        <div class="d-flex my-3 justify-content-between">
                            <span>Items</span>
                            <strong data-cart-page-count><?= Html::encode((string) $summary['count']) ?></strong>
                        </div>
                        <div class="d-flex pt-3 mb-4 justify-content-between border-top">
                            <span>Total</span>
                            <strong data-cart-page-total><?= Yii::$app->formatter->asCurrency($summary['total']) ?></strong>
                        </div>
                        <div class="d-grid gap-2">
                            <?php if (Yii::$app->user->can('cart.remove')) : ?>
                                <?= Html::beginForm(Navigation::url(Navigation::CART_CLEAR), 'POST', [
                                    'data-cart-ajax' => '1',
                                    'data-cart-page' => '1',
                                ]) ?>
                                <?= Html::hiddenInput('_cartPage', '1') ?>
                                <?= Html::submitButton('Clear cart', [
                                    'class' => 'btn btn-outline-danger',
                                    'data-confirm-modal' => 'Remove every item from your cart?',
                                    'data-confirm-button' => 'Clear cart',
                                ]) ?>
                                <?= Html::endForm() ?>
                            <?php endif; ?>
                            <?php if (Yii::$app->user->can('cart.checkout')) : ?>
                                <?= Html::a('Continue to checkout', Navigation::url(Navigation::CART_CHECKOUT), [
                                    'class' => 'btn btn-primary w-100',
                                ]) ?>
                            <?php endif; ?>
                        </div>
                    </div>
                </section>
            </div>
        </div>
    </div>
</section>
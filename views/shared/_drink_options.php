<?php

use app\models\Product;
use app\services\ProductOptions;
use yii\helpers\Html;

/** @var Product $product */

$groups = ProductOptions::catalog($product);
if ($groups === null) {
    return;
}
$formatter = Yii::$app->formatter;
?>
<details class="mb-3 drink-options" data-drink-options data-base-price="<?= Html::encode((string) $product->price) ?>">
    <summary class="fw-semibold drink-options-toggle small">Customize</summary>
    <?php foreach ($groups as $group) : ?>
        <fieldset class="mt-2 drink-options-group">
            <legend class="mb-1 text-body-secondary small"><?= Html::encode($group['label']) ?></legend>
            <div class="d-flex flex-wrap gap-1">
                <?php foreach ($group['choices'] as $choice) : ?>
                    <?php
                    $multiple = $group['multiple'];
                    $selected = $multiple
                        ? in_array($choice['value'], $group['default'], true)
                        : $choice['value'] === $group['default'];
                    $id = sprintf('opt-%d-%s-%s', $product->id, $group['key'], $choice['value']);
                    ?>
                    <input
                        type="<?= $multiple ? 'checkbox' : 'radio' ?>"
                        class="btn-check"
                        id="<?= Html::encode($id) ?>"
                        name="options[<?= Html::encode($group['key']) ?>]<?= $multiple ? '[]' : '' ?>"
                        value="<?= Html::encode($choice['value']) ?>"
                        data-price="<?= Html::encode($choice['price']) ?>"
                        <?= $selected ? 'checked' : '' ?>>
                    <label class="btn btn-sm btn-outline-secondary" for="<?= Html::encode($id) ?>">
                        <?= Html::encode($choice['label']) ?>
                        <?php if ((float) $choice['price'] !== 0.0) : ?>
                            <span class="small"><?= (float) $choice['price'] > 0 ? '+' : '' ?><?= Html::encode($formatter->asCurrency($choice['price'])) ?></span>
                        <?php endif; ?>
                    </label>
                <?php endforeach; ?>
            </div>
        </fieldset>
    <?php endforeach; ?>
    <p class="mt-2 mb-0 fw-semibold">Your price: <span data-drink-total><?= Html::encode($formatter->asCurrency($product->price)) ?></span></p>
</details>
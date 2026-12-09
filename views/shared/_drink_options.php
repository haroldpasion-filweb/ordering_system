<?php

use app\models\Product;
use app\services\DrinkOptions;
use yii\helpers\Html;

/** @var Product $product */

$groups = DrinkOptions::catalog($product);
if ($groups === null) {
    return;
}
$formatter = Yii::$app->formatter;
?>
<details class="drink-options mt-3" data-drink-options data-base-price="<?= Html::encode((string) $product->price) ?>">
    <summary class="drink-options-toggle small fw-semibold">Customize your drink</summary>
    <?php foreach ($groups as $group) : ?>
        <fieldset class="drink-options-group mt-2">
            <legend class="small text-body-secondary mb-1"><?= Html::encode($group['label']) ?></legend>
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

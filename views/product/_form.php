<?php

use app\services\Navigation;
use app\models\Product;
use app\widgets\AdminActiveForm;
use yii\helpers\Html;

/** @var Product $model */
/** @var array<int, string> $categories */
/** @var array<int, string> $inventoryItems */
/** @var list<array{inventory_id: mixed, quantity_required: mixed}> $ingredientRows */

$initialImageUrl = $model->getImageUrl();
$cancelRoute = Yii::$app->user->can('product.index')
    ? Navigation::url(Navigation::PRODUCT_INDEX)
    : Navigation::url(Navigation::DASHBOARD);
$this->registerJs(<<<'JS'
(() => {
    const input = document.getElementById('product-image-upload');
    const preview = document.querySelector('[data-product-image-preview]');
    const placeholder = document.querySelector('[data-product-image-placeholder]');
    if (!input || !preview || !placeholder) {
        return;
    }

    let previewUrl = null;
    input.addEventListener('change', () => {
        if (previewUrl) {
            URL.revokeObjectURL(previewUrl);
            previewUrl = null;
        }

        const [file] = input.files || [];
        if (!file) {
            preview.classList.toggle('d-none', preview.dataset.hasImage !== 'true');
            placeholder.classList.toggle('d-none', preview.dataset.hasImage === 'true');
            return;
        }

        previewUrl = URL.createObjectURL(file);
        preview.src = previewUrl;
        preview.classList.remove('d-none');
        placeholder.classList.add('d-none');
    });
})();
JS);

$this->registerJs(<<<'JS'
(() => {
    const featured = document.getElementById('product-is_featured');
    const special = document.getElementById('product-is_special');
    if (!featured || !special) {
        return;
    }

    const sync = (active, other) => {
        other.disabled = active.checked;
        if (active.checked) {
            other.checked = false;
        }
    };

    sync(featured, special);
    sync(special, featured);
    featured.addEventListener('change', () => sync(featured, special));
    special.addEventListener('change', () => sync(special, featured));
})();
JS);

$categoryQuickCreateUrl = Yii::$app->user->can('category.create') ? Navigation::url(Navigation::CATEGORY_QUICK_CREATE) : '';
$inventoryQuickCreateUrl = Yii::$app->user->can('inventory.create') ? Navigation::url(Navigation::INVENTORY_QUICK_CREATE) : '';
$csrfParam = Yii::$app->request->csrfParam;
$csrfToken = Yii::$app->request->getCsrfToken();
$this->registerJs(
    "window.cafebaraQuickCreate = " . json_encode([
        'categoryUrl' => $categoryQuickCreateUrl,
        'inventoryUrl' => $inventoryQuickCreateUrl,
        'csrfParam' => $csrfParam,
        'csrfToken' => $csrfToken,
    ], JSON_UNESCAPED_SLASHES) . ';',
    \yii\web\View::POS_HEAD
);

$this->registerJs(<<<'JS'
(() => {
    const cfg = window.cafebaraQuickCreate || {};
    const openButtons = () => document.querySelectorAll('[data-quick-open]');

    function showError(kind, message) {
        const box = document.querySelector('[data-quick-error="' + kind + '"]');
        if (!box) return;
        box.textContent = message || 'Could not save.';
        box.classList.toggle('d-none', !message);
    }

    async function post(url, data) {
        const body = new URLSearchParams();
        body.set(cfg.csrfParam || '_csrf', cfg.csrfToken || '');
        Object.keys(data).forEach((key) => body.set(key, data[key]));
        const res = await fetch(url, {
            method: 'POST',
            headers: { 'X-Requested-With': 'XMLHttpRequest', 'Accept': 'application/json' },
            body,
        });
        const json = await res.json().catch(() => ({}));
        if (!res.ok || !json.success) {
            const errors = json.errors ? Object.values(json.errors).join(' ') : 'Could not save.';
            throw new Error(errors);
        }
        return json;
    }

    function selectAndMark(select, id) {
        if (!select) return;
        select.value = String(id);
        select.dispatchEvent(new Event('change', { bubbles: true }));
    }

    document.addEventListener('click', async (event) => {
        const open = event.target.closest('[data-quick-open]');
        if (open) {
            const kind = open.getAttribute('data-quick-open');
            showError(kind, '');
            const modalEl = document.getElementById(kind === 'category' ? 'quickCategoryModal' : 'quickInventoryModal');
            if (modalEl && window.bootstrap) window.bootstrap.Modal.getOrCreateInstance(modalEl).show();
            return;
        }

        const save = event.target.closest('[data-quick-save]');
        if (!save) return;
        const kind = save.getAttribute('data-quick-save');
        save.disabled = true;
        showError(kind, '');
        try {
            if (kind === 'category') {
                const name = document.getElementById('quick-category-name').value.trim();
                const description = document.getElementById('quick-category-description').value.trim();
                const json = await post(cfg.categoryUrl, { 'Category[name]': name, 'Category[description]': description, 'Category[status]': '10' });
                const select = document.getElementById('product-category_id');
                if (select && !Array.from(select.options).some((o) => o.value === String(json.id))) {
                    select.add(new Option(json.name, String(json.id)));
                }
                selectAndMark(select, json.id);
                document.getElementById('quick-category-name').value = '';
                document.getElementById('quick-category-description').value = '';
                window.bootstrap.Modal.getOrCreateInstance(document.getElementById('quickCategoryModal')).hide();
            } else if (kind === 'inventory') {
                const name = document.getElementById('quick-inventory-name').value.trim();
                const unit = document.getElementById('quick-inventory-unit').value.trim();
                const current = document.getElementById('quick-inventory-stock').value;
                const minimum = document.getElementById('quick-inventory-min').value;
                const json = await post(cfg.inventoryUrl, {
                    'Inventory[name]': name,
                    'Inventory[unit]': unit,
                    'Inventory[current_stock]': current,
                    'Inventory[minimum_stock]': minimum,
                    'Inventory[status]': '10',
                });
                document.querySelectorAll('select[name$="[inventory_id]"]').forEach((select) => {
                    if (!Array.from(select.options).some((o) => o.value === String(json.id))) {
                        select.add(new Option(json.name, String(json.id)));
                    }
                });
                const tpl = document.getElementById('ingredient-row-template');
                if (tpl) {
                    const tmp = document.createElement('div');
                    tmp.innerHTML = tpl.innerHTML;
                    tmp.querySelectorAll('select[name$="[inventory_id]"]').forEach((select) => {
                        if (!Array.from(select.options).some((o) => o.value === String(json.id))) {
                            select.add(new Option(json.name, String(json.id)));
                        }
                    });
                    tpl.innerHTML = tmp.innerHTML;
                }
                const empty = Array.from(document.querySelectorAll('select[name$="[inventory_id]"]')).find((s) => !s.value);
                if (empty) selectAndMark(empty, json.id);
                document.querySelectorAll('[data-add-ingredient]').forEach((button) => { button.disabled = false; });
                document.getElementById('quick-inventory-name').value = '';
                document.getElementById('quick-inventory-unit').value = '';
                document.getElementById('quick-inventory-stock').value = '0';
                document.getElementById('quick-inventory-min').value = '0';
                window.bootstrap.Modal.getOrCreateInstance(document.getElementById('quickInventoryModal')).hide();
            }
        } catch (err) {
            showError(kind, err.message || 'Could not save.');
        } finally {
            save.disabled = false;
        }
    });
})();
JS);

$form = AdminActiveForm::begin([
    'options' => [
        'class' => 'product-editor-form',
        'enctype' => 'multipart/form-data',
    ],
]);
?>

<div class="row g-4 align-items-start">
    <div class="col-12 col-xl-8">
        <section class="card h-100 admin-panel product-editor-card">
            <div class="card-header">
                <p class="mb-1 text-uppercase fw-semibold text-body-secondary small">Menu listing</p>
                <h2 class="mb-0 h5">Product details</h2>
            </div>
            <div class="p-4 card-body">
                <?= $form->field($model, 'name')->textInput([
                    'maxlength' => true,
                    'placeholder' => 'e.g. Cafébara House Latte',
                ]) ?>

                <div class="row g-3">
                    <div class="col-12 col-md-6">
                        <?php $catField = $form->field($model, 'category_id'); ?>
                        <?php $catField->template = "{label}
<div class=\"d-flex gap-2 align-items-start\">{input}" . (Yii::$app->user->can('category.create') ? "<button type=\"button\" class=\"btn btn-outline-primary product-quick-add\" data-quick-open=\"category\" aria-label=\"Create new category\" title=\"Create new category\"><i class=\"bi bi-plus-lg\" aria-hidden=\"true\"></i></button>" : "") . "</div>
{hint}
{error}"; ?>
                        <?= $catField->dropDownList($categories, [
                            'prompt' => 'Select a category',
                            'id' => 'product-category_id',
                        ]) ?>
                    </div>
                    <div class="col-12 col-md-6">
                        <?= $form->field($model, 'price')->input('number', [
                            'step' => '0.01',
                            'min' => '0',
                            'placeholder' => '0.00',
                            'inputmode' => 'decimal',
                        ]) ?>
                    </div>
                </div>

                <?= $form->field($model, 'description')->textarea([
                    'rows' => 6,
                    'placeholder' => 'Describe the ingredients, flavor, or serving details.',
                ]) ?>
            </div>
        </section>
    </div>

    <div class="col-12 col-xl-4">
        <section class="card admin-panel product-editor-card">
            <div class="card-header">
                <p class="mb-1 text-uppercase fw-semibold text-body-secondary small">Presentation</p>
                <h2 class="mb-0 h5">Photo and availability</h2>
            </div>
            <div class="p-4 card-body">
                <div class="mb-3 product-editor-preview">
                    <?= Html::tag('img', '', array_merge([
                        'class' => 'product-editor-preview-image' . ($initialImageUrl === null ? ' d-none' : ''),
                        'alt' => 'Product image preview',
                        'data-product-image-preview' => 'true',
                        'data-has-image' => $initialImageUrl === null ? 'false' : 'true',
                    ], $initialImageUrl === null ? [] : ['src' => $initialImageUrl])) ?>
                    <div
                        class="product-editor-preview-placeholder<?= $initialImageUrl === null ? '' : ' d-none' ?>"
                        data-product-image-placeholder>
                        <i class="bi bi-image" aria-hidden="true"></i>
                        <span>Product photo preview</span>
                    </div>
                </div>

                <?= $form->field($model, 'imageFile')->fileInput([
                    'id' => 'product-image-upload',
                    'accept' => 'image/png,image/jpeg,image/webp',
                ])->hint('PNG, JPG, or WebP. Maximum size: 3 MB.') ?>

                <?= $form->field($model, 'status')->dropDownList([
                    Product::STATUS_ACTIVE => 'Available in menu',
                    Product::STATUS_ARCHIVED => 'Archived',
                ]) ?>

                <?= $form->field($model, 'is_featured')->checkbox([
                    'label' => 'Feature this product',
                    'labelOptions' => ['class' => 'form-check-label fw-semibold'],
                    'class' => 'form-check-input',
                ]) ?>

                <?= $form->field($model, 'is_special')->checkbox([
                    'label' => 'Mark as today’s special',
                    'labelOptions' => ['class' => 'form-check-label fw-semibold'],
                    'class' => 'form-check-input',
                ]) ?>
            </div>
        </section>
    </div>
</div>

<?= $this->render('_ingredients', [
    'model' => $model,
    'inventoryItems' => $inventoryItems,
    'ingredientRows' => $ingredientRows,
]) ?>

<?= $this->render('_options', [
    'model' => $model,
    'inventoryItems' => $inventoryItems,
]) ?>

<div class="d-flex flex-wrap gap-2 mt-4 justify-content-end">
    <?= Html::a('Cancel', $cancelRoute, ['class' => 'btn btn-outline-secondary']) ?>
    <?= Html::submitButton('Save product', ['class' => 'btn btn-primary px-4']) ?>
</div>

<?php AdminActiveForm::end(); ?>

<?php if (Yii::$app->user->can('category.create')) : ?>
<div class="modal fade" id="quickCategoryModal" tabindex="-1" aria-labelledby="quickCategoryModalLabel" aria-hidden="true">
  <div class="modal-dialog modal-dialog-centered">
    <div class="modal-content">
      <div class="modal-header">
        <h2 class="modal-title fs-5" id="quickCategoryModalLabel">Create category</h2>
        <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
      </div>
      <div class="modal-body">
        <div class="alert alert-danger d-none" data-quick-error="category"></div>
        <div class="mb-3">
          <label class="form-label" for="quick-category-name">Name <span class="text-danger">*</span></label>
          <input type="text" class="form-control" id="quick-category-name" maxlength="150" required>
        </div>
        <div class="mb-0">
          <label class="form-label" for="quick-category-description">Description</label>
          <textarea class="form-control" id="quick-category-description" rows="3"></textarea>
        </div>
      </div>
      <div class="modal-footer">
        <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Cancel</button>
        <button type="button" class="btn btn-primary" data-quick-save="category">Save category</button>
      </div>
    </div>
  </div>
</div>
<?php endif; ?>

<?php if (Yii::$app->user->can('inventory.create')) : ?>
<div class="modal fade" id="quickInventoryModal" tabindex="-1" aria-labelledby="quickInventoryModalLabel" aria-hidden="true">
  <div class="modal-dialog modal-dialog-centered">
    <div class="modal-content">
      <div class="modal-header">
        <h2 class="modal-title fs-5" id="quickInventoryModalLabel">Create inventory item</h2>
        <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
      </div>
      <div class="modal-body">
        <p class="text-body-secondary small mb-3">Add the ingredient/stock item now, then select it in the recipe.</p>
        <div class="alert alert-danger d-none" data-quick-error="inventory"></div>
        <div class="mb-3">
          <label class="form-label" for="quick-inventory-name">Item name <span class="text-danger">*</span></label>
          <input type="text" class="form-control" id="quick-inventory-name" maxlength="255" required>
        </div>
        <div class="mb-3">
          <label class="form-label" for="quick-inventory-unit">Unit <span class="text-danger">*</span></label>
          <input type="text" class="form-control" id="quick-inventory-unit" maxlength="50" placeholder="Liter, piece, cup...">
        </div>
        <div class="row g-3">
          <div class="col-6">
            <label class="form-label" for="quick-inventory-stock">Current stock</label>
            <input type="number" class="form-control" id="quick-inventory-stock" min="0" value="0">
          </div>
          <div class="col-6">
            <label class="form-label" for="quick-inventory-min">Minimum stock</label>
            <input type="number" class="form-control" id="quick-inventory-min" min="0" value="0">
          </div>
        </div>
      </div>
      <div class="modal-footer">
        <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Cancel</button>
        <button type="button" class="btn btn-primary" data-quick-save="inventory">Save item</button>
      </div>
    </div>
  </div>
</div>
<?php endif; ?>


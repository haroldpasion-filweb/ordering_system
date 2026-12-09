<?php

use app\models\Product;
use app\services\ProductOptionService;
use yii\helpers\Html;
use yii\helpers\Json;

/** @var Product $model */
/** @var array<int, string> $inventoryItems */

$rows = ProductOptionService::rows($model, Yii::$app->request->post('option_groups'));
$data = [
    'groups' => $rows,
    'inventory' => $inventoryItems,
];
$this->registerJs(<<<'JS'
(() => {
    const root = document.querySelector('[data-option-editor]');
    const dataNode = document.getElementById('option-editor-data');
    if (!root || !dataNode) {
        return;
    }
    const data = JSON.parse(dataNode.textContent);
    const list = root.querySelector('[data-option-groups]');
    const empty = root.querySelector('[data-option-empty]');
    let groupIndex = 0;

    const presets = {
        size: { name: 'Size', multiple: false, choices: [['Small', -10, 0], ['Medium', 0, 1], ['Large', 20, 0]] },
        temperature: { name: 'Temperature', multiple: false, choices: [['Hot', 0, 1], ['Iced', 0, 0]] },
        sweetness: { name: 'Sweetness', multiple: false, choices: [['No sugar', 0, 0], ['50%', 0, 0], ['100%', 0, 1]] },
        addons: { name: 'Add-ons', multiple: true, choices: [['Extra shot', 25, 0], ['Whipped cream', 15, 0]] },
    };

    const el = (tag, attrs = {}, ...children) => {
        const node = document.createElement(tag);
        Object.entries(attrs).forEach(([key, value]) => {
            if (value === false || value === null || value === undefined) {
                return;
            }
            node.setAttribute(key, value === true ? '' : String(value));
        });
        children.forEach((child) => node.append(child));
        return node;
    };

    const field = (labelText, input, extraClass = '') => {
        const id = input.id;
        const label = el('label', { for: id, class: 'form-label small mb-1' }, labelText);
        return el('div', { class: extraClass }, label, input);
    };

    const choiceRow = (gi, ci, choice) => {
        const base = `option_groups[${gi}][choices][${ci}]`;
        const uid = `opt-${gi}-${ci}`;
        const select = el('select', { id: `${uid}-stock`, name: `${base}[stock_item]`, class: 'form-select form-select-sm' },
            el('option', { value: '' }, 'No inventory'));
        Object.entries(data.inventory).forEach(([id, label]) => {
            const option = el('option', { value: id }, label);
            if (String(choice.stock_item ?? '') === id) {
                option.selected = true;
            }
            select.append(option);
        });
        const row = el('div', { class: 'row g-2 align-items-end border-top pt-2 mt-2', 'data-option-choice': true },
            el('input', { type: 'hidden', name: `${base}[id]`, value: choice.id ?? '' }),
            field('Choice', el('input', { id: `${uid}-name`, name: `${base}[name]`, class: 'form-control form-control-sm', maxlength: 60, value: choice.name ?? '', placeholder: 'e.g. Large' }), 'col-6 col-md-3'),
            field('Price change (₱)', el('input', { id: `${uid}-price`, name: `${base}[price_delta]`, type: 'number', step: '0.01', class: 'form-control form-control-sm', value: choice.price_delta ?? 0 }), 'col-6 col-md-2'),
            field('Uses inventory', select, 'col-12 col-md-3'),
            field('Amount per drink', el('input', { id: `${uid}-qty`, name: `${base}[stock_quantity]`, type: 'number', step: '1', class: 'form-control form-control-sm', value: choice.stock_quantity ?? '', placeholder: 'e.g. 60 or -30' }), 'col-6 col-md-2'),
            el('div', { class: 'col-6 col-md-2 d-flex align-items-center justify-content-between gap-2' },
                el('div', { class: 'form-check mb-0' },
                    el('input', { id: `${uid}-default`, type: 'checkbox', class: 'form-check-input', name: `${base}[is_default]`, value: '1', checked: Boolean(Number(choice.is_default ?? 0)) }),
                    el('label', { for: `${uid}-default`, class: 'form-check-label small' }, 'Default')),
                el('button', { type: 'button', class: 'btn btn-outline-danger btn-sm', 'data-remove-choice': true, 'aria-label': 'Remove choice' }, el('i', { class: 'bi bi-trash', 'aria-hidden': 'true' }))));
        return row;
    };

    let nextChoice = new WeakMap();
    const addChoice = (card, gi, choice = {}) => {
        const choices = card.querySelector('[data-option-choices]');
        const ci = nextChoice.get(card) ?? 0;
        nextChoice.set(card, ci + 1);
        choices.append(choiceRow(gi, ci, choice));
    };

    const addGroup = (group = {}) => {
        const gi = groupIndex++;
        const base = `option_groups[${gi}]`;
        const uid = `optgroup-${gi}`;
        const card = el('div', { class: 'border rounded p-3 mb-3', 'data-option-group': true },
            el('input', { type: 'hidden', name: `${base}[id]`, value: group.id ?? '' }),
            el('div', { class: 'row g-2 align-items-end' },
                field('Option name', el('input', { id: `${uid}-name`, name: `${base}[name]`, class: 'form-control', maxlength: 60, value: group.name ?? '', placeholder: 'e.g. Size, Sweetness, Add-ons' }), 'col-12 col-md-5'),
                el('div', { class: 'col-8 col-md-5' },
                    el('div', { class: 'form-check mb-1' },
                        el('input', { id: `${uid}-multi`, type: 'checkbox', class: 'form-check-input', name: `${base}[is_multiple]`, value: '1', checked: Boolean(Number(group.is_multiple ?? 0)) }),
                        el('label', { for: `${uid}-multi`, class: 'form-check-label' }, 'Customer can pick more than one'))),
                el('div', { class: 'col-4 col-md-2 text-end' },
                    el('button', { type: 'button', class: 'btn btn-outline-danger btn-sm', 'data-remove-group': true }, 'Remove'))),
            el('div', { 'data-option-choices': true }),
            el('button', { type: 'button', class: 'btn btn-outline-primary btn-sm mt-3', 'data-add-choice': true },
                el('i', { class: 'bi bi-plus-lg me-1', 'aria-hidden': 'true' }), 'Add choice'));
        list.append(card);
        (group.choices ?? []).forEach((choice) => addChoice(card, gi, choice));
        card.dataset.index = String(gi);
        refresh();
        return card;
    };

    const refresh = () => {
        empty.hidden = list.children.length > 0;
    };

    list.addEventListener('click', (event) => {
        const card = event.target.closest('[data-option-group]');
        if (!card) {
            return;
        }
        if (event.target.closest('[data-add-choice]')) {
            addChoice(card, Number(card.dataset.index));
        } else if (event.target.closest('[data-remove-choice]')) {
            event.target.closest('[data-option-choice]').remove();
        } else if (event.target.closest('[data-remove-group]')) {
            card.remove();
            refresh();
        }
    });

    root.querySelector('[data-add-group]').addEventListener('click', () => {
        const card = addGroup({});
        addChoice(card, Number(card.dataset.index));
        card.querySelector('input[name$="[name]"]').focus();
    });
    root.querySelectorAll('[data-option-preset]').forEach((button) => {
        button.addEventListener('click', () => {
            const preset = presets[button.dataset.optionPreset];
            addGroup({
                name: preset.name,
                is_multiple: preset.multiple ? 1 : 0,
                choices: preset.choices.map(([name, price, isDefault]) => ({ name, price_delta: price, is_default: isDefault })),
            });
        });
    });

    data.groups.forEach((group) => addGroup(group));
    refresh();
})();
JS);
?>
<section class="mt-4 card admin-panel" data-option-editor>
    <div class="card-header">
        <p class="mb-1 text-uppercase fw-semibold text-body-secondary small">Customization</p>
        <h2 class="mb-0 h5">Customer options</h2>
    </div>
    <div class="p-4 card-body">
        <p class="text-body-secondary small">
            Options belong to this product only. Add what customers can choose, such as size, temperature, sweetness or add-ons,
            and name the choices the way they appear on the menu. A product with no options is ordered as it is.
        </p>
        <ul class="text-body-secondary small">
            <li><strong>Price change</strong> is added to the product price (use a negative number for a discount).</li>
            <li><strong>Uses inventory</strong> takes stock when the order is completed, on top of the recipe above.
                Use a negative amount when a choice uses less than the recipe, for example Small: -30 ml milk.</li>
            <li><strong>Default</strong> is what the customer gets if they pick nothing.</li>
        </ul>

        <?= Html::hiddenInput('option_groups_submitted', '1') ?>
        <?= Html::error($model, 'optionGroups', ['class' => 'invalid-feedback d-block mb-3']) ?>

        <div data-option-groups></div>
        <p class="text-body-secondary" data-option-empty hidden>No options yet. This product is ordered as it is.</p>

        <div class="d-flex flex-wrap gap-2 mt-3">
            <button type="button" class="btn btn-primary" data-add-group>
                <i class="me-1 bi bi-plus-lg" aria-hidden="true"></i>Add option
            </button>
            <button type="button" class="btn btn-outline-secondary" data-option-preset="size">Start from: Size</button>
            <button type="button" class="btn btn-outline-secondary" data-option-preset="temperature">Temperature</button>
            <button type="button" class="btn btn-outline-secondary" data-option-preset="sweetness">Sweetness</button>
            <button type="button" class="btn btn-outline-secondary" data-option-preset="addons">Add-ons</button>
        </div>
        <p class="mt-2 mb-0 text-body-secondary small">Presets only fill in a starting list. Rename or change anything, then link choices to inventory.</p>

        <script type="application/json" id="option-editor-data"><?= Json::htmlEncode($data) ?></script>
    </div>
</section>

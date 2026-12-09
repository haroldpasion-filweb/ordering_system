<?php

declare(strict_types=1);

namespace app\services;

use app\models\Product;
use app\models\ProductOptionChoice;
use app\models\ProductOptionGroup;

/**
 * Saves the option groups and choices staff edit in the product form.
 *
 * Existing groups and choices keep their ids (the form posts them back), so customers who already
 * have a choice in their cart are not reset when the menu is edited. Anything missing from the
 * submission is removed.
 */
final class ProductOptionService
{
    /**
     * Rows for the form: the submitted rows when re-rendering after an error, else the saved ones.
     *
     * @return list<array{id: mixed, name: mixed, is_multiple: mixed, choices: list<array{id: mixed, name: mixed, price_delta: mixed, is_default: mixed, stock_item: mixed, stock_quantity: mixed}>}>
     */
    public static function rows(Product $product, mixed $posted = null): array
    {
        if (is_array($posted)) {
            $rows = [];
            foreach ($posted as $group) {
                if (!is_array($group)) {
                    continue;
                }
                $choices = [];
                foreach ((array) ($group['choices'] ?? []) as $choice) {
                    if (is_array($choice)) {
                        $choices[] = $choice + ['id' => '', 'name' => '', 'price_delta' => 0, 'is_default' => 0, 'stock_item' => '', 'stock_quantity' => ''];
                    }
                }
                $rows[] = [
                    'id' => $group['id'] ?? '',
                    'name' => $group['name'] ?? '',
                    'is_multiple' => $group['is_multiple'] ?? 0,
                    'choices' => $choices,
                ];
            }

            return $rows;
        }
        if ($product->isNewRecord) {
            return [];
        }

        $rows = [];
        foreach ($product->getOptionGroups()->with('choices')->all() as $group) {
            $choices = [];
            foreach ($group->choices as $choice) {
                $choices[] = [
                    'id' => $choice->id,
                    'name' => $choice->name,
                    'price_delta' => $choice->price_delta,
                    'is_default' => $choice->is_default,
                    'stock_item' => $choice->inventory_id,
                    'stock_quantity' => $choice->inventory_id === null ? '' : $choice->inventory_quantity,
                ];
            }
            $rows[] = [
                'id' => $group->id,
                'name' => $group->name,
                'is_multiple' => $group->is_multiple,
                'choices' => $choices,
            ];
        }

        return $rows;
    }

    /**
     * Replaces the product's option groups with the submitted ones. Call inside a transaction.
     */
    public static function sync(Product $product, mixed $posted): bool
    {
        $groups = is_array($posted) ? array_values($posted) : [];

        $existingGroups = ProductOptionGroup::find()
            ->where(['product_id' => $product->id])
            ->indexBy('id')
            ->all();
        $existingChoices = [];
        if ($existingGroups !== []) {
            $existingChoices = ProductOptionChoice::find()
                ->where(['group_id' => array_keys($existingGroups)])
                ->indexBy('id')
                ->all();
        }

        $keepGroups = [];
        $keepChoices = [];
        $groupOrder = 0;

        foreach ($groups as $groupIndex => $row) {
            if (!is_array($row)) {
                continue;
            }
            $label = 'Option group ' . ($groupIndex + 1);
            $name = trim((string) ($row['name'] ?? ''));
            $choiceRows = array_values(array_filter((array) ($row['choices'] ?? []), 'is_array'));
            $choiceRows = array_values(array_filter(
                $choiceRows,
                static fn(array $choice): bool => trim((string) ($choice['name'] ?? '')) !== '',
            ));
            if ($name === '' && $choiceRows === []) {
                continue;
            }
            if ($choiceRows === []) {
                $product->addError('optionGroups', "$label ($name): add at least one choice.");

                return false;
            }

            $groupId = (int) ($row['id'] ?? 0);
            $group = $existingGroups[$groupId] ?? new ProductOptionGroup(['product_id' => $product->id]);
            $group->name = $name;
            $group->is_multiple = !empty($row['is_multiple']) ? 1 : 0;
            $group->sort_order = $groupOrder++;
            if (!$group->save()) {
                $product->addError('optionGroups', "$label: " . implode(' ', $group->getFirstErrors()));

                return false;
            }
            $keepGroups[] = (int) $group->id;

            $names = [];
            $defaultSeen = false;
            foreach ($choiceRows as $choiceIndex => $choiceRow) {
                $choiceLabel = "$label ($name), choice " . ($choiceIndex + 1);
                $choiceName = trim((string) $choiceRow['name']);
                $nameKey = mb_strtolower($choiceName);
                if (isset($names[$nameKey])) {
                    $product->addError('optionGroups', "$choiceLabel: \"$choiceName\" is already in this group.");

                    return false;
                }
                $names[$nameKey] = true;

                $choiceId = (int) ($choiceRow['id'] ?? 0);
                $choice = isset($existingChoices[$choiceId]) && (int) $existingChoices[$choiceId]->group_id === (int) $group->id
                    ? $existingChoices[$choiceId]
                    : new ProductOptionChoice();
                $stockItem = trim((string) ($choiceRow['stock_item'] ?? ''));
                $isDefault = !empty($choiceRow['is_default']);
                if (!$group->is_multiple && $isDefault) {
                    // A single-choice group can only start on one choice.
                    $isDefault = !$defaultSeen;
                    $defaultSeen = true;
                }
                $choice->group_id = (int) $group->id;
                $choice->name = $choiceName;
                $choice->price_delta = trim((string) ($choiceRow['price_delta'] ?? '')) === '' ? 0 : $choiceRow['price_delta'];
                $choice->is_default = $isDefault ? 1 : 0;
                $choice->sort_order = $choiceIndex;
                $choice->inventory_id = $stockItem === '' ? null : (int) $stockItem;
                $choice->inventory_quantity = $stockItem === '' ? 0 : ($choiceRow['stock_quantity'] ?? '');
                if (!$choice->save()) {
                    $product->addError('optionGroups', "$choiceLabel: " . implode(' ', $choice->getFirstErrors()));

                    return false;
                }
                $keepChoices[] = (int) $choice->id;
            }
        }

        $removeChoices = array_diff(array_keys($existingChoices), $keepChoices);
        if ($removeChoices !== []) {
            ProductOptionChoice::deleteAll(['id' => $removeChoices]);
        }
        $removeGroups = array_diff(array_keys($existingGroups), $keepGroups);
        if ($removeGroups !== []) {
            ProductOptionGroup::deleteAll(['id' => $removeGroups]);
        }

        return true;
    }
}

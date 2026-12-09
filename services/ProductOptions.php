<?php

declare(strict_types=1);

namespace app\services;

use app\models\Product;
use app\models\ProductOptionChoice;
use app\models\ProductOptionGroup;
use yii\web\BadRequestHttpException;

/**
 * Per-product customization. Each product owns its option groups and choices (set by staff in the
 * product form), so a "Brown sugar cold brew" can offer its own sizes and sweetness while a
 * pastry offers nothing. A choice can change the price and use inventory.
 *
 * A selection maps group id => choice id (or a list of choice ids for add-on groups). It is
 * stored on cart lines as-is. Order items store a snapshot (names, prices, inventory use at the
 * time of ordering) so later menu edits never rewrite past orders or their stock deductions.
 */
final class ProductOptions
{
    /**
     * @return list<ProductOptionGroup>
     */
    public static function groups(Product $product): array
    {
        if ($product->isNewRecord) {
            return [];
        }
        $groups = [];
        foreach ($product->getOptionGroups()->with('choices')->all() as $group) {
            if ($group->choices !== []) {
                $groups[] = $group;
            }
        }

        return $groups;
    }

    public static function isCustomizable(Product $product): bool
    {
        return self::groups($product) !== [];
    }

    /**
     * Option groups for clients to render, or null when the product has none.
     *
     * @return list<array{key: string, label: string, multiple: bool, default: string|list<string>, choices: list<array{value: string, label: string, price: string}>}>|null
     */
    public static function catalog(Product $product): ?array
    {
        $catalog = [];
        foreach (self::groups($product) as $group) {
            $choices = [];
            foreach ($group->choices as $choice) {
                $choices[] = [
                    'value' => (string) $choice->id,
                    'label' => $choice->name,
                    'price' => number_format((float) $choice->price_delta, 2, '.', ''),
                ];
            }
            $catalog[] = [
                'key' => (string) $group->id,
                'label' => $group->name,
                'multiple' => (bool) $group->is_multiple,
                'default' => self::defaultFor($group),
                'choices' => $choices,
            ];
        }

        return $catalog === [] ? null : $catalog;
    }

    /**
     * Validates a selection and returns it in canonical form with every group filled in.
     * A product with no options always yields an empty selection.
     *
     * @param mixed $raw
     * @param bool $strict Reject unknown groups and choices (client input). Lenient mode falls back
     *                     to the defaults, for data stored earlier that the menu may have outgrown.
     * @return array<string, string|list<string>>
     * @throws BadRequestHttpException When strict and a group or choice is unknown.
     */
    public static function normalize(Product $product, mixed $raw, bool $strict = true): array
    {
        $groups = self::groups($product);
        if ($groups === []) {
            return [];
        }
        $raw = is_array($raw) ? $raw : [];

        if ($strict) {
            $known = array_map(static fn(ProductOptionGroup $group): string => (string) $group->id, $groups);
            foreach (array_keys($raw) as $key) {
                if (!in_array((string) $key, $known, true)) {
                    throw new BadRequestHttpException('Unknown option for this product.');
                }
            }
        }

        $selection = [];
        foreach ($groups as $group) {
            $key = (string) $group->id;
            $valid = array_map(static fn(ProductOptionChoice $choice): string => (string) $choice->id, $group->choices);
            $value = $raw[$key] ?? self::defaultFor($group);

            if ($group->is_multiple) {
                $values = is_array($value) ? array_map('strval', $value) : [];
                $unknown = array_diff($values, $valid);
                if ($unknown !== []) {
                    if ($strict) {
                        throw new BadRequestHttpException("Choose a valid {$group->name} option.");
                    }
                    $values = array_values(array_intersect($values, $valid));
                }
                $values = array_values(array_unique($values));
                sort($values, SORT_NUMERIC);
                $selection[$key] = $values;
                continue;
            }

            $value = is_scalar($value) ? (string) $value : '';
            if (!in_array($value, $valid, true)) {
                if ($strict) {
                    throw new BadRequestHttpException("Choose a valid {$group->name} option.");
                }
                $value = (string) self::defaultFor($group);
            }
            $selection[$key] = $value;
        }

        return $selection;
    }

    /**
     * Unit price after the selection's price changes, never below zero.
     *
     * @param array<string, string|list<string>> $selection
     */
    public static function unitPrice(Product $product, array $selection): float
    {
        $total = (float) $product->price;
        foreach (self::chosen($product, $selection) as $choice) {
            $total += (float) $choice->price_delta;
        }

        return max(0.0, $total);
    }

    /**
     * Short text for carts, tickets and receipts, for example "Large, Iced, Oat milk, Extra shot".
     *
     * @param array<string, string|list<string>> $selection
     */
    public static function label(Product $product, array $selection): string
    {
        return implode(', ', array_map(
            static fn(ProductOptionChoice $choice): string => $choice->name,
            self::chosen($product, $selection),
        ));
    }

    /**
     * Inventory a selection uses beyond (or below) the product's recipe, for one product.
     *
     * @param array<string, string|list<string>> $selection
     * @return list<array{inventory_id: int, quantity: int}>
     */
    public static function effects(array $selection): array
    {
        $ids = [];
        foreach ($selection as $value) {
            foreach ((array) $value as $id) {
                if (is_numeric($id)) {
                    $ids[] = (int) $id;
                }
            }
        }
        if ($ids === []) {
            return [];
        }

        $effects = [];
        foreach (ProductOptionChoice::find()->where(['id' => $ids])->all() as $choice) {
            if ($choice->inventory_id !== null && (int) $choice->inventory_quantity !== 0) {
                $effects[] = [
                    'inventory_id' => (int) $choice->inventory_id,
                    'quantity' => (int) $choice->inventory_quantity,
                ];
            }
        }

        return $effects;
    }

    /**
     * JSON stored on an order item: what the customer chose, as it was when they ordered.
     *
     * @param array<string, string|list<string>> $selection
     */
    public static function snapshot(Product $product, array $selection): ?string
    {
        $entries = [];
        foreach (self::groups($product) as $group) {
            $picked = array_map('strval', (array) ($selection[(string) $group->id] ?? []));
            foreach ($group->choices as $choice) {
                if (!in_array((string) $choice->id, $picked, true)) {
                    continue;
                }
                $entries[] = [
                    'group_id' => (int) $group->id,
                    'group' => $group->name,
                    'choice_id' => (int) $choice->id,
                    'choice' => $choice->name,
                    'price' => number_format((float) $choice->price_delta, 2, '.', ''),
                    'inventory_id' => $choice->inventory_id !== null ? (int) $choice->inventory_id : null,
                    'inventory_quantity' => (int) $choice->inventory_quantity,
                ];
            }
        }

        return $entries === [] ? null : json_encode(['v' => 2, 'choices' => $entries], JSON_THROW_ON_ERROR);
    }

    /**
     * @return list<array<string, mixed>>
     */
    private static function snapshotChoices(?string $json): array
    {
        $decoded = self::decodeJson($json);
        $choices = $decoded['choices'] ?? null;

        return is_array($choices) ? array_values(array_filter($choices, 'is_array')) : [];
    }

    public static function snapshotLabel(?string $json): string
    {
        $choices = self::snapshotChoices($json);
        if ($choices === []) {
            // Orders placed before per-product options stored a plain map such as {"size": "large"}.
            $legacy = array_filter(self::decodeJson($json), 'is_string');

            return implode(', ', $legacy);
        }

        return implode(', ', array_map(static fn(array $choice): string => (string) ($choice['choice'] ?? ''), $choices));
    }

    /**
     * @return list<array{inventory_id: int, quantity: int}>
     */
    public static function snapshotEffects(?string $json): array
    {
        $effects = [];
        foreach (self::snapshotChoices($json) as $choice) {
            $inventoryId = (int) ($choice['inventory_id'] ?? 0);
            $quantity = (int) ($choice['inventory_quantity'] ?? 0);
            if ($inventoryId > 0 && $quantity !== 0) {
                $effects[] = ['inventory_id' => $inventoryId, 'quantity' => $quantity];
            }
        }

        return $effects;
    }

    /**
     * The selection an order item represents, so it can be repeated or kept when an order is edited.
     *
     * @return array<string, string|list<string>>
     */
    public static function snapshotSelection(?string $json): array
    {
        $selection = [];
        foreach (self::snapshotChoices($json) as $choice) {
            $groupId = (string) ($choice['group_id'] ?? '');
            $choiceId = (string) ($choice['choice_id'] ?? '');
            if ($groupId === '' || $choiceId === '') {
                continue;
            }
            $selection[$groupId][] = $choiceId;
        }
        // Single-choice groups hold a string; the lenient normalize() reshapes them per group type.
        foreach ($selection as $groupId => $choiceIds) {
            $selection[$groupId] = count($choiceIds) === 1 ? $choiceIds[0] : $choiceIds;
        }

        return $selection;
    }

    /**
     * Decodes the selection JSON stored on cart rows; bad data becomes an empty selection.
     *
     * @return array<string, string|list<string>>
     */
    public static function decode(?string $json): array
    {
        return self::decodeJson($json);
    }

    /**
     * @param array<string, string|list<string>> $selection
     */
    public static function encode(array $selection): ?string
    {
        return $selection === [] ? null : json_encode($selection, JSON_THROW_ON_ERROR);
    }

    /**
     * @return array<string, mixed>
     */
    private static function decodeJson(?string $json): array
    {
        if ($json === null || $json === '') {
            return [];
        }
        $decoded = json_decode($json, true);

        return is_array($decoded) ? $decoded : [];
    }

    /**
     * @return string|list<string>
     */
    private static function defaultFor(ProductOptionGroup $group): string|array
    {
        if ($group->is_multiple) {
            $defaults = [];
            foreach ($group->choices as $choice) {
                if ($choice->is_default) {
                    $defaults[] = (string) $choice->id;
                }
            }

            return $defaults;
        }
        foreach ($group->choices as $choice) {
            if ($choice->is_default) {
                return (string) $choice->id;
            }
        }

        return (string) ($group->choices[0]->id ?? '');
    }

    /**
     * Chosen choices in display order.
     *
     * @param array<string, string|list<string>> $selection
     * @return list<ProductOptionChoice>
     */
    private static function chosen(Product $product, array $selection): array
    {
        $chosen = [];
        foreach (self::groups($product) as $group) {
            $picked = array_map('strval', (array) ($selection[(string) $group->id] ?? []));
            foreach ($group->choices as $choice) {
                if (in_array((string) $choice->id, $picked, true)) {
                    $chosen[] = $choice;
                }
            }
        }

        return $chosen;
    }
}

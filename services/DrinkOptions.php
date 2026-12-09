<?php

declare(strict_types=1);

namespace app\services;

use app\models\Product;
use yii\web\BadRequestHttpException;

/**
 * Fixed catalog of drink customizations and their price changes.
 *
 * Prices are changes against the product's listed price, which is for a Medium, hot, whole-milk
 * drink. Food categories (pastries and similar) are not customizable. A selection is stored as a
 * canonical map so identical choices compare equal.
 */
final class DrinkOptions
{
    private const FOOD_CATEGORY = '/pastr|bake|bread|cake|cookie|dessert|sandwich|snack|food|bite|croissant|muffin|donut|bundle/i';

    /**
     * @var array<string, array{label: string, multiple: bool, default: string|list<string>, choices: array<string, array{label: string, price: float}>}>
     */
    private const GROUPS = [
        'size' => [
            'label' => 'Size',
            'multiple' => false,
            'default' => 'medium',
            'choices' => [
                'small' => ['label' => 'Small', 'price' => -10.0],
                'medium' => ['label' => 'Medium', 'price' => 0.0],
                'large' => ['label' => 'Large', 'price' => 20.0],
            ],
        ],
        'temperature' => [
            'label' => 'Temperature',
            'multiple' => false,
            'default' => 'hot',
            'choices' => [
                'hot' => ['label' => 'Hot', 'price' => 0.0],
                'iced' => ['label' => 'Iced', 'price' => 0.0],
            ],
        ],
        'sweetness' => [
            'label' => 'Sweetness',
            'multiple' => false,
            'default' => '100',
            'choices' => [
                '0' => ['label' => 'No sugar', 'price' => 0.0],
                '25' => ['label' => '25%', 'price' => 0.0],
                '50' => ['label' => '50%', 'price' => 0.0],
                '75' => ['label' => '75%', 'price' => 0.0],
                '100' => ['label' => '100%', 'price' => 0.0],
            ],
        ],
        'milk' => [
            'label' => 'Milk',
            'multiple' => false,
            'default' => 'whole',
            'choices' => [
                'whole' => ['label' => 'Whole milk', 'price' => 0.0],
                'oat' => ['label' => 'Oat milk', 'price' => 20.0],
                'almond' => ['label' => 'Almond milk', 'price' => 20.0],
                'soy' => ['label' => 'Soy milk', 'price' => 15.0],
            ],
        ],
        'extras' => [
            'label' => 'Extras',
            'multiple' => true,
            'default' => [],
            'choices' => [
                'shot' => ['label' => 'Extra shot', 'price' => 25.0],
                'whipped' => ['label' => 'Whipped cream', 'price' => 15.0],
                'caramel' => ['label' => 'Caramel drizzle', 'price' => 10.0],
            ],
        ],
    ];

    public static function isCustomizable(Product $product): bool
    {
        $category = (string) ($product->categoryRecord->name ?? '');

        return preg_match(self::FOOD_CATEGORY, $category) !== 1;
    }

    /**
     * Option groups for clients to render, or null when the product has none.
     *
     * @return list<array{key: string, label: string, multiple: bool, default: string|list<string>, choices: list<array{value: string, label: string, price: string}>}>|null
     */
    public static function catalog(Product $product): ?array
    {
        if (!self::isCustomizable($product)) {
            return null;
        }
        $groups = [];
        foreach (self::GROUPS as $key => $group) {
            $choices = [];
            foreach ($group['choices'] as $value => $choice) {
                $choices[] = [
                    'value' => (string) $value,
                    'label' => $choice['label'],
                    'price' => number_format($choice['price'], 2, '.', ''),
                ];
            }
            $groups[] = [
                'key' => $key,
                'label' => $group['label'],
                'multiple' => $group['multiple'],
                'default' => $group['default'],
                'choices' => $choices,
            ];
        }

        return $groups;
    }

    /**
     * Validates a client selection and returns it in canonical form with every group filled in.
     * Empty input, or a product that is not customizable, yields an empty selection.
     *
     * @param mixed $raw
     * @return array<string, string|list<string>>
     * @throws BadRequestHttpException When a group or choice is unknown.
     */
    public static function normalize(Product $product, mixed $raw): array
    {
        if (!is_array($raw) || $raw === [] || !self::isCustomizable($product)) {
            return [];
        }
        foreach (array_keys($raw) as $key) {
            if (!isset(self::GROUPS[(string) $key])) {
                throw new BadRequestHttpException('Unknown drink option.');
            }
        }

        $selection = [];
        foreach (self::GROUPS as $key => $group) {
            $value = $raw[$key] ?? $group['default'];
            if ($group['multiple']) {
                $values = is_array($value) ? array_map('strval', $value) : [];
                foreach ($values as $item) {
                    if (!isset($group['choices'][$item])) {
                        throw new BadRequestHttpException("Choose a valid {$group['label']} option.");
                    }
                }
                $values = array_values(array_unique($values));
                sort($values);
                $selection[$key] = $values;
                continue;
            }
            $value = is_scalar($value) ? (string) $value : '';
            if (!isset($group['choices'][$value])) {
                throw new BadRequestHttpException("Choose a valid {$group['label']} option.");
            }
            $selection[$key] = $value;
        }

        return $selection;
    }

    /**
     * @param array<string, string|list<string>> $selection
     */
    public static function priceChange(array $selection): float
    {
        $total = 0.0;
        foreach ($selection as $key => $value) {
            $group = self::GROUPS[$key] ?? null;
            if ($group === null) {
                continue;
            }
            foreach ((array) $value as $item) {
                $total += $group['choices'][(string) $item]['price'] ?? 0.0;
            }
        }

        return $total;
    }

    /**
     * Unit price after the selection's price change, never below zero.
     *
     * @param array<string, string|list<string>> $selection
     */
    public static function unitPrice(Product $product, array $selection): float
    {
        return max(0.0, (float) $product->price + self::priceChange($selection));
    }

    /**
     * Short text for carts, tickets and receipts, for example "Large, Iced, 50% sweet, Oat milk, Extra shot".
     *
     * @param array<string, string|list<string>> $selection
     */
    public static function label(array $selection): string
    {
        if ($selection === []) {
            return '';
        }
        $parts = [];
        foreach (self::GROUPS as $key => $group) {
            $value = $selection[$key] ?? $group['default'];
            if ($key === 'extras') {
                foreach ((array) $value as $item) {
                    $parts[] = $group['choices'][(string) $item]['label'] ?? (string) $item;
                }
                continue;
            }
            $value = (string) $value;
            if ($key === 'sweetness') {
                $parts[] = $value === '0' ? 'No sugar' : $value . '% sweet';
                continue;
            }
            $parts[] = $group['choices'][$value]['label'] ?? $value;
        }

        return implode(', ', $parts);
    }

    /**
     * Decodes the JSON stored on cart and order rows; bad data becomes an empty selection.
     *
     * @return array<string, string|list<string>>
     */
    public static function decode(?string $json): array
    {
        if ($json === null || $json === '') {
            return [];
        }
        $decoded = json_decode($json, true);

        return is_array($decoded) ? $decoded : [];
    }

    /**
     * @param array<string, string|list<string>> $selection
     */
    public static function encode(array $selection): ?string
    {
        return $selection === [] ? null : json_encode($selection, JSON_THROW_ON_ERROR);
    }
}

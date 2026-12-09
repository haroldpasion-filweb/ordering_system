<?php

declare(strict_types=1);

namespace app\modules\api\controllers;

use app\models\Product;
use app\models\ProductSearch;
use app\services\ProductReportService;
use app\services\ReviewService;
use Yii;
use yii\filters\AccessControl;

final class ProductController extends ApiController
{
    public bool $authRequired = false;

    public function behaviors(): array
    {
        $behaviors = parent::behaviors();
        $behaviors['access'] = [
            'class' => AccessControl::class,
            'rules' => [
                ['actions' => ['index', 'view', 'highlights'], 'allow' => true, 'roles' => ['?', '@']],
            ],
        ];

        return $behaviors;
    }

    protected function verbs(): array
    {
        return [
            'index' => ['GET'],
            'view' => ['GET'],
            'highlights' => ['GET'],
        ];
    }

    public function actionIndex(): array
    {
        $search = new ProductSearch();
        $provider = $search->searchMenu(Yii::$app->request->queryParams, false);

        return $this->ok(
            $this->serializeProducts($provider->getModels()),
            ['pagination' => $this->paginationMeta($provider->getPagination())],
        );
    }

    public function actionHighlights(): array
    {
        return $this->ok([
            'special_products' => $this->highlightProducts('is_special'),
            'featured_products' => $this->highlightProducts('is_featured'),
            'best_sellers' => $this->serializeBestSellers((new ProductReportService())->bestSellers(5)),
        ]);
    }

    /**
     * @param list<array{product_id: int, product_name: string, quantity: int}> $bestSellers
     * @return list<array{product_id: int, product_name: string, quantity: int, image_url: string|null}>
     */
    private function serializeBestSellers(array $bestSellers): array
    {
        $products = Product::find()
            ->where(['id' => array_column($bestSellers, 'product_id')])
            ->indexBy('id')
            ->all();

        return array_map(
            static function (array $item) use ($products): array {
                $product = $products[(int) $item['product_id']] ?? null;
                $item['image_url'] = $product?->getImageUrl();

                return $item;
            },
            $bestSellers,
        );
    }

    public function actionView(int $id): array
    {
        $product = Product::find()
            ->where(['id' => $id, 'status' => Product::STATUS_ACTIVE])
            ->with(['categoryRecord', 'productIngredients.inventory'])
            ->one();
        if ($product === null) {
            $this->fail(404, 'not_found', 'Product not found.');
        }

        return $this->ok($this->serializeProducts([$product])[0]);
    }

    private function highlightProducts(string $flag): array
    {
        $products = Product::find()
            ->where(['status' => Product::STATUS_ACTIVE, $flag => 1])
            ->with(['categoryRecord', 'productIngredients.inventory'])
            ->orderBy(['name' => SORT_ASC])
            ->limit(8)
            ->all();

        return $this->serializeProducts($products);
    }

    /**
     * @param list<Product> $products
     * @return list<array<string, mixed>>
     */
    private function serializeProducts(array $products): array
    {
        $ids = array_map(static fn(Product $product): int => (int) $product->id, $products);
        $summaries = ReviewService::summaries($ids);

        return array_map(
            fn(Product $product): array => $this->serializeProduct($product, $summaries[(int) $product->id] ?? null),
            $products,
        );
    }

    /**
     * @return array<string, mixed>
     */
    private function serializeProduct(Product $product, ?array $rating): array
    {
        $data = $product->toArray([
            'id',
            'name',
            'description',
            'price',
            'category_id',
            'is_featured',
            'is_special',
            'status',
        ]);
        $data['image_url'] = $product->getImageUrl();
        $data['category_name'] = $product->categoryRecord?->name ?? 'Cafébara menu';
        $data['rating'] = $rating;
        $data['stock_status'] = $product->stockStatus();
        $data['stock_label'] = $product->stockLabel();
        $data['customization'] = \app\services\ProductOptions::catalog($product);

        return $data;
    }
}

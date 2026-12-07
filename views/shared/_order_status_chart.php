<?php

use app\assets\ChartJsAsset;
use app\models\Order;
use yii\helpers\Html;
use yii\helpers\Json;
use yii\web\View;

/** @var View $this */
/** @var array<string, int> $orderStatusCounts */

ChartJsAsset::register($this);

$statuses = Order::statusValues();
$labels = array_map([Order::class, 'statusLabel'], $statuses);
$colors = array_map([Order::class, 'statusColor'], $statuses);
$values = array_map(
    static fn (string $status): int => (int) ($orderStatusCounts[$status] ?? 0),
    $statuses,
);
$chartData = Json::htmlEncode([
    'labels' => $labels,
    'values' => $values,
    'colors' => $colors,
]);

$this->registerJs(<<<JS
const statusChartCanvas = document.getElementById('order-status-chart');
if (statusChartCanvas && window.Chart) {
    const chartData = {$chartData};
    const textColor = getComputedStyle(document.documentElement)
        .getPropertyValue('--bs-body-color')
        .trim();

    new window.Chart(statusChartCanvas, {
        type: 'bar',
        data: {
            labels: chartData.labels,
            datasets: [{
                label: 'Orders',
                data: chartData.values,
                backgroundColor: chartData.colors,
                borderRadius: 6,
                maxBarThickness: 48
            }]
        },
        options: {
            indexAxis: 'y',
            maintainAspectRatio: false,
            responsive: true,
            plugins: {
                legend: { display: false },
                tooltip: {
                    callbacks: {
                        label: (context) => `\${context.parsed.x} orders`
                    }
                }
            },
            scales: {
                x: {
                    beginAtZero: true,
                    ticks: { precision: 0, color: textColor },
                    grid: { color: 'rgba(127, 127, 127, .15)' }
                },
                y: {
                    ticks: { color: textColor },
                    grid: { display: false }
                }
            }
        }
    });
}
JS, View::POS_END);
?>

<section class="card cafebara-dashboard-card h-100">
    <div class="card-header bg-transparent">
        <h2 class="h5 mb-1">Orders by status</h2>
        <p class="small text-body-secondary mb-0">Current workload across the order workflow</p>
    </div>
    <div class="card-body">
        <div class="cafebara-chart-container">
            <canvas
                id="order-status-chart"
                role="img"
                aria-label="Order counts grouped by status">
            </canvas>
        </div>
        <ul class="visually-hidden">
            <?php foreach ($statuses as $status => $label) : ?>
                <li><?= Html::encode($label) ?>: <?= Html::encode((string) ($orderStatusCounts[$status] ?? 0)) ?></li>
            <?php endforeach; ?>
        </ul>
    </div>
</section>

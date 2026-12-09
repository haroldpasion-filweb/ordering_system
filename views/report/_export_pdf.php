<?php

use app\services\ReportFormat;
use yii\helpers\Html;

/**
 * Standalone printable document rendered by ReportExportService (no layout / assets).
 *
 * @var string $title
 * @var string $generatedAt
 * @var string $filterLabel
 * @var array<string, string> $summary
 * @var list<array{label: string, attribute: string, type?: string}> $columns
 * @var list<array<string, mixed>> $rows
 * @var list<string> $chartImages
 */

$chartImages ??= [];
$plain = static fn(string $value): string => str_replace('₱', 'PHP ', $value);
?>
<!doctype html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <title><?= Html::encode($title) ?></title>
    <style>
        @page { margin: 14mm 14mm 16mm; }
        body { font-family: Helvetica, Arial, sans-serif; font-size: 10px; color: #2b1a10; }
        .masthead { width: 100%; border-collapse: collapse; background: #301206; }
        .masthead td { padding: 12px 14px; vertical-align: middle; }
        .brand { font-size: 13px; font-weight: bold; letter-spacing: 2px; color: #f8e6cb; }
        .masthead .stamp { text-align: right; color: #d9c3a5; font-size: 8px; line-height: 1.5; }
        h1 { font-size: 22px; margin: 14px 0 2px; color: #301206; }
        .meta { color: #6b5546; margin: 2px 0; }
        .summary, .data { width: 100%; border-collapse: collapse; margin-top: 12px; }
        .summary td { border: 1px solid #e2d3bf; border-top: 3px solid #89431c; background: #fffaf5; padding: 8px; vertical-align: top; }
        .summary .label { font-size: 8px; color: #745f52; }
        .summary .value { font-size: 15px; font-weight: bold; color: #301206; margin-top: 2px; }
        .data th { background: #301206; color: #f8e6cb; border: 1px solid #301206; padding: 6px; text-align: left; font-size: 9px; }
        .data td { border-bottom: 1px solid #e8dccb; padding: 5px 6px; }
        .data tr:nth-child(even) td { background: #fbf5ec; }
        .data td.number { text-align: right; }
        .data th.number { text-align: right; }
        .charts { margin-top: 14px; }
        .charts h2 { font-size: 11px; margin: 0 0 6px; color: #301206; }
        .chart-image { display: block; width: 100%; max-width: 100%; margin: 0 0 10px; border: 1px solid #e2d3bf; break-inside: avoid; }
        .chart-empty { color: #745f52; font-size: 8px; }
        footer { margin-top: 14px; border-top: 2px solid #89431c; padding-top: 6px; color: #745f52; font-size: 8px; }
    </style>
</head>
<body>
    <table class="masthead">
        <tr>
            <td class="brand">CAFÉBARA</td>
            <td class="stamp">Generated <?= Html::encode($generatedAt) ?></td>
        </tr>
    </table>
    <h1><?= Html::encode($title) ?></h1>
    <p class="meta">Applied filters: <?= Html::encode($filterLabel) ?></p>

    <table class="summary">
        <tr>
            <?php foreach ($summary as $label => $value) : ?>
                <?php
                $caption = null;
                if (is_array($value)) {
                    $caption = isset($value['caption']) ? (string) $value['caption'] : null;
                    $label = (string) ($value['label'] ?? $label);
                    $value = (string) ($value['value'] ?? '');
                }
                ?>
                <td>
                    <div class="label"><?= Html::encode((string) $label) ?></div>
                    <div class="value"><?= Html::encode($plain((string) $value)) ?></div>
                    <?php if ($caption !== null && $caption !== '') : ?>
                        <div class="meta"><?= Html::encode($caption) ?></div>
                    <?php endif; ?>
                </td>
            <?php endforeach; ?>
        </tr>
    </table>

    <?php if ($chartImages !== []) : ?>
        <section class="charts">
            <h2>Visual analytics</h2>
            <?php foreach ($chartImages as $image) : ?>
                <img class="chart-image" src="<?= Html::encode($image) ?>" alt="Report chart">
            <?php endforeach; ?>
        </section>
    <?php else : ?>
        <p class="chart-empty">Charts are captured from the report page; use Export PDF there to include them.</p>
    <?php endif; ?>

    <table class="data">
        <thead>
            <tr>
                <?php foreach ($columns as $column) : ?>
                    <th class="<?= in_array($column['type'] ?? '', ['number', 'decimal', 'money'], true) ? 'number' : '' ?>"><?= Html::encode($column['label']) ?></th>
                <?php endforeach; ?>
            </tr>
        </thead>
        <tbody>
            <?php if ($rows === []) : ?>
                <tr><td colspan="<?= count($columns) ?>">No data for the selected filters.</td></tr>
            <?php else : ?>
                <?php foreach ($rows as $row) : ?>
                    <tr>
                        <?php foreach ($columns as $column) : ?>
                            <td class="<?= in_array($column['type'] ?? '', ['number', 'decimal', 'money'], true) ? 'number' : '' ?>">
                                <?= Html::encode($plain(ReportFormat::value($row, $column))) ?>
                            </td>
                        <?php endforeach; ?>
                    </tr>
                <?php endforeach; ?>
            <?php endif; ?>
        </tbody>
    </table>

    <footer>Cafébara — <?= Html::encode($title) ?> — <?= Html::encode($generatedAt) ?></footer>
</body>
</html>

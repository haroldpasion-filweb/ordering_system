<?php

use app\services\Navigation;
use app\models\ActivityLog;
use app\widgets\AdminGridView;
use yii\helpers\Html;

/** @var app\models\ActivityLogSearch $searchModel */
/** @var yii\data\ActiveDataProvider $dataProvider */

$this->title = 'Activity logs';
$sort = Yii::$app->request->get('sort');
$value = static fn($value): string => is_scalar($value) ? (string) $value : '';
?>
<div class="d-flex flex-wrap gap-3 mb-4 justify-content-between align-items-center">
    <div>
        <p class="mb-1 text-uppercase fw-semibold text-body-secondary small">Administration</p>
        <h1 class="mb-0 h3"><?= Html::encode($this->title) ?></h1>
    </div>
</div>
<?= Html::beginForm(Navigation::url(Navigation::ACTIVITY_LOG_INDEX), 'get', ['class' => 'catalog-filter p-3 mb-4', 'role' => 'search']) ?>
<div class="row g-2">
    <div class="col-12 col-md-2">
        <?= Html::input('text', 'ActivityLogSearch[id]', $value($searchModel->id), ['class' => 'form-control', 'placeholder' => 'Log ID', 'aria-label' => 'Log ID']) ?>
    </div>
    <div class="col-12 col-md-2">
        <?= Html::input('text', 'ActivityLogSearch[user_id]', $value($searchModel->user_id), ['class' => 'form-control', 'placeholder' => 'User ID', 'aria-label' => 'User ID']) ?>
    </div>
    <div class="col-12 col-md">
        <?= Html::input('text', 'ActivityLogSearch[username]', $value($searchModel->username), ['class' => 'form-control', 'placeholder' => 'Username', 'aria-label' => 'Username']) ?>
    </div>
    <div class="col-12 col-md">
        <?= Html::input('text', 'ActivityLogSearch[route]', $value($searchModel->route), ['class' => 'form-control', 'placeholder' => 'Route', 'aria-label' => 'Route']) ?>
    </div>
    <div class="col-12 col-md-auto">
        <?= Html::dropDownList('event', $value($searchModel->event), ['' => 'All events'] + ActivityLog::eventLabels(), ['class' => 'form-select', 'aria-label' => 'Event']) ?>
    </div>
    <div class="col-12 col-md-auto">
        <?= Html::dropDownList('source', $value($searchModel->source), ['' => 'All sources', 'web' => 'Web', 'mobile' => 'Mobile', 'api' => 'API', 'console' => 'Console'], ['class' => 'form-select', 'aria-label' => 'Source']) ?>
    </div>
    <div class="col-12 col-md-auto">
        <?= Html::dropDownList('method', $value($searchModel->method), ['' => 'All methods', 'GET' => 'GET', 'POST' => 'POST', 'PATCH' => 'PATCH', 'PUT' => 'PUT', 'DELETE' => 'DELETE'], ['class' => 'form-select', 'aria-label' => 'Method']) ?>
    </div>
    <?php if (is_string($sort) && $sort !== '') : ?>
        <?= Html::hiddenInput('sort', $sort) ?>
    <?php endif; ?>
    <div class="col-auto"><?= Html::submitButton('Search', ['class' => 'btn btn-primary']) ?></div>
    <div class="col-auto"><?= Html::a('Clear', ['index'], ['class' => 'btn btn-outline-secondary']) ?></div>
</div>
<div class="row g-2 mt-1">
    <div class="col-12 col-md-auto">
        <?= Html::label('From', 'activity-created-from', ['class' => 'form-label']) ?>
        <?= Html::input('date', 'created_from', $value($searchModel->filters->created_from), ['id' => 'activity-created-from', 'class' => 'form-control']) ?>
    </div>
    <div class="col-12 col-md-auto">
        <?= Html::label('To', 'activity-created-to', ['class' => 'form-label']) ?>
        <?= Html::input('date', 'created_to', $value($searchModel->filters->created_to), ['id' => 'activity-created-to', 'class' => 'form-control']) ?>
    </div>
</div>
<?= Html::errorSummary([$searchModel, $searchModel->filters], ['class' => 'alert alert-danger mt-2']) ?>
<?= Html::endForm() ?>
<section class="card admin-panel">
    <div class="card-header">
        <p class="mb-0 text-body-secondary">Review sign-in, page, and action activity across web and mobile/API.</p>
    </div>
    <?= AdminGridView::widget([
        'dataProvider' => $dataProvider,
        'columns' => [
            'id',
            ['attribute' => 'created_at', 'label' => 'Time', 'format' => 'datetime'],
            ['attribute' => 'username', 'label' => 'User', 'value' => static fn(ActivityLog $log): string => $log->actorLabel()],
            ['attribute' => 'event', 'value' => static fn(ActivityLog $log): string => $log->eventLabel()],
            ['attribute' => 'source', 'value' => static fn(ActivityLog $log): string => strtoupper((string) ($log->source ?? 'web'))],
            ['attribute' => 'method', 'value' => static fn(ActivityLog $log): string => $log->method ?? 'Not recorded'],
            ['attribute' => 'status_code', 'label' => 'Status', 'value' => static fn(ActivityLog $log): string => $log->status_code === null ? 'Not recorded' : (string) $log->status_code],
            ['attribute' => 'route', 'label' => 'Route'],
            ['attribute' => 'ip_address', 'label' => 'IP', 'value' => static fn(ActivityLog $log): string => $log->ip_address ?: 'Not recorded'],
            ['label' => 'Actions', 'format' => 'raw', 'visible' => Yii::$app->user->can('activityLog.view'), 'value' => static fn(ActivityLog $log): string => Html::a('View', ['view', 'id' => $log->id], ['class' => 'btn btn-sm btn-primary'])],
        ],
    ]) ?>
</section>

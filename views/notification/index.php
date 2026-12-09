<?php

use app\services\Navigation;
use app\models\Notification;
use yii\bootstrap5\LinkPager;
use yii\helpers\Html;

/** @var yii\data\ActiveDataProvider $dataProvider */
/** @var string $search */
/** @var string $status */
/** @var string $read */
/** @var string $category */
/** @var string $sort */
/** @var int $unreadCount */

$this->title = 'Notifications';
?>
<div class="d-flex flex-wrap gap-2 mb-4 justify-content-between align-items-center">
    <div>
        <h1 class="mb-0 h3"><?= Html::encode($this->title) ?></h1>
        <p class="mb-0 text-body-secondary small">
            <?= $unreadCount === 0 ? 'You are all caught up.' : Html::encode($unreadCount . ' unread') ?>
        </p>
    </div>
    <?php if (Yii::$app->user->can('notification.read')) : ?>
        <?= Html::beginForm(Navigation::url(Navigation::NOTIFICATION_READ_ALL), 'POST', ['class' => 'm-0']) ?>
        <?= Html::submitButton('Mark all as read', [
            'class' => 'btn btn-primary btn-sm',
            'disabled' => $unreadCount === 0,
        ]) ?>
        <?= Html::endForm() ?>
    <?php endif; ?>
</div>
<?= $this->render('_search', [
    'search' => $search,
    'status' => $status,
    'read' => $read,
    'category' => $category,
    'sort' => $sort,
]) ?>
<div class="card admin-panel">
    <div class="list-group list-group-flush">
        <?php foreach ($dataProvider->getModels() as $notification): ?>
            <?php /** @var Notification $notification */ ?>
            <?php $isUnread = $notification->read_at === null; ?>
            <div class="list-group-item cafebara-inbox-row is-<?= Html::encode($notification->resolvedCategory()) ?><?= $isUnread ? ' is-unread' : '' ?>">
                <span class="cafebara-inbox-icon" aria-hidden="true"><i class="bi <?= Html::encode($notification->categoryIconClass) ?>"></i></span>
                <div class="cafebara-inbox-body">
                    <div class="cafebara-inbox-meta">
                        <span class="cafebara-inbox-category"><?= Html::encode($notification->categoryLabel) ?></span>
                        <time datetime="<?= Html::encode(date(DATE_ATOM, (int) $notification->created_at)) ?>" title="<?= Html::encode(Yii::$app->formatter->asDatetime($notification->created_at)) ?>">
                            <?= Html::encode(Yii::$app->formatter->asRelativeTime($notification->created_at)) ?>
                        </time>
                        <?php if ($isUnread): ?>
                            <span class="cafebara-inbox-pill">Unread</span>
                        <?php endif; ?>
                    </div>
                    <div class="cafebara-inbox-message"><?= Html::encode($notification->label) ?></div>
                </div>
                <div class="cafebara-inbox-actions">
                    <?php if ($isUnread && Yii::$app->user->can('notification.read')): ?>
                        <?= Html::beginForm(Navigation::url(Navigation::NOTIFICATION_READ, ['id' => $notification->id]), 'POST', ['class' => 'm-0']) ?>
                        <?= Html::submitButton('Mark as read', ['class' => 'btn btn-sm btn-primary']) ?>
                        <?= Html::endForm() ?>
                    <?php endif ?>
                    <?php if (Yii::$app->user->can('notification.read')): ?>
                        <?= Html::a('View', Navigation::url(Navigation::NOTIFICATION_VIEW, ['id' => $notification->id]), ['class' => 'btn btn-sm btn-outline-secondary']) ?>
                    <?php elseif (Yii::$app->user->can('order.view') && $notification->order_id !== null): ?>
                        <?= Html::a('View order', Navigation::url(Navigation::ORDER_VIEW, ['id' => $notification->order_id]), ['class' => 'btn btn-sm btn-primary']) ?>
                    <?php endif ?>
                    <?php if (Yii::$app->user->can('notification.delete')): ?>
                        <?= Html::beginForm(Navigation::url(Navigation::NOTIFICATION_DELETE, ['id' => $notification->id]), 'POST', ['class' => 'm-0']) ?>
                        <?= Html::submitButton('Delete', [
                            'class' => 'btn btn-sm btn-outline-danger',
                            'data-confirm-modal' => 'Delete this notification? This cannot be undone.',
                        ]) ?>
                        <?= Html::endForm() ?>
                    <?php endif ?>
                </div>
            </div>
        <?php endforeach ?>
        <?php if ($dataProvider->getCount() === 0): ?>
            <div class="py-4 list-group-item text-body-secondary text-center">No notifications found.</div>
        <?php endif ?>
    </div>
</div>
<div class="d-flex mt-4 justify-content-center">
    <?= LinkPager::widget([
        'pagination' => $dataProvider->getPagination(),
        'prevPageLabel' => 'Previous',
        'nextPageLabel' => 'Next',
    ]) ?>
</div>
<?php

declare(strict_types=1);

use app\models\Order;
use app\services\Navigation;
use yii\helpers\Html;
use yii\helpers\Url;
use yii\web\View;

/** @var yii\web\View $this */
/** @var array<string, list<Order>> $columns */
/** @var array<string, int> $counts */
/** @var int $completedToday */
/** @var float|null $averagePreparationMinutes */
/** @var list<string> $statuses */
/** @var bool $displayMode */

$displayMode = !empty($displayMode);

$this->title = 'Kitchen Order Board';
$this->params['breadcrumbs'][] = $this->title;

$columnMeta = [
    Order::STATUS_PENDING => ['label' => 'Pending', 'tone' => 'pending'],
    Order::STATUS_CONFIRMED => ['label' => 'Confirmed', 'tone' => 'confirmed'],
    Order::STATUS_PROCESSING => ['label' => 'Processing', 'tone' => 'processing'],
    Order::STATUS_READY_FOR_PICKUP => ['label' => Order::statusLabel(Order::STATUS_READY_FOR_PICKUP), 'tone' => 'ready'],
];

$warningSeconds = Order::PRIORITY_WARNING_MINUTES * 60;
$criticalSeconds = Order::PRIORITY_CRITICAL_MINUTES * 60;
$displayFlag = $displayMode ? 'true' : 'false';
$warningMinutes = Order::PRIORITY_WARNING_MINUTES;
$criticalMinutes = Order::PRIORITY_CRITICAL_MINUTES;
$this->registerJs(<<<JS
(() => {
    const warningSeconds = {$warningSeconds};
    const criticalSeconds = {$criticalSeconds};
    const displayMode = {$displayFlag};
    const formatElapsed = (seconds) => String(Math.floor(seconds / 60)).padStart(2, '0') + ':'
        + String(seconds % 60).padStart(2, '0');

    function refreshKitchenTimers() {
        document.querySelectorAll('.kitchen-ticket[data-confirmed-at]').forEach((ticket) => {
            const confirmedAt = Number(ticket.dataset.confirmedAt);
            const value = ticket.querySelector('[data-timer-value]');
            if (!Number.isFinite(confirmedAt) || confirmedAt <= 0 || value === null) {
                return;
            }

            const elapsed = Math.max(0, Math.floor(Date.now() / 1000) - confirmedAt);
            const level = elapsed >= criticalSeconds ? 'critical'
                : elapsed >= warningSeconds ? 'warning'
                : 'normal';
            value.textContent = formatElapsed(elapsed);
            ticket.dataset.priority = level;
            ticket.querySelector('.kitchen-ticket-timer').dataset.level = level;
            const flag = ticket.querySelector('.kitchen-ticket-flag');
            if (flag !== null) {
                flag.dataset.level = level;
                flag.textContent = level === 'normal' ? '' : level === 'warning' ? 'Warning' : 'Critical';
                flag.hidden = level === 'normal';
            }
        });
    }

    async function toggleFullscreen() {
        try {
            if (!document.fullscreenElement) {
                await (document.documentElement.requestFullscreen ? document.documentElement.requestFullscreen() : Promise.resolve());
            } else if (document.exitFullscreen) {
                await document.exitFullscreen();
            }
        } catch (e) {
            // Browser may block fullscreen without a direct gesture; button still works on next tap.
        }
        syncDisplayButtons();
    }

    function syncDisplayButtons() {
        const active = Boolean(document.fullscreenElement) || displayMode;
        document.querySelectorAll('[data-kitchen-fullscreen]').forEach((button) => {
            button.textContent = document.fullscreenElement ? 'Exit fullscreen' : 'Fullscreen';
            button.setAttribute('aria-pressed', document.fullscreenElement ? 'true' : 'false');
        });
        document.querySelectorAll('[data-kitchen-display-link]').forEach((link) => {
            link.classList.toggle('active', displayMode);
        });
        const label = document.querySelector('[data-kitchen-display-state]');
        if (label) label.textContent = displayMode ? 'TV display mode' : (active ? 'Fullscreen board' : 'Board view');
    }

    const stateKey = 'cafebara.kitchenBoard';
    const saved = (() => { try { return JSON.parse(localStorage.getItem(stateKey) || '{}'); } catch (e) { return {}; } })();
    let activeFilter = !displayMode && typeof saved.filter === 'string' ? saved.filter : 'all';
    let autoRefresh = saved.autoRefresh !== false;
    let refreshTimer = null;
    const searchInput = document.querySelector('[data-kitchen-search]');

    function saveState() {
        // TV mode always shows everything; do not overwrite the board's saved filter.
        if (displayMode) return;
        try { localStorage.setItem(stateKey, JSON.stringify({ filter: activeFilter, autoRefresh, search: searchInput ? searchInput.value : '' })); } catch (e) {}
    }

    function applyFilters() {
        const query = (searchInput ? searchInput.value : '').trim().toLowerCase();
        document.querySelectorAll('[data-rail-status]').forEach((col) => {
            const status = col.getAttribute('data-rail-status');
            const railMatch = activeFilter === 'all' || activeFilter === status;
            col.hidden = !railMatch;
            let visible = 0;
            col.querySelectorAll('.kitchen-ticket').forEach((ticket) => {
                const text = (ticket.getAttribute('data-search') || '').toLowerCase();
                const match = query === '' || text.includes(query);
                ticket.hidden = !match;
                if (match) visible++;
            });
            const empty = col.querySelector('[data-rail-empty]');
            const filterEmpty = col.querySelector('[data-rail-filter-empty]');
            const hasTickets = col.querySelectorAll('.kitchen-ticket').length > 0;
            if (empty) empty.hidden = hasTickets;
            if (filterEmpty) filterEmpty.hidden = !(hasTickets && visible === 0);
            const count = col.querySelector('[data-rail-count]');
            if (count) count.childNodes[0].textContent = String(visible) + ' ';
        });
        document.querySelectorAll('[data-kitchen-filter]').forEach((button) => {
            const selected = button.getAttribute('data-kitchen-filter') === activeFilter;
            button.classList.toggle('active', selected);
            button.classList.toggle('btn-secondary', selected);
            button.classList.toggle('btn-outline-secondary', !selected);
            button.setAttribute('aria-pressed', selected ? 'true' : 'false');
        });
        saveState();
    }

    function syncAutoRefresh() {
        const button = document.querySelector('[data-kitchen-autorefresh]');
        if (button) {
            button.textContent = autoRefresh ? 'Auto-refresh: on' : 'Auto-refresh: off';
            button.setAttribute('aria-pressed', autoRefresh ? 'true' : 'false');
        }
        if (refreshTimer) clearInterval(refreshTimer);
        refreshTimer = autoRefresh ? setInterval(() => { saveState(); window.location.reload(); }, 20000) : null;
    }

    if (searchInput && !displayMode && typeof saved.search === 'string') searchInput.value = saved.search;
    document.querySelectorAll('[data-kitchen-filter]').forEach((button) => {
        button.addEventListener('click', () => { activeFilter = button.getAttribute('data-kitchen-filter') || 'all'; applyFilters(); });
    });
    if (searchInput) searchInput.addEventListener('input', applyFilters);
    document.querySelectorAll('[data-kitchen-refresh]').forEach((button) => {
        button.addEventListener('click', () => { saveState(); window.location.reload(); });
    });
    document.querySelectorAll('[data-kitchen-autorefresh]').forEach((button) => {
        button.addEventListener('click', () => { autoRefresh = !autoRefresh; syncAutoRefresh(); saveState(); });
    });

    const clock = document.querySelector('[data-kitchen-clock]');
    function tickClock() {
        if (clock) clock.textContent = new Date().toLocaleTimeString([], { hour: 'numeric', minute: '2-digit' });
    }
    tickClock();
    setInterval(tickClock, 15000);

    refreshKitchenTimers();
    setInterval(refreshKitchenTimers, 1000);
    applyFilters();
    syncAutoRefresh();
    document.querySelectorAll('[data-kitchen-fullscreen]').forEach((button) => {
        button.addEventListener('click', toggleFullscreen);
    });
    document.addEventListener('fullscreenchange', syncDisplayButtons);
    syncDisplayButtons();
})();
JS, View::POS_READY);
?>
<div class="kitchen-board<?= $displayMode ? ' is-display-mode' : '' ?>" data-kitchen-board>
    <header class="kitchen-board-header mb-4">
        <div class="kitchen-board-heading">
            <h1 class="kitchen-board-title mb-0"><?= Html::encode($this->title) ?></h1>
            <p class="kitchen-board-mode mb-0" data-kitchen-display-state><?= $displayMode ? 'TV display mode' : 'Board view' ?></p>
        </div>
        <div class="kitchen-board-header-side">
            <dl class="kitchen-board-stats mb-0">
                <div class="kitchen-board-stat">
                    <dt>Done today</dt>
                    <dd><?= Html::encode((string) $completedToday) ?></dd>
                </div>
                <?php if ($averagePreparationMinutes !== null) : ?>
                    <div class="kitchen-board-stat">
                        <dt>Average prep</dt>
                        <dd><?= Html::encode((string) $averagePreparationMinutes) ?><small> min</small></dd>
                    </div>
                <?php endif; ?>
                <?php if ($displayMode) : ?>
                    <div class="kitchen-board-stat kitchen-board-clock">
                        <dt>Time now</dt>
                        <dd data-kitchen-clock aria-live="off">--:--</dd>
                    </div>
                <?php endif; ?>
            </dl>
            <ul class="kitchen-board-legend list-unstyled mb-0" aria-label="Timer colors, counted from confirmation">
                <li data-level="normal">Under <?= $warningMinutes ?> min</li>
                <li data-level="warning"><?= $warningMinutes ?>&ndash;<?= $criticalMinutes - 1 ?> min</li>
                <li data-level="critical"><?= $criticalMinutes ?>+ min</li>
            </ul>
            <div class="kitchen-board-actions" aria-label="Board controls">
                <label class="kitchen-board-search">
                    <span class="visually-hidden">Find ticket</span>
                    <input type="search" class="form-control form-control-sm" placeholder="Find order or customer" data-kitchen-search>
                </label>
                <button type="button" class="btn btn-sm btn-outline-secondary" data-kitchen-refresh>Refresh now</button>
                <button type="button" class="btn btn-sm btn-outline-secondary" data-kitchen-autorefresh aria-pressed="true">Auto-refresh: on</button>
                <?= Html::a($displayMode ? 'Board view' : 'TV display mode', Navigation::url(Navigation::KITCHEN_BOARD, $displayMode ? [] : ['display' => 1]), [
                    'class' => 'btn btn-sm btn-outline-primary',
                    'data-kitchen-display-link' => '1',
                    'target' => $displayMode ? null : '_blank',
                    'rel' => $displayMode ? null : 'noopener',
                ]) ?>
                <button type="button" class="btn btn-sm btn-primary" data-kitchen-fullscreen>Fullscreen</button>
            </div>
        </div>
    </header>

    <div class="kitchen-board-filters" aria-label="Show rails">
        <button type="button" class="btn btn-sm btn-secondary active" data-kitchen-filter="all" aria-pressed="true">All rails</button>
        <?php foreach ($statuses as $status) : ?>
            <?php $meta = $columnMeta[$status] ?? ['label' => Order::statusLabel($status), 'tone' => 'pending']; ?>
            <button type="button" class="btn btn-sm btn-outline-secondary" data-kitchen-filter="<?= Html::encode($status) ?>" aria-pressed="false">
                <?= Html::encode($meta['label']) ?>
                <span class="badge text-bg-light ms-1"><?= (int) ($counts[$status] ?? 0) ?></span>
            </button>
        <?php endforeach; ?>
    </div>

    <div class="row g-3 kitchen-board-rails" data-kitchen-rails>
        <?php foreach ($statuses as $status) : ?>
            <?php
            $meta = $columnMeta[$status] ?? ['label' => Order::statusLabel($status), 'tone' => 'pending'];
            $railId = 'kitchen-rail-' . preg_replace('/[^a-z0-9]+/', '-', strtolower($status));
            $count = (int) ($counts[$status] ?? 0);
            ?>
            <div class="col-12 col-md-6 col-xl-3 kitchen-rail-col" data-rail-status="<?= Html::encode($status) ?>">
                <section class="kitchen-rail h-100" data-tone="<?= Html::encode($meta['tone']) ?>" aria-labelledby="<?= Html::encode($railId) ?>">
                    <header class="kitchen-rail-header">
                        <h2 class="kitchen-rail-title mb-0" id="<?= Html::encode($railId) ?>">
                            <span class="kitchen-rail-dot" aria-hidden="true"></span>
                            <?= Html::encode($meta['label']) ?>
                        </h2>
                        <span class="kitchen-rail-count" data-rail-count><?= $count ?> <span class="visually-hidden">tickets</span></span>
                    </header>
                    <div class="kitchen-rail-body" tabindex="0" aria-label="<?= Html::encode($meta['label']) ?> tickets, scrollable" data-rail-body>
                        <?php foreach ($columns[$status] ?? [] as $order) : ?>
                            <?= $this->render('_order_card', ['order' => $order, 'displayMode' => $displayMode]) ?>
                        <?php endforeach; ?>
                        <p class="kitchen-rail-empty mb-0" data-rail-empty<?= ($columns[$status] ?? []) === [] ? '' : ' hidden' ?>>No tickets on this rail.</p>
                        <p class="kitchen-rail-empty mb-0" data-rail-filter-empty hidden>No tickets match this filter.</p>
                    </div>
                </section>
            </div>
        <?php endforeach; ?>
    </div>
</div>

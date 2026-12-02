(() => {
    const source = document.querySelector('[data-rewards-live-url]');
    if (!source) return;

    let pending = false;
    async function refresh() {
        if (document.hidden || pending) return;
        pending = true;
        try {
            const content = document.querySelector('[data-rewards-live-content]');
            const url = new URL(source.dataset.rewardsLiveUrl, window.location.href);
            if (content) url.searchParams.set('content', '1');
            const response = await fetch(url, { headers: { Accept: 'application/json' }, cache: 'no-store' });
            if (response.status === 403 || response.redirected) {
                document.querySelectorAll('[data-reward-count]').forEach((badge) => { badge.hidden = true; });
            }
            if (!response.ok || response.redirected) throw new Error(`Rewards refresh failed (${response.status}).`);
            const result = await response.json();
            if (!Number.isInteger(result.count) || result.count < 0) throw new Error('Invalid rewards count.');
            document.querySelectorAll('[data-reward-count]').forEach((badge) => {
                badge.textContent = String(result.count);
                badge.hidden = result.count === 0;
                badge.setAttribute('aria-label', `${result.count} rewards available to redeem`);
            });
            if (result.summary) {
                document.querySelectorAll('[data-reward-summary]').forEach((element) => {
                    const value = result.summary[element.dataset.rewardSummary];
                    if (typeof value === 'number') element.textContent = `${new Intl.NumberFormat('en-PH').format(value)} pts`;
                    if (typeof value === 'string') element.textContent = value;
                });
                const points = document.querySelector('[data-reward-points]');
                if (points && typeof result.summary.current === 'number') {
                    points.textContent = `${new Intl.NumberFormat('en-PH').format(result.summary.current)} pts`;
                }
                const tier = document.querySelector('[data-reward-tier] .badge');
                if (tier && typeof result.summary.tier_label === 'string') {
                    tier.classList.remove('text-bg-danger', 'text-bg-secondary', 'text-bg-warning');
                    tier.classList.add(result.summary.tier === 'gold' ? 'text-bg-warning'
                        : result.summary.tier === 'silver' ? 'text-bg-secondary' : 'text-bg-danger');
                    tier.textContent = `[${result.summary.tier_label}]`;
                }
                if (typeof result.summary.current === 'number' && typeof result.summary.tier_label === 'string') {
                    source.setAttribute('aria-label', `My rewards: ${result.summary.current} points, ${result.summary.tier_label} tier`);
                }
            }
            if (content && typeof result.html === 'string'
                && !document.body.classList.contains('confirm-modal-open')
                && !content.contains(document.activeElement)) {
                const next = new DOMParser().parseFromString(result.html, 'text/html')
                    .querySelector('[data-rewards-live-content]');
                if (!next) throw new Error('Rewards refresh content is missing.');
                if (content.innerHTML !== next.innerHTML) content.innerHTML = next.innerHTML;
            }
        } catch (error) {
            console.error('Unable to refresh rewards:', error);
        } finally {
            pending = false;
        }
    }

    window.setInterval(refresh, 30000);
    document.addEventListener('visibilitychange', () => {
        if (!document.hidden) void refresh();
    });
})();

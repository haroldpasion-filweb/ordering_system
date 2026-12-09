(() => {
    // Shows the live price while a customer picks drink options on a product card.
    document.querySelectorAll('[data-drink-options]').forEach((panel) => {
        const base = Number(panel.dataset.basePrice || 0);
        const total = panel.querySelector('[data-drink-total]');
        if (!total) {
            return;
        }
        const format = new Intl.NumberFormat(document.documentElement.lang || 'en-PH', {
            style: 'currency',
            currency: 'PHP',
        });
        const update = () => {
            let price = base;
            panel.querySelectorAll('input:checked').forEach((input) => {
                price += Number(input.dataset.price || 0);
            });
            total.textContent = format.format(Math.max(0, price));
        };
        panel.addEventListener('change', update);
        update();
    });
})();

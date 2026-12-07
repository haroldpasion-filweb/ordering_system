(() => {
    const body = document.getElementById('cafebara-cart-body');
    const drawer = document.getElementById('cafebara-cart-offcanvas');
    if (!body || !drawer || typeof fetch !== 'function') {
        return;
    }

    function showFeedback(message, isError = false) {
        const feedback = body.querySelector('[data-cart-feedback]');
        if (!feedback) {
            return;
        }
        feedback.textContent = message;
        feedback.classList.toggle('text-danger', isError);
        feedback.classList.toggle('text-success', !isError);
    }

    function showPageFeedback(message, isError = false) {
        const feedback = document.querySelector('[data-cart-page-feedback]');
        if (!feedback) {
            return;
        }
        feedback.textContent = message;
        feedback.hidden = message === '';
        feedback.classList.toggle('text-danger', isError);
        feedback.classList.toggle('text-success', !isError);
    }

    function applyCartPage(data) {
        const page = document.querySelector('[data-cart-page]');
        if (!page || !data.page) {
            return;
        }

        const lines = new Map(data.page.lines.map((line) => [String(line.product_id), line]));
        page.querySelectorAll('[data-cart-item]').forEach((item) => {
            const line = lines.get(item.dataset.cartItem);
            if (!line) {
                item.remove();
                return;
            }
            const quantity = item.querySelector('[data-cart-quantity]');
            const subtotal = item.querySelector('[data-cart-subtotal]');
            if (quantity) quantity.value = String(line.quantity);
            if (subtotal) subtotal.textContent = line.subtotal;
        });

        const count = Number(data.page.count ?? 0);
        const countValue = page.querySelector('[data-cart-page-count]');
        const totalValue = page.querySelector('[data-cart-page-total]');
        const filled = page.querySelector('[data-cart-page-filled]');
        const empty = page.querySelector('[data-cart-page-empty]');
        if (countValue) countValue.textContent = String(count);
        if (totalValue) totalValue.textContent = data.page.total;
        if (filled) filled.hidden = count === 0;
        if (empty) empty.hidden = count !== 0;
        showPageFeedback(data.message || 'Cart updated.');
    }

    function showToast(message, count) {
        const toast = document.getElementById('cafebara-cart-toast');
        if (!toast || !window.bootstrap?.Toast) {
            return;
        }
        const label = toast.querySelector('[data-cart-toast-message]');
        const items = Number(count ?? 0);
        if (label) {
            label.textContent = message + ' Cart: ' + items + ' item' + (items === 1 ? '' : 's') + '.';
        }
        window.bootstrap.Toast.getOrCreateInstance(toast, {delay: 4000}).show();
    }

    function applyCart(data) {
        body.innerHTML = data.html || '';
        document.querySelectorAll('[data-cart-count]').forEach((badge) => {
            badge.textContent = String(data.count ?? 0);
            badge.classList.toggle('d-none', Number(data.count ?? 0) === 0);
            badge.classList.remove('cafebara-cart-bump');
            void badge.offsetWidth;
            badge.classList.add('cafebara-cart-bump');
        });
        applyCartPage(data);
        if (data.message) {
            showFeedback(data.message);
            if (!data.page) {
                showToast(data.message, data.count);
            }
        }
    }

    async function requestCart(url, options = {}, form = null) {
        const controls = form ? [...form.querySelectorAll('button, input, select')] : [];
        const previousDisabled = controls.map((control) => control.disabled);
        const pageRequest = form?.dataset.cartPage === '1';
        if (form) {
            form.setAttribute('aria-busy', 'true');
            controls.forEach((control) => { control.disabled = true; });
        }
        if (pageRequest) {
            showPageFeedback('Updating cart…');
        }

        try {
            const response = await fetch(url, {
                credentials: 'same-origin',
                cache: 'no-store',
                ...options,
                headers: {
                    'X-Requested-With': 'XMLHttpRequest',
                    ...(options.headers || {}),
                },
            });
            if (!response.ok) {
                throw new Error('Cart request failed.');
            }
            applyCart(await response.json());
        } catch (error) {
            const message = 'Your cart could not be updated. Please try again.';
            showFeedback(message, true);
            if (pageRequest) {
                showPageFeedback(message, true);
            }
        } finally {
            if (form?.isConnected) {
                form.removeAttribute('aria-busy');
                controls.forEach((control, index) => { control.disabled = previousDisabled[index]; });
            }
        }
    }

    document.addEventListener('submit', (event) => {
        const form = event.target instanceof HTMLFormElement ? event.target : null;
        if (!form) {
            return;
        }

        const quantityInput = form.dataset.quantitySource
            ? document.querySelector(form.dataset.quantitySource)
            : null;
        const hiddenQuantity = form.querySelector('input[name="quantity"]');
        if (quantityInput && hiddenQuantity) {
            const value = Number(quantityInput.value) || 1;
            hiddenQuantity.value = String(Math.min(99, Math.max(1, value)));
        }

        if (form.dataset.cartAjax === '1') {
            if (!('submitter' in event)) {
                return;
            }
            event.preventDefault();
            const formData = new FormData(form);
            const submitter = event.submitter;
            if (submitter && submitter.name) {
                formData.set(submitter.name, submitter.value);
            }
            requestCart(form.action, {
                method: 'POST',
                body: formData,
            }, form);
            return;
        }

        const favoriteButton = form.querySelector('[data-favorite-button]');
        if (favoriteButton) {
            favoriteButton.classList.add('cafebara-favorite-pulse');
        }
    });

    drawer.addEventListener('show.bs.offcanvas', () => {
        requestCart(drawer.dataset.cartSummaryUrl);
    });
})();

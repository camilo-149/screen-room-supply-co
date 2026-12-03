document.addEventListener('DOMContentLoaded', () => {
    let toastEl = document.querySelector('.cart-flash-toast');
    if (!toastEl) {
        toastEl = document.createElement('div');
        toastEl.className = 'cart-flash-toast';
        toastEl.setAttribute('role', 'status');
        toastEl.setAttribute('aria-live', 'polite');
        document.body.appendChild(toastEl);
    } else if (toastEl.textContent.trim() !== '') {
        requestAnimationFrame(() => toastEl.classList.add('show'));
        setTimeout(() => toastEl.classList.remove('show'), 3500);
    }

    let hideTimer = null;

    function showToast(message) {
        toastEl.innerHTML = '';
        toastEl.appendChild(document.createTextNode(message + ' '));

        const link = document.createElement('a');
        link.href = 'cart.php';
        link.textContent = 'View Cart';
        toastEl.appendChild(link);

        toastEl.classList.add('show');
        clearTimeout(hideTimer);
        hideTimer = setTimeout(() => {
            toastEl.classList.remove('show');
        }, 3500);
    }

    // Prevent parent <a> card wrappers from navigating or scrolling to #
    document.addEventListener('click', (e) => {
        const btn = e.target.closest('button[type="submit"]');
        if (!btn) return;
        const form = btn.closest('form');
        if (form && (form.getAttribute('action') || '').includes('cart_action.php')) {
            e.stopPropagation();
        }
    }, true);

    document.addEventListener('submit', async (e) => {
        const form = e.target;
        if (!(form instanceof HTMLFormElement)) return;

        const rawAction = form.getAttribute('action') || '';
        if (!rawAction.includes('cart_action.php')) return;

        const actionInput = form.querySelector('input[name="action"]');
        if (actionInput && actionInput.value !== 'add') return;

        e.preventDefault();
        e.stopPropagation();

        if (form.dataset.busy === '1') return;
        form.dataset.busy = '1';

        const savedScrollX = window.scrollX;
        const savedScrollY = window.scrollY;

        try {
            const response = await fetch('cart_action.php', {
                method: 'POST',
                headers: {
                    'X-Requested-With': 'XMLHttpRequest',
                    'Accept': 'application/json'
                },
                body: new FormData(form)
            });

            const text = await response.text();
            const data = JSON.parse(text);

            document.querySelectorAll('.cart-count-pill').forEach((pill) => {
                pill.textContent = data.cart_count;
            });

            if (data.message) {
                showToast(data.message);
            }
        } catch (err) {
            console.error('Cart AJAX error:', err);
            showToast('Could not update cart.');
        } finally {
            delete form.dataset.busy;
            window.scrollTo(savedScrollX, savedScrollY);
        }
    }, true);
});
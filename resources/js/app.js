import './bootstrap';
import Chart from 'chart.js/auto';

window.Chart = Chart;

function initConfirmDialogs() {
    const dialog = document.getElementById('confirm-dialog');

    if (!dialog) {
        return;
    }

    const messageEl = dialog.querySelector('[data-confirm-message]');
    const confirmBtn = dialog.querySelector('[data-confirm-accept]');
    const cancelBtn = dialog.querySelector('[data-confirm-cancel]');
    let pendingForm = null;

    const open = (form) => {
        pendingForm = form;
        messageEl.textContent = form.dataset.confirm;
        dialog.style.display = 'flex';
        confirmBtn.focus();
    };

    const close = () => {
        pendingForm = null;
        dialog.style.display = 'none';
    };

    // Any form with data-confirm="Message" asks first.
    document.addEventListener('submit', (event) => {
        const form = event.target;

        if (!(form instanceof HTMLFormElement) || !form.dataset.confirm) {
            return;
        }

        if (form.dataset.confirmAccepted === '1') {
            delete form.dataset.confirmAccepted;

            return;
        }

        event.preventDefault();
        open(form);
    });

    confirmBtn.addEventListener('click', () => {
        if (!pendingForm) {
            return;
        }

        const form = pendingForm;
        form.dataset.confirmAccepted = '1';
        close();
        form.requestSubmit();
    });

    cancelBtn.addEventListener('click', close);

    dialog.addEventListener('click', (event) => {
        if (event.target === dialog) {
            close();
        }
    });

    document.addEventListener('keydown', (event) => {
        if (event.key === 'Escape' && dialog.style.display === 'flex') {
            close();
        }
    });
}

if (document.readyState === 'loading') {
    document.addEventListener('DOMContentLoaded', initConfirmDialogs);
} else {
    initConfirmDialogs();
}

/**
 * ReachMail Core Helper & Toast Notification System
 */
window.ReachMail = {
    toast: function(message, type = 'success') {
        const container = document.getElementById('rm-toast-container');
        if (!container) return;

        const isError = type === 'danger' || type === 'error';
        const toastEl = document.createElement('div');
        toastEl.className = `toast rm-toast ${isError ? 'rm-toast-error' : 'rm-toast-success'} border-0 shadow-lg mb-2`;
        toastEl.setAttribute('role', 'alert');
        toastEl.setAttribute('aria-live', 'assertive');
        toastEl.setAttribute('aria-atomic', 'true');

        toastEl.innerHTML = `
            <div class="d-flex align-items-start p-3">
                <div class="rm-toast-icon-wrap me-3 flex-shrink-0">
                    <i class="bi ${isError ? 'bi-exclamation-octagon' : 'bi-check2-circle'}"></i>
                </div>
                <div class="flex-grow-1 me-2">
                    <div class="fw-bold text-dark mb-1" style="font-size: 0.92rem; letter-spacing: -0.01em;">${isError ? 'Notice' : 'Success'}</div>
                    <div class="text-secondary small" style="font-size: 0.85rem; line-height: 1.45;">${message}</div>
                </div>
                <button type="button" class="btn-close flex-shrink-0" data-bs-dismiss="toast" aria-label="Close" style="font-size: 0.75rem;"></button>
            </div>
        `;

        container.appendChild(toastEl);
        const bsToast = new bootstrap.Toast(toastEl, { delay: 4500 });
        bsToast.show();
        toastEl.addEventListener('hidden.bs.toast', () => toastEl.remove());
    },

    confirmAction: function(formSelector, message = 'Are you sure you want to proceed with this action?') {
        if (confirm(message)) {
            document.querySelector(formSelector).submit();
        }
    }
};

document.addEventListener('DOMContentLoaded', () => {
    // Mobile sidebar toggle handler
    const sidebarToggle = document.getElementById('rm-sidebar-toggle');
    const sidebar = document.querySelector('.rm-sidebar');
    if (sidebarToggle && sidebar) {
        sidebarToggle.addEventListener('click', () => {
            sidebar.classList.toggle('show');
        });
    }
});

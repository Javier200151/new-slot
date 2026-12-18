document.addEventListener('click', (event) => {
    const button = event.target.closest('[data-stat-badge-open]');
    if (button) {
        const dialog = document.getElementById(button.dataset.statBadgeOpen);
        if (dialog && typeof dialog.showModal === 'function' && !dialog.open) dialog.showModal();
        return;
    }
    const dialog = event.target.closest('dialog.sqa-stat-badge-dialog');
    if (dialog && event.target === dialog) {
        const r = dialog.getBoundingClientRect();
        if (event.clientX < r.left || event.clientX > r.right || event.clientY < r.top || event.clientY > r.bottom) dialog.close();
    }
});

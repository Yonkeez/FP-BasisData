document.addEventListener('DOMContentLoaded', function () {
    const autoAlerts = document.querySelectorAll('.alert[data-auto-dismiss="true"]');
    autoAlerts.forEach(function (alertEl) {
        setTimeout(function () {
            if (window.bootstrap && window.bootstrap.Alert) {
                const instance = window.bootstrap.Alert.getOrCreateInstance(alertEl);
                instance.close();
            } else {
                alertEl.remove();
            }
        }, 4500);
    });

    document.querySelectorAll('form[data-confirm]').forEach(function (formEl) {
        formEl.addEventListener('submit', function (event) {
            const msg = formEl.getAttribute('data-confirm') || 'Apakah Anda yakin ingin melanjutkan?';
            if (!window.confirm(msg)) {
                event.preventDefault();
            }
        });
    });
});
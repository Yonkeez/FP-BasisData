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
});
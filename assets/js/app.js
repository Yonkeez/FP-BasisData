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

    const themeBtn = document.getElementById('themeToggleBtn');
    const syncThemeButton = function (theme) {
        if (!themeBtn) return;
        const icon = themeBtn.querySelector('i');
        const label = themeBtn.querySelector('.theme-label');
        if (theme === 'dark') {
            if (icon) icon.className = 'bi bi-sun-fill';
            if (label) label.textContent = 'Light';
            themeBtn.setAttribute('title', 'Beralih ke Mode Terang');
        } else {
            if (icon) icon.className = 'bi bi-moon-stars-fill';
            if (label) label.textContent = 'Dark';
            themeBtn.setAttribute('title', 'Beralih ke Mode Gelap');
        }
    };

    const currentTheme = document.documentElement.getAttribute('data-bs-theme') || 'light';
    syncThemeButton(currentTheme);

    if (themeBtn) {
        themeBtn.addEventListener('click', function () {
            const active = document.documentElement.getAttribute('data-bs-theme') === 'dark' ? 'dark' : 'light';
            const next = active === 'dark' ? 'light' : 'dark';
            document.documentElement.setAttribute('data-bs-theme', next);
            try {
                localStorage.setItem('rental_ps_theme', next);
            } catch (e) {}
            syncThemeButton(next);
        });
    }
});
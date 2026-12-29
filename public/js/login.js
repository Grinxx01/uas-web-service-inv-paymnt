/* Login page interactions: fill demo accounts, toggle password visibility, loading state */
(function () {
    'use strict';

    const email = document.getElementById('email');
    const password = document.getElementById('password');
    const form = document.getElementById('loginForm');
    const submit = document.getElementById('loginSubmit');

    document.querySelectorAll('.demo-fill').forEach((button) => {
        button.addEventListener('click', () => {
            if (email) email.value = button.dataset.email || '';
            if (password) password.value = 'password';
            if (email) email.focus();
            document.querySelectorAll('.demo-fill').forEach((b) => {
                b.style.background = '';
            });
            button.style.background = 'var(--lime)';
        });
    });

    const toggle = document.getElementById('togglePassword');
    const icon = document.getElementById('togglePasswordIcon');
    if (toggle && password) {
        toggle.addEventListener('click', () => {
            const isPassword = password.type === 'password';
            password.type = isPassword ? 'text' : 'password';
            if (icon) icon.className = isPassword ? 'bi bi-eye-slash' : 'bi bi-eye';
        });
    }

    if (form && submit) {
        form.addEventListener('submit', () => {
            submit.disabled = true;
            submit.innerHTML = '<span class="spin"><i class="bi bi-arrow-repeat"></i></span> Memverifikasi…';
        });
    }
})();

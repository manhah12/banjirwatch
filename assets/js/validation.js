/**
 * Client-Side Form Validation (Criteria B(a))
 */
(function () {
    'use strict';

    document.querySelectorAll('form.needs-validation').forEach((form) => {
        const mode = form.dataset.validate || '';

        const runCustomChecks = () => {
            if (mode === 'register') {
                const pwd = form.querySelector('#password');
                const confirm = form.querySelector('#confirm_password');
                if (pwd && confirm) {
                    confirm.setCustomValidity(confirm.value !== pwd.value ? 'Passwords do not match.' : '');
                }
                const phone = form.querySelector('#phone');
                if (phone) {
                    const v = phone.value.trim();
                    phone.setCustomValidity(v !== '' && !/^[0-9\-\+\s]{8,20}$/.test(v) ? 'Invalid phone format.' : '');
                }
            }
            if (mode === 'aid') {
                const phone = form.querySelector('#contact_phone');
                if (phone) {
                    const v = phone.value.trim();
                    phone.setCustomValidity(!/^[0-9\-\+\s]{8,20}$/.test(v) ? 'Enter a valid phone number.' : '');
                }
            }
            if (mode === 'report') {
                const img = form.querySelector('#image_url');
                if (img) {
                    img.setCustomValidity(!/^https?:\/\/.+/i.test(img.value.trim()) ? 'Enter a valid http(s) URL.' : '');
                }
            }
        };

        form.addEventListener('input', () => {
            runCustomChecks();
            if (form.classList.contains('was-validated')) form.checkValidity();
        });

        form.addEventListener('submit', (e) => {
            runCustomChecks();
            if (!form.checkValidity()) {
                e.preventDefault();
                e.stopPropagation();
            }
            form.classList.add('was-validated');
        });
    });

    // Quick-fill demo credentials on login page
    document.querySelectorAll('.demo-fill-btn').forEach((btn) => {
        btn.addEventListener('click', () => {
            const emailEl = document.getElementById('email');
            const passEl = document.getElementById('password');
            if (emailEl && passEl) {
                emailEl.value = btn.dataset.email || '';
                passEl.value = btn.dataset.pass || '';
                emailEl.focus();
            }
        });
    });

    // Real photo presets on report_form.php
    const presetButtons = document.querySelectorAll('.photo-preset-btn');
    const imageInput = document.getElementById('image_url');
    if (presetButtons.length && imageInput) {
        presetButtons.forEach((btn) => {
            btn.addEventListener('click', () => {
                imageInput.value = btn.dataset.url || '';
                imageInput.setCustomValidity('');
                presetButtons.forEach((b) => b.classList.remove('selected'));
                btn.classList.add('selected');
            });
        });
    }
})();

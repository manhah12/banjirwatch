/**
 * Client-Side Form Validation (Criteria B(a))
 */
(function () {
    'use strict';

    const PHONE_RX = /^[0-9\-\+\s]{8,20}$/;
    const isValidPhone = (val) => {
        if (!PHONE_RX.test(val)) return false;
        const digits = val.replace(/\D/g, '').length;
        return digits >= 7 && digits <= 15;
    };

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
                    phone.setCustomValidity(v !== '' && !isValidPhone(v) ? 'Invalid phone format (7–15 digits).' : '');
                }
            }
            if (mode === 'profile') {
                const pwd = form.querySelector('#new_password');
                const confirm = form.querySelector('#confirm_password');
                if (pwd && confirm) {
                    const pv = pwd.value;
                    pwd.setCustomValidity(pv !== '' && pv.length < 6 ? 'New password must be at least 6 characters.' : '');
                    confirm.setCustomValidity(confirm.value !== pv ? 'Passwords do not match.' : '');
                }
                const phone = form.querySelector('#phone');
                if (phone) {
                    const v = phone.value.trim();
                    phone.setCustomValidity(v !== '' && !isValidPhone(v) ? 'Invalid phone format (7–15 digits).' : '');
                }
            }
            if (mode === 'admin-user' || mode === 'admin-user-edit') {
                const phone = form.querySelector('input[name="phone"]');
                if (phone) {
                    const v = phone.value.trim();
                    phone.setCustomValidity(v !== '' && !isValidPhone(v) ? 'Invalid phone format (7–15 digits).' : '');
                }
            }
            if (mode === 'aid') {
                const phone = form.querySelector('#contact_phone');
                if (phone) {
                    const v = phone.value.trim();
                    phone.setCustomValidity(!isValidPhone(v) ? 'Enter a valid phone number (7–15 digits).' : '');
                }
                const notes = form.querySelector('#notes');
                if (notes) {
                    notes.setCustomValidity(notes.value.trim().length > 300 ? 'Notes must be 300 characters or fewer.' : '');
                }
            }
            if (mode === 'note') {
                const notes = form.querySelector('input[name="notes"]');
                if (notes) {
                    notes.setCustomValidity(notes.value.trim().length > 300 ? 'Note must be 300 characters or fewer.' : '');
                }
            }
            if (mode === 'report') {
                const img = form.querySelector('#image_url');
                if (img) {
                    const v = img.value.trim();
                    img.setCustomValidity((!/^https?:\/\/.+/i.test(v) || v.length > 500) ? 'Enter a valid http(s) URL (max 500 chars).' : '');
                }
                const pps = form.querySelector('#pps_shelter');
                if (pps) {
                    pps.setCustomValidity(pps.value.trim().length > 140 ? 'Max 140 characters.' : '');
                }
            }
        };

        const handleFieldUpdate = (e) => {
            if (e.target && e.target.classList) {
                e.target.classList.remove('is-invalid');
            }
            runCustomChecks();
            if (form.classList.contains('was-validated')) form.checkValidity();
        };

        form.addEventListener('input', handleFieldUpdate);
        form.addEventListener('change', handleFieldUpdate);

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
                emailEl.classList.remove('is-invalid');
                passEl.classList.remove('is-invalid');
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
                imageInput.classList.remove('is-invalid');
                presetButtons.forEach((b) => b.classList.remove('selected'));
                btn.classList.add('selected');
            });
        });
    }
})();

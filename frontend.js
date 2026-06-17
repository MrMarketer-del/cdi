/**
 * CDI Designer Application — Frontend JavaScript
 * Vanilla JS, no jQuery dependency
 */

(function () {
    'use strict';

    // ============================================
    // LOCATION SELECTOR
    // ============================================
    const cards = document.querySelectorAll('.cdi-location-card');
    const form = document.getElementById('cdi-application-form');
    const locationInput = document.getElementById('cdi_location');
    const additionalInfoNum = document.getElementById('additional-info-num');
    const complianceNum = document.getElementById('compliance-num');

    // NJ sections
    const njSections = document.querySelectorAll('.cdi-nj-only');
    // Non-NJ sections
    const nonNjSections = document.querySelectorAll('.cdi-non-nj-only');

    cards.forEach(function (card) {
        card.addEventListener('click', selectLocation);
        card.addEventListener('keydown', function (e) {
            if (e.key === 'Enter' || e.key === ' ') {
                e.preventDefault();
                selectLocation.call(card);
            }
        });
    });

    function selectLocation() {
        var location = this.dataset.location;

        // Update cards
        cards.forEach(function (c) {
            c.classList.remove('selected');
            c.setAttribute('aria-pressed', 'false');
        });
        this.classList.add('selected');
        this.setAttribute('aria-pressed', 'true');

        // Set hidden input
        if (locationInput) locationInput.value = location;

        // Show/hide conditional sections
        if (location === 'nj') {
            njSections.forEach(function (s) { s.style.display = ''; });
            nonNjSections.forEach(function (s) { s.style.display = 'none'; });
            if (additionalInfoNum) additionalInfoNum.textContent = '6';
            if (complianceNum) complianceNum.textContent = '7';
        } else {
            njSections.forEach(function (s) { s.style.display = 'none'; });
            nonNjSections.forEach(function (s) { s.style.display = ''; });
            if (additionalInfoNum) additionalInfoNum.textContent = '7';
            if (complianceNum) complianceNum.textContent = '8';
        }

        // Show the form
        if (form && form.style.display === 'none') {
            form.style.display = '';
            // Smooth scroll to form
            setTimeout(function () {
                form.scrollIntoView({ behavior: 'smooth', block: 'start' });
            }, 100);
        }
    }

    // ============================================
    // SUBMISSION DATE AUTO-FILL
    // ============================================
    var submissionDateField = document.getElementById('submission_date');
    if (submissionDateField) {
        var now = new Date();
        var options = { year: 'numeric', month: 'long', day: 'numeric' };
        submissionDateField.value = now.toLocaleDateString('en-US', options);
    }

    // ============================================
    // SIGNATURE CANVAS
    // ============================================
    var canvas = document.getElementById('cdi-signature-canvas');
    var signatureData = document.getElementById('cdi-signature-data');
    var clearBtn = document.getElementById('cdi-clear-signature');
    var sigStatus = document.getElementById('cdi-signature-status');
    var sigContainer = canvas ? canvas.parentElement : null;

    if (canvas) {
        var ctx = canvas.getContext('2d');
        var isDrawing = false;
        var hasSigned = false;
        var lastX = 0;
        var lastY = 0;

        // Ensure canvas resolution matches display size
        function resizeCanvas() {
            var rect = canvas.getBoundingClientRect();
            var dpr = window.devicePixelRatio || 1;
            // Save current drawing
            var imageData = ctx.getImageData(0, 0, canvas.width, canvas.height);
            canvas.width = rect.width * dpr;
            canvas.height = rect.height * dpr;
            ctx.scale(dpr, dpr);
            ctx.putImageData(imageData, 0, 0);
            ctx.strokeStyle = '#333';
            ctx.lineWidth = 2;
            ctx.lineCap = 'round';
            ctx.lineJoin = 'round';
        }

        function initCanvas() {
            var rect = canvas.getBoundingClientRect();
            var dpr = window.devicePixelRatio || 1;
            canvas.width = rect.width * dpr;
            canvas.height = rect.height * dpr;
            ctx.scale(dpr, dpr);
            ctx.strokeStyle = '#333333';
            ctx.lineWidth = 2;
            ctx.lineCap = 'round';
            ctx.lineJoin = 'round';
        }

        initCanvas();

        function getPos(e, el) {
            var rect = el.getBoundingClientRect();
            var dpr = window.devicePixelRatio || 1;
            var clientX, clientY;
            if (e.touches && e.touches.length > 0) {
                clientX = e.touches[0].clientX;
                clientY = e.touches[0].clientY;
            } else {
                clientX = e.clientX;
                clientY = e.clientY;
            }
            return {
                x: (clientX - rect.left),
                y: (clientY - rect.top)
            };
        }

        function startDraw(e) {
            e.preventDefault();
            isDrawing = true;
            var pos = getPos(e, canvas);
            lastX = pos.x;
            lastY = pos.y;
            ctx.beginPath();
            ctx.moveTo(lastX, lastY);
        }

        function draw(e) {
            if (!isDrawing) return;
            e.preventDefault();
            var pos = getPos(e, canvas);
            ctx.lineTo(pos.x, pos.y);
            ctx.stroke();
            lastX = pos.x;
            lastY = pos.y;
        }

        function stopDraw(e) {
            if (!isDrawing) return;
            isDrawing = false;
            ctx.closePath();

            // Check if canvas has content
            var pixelData = ctx.getImageData(0, 0, canvas.width, canvas.height).data;
            var hasContent = false;
            for (var i = 3; i < pixelData.length; i += 4) {
                if (pixelData[i] > 0) { hasContent = true; break; }
            }

            if (hasContent) {
                hasSigned = true;
                if (signatureData) signatureData.value = canvas.toDataURL('image/png');
                if (sigStatus) { sigStatus.textContent = 'Signed'; sigStatus.className = 'cdi-signature-status signed'; }
                if (sigContainer) sigContainer.classList.add('has-signature');
            }
        }

        // Mouse events
        canvas.addEventListener('mousedown', startDraw);
        canvas.addEventListener('mousemove', draw);
        canvas.addEventListener('mouseup', stopDraw);
        canvas.addEventListener('mouseleave', stopDraw);

        // Touch events
        canvas.addEventListener('touchstart', startDraw, { passive: false });
        canvas.addEventListener('touchmove', draw, { passive: false });
        canvas.addEventListener('touchend', stopDraw);

        // Clear button
        if (clearBtn) {
            clearBtn.addEventListener('click', function () {
                var rect = canvas.getBoundingClientRect();
                var dpr = window.devicePixelRatio || 1;
                ctx.clearRect(0, 0, canvas.width / dpr * dpr, canvas.height / dpr * dpr);
                hasSigned = false;
                if (signatureData) signatureData.value = '';
                if (sigStatus) { sigStatus.textContent = 'Not signed'; sigStatus.className = 'cdi-signature-status'; }
                if (sigContainer) {
                    sigContainer.classList.remove('has-signature');
                    sigContainer.classList.remove('has-error');
                }
            });
        }
    }

    // ============================================
    // FORM SUBMISSION
    // ============================================
    if (form) {
        form.addEventListener('submit', handleSubmit);
    }

    function handleSubmit(e) {
        e.preventDefault();

        // Client-side validation
        var errors = validateForm();
        if (errors.length > 0) {
            showErrors(errors);
            scrollToFirstError();
            return;
        }

        // Build FormData
        var formData = new FormData(form);
        formData.set('action', 'cdi_submit_application');
        formData.set('nonce', (window.CDI_DA && CDI_DA.nonce) ? CDI_DA.nonce : '');

        // Add signature
        var sig = document.getElementById('cdi-signature-data');
        if (sig && sig.value) {
            formData.set('signature', sig.value);
        }

        // Set loading state
        setLoading(true);
        hideErrors();

        fetch((window.CDI_DA && CDI_DA.ajax_url) ? CDI_DA.ajax_url : '/wp-admin/admin-ajax.php', {
            method: 'POST',
            body: formData,
            credentials: 'same-origin',
        })
        .then(function (response) {
            return response.json();
        })
        .then(function (data) {
            setLoading(false);
            if (data.success) {
                // Redirect to success page
                if (data.data && data.data.redirect) {
                    window.location.href = data.data.redirect;
                } else {
                    showSuccessInline(data.data ? data.data.app_number : '');
                }
            } else {
                var msg = (data.data && data.data.message) ? data.data.message : 'An error occurred. Please try again.';
                showErrors([msg]);
                scrollToFirstError();
            }
        })
        .catch(function (err) {
            setLoading(false);
            showErrors(['A network error occurred. Please check your connection and try again.']);
        });
    }

    // ============================================
    // FORM VALIDATION
    // ============================================
    function validateForm() {
        var errors = [];

        // Location
        var loc = locationInput ? locationInput.value : '';
        if (!loc) {
            errors.push('Please select your location (NJ or Non-NJ) at the top of the form.');
        }

        // Required text fields
        var required = [
            { id: 'company_name', label: 'Company Name' },
            { id: 'business_type', label: 'Business Type' },
            { id: 'contact_name', label: 'Contact Name' },
            { id: 'email', label: 'Email Address' },
            { id: 'phone', label: 'Phone' },
            { id: 'address', label: 'Street Address' },
            { id: 'city', label: 'City' },
            { id: 'state', label: 'State' },
            { id: 'zip', label: 'Zip Code' },
            { id: 'tax_id', label: 'Tax ID / EIN' },
        ];

        required.forEach(function (field) {
            var el = document.getElementById(field.id);
            if (el) {
                if (!el.value.trim()) {
                    errors.push(field.label + ' is required.');
                    el.classList.add('has-error');
                } else {
                    el.classList.remove('has-error');
                }
            }
        });

        // Email format
        var emailEl = document.getElementById('email');
        if (emailEl && emailEl.value && !isValidEmail(emailEl.value)) {
            errors.push('Please enter a valid email address.');
            emailEl.classList.add('has-error');
        }

        // Terms
        var termsEl = document.getElementById('terms_accepted');
        if (termsEl && !termsEl.checked) {
            errors.push('You must accept the Terms & Conditions.');
        }

        // Privacy
        var privacyEl = document.getElementById('privacy_accepted');
        if (privacyEl && !privacyEl.checked) {
            errors.push('You must accept the Privacy Policy.');
        }

        // Signature
        var sig = document.getElementById('cdi-signature-data');
        if (!sig || !sig.value) {
            errors.push('Digital signature is required. Please sign in the signature box.');
            if (sigContainer) sigContainer.classList.add('has-error');
        }

        // Typed name
        var typedName = document.getElementById('typed_name');
        if (!typedName || !typedName.value.trim()) {
            errors.push('Please type your full name to confirm your signature.');
            if (typedName) typedName.classList.add('has-error');
        }

        return errors;
    }

    function isValidEmail(email) {
        return /^[^\s@]+@[^\s@]+\.[^\s@]+$/.test(email);
    }

    // ============================================
    // UI HELPERS
    // ============================================
    function setLoading(loading) {
        var btn = document.getElementById('cdi-submit-btn');
        if (!btn) return;
        if (loading) {
            btn.disabled = true;
            btn.classList.add('loading');
        } else {
            btn.disabled = false;
            btn.classList.remove('loading');
        }
    }

    function showErrors(errors) {
        var errDiv = document.getElementById('cdi-form-errors');
        if (!errDiv) return;
        errDiv.innerHTML = '<strong>Please correct the following errors:</strong><ul>' +
            errors.map(function (e) { return '<li>' + escapeHtml(e) + '</li>'; }).join('') +
            '</ul>';
        errDiv.style.display = 'block';
    }

    function hideErrors() {
        var errDiv = document.getElementById('cdi-form-errors');
        if (errDiv) { errDiv.style.display = 'none'; errDiv.innerHTML = ''; }
    }

    function scrollToFirstError() {
        var errDiv = document.getElementById('cdi-form-errors');
        if (errDiv) {
            errDiv.scrollIntoView({ behavior: 'smooth', block: 'center' });
        } else {
            var firstErr = document.querySelector('.has-error');
            if (firstErr) firstErr.scrollIntoView({ behavior: 'smooth', block: 'center' });
        }
    }

    function showSuccessInline(appNumber) {
        var wrapper = document.querySelector('.cdi-application-wrapper');
        if (!wrapper) return;
        wrapper.innerHTML = '<div class="cdi-success-page">'
            + '<div class="cdi-success-icon"><svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 52 52" width="80" height="80"><circle cx="26" cy="26" r="25" fill="none" stroke="#4b5b71" stroke-width="2"/><path fill="none" stroke="#d4af37" stroke-width="3" stroke-linecap="round" stroke-linejoin="round" d="M14 27l8 8 16-16"/></svg></div>'
            + '<h2 class="cdi-success-title">Application Submitted!</h2>'
            + '<p class="cdi-success-subtitle">Thank you for applying for a CDI Wholesale Account.</p>'
            + '<div class="cdi-success-app-number"><span class="label">Your Application Number</span><span class="number">' + escapeHtml(appNumber) + '</span></div>'
            + '<p>You will receive a confirmation email shortly.</p>'
            + '</div>';
    }

    function escapeHtml(str) {
        var div = document.createElement('div');
        div.appendChild(document.createTextNode(String(str)));
        return div.innerHTML;
    }

    // Clear error state on input change
    document.querySelectorAll('.cdi-field input, .cdi-field select, .cdi-field textarea').forEach(function (el) {
        el.addEventListener('change', function () {
            this.classList.remove('has-error');
        });
        el.addEventListener('input', function () {
            if (this.value.trim()) this.classList.remove('has-error');
        });
    });

})();

/**
 * CDI Designer Application — Admin JavaScript
 */

(function ($) {
    'use strict';

    var ajaxUrl  = (window.CDI_DA_Admin && CDI_DA_Admin.ajax_url) ? CDI_DA_Admin.ajax_url : ajaxurl;
    var nonce    = (window.CDI_DA_Admin && CDI_DA_Admin.nonce) ? CDI_DA_Admin.nonce : '';

    // ============================================
    // TOAST NOTIFICATION
    // ============================================
    function showToast(message, type) {
        type = type || 'success';
        var toast = document.getElementById('cdi-toast');
        if (!toast) return;
        toast.textContent = message;
        toast.className = 'cdi-toast ' + type;
        // Force reflow
        void toast.offsetWidth;
        toast.classList.add('show');
        setTimeout(function () {
            toast.classList.remove('show');
        }, 4000);
    }

    // ============================================
    // MODAL MANAGEMENT
    // ============================================
    function openModal(modalId) {
        var modal = document.getElementById(modalId);
        if (!modal) return;
        modal.style.display = 'block';
        document.body.style.overflow = 'hidden';
        // Focus first interactive element
        setTimeout(function () {
            var firstFocus = modal.querySelector('button, textarea, input');
            if (firstFocus) firstFocus.focus();
        }, 100);
    }

    function closeModal(modalId) {
        var modal = document.getElementById(modalId);
        if (!modal) return;
        modal.style.display = 'none';
        document.body.style.overflow = '';
        // Clear textarea
        modal.querySelectorAll('textarea').forEach(function (ta) { ta.value = ''; });
    }

    function closeAllModals() {
        document.querySelectorAll('.cdi-modal').forEach(function (m) {
            m.style.display = 'none';
        });
        document.body.style.overflow = '';
    }

    // Close on overlay click
    document.addEventListener('click', function (e) {
        if (e.target.classList.contains('cdi-modal-overlay')) {
            closeAllModals();
        }
        if (e.target.classList.contains('cdi-modal-close') || e.target.classList.contains('cdi-modal-close-btn')) {
            closeAllModals();
        }
    });

    // Close on Escape
    document.addEventListener('keydown', function (e) {
        if (e.key === 'Escape') closeAllModals();
    });

    // ============================================
    // APPROVE BUTTON
    // ============================================
    document.addEventListener('click', function (e) {
        var btn = e.target.closest('.cdi-btn-approve');
        if (!btn) return;
        var appId    = btn.dataset.id;
        var compName = btn.dataset.name || '';

        var modal = document.getElementById('cdi-approve-modal');
        if (!modal) return;

        // Set company name in modal
        var nameEl = modal.querySelector('#approve-company-name');
        if (nameEl) nameEl.textContent = compName;

        // Set id on confirm button
        var confirmBtn = modal.querySelector('#cdi-confirm-approve');
        if (confirmBtn) confirmBtn.dataset.id = appId;

        openModal('cdi-approve-modal');
    });

    // Confirm approval
    document.addEventListener('click', function (e) {
        if (!e.target.matches('#cdi-confirm-approve')) return;
        var btn   = e.target;
        var appId = btn.dataset.id;
        var notes = (document.getElementById('approve-notes') || {}).value || '';

        btn.disabled = true;
        btn.textContent = 'Processing...';

        $.post(ajaxUrl, {
            action: 'cdi_approve_application',
            nonce:  nonce,
            app_id: appId,
            notes:  notes,
        }, function (response) {
            btn.disabled = false;
            btn.textContent = 'Approve Application';
            closeAllModals();
            if (response.success) {
                showToast(response.data.message || 'Application approved!', 'success');
                setTimeout(function () { location.reload(); }, 1500);
            } else {
                showToast((response.data && response.data.message) || 'Error processing approval.', 'error');
            }
        }).fail(function () {
            btn.disabled = false;
            btn.textContent = 'Approve Application';
            showToast('Network error. Please try again.', 'error');
        });
    });

    // ============================================
    // REJECT BUTTON
    // ============================================
    document.addEventListener('click', function (e) {
        var btn = e.target.closest('.cdi-btn-reject');
        if (!btn) return;
        var appId    = btn.dataset.id;
        var compName = btn.dataset.name || '';

        var modal = document.getElementById('cdi-reject-modal');
        if (!modal) return;

        var nameEl = modal.querySelector('#reject-company-name');
        if (nameEl) nameEl.textContent = compName;

        var confirmBtn = modal.querySelector('#cdi-confirm-reject');
        if (confirmBtn) confirmBtn.dataset.id = appId;

        openModal('cdi-reject-modal');
    });

    // Confirm rejection
    document.addEventListener('click', function (e) {
        if (!e.target.matches('#cdi-confirm-reject')) return;
        var btn   = e.target;
        var appId = btn.dataset.id;
        var notes = (document.getElementById('reject-notes') || {}).value || '';

        btn.disabled = true;
        btn.textContent = 'Processing...';

        $.post(ajaxUrl, {
            action: 'cdi_reject_application',
            nonce:  nonce,
            app_id: appId,
            notes:  notes,
        }, function (response) {
            btn.disabled = false;
            btn.textContent = 'Reject Application';
            closeAllModals();
            if (response.success) {
                showToast(response.data.message || 'Application rejected.', 'success');
                setTimeout(function () { location.reload(); }, 1500);
            } else {
                showToast((response.data && response.data.message) || 'Error processing rejection.', 'error');
            }
        }).fail(function () {
            btn.disabled = false;
            btn.textContent = 'Reject Application';
            showToast('Network error. Please try again.', 'error');
        });
    });

    // ============================================
    // RESEND CONFIRMATION
    // ============================================
    document.addEventListener('click', function (e) {
        var btn = e.target.closest('.cdi-btn-resend-confirm');
        if (!btn) return;
        var appId = btn.dataset.id;
        if (!appId) return;

        btn.disabled = true;
        var original = btn.textContent;
        btn.textContent = 'Sending...';

        $.post(ajaxUrl, {
            action: 'cdi_resend_confirmation',
            nonce:  nonce,
            app_id: appId,
        }, function (response) {
            btn.disabled = false;
            btn.textContent = original;
            if (response.success) {
                showToast(response.data.message || 'Email sent!', 'success');
            } else {
                showToast((response.data && response.data.message) || 'Error sending email.', 'error');
            }
        }).fail(function () {
            btn.disabled = false;
            btn.textContent = original;
            showToast('Network error.', 'error');
        });
    });

    // ============================================
    // RESEND ADMIN NOTIFICATION
    // ============================================
    document.addEventListener('click', function (e) {
        var btn = e.target.closest('.cdi-btn-resend-admin');
        if (!btn) return;
        var appId = btn.dataset.id;
        if (!appId) return;

        btn.disabled = true;
        var original = btn.textContent;
        btn.textContent = 'Sending...';

        $.post(ajaxUrl, {
            action: 'cdi_resend_admin_notification',
            nonce:  nonce,
            app_id: appId,
        }, function (response) {
            btn.disabled = false;
            btn.textContent = original;
            if (response.success) {
                showToast(response.data.message || 'Admin notification sent!', 'success');
            } else {
                showToast((response.data && response.data.message) || 'Error sending.', 'error');
            }
        }).fail(function () {
            btn.disabled = false;
            btn.textContent = original;
            showToast('Network error.', 'error');
        });
    });

    // ============================================
    // STATUS UPDATE (Quick)
    // ============================================
    document.addEventListener('click', function (e) {
        var btn = e.target.closest('.cdi-btn-status-update');
        if (!btn) return;
        var appId  = btn.dataset.id;
        var status = btn.dataset.status;
        if (!appId || !status) return;

        btn.disabled = true;
        var original = btn.textContent;
        btn.textContent = 'Updating...';

        $.post(ajaxUrl, {
            action: 'cdi_update_status',
            nonce:  nonce,
            app_id: appId,
            status: status,
        }, function (response) {
            btn.disabled = false;
            btn.textContent = original;
            if (response.success) {
                showToast(response.data.message || 'Status updated.', 'success');
                setTimeout(function () { location.reload(); }, 1000);
            } else {
                showToast((response.data && response.data.message) || 'Error.', 'error');
            }
        }).fail(function () {
            btn.disabled = false;
            btn.textContent = original;
            showToast('Network error.', 'error');
        });
    });

    // ============================================
    // SELECT ALL CHECKBOXES
    // ============================================
    var checkAll = document.getElementById('cdi-check-all');
    if (checkAll) {
        checkAll.addEventListener('change', function () {
            document.querySelectorAll('input[name="app_ids[]"]').forEach(function (cb) {
                cb.checked = checkAll.checked;
            });
        });
    }

    // ============================================
    // BULK ACTION AJAX (optional, form also works with standard POST)
    // ============================================
    // The bulk form uses standard HTML form POST for reliability
    // No AJAX override needed here

})(jQuery);

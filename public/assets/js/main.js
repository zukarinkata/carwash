/* ===== Global Utilities ===== */
function escapeHtml(text) {
    if (!text && text !== 0) return '';
    const div = document.createElement('div');
    div.textContent = text;
    return div.innerHTML;
}

function closeModal(id) {
    $('#' + id).removeClass('active').hide();
}

/**
 * تبدیل ارقام فارسی/عربی به انگلیسی + حذف جداکننده‌های هزارگان.
 * برای رفع خطای «value is not valid» در ورودی‌های عددی.
 */
function normalizeNumericText(value) {
    return String(value == null ? '' : value)
        .replace(/[۰-۹]/g, function(d) { return String('۰۱۲۳۴۵۶۷۸۹'.indexOf(d)); })
        .replace(/[٠-٩]/g, function(d) { return String('٠١٢٣٤٥٦٧٨٩'.indexOf(d)); })
        .replace(/٫/g, '.')
        .replace(/[,،٬\s]/g, '');
}

function showToast(message, type, timeout) {
    type = type || 'info';
    timeout = timeout || 4200;
    if (!message) return;

    var $container = $('#toastContainer');
    if (!$container.length) {
        $container = $('<div>', { id: 'toastContainer', class: 'toast-container', 'aria-live': 'polite' }).appendTo('body');
    }

    var icons = { success: 'fa-circle-check', error: 'fa-circle-exclamation', warning: 'fa-triangle-exclamation', info: 'fa-circle-info' };
    var $toast = $('<div>', { class: 'toast toast-' + type }).html('<i class="fas ' + (icons[type] || icons.info) + '"></i><span>' + escapeHtml(message) + '</span><button type="button" aria-label="بستن"><i class="fas fa-xmark"></i></button>');
    $container.append($toast);

    var close = function() {
        $toast.addClass('toast-hide');
        setTimeout(function() { $toast.remove(); }, 180);
    };
    $toast.find('button').on('click', close);
    setTimeout(close, timeout);
}

function setButtonLoading(button, loading, loadingText) {
    if (!button) return;
    if (loading) {
        if (!button.dataset.originalHtml) button.dataset.originalHtml = button.innerHTML;
        button.disabled = true;
        button.classList.add('is-loading');
        button.innerHTML = '<span class="btn-spinner"></span>' + escapeHtml(loadingText || 'در حال پردازش');
    } else {
        button.disabled = false;
        button.classList.remove('is-loading');
        if (button.dataset.originalHtml) {
            button.innerHTML = button.dataset.originalHtml;
            delete button.dataset.originalHtml;
        }
    }
}

function confirmAction(options) {
    options = options || {};
    var title = options.title || 'تایید عملیات';
    var message = options.message || 'ادامه می‌دهید؟';
    var confirmText = options.confirmText || 'تایید';
    var cancelText = options.cancelText || 'انصراف';
    var danger = !!options.danger;

    return new Promise(function(resolve) {
        var $overlay = $('<div>', { class: 'modal-overlay confirm-overlay active' }).css('display', 'flex').html('<div class="modal-box confirm-box" role="dialog" aria-modal="true">' +
            '<h3><i class="fas ' + (danger ? 'fa-triangle-exclamation' : 'fa-circle-question') + '"></i> ' + escapeHtml(title) + '</h3>' +
            '<p>' + escapeHtml(message) + '</p>' +
            '<div class="modal-btns"><button type="button" class="' + (danger ? 'btn-danger' : 'btn-confirm') + '" data-confirm-yes>' + escapeHtml(confirmText) + '</button><button type="button" class="btn-close" data-confirm-no>' + escapeHtml(cancelText) + '</button></div>' +
            '</div>').appendTo('body');

        function finish(value) {
            $overlay.removeClass('active').remove();
            $(document).off('keydown.confirmAction');
            resolve(value);
        }

        $overlay.on('click', '[data-confirm-yes]', function() { finish(true); });
        $overlay.on('click', '[data-confirm-no]', function() { finish(false); });
        $overlay.on('click', function(e) { if (e.target === this) finish(false); });
        $(document).on('keydown.confirmAction', function(e) {
            if (e.key === 'Escape') {
                finish(false);
            }
        });
    });
}

/* ===== Navigation (dropdown groups) ===== */
jQueryReady(function($) {

    if (Array.isArray(window.FLASH_MESSAGES)) {
        window.FLASH_MESSAGES.forEach(function(item) {
            showToast(item.message || item.msg || '', item.type || 'info');
        });
        window.FLASH_MESSAGES = [];
    }

    /* --- ورودی‌های عددی: پذیرش ارقام فارسی/عربی (رفع خطای value is not valid) ---
       کیبورد فارسی ارقام ۰-۹ تولید می‌کند ولی type=number فقط ارقام انگلیسی را
       می‌پذیرد. این ورودی‌ها به type=text با inputmode=decimal تبدیل می‌شوند و
       ارقام به‌صورت زنده نرمال می‌شوند. */
    function fixNumericInput(inp) {
        if (!inp || inp.dataset.numericFixed) return;
        inp.dataset.numericFixed = '1';
        inp.setAttribute('type', 'text');
        inp.setAttribute('inputmode', 'decimal');
        inp.classList.add('js-numeric');
        normalizeNumericField(inp);
    }
    function normalizeNumericField(el) {
        var fixed = normalizeNumericText(el.value);
        if (fixed !== el.value) {
            var pos = el.selectionStart;
            el.value = fixed;
            try { el.setSelectionRange(pos, pos); } catch (err) { /* noop */ }
        }
    }
    $('input[type="number"]').each(function() { fixNumericInput(this); });
    // پوشش فیلدهایی که به‌صورت پویا ساخته می‌شوند
    $(document).on('focusin', 'input[type="number"]', function() { fixNumericInput(this); });
    $(document).on('input change', 'input.js-numeric, input[type="number"]', function() {
        if (this.type === 'number') return;
        normalizeNumericField(this);
    });

    $(document).on('submit', 'form', function(e) {
        var form = this;
        if (form.dataset.noLoading === '1') return;
        var submitter = e.submitter || form.querySelector('button[type="submit"], input[type="submit"]');
        if (submitter && !submitter.disabled) {
            setButtonLoading(submitter, true, form.dataset.loadingText || 'در حال ثبت');
        }
    });

    /* --- Header nav dropdown groups --- */
    var $navGroups = $('.app-nav-group');

    function closeNavGroups($except) {
        $navGroups.each(function() {
            var $group = $(this);
            if ($except && $group.is($except)) return;
            $group.removeClass('open');
            $group.find('.app-nav-trigger').attr('aria-expanded', 'false');
        });
    }

    $navGroups.each(function() {
        var $group = $(this);
        var $trigger = $group.find('.app-nav-trigger');

        $trigger.on('click', function(e) {
            e.stopPropagation();
            var willOpen = !$group.hasClass('open');
            closeNavGroups(willOpen ? $group : null);
            $group.toggleClass('open', willOpen);
            $trigger.attr('aria-expanded', willOpen ? 'true' : 'false');
        });
    });

    $(document).on('click', function(e) {
        if (!$(e.target).closest('.app-nav-group').length) closeNavGroups();
    });

    $(document).on('keydown', function(e) {
        if (e.key === 'Escape') closeNavGroups();
    });

    /* --- User account dropdown --- */
    var $userWrap = $('#userMenuWrap');
    if ($userWrap.length) {
        var $userBtn = $('#userMenuBtn');
        $userBtn.on('click', function(e) {
            e.stopPropagation();
            var open = $userWrap.hasClass('open');
            closeNavGroups();
            $userWrap.toggleClass('open', !open);
            $userBtn.attr('aria-expanded', !open ? 'true' : 'false');
        });
        $(document).on('click', function(e) {
            if (!$(e.target).closest('#userMenuWrap').length) {
                $userWrap.removeClass('open');
                $userBtn.attr('aria-expanded', 'false');
            }
        });
        $(document).on('keydown', function(e) {
            if (e.key === 'Escape' && $userWrap.hasClass('open')) {
                $userWrap.removeClass('open');
                $userBtn.attr('aria-expanded', 'false');
            }
        });
    }

    /* Close modal on overlay click */
    $(document).on('click', '.modal-overlay', function(e) {
        if (e.target === this) $(this).removeClass('active').hide();
    });
});

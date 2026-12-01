(function () {
    'use strict';

    var cfg = window.marketcoDG || {};
    var $ = window.jQuery;
    var STORAGE_KEY = 'marketco_location';
    var SESSION_KEY = 'marketco_location';
    var SUPPRESS_KEY = 'marketco_location_suppressed_until';
    var NOTICE_DISMISS_KEY = 'marketco_notice_dismissed';
    var VERSION_KEY = 'marketco_cache_version';
    var DAY = 24 * 60 * 60 * 1000;
    var current = cfg.state || {};
    var toastTimer = null;

    function emptyState() {
        return {
            has_selection: false,
            in_zone: null,
            location_id: 0,
            location_name: '',
            axis_id: 0,
            axis_name: '',
            fee: 0,
            gifting: false,
            recipient_location_id: 0,
            recipient_location_name: '',
            recipient_axis_id: 0,
            recipient_axis_name: '',
            recipient_name: '',
            recipient_phone: '',
            recipient_address: '',
            pickup: false,
            checked_at: 0
        };
    }

    function safeParse(value) {
        try {
            return JSON.parse(value);
        } catch (error) {
            return null;
        }
    }

    function isMeaningfulState(state) {
        if (!state) {
            return false;
        }

        return !!(state.has_selection || state.location_id || state.gifting || state.recipient_location_id || state.pickup);
    }

    function readStorage() {
        var value = null;
        try {
            value = localStorage.getItem(STORAGE_KEY);
        } catch (error) {
            value = null;
        }
        return value ? safeParse(value) : null;
    }

    function persistState(state) {
        var record = Object.assign({}, emptyState(), state || {}, { saved_at: Date.now() });
        current = record;

        try {
            localStorage.setItem(STORAGE_KEY, JSON.stringify(record));
            sessionStorage.setItem(SESSION_KEY, JSON.stringify(record));
            if (false === record.in_zone && !record.gifting && !record.pickup) {
                localStorage.setItem(SUPPRESS_KEY, String(Date.now() + DAY));
                sessionStorage.setItem(SUPPRESS_KEY, String(Date.now() + DAY));
            }
        } catch (error) {
            return;
        }
    }

    function formatFee(state) {
        if (state && state.fee_formatted) {
            return state.fee_formatted;
        }
        return '₦' + Number((state && state.fee) || 0).toLocaleString('en-NG');
    }

    function isAllowed(state) {
        if (!cfg.guardEnabled) {
            return true;
        }
        if (cfg.pickupEnabled && state && state.pickup) {
            return true;
        }
        if (cfg.giftingEnabled && state && state.gifting && state.recipient_location_id && state.recipient_name && state.recipient_phone && state.recipient_address) {
            return true;
        }
        return !!(state && state.in_zone && state.location_id);
    }

    function buttonFallbackLabel(button) {
        if (button.classList.contains('product_type_variable')) {
            return cfg.strings.selectOptions || 'Select options';
        }

        return cfg.strings.addToCart || 'Add to cart';
    }

    function setBodyClass(name, enabled) {
        if (!document.body || !document.body.classList) {
            return;
        }
        if (enabled) {
            document.body.classList.add(name);
        } else {
            document.body.classList.remove(name);
        }
    }

    function hideManualSelector() {
        var manual = document.getElementById('marketco-manual-selector');
        if (manual) {
            manual.hidden = true;
        }
    }

    function isBlockedNoticeDismissed() {
        try {
            return sessionStorage.getItem(NOTICE_DISMISS_KEY) === '1';
        } catch (error) {
            return false;
        }
    }

    function dismissBlockedNotice() {
        try {
            sessionStorage.setItem(NOTICE_DISMISS_KEY, '1');
        } catch (error) {
            return;
        }
    }

    function clearBlockedNoticeDismissal() {
        try {
            sessionStorage.removeItem(NOTICE_DISMISS_KEY);
        } catch (error) {
            return;
        }
    }

    function applyUI(state, message) {
        current = Object.assign({}, emptyState(), state || current || {});
        var allowed = isAllowed(current);
        var status = '';

        if (current.gifting && current.recipient_location_name) {
            status = 'Gift delivery: ' + current.recipient_location_name;
        } else if (current.pickup) {
            status = 'Pickup selected';
        } else if (current.in_zone && current.location_name) {
            status = current.location_name + ' - ' + formatFee(current);
        } else if (false === current.in_zone) {
            status = 'Outside delivery areas';
        } else {
            status = 'No area selected';
        }

        Array.prototype.forEach.call(document.querySelectorAll('[data-marketco-selector]'), function (selector) {
            var select = selector.querySelector('.marketco-location-select');
            var label = selector.querySelector('[data-marketco-status]');
            if (select) {
                select.value = String(current.location_id || 0);
            }
            if (label) {
                label.textContent = status;
            }
        });

        Array.prototype.forEach.call(document.querySelectorAll('.marketco-recipient-select'), function (select) {
            select.value = String(current.recipient_location_id || 0);
        });

        Array.prototype.forEach.call(document.querySelectorAll('.marketco-pickup-checkbox'), function (checkbox) {
            checkbox.checked = !!current.pickup;
        });

        Array.prototype.forEach.call(document.querySelectorAll('.marketco-gift-toggle-checkbox'), function (checkbox) {
            checkbox.checked = !!current.gifting;
        });

        Array.prototype.forEach.call(document.querySelectorAll('[data-marketco-gift-form]'), function (form) {
            var panel = form.closest('.marketco-blocked-notice');
            var modal = form.closest('.marketco-modal');
            form.hidden = !(current.gifting || (modal && !modal.hidden));
            if (panel && panel.querySelector('.marketco-gift-toggle-checkbox')) {
                form.hidden = !panel.querySelector('.marketco-gift-toggle-checkbox').checked;
            }
        });

        var blockedLabel = cfg.strings.selectLocation || 'Select Delivery Location to Shop';
        var buttons = document.querySelectorAll('.add_to_cart_button, .single_add_to_cart_button, .ajax_add_to_cart, .product_type_simple, .product_type_variable');
        Array.prototype.forEach.call(buttons, function (button) {
            var original = button.getAttribute('data-marketco-original-html');
            var isBlockedLabel = button.textContent.trim() === blockedLabel;

            if (allowed) {
                if (isBlockedLabel) {
                    button.innerHTML = null !== original ? original : buttonFallbackLabel(button);
                    button.removeAttribute('data-marketco-original-html');
                }
                button.classList.remove('marketco-add-to-cart-disabled');
                button.removeAttribute('aria-disabled');
                button.disabled = false;
            } else {
                if (null === original) {
                    button.setAttribute('data-marketco-original-html', isBlockedLabel ? buttonFallbackLabel(button) : button.innerHTML);
                }
                button.textContent = blockedLabel;
                button.classList.add('marketco-add-to-cart-disabled');
                button.setAttribute('aria-disabled', 'true');
                button.disabled = true;
            }
        });

        setBodyClass('marketco-blocked', !allowed && !!cfg.guardEnabled);
        setBodyClass('marketco-outside', false === current.in_zone && !current.gifting && !current.pickup);
        setBodyClass('marketco-no-location', !current.has_selection && !!cfg.guardEnabled);

        if (allowed) {
            clearBlockedNoticeDismissal();
        }

        var notice = document.getElementById('marketco-blocked-notice');
        if (notice) {
            notice.hidden = allowed || isBlockedNoticeDismissed() || false === cfg.noticeBannerEnabled;
        }

        if (allowed && current.has_selection) {
            hideManualSelector();
        }

        if (message) {
            showToast(message);
        }
    }

    function showToast(message) {
        var toast = document.getElementById('marketco-toast');
        if (!toast || !message) {
            return;
        }
        toast.textContent = message;
        toast.hidden = false;
        window.clearTimeout(toastTimer);
        toastTimer = window.setTimeout(function () {
            toast.hidden = true;
        }, 4200);
    }

    function showPrompt() {
        var prompt = document.getElementById('marketco-geo-prompt');
        if (prompt) {
            prompt.hidden = false;
        }
    }

    function hidePrompt() {
        var prompt = document.getElementById('marketco-geo-prompt');
        if (prompt) {
            prompt.hidden = true;
        }
    }

    function dismissPrompt() {
        try {
            localStorage.setItem(SUPPRESS_KEY, String(Date.now() + DAY));
            sessionStorage.setItem(SUPPRESS_KEY, String(Date.now() + DAY));
        } catch (error) {
            hidePrompt();
            return;
        }
        hidePrompt();
    }

    function dismissBanner(kind) {
        if (kind === 'geo-prompt') {
            dismissPrompt();
            return;
        }

        if (kind === 'blocked-notice') {
            dismissBlockedNotice();
            var notice = document.getElementById('marketco-blocked-notice');
            if (notice) {
                notice.hidden = true;
            }
        }
    }

    function maybeShowPrompt() {
        if (!cfg.geoEnabled || !cfg.guardEnabled || isAllowed(current)) {
            return;
        }
        var suppressed = 0;
        try {
            suppressed = Number(localStorage.getItem(SUPPRESS_KEY) || 0);
        } catch (error) {
            suppressed = 0;
        }
        if (suppressed > Date.now()) {
            return;
        }
        showPrompt();
    }

    function refreshCartFragments() {
        if ($) {
            $(document.body).trigger('update_checkout');
            $(document.body).trigger('wc_update_cart');
            $(document.body).trigger('marketco:locationChanged', [current]);
        }
        document.dispatchEvent(new CustomEvent('marketco:locationChanged', { detail: current }));
    }

    function api(route, payload, ajaxAction) {
        var base = String(cfg.restUrl || '').replace(/\/$/, '');
        if (base) {
            return fetch(base + '/' + route, {
                method: 'POST',
                credentials: 'same-origin',
                headers: {
                    'Content-Type': 'application/json',
                    'X-WP-Nonce': String(cfg.nonce || '')
                },
                body: JSON.stringify(payload || {})
            }).then(function (response) {
                if (!response.ok) {
                    return response.json().catch(function () {
                        return { message: 'Request failed.' };
                    }).then(function (error) {
                        throw new Error(error.message || 'Request failed.');
                    });
                }
                return response.json();
            }).then(function (envelope) {
                if (!envelope || !envelope.success) {
                    throw new Error((envelope && envelope.data && envelope.data.message) || 'Request failed.');
                }
                return envelope.data;
            });
        }

        var body = new FormData();
        body.append('action', ajaxAction);
        body.append('nonce', String(cfg.ajaxNonce || ''));
        Object.keys(payload || {}).forEach(function (key) {
            body.append(key, String(payload[key]));
        });

        return fetch(String(cfg.ajaxUrl || ''), {
            method: 'POST',
            credentials: 'same-origin',
            body: body
        }).then(function (response) {
            return response.json();
        }).then(function (envelope) {
            if (!envelope || !envelope.success) {
                throw new Error((envelope && envelope.data && envelope.data.message) || 'Request failed.');
            }
            return envelope.data;
        });
    }

    function handleResult(result, fallbackMessage, silent) {
        if (!result || !result.state) {
            return;
        }
        persistState(result.state);
        applyUI(result.state, silent ? '' : (result.message || fallbackMessage));
        if (silent) {
            return;
        }
        refreshCartFragments();
        hidePrompt();
        hideManualSelector();
        hideModal();
    }

    function setLocation(locationId, silent) {
        if (!locationId) {
            return;
        }
        api('set-location', { location_id: locationId }, 'marketco_set_location')
            .then(function (result) {
                handleResult(result, undefined, silent);
            })
            .catch(function (error) {
                if (!silent) {
                    showToast(error.message);
                }
            });
    }

    function setPickup(enabled, silent) {
        api('set-pickup', { pickup: enabled ? 1 : 0 }, 'marketco_set_pickup')
            .then(function (result) {
                handleResult(result, enabled ? cfg.strings.pickupSelected : cfg.strings.pickupCleared, silent);
            })
            .catch(function (error) {
                if (!silent) {
                    showToast(error.message);
                }
            });
    }

    function restoreGift(state) {
        api('set-gifting', {
            recipient_name: state.recipient_name,
            recipient_phone: state.recipient_phone,
            recipient_address: state.recipient_address,
            recipient_location_id: state.recipient_location_id
        }, 'marketco_set_gifting').then(function (result) {
            handleResult(result, undefined, true);
        }).catch(function () {});
    }

    function clearGift() {
        api('clear-gift', {}, 'marketco_clear_gift')
            .then(function (result) {
                handleResult(result);
            })
            .catch(function (error) {
                showToast(error.message);
            });
    }

    function openSelector() {
        var manual = document.getElementById('marketco-manual-selector');
        var selectors = Array.prototype.slice.call(document.querySelectorAll('[data-marketco-selector]'));
        var selector = selectors.filter(function (element) {
            return element.offsetParent !== null;
        })[0];

        if (!selector && manual) {
            manual.hidden = false;
            selector = manual.querySelector('[data-marketco-selector]');
        }

        if (!selector) {
            if (cfg.giftingEnabled) {
                openGiftModal();
            }
            return;
        }

        if (selector.scrollIntoView) {
            selector.scrollIntoView({ behavior: 'smooth', block: 'center' });
        }
        var search = selector.querySelector('.marketco-location-search');
        var select = selector.querySelector('.marketco-location-select');
        if (search) {
            search.focus();
        } else if (select) {
            select.focus();
        }
    }

    function openGiftModal() {
        var modal = document.getElementById('marketco-gift-modal');
        if (!modal) {
            return;
        }
        modal.hidden = false;
        Array.prototype.forEach.call(modal.querySelectorAll('[data-marketco-gift-form]'), function (form) {
            form.hidden = false;
        });
    }

    function hideModal() {
        var modal = document.getElementById('marketco-gift-modal');
        if (modal) {
            modal.hidden = true;
            Array.prototype.forEach.call(modal.querySelectorAll('[data-marketco-gift-form]'), function (form) {
                form.hidden = true;
            });
        }
    }

    function chooseManually(message) {
        var manual = document.getElementById('marketco-manual-selector');
        if (manual) {
            manual.hidden = false;
        }

        try {
            localStorage.setItem(SUPPRESS_KEY, String(Date.now() + DAY));
            sessionStorage.setItem(SUPPRESS_KEY, String(Date.now() + DAY));
        } catch (error) {
            return;
        }
        hidePrompt();
        showToast(message || 'Please choose your area manually.');
        openSelector();
    }

    function denyLocation() {
        chooseManually(cfg.strings.denied || 'Location permission was not granted. Please choose your area manually.');
    }

    function requestLocation() {
        if (window.isSecureContext === false && ['localhost', '127.0.0.1'].indexOf(window.location.hostname) === -1) {
            chooseManually(cfg.strings.insecureContext || 'Location detection requires HTTPS. Please choose your area manually.');
            return;
        }

        if (!navigator.geolocation) {
            chooseManually(cfg.strings.locationUnavailable || 'We could not detect your location. Please choose your area manually.');
            return;
        }

        showToast(cfg.strings.checking || 'Checking your location...');

        function onSuccess(position) {
            api('check-location', {
                lat: position.coords.latitude,
                lng: position.coords.longitude
            }, 'marketco_check_location').then(function (result) {
                handleResult(result);
            }).catch(function (error) {
                showToast(error.message);
            });
        }

        function onError(error, retried) {
            if (error && error.code === 1) {
                denyLocation();
                return;
            }

            if (!retried) {
                navigator.geolocation.getCurrentPosition(onSuccess, function (retryError) {
                    onError(retryError, true);
                }, {
                    enableHighAccuracy: false,
                    timeout: 15000,
                    maximumAge: 60000
                });
                return;
            }

            chooseManually(cfg.strings.locationUnavailable || 'We could not detect your location. Please choose your area manually.');
        }

        navigator.geolocation.getCurrentPosition(onSuccess, function (error) {
            onError(error, false);
        }, {
            enableHighAccuracy: true,
            timeout: 10000,
            maximumAge: 0
        });
    }

    function handleCacheVersion() {
        var storedVersion = 0;
        try {
            storedVersion = Number(localStorage.getItem(VERSION_KEY) || 0);
        } catch (error) {
            storedVersion = 0;
        }
        if (storedVersion && storedVersion === Number(cfg.cacheVersion)) {
            return Promise.resolve();
        }
        if (!storedVersion && !readStorage()) {
            try {
                localStorage.setItem(VERSION_KEY, String(cfg.cacheVersion));
            } catch (error) {
                return Promise.resolve();
            }
            return Promise.resolve();
        }
        try {
            localStorage.removeItem(STORAGE_KEY);
            sessionStorage.removeItem(SESSION_KEY);
            localStorage.removeItem(SUPPRESS_KEY);
            sessionStorage.removeItem(SUPPRESS_KEY);
            localStorage.setItem(VERSION_KEY, String(cfg.cacheVersion));
        } catch (error) {
            return Promise.resolve();
        }
        return api('clear-location', {}, 'marketco_clear_location').catch(function () {});
    }

    function filterOptions(input) {
        var selector = input.closest('.marketco-selector');
        if (!selector) {
            return;
        }
        var query = input.value.toLowerCase().trim();
        var select = selector.querySelector('.marketco-location-select');
        if (!select) {
            return;
        }
        Array.prototype.forEach.call(select.querySelectorAll('option'), function (option) {
            if (!option.value) {
                option.hidden = false;
                return;
            }
            option.hidden = option.textContent.toLowerCase().indexOf(query) === -1;
        });
        Array.prototype.forEach.call(select.querySelectorAll('optgroup'), function (group) {
            var visible = Array.prototype.some.call(group.querySelectorAll('option'), function (option) {
                return !option.hidden;
            });
            group.hidden = !visible;
        });
    }

    function bindEvents() {
        if (!$) {
            return;
        }

        $(document).on('change', '.marketco-location-select', function () {
            setLocation(Number(this.value));
        });

        $(document).on('input', '.marketco-location-search', function () {
            filterOptions(this);
        });

        $(document).on('click', '.marketco-use-location, .marketco-prompt-allow', function (event) {
            event.preventDefault();
            requestLocation();
        });

        $(document).on('click', '.marketco-prompt-manual', function (event) {
            event.preventDefault();
            denyLocation();
        });

        $(document).on('click', '[data-marketco-open-gifting]', function (event) {
            event.preventDefault();
            openGiftModal();
        });

        $(document).on('click', '[data-marketco-dismiss]', function (event) {
            event.preventDefault();
            dismissBanner(this.getAttribute('data-marketco-dismiss'));
        });

        $(document).on('click', '.marketco-modal-close', function (event) {
            event.preventDefault();
            hideModal();
        });

        $(document).on('click', '#marketco-gift-modal', function (event) {
            if (event.target === this) {
                hideModal();
            }
        });

        $(document).on('submit', '[data-marketco-gift-form]', function (event) {
            event.preventDefault();
            if (this.checkValidity && !this.checkValidity()) {
                this.reportValidity();
                return;
            }
            var form = this;
            var data = new FormData(form);
            api('set-gifting', {
                recipient_name: data.get('recipient_name'),
                recipient_phone: data.get('recipient_phone'),
                recipient_address: data.get('recipient_address'),
                recipient_location_id: data.get('recipient_location_id')
            }, 'marketco_set_gifting').then(function (result) {
                handleResult(result, cfg.strings.giftSelected);
            }).catch(function (error) {
                showToast(error.message);
            });
        });

        $(document).on('change', '.marketco-gift-toggle-checkbox', function () {
            var panel = this.closest('.marketco-blocked-notice');
            var form = panel ? panel.querySelector('[data-marketco-gift-form]') : null;
            if (form) {
                form.hidden = !this.checked;
            }
            if (!this.checked && current.gifting) {
                clearGift();
            }
        });

        $(document).on('change', '.marketco-pickup-checkbox', function () {
            setPickup(this.checked);
        });

        $(document).on('click.marketcoGuard', '.add_to_cart_button, .single_add_to_cart_button, .ajax_add_to_cart, .product_type_simple, .product_type_variable', function (event) {
            if (!isAllowed(current)) {
                event.preventDefault();
                event.stopImmediatePropagation();
                openSelector();
            }
        });

        $(document).on('found_variation woocommerce_variation_select_change', function () {
            applyUI(current);
        });
    }

    function restBase() {
        return String(cfg.restUrl || '').replace(/\/$/, '');
    }

    function makeOption(value, label) {
        var option = document.createElement('option');
        option.value = String(value);
        option.textContent = label;
        return option;
    }

    function hasOption(select, value) {
        return Array.prototype.some.call(select.options, function (option) {
            return option.value === String(value);
        });
    }

    function hydrateLocationOptions() {
        var base = restBase();
        if (!base) {
            return Promise.resolve(false);
        }

        return fetch(base + '/locations', {
            credentials: 'same-origin',
            headers: { 'X-WP-Nonce': String(cfg.nonce || '') }
        }).then(function (response) {
            return response.ok ? response.json() : null;
        }).then(function (envelope) {
            if (!envelope || !envelope.success || !envelope.data || !Array.isArray(envelope.data.groups)) {
                return false;
            }

            var selects = document.querySelectorAll('.marketco-location-select, .marketco-recipient-select');
            var placeholder = cfg.strings.selectArea || 'Select Delivery Area';

            Array.prototype.forEach.call(selects, function (select) {
                var previous = select.value;
                var desired = select.classList.contains('marketco-recipient-select') ? current.recipient_location_id : current.location_id;

                select.textContent = '';
                select.appendChild(makeOption(0, placeholder));

                envelope.data.groups.forEach(function (group) {
                    var optgroup = document.createElement('optgroup');
                    optgroup.label = String(group.label || group.name || '');

                    (group.locations || []).forEach(function (location) {
                        optgroup.appendChild(makeOption(location.id, location.name));
                    });

                    select.appendChild(optgroup);
                });

                if (hasOption(select, previous)) {
                    select.value = previous;
                } else if (hasOption(select, desired)) {
                    select.value = String(desired);
                }
            });

            return true;
        }).catch(function () {
            return false;
        });
    }

    function fetchServerState() {
        var base = restBase();
        if (!base) {
            return Promise.resolve(null);
        }

        return fetch(base + '/state', {
            credentials: 'same-origin',
            headers: { 'X-WP-Nonce': String(cfg.nonce || '') }
        }).then(function (response) {
            return response.ok ? response.json() : null;
        }).catch(function () {
            return null;
        });
    }

    function init() {
        var saved = readStorage();
        current = Object.assign({}, emptyState(), saved || {}, isMeaningfulState(cfg.state) ? cfg.state : {});
        bindEvents();
        applyUI(current);

        handleCacheVersion().then(function () {
            saved = readStorage();
            current = Object.assign({}, emptyState(), saved || {}, isMeaningfulState(cfg.state) ? cfg.state : {});
            return Promise.all([fetchServerState(), hydrateLocationOptions()]);
        }).then(function (results) {
            var envelope = results[0];
            var serverState = envelope && envelope.success && envelope.data ? envelope.data : null;

            if (isMeaningfulState(serverState)) {
                current = Object.assign({}, emptyState(), current, serverState);
            }

            persistState(current);
            applyUI(current);
            maybeShowPrompt();

            if (isMeaningfulState(saved) && !isMeaningfulState(serverState)) {
                if (saved.location_id) {
                    setLocation(saved.location_id, true);
                } else if (saved.gifting && saved.recipient_location_id) {
                    restoreGift(saved);
                } else if (saved.pickup && cfg.pickupEnabled) {
                    setPickup(true, true);
                }
            }
        }).catch(function () {
            persistState(current);
            applyUI(current);
            maybeShowPrompt();
        });
    }

    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', init);
    } else {
        init();
    }
})();

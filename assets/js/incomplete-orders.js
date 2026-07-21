(function(window, document){
  'use strict';

  var cfg = window.DPFB_INCOMPLETE_ORDERS || {};
  if (!cfg.enabled || !cfg.ajax_url || !cfg.nonce) {
    return;
  }

  var STORAGE_KEY = 'dpfb_incomplete_session';
  var SENT_KEY = 'dpfb_incomplete_last_payload';
  var FBC_STORAGE_KEY = 'dpfb_incomplete_fbc';
  var debounceTimer = null;
  var checkoutObserver = null;
  var discoveryObserver = null;
  var pollingTimer = null;
  var pollingCount = 0;
  var inFlight = false;
  var isBound = false;

  function getSessionId() {
    var existing = '';
    try {
      existing = window.localStorage.getItem(STORAGE_KEY) || '';
    } catch (e) {
      existing = '';
    }

    if (existing) {
      return existing;
    }

    existing = 'dpfb_' + Date.now() + '_' + Math.random().toString(36).slice(2, 10);
    try {
      window.localStorage.setItem(STORAGE_KEY, existing);
    } catch (e) {}
    document.cookie = STORAGE_KEY + '=' + encodeURIComponent(existing) + '; path=/; max-age=' + (30 * 24 * 60 * 60) + '; SameSite=Lax';
    return existing;
  }

  function valueOf(selectors) {
    for (var i = 0; i < selectors.length; i++) {
      var el = document.querySelector(selectors[i]);
      if (el && typeof el.value !== 'undefined' && String(el.value).trim() !== '') {
        return String(el.value).trim();
      }
    }
    return '';
  }

  function getCookie(name) {
    var match = document.cookie.match(new RegExp('(?:^|; )' + name.replace(/([.$?*|{}()[\]\\/+^])/g, '\\$1') + '=([^;]*)'));
    return match ? decodeURIComponent(match[1]) : '';
  }

  function setCookie(name, value) {
    if (!value) {
      return;
    }
    document.cookie = name + '=' + encodeURIComponent(value) + '; path=/; max-age=' + (90 * 24 * 60 * 60) + '; SameSite=Lax';
  }

  function getFbclidFromUrl(url) {
    var query = '';
    try {
      query = new URL(url || window.location.href).search || '';
    } catch (e) {
      query = window.location.search || '';
    }

    var match = query.match(/[?&]fbclid=([^&]+)/);
    var value = match ? decodeURIComponent(match[1] || '') : '';
    value = String(value || '').replace(/^(?:fbclid[=.:])+/i, '');
    value = value.replace(/^fbclid/i, '');
    value = value.replace(/^[=.:]+/, '');

    return value.replace(/[\r\n\0]/g, '').trim();
  }

  function normalizeFbc(value) {
    var match = String(value || '').match(/^fb\.1\.(\d+)\.(.+)$/);
    if (!match) {
      return '';
    }

    var fbclid = String(match[2] || '').replace(/^(?:fbclid[=.:])+/i, '');
    fbclid = fbclid.replace(/^fbclid/i, '');
    fbclid = fbclid.replace(/^[=.:]+/, '');
    fbclid = fbclid.replace(/[\r\n\0]/g, '').trim();

    if (!match[1] || !fbclid) {
      return '';
    }

    var creationTime = normalizeMetaCreationTime(match[1]);
    if (!creationTime) {
      return '';
    }

    return 'fb.1.' + creationTime + '.' + fbclid;
  }

  function normalizeMetaCreationTime(value) {
    var timestamp = String(value || '').replace(/\D+/g, '');
    if (timestamp.length === 10) {
      timestamp += '000';
    }

    if (timestamp.length !== 13) {
      return '';
    }

    var numericTimestamp = parseInt(timestamp, 10);
    if (!numericTimestamp || numericTimestamp < 1262304000000 || numericTimestamp > Date.now() + 300000) {
      return '';
    }

    return String(numericTimestamp);
  }

  function getStoredFbc() {
    try {
      return normalizeFbc(window.localStorage.getItem(FBC_STORAGE_KEY) || window.sessionStorage.getItem(FBC_STORAGE_KEY) || '');
    } catch (e) {
      return '';
    }
  }

  function persistFbc(value) {
    value = normalizeFbc(value);
    if (!value) {
      return '';
    }

    try {
      window.localStorage.setItem(FBC_STORAGE_KEY, value);
      window.sessionStorage.setItem(FBC_STORAGE_KEY, value);
    } catch (e) {}
    setCookie('_fbc', value);

    return value;
  }

  function getFbcValue() {
    var fbc = normalizeFbc(getCookie('_fbc'));
    if (fbc) {
      return persistFbc(fbc);
    }

    var fbclid = getFbclidFromUrl(window.location.href);
    if (fbclid) {
      return persistFbc('fb.1.' + Date.now() + '.' + fbclid);
    }

    return getStoredFbc();
  }

  function isCheckoutLikePage() {
    var markers = Array.isArray(cfg.checkout_markers) ? cfg.checkout_markers : [];
    for (var i = 0; i < markers.length; i++) {
      if (document.querySelector(markers[i])) {
        return true;
      }
    }
    return false;
  }

  function buildPayload() {
    var cart = cfg.cart && typeof cfg.cart === 'object' ? cfg.cart : {};
    var payload = {
      action: 'dpfb_save_incomplete_order',
      nonce: cfg.nonce,
      session_id: getSessionId(),
      source_url: window.location.href,
      landing_page: document.referrer || '',
      first_name: valueOf(['#billing_first_name', '#billing-first_name', 'input[name="billing_first_name"]', 'input[name="billing-first_name"]', '.wc-block-checkout input[autocomplete="given-name"]', '#billing_billing_name', 'input[name="billing_billing_name"]', '#billing_name', 'input[name="billing_name"]']),
      last_name: valueOf(['#billing_last_name', '#billing-last_name', 'input[name="billing_last_name"]', 'input[name="billing-last_name"]', '.wc-block-checkout input[autocomplete="family-name"]']),
      phone: valueOf(['#billing_phone', '#billing-phone', 'input[name="billing_phone"]', 'input[name="billing-phone"]', '.wc-block-checkout input[autocomplete="tel"]', '#phone', 'input[name="phone"]']),
      email: valueOf(['#billing_email', '#billing-email', 'input[name="billing_email"]', 'input[name="billing-email"]', '.wc-block-checkout input[autocomplete="email"]', '#email', 'input[name="email"]']),
      address_1: valueOf(['#billing_address_1', '#billing-address_1', 'input[name="billing_address_1"]', 'input[name="billing-address_1"]', '.wc-block-checkout input[autocomplete="address-line1"]', '#billing_billing_address', 'input[name="billing_billing_address"]', '#billing_address', 'input[name="billing_address"]']),
      city: valueOf(['#billing_city', '#billing-city', 'input[name="billing_city"]', 'input[name="billing-city"]', '.wc-block-checkout input[autocomplete="address-level2"]']),
      state: valueOf(['#billing_state', '#billing-state', 'input[name="billing_state"]', 'input[name="billing-state"]', 'select[name="billing_state"]', 'select[name="billing-state"]', '.wc-block-checkout [autocomplete="address-level1"]']),
      postcode: valueOf(['#billing_postcode', '#billing-postcode', 'input[name="billing_postcode"]', 'input[name="billing-postcode"]', '.wc-block-checkout input[autocomplete="postal-code"]']),
      country: valueOf(['#billing_country', '#billing-country', 'input[name="billing_country"]', 'input[name="billing-country"]', 'select[name="billing_country"]', 'select[name="billing-country"]', '.wc-block-checkout [autocomplete="country"]']),
      value: cart.value || 0,
      currency: cfg.currency || '',
      products: JSON.stringify(cart.products || []),
      fbp: getCookie('_fbp'),
      fbc: getFbcValue(),
      event_id: getCookie('_dpfb_ic_eid') || ''
    };

    return payload;
  }

  function hasMeaningfulValue(payload) {
    return (payload.phone && payload.phone.replace(/[^0-9]/g, '').length >= 6)
      || (payload.email && payload.email.indexOf('@') !== -1)
      || (payload.first_name && payload.first_name.length >= 3)
      || (payload.address_1 && payload.address_1.length >= 3);
  }

  function serialize(payload) {
    return [
      payload.email,
      payload.phone,
      payload.first_name,
      payload.last_name,
      payload.address_1,
      payload.city,
      payload.state,
      payload.postcode,
      payload.country,
      payload.value,
      payload.products
    ].join('|');
  }

  function sendCapture() {
    if (inFlight) {
      return;
    }

    var payload = buildPayload();
    if (!hasMeaningfulValue(payload)) {
      return;
    }

    var serialized = serialize(payload);
    try {
      if (window.sessionStorage.getItem(SENT_KEY) === serialized) {
        return;
      }
    } catch (e) {}

    inFlight = true;
    window.fetch(cfg.ajax_url, {
      method: 'POST',
      credentials: 'same-origin',
      headers: {'Content-Type': 'application/x-www-form-urlencoded; charset=UTF-8'},
      body: new URLSearchParams(payload).toString()
    }).then(function(response){
      if (response.ok) {
        try {
          window.sessionStorage.setItem(SENT_KEY, serialized);
        } catch (e) {}
      }
    }).finally(function(){
      inFlight = false;
    });
  }

  function scheduleCapture() {
    window.clearTimeout(debounceTimer);
    debounceTimer = window.setTimeout(sendCapture, 900);
  }

  function startAutofillPolling() {
    if (pollingTimer) {
      return;
    }

    pollingTimer = window.setInterval(function(){
      pollingCount += 1;
      scheduleCapture();

      if (pollingCount >= 12) {
        window.clearInterval(pollingTimer);
        pollingTimer = null;
      }
    }, 1000);
  }

  function activateCheckoutCapture() {
    if (isBound || !isCheckoutLikePage()) {
      return;
    }

    isBound = true;
    if (discoveryObserver) {
      discoveryObserver.disconnect();
      discoveryObserver = null;
    }

    document.addEventListener('input', function(event){
      if (event.target && event.target.matches('input, textarea, select')) {
        scheduleCapture();
      }
    }, true);

    document.addEventListener('change', function(event){
      if (event.target && event.target.matches('input, textarea, select')) {
        scheduleCapture();
      }
    }, true);

    window.setTimeout(scheduleCapture, 1200);
    window.addEventListener('pageshow', scheduleCapture);

    if (window.jQuery) {
      window.jQuery(document.body).on('updated_checkout updated_cart_totals wc_fragments_refreshed', scheduleCapture);
    }

    if (window.MutationObserver && document.body) {
      checkoutObserver = new MutationObserver(function(mutations){
        for (var i = 0; i < mutations.length; i++) {
          if (mutations[i].addedNodes && mutations[i].addedNodes.length) {
            scheduleCapture();
            break;
          }
        }
      });
      checkoutObserver.observe(document.body, {childList: true, subtree: true});
      window.setTimeout(function(){
        if (checkoutObserver) {
          checkoutObserver.disconnect();
          checkoutObserver = null;
        }
      }, 30000);
    }

    startAutofillPolling();
  }

  function bind() {
    getFbcValue();
    activateCheckoutCapture();

    if (!isBound && window.MutationObserver && document.body) {
      discoveryObserver = new MutationObserver(activateCheckoutCapture);
      discoveryObserver.observe(document.body, {childList: true, subtree: true});
      window.setTimeout(function(){
        if (discoveryObserver) {
          discoveryObserver.disconnect();
          discoveryObserver = null;
        }
      }, 15000);
    }
  }

  if (document.readyState === 'loading') {
    document.addEventListener('DOMContentLoaded', bind, { once: true });
  } else {
    bind();
  }
})(window, document);

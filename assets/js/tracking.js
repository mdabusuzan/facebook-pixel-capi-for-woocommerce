(function(window, document){
  'use strict';

  var cfg = window.DPFB || {};
  if (!cfg.pixel_id || !cfg.enable_browser) {
    return;
  }

  if (cfg.consent_required && !cfg.consent_granted) {
    return;
  }

  if (window.__dpfbTrackingBooted) {
    return;
  }

  window.__dpfbTrackingBooted = true;

  var EVENT_MAP = {
    pageview: 'PageView',
    viewcontent: 'ViewContent',
    addtocart: 'AddToCart',
    removefromcart: 'RemoveFromCart',
    initiatecheckout: 'InitiateCheckout',
    purchase: 'Purchase',
    completeregistration: 'CompleteRegistration',
    timeonpage: 'TimeOnPage',
    pagescroll: 'PageScroll',
    form: 'Form',
    outboundclick: 'OutboundClick',
    internalclick: 'InternalClick',
    emailclick: 'EmailClick',
    phoneclick: 'PhoneClick',
    download: 'Download',
    viewcategory: 'ViewCategory',
    search: 'Search'
  };
  var STANDARD_EVENTS = {
    PageView: true,
    ViewContent: true,
    AddToCart: true,
    InitiateCheckout: true,
    Purchase: true,
    CompleteRegistration: true,
    Search: true
  };
  var STORAGE_KEY = 'dpfb_pending_events';
  var FBC_STORAGE_KEY = 'dpfb_fbc';
  var ADVANCED_USER_COOKIE_KEY = 'dpfb_advanced_user_data';
  var ADD_TO_CART_STORAGE_KEY = 'dpfb_pending_addtocart_payload';
  var ADD_TO_CART_CONTEXT_STORAGE_KEY = 'dpfb_pending_addtocart_context';
  var REMOVE_FROM_CART_STORAGE_KEY = 'dpfb_pending_removefromcart_payload';
  var LAST_VIEWCONTENT_STORAGE_KEY = 'dpfb_last_viewcontent_payload';
  var REGISTRATION_USER_STORAGE_KEY = 'dpfb_registration_user_data';
  var REGISTRATION_EVENT_STORAGE_KEY = 'dpfb_registration_event_data';
  var SENT_ADD_TO_CART_STORAGE_KEY = 'dpfb_sent_addtocart_ids';
  var pixelInitPromise = null;
  var queueInFlight = false;
  var trackedEventIds = window.__dpfbTrackedEventIds = window.__dpfbTrackedEventIds || {};
  var browserSentEventIds = window.__dpfbBrowserSentEventIds = window.__dpfbBrowserSentEventIds || {};
  var engagementBindState = window.__dpfbEngagementBindState = window.__dpfbEngagementBindState || {};
  var pixelInitState = window.__dpfbPixelInitState = window.__dpfbPixelInitState || {};
  var addToCartState = {
    id: ''
  };
  var lastAddToCartTrigger = null;
  var lastTrackedAddToCart = {
    id: '',
    time: 0
  };
  var addToCartDomObserver = null;
  var pageSignalsScheduled = false;
  var pageSignalsEmitted = false;
  var pageSignalEventIds = {
    pageview: '',
    viewcontent: ''
  };
  var selectedVariationData = null;
  var lastFormEventTs = 0;
  var serverViaPhp = !!cfg.server_via_php;
  var isCheckoutBlock = !!cfg.is_checkout_block;

  function hasJquery() {
    return !!(window.jQuery && window.jQuery.fn);
  }

  function onReady(callback) {
    if (document.readyState === 'loading') {
      document.addEventListener('DOMContentLoaded', callback, { once: true });
      return;
    }
    callback();
  }

  function whenJqueryReady(callback, attempts) {
    if (hasJquery()) {
      callback(window.jQuery);
      return;
    }

    if ((attempts || 0) >= 30) {
      return;
    }

    window.setTimeout(function(){
      whenJqueryReady(callback, (attempts || 0) + 1);
    }, 250);
  }

  function ensurePixelLibrary() {
    if (typeof window.fbq === 'function') {
      return;
    }

    !function(f,b,e,v,n,t,s){if(f.fbq)return;n=f.fbq=function(){n.callMethod?
    n.callMethod.apply(n,arguments):n.queue.push(arguments)};if(!f._fbq)f._fbq=n;
    n.push=n;n.loaded=!0;n.version='2.0';n.queue=[];t=b.createElement(e);t.async=!0;
    t.src=v;s=b.getElementsByTagName(e)[0];s.parentNode.insertBefore(t,s)}(window,
    document,'script','https://connect.facebook.net/en_US/fbevents.js');
  }

  function setCookie(name, value, days) {
    var expires = '';
    var secure = window.location.protocol === 'https:' ? '; Secure' : '';
    if (typeof days === 'number') {
      var date = new Date();
      date.setTime(date.getTime() + (days * 24 * 60 * 60 * 1000));
      expires = '; expires=' + date.toUTCString();
    }
    document.cookie = name + '=' + encodeURIComponent(value || '') + expires + '; path=/; SameSite=Lax' + secure;
  }

  function getCookie(name) {
    var needle = String(name || '');
    if (!needle) {
      return '';
    }
    var cookies = document.cookie ? document.cookie.split('; ') : [];
    for (var i = 0; i < cookies.length; i++) {
      var parts = cookies[i].split('=');
      if (parts[0] === needle) {
        return decodeURIComponent(parts.slice(1).join('='));
      }
    }
    return '';
  }

  function mergeObjects() {
    var target = {};
    for (var i = 0; i < arguments.length; i++) {
      var source = arguments[i];
      if (!source || typeof source !== 'object') {
        continue;
      }
      Object.keys(source).forEach(function(key){
        target[key] = source[key];
      });
    }
    return target;
  }

  function sanitizeParamValue(value) {
    var clean = (value || '').toString().replace(/[\r\n\0]/g, '').trim();
    if (!clean) {
      return '';
    }
    return clean.length > 255 ? clean.slice(0, 255) : clean;
  }

  function getUtmParamsFromUrl(url) {
    var params = {};
    var search = '';
    try {
      var parsed = new URL(url || window.location.href, window.location.href);
      search = parsed.search || '';
    } catch (error) {
      search = window.location.search || '';
    }

    try {
      var qs = new URLSearchParams(search);
      ['utm_source', 'utm_medium', 'utm_campaign', 'utm_term', 'utm_content'].forEach(function(key){
        var value = sanitizeParamValue(qs.get(key));
        if (value) {
          params[key] = value;
        }
      });
    } catch (error) {}

	var referrer = sanitizeParamValue(document.referrer || '');
	if (referrer) {
	  params.referrer_url = referrer;
	}

    return params;
  }

  function parseDelimitedList(value) {
    return String(value || '')
      .split(',')
      .map(function(item){ return item.trim(); })
      .filter(function(item){ return !!item; });
  }

  function getDownloadExtensions() {
    return [
      'pdf', 'zip', 'rar', '7z', 'doc', 'docx', 'xls', 'xlsx', 'ppt', 'pptx',
      'csv', 'txt', 'rtf', 'mp3', 'mp4', 'mov', 'avi', 'wmv', 'webm', 'm4a'
    ];
  }

  function parseMailtoAddress(href) {
    var address = String(href || '').replace(/^mailto:/i, '').split('?')[0].trim();
    return address;
  }

  function parseTelNumber(href) {
    var number = String(href || '').replace(/^tel:/i, '').split('?')[0].trim();
    return number.replace(/[^0-9]/g, '');
  }

  function isExcludedForm(form, exclusions) {
    if (!form) {
      return true;
    }

    if (form.hasAttribute('data-dpfb-skip')) {
      return true;
    }

    if (form.matches('form.cart, form.checkout, form.woocommerce-checkout, #order_review, #loginform')) {
      return true;
    }

    if (exclusions && exclusions.length) {
      for (var i = 0; i < exclusions.length; i++) {
        try {
          if (form.matches(exclusions[i])) {
            return true;
          }
        } catch (error) {}
      }
    }

    return false;
  }

  function buildFormPayload(form, extra) {
    var formClass = '';
    var submitLabel = '';
    if (form && form.getAttribute) {
      formClass = sanitizeParamValue(form.getAttribute('class') || '');
      try {
        var submitEl = form.querySelector('button[type="submit"], input[type="submit"]');
        if (submitEl) {
          submitLabel = sanitizeParamValue(submitEl.textContent || submitEl.value || '');
        }
      } catch (error) {}
    }

    var payload = mergeObjects({
      form_id: sanitizeParamValue(form && form.getAttribute ? (form.getAttribute('id') || '') : ''),
      form_name: sanitizeParamValue(form && form.getAttribute ? (form.getAttribute('name') || '') : ''),
      form_action: sanitizeParamValue(form && form.getAttribute ? (form.getAttribute('action') || '') : ''),
      form_method: sanitizeParamValue(form && form.getAttribute ? (form.getAttribute('method') || 'post') : 'post'),
      form_class: formClass,
      form_submit_label: submitLabel,
      event_action: 'submit',
      event_trigger: 'form'
    }, extra || {});

    return payload;
  }

  function trackFormSubmission(payload) {
    if (!cfg.events || !cfg.events.form) {
      return;
    }

    var now = Date.now();
    if (now - lastFormEventTs < 1500) {
      return;
    }

    lastFormEventTs = now;
    trackEvent('form', payload || {}, {
      eventId: getEventId('form'),
      delayMs: parseInt(cfg.auto_event_delay_ms || 0, 10) || 0
    });
  }

  function anyFormSuccessDetected(form) {
    if (!form || !form.querySelector) {
      return false;
    }

    var selectors = [
      '.wpcf7-response-output.wpcf7-mail-sent-ok',
      '.forminator-response-message.forminator-success',
      '.fluentform-message-success',
      '.wsf-alert-success',
      '.gform_confirmation_message',
      '.nf-response-msg',
      '.frm_message',
      '.wpforms-confirmation-container',
      '.elementor-message-success'
    ];

    return !!form.querySelector(selectors.join(','));
  }

  function mergeUtmParams(customData, sourceUrl) {
    var payload = mergeObjects(customData || {});
    var utm = getUtmParamsFromUrl(sourceUrl || window.location.href);
    Object.keys(utm).forEach(function(key){
      if (typeof payload[key] === 'undefined' || payload[key] === '') {
        payload[key] = utm[key];
      }
    });
    return payload;
  }

  function deleteCookie(name) {
    setCookie(name, '', -1);
  }

  function getFbclid() {
    var query = window.location.search || '';
    var match = query.match(/[?&]fbclid=([^&]+)/);
    var value = match ? match[1] : '';
    value = String(value || '').replace(/^(?:fbclid[=.:])+/i, '');
    value = value.replace(/^fbclid/i, '');
    value = value.replace(/^[=.:]+/, '');
    return value;
  }

  function getFbpValue() {
    return getCookie('_fbp');
  }

  function getStoredFbcValue() {
    try {
      return window.localStorage ? window.localStorage.getItem(FBC_STORAGE_KEY) || '' : '';
    } catch (error) {
      return '';
    }
  }

  function persistFbcValue(value) {
    var normalized = normalizeFbcValue(value);
    if (!normalized) {
      return '';
    }

    setCookie('_fbc', normalized, 90);
    try {
      if (window.localStorage) {
        window.localStorage.setItem(FBC_STORAGE_KEY, normalized);
      }
    } catch (error) {}

    return normalized;
  }

  function getFbcValue() {
    var cookieValue = normalizeFbcValue(getCookie('_fbc'));
    if (cookieValue) {
      persistFbcValue(cookieValue);
      return cookieValue;
    }

    var storedValue = normalizeFbcValue(getStoredFbcValue());
    if (storedValue) {
      persistFbcValue(storedValue);
      return storedValue;
    }

    return '';
  }

  function sanitizeSeedValue(value) {
    return (value || '').toString().replace(/[\r\n\0]/g, '').trim();
  }

  function getPersistedAdvancedUserData() {
    var fromCookie = {};
    var fromSession = {};
    try {
      fromCookie = JSON.parse(getCookie(ADVANCED_USER_COOKIE_KEY) || '{}') || {};
    } catch (error) {
      fromCookie = {};
    }
    try {
      fromSession = JSON.parse(window.sessionStorage.getItem(ADVANCED_USER_COOKIE_KEY) || '{}') || {};
    } catch (error) {
      fromSession = {};
    }

    return mergeObjects(fromCookie, fromSession);
  }

  function persistAdvancedUserData(raw) {
    raw = raw && typeof raw === 'object' ? raw : {};
    var clean = {};
    var fields = ['email', 'phone', 'first_name', 'last_name', 'city', 'state', 'zip', 'country', 'external_id', 'gender'];

    if (isDobAdvancedMatchingEnabled()) {
      fields.push('date_of_birth');
    }

    fields.forEach(function(key){
      var value = sanitizeSeedValue(raw[key]);
      if (value) {
        clean[key] = value;
      }
    });

    if (!Object.keys(clean).length) {
      return;
    }

    try {
      setCookie(ADVANCED_USER_COOKIE_KEY, JSON.stringify(clean), 90);
    } catch (error) {}

    try {
      window.sessionStorage.setItem(ADVANCED_USER_COOKIE_KEY, JSON.stringify(clean));
    } catch (error) {}
  }

  function normalizeFbcValue(value) {
    var match = String(value || '').match(/^fb\.1\.(\d+)\.(.+)$/);
    if (!match) {
      return '';
    }

    var fbclid = String(match[2] || '').replace(/^(?:fbclid[=.:])+/i, '');
    fbclid = fbclid.replace(/^fbclid/i, '');
    fbclid = fbclid.replace(/^[=.:]+/, '');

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

  function ensureFacebookCookies() {
    if (!getFbpValue()) {
      setCookie('_fbp', 'fb.1.' + Date.now() + '.' + Math.floor(Math.random() * 10000000000), 90);
    }

    var currentFbc = getFbcValue();
    var normalizedFbc = normalizeFbcValue(currentFbc);
    if (currentFbc && normalizedFbc && currentFbc !== normalizedFbc) {
      currentFbc = persistFbcValue(normalizedFbc);
    }

    if (!currentFbc || !normalizedFbc) {
      var fbclid = getFbclid();
      if (fbclid) {
        persistFbcValue('fb.1.' + Date.now() + '.' + fbclid);
      }
    }
  }

  function normalize(value, type) {
    value = (value || '').toString();
    if (type === 'email') {
      return value.trim().toLowerCase();
    }
    if (type === 'phone') {
      return value.replace(/[^0-9]/g, '');
    }
    if (type === 'date_of_birth') {
      return normalizeDateOfBirth(value);
    }
    if (type === 'gender') {
      return normalizeGender(value);
    }
    return value.trim().toLowerCase().replace(/\s+/g, ' ');
  }

  function normalizeGender(value) {
    var clean = String(value || '').trim().toLowerCase().replace(/[^a-z]/g, '');
    if (clean === 'm' || clean === 'male' || clean === 'man' || clean === 'men') {
      return 'm';
    }
    if (clean === 'f' || clean === 'female' || clean === 'woman' || clean === 'women') {
      return 'f';
    }
    return '';
  }

  function normalizeDateOfBirth(value) {
    var raw = String(value || '').trim();
    var match;
    var year;
    var month;
    var day;
    var now = new Date();

    if (!raw) {
      return '';
    }

    if (/^\d{8}$/.test(raw)) {
      year = parseInt(raw.slice(0, 4), 10);
      month = parseInt(raw.slice(4, 6), 10);
      day = parseInt(raw.slice(6, 8), 10);
      if (!isValidDateParts(year, month, day)) {
        day = parseInt(raw.slice(0, 2), 10);
        month = parseInt(raw.slice(2, 4), 10);
        year = parseInt(raw.slice(4, 8), 10);
      }
    } else if ((match = raw.match(/^(\d{4})[-/.](\d{1,2})[-/.](\d{1,2})$/))) {
      year = parseInt(match[1], 10);
      month = parseInt(match[2], 10);
      day = parseInt(match[3], 10);
    } else if ((match = raw.match(/^(\d{1,2})[-/.](\d{1,2})[-/.](\d{4})$/))) {
      day = parseInt(match[1], 10);
      month = parseInt(match[2], 10);
      year = parseInt(match[3], 10);
    } else {
      return '';
    }

    if (!isValidDateParts(year, month, day)) {
      return '';
    }

    var date = new Date(year, month - 1, day);
    if (date.getFullYear() !== year || date.getMonth() !== month - 1 || date.getDate() !== day) {
      return '';
    }

    return String(year) + String(month).padStart(2, '0') + String(day).padStart(2, '0');
  }

  function isValidDateParts(year, month, day) {
    var now = new Date();
    return !!year && !!month && !!day && year >= 1900 && year <= now.getFullYear() && month >= 1 && month <= 12 && day >= 1 && day <= 31;
  }

  function sha256Fallback(ascii) {
    function rightRotate(value, amount) {
      return (value >>> amount) | (value << (32 - amount));
    }

    var mathPow = Math.pow;
    var maxWord = mathPow(2, 32);
    var lengthProperty = 'length';
    var i;
    var j;
    var result = '';
    var words = [];
    var asciiBitLength = ascii[lengthProperty] * 8;
    var hash = sha256Fallback.h = sha256Fallback.h || [];
    var k = sha256Fallback.k = sha256Fallback.k || [];
    var primeCounter = k[lengthProperty];
    var isComposite = {};

    for (var candidate = 2; primeCounter < 64; candidate++) {
      if (!isComposite[candidate]) {
        for (i = 0; i < 313; i += candidate) {
          isComposite[i] = candidate;
        }
        hash[primeCounter] = (mathPow(candidate, 0.5) * maxWord) | 0;
        k[primeCounter++] = (mathPow(candidate, 1 / 3) * maxWord) | 0;
      }
    }

    ascii += '\x80';
    while ((ascii[lengthProperty] % 64) - 56) {
      ascii += '\x00';
    }

    for (i = 0; i < ascii[lengthProperty]; i++) {
      j = ascii.charCodeAt(i);
      words[i >> 2] |= j << (((3 - i) % 4) * 8);
    }

    words[words[lengthProperty]] = ((asciiBitLength / maxWord) | 0);
    words[words[lengthProperty]] = asciiBitLength;

    for (j = 0; j < words[lengthProperty];) {
      var w = words.slice(j, j += 16);
      var oldHash = hash.slice(0);
      hash = hash.slice(0, 8);

      for (i = 0; i < 64; i++) {
        var w15 = w[i - 15];
        var w2 = w[i - 2];
        var a = hash[0];
        var e = hash[4];
        var temp1 = hash[7]
          + (rightRotate(e, 6) ^ rightRotate(e, 11) ^ rightRotate(e, 25))
          + ((e & hash[5]) ^ ((~e) & hash[6]))
          + k[i]
          + (w[i] = (i < 16) ? w[i] : (
              w[i - 16]
              + (rightRotate(w15, 7) ^ rightRotate(w15, 18) ^ (w15 >>> 3))
              + w[i - 7]
              + (rightRotate(w2, 17) ^ rightRotate(w2, 19) ^ (w2 >>> 10))
            ) | 0);
        var temp2 = (rightRotate(a, 2) ^ rightRotate(a, 13) ^ rightRotate(a, 22))
          + ((a & hash[1]) ^ (a & hash[2]) ^ (hash[1] & hash[2]));

        hash = [(temp1 + temp2) | 0].concat(hash);
        hash[4] = (hash[4] + temp1) | 0;
        hash.pop();
      }

      for (i = 0; i < 8; i++) {
        hash[i] = (hash[i] + oldHash[i]) | 0;
      }
    }

    for (i = 0; i < 8; i++) {
      for (j = 3; j + 1; j--) {
        var b = (hash[i] >> (j * 8)) & 255;
        result += ((b < 16) ? '0' : '') + b.toString(16);
      }
    }

    return result;
  }

  function hashValue(value, type) {
    var normalized = normalize(value, type);
    if (!normalized) {
      return Promise.resolve('');
    }

    if (window.crypto && window.crypto.subtle && window.TextEncoder) {
      return window.crypto.subtle.digest('SHA-256', new window.TextEncoder().encode(normalized)).then(function(buffer){
        var bytes = Array.from(new Uint8Array(buffer));
        return bytes.map(function(byte){
          return byte.toString(16).padStart(2, '0');
        }).join('');
      }).catch(function(){
        return sha256Fallback(normalized);
      });
    }

    return Promise.resolve(sha256Fallback(normalized));
  }

  function queryValue(selectors) {
    var i;
    for (i = 0; i < selectors.length; i++) {
      var field;
      try {
        field = document.querySelector(selectors[i]);
      } catch (error) {
        field = null;
      }
      if (field && typeof field.value !== 'undefined' && field.value !== '') {
        return field.value;
      }
    }
    return '';
  }

  function isDobAdvancedMatchingEnabled() {
    return !!cfg.dob_advanced_matching_enabled;
  }

  function getDobFieldSelectors() {
    var selectors = Array.isArray(cfg.dob_field_selectors) ? cfg.dob_field_selectors : [];
    if (selectors.length) {
      return selectors;
    }

    return [
      '#dpm_date_of_birth',
      'input[name="dpm_date_of_birth"]',
      '#billing_dob',
      'input[name="billing_dob"]',
      '#billing_date_of_birth',
      'input[name="billing_date_of_birth"]',
      '#date_of_birth',
      'input[name="date_of_birth"]',
      '#dob',
      'input[name="dob"]',
      '#birthday',
      'input[name="birthday"]'
    ];
  }

  function getGenderFieldSelectors() {
    var selectors = Array.isArray(cfg.gender_field_selectors) ? cfg.gender_field_selectors : [];
    if (selectors.length) {
      return selectors;
    }

    return [
      '#dpm_gender',
      'select[name="dpm_gender"]',
      'input[name="dpm_gender"]',
      '#billing_gender',
      'select[name="billing_gender"]',
      'input[name="billing_gender"]',
      '#gender',
      'select[name="gender"]',
      'input[name="gender"]'
    ];
  }

  function collectRawUserData() {
    var seed = cfg.customer || {};
    var persistedSeed = getPersistedAdvancedUserData();
    var registrationSeed = {};
    var fbp = getFbpValue();
    var fbc = getFbcValue();
    try {
      registrationSeed = JSON.parse(window.sessionStorage.getItem(REGISTRATION_USER_STORAGE_KEY) || '{}') || {};
    } catch (error) {
      registrationSeed = {};
    }
    var raw = {
      email: queryValue(['#billing_email', 'input[name="billing_email"]', '#reg_email', 'input[name="email"]', '#user_email', 'input[name="user_email"]', 'input[name="account_email"]']) || registrationSeed.email || persistedSeed.email || seed.email || '',
      phone: queryValue(['#billing_phone', 'input[name="billing_phone"]', '#reg_billing_phone', 'input[name="phone"]']) || registrationSeed.phone || persistedSeed.phone || seed.phone || '',
      first_name: queryValue(['#billing_first_name', 'input[name="billing_first_name"]', '#reg_billing_first_name', '#first_name', 'input[name="first_name"]']) || registrationSeed.first_name || persistedSeed.first_name || seed.first_name || '',
      last_name: queryValue(['#billing_last_name', 'input[name="billing_last_name"]', '#reg_billing_last_name', '#last_name', 'input[name="last_name"]']) || registrationSeed.last_name || persistedSeed.last_name || seed.last_name || '',
      city: queryValue(['#billing_city', 'input[name="billing_city"]', '#city', 'input[name="city"]']) || registrationSeed.city || persistedSeed.city || seed.city || '',
      state: queryValue(['#billing_state', 'select[name="billing_state"]', 'input[name="billing_state"]', '#state', 'select[name="state"]', 'input[name="state"]']) || registrationSeed.state || persistedSeed.state || seed.state || '',
      zip: queryValue(['#billing_postcode', 'input[name="billing_postcode"]', '#postcode', 'input[name="postcode"]', 'input[name="zip"]']) || registrationSeed.zip || persistedSeed.zip || seed.zip || '',
      country: queryValue(['#billing_country', 'select[name="billing_country"]', 'input[name="billing_country"]', '#country', 'select[name="country"]', 'input[name="country"]']) || registrationSeed.country || persistedSeed.country || seed.country || '',
      external_id: registrationSeed.external_id || persistedSeed.external_id || seed.external_id || '',
      gender: queryValue(getGenderFieldSelectors()) || registrationSeed.gender || persistedSeed.gender || seed.gender || '',
      fbp: fbp || '',
      fbc: fbc || ''
    };

    if (isDobAdvancedMatchingEnabled()) {
      raw.date_of_birth = queryValue(getDobFieldSelectors()) || registrationSeed.date_of_birth || persistedSeed.date_of_birth || seed.date_of_birth || '';
    }

    persistAdvancedUserData(raw);

    return raw;
  }

  function saveRegistrationUserData() {
    try {
      if (!window.sessionStorage) {
        return;
      }
      window.sessionStorage.setItem(REGISTRATION_USER_STORAGE_KEY, JSON.stringify(collectRawUserData()));
    } catch (error) {
      // Ignore storage failures.
    }
  }

  function saveRegistrationEventData(payload) {
    try {
      if (!window.sessionStorage) {
        return;
      }
      window.sessionStorage.setItem(REGISTRATION_EVENT_STORAGE_KEY, JSON.stringify(payload || {}));
    } catch (error) {
      // Ignore storage failures.
    }
  }

  function getRegistrationEventData() {
    try {
      if (!window.sessionStorage) {
        return {};
      }
      var raw = window.sessionStorage.getItem(REGISTRATION_EVENT_STORAGE_KEY) || '{}';
      var decoded = JSON.parse(raw);
      return decoded && typeof decoded === 'object' ? decoded : {};
    } catch (error) {
      return {};
    }
  }

  function clearRegistrationUserData() {
    try {
      if (window.sessionStorage) {
        window.sessionStorage.removeItem(REGISTRATION_USER_STORAGE_KEY);
        window.sessionStorage.removeItem(REGISTRATION_EVENT_STORAGE_KEY);
      }
    } catch (error) {
      // Ignore storage failures.
    }
  }

  function buildAdvancedMatching() {
    var raw = collectRawUserData();
    var base = (cfg.advancedMatching && typeof cfg.advancedMatching === 'object') ? mergeObjects(cfg.advancedMatching) : {};
    var dateOfBirth = isDobAdvancedMatchingEnabled() ? Promise.resolve(base.db || normalize(raw.date_of_birth, 'date_of_birth')) : Promise.resolve('');

    return Promise.all([
      Promise.resolve(base.em || normalize(raw.email, 'email')),
      Promise.resolve(base.ph || normalize(raw.phone, 'phone')),
      Promise.resolve(base.fn || normalize(raw.first_name, 'plain')),
      Promise.resolve(base.ln || normalize(raw.last_name, 'plain')),
      Promise.resolve(base.ct || normalize(raw.city, 'plain')),
      Promise.resolve(base.st || normalize(raw.state, 'plain')),
      Promise.resolve(base.zp || normalize(raw.zip, 'plain')),
      Promise.resolve(base.country || normalize(raw.country, 'plain')),
      Promise.resolve(base.external_id || normalize(raw.external_id, 'plain')),
      Promise.resolve(base.ge || normalize(raw.gender, 'gender')),
      dateOfBirth
    ]).then(function(values){
      var advanced = {};
      if (values[0]) { advanced.em = values[0]; }
      if (values[1]) { advanced.ph = values[1]; }
      if (values[2]) { advanced.fn = values[2]; }
      if (values[3]) { advanced.ln = values[3]; }
      if (values[4]) { advanced.ct = values[4]; }
      if (values[5]) { advanced.st = values[5]; }
      if (values[6]) { advanced.zp = values[6]; }
      if (values[7]) { advanced.country = values[7]; }
      if (values[8]) { advanced.external_id = values[8]; }
      if (values[9]) { advanced.ge = values[9]; }
      if (values[10]) { advanced.db = values[10]; }
      return advanced;
    });
  }

  function ensurePixelInit() {
    if (pixelInitPromise) {
      return pixelInitPromise;
    }

    pixelInitPromise = buildAdvancedMatching().then(function(advanced){
      ensurePixelLibrary();
      ensureFacebookCookies();
      if (typeof window.fbq === 'function' && !pixelInitState[cfg.pixel_id]) {
        window.fbq('init', cfg.pixel_id, advanced);
        pixelInitState[cfg.pixel_id] = 1;
      }
      return advanced;
    });

    return pixelInitPromise;
  }

  function ensurePixelInitWithAdvanced(advanced) {
    if (!advanced || typeof advanced !== 'object' || !Object.keys(advanced).length) {
      return ensurePixelInit();
    }

    ensurePixelLibrary();
    ensureFacebookCookies();

    if (typeof window.fbq === 'function' && !pixelInitState[cfg.pixel_id]) {
      window.fbq('init', cfg.pixel_id, advanced);
      pixelInitState[cfg.pixel_id] = 1;
    }

    return Promise.resolve(advanced);
  }

  function refreshPixelAdvancedMatching() {
    buildAdvancedMatching().then(function(advanced){
      if (typeof window.fbq === 'function' && Object.keys(advanced).length && !pixelInitState[cfg.pixel_id]) {
        window.fbq('init', cfg.pixel_id, advanced);
        pixelInitState[cfg.pixel_id] = 1;
      }
    });
  }

  function getCanonicalPageUrl() {
    var canonical = document.querySelector('link[rel="canonical"]');
    if (canonical && canonical.href) {
      return canonical.href;
    }

    return '';
  }

  function getSourceUrlForEvent(key) {
    if (key === 'purchase' && cfg.order_received_url) {
      return cfg.order_received_url;
    }

    if (key === 'initiatecheckout' && cfg.checkout_url) {
      return cfg.checkout_url;
    }

    if (key === 'addtocart') {
      var addToCartSourceUrl = getCookie('_dpfb_atc_source_url');
      if (addToCartSourceUrl) {
        return addToCartSourceUrl;
      }
    }

    if (key === 'removefromcart') {
      var removeFromCartSourceUrl = getCookie('_dpfb_rfc_source_url');
      if (removeFromCartSourceUrl) {
        return removeFromCartSourceUrl;
      }
    }

    if (key === 'completeregistration') {
      var registrationSourceUrl = getCookie('_dpfb_reg_source_url');
      if (registrationSourceUrl) {
        return registrationSourceUrl;
      }
    }

    return cfg.page_url || getCanonicalPageUrl() || window.location.href;
  }

  function getPixelLduPayload(key) {
    var payload = null;
    if (key === 'purchase' && cfg.purchase_pixel_ldu && cfg.purchase_pixel_ldu.vdpo) {
      payload = cfg.purchase_pixel_ldu;
    } else if (cfg.pixel_ldu && cfg.pixel_ldu.vdpo) {
      payload = cfg.pixel_ldu;
    }
    if (!payload) {
      return null;
    }
    return {
      vdpo: payload.vdpo,
      dpoco: payload.dpoco || 0,
      dpost: payload.dpost || 0
    };
  }

	function withSourceUrl(customData, sourceUrl, key) {
	  var payload = mergeObjects(customData || {});
	  if (sourceUrl) {
	    payload.event_source_url = sourceUrl;
	  }
	  if (document.referrer && !payload.referrer_url) {
	    payload.referrer_url = sanitizeParamValue(document.referrer);
	  }
    var lduPayload = getPixelLduPayload(key || '');
    if (lduPayload) {
      payload.vdpo = lduPayload.vdpo;
      payload.dpoco = lduPayload.dpoco;
      payload.dpost = lduPayload.dpost;
    }
    return payload;
  }

  function getEventId(key) {
    if (cfg.event_ids && cfg.event_ids[key]) {
      return cfg.event_ids[key];
    }
    return 'dpfb_' + key + '_' + Date.now() + '_' + Math.random().toString(36).slice(2, 10);
  }

  function encodeForm(payload) {
    var parts = [];

    function append(key, value) {
      parts.push(encodeURIComponent(key) + '=' + encodeURIComponent(value));
    }

    append('action', 'dpfb_track_event');
    append('nonce', cfg.nonce || '');
    append('event_name', payload.event_name || '');
    append('event_id', payload.event_id || '');
    append('event_time', String(payload.event_time || Math.floor(Date.now() / 1000)));
    append('event_source_url', payload.event_source_url || window.location.href);
    append('order_id', String(payload.order_id || 0));
    append('custom_data', JSON.stringify(payload.custom_data || {}));
    append('user_data', JSON.stringify(payload.user_data || {}));

    return parts.join('&');
  }

  function buildRequestHeaders(xhr) {
    xhr.setRequestHeader('Content-Type', 'application/x-www-form-urlencoded; charset=UTF-8');
    var fbp = getFbpValue();
    var fbc = getFbcValue();
    if (fbp) {
      xhr.setRequestHeader('X-FB-CK-FBP', fbp);
    }
    if (fbc) {
      xhr.setRequestHeader('X-FB-CK-FBC', fbc);
    }
  }

  function getPendingQueue() {
    try {
      var queue = JSON.parse(window.localStorage.getItem(STORAGE_KEY) || '[]');
      return Array.isArray(queue) ? queue : [];
    } catch (error) {
      return [];
    }
  }

  function savePendingQueue(queue) {
    try {
      window.localStorage.setItem(STORAGE_KEY, JSON.stringify(queue));
    } catch (error) {
      // Ignore storage failures.
    }
  }

  function savePendingAddToCartPayload(payload) {
    try {
      if (!payload || !window.sessionStorage) {
        return;
      }
      window.sessionStorage.setItem(ADD_TO_CART_STORAGE_KEY, JSON.stringify(payload));
    } catch (error) {
      // Ignore storage failures.
    }
  }

  function savePendingAddToCartContext(context) {
    try {
      if (!context || !window.sessionStorage) {
        return;
      }
      window.sessionStorage.setItem(ADD_TO_CART_CONTEXT_STORAGE_KEY, JSON.stringify(context));
    } catch (error) {
      // Ignore storage failures.
    }
  }

  function getPendingAddToCartContext() {
    try {
      if (!window.sessionStorage) {
        return {};
      }
      var raw = window.sessionStorage.getItem(ADD_TO_CART_CONTEXT_STORAGE_KEY) || '{}';
      var decoded = JSON.parse(raw);
      return decoded && typeof decoded === 'object' ? decoded : {};
    } catch (error) {
      return {};
    }
  }

  function clearPendingAddToCartContext() {
    try {
      if (window.sessionStorage) {
        window.sessionStorage.removeItem(ADD_TO_CART_CONTEXT_STORAGE_KEY);
      }
    } catch (error) {
      // Ignore storage failures.
    }
  }

  function getPendingAddToCartPayload() {
    try {
      if (!window.sessionStorage) {
        return {};
      }
      var raw = window.sessionStorage.getItem(ADD_TO_CART_STORAGE_KEY) || '{}';
      var decoded = JSON.parse(raw);
      return decoded && typeof decoded === 'object' ? decoded : {};
    } catch (error) {
      return {};
    }
  }

  function clearPendingAddToCartPayload() {
    try {
      if (window.sessionStorage) {
        window.sessionStorage.removeItem(ADD_TO_CART_STORAGE_KEY);
      }
    } catch (error) {
      // Ignore storage failures.
    }
  }

  function loadSentAddToCartIds() {
    try {
      var raw = window.sessionStorage.getItem(SENT_ADD_TO_CART_STORAGE_KEY) || '[]';
      var decoded = JSON.parse(raw);
      return Array.isArray(decoded) ? decoded : [];
    } catch (error) {
      return [];
    }
  }

  function hasSentAddToCart(eventId) {
    if (!eventId || !window.sessionStorage) {
      return false;
    }

    return loadSentAddToCartIds().indexOf(eventId) !== -1;
  }

  function rememberSentAddToCart(eventId) {
    if (!eventId || !window.sessionStorage) {
      return;
    }

    var sentIds = loadSentAddToCartIds();
    if (sentIds.indexOf(eventId) === -1) {
      sentIds.push(eventId);
      window.sessionStorage.setItem(SENT_ADD_TO_CART_STORAGE_KEY, JSON.stringify(sentIds.slice(-20)));
    }
  }

  function rememberTrackedAddToCart(eventId) {
    lastTrackedAddToCart.id = eventId || '';
    lastTrackedAddToCart.time = Date.now();
  }

  function wasRecentlyTrackedAddToCart() {
    return !!lastTrackedAddToCart.time && (Date.now() - lastTrackedAddToCart.time) < 3000;
  }

  function disconnectAddToCartDomObserver() {
    if (addToCartDomObserver && typeof addToCartDomObserver.disconnect === 'function') {
      addToCartDomObserver.disconnect();
    }
    addToCartDomObserver = null;
  }

  function getCartIndicatorSnapshot() {
    var selectors = [
      '.cart-contents .count',
      '.site-header-cart .count',
      '.mini-cart-count',
      '.widget_shopping_cart_content .mini_cart_item',
      '.woocommerce-mini-cart-item',
      '.wc-block-mini-cart__badge',
      '.wc-block-mini-cart-items__row',
      '.wc-block-cart-items__row',
      'tr.cart_item'
    ];
    var total = 0;

    selectors.forEach(function(selector){
      var nodes = document.querySelectorAll(selector);
      if (!nodes.length) {
        return;
      }

      Array.prototype.forEach.call(nodes, function(node){
        var text = (node.textContent || '').trim();
        var numeric = parseInt(text, 10);
        if (!isNaN(numeric) && numeric > 0) {
          total += numeric;
          return;
        }

        total += 1;
      });
    });

    return total;
  }

  function hasAddToCartSuccessNotice() {
    var selectors = [
      '.woocommerce-message',
      '.woocommerce-notices-wrapper .woocommerce-message',
      '.added_to_cart',
      '.wc-forward',
      '.woocommerce-mini-cart-item',
      '.widget_shopping_cart_content .mini_cart_item',
      '.wc-block-mini-cart-items__row'
    ];

    return selectors.some(function(selector){
      return !!document.querySelector(selector);
    });
  }

  function startAddToCartDomObserver() {
    if (!cfg.events || !cfg.events.addtocart || typeof window.MutationObserver !== 'function') {
      return;
    }

    disconnectAddToCartDomObserver();

    var baseline = getCartIndicatorSnapshot();
    var startedAt = Date.now();

    addToCartDomObserver = new MutationObserver(function(){
      var eventId = getCookie('_dpfb_atc_eid') || addToCartState.id;
      if (!eventId) {
        disconnectAddToCartDomObserver();
        return;
      }

      if (trackedEventIds[eventId] || hasSentAddToCart(eventId)) {
        disconnectAddToCartDomObserver();
        return;
      }

      var current = getCartIndicatorSnapshot();
      if (current > baseline || hasAddToCartSuccessNotice()) {
        maybeTrackPendingAddToCart();
        disconnectAddToCartDomObserver();
        return;
      }

      if ((Date.now() - startedAt) > 5000) {
        disconnectAddToCartDomObserver();
      }
    });

    addToCartDomObserver.observe(document.body, { childList: true, subtree: true, attributes: true });

    window.setTimeout(function(){
      disconnectAddToCartDomObserver();
    }, 5200);
  }

  function savePendingRemoveFromCartPayload(payload) {
    try {
      if (!payload || !window.sessionStorage) {
        return;
      }
      window.sessionStorage.setItem(REMOVE_FROM_CART_STORAGE_KEY, JSON.stringify(payload));
    } catch (error) {
      // Ignore storage failures.
    }
  }

  function getPendingRemoveFromCartPayload() {
    try {
      if (!window.sessionStorage) {
        return {};
      }
      var raw = window.sessionStorage.getItem(REMOVE_FROM_CART_STORAGE_KEY) || '{}';
      var decoded = JSON.parse(raw);
      return decoded && typeof decoded === 'object' ? decoded : {};
    } catch (error) {
      return {};
    }
  }

  function clearPendingRemoveFromCartPayload() {
    try {
      if (window.sessionStorage) {
        window.sessionStorage.removeItem(REMOVE_FROM_CART_STORAGE_KEY);
      }
    } catch (error) {
      // Ignore storage failures.
    }
  }

  function saveLastViewContentPayload(payload) {
    if (!payload || !window.sessionStorage) {
      return;
    }

    try {
      var clean = clonePayload(payload);
      clean.saved_at = Date.now();
      window.sessionStorage.setItem(LAST_VIEWCONTENT_STORAGE_KEY, JSON.stringify(clean));
    } catch (error) {
      // Ignore storage failures.
    }
  }

  function getLastViewContentPayload() {
    if (!window.sessionStorage) {
      return {};
    }

    try {
      var raw = window.sessionStorage.getItem(LAST_VIEWCONTENT_STORAGE_KEY) || '{}';
      var decoded = JSON.parse(raw);
      if (!decoded || typeof decoded !== 'object') {
        return {};
      }
      if (decoded.saved_at && (Date.now() - decoded.saved_at) > 30 * 60 * 1000) {
        return {};
      }
      return decoded;
    } catch (error) {
      return {};
    }
  }

  function loadSentPurchaseIds() {
    try {
      var raw = window.sessionStorage.getItem('dpfb_sent_purchase_ids') || '[]';
      var decoded = JSON.parse(raw);
      return Array.isArray(decoded) ? decoded : [];
    } catch (error) {
      return [];
    }
  }

  function hasSentPurchase(eventId) {
    if (!eventId || !window.sessionStorage) {
      return false;
    }
    return loadSentPurchaseIds().indexOf(eventId) !== -1;
  }

  function rememberSentPurchase(eventId) {
    if (!eventId || !window.sessionStorage) {
      return;
    }

    var sentIds = loadSentPurchaseIds();
    if (sentIds.indexOf(eventId) === -1) {
      sentIds.push(eventId);
      window.sessionStorage.setItem('dpfb_sent_purchase_ids', JSON.stringify(sentIds.slice(-10)));
    }
  }

  function sendPayload(payload) {
    if (!cfg.enable_capi || !cfg.ajax_url || !cfg.nonce || !payload.event_id) {
      return Promise.resolve(false);
    }

    return new Promise(function(resolve){
      var xhr = new XMLHttpRequest();
      xhr.open('POST', cfg.ajax_url, true);
      xhr.withCredentials = true;
      buildRequestHeaders(xhr);

      xhr.onreadystatechange = function() {
        if (xhr.readyState !== 4) {
          return;
        }

        if (xhr.status < 200 || xhr.status >= 300) {
          resolve(false);
          return;
        }

        try {
          var json = JSON.parse(xhr.responseText || '{}');
          resolve(!!(json && json.success));
        } catch (error) {
          resolve(false);
        }
      };

      xhr.onerror = function() {
        resolve(false);
      };

      xhr.send(encodeForm(payload));
    });
  }

  function queueServerEvent(payload) {
    if (!payload.event_id || !shouldUseAjaxServerForPayload(payload)) {
      return;
    }

    var queue = getPendingQueue().filter(function(item){
      return !(item && item.payload && item.payload.event_id === payload.event_id && item.payload.event_name === payload.event_name);
    });

    queue.push({
      payload: payload,
      attempts: 0
    });

    savePendingQueue(queue);
  }

  function shouldUseAjaxServerForKey(key) {
    if (!serverViaPhp) {
      return true;
    }

    return key === 'pageview'
      || key === 'viewcontent'
      || key === 'addtocart'
      || key === 'removefromcart'
      || key === 'initiatecheckout'
      || key === 'purchase'
      || key === 'completeregistration'
      || key === 'login'
      || key === 'timeonpage'
      || key === 'pagescroll'
      || key === 'form'
      || key === 'outboundclick'
      || key === 'internalclick'
      || key === 'emailclick'
      || key === 'phoneclick'
      || key === 'download'
      || key === 'viewcategory'
      || key === 'search';
  }

  function shouldUseAjaxServerForPayload(payload) {
    if (!serverViaPhp) {
      return true;
    }

    var eventName = payload && payload.event_name ? String(payload.event_name) : '';
    return eventName === 'PageView'
      || eventName === 'ViewContent'
      || eventName === 'AddToCart'
      || eventName === 'RemoveFromCart'
      || eventName === 'InitiateCheckout'
      || eventName === 'Purchase'
      || eventName === 'CompleteRegistration'
      || eventName === 'login'
      || eventName === 'TimeOnPage'
      || eventName === 'PageScroll'
      || eventName === 'Form'
      || eventName === 'OutboundClick'
      || eventName === 'InternalClick'
      || eventName === 'EmailClick'
      || eventName === 'PhoneClick'
      || eventName === 'Download'
      || eventName === 'ViewCategory'
      || eventName === 'Search';
  }

  function dispatchServerEvent(key, payload) {
    if (!shouldUseAjaxServerForPayload(payload)) {
      return;
    }

    if (!cfg.enable_capi || !cfg.ajax_url || !cfg.nonce || !payload.event_id) {
      return;
    }

    if (window.navigator && window.navigator.onLine === false) {
      queueServerEvent(payload);
      return;
    }

    sendPayload(payload).then(function(success){
      if (!success) {
        queueServerEvent(payload);
        window.setTimeout(flushPendingQueue, 3000);
      }
    });
  }

  function flushPendingQueue() {
    if (serverViaPhp) {
      savePendingQueue(getPendingQueue().filter(function(item){
        return !!(item && item.payload && shouldUseAjaxServerForPayload(item.payload));
      }));
    }

    var queue = getPendingQueue().filter(function(item){
      return !!(item && item.payload && shouldUseAjaxServerForPayload(item.payload));
    });

    if (!queue.length) {
      savePendingQueue([]);
      return;
    }

    if (queueInFlight) {
      return;
    }

    queueInFlight = true;

    (function processNext(index, remaining){
      if (index >= queue.length) {
        savePendingQueue(remaining);
        queueInFlight = false;
        return;
      }

      var item = queue[index];
      if (!item || !item.payload) {
        processNext(index + 1, remaining);
        return;
      }

      sendPayload(item.payload).then(function(success){
        if (!success) {
          item.attempts = (item.attempts || 0) + 1;
          if (item.attempts < 4) {
            remaining.push(item);
          }
        }
        processNext(index + 1, remaining);
      });
    }(0, []));
  }

  function rememberEvent(eventId) {
    if (!eventId || trackedEventIds[eventId]) {
      return false;
    }

    trackedEventIds[eventId] = true;
    return true;
  }

  function rememberBrowserEvent(eventId) {
    if (!eventId || browserSentEventIds[eventId]) {
      return false;
    }

    browserSentEventIds[eventId] = true;
    return true;
  }

  function fireBrowserEvent(key, customData, eventId, sourceUrl) {
    return ensurePixelInit().then(function(){
      if (typeof window.fbq === 'function') {
        if (!rememberBrowserEvent(eventId)) {
          return;
        }

        var eventName = EVENT_MAP[key];
        if (STANDARD_EVENTS[eventName]) {
          window.fbq('track', eventName, withSourceUrl(customData, sourceUrl, key), { eventID: eventId });
        } else {
          window.fbq('trackCustom', eventName, withSourceUrl(customData, sourceUrl, key), { eventID: eventId });
        }
      }
    });
  }

  function trackEvent(key, customData, options) {
    options = options || {};

    if (!options.force && (!cfg.events || !cfg.events[key])) {
      return;
    }

    var eventId = options.eventId || getEventId(key);
    if (!eventId || !rememberEvent(eventId)) {
      return;
    }

    var sourceUrl = options.sourceUrl || getSourceUrlForEvent(key);
    var eventCustomData = mergeUtmParams(customData, sourceUrl);
    var payload = {
      event_name: EVENT_MAP[key],
      event_id: eventId,
      event_time: Math.floor(Date.now() / 1000),
      event_source_url: sourceUrl,
      custom_data: eventCustomData || {},
      user_data: collectRawUserData(),
      order_id: options.orderId || 0
    };

    fireBrowserEvent(key, eventCustomData, eventId, sourceUrl);

    if (options.sendServer === false) {
      return;
    }

    if (!shouldUseAjaxServerForKey(key)) {
      return;
    }

    if (key === 'pageview' || key === 'viewcontent') {
      window.setTimeout(function(){
        dispatchServerEvent(key, payload);
      }, 180);
      return;
    }

    if (options.delayMs && options.delayMs > 0) {
      window.setTimeout(function(){
        dispatchServerEvent(key, payload);
      }, options.delayMs);
      return;
    }

    dispatchServerEvent(key, payload);
  }

  function buildButtonAddToCartPayload(button) {
    var payload = {
      currency: cfg.currency || 'USD',
      num_items: parseInt(button.getAttribute('data-quantity') || '1', 10) || 1
    };

    var productId = button.getAttribute('data-product_id') || button.getAttribute('data-product-id');
    var productName = button.getAttribute('data-product_name') || button.getAttribute('data-product-name');
    var productCategory = button.getAttribute('data-product_category') || button.getAttribute('data-product-category');
    var priceValue = parseFloat(button.getAttribute('data-product_price') || button.getAttribute('data-product-price'));
    var productTags = button.getAttribute('data-product_tags') || button.getAttribute('data-product-tags') || '';

    if (cfg.catalog_content_data) {
      payload.content_type = 'product';
    }

    if (cfg.catalog_content_data && productId) {
      payload.content_ids = [String(productId)];
      payload.contents = [{
        id: String(productId),
        quantity: payload.num_items
      }];
    }
    if (productName) {
      payload.content_name = String(productName);
    }
    if (productCategory) {
      payload.content_category = String(productCategory);
      payload.category_name = String(productCategory);
    }
    if (productTags) {
      payload.tags = productTags.split(',').map(function(tag){
        return String(tag || '').trim();
      }).filter(function(tag){
        return !!tag;
      }).slice(0, 5);
    }
    if (!isNaN(priceValue)) {
      if (payload.contents && payload.contents[0]) {
        payload.contents[0].item_price = parseFloat(priceValue.toFixed(2));
      }
      payload.product_price = parseFloat(priceValue.toFixed(2));
      payload.value = parseFloat((priceValue * payload.num_items).toFixed(2));
    }

    return payload;
  }

  function clonePayload(payload) {
    try {
      return JSON.parse(JSON.stringify(payload || {}));
    } catch (error) {
      return mergeObjects(payload || {});
    }
  }

  function mergeMissingCommerceFields(payload, fallback) {
    payload = clonePayload(payload || {});
    fallback = fallback && typeof fallback === 'object' ? fallback : {};

    [
      'content_ids',
      'content_type',
      'contents',
      'content_name',
      'content_category',
      'category_name',
      'value',
      'currency',
      'num_items',
      'tags',
      'product_price'
    ].forEach(function(key){
      var missing = typeof payload[key] === 'undefined'
        || payload[key] === null
        || payload[key] === ''
        || (Array.isArray(payload[key]) && !payload[key].length);

      if (missing && typeof fallback[key] !== 'undefined') {
        payload[key] = clonePayload(fallback[key]);
      }
    });

    return payload;
  }

  function prepareAddToCart(button) {
    addToCartState.id = 'dpfb_addtocart_' + Date.now() + '_' + Math.random().toString(36).slice(2, 10);
    var sourceUrl = getCanonicalPageUrl() || window.location.href;
    setCookie('_dpfb_atc_eid', addToCartState.id, 1 / 144);
    setCookie('_dpfb_atc_source_url', sourceUrl, 1 / 144);
    savePendingAddToCartContext({
      eventId: addToCartState.id,
      sourceUrl: sourceUrl,
      time: Date.now()
    });

    if (button) {
      savePendingAddToCartPayload(buildButtonAddToCartPayload(button));
    }

    startAddToCartDomObserver();

    return addToCartState.id;
  }

  function rememberAddToCartTrigger(target) {
    if (!target) {
      return;
    }

    lastAddToCartTrigger = target;
  }

  function consumePreparedAddToCartId(preserveCookie) {
    var context = getPendingAddToCartContext();
    var eventId = addToCartState.id || getCookie('_dpfb_atc_eid') || String(context.eventId || '');
    addToCartState.id = '';
    if (!preserveCookie) {
      deleteCookie('_dpfb_atc_eid');
      deleteCookie('_dpfb_atc_source_url');
      clearPendingAddToCartPayload();
      clearPendingAddToCartContext();
    }
    return eventId || '';
  }

  function maybeTrackPendingAddToCart(sourceUrlOverride, payloadOverride) {
    if (!cfg.events || !cfg.events.addtocart) {
      return false;
    }

    var context = getPendingAddToCartContext();
    var eventId = addToCartState.id || getCookie('_dpfb_atc_eid') || String(context.eventId || '');
    if (!eventId || trackedEventIds[eventId] || hasSentAddToCart(eventId)) {
      return false;
    }

    var sourceUrl = sourceUrlOverride || getCookie('_dpfb_atc_source_url') || String(context.sourceUrl || '') || getSourceUrlForEvent('addtocart');
    var payload = payloadOverride || getPendingAddToCartPayload();

    if (cfg.is_product && cfg.product) {
      payload = mergeMissingCommerceFields(payload, buildSingleProductAddToCartPayload(document.querySelector('form.cart')));
    }
    payload = mergeMissingCommerceFields(payload, getLastViewContentPayload());

    consumePreparedAddToCartId();
    trackEvent('addtocart', payload, { eventId: eventId, sourceUrl: sourceUrl });
    rememberSentAddToCart(eventId);
    rememberTrackedAddToCart(eventId);
    disconnectAddToCartDomObserver();
    return true;
  }

  function hasSingleProductAddToCartConfirmation() {
    var onCartPage = !!cfg.is_cart;

    if (!onCartPage && cfg.cart_url) {
      var canonical = getCanonicalPageUrl() || window.location.href;
      onCartPage = canonical.indexOf(cfg.cart_url) === 0;
    }

    if (!onCartPage) {
      return false;
    }

    var context = getPendingAddToCartContext();
    if (!getCookie('_dpfb_atc_eid') && !context.eventId) {
      return false;
    }

    var cartRows = document.querySelectorAll('.shop_table.cart .cart_item, .woocommerce-cart-form__cart-item, .wc-block-cart-items__row, .woocommerce-mini-cart-item, .woocommerce-checkout-review-order-table .cart_item, .wc-block-checkout__order-summary .wc-block-components-order-summary-item');
    return !!cartRows.length;
  }

  function maybeTrackDeferredSingleProductAddToCart() {
    if (!cfg.events || !cfg.events.addtocart) {
      return;
    }

    var eventId = getCookie('_dpfb_atc_eid');
    if (!eventId) {
      return;
    }

    if (hasSentAddToCart(eventId)) {
      consumePreparedAddToCartId();
      return;
    }

    if (trackedEventIds[eventId] || !hasSingleProductAddToCartConfirmation()) {
      return;
    }

    var sourceUrl = getCookie('_dpfb_atc_source_url') || getSourceUrlForEvent('addtocart');
    var payload = getPendingAddToCartPayload();
    maybeTrackPendingAddToCart(sourceUrl, payload);
  }

  function scheduleDeferredAddToCartConfirmation() {
    window.setTimeout(function(){
      maybeTrackDeferredSingleProductAddToCart();
    }, 1600);
  }

  function scheduleAddToCartLifecycleConfirmation() {
    window.setTimeout(function(){
      maybeTrackDeferredSingleProductAddToCart();
    }, 300);

    window.setTimeout(function(){
      maybeTrackDeferredSingleProductAddToCart();
    }, 1200);
  }

  function buildSingleProductAddToCartPayload(form) {
    var quantityField = form ? form.querySelector('input.qty') : null;
    var quantity = quantityField ? parseInt(quantityField.value || '1', 10) : 1;
    var payload = clonePayload(cfg.product || {});
    var variationId = 0;
    var variationSku = '';
    var variationPrice = null;

    if (selectedVariationData && typeof selectedVariationData === 'object') {
      variationId = parseInt(selectedVariationData.variation_id || 0, 10) || 0;
      variationSku = String(selectedVariationData.sku || '');
      if (typeof selectedVariationData.display_price !== 'undefined') {
        variationPrice = parseFloat(selectedVariationData.display_price);
      } else if (typeof selectedVariationData.price !== 'undefined') {
        variationPrice = parseFloat(selectedVariationData.price);
      }
    }

    if (!variationId && form) {
      var variationField = form.querySelector('input[name="variation_id"]');
      variationId = variationField ? parseInt(variationField.value || '0', 10) || 0 : 0;
    }

    payload.num_items = quantity || 1;

    if (cfg.catalog_content_data && variationId && !cfg.variable_use_parent_id) {
      var variationContentId = variationSku && cfg.use_sku ? variationSku : String(variationId);
      payload.content_ids = [variationContentId];
      if (!payload.contents || !payload.contents.length) {
        payload.contents = [{ id: variationContentId }];
      }
      payload.contents[0].id = variationContentId;
    }

    if (cfg.catalog_content_data && (!payload.contents || !payload.contents.length)) {
      payload.contents = [{
        id: payload.content_ids && payload.content_ids[0] ? String(payload.content_ids[0]) : '',
        quantity: payload.num_items
      }];
    }

    if (payload.contents && payload.contents[0]) {
      payload.contents[0].quantity = payload.num_items;
    }

    if (variationPrice !== null && !isNaN(variationPrice)) {
      if (payload.contents && payload.contents[0]) {
        payload.contents[0].item_price = parseFloat(variationPrice.toFixed(2));
      }
      payload.value = parseFloat((variationPrice * payload.num_items).toFixed(2));
    } else if (payload.contents && payload.contents[0] && typeof payload.contents[0].item_price !== 'undefined') {
      var itemPrice = parseFloat(payload.contents[0].item_price || 0);
      if (!isNaN(itemPrice)) {
        payload.contents[0].item_price = parseFloat(itemPrice.toFixed(2));
        payload.value = parseFloat((itemPrice * payload.num_items).toFixed(2));
      }
    } else if (typeof payload.value !== 'undefined') {
      var baseValue = parseFloat(payload.value || 0);
      payload.value = parseFloat((baseValue * payload.num_items).toFixed(2));
    }

    return payload;
  }

  function isAddToCartRequest(url, body) {
    var requestUrl = String(url || '');

    if (
      /[?&]wc-ajax=add_to_cart\b/i.test(requestUrl)
      || /\/wc\/store\/v1\/cart\/add-item\b/i.test(requestUrl)
      || /(?:^|[?&])add-to-cart=\d+/i.test(requestUrl)
      || /(?:^|[?&])action=woocommerce_add_to_cart\b/i.test(requestUrl)
    ) {
      return true;
    }

    if (!body) {
      return false;
    }

    if (typeof body === 'string') {
      return /(?:^|[?&])add-to-cart=\d+/i.test(body) || /(?:^|[?&])action=woocommerce_add_to_cart/i.test(body);
    }

    if (window.FormData && body instanceof window.FormData) {
      return body.has('add-to-cart') || (body.has('product_id') && body.has('quantity'));
    }

    return false;
  }

  function prepareAddToCartForRequest(target) {
    var trigger = target || lastAddToCartTrigger;
    var eventId = addToCartState.id || getCookie('_dpfb_atc_eid');

    if (!eventId) {
      if (trigger && trigger.matches && trigger.matches('form.cart')) {
        eventId = prepareAddToCart(trigger.querySelector('.single_add_to_cart_button, button[name="add-to-cart"]'));
        savePendingAddToCartPayload(buildSingleProductAddToCartPayload(trigger));
      } else {
        eventId = prepareAddToCart(trigger);
      }
    }

    if (trigger && trigger.matches && trigger.matches('form.cart')) {
      setCookie('_dpfb_atc_eid', eventId, 1 / 144);
      setCookie('_dpfb_atc_source_url', getCanonicalPageUrl() || window.location.href, 1 / 144);
      savePendingAddToCartPayload(buildSingleProductAddToCartPayload(trigger));
    }

    startAddToCartDomObserver();

    return eventId || '';
  }

  function bindAddToCartNetworkConfirmation() {
    if (window.__dpfbAddToCartNetworkBound) {
      return;
    }

    window.__dpfbAddToCartNetworkBound = true;

    if (typeof window.fetch === 'function') {
      var nativeFetch = window.fetch;
      window.fetch = function(input, init) {
        var requestUrl = typeof input === 'string' ? input : (input && input.url) ? input.url : '';
        var requestBody = init && init.body ? init.body : '';

        if (isAddToCartRequest(requestUrl, requestBody)) {
          prepareAddToCartForRequest();
        }

        return nativeFetch.apply(this, arguments).then(function(response){
          if (response && response.ok && isAddToCartRequest(requestUrl, requestBody)) {
            window.setTimeout(function(){
              maybeTrackPendingAddToCart();
            }, 0);
          }
          return response;
        });
      };
    }

    if (window.XMLHttpRequest && window.XMLHttpRequest.prototype) {
      var nativeOpen = window.XMLHttpRequest.prototype.open;
      var nativeSend = window.XMLHttpRequest.prototype.send;

      window.XMLHttpRequest.prototype.open = function(method, url) {
        this.__dpfbRequestUrl = url;
        return nativeOpen.apply(this, arguments);
      };

      window.XMLHttpRequest.prototype.send = function(body) {
        this.__dpfbRequestBody = body;
        if (isAddToCartRequest(this.__dpfbRequestUrl, body)) {
          prepareAddToCartForRequest();
        }
        this.addEventListener('load', function(){
          if (this.status >= 200 && this.status < 300 && isAddToCartRequest(this.__dpfbRequestUrl, this.__dpfbRequestBody)) {
            maybeTrackPendingAddToCart();
          }
        });

        return nativeSend.apply(this, arguments);
      };
    }
  }

  function getCartItemKeyFromElement(element) {
    if (!element) {
      return '';
    }

    var key = element.getAttribute('data-cart_item_key') || element.getAttribute('data-cart-item-key') || element.getAttribute('data-key') || '';
    if (key) {
      return key;
    }

    var keyedParent = element.closest('[data-cart_item_key], [data-cart-item-key], [data-key]');
    if (keyedParent) {
      key = keyedParent.getAttribute('data-cart_item_key') || keyedParent.getAttribute('data-cart-item-key') || keyedParent.getAttribute('data-key') || '';
      if (key) {
        return key;
      }
    }

    var href = element.getAttribute('href') || '';
    if (!href) {
      return '';
    }

    try {
      var url = new URL(href, window.location.origin);
      return url.searchParams.get('remove_item') || '';
    } catch (error) {
      var match = href.match(/[?&]remove_item=([^&]+)/);
      return match ? decodeURIComponent(match[1]) : '';
    }
  }

  function getCartItemsArray() {
    if (!cfg.cart_items) {
      return [];
    }

    return Object.keys(cfg.cart_items).map(function(key){
      return cfg.cart_items[key];
    });
  }

  function getRemoveFromCartPayload(element) {
    var key = getCartItemKeyFromElement(element);
    if (key && cfg.cart_items && cfg.cart_items[key]) {
      return cfg.cart_items[key];
    }

    if (element) {
      var removeButtons = Array.prototype.slice.call(document.querySelectorAll('button.wc-block-cart-item__remove-link, button.wc-block-mini-cart-item__remove-link, a.remove, a.remove_from_cart_button'));
      var index = removeButtons.indexOf(element);
      if (index > -1) {
        var items = getCartItemsArray();
        if (items[index]) {
          return items[index];
        }
      }
    }

    return {};
  }

  function prepareRemoveFromCart(element) {
    var eventId = 'dpfb_removefromcart_' + Date.now() + '_' + Math.random().toString(36).slice(2, 10);
    var sourceUrl = getCanonicalPageUrl() || window.location.href;
    var payload = getRemoveFromCartPayload(element);

    setCookie('_dpfb_rfc_eid', eventId, 1 / 144);
    setCookie('_dpfb_rfc_source_url', sourceUrl, 1 / 144);

    if (payload && Object.keys(payload).length) {
      savePendingRemoveFromCartPayload(payload);
    }
  }

  function hasRemoveFromCartConfirmation() {
    try {
      var params = new URLSearchParams(window.location.search);
      if (params.get('removed_item')) {
        return true;
      }
    } catch (error) {
      // Ignore malformed URLs.
    }

    var successNotice = document.querySelector('.woocommerce-message, .woocommerce-notices-wrapper .woocommerce-message');
    if (!successNotice) {
      return false;
    }

    if (successNotice.querySelector('a[href*="undo_item"], a[href*="restore_item"], .restore-item')) {
      return true;
    }

    return /undo/i.test(successNotice.textContent || '');
  }

  function clearPendingRemoveFromCartState() {
    deleteCookie('_dpfb_rfc_eid');
    deleteCookie('_dpfb_rfc_source_url');
    clearPendingRemoveFromCartPayload();
  }

  function maybeTrackPendingRemoveFromCart(sourceUrlOverride) {
    if (!cfg.events || !cfg.events.removefromcart) {
      return false;
    }

    var eventId = getCookie('_dpfb_rfc_eid');
    if (!eventId || trackedEventIds[eventId]) {
      return false;
    }

    var payload = getPendingRemoveFromCartPayload();
    var sourceUrl = sourceUrlOverride || getCookie('_dpfb_rfc_source_url') || getSourceUrlForEvent('removefromcart');

    clearPendingRemoveFromCartState();
    trackEvent('removefromcart', payload, { eventId: eventId, sourceUrl: sourceUrl });
    return true;
  }

  function maybeTrackDeferredRemoveFromCart() {
    if (!cfg.events || !cfg.events.removefromcart) {
      return;
    }

    var eventId = getCookie('_dpfb_rfc_eid');
    if (!eventId || trackedEventIds[eventId] || !hasRemoveFromCartConfirmation()) {
      return;
    }

    maybeTrackPendingRemoveFromCart(getCookie('_dpfb_rfc_source_url') || getSourceUrlForEvent('removefromcart'));
  }

  function isRemoveFromCartRequest(url) {
    return /\/wc\/store\/v1\/cart\/remove-item\b|\/cart\/remove-item\b|remove-item/i.test(String(url || ''));
  }

  function bindRemoveFromCartNetworkConfirmation() {
    if (window.__dpfbRemoveNetworkBound) {
      return;
    }

    window.__dpfbRemoveNetworkBound = true;

    if (typeof window.fetch === 'function') {
      var nativeFetch = window.fetch;
      window.fetch = function(input, init) {
        var requestUrl = typeof input === 'string' ? input : (input && input.url) ? input.url : '';
        return nativeFetch.apply(this, arguments).then(function(response){
          if (response && response.ok && isRemoveFromCartRequest(requestUrl)) {
            window.setTimeout(function(){
              maybeTrackPendingRemoveFromCart();
            }, 0);
          }
          return response;
        });
      };
    }

    if (window.XMLHttpRequest && window.XMLHttpRequest.prototype) {
      var nativeOpen = window.XMLHttpRequest.prototype.open;
      var nativeSend = window.XMLHttpRequest.prototype.send;

      window.XMLHttpRequest.prototype.open = function(method, url) {
        this.__dpfbRequestUrl = url;
        return nativeOpen.apply(this, arguments);
      };

      window.XMLHttpRequest.prototype.send = function() {
        this.addEventListener('load', function(){
          if (this.status >= 200 && this.status < 300 && isRemoveFromCartRequest(this.__dpfbRequestUrl)) {
            maybeTrackPendingRemoveFromCart();
          }
        });

        return nativeSend.apply(this, arguments);
      };
    }
  }

  function bindAddToCartTracking() {
    if (isLandingPageAdModeEnabled()) {
      return;
    }

    bindAddToCartNetworkConfirmation();

    document.addEventListener('click', function(event){
      if (isLandingOrderButtonElement(event.target)) {
        return;
      }

      var button = event.target.closest('.add_to_cart_button, .ajax_add_to_cart, .single_add_to_cart_button, button[name="add-to-cart"], [data-product_id][data-quantity]');
      if (!button) {
        return;
      }
      rememberAddToCartTrigger(button);
      prepareAddToCart(button);
    }, true);

    document.addEventListener('submit', function(event){
      var form = event.target;
      if (!form || !form.matches('form.cart')) {
        return;
      }

      rememberAddToCartTrigger(form);

      var eventId = addToCartState.id || getCookie('_dpfb_atc_eid');
      if (!eventId) {
        eventId = prepareAddToCart(form.querySelector('.single_add_to_cart_button, button[name=\"add-to-cart\"]'));
      }

      var sourceUrl = getCanonicalPageUrl() || window.location.href;
      setCookie('_dpfb_atc_eid', eventId, 1 / 144);
      setCookie('_dpfb_atc_source_url', sourceUrl, 1 / 144);
      savePendingAddToCartContext({
        eventId: eventId,
        sourceUrl: sourceUrl,
        time: Date.now()
      });
      savePendingAddToCartPayload(buildSingleProductAddToCartPayload(form));
      scheduleDeferredAddToCartConfirmation();
    }, true);

    whenJqueryReady(function($){
      $(document.body).on('adding_to_cart', function(nativeEvent, button){
        if (!cfg.events || !cfg.events.addtocart) {
          return;
        }

        if (button && button.length) {
          rememberAddToCartTrigger(button.get(0));
          prepareAddToCartForRequest(button.get(0));
        }
      });

      $(document.body).on('added_to_cart', function(nativeEvent, fragments, cartHash, button){
        if (!cfg.events || !cfg.events.addtocart) {
          return;
        }

        if (!getCookie('_dpfb_atc_eid') && !addToCartState.id && wasRecentlyTrackedAddToCart()) {
          return;
        }

        var payload = {};
        if (button && button.length) {
          payload = buildButtonAddToCartPayload(button.get(0));
        }

        if (cfg.product && cfg.product.content_ids) {
          payload = mergeMissingCommerceFields(payload, cfg.product);
        }
        payload = mergeMissingCommerceFields(payload, getLastViewContentPayload());

        var sourceUrl = getCookie('_dpfb_atc_source_url') || getSourceUrlForEvent('addtocart');
        var eventId = addToCartState.id || getCookie('_dpfb_atc_eid');
        if (!eventId) {
          if (button && button.length) {
            eventId = prepareAddToCart(button.get(0));
          } else {
            return;
          }
        }

        if (hasSentAddToCart(eventId)) {
          consumePreparedAddToCartId();
          return;
        }

        consumePreparedAddToCartId();
        trackEvent('addtocart', payload, { eventId: eventId, sourceUrl: sourceUrl });
        rememberSentAddToCart(eventId);
        rememberTrackedAddToCart(eventId);
        lastAddToCartTrigger = null;
      });

      $(document.body).on('wc_fragments_loaded wc_fragments_refreshed updated_wc_div', function(){
        scheduleAddToCartLifecycleConfirmation();
      });
    });
  }

  function bindRemoveFromCartTracking() {
    bindRemoveFromCartNetworkConfirmation();

    document.addEventListener('click', function(event){
      var removeLink = event.target.closest('a.remove, a.remove_from_cart_button, button.wc-block-cart-item__remove-link, button.wc-block-mini-cart-item__remove-link');
      if (!removeLink || !cfg.events || !cfg.events.removefromcart) {
        return;
      }

      prepareRemoveFromCart(removeLink);

      var removeScope = removeLink.closest('.wc-block-cart-items, .wc-block-mini-cart-items, .widget_shopping_cart_content, form.woocommerce-cart-form') || document;
      var removeRow = removeLink.closest('.wc-block-cart-items__row, .wc-block-mini-cart-items__row, .woocommerce-cart-form__cart-item, .woocommerce-mini-cart-item, tr.cart_item, li');
      var beforeCount = removeScope.querySelectorAll('button.wc-block-cart-item__remove-link, button.wc-block-mini-cart-item__remove-link, a.remove, a.remove_from_cart_button').length;
      var tracked = false;
      var sourceUrl = getCookie('_dpfb_rfc_source_url') || getSourceUrlForEvent('removefromcart');

      function maybeTrackFromDomChange() {
        if (tracked) {
          return;
        }

        var eventId = getCookie('_dpfb_rfc_eid');
        if (!eventId || trackedEventIds[eventId]) {
          return;
        }

        var currentCount = removeScope.querySelectorAll('button.wc-block-cart-item__remove-link, button.wc-block-mini-cart-item__remove-link, a.remove, a.remove_from_cart_button').length;
        var rowRemoved = removeRow ? !document.contains(removeRow) : false;
        if (! rowRemoved && currentCount >= beforeCount && document.contains(removeLink)) {
          return;
        }

        tracked = true;
        observer.disconnect();

        var payload = getPendingRemoveFromCartPayload();
        if ((!payload.content_ids || !payload.content_ids.length) && removeLink) {
          payload = getRemoveFromCartPayload(removeLink);
        }

        clearPendingRemoveFromCartState();
        trackEvent('removefromcart', payload, { eventId: eventId, sourceUrl: sourceUrl });
      }

      var observer = new MutationObserver(function(){
        maybeTrackFromDomChange();
      });

      observer.observe(document.body, { childList: true, subtree: true });
      window.setTimeout(function(){
        maybeTrackFromDomChange();
        observer.disconnect();
      }, 5000);

      if (removeLink.matches('button.wc-block-cart-item__remove-link, button.wc-block-mini-cart-item__remove-link')) {
        window.setTimeout(function(){
          maybeTrackPendingRemoveFromCart(sourceUrl);
        }, 150);
      }
    }, true);

    whenJqueryReady(function($){
      $(document.body).on('removed_from_cart', function(nativeEvent, fragments, cartHash, button){
        if (!cfg.events || !cfg.events.removefromcart) {
          return;
        }

        var payload = getPendingRemoveFromCartPayload();
        var eventId = getCookie('_dpfb_rfc_eid') || getEventId('removefromcart');
        var sourceUrl = getCookie('_dpfb_rfc_source_url') || getSourceUrlForEvent('removefromcart');

        if ((!payload.content_ids || !payload.content_ids.length) && button && button.length) {
          payload = getRemoveFromCartPayload(button.get(0));
        }

        clearPendingRemoveFromCartState();
        trackEvent('removefromcart', payload, { eventId: eventId, sourceUrl: sourceUrl });
      });
    });
  }

  function isLandingPageAdModeEnabled() {
    return !!(cfg.landing_page_ad_mode && cfg.landing_page_ad_mode.enabled);
  }

  function getLandingPageOrderButtonId() {
    var buttonId = cfg.landing_page_ad_mode && cfg.landing_page_ad_mode.button_id ? String(cfg.landing_page_ad_mode.button_id) : 'dp-order-now';
    return buttonId.replace(/^#/, '').trim() || 'dp-order-now';
  }

  function isLandingOrderButtonElement(target) {
    if (!isLandingPageAdModeEnabled() || !target) {
      return false;
    }

    var buttonId = getLandingPageOrderButtonId();
    var current = target;
    while (current && current !== document) {
      if (current.getAttribute && String(current.getAttribute('href') || '').trim() === '#' + buttonId) {
        return true;
      }

      if (current.id === buttonId) {
        return true;
      }
      current = current.parentElement;
    }

    return false;
  }

  function bindLandingCheckoutFieldTracking() {
    var tracked = false;
    var meaningfulBillingFields = [
      'billing_first_name',
      'billing_last_name',
      'billing_phone',
      'billing_email',
      'billing_address_1',
      'billing_billing_name',
      'billing_billing_address'
    ];
    var selectors = [
      'input[name="billing_first_name"]',
      'input[name="billing_last_name"]',
      'input[name="billing_phone"]',
      'input[name="billing_email"]',
      'input[name="billing_address_1"]',
      'textarea[name="billing_address_1"]',
      'input[name="billing_billing_name"]',
      'input[name="billing_billing_address"]',
      'textarea[name="billing_billing_address"]'
    ];

    function isMeaningfulBillingField(field) {
      var fieldName = field && field.name ? String(field.name) : '';
      var fieldType = field && field.type ? String(field.type).toLowerCase() : '';

      if (meaningfulBillingFields.indexOf(fieldName) !== -1) {
        return true;
      }

      if (fieldName.indexOf('billing_') !== 0) {
        return false;
      }

      return ['text', 'tel', 'email', 'textarea'].indexOf(fieldType || field.tagName.toLowerCase()) !== -1;
    }

    function maybeTrackCheckoutStart(event) {
      var field = event && event.target ? event.target : null;
      if (tracked || !field || !isMeaningfulBillingField(field)) {
        return;
      }

      if (String(field.value || '').trim().length < 3) {
        return;
      }

      tracked = true;
      refreshPixelAdvancedMatching();
      trackEvent('initiatecheckout', cfg.cart || {}, { eventId: getEventId('initiatecheckout'), force: true });
    }

    selectors.forEach(function(selector){
      var field = document.querySelector(selector);
      if (!field) {
        return;
      }
      field.addEventListener('input', maybeTrackCheckoutStart, true);
      field.addEventListener('change', maybeTrackCheckoutStart, true);
    });

    document.addEventListener('input', maybeTrackCheckoutStart, true);
    document.addEventListener('change', maybeTrackCheckoutStart, true);
  }

  function bindCheckoutTracking() {
    if (isLandingPageAdModeEnabled()) {
      bindLandingCheckoutFieldTracking();
      return;
    }

    if (!cfg.is_checkout || !cfg.cart || !cfg.events || !cfg.events.initiatecheckout) {
      return;
    }

    var tracked = false;

    function runCheckoutTracking() {
      if (tracked) {
        return;
      }
      tracked = true;
      if (!isCheckoutBlock) {
        refreshPixelAdvancedMatching();
      }
      trackEvent('initiatecheckout', cfg.cart, { eventId: getEventId('initiatecheckout') });
    }

    window.setTimeout(runCheckoutTracking, isCheckoutBlock ? 1400 : 900);
  }

  function emitPageSignals() {
    if (pageSignalsEmitted) {
      return;
    }

    if (!pageSignalEventIds.pageview) {
      pageSignalEventIds.pageview = getEventId('pageview');
    }
    if (!pageSignalEventIds.viewcontent) {
      pageSignalEventIds.viewcontent = getEventId('viewcontent');
    }

    if (cfg.events && cfg.events.pageview) {
      trackEvent('pageview', {}, { eventId: pageSignalEventIds.pageview });
    }

    if (cfg.is_product && cfg.product && cfg.events && cfg.events.viewcontent) {
      saveLastViewContentPayload(cfg.product);
      trackEvent('viewcontent', cfg.product, { eventId: pageSignalEventIds.viewcontent });
    }

    pageSignalsEmitted = true;
  }

  function schedulePageSignals() {
    if (pageSignalsScheduled) {
      return;
    }

    pageSignalsScheduled = true;

    emitPageSignals();
    window.setTimeout(emitPageSignals, 1200);
  }

  function emitCategoryAndSearch() {
    if (cfg.events && cfg.events.viewcategory && cfg.is_category && cfg.category) {
      trackEvent('viewcategory', cfg.category, { eventId: getEventId('viewcategory') });
    }

    if (cfg.events && cfg.events.search && cfg.is_search && cfg.search) {
      trackEvent('search', cfg.search, { eventId: getEventId('search') });
    }
  }

  function bindTimeOnPageTracking() {
    if (!cfg.events || !cfg.events.timeonpage) {
      return;
    }
    if (engagementBindState.timeonpage) {
      return;
    }
    engagementBindState.timeonpage = true;

    var seconds = parseInt(cfg.time_on_page_seconds || 30, 10);
    if (!seconds || seconds < 5) {
      return;
    }

    var fired = false;
    window.setTimeout(function(){
      if (fired) {
        return;
      }
      fired = true;
      trackEvent('timeonpage', {
        time_on_page: seconds,
        page_title: document.title || '',
        page_url: getCanonicalPageUrl() || window.location.href,
        event_action: 'time_on_page',
        event_trigger: 'timer'
      }, { eventId: getEventId('timeonpage') });
    }, seconds * 1000);
  }

  function bindPageScrollTracking() {
    if (!cfg.events || !cfg.events.pagescroll) {
      return;
    }
    if (engagementBindState.pagescroll) {
      return;
    }
    engagementBindState.pagescroll = true;

    var threshold = parseInt(cfg.page_scroll_percent || 50, 10);
    if (!threshold || threshold < 10) {
      threshold = 50;
    }

    var fired = false;
    function checkScroll() {
      if (fired) {
        return;
      }
      var doc = document.documentElement;
      var body = document.body;
      var scrollTop = window.pageYOffset || doc.scrollTop || body.scrollTop || 0;
      var scrollHeight = Math.max(doc.scrollHeight, body.scrollHeight) || 0;
      var clientHeight = doc.clientHeight || window.innerHeight || 0;
      if (!scrollHeight || !clientHeight) {
        return;
      }
      var percent = Math.round((scrollTop + clientHeight) / scrollHeight * 100);
      if (percent >= threshold) {
        fired = true;
        trackEvent('pagescroll', {
          scroll_percent: threshold,
          page_url: getCanonicalPageUrl() || window.location.href,
          page_title: document.title || '',
          event_action: 'scroll',
          event_trigger: 'scroll'
        }, { eventId: getEventId('pagescroll') });
      }
    }

    window.addEventListener('scroll', checkScroll, { passive: true });
    window.setTimeout(checkScroll, 1200);
  }

  function bindFormTracking() {
    if (!cfg.events || !cfg.events.form) {
      return;
    }

    var exclusions = parseDelimitedList(cfg.form_exclusions);
    document.addEventListener('submit', function(event){
      var form = event.target;
      if (!form || !(form instanceof HTMLFormElement)) {
        return;
      }
      if (isExcludedForm(form, exclusions)) {
        return;
      }

      var payload = buildFormPayload(form);
      trackFormSubmission(payload);

      window.setTimeout(function(){
        if (anyFormSuccessDetected(form)) {
          trackFormSubmission(buildFormPayload(form, { form_plugin: 'anyform' }));
        }
      }, 1200);
    }, true);

    document.addEventListener('wpcf7mailsent', function(event){
      var detail = event && event.detail ? event.detail : {};
      var formEl = event && event.target && event.target.querySelector ? event.target.querySelector('form') : null;
      if (formEl && isExcludedForm(formEl, exclusions)) {
        return;
      }
      var payload = buildFormPayload(formEl, {
        form_plugin: 'contact-form-7',
        form_id: sanitizeParamValue(detail.contactFormId || detail.id || '')
      });
      trackFormSubmission(payload);
    });

    document.addEventListener('gform_confirmation_loaded', function(event){
      var detail = event && event.detail ? event.detail : {};
      var formEl = detail && detail.formId ? document.getElementById('gform_' + detail.formId) : null;
      if (formEl && isExcludedForm(formEl, exclusions)) {
        return;
      }
      var payload = buildFormPayload(formEl, {
        form_plugin: 'gravity-forms',
        form_id: sanitizeParamValue(detail.formId || '')
      });
      trackFormSubmission(payload);
    });

    document.addEventListener('nfFormSubmitResponse', function(event){
      var detail = event && event.detail ? event.detail : {};
      var formEl = detail && detail.response && detail.response.data && detail.response.data.form_id
        ? document.getElementById('nf-form-' + detail.response.data.form_id)
        : null;
      if (formEl && isExcludedForm(formEl, exclusions)) {
        return;
      }
      var payload = buildFormPayload(formEl, {
        form_plugin: 'ninja-forms'
      });
      trackFormSubmission(payload);
    });

    document.addEventListener('frmFormComplete', function(event){
      var detail = event && event.detail ? event.detail : {};
      var formEl = detail && detail.formId ? document.getElementById('form_' + detail.formId) : null;
      if (formEl && isExcludedForm(formEl, exclusions)) {
        return;
      }
      var payload = buildFormPayload(formEl, {
        form_plugin: 'formidable'
      });
      trackFormSubmission(payload);
    });

    document.addEventListener('forminator:form:submit:success', function(event){
      var formEl = event && event.target && event.target.closest ? event.target.closest('form') : null;
      if (formEl && isExcludedForm(formEl, exclusions)) {
        return;
      }
      var formId = formEl && formEl.querySelector ? (formEl.querySelector('input[name="form_id"]') || {}).value : '';
      var payload = buildFormPayload(formEl, {
        form_plugin: 'forminator',
        form_id: sanitizeParamValue(formId || '')
      });
      trackFormSubmission(payload);
    });

    document.addEventListener('fluentform_submission_success', function(event){
      var detail = event && event.detail ? event.detail : {};
      var formEl = detail && detail.form ? detail.form : (event && event.target && event.target.closest ? event.target.closest('form') : null);
      if (formEl && isExcludedForm(formEl, exclusions)) {
        return;
      }
      var formId = detail && detail.form && detail.form.getAttribute ? detail.form.getAttribute('data-form_id') : '';
      var payload = buildFormPayload(formEl, {
        form_plugin: 'fluentform',
        form_id: sanitizeParamValue(formId || '')
      });
      trackFormSubmission(payload);
    });

    document.addEventListener('wsf-submit-complete', function(event){
      var detail = event && event.detail ? event.detail : {};
      var formEl = detail && detail.form ? detail.form : (event && event.target && event.target.closest ? event.target.closest('form') : null);
      if (formEl && isExcludedForm(formEl, exclusions)) {
        return;
      }
      var formId = detail && detail.form_id ? detail.form_id : '';
      var payload = buildFormPayload(formEl, {
        form_plugin: 'wsform',
        form_id: sanitizeParamValue(formId || '')
      });
      trackFormSubmission(payload);
    });

    whenJqueryReady(function($){
      $(document).on('wpformsAjaxSubmitSuccess', function(event, details){
        var formId = details && (details.formId || details.id);
        var formEl = formId ? document.getElementById('wpforms-' + formId) : null;
        if (formEl && isExcludedForm(formEl, exclusions)) {
          return;
        }
        var payload = buildFormPayload(formEl, {
          form_plugin: 'wpforms',
          form_id: sanitizeParamValue(formId || '')
        });
        trackFormSubmission(payload);
      });

      $(document).on('submit_success', function(event, response){
        var formId = response && response.data ? response.data.form_id : '';
        var formEl = formId ? document.getElementById('elementor-form-' + formId) : null;
        if (formEl && isExcludedForm(formEl, exclusions)) {
          return;
        }
        var payload = buildFormPayload(formEl, {
          form_plugin: 'elementor',
          form_id: sanitizeParamValue(formId || '')
        });
        trackFormSubmission(payload);
      });
    });
  }

  function bindClickTracking() {
    if (
      !cfg.events ||
      (!cfg.events.outboundclick && !cfg.events.internalclick && !cfg.events.emailclick && !cfg.events.phoneclick && !cfg.events.download)
    ) {
      return;
    }

    var exclusions = parseDelimitedList(cfg.click_exclusions);
    document.addEventListener('click', function(event){
      var link = event.target && event.target.closest ? event.target.closest('a[href]') : null;
      if (!link) {
        return;
      }

      var href = link.getAttribute('href') || '';
      if (exclusions.length) {
        for (var i = 0; i < exclusions.length; i++) {
          if (href.indexOf(exclusions[i]) !== -1) {
            return;
          }
        }
      }
      if (!href || href.indexOf('#') === 0 || href.indexOf('javascript:') === 0 || href.indexOf('mailto:') === 0 || href.indexOf('tel:') === 0) {
        if (href && href.indexOf('mailto:') === 0 && cfg.events.emailclick) {
          var email = parseMailtoAddress(href);
          var emailDomain = email.indexOf('@') !== -1 ? email.split('@').pop() : '';
          trackEvent('emailclick', {
            link_type: 'mailto',
            email_domain: sanitizeParamValue(emailDomain),
            link_text: sanitizeParamValue((link.textContent || '').trim()),
            page_title: document.title || '',
            event_action: 'click',
            event_trigger: 'mailto'
          }, {
            eventId: getEventId('emailclick'),
            delayMs: parseInt(cfg.auto_event_delay_ms || 0, 10) || 0
          });
        }

        if (href && href.indexOf('tel:') === 0 && cfg.events.phoneclick) {
          var phone = parseTelNumber(href);
          trackEvent('phoneclick', {
            link_type: 'tel',
            phone_last4: phone.length >= 4 ? phone.slice(-4) : '',
            link_text: sanitizeParamValue((link.textContent || '').trim()),
            page_title: document.title || '',
            event_action: 'click',
            event_trigger: 'tel'
          }, {
            eventId: getEventId('phoneclick'),
            delayMs: parseInt(cfg.auto_event_delay_ms || 0, 10) || 0
          });
        }

        return;
      }

      var url;
      try {
        url = new URL(href, window.location.href);
      } catch (error) {
        return;
      }

      var urlString = String(url.href || '');
      if (exclusions.length) {
        for (var i = 0; i < exclusions.length; i++) {
          if (urlString.indexOf(exclusions[i]) !== -1) {
            return;
          }
        }
      }

      var text = sanitizeParamValue((link.textContent || '').trim());
      if (cfg.events.download) {
        var hasDownloadAttr = link.hasAttribute && link.hasAttribute('download');
        var extension = '';
        var path = (url.pathname || '').toLowerCase();
        var extMatch = path.match(/\.([a-z0-9]+)$/);
        if (extMatch && extMatch[1]) {
          extension = extMatch[1];
        }
        var isDownload = hasDownloadAttr || (extension && getDownloadExtensions().indexOf(extension) !== -1);
        if (isDownload) {
          var fileName = '';
          if (url && url.pathname) {
            var parts = url.pathname.split('/');
            fileName = parts.length ? parts[parts.length - 1] : '';
          }
          trackEvent('download', {
            link_url: sanitizeParamValue(url.href),
            link_text: text,
            file_extension: sanitizeParamValue(extension),
            download_name: sanitizeParamValue(fileName || text),
            download_type: sanitizeParamValue(extension),
            link_host: sanitizeParamValue(url.host),
            link_path: sanitizeParamValue(url.pathname || '/'),
            page_title: document.title || '',
            event_action: 'download',
            event_trigger: 'link'
          }, {
            eventId: getEventId('download'),
            delayMs: parseInt(cfg.auto_event_delay_ms || 0, 10) || 0
          });
        }
      }

      var isExternal = url.host && url.host !== window.location.host;
      var trackKey = isExternal ? 'outboundclick' : 'internalclick';
      if (!cfg.events[trackKey]) {
        return;
      }

      var payload = {
        link_url: sanitizeParamValue(url.href),
        link_text: text,
        link_host: sanitizeParamValue(url.host),
        link_path: sanitizeParamValue(url.pathname || '/'),
        page_title: document.title || '',
        event_action: 'click',
        event_trigger: isExternal ? 'outbound' : 'internal'
      };

      trackEvent(trackKey, payload, {
        eventId: getEventId(trackKey),
        delayMs: parseInt(cfg.auto_event_delay_ms || 0, 10) || 0
      });
    }, true);
  }

  function bindAdvancedMatchingRefresh() {
    if (cfg.is_checkout) {
      return;
    }

    var selectors = [
      '#billing_email',
      '#billing_phone',
      '#billing_first_name',
      '#billing_last_name',
      'input[name="billing_email"]',
      'input[name="billing_phone"]',
      'input[name="billing_first_name"]',
      'input[name="billing_last_name"]'
    ];

    document.addEventListener('change', function(event){
      if (selectors.some(function(selector){ return event.target && event.target.matches(selector); })) {
        refreshPixelAdvancedMatching();
      }
    }, true);

    document.addEventListener('blur', function(event){
      if (selectors.some(function(selector){ return event.target && event.target.matches(selector); })) {
        refreshPixelAdvancedMatching();
      }
    }, true);
  }

  function bindRegistrationPreparation() {
    document.addEventListener('submit', function(event){
      var form = event.target;
      if (!form) {
        return;
      }

      var isRegistrationForm = form.matches('#registerform, .woocommerce-form-register');
      var isCheckoutRegistration = form.matches('form.checkout') && !!form.querySelector('#createaccount:checked, input[name="createaccount"]:checked');

      if (!isRegistrationForm && !isCheckoutRegistration) {
        return;
      }

      setCookie('_dpfb_reg_source_url', getCanonicalPageUrl() || window.location.href, 1 / 144);
      saveRegistrationUserData();
      saveRegistrationEventData(cfg.complete_registration_data || { status: 'completed' });
    }, true);
  }

  function bindVariationSelection() {
    whenJqueryReady(function($){
      $('form.variations_form').on('found_variation show_variation', function(event, variation){
        if (variation && typeof variation === 'object') {
          selectedVariationData = variation;
        }
      });

      $('form.variations_form').on('hide_variation reset_data', function(){
        selectedVariationData = null;
      });
    });
  }

  function maybeTrackCompleteRegistration() {
    if (!cfg.events || !cfg.events.completeregistration) {
      return;
    }

    var eventId = getCookie('_dpfb_reg_event_id');
    if (!eventId || trackedEventIds[eventId]) {
      return;
    }

    var sourceUrl = getCookie('_dpfb_reg_source_url') || getSourceUrlForEvent('completeregistration');
    var payload = mergeObjects(getRegistrationEventData(), cfg.complete_registration_data || {});
    refreshPixelAdvancedMatching();
    deleteCookie('_dpfb_reg_event_id');
    deleteCookie('_dpfb_reg_source_url');
    payload.event_source_url = sourceUrl;
    trackEvent('completeregistration', payload, { eventId: eventId, sourceUrl: sourceUrl });
    clearRegistrationUserData();
  }

  function emitThankYouPurchase() {
    var recovery = cfg.purchase_recovery && typeof cfg.purchase_recovery === 'object' ? cfg.purchase_recovery : null;
    var isThankYouPurchase = cfg.is_thankyou && cfg.purchase_allowed && cfg.purchase_event_id && cfg.order && cfg.events && cfg.events.purchase;
    var recoveryPurchase = false;
    if (recovery && recovery.eventId && recovery.sourceUrl && recovery.order && cfg.events && cfg.events.purchase) {
      var currentUrl = '';
      var sourceMatches = false;

      try {
        currentUrl = window.location && window.location.href ? String(window.location.href) : '';
      } catch (e) {}

      sourceMatches = !!currentUrl && currentUrl === String(recovery.sourceUrl);
      recoveryPurchase = sourceMatches;
    }
    if (!isThankYouPurchase && !recoveryPurchase) {
      return false;
    }

    var purchaseEventId = isThankYouPurchase ? cfg.purchase_event_id : recovery.eventId;
    var purchaseOrder = isThankYouPurchase ? cfg.order : recovery.order;
    var purchaseOrderId = isThankYouPurchase ? (cfg.order_id || 0) : (recovery.orderId || 0);
    var purchaseSourceUrl = isThankYouPurchase
      ? (cfg.order_received_url || getSourceUrlForEvent('purchase'))
      : recovery.sourceUrl;
    var purchaseAdvanced = isThankYouPurchase
      ? (cfg.order_advanced_matching || {})
      : (recovery.advancedMatching || {});
    var purchaseMarketing = isThankYouPurchase
      ? cfg.purchase_marketing_events
      : recovery.marketingEvents;

    if (!purchaseEventId || !purchaseSourceUrl || !purchaseOrder || !purchaseOrder.currency || !(parseFloat(purchaseOrder.value || 0) > 0)) {
      deleteCookie('_dpfb_purchase_recovery');
      return false;
    }

    if (cfg.catalog_content_data && (!purchaseOrder.content_ids || !purchaseOrder.content_ids.length)) {
      deleteCookie('_dpfb_purchase_recovery');
      return false;
    }

    if (window.__dpfbInlinePurchase || window.__dpfbPurchaseQueued || hasSentPurchase(purchaseEventId)) {
      return true;
    }

    ensurePixelInitWithAdvanced(purchaseAdvanced).then(function(){
      trackEvent('purchase', purchaseOrder, {
        eventId: purchaseEventId,
        orderId: purchaseOrderId,
        sourceUrl: purchaseSourceUrl
      });
      rememberSentPurchase(purchaseEventId);
      deleteCookie('_dpfb_purchase_recovery');

      if (Array.isArray(purchaseMarketing)) {
        purchaseMarketing.forEach(function(evt){
          if (!evt || !evt.eventName || !evt.eventId || trackedEventIds[evt.eventId]) {
            return;
          }
          if (typeof window.fbq === 'function') {
            if (!rememberBrowserEvent(evt.eventId)) {
              return;
            }

            window.fbq('trackCustom', evt.eventName, withSourceUrl(evt.customData || {}, purchaseSourceUrl, 'purchase'), { eventID: evt.eventId });
          }
          trackedEventIds[evt.eventId] = true;
        });
      }
    });

    return true;
  }

  function scheduleThankYouPurchaseTracking() {
    var recovery = cfg.purchase_recovery && typeof cfg.purchase_recovery === 'object' ? cfg.purchase_recovery : null;
    if (
      (!cfg.is_thankyou || !cfg.purchase_allowed || !cfg.purchase_event_id || !cfg.order || !cfg.events || !cfg.events.purchase)
      && !(recovery && recovery.eventId && recovery.sourceUrl && recovery.order && cfg.events && cfg.events.purchase)
    ) {
      return;
    }

    var attempts = 0;
    var timer = window.setInterval(function(){
      attempts += 1;
      if (emitThankYouPurchase() || attempts >= 8) {
        window.clearInterval(timer);
      }
    }, 700);
  }

  function bindThankYouPurchaseLifecycleTracking() {
    var recovery = cfg.purchase_recovery && typeof cfg.purchase_recovery === 'object' ? cfg.purchase_recovery : null;
    if (
      (!cfg.is_thankyou || !cfg.purchase_allowed || !cfg.purchase_event_id || !cfg.order || !cfg.events || !cfg.events.purchase)
      && !(recovery && recovery.eventId && recovery.sourceUrl && recovery.order && cfg.events && cfg.events.purchase)
    ) {
      return;
    }

    window.addEventListener('load', function(){
      emitThankYouPurchase();
      scheduleThankYouPurchaseTracking();
    });

    window.addEventListener('pageshow', function(){
      emitThankYouPurchase();
      scheduleThankYouPurchaseTracking();
    });

    document.addEventListener('visibilitychange', function(){
      if (document.visibilityState === 'visible') {
        emitThankYouPurchase();
        scheduleThankYouPurchaseTracking();
      }
    });
  }

  onReady(function(){
    ensurePixelLibrary();
    ensureFacebookCookies();
    if (serverViaPhp) {
      savePendingQueue([]);
    } else {
      flushPendingQueue();
    }
    bindAdvancedMatchingRefresh();
    bindVariationSelection();
    if (!isCheckoutBlock) {
      bindAddToCartTracking();
      bindRemoveFromCartTracking();
    }
    bindRegistrationPreparation();
    bindCheckoutTracking();
    bindThankYouPurchaseLifecycleTracking();
    maybeTrackDeferredSingleProductAddToCart();
    maybeTrackDeferredRemoveFromCart();
    maybeTrackCompleteRegistration();
    emitPageSignals();
    schedulePageSignals();
    emitCategoryAndSearch();
    bindTimeOnPageTracking();
    bindPageScrollTracking();
    bindFormTracking();
    bindClickTracking();

    emitThankYouPurchase();
    scheduleThankYouPurchaseTracking();
  });

  window.addEventListener('load', emitPageSignals);
  document.addEventListener('visibilitychange', function(){
    if (document.visibilityState === 'visible') {
      emitPageSignals();
    }
  });
  window.addEventListener('pageshow', emitPageSignals);
  window.addEventListener('pageshow', flushPendingQueue);
  window.addEventListener('online', flushPendingQueue);
  window.addEventListener('pagehide', flushPendingQueue);
})(window, document);







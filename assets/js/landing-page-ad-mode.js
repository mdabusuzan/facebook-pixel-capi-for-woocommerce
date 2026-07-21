(function(window, document) {
  'use strict';

  var config = window.DPFB_LANDING_AD_MODE || {};
  if (!config.enabled) {
    return;
  }

  var buttonId = String(config.button_id || 'dp-order-now').replace(/^#/, '').trim() || 'dp-order-now';
  var clickState = window.__dpfbLandingAddToCartState = window.__dpfbLandingAddToCartState || { fired: false };
  var browserSentEventIds = window.__dpfbBrowserSentEventIds = window.__dpfbBrowserSentEventIds || {};

  function normalizePath(value) {
    var raw = String(value || '').trim();
    if (!raw) {
      return '';
    }

    try {
      return new URL(raw, window.location.origin).pathname.replace(/\/+$/, '') || '/';
    } catch (error) {
      return raw.split('?')[0].replace(/\/+$/, '') || '/';
    }
  }

  function isAllowedPage() {
    var mainConfig = window.DPFB || {};
    var currentPath = normalizePath(window.location.pathname || '/');

    if (mainConfig.is_thankyou) {
      return false;
    }

    var configuredPath = normalizePath(config.url_path || '');
    if (!configuredPath) {
      return true;
    }

    return currentPath === configuredPath;
  }

  function getClosestActionElement(target) {
    var current = target;
    while (current && current !== document) {
      if (current.tagName) {
        var tagName = current.tagName.toLowerCase();
        if (tagName === 'a' || tagName === 'button') {
          return current;
        }
      }
      current = current.parentElement;
    }

    return null;
  }

  function isMatchingHashLink(element) {
    if (!element || !element.getAttribute) {
      return false;
    }

    var href = String(element.getAttribute('href') || '').trim();
    return href === '#' + buttonId;
  }

  function findOrderButton(target) {
    var actionElement = getClosestActionElement(target);
    if (actionElement && (actionElement.id === buttonId || isMatchingHashLink(actionElement))) {
      return actionElement;
    }

    var current = target;
    while (current && current !== document) {
      if (current.id === buttonId) {
        return actionElement && current.contains(actionElement) ? actionElement : null;
      }
      current = current.parentElement;
    }

    return null;
  }

  function findAnchor(element) {
    var current = element;
    while (current && current !== document) {
      if (current.tagName && current.tagName.toLowerCase() === 'a') {
        return current;
      }
      current = current.parentElement;
    }

    return null;
  }

  function buildEventId() {
    return 'dpfb_landing_addtocart_' + Date.now() + '_' + Math.random().toString(36).slice(2, 9);
  }

  function getCookie(name) {
    var match = document.cookie.match(new RegExp('(?:^|; )' + name.replace(/([.$?*|{}()[\]\\/+^])/g, '\\$1') + '=([^;]*)'));
    return match ? decodeURIComponent(match[1]) : '';
  }

  function encodeForm(payload) {
    var parts = [];

    function append(key, value) {
      parts.push(encodeURIComponent(key) + '=' + encodeURIComponent(value));
    }

    append('action', 'dpfb_track_event');
    append('nonce', payload.nonce || '');
    append('event_name', 'AddToCart');
    append('event_id', payload.event_id || '');
    append('event_time', String(Math.floor(Date.now() / 1000)));
    append('event_source_url', window.location.href);
    append('order_id', '0');
    append('custom_data', JSON.stringify(payload.custom_data || {}));
    append('user_data', '{}');

    return parts.join('&');
  }

  function sendServerAddToCart(eventId, customData) {
    var mainConfig = window.DPFB || {};
    if (!mainConfig.enable_capi || !mainConfig.ajax_url || !mainConfig.nonce || !eventId) {
      return;
    }

    var xhr = new XMLHttpRequest();
    xhr.open('POST', mainConfig.ajax_url, true);
    xhr.withCredentials = true;
    xhr.setRequestHeader('Content-Type', 'application/x-www-form-urlencoded; charset=UTF-8');

    var fbp = getCookie('_fbp');
    var fbc = getCookie('_fbc');
    if (fbp) {
      xhr.setRequestHeader('X-FB-CK-FBP', fbp);
    }
    if (fbc) {
      xhr.setRequestHeader('X-FB-CK-FBC', fbc);
    }

    xhr.send(encodeForm({
      nonce: mainConfig.nonce,
      event_id: eventId,
      custom_data: customData
    }));
  }

  function buildPayload() {
    var mainConfig = window.DPFB || {};
    var sourcePayload = {};

    if (mainConfig.cart && typeof mainConfig.cart === 'object' && mainConfig.cart.content_ids) {
      sourcePayload = mainConfig.cart;
    } else if (mainConfig.product && typeof mainConfig.product === 'object' && mainConfig.product.content_ids) {
      sourcePayload = mainConfig.product;
    }

    var payload = {
      content_type: sourcePayload.content_type || config.content_type || 'product'
    };
    var value = parseFloat(sourcePayload.value || config.value || 0);

    if (sourcePayload.currency || config.currency) {
      payload.currency = String(sourcePayload.currency || config.currency).toUpperCase();
    }

    if (!isNaN(value) && value >= 0) {
      payload.value = value;
    }

    [
      'content_ids',
      'contents',
      'content_name',
      'content_category',
      'category_name',
      'num_items',
      'product_price',
      'tags'
    ].forEach(function(key) {
      if (sourcePayload[key] !== undefined && sourcePayload[key] !== null && sourcePayload[key] !== '') {
        payload[key] = sourcePayload[key];
      }
    });

    return payload;
  }

  function fireAddToCart(attempt) {
    if (typeof window.fbq === 'function') {
      var mainConfig = window.DPFB || {};
      var pixelId = String(mainConfig.pixel_id || '');
      var eventId = buildEventId();
      var payload = buildPayload();
      payload.event_source_url = window.location.href;
      if (document.referrer && !payload.referrer_url) {
        payload.referrer_url = String(document.referrer || '').replace(/[\r\n\0]/g, '').trim().slice(0, 255);
      }
      window.__dpfbPixelInitState = window.__dpfbPixelInitState || {};

      if (pixelId && !window.__dpfbPixelInitState[pixelId]) {
        window.fbq('init', pixelId);
        window.__dpfbPixelInitState[pixelId] = 1;
      }

      if (browserSentEventIds[eventId]) {
        return;
      }

      browserSentEventIds[eventId] = true;
      window.fbq('track', 'AddToCart', payload, { eventID: eventId });
      sendServerAddToCart(eventId, payload);
      return;
    }

    if (attempt < 8) {
      window.setTimeout(function() {
        fireAddToCart(attempt + 1);
      }, 100);
    }
  }

  function shouldDelayAnchor(event, anchor) {
    if (!anchor || event.defaultPrevented || event.button !== 0 || event.metaKey || event.ctrlKey || event.shiftKey || event.altKey) {
      return false;
    }

    if (anchor.target && anchor.target.toLowerCase() !== '_self') {
      return false;
    }

    var href = anchor.getAttribute('href') || '';
    return href && href.charAt(0) !== '#' && href.indexOf('javascript:') !== 0 && href.indexOf('mailto:') !== 0 && href.indexOf('tel:') !== 0;
  }

  function shouldDelayHashAnchor(event, anchor) {
    if (!anchor || event.defaultPrevented || event.button !== 0 || event.metaKey || event.ctrlKey || event.shiftKey || event.altKey) {
      return false;
    }

    return isMatchingHashLink(anchor);
  }

  if (!isAllowedPage()) {
    return;
  }

  function maybeFireAddToCart(event) {
    var button = findOrderButton(event.target);
    if (!button || clickState.fired || event.isTrusted === false) {
      return null;
    }

    clickState.fired = true;
    fireAddToCart(0);

    return button;
  }

  document.addEventListener('pointerdown', maybeFireAddToCart, true);
  document.addEventListener('touchstart', maybeFireAddToCart, true);
  document.addEventListener('keydown', function(event) {
    if (event.key === 'Enter' || event.key === ' ') {
      maybeFireAddToCart(event);
    }
  }, true);

  document.addEventListener('click', function(event) {
    var button = findOrderButton(event.target);
    if (!button || event.isTrusted === false) {
      return;
    }

    if (!clickState.fired) {
      maybeFireAddToCart(event);
    }

    var anchor = findAnchor(button);
    if (shouldDelayHashAnchor(event, anchor)) {
      event.preventDefault();
      window.setTimeout(function() {
        var target = document.getElementById(buttonId);
        if (target && typeof target.scrollIntoView === 'function') {
          target.scrollIntoView({ behavior: 'smooth', block: 'start' });
        } else {
          window.location.hash = buttonId;
        }
      }, 180);
      return;
    }

    if (!shouldDelayAnchor(event, anchor)) {
      return;
    }

    event.preventDefault();
    window.setTimeout(function() {
      window.location.href = anchor.href;
    }, 350);
  }, true);
})(window, document);

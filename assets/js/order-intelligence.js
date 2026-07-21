(function(document) {
  'use strict';

  var activeDialog = null;
  var activeTrigger = null;

  function closeDialog() {
    if (!activeDialog) {
      return;
    }

    activeDialog.hidden = true;
    activeDialog.style.display = 'none';
    document.body.classList.remove('dpwc-dialog-open');
    if (activeTrigger) {
      activeTrigger.focus();
    }
    activeDialog = null;
    activeTrigger = null;
  }

  document.addEventListener('click', function(event) {
    var accessButton = event.target.closest('.dpwc-access-toggle');
    if (accessButton) {
      event.preventDefault();
      event.stopPropagation();

      if (accessButton.disabled || typeof DPWCOrderAccess === 'undefined') {
        return;
      }

      var feedback = accessButton.parentNode.querySelector('.dpwc-access-feedback');
      var data = new FormData();
      data.append('action', 'dpwc_toggle_order_access');
      data.append('nonce', DPWCOrderAccess.nonce);
      data.append('order_id', accessButton.getAttribute('data-order-id'));
      data.append('type', accessButton.getAttribute('data-access-type'));
      accessButton.disabled = true;
      accessButton.classList.add('is-loading');

      fetch(DPWCOrderAccess.ajaxUrl, {
        method: 'POST',
        credentials: 'same-origin',
        body: data
      })
        .then(function(response) {
          return response.json();
        })
        .then(function(response) {
          if (!response.success || !response.data) {
            throw new Error(response.data && response.data.message ? response.data.message : DPWCOrderAccess.error);
          }

          accessButton.classList.toggle('is-blocked', Boolean(response.data.blocked));
          accessButton.classList.toggle('is-allowed', !response.data.blocked);
          accessButton.setAttribute('aria-pressed', response.data.blocked ? 'true' : 'false');
          accessButton.setAttribute('title', response.data.title);
          if (feedback) {
            feedback.textContent = response.data.message;
          }
        })
        .catch(function(error) {
          if (feedback) {
            feedback.textContent = error.message || DPWCOrderAccess.error;
          }
        })
        .then(function() {
          accessButton.disabled = false;
          accessButton.classList.remove('is-loading');
        });
      return;
    }

    var sendButton = event.target.closest('.dpwc-send-courier__btn');
    if (sendButton) {
      event.preventDefault();
      event.stopPropagation();

      if (sendButton.disabled || typeof DPWCOrderAccess === 'undefined') {
        return;
      }

      var wrapper = sendButton.closest('.dpwc-send-courier');
      var feedback = wrapper ? wrapper.querySelector('.dpwc-send-courier__feedback') : null;
      var data = new FormData();
      data.append('action', 'dpwc_send_to_courier');
      data.append('nonce', DPWCOrderAccess.sendNonce);
      data.append('order_id', wrapper ? wrapper.getAttribute('data-order-id') : '');
      data.append('courier', sendButton.getAttribute('data-courier'));

      sendButton.disabled = true;
      sendButton.classList.add('is-loading');
      if (feedback) {
        feedback.textContent = '';
      }

      fetch(DPWCOrderAccess.ajaxUrl, {
        method: 'POST',
        credentials: 'same-origin',
        body: data
      })
        .then(function(response) {
          return response.json();
        })
        .then(function(response) {
          if (!response.success || !response.data) {
            throw new Error(response.data && response.data.message ? response.data.message : DPWCOrderAccess.sendError);
          }

          sendButton.classList.add('is-sent');
          sendButton.setAttribute('title', response.data.tracking ? 'Tracking: ' + response.data.tracking : response.data.message);
          if (feedback) {
            feedback.textContent = response.data.message;
          }
        })
        .catch(function(error) {
          if (feedback) {
            feedback.textContent = error.message || DPWCOrderAccess.sendError;
          }
        })
        .then(function() {
          sendButton.disabled = false;
          sendButton.classList.remove('is-loading');
        });
      return;
    }

    var trigger = event.target.closest('.dpwc-history-check');
    if (trigger) {
      var dialog = document.getElementById(trigger.getAttribute('aria-controls'));
      if (!dialog) {
        return;
      }

      activeDialog = dialog;
      activeTrigger = trigger;
      dialog.hidden = false;
      dialog.style.display = 'grid';
      document.body.classList.add('dpwc-dialog-open');
      dialog.querySelector('.dpwc-history-dialog__close').focus();
      return;
    }

    if (event.target.closest('.dpwc-history-dialog__close') || (activeDialog && event.target === activeDialog)) {
      closeDialog();
    }
  });

  document.addEventListener('keydown', function(event) {
    if (event.key === 'Escape') {
      closeDialog();
    }
  });
})(document);

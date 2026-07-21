(function () {
    'use strict';

    function toggleCustomEndpoint() {
        var provider = document.getElementById('dpwc-history-api-provider');
        var customRow = document.querySelector('[data-dpwc-custom-endpoint]');
        var fraudDotBdSecretRow = document.querySelector('[data-dpwc-fraud-dot-bd-secret]');
        var providerDescriptions = document.querySelectorAll('[data-dpwc-provider-description]');

        if (!provider) {
            return;
        }

        if (customRow) {
            customRow.hidden = provider.value !== 'custom';
        }

        if (fraudDotBdSecretRow) {
            fraudDotBdSecretRow.hidden = provider.value !== 'fraud_dot_bd';
        }

        providerDescriptions.forEach(function (description) {
            description.hidden = description.getAttribute('data-dpwc-provider-description') !== provider.value;
        });
    }

    function setLoading(container, loading) {
        var button = container.querySelector('.dpwc-history-verification__button');
        var spinner = container.querySelector('.spinner');

        button.disabled = loading;
        button.textContent = loading ? dpwcCourierHistory.checking : (container.classList.contains('dpwc-history-verification--list') ? dpwcCourierHistory.listButton : dpwcCourierHistory.button);
        spinner.classList.toggle('is-active', loading);
    }

    function showResult(container, data) {
        var result = container.querySelector('.dpwc-history-verification__result');
        var error = container.querySelector('.dpwc-history-verification__error');
        var courierSection = result.querySelector('.dpwc-history-verification__couriers');
        var courierBody = result.querySelector('[data-courier-breakdown]');
        var values = {
            delivered: String(data.delivered),
            cancelled: String(data.cancelled),
            returned: String(data.returned),
            success_rate: String(data.success_rate) + '%',
            risk_score: String(data.risk_score)
        };

        Object.keys(values).forEach(function (key) {
            var field = result.querySelector('[data-field="' + key + '"]');
            if (field) {
                field.textContent = values[key];
            }
        });

        if (courierSection && courierBody) {
            courierBody.replaceChildren();

            if (Array.isArray(data.couriers) && data.couriers.length) {
                data.couriers.forEach(function (courier) {
                    var row = document.createElement('tr');
                    var performance = typeof courier.performance === 'number'
                        ? String(courier.performance) + '%'
                        : String(courier.performance || 'N/A');
                    [
                        courier.courier,
                        courier.type || 'Delivery',
                        courier.total,
                        Object.prototype.hasOwnProperty.call(courier, 'result') ? courier.result : courier.delivered,
                        Object.prototype.hasOwnProperty.call(courier, 'failed') ? courier.failed : courier.returned,
                        performance
                    ].forEach(function (value) {
                        var cell = document.createElement('td');
                        cell.textContent = String(value);
                        row.appendChild(cell);
                    });
                    courierBody.appendChild(row);
                });
                courierSection.hidden = false;
            } else {
                courierSection.hidden = true;
            }
        }

        error.hidden = true;
        result.hidden = false;
    }

    function showError(container, message) {
        var result = container.querySelector('.dpwc-history-verification__result');
        var error = container.querySelector('.dpwc-history-verification__error');

        result.hidden = true;
        error.textContent = message || dpwcCourierHistory.error;
        error.hidden = false;
    }

    function openDialog(container) {
        var dialog = container.querySelector('.dpwc-history-dialog');

        if (!dialog) {
            return;
        }

        dialog.hidden = false;
        dialog.style.display = 'block';
    }

    function closeDialog(dialog) {
        if (!dialog) {
            return;
        }

        dialog.hidden = true;
        dialog.style.display = 'none';
    }

    function checkHistory(container) {
        var body = new URLSearchParams();

        openDialog(container);
        body.set('action', 'dpwc_verify_courier_history');
        body.set('nonce', dpwcCourierHistory.nonce);
        if (container.getAttribute('data-order-id')) {
            body.set('order_id', container.getAttribute('data-order-id'));
        }
        if (container.getAttribute('data-phone')) {
            body.set('phone', container.getAttribute('data-phone'));
        }
        setLoading(container, true);

        window.fetch(dpwcCourierHistory.ajaxUrl, {
            method: 'POST',
            credentials: 'same-origin',
            headers: {'Content-Type': 'application/x-www-form-urlencoded; charset=UTF-8'},
            body: body.toString()
        }).then(function (response) {
            if (!response.ok) {
                throw new Error(dpwcCourierHistory.error);
            }

            return response.text();
        }).then(function (body) {
            try {
                return JSON.parse(body);
            } catch (error) {
                throw new Error(dpwcCourierHistory.error);
            }
        }).then(function (response) {
            if (!response.success) {
                throw new Error(response.data && response.data.message ? response.data.message : dpwcCourierHistory.error);
            }

            showResult(container, response.data);
        }).catch(function (error) {
            showError(container, error.message);
        }).finally(function () {
            setLoading(container, false);
        });
    }

    document.addEventListener('DOMContentLoaded', function () {
        var provider = document.getElementById('dpwc-history-api-provider');

        toggleCustomEndpoint();
        if (provider) {
            provider.addEventListener('change', toggleCustomEndpoint);
        }

        document.addEventListener('click', function (event) {
            var button = event.target.closest('.dpwc-history-verification__button');
            var closeButton = event.target.closest('.dpwc-history-dialog__close');
            var dialog = event.target.classList && event.target.classList.contains('dpwc-history-dialog') ? event.target : null;

            if (closeButton) {
                closeDialog(closeButton.closest('.dpwc-history-dialog'));
                return;
            }

            if (dialog) {
                closeDialog(dialog);
                return;
            }

            if (!button) {
                return;
            }

            event.preventDefault();
            checkHistory(button.closest('.dpwc-history-verification'));
        });

        document.addEventListener('keydown', function (event) {
            if (event.key !== 'Escape') {
                return;
            }

            document.querySelectorAll('.dpwc-history-dialog:not([hidden])').forEach(closeDialog);
        });
    });
}());

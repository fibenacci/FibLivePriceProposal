import Plugin from 'src/plugin-system/plugin.class';

export default class FibPriceProposalFormPlugin extends Plugin {
    static options = {
        statusUrlTemplate: '',
        pollInterval: 3000,
        texts: {
            pending: '',
            accepted: '',
            rejected: '',
            completed: '',
            submitSuccess: '',
            checkout: '',
            priceLabel: '',
        },
    };

    init() {
        this.submitButton = this.el.querySelector('button[type="submit"]');
        this.productIdInput = this.el.querySelector('input[name="productId"]');
        this.currencyCode = this.detectCurrencyCode();

        this.liveStatus = {
            container: this.el.querySelector('[data-fib-price-proposal-live-status]'),
            title: this.el.querySelector('[data-fib-price-proposal-live-status-title]'),
            message: this.el.querySelector('[data-fib-price-proposal-live-status-message]'),
            priceRow: this.el.querySelector('[data-fib-price-proposal-live-status-price-row]'),
            priceLabel: this.el.querySelector('[data-fib-price-proposal-live-status-price-label]'),
            priceValue: this.el.querySelector('[data-fib-price-proposal-live-status-price]'),
            checkout: this.el.querySelector('[data-fib-price-proposal-live-status-checkout]'),
        };

        this.pollTimer = null;
        this.currentToken = null;
        this.isSubmitting = false;

        this.el.addEventListener('submit', this.onSubmit.bind(this));
        this.restoreLastProposalPolling();
    }

    destroy() {
        this.stopPolling();
        super.destroy();
    }

    onSubmit(event) {
        if (this.isSubmitting) {
            event.preventDefault();
            this.enableLoadingState();

            return;
        }

        if (!window.fetch) {
            this.enableLoadingState();

            return;
        }

        event.preventDefault();

        this.isSubmitting = true;
        this.enableLoadingState();

        window.fetch(this.el.action, {
            method: 'POST',
            body: new window.FormData(this.el),
            credentials: 'same-origin',
            headers: {
                Accept: 'application/json',
                'X-Requested-With': 'XMLHttpRequest',
            },
        }).then((response) => {
            return response.json().catch(() => ({})).then((payload) => ({ response, payload }));
        }).then(({ response, payload }) => {
            if (!response.ok || payload.success !== true || !payload.proposal?.token) {
                throw new Error(payload.message || 'submit_failed');
            }

            this.currentToken = payload.proposal.token;

            this.persistLastProposalToken(this.currentToken);
            this.renderStatus(payload.proposal, {
                submitMessage: payload.message || this.getText('submitSuccess'),
            });
            this.startPolling(this.currentToken);
        }).catch((error) => {
            this.renderError(error.message || '');
        }).finally(() => {
            this.isSubmitting = false;
            this.disableLoadingState();
        });
    }

    restoreLastProposalPolling() {
        const token = this.getStoredProposalToken();
        if (!token) {
            return;
        }

        this.currentToken = token;
        this.startPolling(token);
    }

    startPolling(token) {
        if (!token) {
            return;
        }

        this.stopPolling();
        this.fetchStatus(token);

        const intervalMs = this.getPollInterval();

        this.pollTimer = window.setInterval(() => {
            this.fetchStatus(token);
        }, intervalMs);
    }

    stopPolling() {
        if (this.pollTimer) {
            window.clearInterval(this.pollTimer);
            this.pollTimer = null;
        }
    }

    fetchStatus(token) {
        const statusUrl = this.buildStatusUrl(token);
        if (!statusUrl) {
            return;
        }

        window.fetch(statusUrl, {
            method: 'GET',
            credentials: 'same-origin',
            headers: {
                Accept: 'application/json',
                'X-Requested-With': 'XMLHttpRequest',
            },
        }).then((response) => {
            return response.json().catch(() => ({})).then((payload) => ({ response, payload }));
        }).then(({ response, payload }) => {
            if (!response.ok || payload.success !== true || !payload.proposal) {
                throw new Error(payload.message || 'status_failed');
            }

            this.renderStatus(payload.proposal);

            if (payload.proposal.status !== 'new') {
                this.stopPolling();
            }

            if (payload.proposal.status === 'completed' || payload.proposal.redeemedAt) {
                this.clearStoredProposalToken();
            }
        });
    }

    renderStatus(proposal, options = {}) {
        if (!this.liveStatus.container || !proposal) {
            return;
        }

        const status = proposal.status;
        const titleMap = {
            new: this.getText('pending'),
            accepted: this.getText('accepted'),
            rejected: this.getText('rejected'),
            completed: this.getText('completed'),
        };

        const submitMessage = options.submitMessage || '';
        const decisionMessage = proposal.decisionMessage || '';
        const fallbackMessage = submitMessage || decisionMessage || '';

        this.liveStatus.container.classList.remove('d-none', 'alert-info', 'alert-success', 'alert-danger', 'alert-secondary');
        this.liveStatus.container.classList.add(this.resolveAlertClass(status));

        if (this.liveStatus.title) {
            this.liveStatus.title.textContent = titleMap[status] || status;
        }

        if (this.liveStatus.message) {
            this.liveStatus.message.textContent = fallbackMessage;
        }

        this.renderPrice(proposal);
        this.renderCheckout(proposal);
    }

    renderError(message) {
        if (!this.liveStatus.container) {
            return;
        }

        this.liveStatus.container.classList.remove('d-none', 'alert-info', 'alert-success', 'alert-secondary');
        this.liveStatus.container.classList.add('alert-danger');

        if (this.liveStatus.title) {
            this.liveStatus.title.textContent = message || this.getText('rejected');
        }

        if (this.liveStatus.message) {
            this.liveStatus.message.textContent = '';
        }

        if (this.liveStatus.priceRow) {
            this.liveStatus.priceRow.classList.add('d-none');
        }

        if (this.liveStatus.checkout) {
            this.liveStatus.checkout.classList.add('d-none');
        }
    }

    renderPrice(proposal) {
        if (!this.liveStatus.priceRow || !this.liveStatus.priceLabel || !this.liveStatus.priceValue) {
            return;
        }

        const price = proposal.finalPrice ?? proposal.requestedPrice;
        if (price === null || price === undefined) {
            this.liveStatus.priceRow.classList.add('d-none');
            return;
        }

        this.liveStatus.priceLabel.textContent = this.getText('priceLabel');
        this.liveStatus.priceValue.textContent = this.formatPrice(price);
        this.liveStatus.priceRow.classList.remove('d-none');
    }

    renderCheckout(proposal) {
        if (!this.liveStatus.checkout) {
            return;
        }

        const canCheckout = proposal.status === 'accepted' && proposal.canCheckout && proposal.checkoutUrl;
        if (!canCheckout) {
            this.liveStatus.checkout.classList.add('d-none');
            this.liveStatus.checkout.setAttribute('href', '#');
            return;
        }

        this.liveStatus.checkout.textContent = this.getText('checkout');
        this.liveStatus.checkout.setAttribute('href', proposal.checkoutUrl);
        this.liveStatus.checkout.classList.remove('d-none');
    }

    resolveAlertClass(status) {
        switch (status) {
            case 'accepted':
                return 'alert-success';
            case 'rejected':
                return 'alert-danger';
            case 'completed':
                return 'alert-secondary';
            default:
                return 'alert-info';
        }
    }

    enableLoadingState() {
        if (!this.submitButton) {
            return;
        }

        this.submitButton.disabled = true;
        this.submitButton.classList.add('is-loading');
    }

    disableLoadingState() {
        if (!this.submitButton) {
            return;
        }

        this.submitButton.disabled = false;
        this.submitButton.classList.remove('is-loading');
    }

    getPollInterval() {
        const raw = Number.parseInt(`${this.options.pollInterval}`, 10);

        return Number.isFinite(raw) && raw >= 1000 ? raw : 3000;
    }

    buildStatusUrl(token) {
        const template = this.options.statusUrlTemplate;
        if (!template) {
            return '';
        }

        return template.replace('__TOKEN__', encodeURIComponent(token));
    }

    getText(key) {
        const texts = this.options.texts;

        return texts[key] || '';
    }

    formatPrice(value) {
        const numericValue = Number.parseFloat(value);
        if (!Number.isFinite(numericValue)) {
            return `${value}`;
        }

        return `${numericValue.toFixed(2)} ${this.currencyCode}`;
    }

    detectCurrencyCode() {
        const codeNode = this.el.querySelector('.input-group-text');
        const code = (codeNode?.textContent || '').trim();

        return code || 'EUR';
    }

    getStorageKey() {
        const productId = this.productIdInput?.value || '';
        if (!productId) {
            return null;
        }

        return `fib-price-proposal-live:${productId}`;
    }

    persistLastProposalToken(token) {
        const key = this.getStorageKey();
        if (!key || !token) {
            return;
        }

        try {
            window.localStorage.setItem(key, token);
        } catch (_error) {
            // ignore storage failures
        }
    }

    getStoredProposalToken() {
        const key = this.getStorageKey();
        if (!key) {
            return null;
        }

        try {
            return window.localStorage.getItem(key);
        } catch (_error) {
            return null;
        }
    }

    clearStoredProposalToken() {
        const key = this.getStorageKey();
        if (!key) {
            return;
        }

        try {
            window.localStorage.removeItem(key);
        } catch (_error) {
        }
    }
}

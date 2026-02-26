import Plugin from 'src/plugin-system/plugin.class';

export default class FibPriceProposalFormPlugin extends Plugin {
    static options = {
        statusUrlTemplate: '',
        pollInterval: 3000,
        initialProposalState: null,
        texts: {
            pending: '',
            accepted: '',
            rejected: '',
            completed: '',
            submitSuccess: '',
            checkout: '',
            checkoutCart: '',
            checkoutCheckout: '',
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
        this.pdpStatus = this.findPdpStatusElements();
        this.buyWidgetCart = this.findBuyWidgetCartElements();

        this.pollTimer = null;
        this.currentToken = null;
        this.isSubmitting = false;
        this.activeProposalBuyAction = null;

        this.el.addEventListener('submit', this.onSubmit.bind(this));
        this.registerBuyWidgetSubmitOverride();
        this.restoreLastProposalPolling();
    }

    destroy() {
        this.stopPolling();
        this.unregisterBuyWidgetSubmitOverride();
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
            this.persistLastProposalState(payload.proposal);
            this.startPolling(this.currentToken);
            this.closeParentModal();
        }).catch((error) => {
            this.renderError(error.message || '');
        }).finally(() => {
            this.isSubmitting = false;
            this.disableLoadingState();
        });
    }

    restoreLastProposalPolling() {
        const initialProposalState = this.options?.initialProposalState;
        if (initialProposalState?.token) {
            this.currentToken = initialProposalState.token;
            this.renderStatus(initialProposalState);
            this.persistLastProposalToken(initialProposalState.token);
            this.persistLastProposalState(initialProposalState);

            if (initialProposalState.status !== 'completed' && !initialProposalState.redeemedAt) {
                this.startPolling(initialProposalState.token);
            }

            return;
        }

        const token = this.getStoredProposalToken();
        if (!token) {
            this.clearStoredProposalState();
            return;
        }

        const proposalState = this.getStoredProposalState();
        if (proposalState?.token === token) {
            this.renderStatus(proposalState);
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
            this.persistLastProposalState(payload.proposal);

            if (payload.proposal.status !== 'new') {
                this.stopPolling();
            }

            if (payload.proposal.status === 'completed' || payload.proposal.redeemedAt) {
                this.clearStoredProposalToken();
                this.clearStoredProposalState();
            }
        });
    }

    renderStatus(proposal, options = {}) {
        if (!proposal) {
            return;
        }

        this.renderStatusBox(this.liveStatus, proposal, options);
        this.renderStatusBox(this.pdpStatus, proposal, options);
        this.syncBuyWidgetCheckoutOverride(proposal);
    }

    renderStatusBox(statusBox, proposal, options = {}) {
        if (!statusBox?.container || !proposal) {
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

        statusBox.container.classList.remove('d-none', 'alert-info', 'alert-success', 'alert-danger', 'alert-secondary');
        statusBox.container.classList.add(this.resolveAlertClass(status));

        if (statusBox.title) {
            statusBox.title.textContent = titleMap[status] || status;
        }

        if (statusBox.message) {
            statusBox.message.textContent = fallbackMessage;
        }

        this.renderPrice(statusBox, proposal);
        this.renderCheckout(statusBox, proposal);
    }

    renderError(message) {
        this.renderErrorBox(this.liveStatus, message);
        this.renderErrorBox(this.pdpStatus, message);
        this.syncBuyWidgetCheckoutOverride(null);
    }

    renderErrorBox(statusBox, message) {
        if (!statusBox?.container) {
            return;
        }

        statusBox.container.classList.remove('d-none', 'alert-info', 'alert-success', 'alert-secondary');
        statusBox.container.classList.add('alert-danger');

        if (statusBox.title) {
            statusBox.title.textContent = message || this.getText('rejected');
        }

        if (statusBox.message) {
            statusBox.message.textContent = '';
        }

        if (statusBox.priceRow) {
            statusBox.priceRow.classList.add('d-none');
        }

        if (statusBox.checkout) {
            statusBox.checkout.classList.add('d-none');
        }
    }

    renderPrice(statusBox, proposal) {
        if (!statusBox?.priceRow || !statusBox.priceLabel || !statusBox.priceValue) {
            return;
        }

        const price = proposal.finalPrice ?? proposal.requestedPrice;
        if (price === null || price === undefined) {
            statusBox.priceRow.classList.add('d-none');
            return;
        }

        statusBox.priceLabel.textContent = this.getText('priceLabel');
        statusBox.priceValue.textContent = this.formatPrice(price);
        statusBox.priceRow.classList.remove('d-none');
    }

    renderCheckout(statusBox, proposal) {
        if (!statusBox?.checkout) {
            return;
        }

        const canCheckout = proposal.status === 'accepted' && proposal.canCheckout && proposal.checkoutUrl;
        if (!canCheckout) {
            statusBox.checkout.classList.add('d-none');
            statusBox.checkout.setAttribute('href', '#');
            return;
        }

        const ctaTextKey = proposal?.checkoutTarget === 'cart' ? 'checkoutCart' : 'checkoutCheckout';
        statusBox.checkout.textContent = this.getText(ctaTextKey) || this.getText('checkout');
        statusBox.checkout.setAttribute('href', proposal.checkoutUrl);
        statusBox.checkout.classList.remove('d-none');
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

    findPdpStatusElements() {
        const productId = this.productIdInput?.value;
        if (!productId || typeof document === 'undefined') {
            return null;
        }

        const container = document.querySelector(`[data-fib-price-proposal-pdp-status="${productId}"]`);
        if (!container) {
            return null;
        }

        return {
            container,
            title: container.querySelector('[data-fib-price-proposal-pdp-status-title]'),
            message: container.querySelector('[data-fib-price-proposal-pdp-status-message]'),
            priceRow: container.querySelector('[data-fib-price-proposal-pdp-status-price-row]'),
            priceLabel: container.querySelector('[data-fib-price-proposal-pdp-status-price-label]'),
            priceValue: container.querySelector('[data-fib-price-proposal-pdp-status-price]'),
            checkout: container.querySelector('[data-fib-price-proposal-pdp-status-checkout]'),
        };
    }

    closeParentModal() {
        const modalEl = this.el.closest('.modal');
        if (!modalEl || !window.bootstrap?.Modal) {
            return;
        }

        const modal = window.bootstrap.Modal.getInstance(modalEl)
            || window.bootstrap.Modal.getOrCreateInstance(modalEl);

        if (modal?.hide) {
            modal.hide();
        }
    }

    findBuyWidgetCartElements() {
        const productId = this.productIdInput?.value;
        if (!productId || typeof document === 'undefined') {
            return null;
        }

        const referencedIdInput = document.querySelector(
            `input[name$="[referencedId]"][value="${productId}"]`
        );
        const form = referencedIdInput?.closest('form');
        const submitButton = form?.querySelector('button[type="submit"]');
        const redirectToInput = form?.querySelector('input[name="redirectTo"]');
        const redirectParametersInput = form?.querySelector('[data-redirect-parameters="true"]');

        if (!form || !submitButton) {
            return null;
        }

        return {
            form,
            submitButton,
            productId,
            redirectToInput,
            redirectParametersInput,
            defaultButtonText: submitButton.textContent || '',
            defaultRedirectTo: redirectToInput?.value || '',
            defaultRedirectParameters: redirectParametersInput?.value || '',
            defaultRedirectParametersDisabled: Boolean(redirectParametersInput?.disabled),
        };
    }

    registerBuyWidgetSubmitOverride() {
        if (!this.buyWidgetCart?.form) {
            return;
        }

        this.onBuyWidgetSubmitBound = this.onBuyWidgetSubmit.bind(this);
        this.buyWidgetCart.form.addEventListener('submit', this.onBuyWidgetSubmitBound, true);
    }

    unregisterBuyWidgetSubmitOverride() {
        if (!this.buyWidgetCart?.form) {
            return;
        }

        if (this.onBuyWidgetSubmitBound) {
            this.buyWidgetCart.form.removeEventListener('submit', this.onBuyWidgetSubmitBound, true);
            this.onBuyWidgetSubmitBound = null;
        }
    }

    onBuyWidgetSubmit(event) {
        if (!this.activeProposalBuyAction || this.activeProposalBuyAction.checkoutTarget !== 'checkout') {
            return;
        }

        event.preventDefault();
        event.stopImmediatePropagation();

        this.submitBuyWidgetFormNatively();
    }

    syncBuyWidgetCheckoutOverride(proposal) {
        if (!this.buyWidgetCart?.submitButton) {
            return;
        }

        const canCheckout = Boolean(
            proposal?.status === 'accepted'
            && proposal?.canCheckout
            && proposal?.token
        );

        if (canCheckout) {
            const checkoutTarget = proposal?.checkoutTarget === 'cart' ? 'cart' : 'checkout';

            this.activeProposalBuyAction = {
                token: proposal.token,
                checkoutTarget,
            };
            this.setBuyWidgetProposalPayloadToken(proposal.token);
            this.setBuyWidgetRedirectTarget(checkoutTarget === 'checkout' ? 'checkout' : null);

            return;
        }

        this.activeProposalBuyAction = null;
        this.setBuyWidgetProposalPayloadToken(null);
        this.setBuyWidgetRedirectTarget(null);
    }

    ensureBuyWidgetProposalPayloadInput() {
        if (!this.buyWidgetCart?.form || !this.buyWidgetCart.productId) {
            return null;
        }

        const inputName = `lineItems[${this.buyWidgetCart.productId}][payload]`;
        let input = this.buyWidgetCart.form.querySelector(`input[name="${inputName}"]`);

        if (!input) {
            input = document.createElement('input');
            input.type = 'hidden';
            input.name = inputName;
            input.disabled = true;
            this.buyWidgetCart.form.appendChild(input);
        }

        return input;
    }

    setBuyWidgetProposalPayloadToken(token) {
        const input = this.ensureBuyWidgetProposalPayloadInput();
        if (!input) {
            return;
        }

        const payload = this.parseBuyWidgetPayload(input.value);

        if (!token) {
            delete payload.priceProposalToken;
            input.value = JSON.stringify(payload);
            input.disabled = Object.keys(payload).length === 0;

            return;
        }

        input.disabled = false;
        payload.priceProposalToken = token;
        input.value = JSON.stringify(payload);
    }

    parseBuyWidgetPayload(rawValue) {
        if (!rawValue) {
            return {};
        }

        try {
            const parsed = JSON.parse(rawValue);

            if (!parsed || typeof parsed !== 'object' || Array.isArray(parsed)) {
                return {};
            }

            return parsed;
        } catch (_error) {
            return {};
        }
    }

    setBuyWidgetRedirectTarget(checkoutTarget) {
        if (!this.buyWidgetCart?.redirectToInput) {
            return;
        }

        if (!checkoutTarget) {
            this.buyWidgetCart.redirectToInput.value = this.buyWidgetCart.defaultRedirectTo;

            if (this.buyWidgetCart.redirectParametersInput) {
                this.buyWidgetCart.redirectParametersInput.value = this.buyWidgetCart.defaultRedirectParameters;
                this.buyWidgetCart.redirectParametersInput.disabled = this.buyWidgetCart.defaultRedirectParametersDisabled;
            }

            return;
        }

        this.buyWidgetCart.redirectToInput.value = checkoutTarget === 'cart'
            ? 'frontend.checkout.cart.page'
            : 'frontend.checkout.confirm.page';

        if (this.buyWidgetCart.redirectParametersInput) {
            this.buyWidgetCart.redirectParametersInput.disabled = true;
            this.buyWidgetCart.redirectParametersInput.value = '{}';
        }
    }

    submitBuyWidgetFormNatively() {
        const form = this.buyWidgetCart?.form;
        if (!form) {
            return;
        }

        HTMLFormElement.prototype.submit.call(form);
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

    getStateStorageKey() {
        const productId = this.productIdInput?.value || '';
        if (!productId) {
            return null;
        }

        return `fib-price-proposal-live-state:${productId}`;
    }

    persistLastProposalState(proposal) {
        const key = this.getStateStorageKey();
        if (!key || !proposal?.token) {
            return;
        }

        try {
            window.localStorage.setItem(key, JSON.stringify(proposal));
        } catch (_error) {
            // ignore storage failures
        }
    }

    getStoredProposalState() {
        const key = this.getStateStorageKey();
        if (!key) {
            return null;
        }

        try {
            const rawValue = window.localStorage.getItem(key);
            if (!rawValue) {
                return null;
            }

            const parsed = JSON.parse(rawValue);
            if (!parsed || typeof parsed !== 'object' || Array.isArray(parsed)) {
                return null;
            }

            return parsed;
        } catch (_error) {
            return null;
        }
    }

    clearStoredProposalState() {
        const key = this.getStateStorageKey();
        if (!key) {
            return;
        }

        try {
            window.localStorage.removeItem(key);
        } catch (_error) {
            // ignore storage failures
        }
    }
}

import template from './sw-product-price-form.html.twig';

Shopware.Component.override('sw-product-price-form', {
    template,

    computed: {
        priceProposalEnabled: {
            get() {
                const value = this.product?.customFields?.fib_price_proposal_enabled;

                return Boolean(value);
            },

            set(value) {
                this.ensureProductCustomFields();
                if (!this.product?.customFields) {
                    return;
                }

                this.product.customFields.fib_price_proposal_enabled = Boolean(value);
            },
        },

        priceProposalMinimumPrice: {
            get() {
                const value = this.product?.customFields?.fib_price_proposal_minimum_price;

                return value === null || value === undefined || value === '' ? null : Number(value);
            },

            set(value) {
                this.ensureProductCustomFields();
                if (!this.product?.customFields) {
                    return;
                }

                if (value === null || value === undefined || value === '') {
                    this.product.customFields.fib_price_proposal_minimum_price = null;

                    return;
                }

                this.product.customFields.fib_price_proposal_minimum_price = Number(value);
            },
        },

        priceProposalAutoRejectBelowMinimumEnabled: {
            get() {
                const value = this.product?.customFields?.fib_price_proposal_auto_reject_below_minimum_enabled;

                return Boolean(value);
            },

            set(value) {
                this.ensureProductCustomFields();
                if (!this.product?.customFields) {
                    return;
                }

                this.product.customFields.fib_price_proposal_auto_reject_below_minimum_enabled = Boolean(value);
            },
        },
    },

    methods: {
        ensureProductCustomFields() {
            if (!this.product) {
                return;
            }

            if (this.product?.customFields) {
                return;
            }

            this.product.customFields = {};
        },
    },
});

import template from './fib-price-proposal-detail.html.twig';
import './fib-price-proposal-detail.scss';

const { Component, Context, Data, Mixin } = Shopware;
const { Criteria } = Data;

Component.register('fib-price-proposal-detail', {
    template,

    inject: ['repositoryFactory', 'fibPriceProposalDecisionService'],

    mixins: [
        Mixin.getByName('notification'),
    ],

    data() {
        return {
            repository: null,
            proposal: null,
            isLoading: false,
            isSaving: false,
            isResending: false,
            decisionFinalPrice: null,
            decisionMessage: '',
            decisionCheckoutTarget: 'checkout',
        };
    },

    computed: {
        proposalId() {
            return this.$route.params.id;
        },

        canDecide() {
            return this.proposal?.status === 'new';
        },

        checkoutTargetOptions() {
            return [
                {
                    value: 'checkout',
                    label: this.$tc('fib-live-auction.priceProposal.detail.checkoutTarget.options.checkout'),
                },
                {
                    value: 'cart',
                    label: this.$tc('fib-live-auction.priceProposal.detail.checkoutTarget.options.cart'),
                },
            ];
        },
    },

    watch: {
        proposalId() {
            this.loadProposal();
        },
    },

    created() {
        this.repository = this.repositoryFactory.create('fib_price_proposal');
        this.loadProposal();
    },

    methods: {
        buildCriteria() {
            const criteria = new Criteria(1, 1);
            criteria.addAssociation('product');
            criteria.addAssociation('customer');
            criteria.addAssociation('currency');
            criteria.addAssociation('salesChannel');

            return criteria;
        },

        loadProposal() {
            if (!this.repository || !this.proposalId) {
                return;
            }

            this.isLoading = true;

            const criteria = this.buildCriteria();
            criteria.addFilter(Criteria.equals('id', this.proposalId));

            return this.repository.search(criteria, Context.api).then((result) => {
                this.proposal = result.first() ?? null;
                this.decisionFinalPrice = this.proposal?.finalPrice ?? this.proposal?.requestedPrice ?? null;
                this.decisionMessage = this.proposal?.decisionMessage ?? '';
                this.decisionCheckoutTarget = this.proposal?.checkoutTarget ?? 'checkout';
            }).catch(() => {
                this.createNotificationError({
                    message: this.$tc('fib-live-auction.priceProposal.notifications.loadError'),
                });
            }).finally(() => {
                this.isLoading = false;
            });
        },

        formatDate(value) {
            if (!value) {
                return '—';
            }

            return Shopware.Utils.format.date(value) || value;
        },

        formatPrice(value, proposal = null) {
            if (value === null || value === undefined) {
                return '—';
            }

            const isoCode = proposal?.currency?.isoCode ?? Context.app.systemCurrencyISOCode;
            return Shopware.Utils.format.currency(value, isoCode);
        },

        customerLabel(item) {
            if (!item) {
                return '';
            }

            if (item.customer) {
                const firstName = item.customer?.firstName ?? '';
                const lastName = item.customer?.lastName ?? '';
                const fullName = `${firstName} ${lastName}`.trim();

                return fullName || item.email;
            }

            return item.email;
        },

        statusLabel(status) {
            return this.$tc(`fib-live-auction.priceProposal.status.${status}`) || status;
        },

        acceptProposal() {
            if (!this.proposal || !this.canDecide) {
                return;
            }

            this.isSaving = true;

            return this.fibPriceProposalDecisionService.accept(this.proposal.id, {
                finalPrice: this.decisionFinalPrice,
                message: this.decisionMessage,
                checkoutTarget: this.decisionCheckoutTarget,
            }).then(() => {
                this.createNotificationSuccess({
                    message: this.$tc('fib-live-auction.priceProposal.notifications.acceptSuccess'),
                });
                return this.loadProposal();
            }).catch(() => {
                this.createNotificationError({
                    message: this.$tc('fib-live-auction.priceProposal.notifications.decisionError'),
                });
            }).finally(() => {
                this.isSaving = false;
            });
        },

        rejectProposal() {
            if (!this.proposal || !this.canDecide) {
                return;
            }

            this.isSaving = true;

            return this.fibPriceProposalDecisionService.reject(this.proposal.id, {
                message: this.decisionMessage,
            }).then(() => {
                this.createNotificationSuccess({
                    message: this.$tc('fib-live-auction.priceProposal.notifications.rejectSuccess'),
                });
                return this.loadProposal();
            }).catch(() => {
                this.createNotificationError({
                    message: this.$tc('fib-live-auction.priceProposal.notifications.decisionError'),
                });
            }).finally(() => {
                this.isSaving = false;
            });
        },

        resendMail() {
            if (!this.proposal?.id) {
                return;
            }

            this.isResending = true;

            return this.fibPriceProposalDecisionService.resend(this.proposal.id).then(() => {
                this.createNotificationSuccess({
                    message: this.$tc('fib-live-auction.priceProposal.notifications.resendSuccess'),
                });
            }).catch(() => {
                this.createNotificationError({
                    message: this.$tc('fib-live-auction.priceProposal.notifications.resendError'),
                });
            }).finally(() => {
                this.isResending = false;
            });
        },
    },
});

import template from './fib-price-proposal-list.html.twig';
import './fib-price-proposal-list.scss';

const { Component, Context, Data, Mixin } = Shopware;
const { Criteria } = Data;

Component.register('fib-price-proposal-list', {
    template,

    inject: ['repositoryFactory', 'fibPriceProposalDecisionService'],

    mixins: [
        Mixin.getByName('notification'),
    ],

    data() {
        return {
            repository: null,
            proposals: [],
            total: 0,
            page: 1,
            limit: 25,
            sortBy: 'createdAt',
            sortDirection: 'DESC',
            isLoading: false,
            actionItemId: null,
        };
    },

    computed: {
        columns() {
            return [
                {
                    property: 'proposalNumber',
                    label: this.$tc('fib-live-auction.priceProposal.list.columns.proposalNumber'),
                    allowResize: true,
                    primary: true,
                    sortable: true,
                },
                {
                    property: 'product',
                    label: this.$tc('fib-live-auction.priceProposal.list.columns.product'),
                    allowResize: true,
                    primary: false,
                },
                {
                    property: 'customer',
                    label: this.$tc('fib-live-auction.priceProposal.list.columns.customer'),
                    allowResize: true,
                },
                {
                    property: 'order',
                    label: this.$tc('fib-live-auction.priceProposal.list.columns.order'),
                    allowResize: true,
                    sortable: false,
                },
                {
                    property: 'requestedPrice',
                    label: this.$tc('fib-live-auction.priceProposal.list.columns.requestedPrice'),
                    align: 'right',
                    sortable: true,
                },
                {
                    property: 'finalPrice',
                    label: this.$tc('fib-live-auction.priceProposal.list.columns.finalPrice'),
                    align: 'right',
                    sortable: true,
                },
                {
                    property: 'status',
                    label: this.$tc('fib-live-auction.priceProposal.list.columns.status'),
                    allowResize: true,
                    sortable: true,
                },
                {
                    property: 'createdAt',
                    label: this.$tc('fib-live-auction.priceProposal.list.columns.createdAt'),
                    allowResize: true,
                    sortable: true,
                },
                {
                    property: 'actions',
                    label: this.$tc('fib-live-auction.priceProposal.list.columns.actions'),
                    allowResize: false,
                    sortable: false,
                },
            ];
        },
    },

    created() {
        this.createdComponent();
    },

    methods: {
        createdComponent() {
            this.repository = this.repositoryFactory.create('fib_price_proposal');
            this.loadProposals();
        },

        buildCriteria() {
            const criteria = new Criteria(this.page, this.limit);
            criteria.addAssociation('product');
            criteria.addAssociation('customer');
            criteria.addAssociation('currency');
            criteria.addAssociation('salesChannel');
            criteria.addAssociation('order');
            criteria.addSorting(Criteria.sort(this.sortBy, this.sortDirection));

            return criteria;
        },

        loadProposals() {
            if (!this.repository) {
                return;
            }

            this.isLoading = true;

            return this.repository.search(this.buildCriteria(), Context.api).then((result) => {
                this.proposals = result;
                this.total = result.total;
            }).catch(() => {
                this.createNotificationError({
                    message: this.$tc('fib-live-auction.priceProposal.notifications.loadError'),
                });
            }).finally(() => {
                this.isLoading = false;
            });
        },

        onPageChange(page) {
            this.page = page;
            this.loadProposals();
        },

        onLimitChange(limit) {
            this.limit = limit;
            this.page = 1;
            this.loadProposals();
        },

        onSortColumn({ sortBy, sortDirection }) {
            this.sortBy = sortBy;
            this.sortDirection = sortDirection;
            this.loadProposals();
        },

        refreshList() {
            this.loadProposals();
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
            if (item.customer) {
                const firstName = item.customer?.firstName ?? '';
                const lastName = item.customer?.lastName ?? '';
                const fullName = `${firstName} ${lastName}`.trim();

                return fullName || item.email;
            }

            return item.email;
        },

        statusVariant(status) {
            switch (status) {
                case 'accepted':
                case 'completed':
                    return 'success';
                case 'rejected':
                    return 'danger';
                default:
                    return 'info';
            }
        },

        statusLabel(status) {
            return this.$tc(`fib-live-auction.priceProposal.status.${status}`) || status;
        },

        openDetailPage(proposalId) {
            if (!proposalId) {
                return;
            }

            this.$router.push({
                name: 'fib.price.proposal.detail',
                params: { id: proposalId },
            });
        },

        canQuickDecide(item) {
            return item?.id && item?.status === 'new';
        },

        quickAccept(item) {
            if (!this.canQuickDecide(item)) {
                return;
            }

            this.actionItemId = item.id;

            return this.fibPriceProposalDecisionService.accept(item.id, {
                finalPrice: item.requestedPrice,
                checkoutTarget: 'checkout',
            }).then(() => {
                this.createNotificationSuccess({
                    message: this.$tc('fib-live-auction.priceProposal.notifications.quickAcceptSuccess'),
                });

                return this.loadProposals();
            }).catch(() => {
                this.createNotificationError({
                    message: this.$tc('fib-live-auction.priceProposal.notifications.decisionError'),
                });
            }).finally(() => {
                this.actionItemId = null;
            });
        },

        quickReject(item) {
            if (!this.canQuickDecide(item)) {
                return;
            }

            this.actionItemId = item.id;

            return this.fibPriceProposalDecisionService.reject(item.id, {}).then(() => {
                this.createNotificationSuccess({
                    message: this.$tc('fib-live-auction.priceProposal.notifications.quickRejectSuccess'),
                });

                return this.loadProposals();
            }).catch(() => {
                this.createNotificationError({
                    message: this.$tc('fib-live-auction.priceProposal.notifications.decisionError'),
                });
            }).finally(() => {
                this.actionItemId = null;
            });
        },
    },
});

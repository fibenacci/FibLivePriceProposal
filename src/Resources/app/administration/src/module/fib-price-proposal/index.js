import '../sw-order/page/fib-price-proposal-list';
import './page/fib-price-proposal-detail';

const { Module } = Shopware;

Module.register('fib-price-proposal', {
    type: 'plugin',
    name: 'fib-price-proposal',
    title: 'fib-live-auction.priceProposal.module.title',
    description: 'fib-live-auction.priceProposal.module.description',
    color: '#A092F0',
    icon: 'regular-tag',
    version: '1.0.0',
    targetVersion: '1.0.0',
    entity: 'fib_price_proposal',

    routes: {
        list: {
            component: 'fib-price-proposal-list',
            path: 'list',
            meta: {
                privilege: 'order.viewer',
            },
        },
        detail: {
            component: 'fib-price-proposal-detail',
            path: 'detail/:id',
            meta: {
                parentPath: 'fib.price.proposal.list',
                privilege: 'order.viewer',
            },
        },
    },

    navigation: [
        {
            id: 'fib-price-proposal',
            label: 'fib-live-auction.priceProposal.module.navigation',
            color: '#A092F0',
            icon: 'regular-tag',
            parent: 'sw-order',
            path: 'fib.price.proposal.list',
            privilege: 'order.viewer',
            position: 35,
        },
    ],
});

import FibPriceProposalFormPlugin from './plugin/fib-price-proposal-form.plugin';

const PluginManager = window.PluginManager;

PluginManager.register(
    'FibPriceProposalForm',
    FibPriceProposalFormPlugin,
    '[data-fib-price-proposal-form]'
);

const initializePlugins = () => {
    if (typeof PluginManager.initializePlugins === 'function') {
        PluginManager.initializePlugins();
    }
};

if (document.readyState === 'loading') {
    document.addEventListener('DOMContentLoaded', initializePlugins);
} else {
    initializePlugins();
}

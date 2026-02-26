const { Locale } = Shopware;

import './service/fib-price-proposal-decision.api.service';
import './module/sw-product/extension/sw-product-price-form';
import './module/fib-price-proposal';

import deDE from './snippet/de-DE.json';
import enGB from './snippet/en-GB.json';

Locale.extend('de-DE', deDE);
Locale.extend('en-GB', enGB);

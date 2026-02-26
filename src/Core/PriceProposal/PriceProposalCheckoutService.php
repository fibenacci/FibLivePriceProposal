<?php declare(strict_types=1);

namespace Fib\PriceProposal\Core\PriceProposal;

use Fib\PriceProposal\Core\Content\PriceProposal\PriceProposalEntity;
use Fib\PriceProposal\Core\PriceProposal\Exception\PriceProposalException;
use Psr\Log\LoggerInterface;
use Shopware\Core\Checkout\Cart\Cart;
use Shopware\Core\Checkout\Cart\LineItem\LineItem;
use Shopware\Core\Checkout\Cart\Price\Struct\CurrencyPriceDefinition;
use Shopware\Core\Checkout\Cart\Price\Struct\QuantityPriceDefinition;
use Shopware\Core\Checkout\Cart\Rule\LineItemRule;
use Shopware\Core\Checkout\Cart\SalesChannel\CartService;
use Shopware\Core\Checkout\Cart\Tax\Struct\TaxRule;
use Shopware\Core\Checkout\Cart\Tax\Struct\TaxRuleCollection;
use Shopware\Core\Checkout\CheckoutPermissions;
use Shopware\Core\Content\Product\Cart\ProductCartProcessor;
use Shopware\Core\Content\Product\ProductEntity;
use Shopware\Core\Defaults;
use Shopware\Core\Framework\Context;
use Shopware\Core\Framework\DataAbstractionLayer\EntityRepository;
use Shopware\Core\Framework\DataAbstractionLayer\Pricing\Price;
use Shopware\Core\Framework\DataAbstractionLayer\Pricing\PriceCollection;
use Shopware\Core\Framework\DataAbstractionLayer\Search\Criteria;
use Shopware\Core\Framework\DataAbstractionLayer\Search\Filter\EqualsFilter;
use Shopware\Core\Framework\Struct\ArrayStruct;
use Shopware\Core\System\SalesChannel\Entity\SalesChannelRepository;
use Shopware\Core\System\SalesChannel\SalesChannelContext;
use Shopware\Core\System\SystemConfig\SystemConfigService;
use Symfony\Contracts\Translation\TranslatorInterface;

class PriceProposalCheckoutService
{
    private const CONFIG_PREFIX = 'FibPriceProposal.config.';

    public function __construct(
        private readonly EntityRepository $priceProposalRepository,
        private readonly EntityRepository $productRepository,
        private readonly SalesChannelRepository $salesChannelProductRepository,
        private readonly CartService $cartService,
        private readonly LoggerInterface $logger,
        private readonly SystemConfigService $systemConfigService,
        private readonly TranslatorInterface $translator
    ) {
    }

    public function addAcceptedProposalToCart(string $token, SalesChannelContext $salesChannelContext): PriceProposalEntity
    {
        $proposal = $this->loadAcceptedProposal($token, $salesChannelContext->getContext());
        $product = $this->getProduct($proposal->getProductId(), $salesChannelContext);

        try {
            $cart = $this->cartService->getCart($salesChannelContext->getToken(), $salesChannelContext);
            $this->addProposalToCart($cart, $proposal, $product, $salesChannelContext);
        } catch (\Throwable $exception) {
            $this->logger->warning('Price proposal checkout failed on existing cart, trying fresh cart', [
                'proposalId' => $proposal->getId(),
                'productId' => $proposal->getProductId(),
                'error' => $exception->getMessage(),
            ]);

            try {
                $freshCart = $this->cartService->createNew($salesChannelContext->getToken());
                $this->addProposalToCart($freshCart, $proposal, $product, $salesChannelContext);
            } catch (\Throwable $fallbackException) {
                $this->logger->error('Price proposal checkout failed while adding line item to cart', [
                    'proposalId' => $proposal->getId(),
                    'productId' => $proposal->getProductId(),
                    'error' => $fallbackException->getMessage(),
                ]);

                throw PriceProposalException::checkoutNotPossible();
            }
        }

        $this->markProposalAsRedeemed($proposal, $salesChannelContext->getContext());

        return $proposal;
    }

    private function addProposalToCart(Cart $cart, PriceProposalEntity $proposal, ProductEntity $product, SalesChannelContext $salesChannelContext): void
    {
        if ($this->applyAsDiscount($salesChannelContext)) {
            $this->addProposalAsDiscount($cart, $proposal, $product, $salesChannelContext);

            return;
        }

        $lineItem = $this->createOverwrittenPriceLineItem($proposal, $product);
        $this->addOrReplaceLineItemWithPriceOverwritePermission($cart, $lineItem, $salesChannelContext);
    }

    private function loadAcceptedProposal(string $token, Context $context): PriceProposalEntity
    {
        $criteria = new Criteria();
        $criteria->addFilter(new EqualsFilter('token', $token));
        $criteria->setLimit(1);

        /** @var PriceProposalEntity|null $proposal */
        $proposal = $this->priceProposalRepository->search($criteria, $context)->first();
        if (!$proposal) {
            throw PriceProposalException::proposalNotFound($token);
        }

        if ($proposal->getStatus() !== PriceProposalStatus::ACCEPTED) {
            throw PriceProposalException::proposalNotAccepted();
        }

        if ($proposal->getRedeemedAt() instanceof \DateTimeInterface) {
            throw PriceProposalException::proposalAlreadyRedeemed();
        }

        if ($proposal->getTokenExpiresAt() && $proposal->getTokenExpiresAt() < new \DateTimeImmutable()) {
            throw PriceProposalException::proposalExpired();
        }

        return $proposal;
    }

    private function getProduct(string $productId, SalesChannelContext $salesChannelContext): ProductEntity
    {
        $criteria = (new Criteria([$productId]))->addAssociation('tax');

        $product = $this->salesChannelProductRepository->search($criteria, $salesChannelContext)->first();
        if ($product instanceof ProductEntity) {
            return $product;
        }

        $fallback = $this->productRepository->search($criteria, $salesChannelContext->getContext())->first();
        if (!$fallback instanceof ProductEntity) {
            throw PriceProposalException::productNotEligible($productId);
        }

        return $fallback;
    }

    private function createOverwrittenPriceLineItem(PriceProposalEntity $proposal, ProductEntity $product): LineItem
    {
        $lineItem = new LineItem(
            'price_proposal_' . $proposal->getId(),
            LineItem::PRODUCT_LINE_ITEM_TYPE,
            $product->getId()
        );
        $lineItem->setStackable(false);
        $lineItem->setRemovable(true);
        $lineItem->setPayloadValue('priceProposalId', $proposal->getId());

        $taxRate = $product->getTax()?->getTaxRate() ?? 0.0;
        $taxRules = new TaxRuleCollection([new TaxRule($taxRate, 100)]);

        $price = $this->getProposalUnitPrice($proposal);
        $lineItem->setPriceDefinition(new QuantityPriceDefinition($price, $taxRules, 1));
        $lineItem->markModifiedByApp();
        $lineItem->addExtension(ProductCartProcessor::CUSTOM_PRICE, new ArrayStruct());

        return $lineItem;
    }

    private function createDiscountModeProductLineItem(PriceProposalEntity $proposal, ProductEntity $product): LineItem
    {
        $lineItem = new LineItem(
            'price_proposal_product_' . $proposal->getId(),
            LineItem::PRODUCT_LINE_ITEM_TYPE,
            $product->getId()
        );
        $lineItem->setStackable(false);
        $lineItem->setRemovable(true);
        $lineItem->setPayloadValue('priceProposalId', $proposal->getId());

        return $lineItem;
    }

    private function createDiscountLineItem(PriceProposalEntity $proposal, float $discountAmount, SalesChannelContext $salesChannelContext): LineItem
    {
        $lineItem = new LineItem(
            'price_proposal_discount_' . $proposal->getId(),
            LineItem::DISCOUNT_LINE_ITEM,
            null,
            1
        );

        $lineItem->setGood(false);
        $lineItem->setStackable(false);
        $lineItem->setRemovable(true);
        $lineItem->setLabel($this->translator->trans('fibLiveAuction.priceProposal.discountLineItemLabel', [
            '%number%' => $proposal->getProposalNumber(),
        ]));
        $lineItem->setPayloadValue('priceProposalId', $proposal->getId());

        $discountPriceCollection = $this->buildDiscountPriceCollection($discountAmount, $salesChannelContext->getCurrencyId());
        $lineItem->setPriceDefinition(new CurrencyPriceDefinition(
            $discountPriceCollection,
            new LineItemRule(LineItemRule::OPERATOR_EQ, [$proposal->getProductId()])
        ));

        return $lineItem;
    }

    private function addProposalAsDiscount(Cart $cart, PriceProposalEntity $proposal, ProductEntity $product, SalesChannelContext $salesChannelContext): void
    {
        $productLineItem = $this->createDiscountModeProductLineItem($proposal, $product);
        $cart = $this->removeLineItems($cart, $salesChannelContext, [
            $productLineItem->getId(),
            'price_proposal_discount_' . $proposal->getId(),
        ]);

        $cart = $this->cartService->add($cart, $productLineItem, $salesChannelContext);
        $addedProductLineItem = $cart->getLineItems()->get($productLineItem->getId());
        if (!$addedProductLineItem instanceof LineItem) {
            throw PriceProposalException::checkoutNotPossible();
        }

        $currentTotal = (float) ($addedProductLineItem->getPrice()?->getTotalPrice() ?? 0.0);
        $targetTotal = $this->getProposalUnitPrice($proposal) * $addedProductLineItem->getQuantity();
        $discountAmount = round(max($currentTotal - $targetTotal, 0.0), 6);

        if ($discountAmount <= 0.0) {
            return;
        }

        $discountLineItem = $this->createDiscountLineItem($proposal, $discountAmount, $salesChannelContext);
        $this->cartService->add($cart, $discountLineItem, $salesChannelContext);
    }

    /**
     * @param string[] $lineItemIds
     */
    private function removeLineItems(Cart $cart, SalesChannelContext $salesChannelContext, array $lineItemIds): Cart
    {
        foreach ($lineItemIds as $lineItemId) {
            if ($cart->getLineItems()->has($lineItemId)) {
                $cart = $this->cartService->remove($cart, $lineItemId, $salesChannelContext);
            }
        }

        return $cart;
    }

    private function addOrReplaceLineItem(Cart $cart, LineItem $lineItem, SalesChannelContext $salesChannelContext): Cart
    {
        if ($cart->getLineItems()->has($lineItem->getId())) {
            $cart = $this->cartService->remove($cart, $lineItem->getId(), $salesChannelContext);
        }

        $updatedCart = $this->cartService->add($cart, $lineItem, $salesChannelContext);
        $addedLineItem = $updatedCart->getLineItems()->get($lineItem->getId());
        if ($addedLineItem !== null) {
            $this->logger->debug('Price proposal line item added to cart', [
                'lineItemId' => $addedLineItem->getId(),
                'referencedId' => $addedLineItem->getReferencedId(),
                'definitionPrice' => $addedLineItem->getPriceDefinition() instanceof QuantityPriceDefinition ? $addedLineItem->getPriceDefinition()->getPrice() : null,
                'calculatedUnitPrice' => $addedLineItem->getPrice()?->getUnitPrice(),
                'modifiedByApp' => $addedLineItem->isModifiedByApp(),
            ]);
        }

        return $updatedCart;
    }

    private function addOrReplaceLineItemWithPriceOverwritePermission(Cart $cart, LineItem $lineItem, SalesChannelContext $salesChannelContext): void
    {
        $originalPermissions = $salesChannelContext->getPermissions();
        $permissions = $originalPermissions;
        $permissions[CheckoutPermissions::ALLOW_PRODUCT_PRICE_OVERWRITES] = true;
        $salesChannelContext->setPermissions($permissions);

        try {
            $this->addOrReplaceLineItem($cart, $lineItem, $salesChannelContext);
        } finally {
            $salesChannelContext->setPermissions($originalPermissions);
        }
    }

    private function getProposalUnitPrice(PriceProposalEntity $proposal): float
    {
        return (float) ($proposal->getFinalPrice() ?? $proposal->getRequestedPrice());
    }

    private function buildDiscountPriceCollection(float $discountAmount, string $currencyId): PriceCollection
    {
        $normalizedDiscount = -1 * abs($discountAmount);
        $collection = new PriceCollection([
            new Price($currencyId, $normalizedDiscount, $normalizedDiscount, true),
        ]);

        if ($currencyId !== Defaults::CURRENCY) {
            $collection->add(new Price(Defaults::CURRENCY, $normalizedDiscount, $normalizedDiscount, true));
        }

        return $collection;
    }

    private function applyAsDiscount(SalesChannelContext $salesChannelContext): bool
    {
        return (bool) $this->systemConfigService->get(
            self::CONFIG_PREFIX . 'priceProposalApplyAsDiscount',
            $salesChannelContext->getSalesChannelId()
        );
    }

    private function markProposalAsRedeemed(PriceProposalEntity $proposal, Context $context): void
    {
        $this->priceProposalRepository->update([[
            'id' => $proposal->getId(),
            'redeemedAt' => new \DateTimeImmutable(),
        ]], $context);
    }
}

<?php declare(strict_types=1);

namespace Fib\PriceProposal\Subscriber;

use Fib\PriceProposal\Core\Content\PriceProposal\PriceProposalEntity;
use Fib\PriceProposal\Core\PriceProposal\PriceProposalStatus;
use Shopware\Core\Checkout\Cart\Event\AfterLineItemAddedEvent;
use Shopware\Core\Checkout\Cart\Event\BeforeLineItemAddedEvent;
use Shopware\Core\Checkout\Cart\LineItem\LineItem;
use Shopware\Core\Checkout\Cart\Price\Struct\QuantityPriceDefinition;
use Shopware\Core\Checkout\Cart\Tax\Struct\TaxRule;
use Shopware\Core\Checkout\Cart\Tax\Struct\TaxRuleCollection;
use Shopware\Core\Checkout\CheckoutPermissions;
use Shopware\Core\Content\Product\Cart\ProductCartProcessor;
use Shopware\Core\Content\Product\ProductEntity;
use Shopware\Core\Framework\Context;
use Shopware\Core\Framework\DataAbstractionLayer\EntityRepository;
use Shopware\Core\Framework\DataAbstractionLayer\Search\Criteria;
use Shopware\Core\Framework\DataAbstractionLayer\Search\Filter\EqualsFilter;
use Shopware\Core\Framework\Struct\ArrayStruct;
use Shopware\Core\System\SystemConfig\SystemConfigService;
use Symfony\Component\EventDispatcher\EventSubscriberInterface;

class PriceProposalCartSubscriber implements EventSubscriberInterface
{
    private const CONFIG_PREFIX = 'FibPriceProposal.config.';

    public function __construct(
        private readonly EntityRepository $priceProposalRepository,
        private readonly EntityRepository $productRepository,
        private readonly SystemConfigService $systemConfigService
    ) {
    }

    public static function getSubscribedEvents(): array
    {
        return [
            BeforeLineItemAddedEvent::class => 'onBeforeLineItemAdded',
            AfterLineItemAddedEvent::class => 'onAfterLineItemAdded',
        ];
    }

    public function onBeforeLineItemAdded(BeforeLineItemAddedEvent $event): void
    {
        $lineItem = $event->getLineItem();

        if ($lineItem->getType() !== LineItem::PRODUCT_LINE_ITEM_TYPE) {
            return;
        }

        $salesChannelContext = $event->getSalesChannelContext();
        if ($this->applyAsDiscount($salesChannelContext->getSalesChannelId())) {
            return;
        }

        $productId = $lineItem->getReferencedId();
        if (empty($productId)) {
            return;
        }

        $proposalToken = $lineItem->getPayload()['priceProposalToken'];
        if (empty($proposalToken)) {
            return;
        }

        $proposal = $this->findAcceptedProposalByToken(
            $proposalToken,
            $productId,
            $salesChannelContext->getSalesChannelId(),
            $salesChannelContext->getContext()
        );

        if (empty($proposal)) {
            return;
        }

        $price = (float) ($proposal->getFinalPrice() ?? $proposal->getRequestedPrice());
        $lineItem->setPriceDefinition(
            new QuantityPriceDefinition(
                $price,
                $this->buildTaxRules($productId, $salesChannelContext->getContext()),
                $lineItem->getQuantity()
            )
        );
        $lineItem->markModifiedByApp();
        $lineItem->addExtension(ProductCartProcessor::CUSTOM_PRICE, new ArrayStruct());
        $lineItem->setPayloadValue('priceProposalId', $proposal->getId());

        $permissions = $salesChannelContext->getPermissions();
        $permissions[CheckoutPermissions::ALLOW_PRODUCT_PRICE_OVERWRITES] = true;
        $salesChannelContext->setPermissions($permissions);
    }

    public function onAfterLineItemAdded(AfterLineItemAddedEvent $event): void
    {
        $proposalIds = [];

        foreach ($event->getLineItems() as $lineItem) {
            $proposalId = $lineItem->getPayload()['priceProposalId'];
            if (empty($proposalId)) {
                continue;
            }

            $proposalIds[$proposalId] = $proposalId;
        }

        if ($proposalIds === []) {
            return;
        }

        $updates = [];
        $redeemedAt = new \DateTimeImmutable();

        foreach ($proposalIds as $proposalId) {
            $updates[] = [
                'id' => $proposalId,
                'redeemedAt' => $redeemedAt,
            ];
        }

        $this->priceProposalRepository->update($updates, $event->getContext());
    }

    private function buildTaxRules(string $productId, Context $context): TaxRuleCollection
    {
        $criteria = (new Criteria([$productId]))->addAssociation('tax');

        $taxRate = 0.0;
        $product = $this->productRepository->search($criteria, $context)->first();
        if ($product instanceof ProductEntity) {
            $taxRate = $product->getTax()?->getTaxRate() ?? 0.0;
        }

        return new TaxRuleCollection([new TaxRule($taxRate, 100)]);
    }

    private function findAcceptedProposalByToken(
        string $token,
        string $productId,
        string $salesChannelId,
        Context $context
    ): ?PriceProposalEntity {
        $criteria = (new Criteria())
            ->addFilter(new EqualsFilter('token', $token))
            ->addFilter(new EqualsFilter('productId', $productId))
            ->addFilter(new EqualsFilter('salesChannelId', $salesChannelId))
            ->setLimit(1);

        /** @var PriceProposalEntity|null $proposal */
        $proposal = $this->priceProposalRepository->search($criteria, $context)->first();
        if (!$proposal instanceof PriceProposalEntity) {
            return null;
        }

        if ($proposal->getStatus() !== PriceProposalStatus::ACCEPTED) {
            return null;
        }

        if ($proposal->getRedeemedAt() instanceof \DateTimeInterface) {
            return null;
        }

        $expiresAt = $proposal->getTokenExpiresAt();
        if ($expiresAt instanceof \DateTimeInterface && $expiresAt < new \DateTimeImmutable()) {
            return null;
        }

        return $proposal;
    }

    private function applyAsDiscount(string $salesChannelId): bool
    {
        return (bool) $this->systemConfigService->get(
            self::CONFIG_PREFIX . 'priceProposalApplyAsDiscount',
            $salesChannelId
        );
    }
}

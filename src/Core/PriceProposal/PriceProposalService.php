<?php declare(strict_types=1);

namespace Fib\PriceProposal\Core\PriceProposal;

use Fib\PriceProposal\Core\Content\PriceProposal\PriceProposalEntity;
use Fib\PriceProposal\Core\PriceProposal\Event\PriceProposalRejectedEvent;
use Fib\PriceProposal\Core\PriceProposal\Event\PriceProposalSubmittedEvent;
use Fib\PriceProposal\Core\PriceProposal\Exception\PriceProposalException;
use Shopware\Core\Content\Product\ProductEntity;
use Shopware\Core\Framework\Context;
use Shopware\Core\Framework\DataAbstractionLayer\EntityRepository;
use Shopware\Core\Framework\DataAbstractionLayer\Search\Criteria;
use Shopware\Core\Framework\DataAbstractionLayer\Search\Filter\EqualsFilter;
use Shopware\Core\Framework\Event\EventData\MailRecipientStruct;
use Shopware\Core\Framework\Notification\NotificationService;
use Shopware\Core\Framework\Uuid\Uuid;
use Shopware\Core\System\SalesChannel\SalesChannelContext;
use Shopware\Core\System\SystemConfig\SystemConfigService;
use Symfony\Contracts\EventDispatcher\EventDispatcherInterface;
use Symfony\Contracts\Translation\TranslatorInterface;

class PriceProposalService
{
    private const PRODUCT_FLAG = 'fib_price_proposal_enabled';
    private const PRODUCT_MINIMUM_PRICE = 'fib_price_proposal_minimum_price';
    private const PRODUCT_AUTO_REJECT_BELOW_MINIMUM_ENABLED = 'fib_price_proposal_auto_reject_below_minimum_enabled';
    private const CONFIG_PREFIX = 'FibPriceProposal.config.';

    public function __construct(
        private readonly EntityRepository $priceProposalRepository,
        private readonly EntityRepository $productRepository,
        private readonly PriceProposalNumberGenerator $numberGenerator,
        private readonly EventDispatcherInterface $eventDispatcher,
        private readonly NotificationService $notificationService,
        private readonly SystemConfigService $configService,
        private readonly TranslatorInterface $translator
    ) {
    }

    public function submitProposal(
        string $productId,
        ?string $customerId,
        string $email,
        string $amount,
        ?string $message,
        SalesChannelContext $salesChannelContext
    ): PriceProposalEntity {
        $normalizedEmail = trim($email);
        if ($normalizedEmail === '') {
            throw PriceProposalException::emailMissing();
        }

        if (!filter_var($normalizedEmail, FILTER_VALIDATE_EMAIL)) {
            throw PriceProposalException::emailMissing();
        }

        $normalizedAmount = $this->normalizeAmount($amount);
        if ($normalizedAmount <= 0) {
            throw PriceProposalException::invalidAmount();
        }

        $product = $this->getProduct($productId, $salesChannelContext->getContext());
        if (!$this->isProductEligible($product)) {
            throw PriceProposalException::productNotEligible($productId);
        }

        $autoRejectBelowMinimumEnabled = $this->resolveAutoRejectBelowMinimumEnabled($product, $salesChannelContext);
        $minimumPrice = $autoRejectBelowMinimumEnabled ? $this->resolveMinimumPrice($product, $salesChannelContext) : null;
        $autoReject = $autoRejectBelowMinimumEnabled && $minimumPrice !== null && $normalizedAmount < $minimumPrice;

        $proposalId = Uuid::randomHex();
        $token = bin2hex(random_bytes(32));
        $proposalNumber = $this->numberGenerator->generateNext();
        $decisionMessage = $autoReject
            ? $this->translator->trans('fibLiveAuction.priceProposal.autoReject.minimumPrice', [
                '%minimum%' => number_format($minimumPrice, 2, '.', ''),
            ])
            : null;
        $decisionAt = $autoReject ? new \DateTimeImmutable() : null;

        $this->priceProposalRepository->create([[
            'id' => $proposalId,
            'productId' => $productId,
            'productVersionId' => $product->getVersionId(),
            'salesChannelId' => $salesChannelContext->getSalesChannelId(),
            'customerId' => $customerId,
            'currencyId' => $salesChannelContext->getCurrencyId(),
            'email' => $normalizedEmail,
            'proposalNumber' => $proposalNumber,
            'status' => $autoReject ? PriceProposalStatus::REJECTED : PriceProposalStatus::NEW,
            'requestedPrice' => $this->formatAmount($normalizedAmount),
            'token' => $token,
            'message' => $message,
            'decisionMessage' => $decisionMessage,
            'decisionAt' => $decisionAt,
        ]], $salesChannelContext->getContext());

        $proposal = $this->getProposal($proposalId, $salesChannelContext->getContext());
        $payload = $this->buildFlowPayload($proposal);
        $recipients = new MailRecipientStruct([$proposal->getEmail() => $proposal->getEmail()]);

        if ($autoReject) {
            $event = new PriceProposalRejectedEvent(
                $salesChannelContext->getContext(),
                $salesChannelContext->getSalesChannelId(),
                $proposal->getProductId(),
                $recipients,
                $payload
            );
            $this->eventDispatcher->dispatch($event, $event->getName());

            return $proposal;
        }

        $event = new PriceProposalSubmittedEvent(
            $salesChannelContext->getContext(),
            $salesChannelContext->getSalesChannelId(),
            $proposal->getProductId(),
            $recipients,
            $payload
        );
        $this->eventDispatcher->dispatch($event, $event->getName());
        $this->createAdminNotification($proposal, $salesChannelContext->getContext());

        return $proposal;
    }

    private function getProduct(string $productId, Context $context): ProductEntity
    {
        $criteria = (new Criteria([$productId]))
            ->addAssociation('customFields');

        /** @var ProductEntity|null $product */
        $product = $this->productRepository->search($criteria, $context)->first();
        if (!$product) {
            throw PriceProposalException::productNotEligible($productId);
        }

        return $product;
    }

    private function isProductEligible(ProductEntity $product): bool
    {
        $customFields = $product->getCustomFields() ?? [];

        return (bool)($customFields[self::PRODUCT_FLAG] ?? false);
    }

    private function resolveMinimumPrice(ProductEntity $product, SalesChannelContext $salesChannelContext): ?float
    {
        $customFields = $product->getCustomFields() ?? [];
        return $this->normalizeOptionalAmount($customFields[self::PRODUCT_MINIMUM_PRICE] ?? null);
    }

    private function resolveAutoRejectBelowMinimumEnabled(
        ProductEntity $product,
        SalesChannelContext $salesChannelContext
    ): bool {
        $customFields = $product->getCustomFields() ?? [];

        if (array_key_exists(self::PRODUCT_AUTO_REJECT_BELOW_MINIMUM_ENABLED, $customFields)) {
            return (bool) $customFields[self::PRODUCT_AUTO_REJECT_BELOW_MINIMUM_ENABLED];
        }

        return (bool) $this->configService->get(
            self::CONFIG_PREFIX . 'priceProposalAutoRejectBelowMinimumEnabled',
            $salesChannelContext->getSalesChannelId()
        );
    }

    private function normalizeAmount(string $amount): float
    {
        $normalized = (float) str_replace(',', '.', $amount);

        return round($normalized, 6);
    }

    private function normalizeOptionalAmount(mixed $value): ?float
    {
        if ($value === null || $value === '') {
            return null;
        }

        if (!is_scalar($value)) {
            return null;
        }

        $normalized = (float) str_replace(',', '.', (string) $value);
        if ($normalized <= 0) {
            return null;
        }

        return round($normalized, 6);
    }

    private function formatAmount(float $amount): string
    {
        return number_format($amount, 6, '.', '');
    }

    private function createAdminNotification(PriceProposalEntity $proposal, Context $context): void
    {
        $this->notificationService->createNotification([
            'id' => Uuid::randomHex(),
            'status' => 'info',
            'adminOnly' => true,
            'requiredPrivileges' => ['order.viewer'],
            'message' => $this->translator->trans('fibLiveAuction.priceProposal.adminNotification.submitted', [
                '%proposalNumber%' => $proposal->getProposalNumber(),
                '%email%' => $proposal->getEmail(),
                '%requestedPrice%' => (string) $proposal->getRequestedPrice(),
            ]),
        ], $context);
    }

    public function getProposalByToken(string $token, Context $context): PriceProposalEntity
    {
        $criteria = new Criteria();
        $criteria->addFilter(new EqualsFilter('token', $token));
        $criteria->setLimit(1);

        /** @var PriceProposalEntity|null $proposal */
        $proposal = $this->priceProposalRepository->search($criteria, $context)->first();
        if (!$proposal) {
            throw PriceProposalException::proposalNotFound($token);
        }

        return $proposal;
    }

    public function getProposal(string $id, Context $context): PriceProposalEntity
    {
        /** @var PriceProposalEntity|null $proposal */
        $proposal = $this->priceProposalRepository->search(new Criteria([$id]), $context)->first();
        if (!$proposal) {
            throw PriceProposalException::proposalNotFound($id);
        }

        return $proposal;
    }

    /**
     * @return array<string, mixed>
     */
    public function buildLiveStatusPayload(PriceProposalEntity $proposal): array
    {
        $isExpired = $proposal->getTokenExpiresAt() instanceof \DateTimeInterface
            && $proposal->getTokenExpiresAt() < new \DateTimeImmutable();

        $canCheckout = $proposal->getStatus() === PriceProposalStatus::ACCEPTED
            && !$isExpired
            && !($proposal->getRedeemedAt() instanceof \DateTimeInterface);

        return [
            'id' => $proposal->getId(),
            'token' => $proposal->getToken(),
            'status' => $proposal->getStatus(),
            'requestedPrice' => $proposal->getRequestedPrice(),
            'finalPrice' => $proposal->getFinalPrice() !== null ? (float) $proposal->getFinalPrice() : null,
            'message' => $proposal->getMessage(),
            'decisionMessage' => $proposal->getDecisionMessage(),
            'proposalNumber' => $proposal->getProposalNumber(),
            'decisionAt' => $proposal->getDecisionAt()?->format(DATE_ATOM),
            'tokenExpiresAt' => $proposal->getTokenExpiresAt()?->format(DATE_ATOM),
            'redeemedAt' => $proposal->getRedeemedAt()?->format(DATE_ATOM),
            'isExpired' => $isExpired,
            'canCheckout' => $canCheckout,
            'checkoutTarget' => PriceProposalCheckoutTarget::normalize($proposal->getCheckoutTarget()),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function buildFlowPayload(PriceProposalEntity $proposal): array
    {
        return [
            'id' => $proposal->getId(),
            'productId' => $proposal->getProductId(),
            'email' => $proposal->getEmail(),
            'proposalNumber' => $proposal->getProposalNumber(),
            'status' => $proposal->getStatus(),
            'requestedPrice' => $proposal->getRequestedPrice(),
            'finalPrice' => $proposal->getFinalPrice(),
            'message' => $proposal->getMessage(),
            'decisionMessage' => $proposal->getDecisionMessage(),
            'token' => $proposal->getToken(),
            'checkoutTarget' => PriceProposalCheckoutTarget::normalize($proposal->getCheckoutTarget()),
        ];
    }
}

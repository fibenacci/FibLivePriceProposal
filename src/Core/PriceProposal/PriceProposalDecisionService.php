<?php declare(strict_types=1);

namespace Fib\PriceProposal\Core\PriceProposal;

use Fib\PriceProposal\Core\Content\PriceProposal\PriceProposalEntity;
use Fib\PriceProposal\Core\PriceProposal\Event\PriceProposalAcceptedEvent;
use Fib\PriceProposal\Core\PriceProposal\Event\PriceProposalRejectedEvent;
use Fib\PriceProposal\Core\PriceProposal\Event\PriceProposalSubmittedEvent;
use Fib\PriceProposal\Core\PriceProposal\Exception\PriceProposalException;
use Shopware\Core\Framework\Context;
use Shopware\Core\Framework\DataAbstractionLayer\EntityRepository;
use Shopware\Core\Framework\DataAbstractionLayer\Search\Criteria;
use Shopware\Core\Framework\DataAbstractionLayer\Search\Filter\EqualsFilter;
use Shopware\Core\Framework\Event\EventData\MailRecipientStruct;
use Shopware\Core\Framework\Uuid\Uuid;
use Shopware\Core\System\SalesChannel\SalesChannelEntity;
use Shopware\Core\System\SystemConfig\SystemConfigService;
use Symfony\Contracts\EventDispatcher\EventDispatcherInterface;

class PriceProposalDecisionService
{
    private const CONFIG_PREFIX = 'FibPriceProposal.config.';

    public function __construct(
        private readonly EntityRepository $priceProposalRepository,
        private readonly EntityRepository $salesChannelRepository,
        private readonly SystemConfigService $configService,
        private readonly EventDispatcherInterface $eventDispatcher
    ) {
    }

    public function accept(
        string $proposalId,
        ?string $finalPrice,
        ?string $message,
        ?string $checkoutTarget,
        Context $context
    ): void {
        $proposal = $this->getProposal($proposalId, $context);

        $finalAmount = $finalPrice !== null ? $this->formatAmount($finalPrice) : $proposal->getRequestedPrice();
        $expiresAt = (new \DateTimeImmutable())->modify(sprintf('+%d hours', $this->getTokenValidityHours()));
        $decisionTime = new \DateTimeImmutable();

        $this->priceProposalRepository->update([[
            'id' => $proposalId,
            'status' => PriceProposalStatus::ACCEPTED,
            'finalPrice' => $finalAmount,
            'decisionMessage' => $message,
            'decisionAt' => $decisionTime,
            'tokenExpiresAt' => $expiresAt,
            'checkoutTarget' => PriceProposalCheckoutTarget::normalize($checkoutTarget),
        ]], $context);

        $updatedProposal = $this->getProposal($proposalId, $context);
        $this->dispatchAcceptedEvent($updatedProposal, $context);
    }

    public function reject(string $proposalId, ?string $message, Context $context): void
    {
        $proposal = $this->getProposal($proposalId, $context);

        $this->priceProposalRepository->update([[
            'id' => $proposal->getId(),
            'status' => PriceProposalStatus::REJECTED,
            'finalPrice' => null,
            'decisionMessage' => $message,
            'decisionAt' => new \DateTimeImmutable(),
            'tokenExpiresAt' => null,
        ]], $context);

        $updatedProposal = $this->getProposal($proposalId, $context);
        $this->dispatchRejectedEvent($updatedProposal, $context);
    }

    public function resendNotification(string $proposalId, Context $context): void
    {
        $proposal = $this->getProposal($proposalId, $context);

        switch ($proposal->getStatus()) {
            case PriceProposalStatus::ACCEPTED:
                $this->dispatchAcceptedEvent($proposal, $context);
                break;
            case PriceProposalStatus::REJECTED:
                $this->dispatchRejectedEvent($proposal, $context);
                break;
            default:
                $this->dispatchSubmittedEvent($proposal, $context);
        }
    }

    private function getProposal(string $proposalId, Context $context): PriceProposalEntity
    {
        /** @var PriceProposalEntity|null $proposal */
        $proposal = $this->priceProposalRepository->search(new Criteria([$proposalId]), $context)->first();
        if (!$proposal) {
            throw PriceProposalException::proposalNotFound($proposalId);
        }

        return $proposal;
    }

    private function buildCheckoutUrl(PriceProposalEntity $proposal, Context $context): string
    {
        $salesChannel = $this->findSalesChannel($proposal->getSalesChannelId(), $context);
        if (!$salesChannel || $salesChannel->getDomains()->count() === 0) {
            return '/price-proposal/checkout/' . $proposal->getToken();
        }

        $domain = $salesChannel->getDomains()->first();
        $baseUrl = rtrim((string) $domain->getUrl(), '/');

        return sprintf('%s/price-proposal/checkout/%s', $baseUrl, $proposal->getToken());
    }

    private function findSalesChannel(?string $salesChannelId, Context $context): ?SalesChannelEntity
    {
        if (!$salesChannelId) {
            return null;
        }

        $criteria = new Criteria([$salesChannelId]);
        $criteria->addAssociation('domains');
        /** @var SalesChannelEntity|null $salesChannel */
        $salesChannel = $this->salesChannelRepository->search($criteria, $context)->first();

        return $salesChannel;
    }

    private function getTokenValidityHours(): int
    {
        return (int)($this->configService->get(self::CONFIG_PREFIX . 'priceProposalTokenValidityHours') ?? 48);
    }

    private function formatAmount(string $amount): string
    {
        $normalized = (float) str_replace(',', '.', $amount);

        return number_format(max($normalized, 0.01), 6, '.', '');
    }

    private function dispatchSubmittedEvent(PriceProposalEntity $proposal, Context $context): void
    {
        $payload = $this->buildFlowPayload($proposal);
        $recipients = new MailRecipientStruct([$proposal->getEmail() => $proposal->getEmail()]);
        $event = new PriceProposalSubmittedEvent(
            $context,
            $proposal->getSalesChannelId() ?? '',
            $proposal->getProductId(),
            $recipients,
            $payload
        );
        $this->eventDispatcher->dispatch($event, $event->getName());
    }

    private function dispatchAcceptedEvent(PriceProposalEntity $proposal, Context $context): void
    {
        $checkoutUrl = $this->buildCheckoutUrl($proposal, $context);
        $payload = $this->buildFlowPayload($proposal);
        $recipients = new MailRecipientStruct([$proposal->getEmail() => $proposal->getEmail()]);
        $event = new PriceProposalAcceptedEvent(
            $context,
            $proposal->getSalesChannelId() ?? '',
            $proposal->getProductId(),
            $recipients,
            $payload,
            $checkoutUrl
        );
        $this->eventDispatcher->dispatch($event, $event->getName());
    }

    private function dispatchRejectedEvent(PriceProposalEntity $proposal, Context $context): void
    {
        $payload = $this->buildFlowPayload($proposal);
        $recipients = new MailRecipientStruct([$proposal->getEmail() => $proposal->getEmail()]);
        $event = new PriceProposalRejectedEvent(
            $context,
            $proposal->getSalesChannelId() ?? '',
            $proposal->getProductId(),
            $recipients,
            $payload
        );
        $this->eventDispatcher->dispatch($event, $event->getName());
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
            'tokenExpiresAt' => $proposal->getTokenExpiresAt()?->format(DATE_ATOM),
            'decisionAt' => $proposal->getDecisionAt()?->format(DATE_ATOM),
            'checkoutTarget' => PriceProposalCheckoutTarget::normalize($proposal->getCheckoutTarget()),
        ];
    }
}

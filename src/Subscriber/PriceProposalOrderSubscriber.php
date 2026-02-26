<?php declare(strict_types=1);

namespace Fib\PriceProposal\Subscriber;

use Doctrine\DBAL\Connection;
use Fib\PriceProposal\Core\PriceProposal\PriceProposalStatus;
use Psr\Log\LoggerInterface;
use Shopware\Core\Checkout\Cart\Event\CheckoutOrderPlacedEvent;
use Shopware\Core\Framework\Context;
use Shopware\Core\Framework\DataAbstractionLayer\EntityRepository;
use Shopware\Core\Framework\DataAbstractionLayer\Search\Criteria;
use Shopware\Core\Framework\DataAbstractionLayer\Search\Filter\EqualsFilter;
use Shopware\Core\Framework\Uuid\Uuid;
use Symfony\Component\EventDispatcher\EventSubscriberInterface;

class PriceProposalOrderSubscriber implements EventSubscriberInterface
{
    public function __construct(
        private readonly EntityRepository $priceProposalRepository,
        private readonly Connection $connection,
        private readonly LoggerInterface $logger
    ) {
    }

    public static function getSubscribedEvents(): array
    {
        return [
            CheckoutOrderPlacedEvent::class => 'onCheckoutOrderPlaced',
        ];
    }

    public function onCheckoutOrderPlaced(CheckoutOrderPlacedEvent $event): void
    {
        try {
            $proposalIds = $this->extractPriceProposalIdsFromOrder($event->getOrderId());
            $proposalIds = $this->filterAcceptedProposalIds($proposalIds, $event->getContext());
            if (empty($proposalIds)) {
                return;
            }

            $completedAt = new \DateTimeImmutable();
            $updates = [];

            foreach ($proposalIds as $proposalId) {
                $updates[] = [
                    'id' => $proposalId,
                    'status' => PriceProposalStatus::COMPLETED,
                    'orderId' => $event->getOrderId(),
                    'orderVersionId' => $event->getOrder()->getVersionId(),
                    'completedAt' => $completedAt,
                    'redeemedAt' => $completedAt,
                ];
            }

            $this->priceProposalRepository->update($updates, $event->getContext());
        } catch (\Throwable $exception) {
            $this->logger->error('Failed to complete price proposal for order', [
                'orderId' => $event->getOrderId(),
                'error' => $exception->getMessage(),
            ]);
        }
    }

    /**
     * @return string[]
     */
    private function extractPriceProposalIdsFromOrder(string $orderId): array
    {
        $payloadRows = $this->connection->fetchFirstColumn(
            'SELECT payload FROM order_line_item WHERE order_id = :orderId AND payload IS NOT NULL',
            ['orderId' => Uuid::fromHexToBytes($orderId)]
        );

        $proposalIds = [];
        foreach ($payloadRows as $payloadJson) {
            if (!is_string($payloadJson) || $payloadJson === '') {
                continue;
            }

            $payload = json_decode($payloadJson, true);
            if (!is_array($payload)) {
                continue;
            }

            $proposalId = $payload['priceProposalId'] ?? null;
            if (!is_string($proposalId) || !Uuid::isValid($proposalId)) {
                continue;
            }

            $proposalIds[$proposalId] = $proposalId;
        }

        return array_values($proposalIds);
    }

    /**
     * @param string[] $proposalIds
     *
     * @return string[]
     */
    private function filterAcceptedProposalIds(array $proposalIds, Context $context): array
    {
        if ($proposalIds === []) {
            return [];
        }

        $criteria = new Criteria($proposalIds);
        $criteria->addFilter(new EqualsFilter('status', PriceProposalStatus::ACCEPTED));

        return $this->priceProposalRepository->searchIds($criteria, $context)->getIds();
    }
}

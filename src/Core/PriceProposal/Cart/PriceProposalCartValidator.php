<?php declare(strict_types=1);

namespace Fib\PriceProposal\Core\PriceProposal\Cart;

use Fib\PriceProposal\Core\Content\PriceProposal\PriceProposalCollection;
use Fib\PriceProposal\Core\Content\PriceProposal\PriceProposalEntity;
use Fib\PriceProposal\Core\PriceProposal\PriceProposalStatus;
use Shopware\Core\Checkout\Cart\Cart;
use Shopware\Core\Checkout\Cart\CartValidatorInterface;
use Shopware\Core\Checkout\Cart\Error\Error;
use Shopware\Core\Checkout\Cart\Error\ErrorCollection;
use Shopware\Core\Checkout\Cart\Error\GenericCartError;
use Shopware\Core\Framework\DataAbstractionLayer\EntityRepository;
use Shopware\Core\Framework\DataAbstractionLayer\Search\Criteria;
use Shopware\Core\Framework\DataAbstractionLayer\Search\Filter\EqualsAnyFilter;
use Shopware\Core\Framework\Uuid\Uuid;
use Shopware\Core\System\SalesChannel\SalesChannelContext;

class PriceProposalCartValidator implements CartValidatorInterface
{
    private const ERROR_KEY = 'fibPriceProposalAuthRequired';

    public function __construct(
        private readonly EntityRepository $priceProposalRepository,
        private readonly EntityRepository $customerRepository
    ) {
    }

    public function validate(Cart $cart, ErrorCollection $errors, SalesChannelContext $context): void
    {
        $proposalIds = $this->extractProposalIds($cart);
        if ($proposalIds === []) {
            return;
        }

        $customer = $context->getCustomer();
        if ($customer === null) {
            $this->addError($errors, self::ERROR_KEY, []);

            return;
        }

        /** @var PriceProposalCollection $proposals */
        $proposals = $this->priceProposalRepository->search(new Criteria($proposalIds), $context->getContext())->getEntities();

        foreach ($proposalIds as $proposalId) {
            $proposal = $proposals->get($proposalId);
            if (!$proposal instanceof PriceProposalEntity) {
                $this->addError($errors, $proposalId, []);

                continue;
            }

            if ($proposal->getStatus() !== PriceProposalStatus::ACCEPTED) {
                $this->addError($errors, $proposalId, []);

                continue;
            }

            $boundCustomerId = $proposal->getCustomerId();
            if (!empty($boundCustomerId)) {
                if ($boundCustomerId !== $customer->getId()) {
                    $this->addError($errors, $proposalId, ['expectedEmail' => $proposal->getEmail()]);
                }

                continue;
            }

            $proposalEmail = strtolower(trim($proposal->getEmail()));
            $currentEmail = strtolower(trim((string) $customer->getEmail()));

            if ($proposalEmail === '' || $proposalEmail !== $currentEmail) {
                $this->addError($errors, $proposalId, ['expectedEmail' => $proposal->getEmail()]);

                continue;
            }

            if ($this->emailBelongsToOtherCustomer($proposal->getEmail(), $customer->getId(), $context)) {
                $this->addError($errors, $proposalId, ['expectedEmail' => $proposal->getEmail()]);
            }
        }
    }

    /**
     * @return string[]
     */
    private function extractProposalIds(Cart $cart): array
    {
        $proposalIds = [];

        foreach ($cart->getLineItems()->getFlat() as $lineItem) {
            $proposalId = $lineItem->getPayloadValue('priceProposalId');
            if (!is_string($proposalId) || !Uuid::isValid($proposalId)) {
                continue;
            }

            $proposalIds[$proposalId] = $proposalId;
        }

        return array_values($proposalIds);
    }

    private function emailBelongsToOtherCustomer(string $email, string $currentCustomerId, SalesChannelContext $context): bool
    {
        $criteria = (new Criteria())
            ->addFilter(new EqualsAnyFilter('email', [strtolower(trim($email)), trim($email)]))
            ->setLimit(10);

        $ids = $this->customerRepository->searchIds($criteria, $context->getContext())->getIds();
        foreach ($ids as $id) {
            if ($id !== $currentCustomerId) {
                return true;
            }
        }

        return false;
    }

    /**
     * @param array<string, mixed> $parameters
     */
    private function addError(ErrorCollection $errors, string $proposalId, array $parameters): void
    {
        $errorId = self::ERROR_KEY . '-' . $proposalId;
        if ($errors->has($errorId)) {
            return;
        }

        $errors->add(new GenericCartError(
            $errorId,
            self::ERROR_KEY,
            $parameters,
            Error::LEVEL_ERROR,
            true,
            false,
            true
        ));
    }
}

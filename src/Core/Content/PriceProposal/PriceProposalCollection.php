<?php declare(strict_types=1);

namespace Fib\PriceProposal\Core\Content\PriceProposal;

use Shopware\Core\Framework\DataAbstractionLayer\EntityCollection;

/**
 * @method void                       add(PriceProposalEntity $entity)
 * @method void                       set(string $key, PriceProposalEntity $entity)
 * @method PriceProposalEntity[]      getIterator()
 * @method PriceProposalEntity[]      getElements()
 * @method PriceProposalEntity|null   get(string $key)
 * @method PriceProposalEntity|null   first()
 * @method PriceProposalEntity|null   last()
 */
class PriceProposalCollection extends EntityCollection
{
    protected function getExpectedClass(): string
    {
        return PriceProposalEntity::class;
    }
}

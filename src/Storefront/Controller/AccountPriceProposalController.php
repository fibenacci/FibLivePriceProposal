<?php declare(strict_types=1);

namespace Fib\PriceProposal\Storefront\Controller;

use Fib\PriceProposal\Storefront\Page\Account\PriceProposal\CustomerPriceProposalPageLoader;
use Shopware\Core\System\SalesChannel\SalesChannelContext;
use Shopware\Storefront\Controller\StorefrontController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

#[Route(defaults: ['_routeScope' => ['storefront']])]
class AccountPriceProposalController extends StorefrontController
{
    public function __construct(
        private readonly CustomerPriceProposalPageLoader $pageLoader
    ) {
    }

    #[Route(path: '/account/price-proposals',
        name: 'frontend.account.fib.price_proposals',
        defaults: ['_loginRequired' => true, '_noStore' => true],
        methods: ['GET']
    )]
    public function proposals(Request $request, SalesChannelContext $context): Response
    {
        $page = $this->pageLoader->load($request, $context);

        return $this->renderStorefront('@FibPriceProposal/storefront/page/account/fib-price-proposals/index.html.twig', [
            'page' => $page,
        ]);
    }
}

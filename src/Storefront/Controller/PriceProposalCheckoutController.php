<?php declare(strict_types=1);

namespace Fib\PriceProposal\Storefront\Controller;

use Fib\PriceProposal\Core\PriceProposal\Exception\PriceProposalException;
use Fib\PriceProposal\Core\PriceProposal\PriceProposalCheckoutService;
use Fib\PriceProposal\Core\PriceProposal\PriceProposalCheckoutTarget;
use Psr\Log\LoggerInterface;
use Shopware\Core\Checkout\Customer\CustomerEntity;
use Shopware\Core\System\SalesChannel\SalesChannelContext;
use Shopware\Storefront\Controller\StorefrontController;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

#[Route(defaults: ['_routeScope' => ['storefront']])]
class PriceProposalCheckoutController extends StorefrontController
{
    public function __construct(
        private readonly PriceProposalCheckoutService $checkoutService,
        private readonly LoggerInterface $logger
    ) {
    }

    #[Route(path: '/price-proposal/checkout/{token}',
        name: 'frontend.fib.price_proposal.checkout',
        methods: ['GET']
    )]
    public function checkout(string $token, SalesChannelContext $salesChannelContext): Response
    {
        try {
            $proposal = $this->checkoutService->addAcceptedProposalToCart($token, $salesChannelContext);
            $this->addFlash(self::SUCCESS, $this->trans('fibLiveAuction.flash.priceProposalCheckout.addedToCart'));

            if (!$salesChannelContext->getCustomer() instanceof CustomerEntity) {
                return $this->redirectToRoute('frontend.checkout.register.page', [
                    'redirectTo' => PriceProposalCheckoutTarget::normalize($proposal->getCheckoutTarget()) === PriceProposalCheckoutTarget::CART
                        ? 'frontend.checkout.cart.page'
                        : 'frontend.checkout.confirm.page',
                    'proposalEmail' => $proposal->getEmail(),
                ]);
            }

            if (PriceProposalCheckoutTarget::normalize($proposal->getCheckoutTarget()) === PriceProposalCheckoutTarget::CART) {
                return $this->redirectToRoute('frontend.checkout.cart.page');
            }

            return $this->redirectToRoute('frontend.checkout.confirm.page');
        } catch (PriceProposalException $exception) {
            $parameters = [];
            foreach ($exception->getParameters() as $key => $value) {
                $parameters[sprintf('%%%s%%', $key)] = (string) $value;
            }

            $this->addFlash(self::DANGER, $this->trans($exception->getMessage(), $parameters));
        } catch (\Throwable $exception) {
            $this->logger->error('Unhandled price proposal checkout error', [
                'token' => $token,
                'error' => $exception->getMessage(),
                'class' => $exception::class,
            ]);

            $this->addFlash(self::DANGER, $this->trans('fibLiveAuction.flash.priceProposalCheckout.redeemFailed'));
        }

        return $this->redirectToRoute('frontend.checkout.cart.page');
    }
}

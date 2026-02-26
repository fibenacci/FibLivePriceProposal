<?php declare(strict_types=1);

namespace Fib\PriceProposal\Storefront\Controller;

use Fib\PriceProposal\Core\PriceProposal\Exception\PriceProposalException;
use Fib\PriceProposal\Core\PriceProposal\PriceProposalService;
use Fib\PriceProposal\Core\PriceProposal\PriceProposalStatus;
use Shopware\Core\System\SalesChannel\SalesChannelContext;
use Shopware\Storefront\Controller\StorefrontController;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

#[Route(defaults: ['_routeScope' => ['storefront']])]
class PriceProposalController extends StorefrontController
{
    public function __construct(
        private readonly PriceProposalService $priceProposalService
    ) {
    }

    #[Route(path: '/price-proposal/submit',
        name: 'frontend.fib.price_proposal.submit',
        defaults: ['XmlHttpRequest' => true],
        methods: ['POST']
    )]
    public function submit(
        Request $request,
        SalesChannelContext $salesChannelContext
    ): Response {
        $productId = $request->request->getString('productId');
        $amount = $request->request->getString('amount');
        $email = $request->request->getString('email');
        $message = $request->request->getString('message');
        $isAjax = $this->isAjaxRequest($request);

        try {
            $proposal = $this->priceProposalService->submitProposal(
                $productId,
                $salesChannelContext->getCustomerId(),
                $email,
                $amount,
                $message,
                $salesChannelContext
            );

            if ($isAjax) {
                return new JsonResponse([
                    'success' => true,
                    'proposal' => $this->buildProposalStatusResponseData($proposal->getToken(), $salesChannelContext),
                    'message' => $proposal->getStatus() === PriceProposalStatus::NEW
                        ? $this->trans('fibLiveAuction.flash.priceProposal.submitted')
                        : '',
                ], Response::HTTP_CREATED);
            }

            if ($proposal->getStatus() === PriceProposalStatus::NEW) {
                $this->addFlash(self::SUCCESS, $this->trans('fibLiveAuction.flash.priceProposal.submitted'));
            } else {
                $this->addFlash(self::DANGER, (string) $proposal->getDecisionMessage());
            }
        } catch (PriceProposalException $exception) {
            $parameters = [];

            foreach ($exception->getParameters() as $key => $value) {
                $parameters[sprintf('%%%s%%', $key)] = (string) $value;
            }

            if ($isAjax) {
                return new JsonResponse([
                    'success' => false,
                    'message' => $this->trans($exception->getMessage(), $parameters),
                ], Response::HTTP_BAD_REQUEST);
            }

            $this->addFlash(self::DANGER, $this->trans($exception->getMessage(), $parameters));
        } catch (\Throwable) {
            if ($isAjax) {
                return new JsonResponse([
                    'success' => false,
                    'message' => $this->trans('fibLiveAuction.flash.priceProposal.failed'),
                ], Response::HTTP_INTERNAL_SERVER_ERROR);
            }

            $this->addFlash(self::DANGER, $this->trans('fibLiveAuction.flash.priceProposal.failed'));
        }

        return $this->redirectToRoute('frontend.detail.page', ['productId' => $productId]);
    }

    #[Route(path: '/price-proposal/status/{token}',
        name: 'frontend.fib.price_proposal.status',
        defaults: ['XmlHttpRequest' => true],
        methods: ['GET']
    )]
    public function status(
        string $token,
        SalesChannelContext $salesChannelContext
    ): JsonResponse {
        try {
            return new JsonResponse([
                'success' => true,
                'proposal' => $this->buildProposalStatusResponseData($token, $salesChannelContext),
            ]);
        } catch (PriceProposalException $exception) {
            $parameters = [];
            foreach ($exception->getParameters() as $key => $value) {
                $parameters[sprintf('%%%s%%', $key)] = (string) $value;
            }

            return new JsonResponse([
                'success' => false,
                'message' => $this->trans($exception->getMessage(), $parameters),
            ], Response::HTTP_NOT_FOUND);
        }
    }

    private function isAjaxRequest(Request $request): bool
    {
        if ($request->isXmlHttpRequest()) {
            return true;
        }

        $acceptHeader = (string) $request->headers->get('Accept', '');

        return str_contains($acceptHeader, 'application/json');
    }

    /**
     * @return array<string, mixed>
     */
    private function buildProposalStatusResponseData(
        string $token,
        SalesChannelContext $salesChannelContext
    ): array {
        $proposal = $this->priceProposalService->getProposalByToken($token, $salesChannelContext->getContext());
        $payload = $this->priceProposalService->buildLiveStatusPayload($proposal);
        $payload['checkoutUrl'] = $this->generateUrl('frontend.fib.price_proposal.checkout', [
            'token' => $proposal->getToken(),
        ]);

        return $payload;
    }
}

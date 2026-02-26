<?php declare(strict_types=1);

namespace Fib\PriceProposal\Controller\Api;

use Fib\PriceProposal\Core\PriceProposal\PriceProposalDecisionService;
use Shopware\Core\Framework\Context;
use Shopware\Core\Framework\Validation\DataBag\RequestDataBag;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

#[Route(defaults: ['_routeScope' => ['api']])]
class PriceProposalActionController extends AbstractController
{
    public function __construct(
        private readonly PriceProposalDecisionService $decisionService
    ) {
    }

    #[Route(
        path: '/api/_action/fib-price-proposal/{id}/accept',
        name: 'api.action.fib_price_proposal.accept',
        defaults: ['_acl' => ['order.editor']],
        methods: ['POST']
    )]
    public function accept(
        string $id,
        RequestDataBag $dataBag,
        Context $context
    ): JsonResponse {
        $finalPrice = $dataBag->getString('finalPrice');
        $message = $dataBag->getString('message');
        $checkoutTarget = $dataBag->getString('checkoutTarget');

        $this->decisionService->accept($id, $finalPrice, $message, $checkoutTarget, $context);

        return new JsonResponse(null, Response::HTTP_NO_CONTENT);
    }

    #[Route(
        path: '/api/_action/fib-price-proposal/{id}/reject',
        name: 'api.action.fib_price_proposal.reject',
        defaults: ['_acl' => ['order.editor']],
        methods: ['POST']
    )]
    public function reject(
        string $id,
        RequestDataBag $dataBag,
        Context $context
    ): JsonResponse {
        $message = $dataBag->getString('message');

        $this->decisionService->reject($id, $message, $context);

        return new JsonResponse(null, Response::HTTP_NO_CONTENT);
    }

    #[Route(
        path: '/api/_action/fib-price-proposal/{id}/resend',
        name: 'api.action.fib_price_proposal.resend',
        defaults: ['_acl' => ['order.editor']],
        methods: ['POST']
    )]
    public function resend(
        string $id,
        Context $context
    ): JsonResponse {
        $this->decisionService->resendNotification($id, $context);

        return new JsonResponse(null, Response::HTTP_NO_CONTENT);
    }
}

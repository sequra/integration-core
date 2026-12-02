<?php

namespace SeQura\Core\BusinessLogic\Webhook\Handler;

use Exception;
use SeQura\Core\BusinessLogic\Domain\Connection\Exceptions\ConnectionDataNotFoundException;
use SeQura\Core\BusinessLogic\Domain\Connection\Exceptions\CredentialsNotFoundException;
use SeQura\Core\BusinessLogic\Domain\Deployments\Exceptions\DeploymentNotFoundException;
use SeQura\Core\BusinessLogic\Domain\Order\Builders\MerchantOrderRequestBuilder;
use SeQura\Core\BusinessLogic\Domain\Order\Exceptions\InvalidCartItemsException;
use SeQura\Core\BusinessLogic\Domain\Order\Exceptions\InvalidOrderStateException;
use SeQura\Core\BusinessLogic\Domain\Order\Exceptions\InvalidUrlException;
use SeQura\Core\BusinessLogic\Domain\Order\Models\OrderRequest\CreateOrderRequest;
use SeQura\Core\BusinessLogic\Domain\Order\Models\SeQuraOrder;
use SeQura\Core\BusinessLogic\Domain\Order\OrderRequestStatusMapping;
use SeQura\Core\BusinessLogic\Domain\Order\OrderStates;
use SeQura\Core\BusinessLogic\Domain\OrderStatusSettings\Services\OrderStatusSettingsService;
use SeQura\Core\BusinessLogic\Domain\Webhook\Models\Webhook;
use SeQura\Core\BusinessLogic\SeQuraAPI\Order\OrderProxy;
use SeQura\Core\BusinessLogic\Domain\Order\ProxyContracts\OrderProxyInterface;
use SeQura\Core\BusinessLogic\Webhook\Services\ShopOrderService;
use SeQura\Core\Infrastructure\Http\Exceptions\HttpRequestException;
use SeQura\Core\Infrastructure\Http\HttpClient;
use SeQura\Core\Infrastructure\ORM\Exceptions\QueryFilterInvalidParamException;
use SeQura\Core\Infrastructure\ORM\Exceptions\RepositoryNotRegisteredException;
use SeQura\Core\Infrastructure\ORM\QueryFilter\Operators;
use SeQura\Core\Infrastructure\ORM\QueryFilter\QueryFilter;
use SeQura\Core\Infrastructure\ORM\RepositoryRegistry;
use SeQura\Core\Infrastructure\ServiceRegister;

/**
 * Class WebhookHandler
 *
 * @package SeQura\Core\BusinessLogic\Webhook\Handler
 */
class WebhookHandler
{
    /**
     * @var ShopOrderService $shopOrderService
     */
    private $shopOrderService;

    /**
     * @var MerchantOrderRequestBuilder $merchantOrderRequestBuilder
     */
    private $merchantOrderRequestBuilder;

    /**
     * @param ShopOrderService $shopOrderService
     * @param MerchantOrderRequestBuilder $merchantOrderRequestBuilder
     */
    public function __construct(
        ShopOrderService $shopOrderService,
        MerchantOrderRequestBuilder $merchantOrderRequestBuilder
    ) {
        $this->shopOrderService = $shopOrderService;
        $this->merchantOrderRequestBuilder = $merchantOrderRequestBuilder;
    }


    /**
     * Handles an incoming webhook request.
     *
     * @param Webhook $webhook
     *
     * @return void
     *
     * @throws HttpRequestException
     * @throws InvalidOrderStateException
     * @throws QueryFilterInvalidParamException
     * @throws RepositoryNotRegisteredException
     * @throws Exception
     */
    public function handle(Webhook $webhook): void
    {
        $this->validateOrder($webhook);

        /**
         * @var OrderStatusSettingsService $statusSettingsService
         */
        $statusSettingsService = ServiceRegister::getService(OrderStatusSettingsService::class);
        /**
         * @var ShopOrderService $shopOrderService
         */
        $shopOrderService = ServiceRegister::getService(ShopOrderService::class);
        $isConfirmedState = \in_array(
            $webhook->getSqState(),
            [OrderStates::STATE_APPROVED, OrderStates::STATE_NEEDS_REVIEW],
            true
        );
        $merchantReferenceBeforeUpdate = $isConfirmedState
            ? $this->getStoredMerchantReference($webhook->getOrderRef())
            : null;
        $shopOrderService->updateStatus($webhook, $statusSettingsService->getMapping($webhook->getSqState()));

        if (!$isConfirmedState) {
            return;
        }

        $merchantReferenceAfterUpdate = $this->getStoredMerchantReference($webhook->getOrderRef());
        if ($this->hasMerchantReferenceChanged($merchantReferenceBeforeUpdate, $merchantReferenceAfterUpdate)) {
            $this->acknowledgeOrder($webhook->getOrderRef(), $webhook->getSqState());
        }
    }

    /**
     * @param string[]|null $before
     * @param string[]|null $after
     *
     * @return bool
     */
    private function hasMerchantReferenceChanged(?array $before, ?array $after): bool
    {
        return $before !== null && $after !== null && $before !== $after;
    }

    /**
     * @param string $orderRef
     *
     * @return string[]|null
     *
     * @throws QueryFilterInvalidParamException
     * @throws RepositoryNotRegisteredException
     */
    private function getStoredMerchantReference(string $orderRef): ?array
    {
        $order = $this->getSeQuraOrderByOrderReference($orderRef);
        if ($order === null) {
            return null;
        }

        $merchantReference = $order->getMerchantReference();

        return [(string) $merchantReference->getOrderRef1(), (string) $merchantReference->getOrderRef2()];
    }

    /**
     * @param Webhook $webhook
     *
     * @return void
     *
     * @throws HttpRequestException
     * @throws InvalidOrderStateException
     * @throws QueryFilterInvalidParamException
     * @throws RepositoryNotRegisteredException
     * @throws Exception
     */
    private function validateOrder(Webhook $webhook): void
    {
        if ($webhook->getSqState() === OrderStates::STATE_CANCELLED) {
            return;
        }
        try {
            $this->acknowledgeOrder($webhook->getOrderRef(), $webhook->getSqState());
        } catch (Exception $e) {
            if ($e->getCode() === HttpClient::HTTP_STATUS_CODE_CONFLICT) {
                throw new Exception($e->getMessage(), 410);
            }

            throw $e;
        }
    }

    /**
     * Acknowledges the order and its state to SeQura API.
     *
     * @param string $orderReference
     * @param string $state
     *
     * @return void
     *
     * @throws HttpRequestException
     * @throws InvalidOrderStateException
     * @throws QueryFilterInvalidParamException
     * @throws RepositoryNotRegisteredException
     * @throws ConnectionDataNotFoundException
     * @throws CredentialsNotFoundException
     * @throws DeploymentNotFoundException
     * @throws InvalidCartItemsException
     * @throws InvalidUrlException
     */
    protected function acknowledgeOrder(string $orderReference, string $state): void
    {
        /**
         * @var OrderProxy $orderProxy
         */
        $orderProxy = ServiceRegister::getService(OrderProxyInterface::class);
        $order = $this->getSeQuraOrderByOrderReference($orderReference);
        $shopOrder = $this->getCreateOrderRequest($orderReference);

        $request = new CreateOrderRequest(
            OrderRequestStatusMapping::mapOrderRequestStatus($state),
            $shopOrder->getCart(),
            $shopOrder->getDeliveryMethod(),
            $order->getCustomer(),
            $shopOrder->getPlatform(),
            $shopOrder->getDeliveryAddress(),
            $shopOrder->getInvoiceAddress(),
            $shopOrder->getGui(),
            $shopOrder->getMerchant(),
            $order->getMerchantReference()
        );

        $orderProxy->acknowledgeOrder($orderReference, $request);
    }

    /**
     * Retrieves the SeQuraOrder by orderRef1
     *
     * @param string $orderRef
     *
     * @return SeQuraOrder|null
     *
     * @throws QueryFilterInvalidParamException
     * @throws RepositoryNotRegisteredException
     */
    protected function getSeQuraOrderByOrderReference(string $orderRef): ?SeQuraOrder
    {
        $repository = RepositoryRegistry::getRepository(SeQuraOrder::getClassName());

        $filter = new QueryFilter();
        $filter->where('reference', Operators::EQUALS, $orderRef);

        /**
         * @var SeQuraOrder $order
         */
        $order = $repository->selectOne($filter);

        return $order;
    }

    /**
     * Retrieves create order request.
     *
     * @param string $orderReference
     *
     * @return CreateOrderRequest
     *
     * @throws ConnectionDataNotFoundException
     * @throws CredentialsNotFoundException
     * @throws InvalidUrlException
     */
    protected function getCreateOrderRequest(string $orderReference): CreateOrderRequest
    {
        $request = $this->shopOrderService->getCreateOrderRequest($orderReference);

        if (!$request->getMerchant()) {
            $request->setMerchant($this->merchantOrderRequestBuilder->build(
                $request->getDeliveryAddress()->getCountryCode(),
                $request->getCart()->getCartRef()
            ));
        }

        return $request;
    }
}

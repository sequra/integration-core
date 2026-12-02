# Changelog
All notable changes to this project will be documented in this file.

The format is based on [Keep a Changelog](http://keepachangelog.com/en/1.0.0/).

# [v6.3.3](https://github.com/sequra/integration-core/tree/v6.3.3)
## Fixed
- For `approved` and `needs_review` webhooks, `WebhookAPI::webhookHandler($storeId)->handleRequest($payload)` acknowledges the order a second time only when the merchant reference stored on the seQura order (`order_ref_1` / `order_ref_2`) changed during `ShopOrderService::updateStatus()`, for example when the platform creates the shop order there and stores its reference on the seQura order. Otherwise the second request is not sent, so a failure on it no longer fails a webhook whose order was already confirmed. A platform that sets or changes the shop order reference during `updateStatus()` must store it on the seQura order for it to be sent.

# [v6.3.2](https://github.com/sequra/integration-core/tree/v6.3.2)
## Fixed
- The order webhook error response tells a request that failed validation from an authentic one that failed while being processed. `WebhookAPI::webhookHandler($storeId)->handleRequest($payload)` answers `WebhookValidationErrorResponse` (extends `WebhookErrorResponse`, `isValidationError()` is `true`) when the payload cannot be parsed or the webhook does not validate: unknown order reference, signature mismatch, unknown state, or any other error while validating. It keeps answering `WebhookErrorResponse` (`isValidationError()` is `false`) when handling a validated webhook fails. Check `isSuccessful()` first: the success response has no `isValidationError()`. `toArray()` keeps exactly `errorCode` and `errorMessage`, and every error code is unchanged except the two below.
- A malformed payload no longer escapes as an uncaught `TypeError`: it answers 400 `Invalid webhook payload.`. Any other unexpected error while validating answers code 0 `Webhook validation failed.` instead of its own message. In both cases the original error is logged as a warning and never returned to the sender.

# [v6.3.1](https://github.com/sequra/integration-core/tree/v6.3.1)
## Fixed
- Each `connectionData` entry of the onboarding data response (`OnboardingDataResponse::toArray()`) carries its own `environment`, so a store whose connections are in different environments (one in `live`, another in `sandbox`) no longer looks as if all of them were in the environment of the last one. The top-level `environment` is kept as before.

# [v6.3.0](https://github.com/sequra/integration-core/tree/v6.3.0)
## Added
- `Deployment` takes optional trailing constructor arguments `array $description = []` (language code to text) and `string $logoUrl = ''`, read with `getDescription()` / `getLogoUrl()`.
- `Deployment::toArray()` / `fromArray()` use the keys `description` and `logo_url`, so stored deployments keep them; only `https://` logo URLs are kept.
- The Admin API deployments responses add `description` and `logoUrl`.
- `GET /deployments` payloads and stored deployments without them load with `[]` and `''`.

# [v6.1.0](https://github.com/sequra/integration-core/tree/v6.1.0)
## Added
- Daily cleanup of stale solicitations: `SeQuraOrder` rows that never became a shop order (no `orderRef1`), that SeQura has not settled (not `confirmed`, `on_hold` or `cancelled`) and that were last solicited 7 days ago or earlier. Nothing runs until the host calls `OrderCleanupService::schedule($firstRunTimestamp)`. From then on, on the first task runner tick after the scheduled time, `OrderCleanup\Listeners\OrderCleanupTickListener` moves the next run ahead until it is past now and enqueues an `OrderCleanup\Tasks\OrderCleanupTask`, unless an earlier cleanup is still queued or running, in which case that day's run is skipped. When enqueueing fails, the next run is moved back so a later tick tries again. Runs are 24 hours apart, so across a daylight saving change the local time of day moves by an hour. Orders are deleted only through repositories implementing `ConditionallyDeletes`, one statement per condition; on any other repository the cleanup reads and deletes nothing and the task logs that it was skipped.
- `SeQuraOrder::getSolicitedAt()` / `setSolicitedAt()`: when the order was last solicited, kept in the order's stored data (no new index). `OrderService::solicitFor()` sets it on a new solicitation. An order stored before this release has none; the cleanup then falls back to its cart's `updated_at` and keeps the order when that is missing or unreadable.
- `ClockInterface` (`Domain\Time`), implemented by `Providers\Clock\Clock` on top of `TimeProvider`.
- `OrderCleanupScheduleRepositoryInterface`.

## Changed
- `OrderService` takes a `ClockInterface` as its last constructor argument.
- `SeQuraOrderRepositoryInterface` has three new methods, `getUnlinkedOrdersAfter()`, `canDeleteUnlinkedOrders()` and `deleteUnlinkedOrders()`, which every implementation of it must add.
- `BootstrapComponent::initEvents()` registers `OrderCleanupTickListener` for `TickEvent`, ahead of `TickEventListener`. A host that replaces the `TickEvent` handlers must keep it, and must run it with the storage context the order and configuration repositories need, or the cleanup never runs.
- The cleanup pages through `SeQuraOrder` rows with `id >`, `id <` and `id IN` conditions, so a host's `ConditionallyDeletes` repository must honour the operator of a condition on `id`. A repository that treats every `id` condition as an equality finds nothing to clean up.
- `OrderService::solicitFor()` reuses an existing order only within 24 hours of its solicitation, and reusing writes nothing. An older order, or one stored before this release, is solicited again.

# [v6.0.0](https://github.com/sequra/integration-core/tree/v6.0.0)
## Added
- `ConnectionData` carries the id the SeQura portal gave the store's integration (`getIntegrationId()` / `setIntegrationId()`, a last optional constructor argument, `integrationId` in `toArray()`). Connecting and re-registering webhooks record it, and `ConnectionService::getPortalUrl()` then links to the settings page of the store's own integration instead of the list of integrations. A connection stored before the id was kept, or one whose registration was skipped, has none and still gets the list link. `ConnectionDataRepository::setConnectionData()` keeps the stored id when the model it is given carries none, so saving credentials through `saveConnectionData()` does not take the link away.
- Order updates carry the order's trackings. `OrderUpdateRequest` and `OrderUpdateData` take a last optional `Tracking[]|null $trackings` argument (`getTrackings()` / `setTrackings()` on `OrderUpdateData`, `trackings` in its `toArray()`). `null` leaves the stored trackings as they are; a list that differs from the stored one replaces it and is sent to SeQura with the order update. An empty list clears the stored trackings. An entry that is not a `Tracking` instance is refused with `InvalidTrackingException`, answered as `general.errors.order.invalidTracking`.

## Changed
- **Breaking:** `ConnectionService::connect()` returns the `ConnectionData[]` it connected, leaving out the connections without credentials, instead of `void`. Callers that ignore the return value are unaffected, but an integration that subclasses `ConnectionService` and overrides `connect()` has to declare `: array`, since an override that keeps `: void` fails to load.
- **Breaking:** these constructors take a new required argument, so an integration that subclasses one of them, or builds it itself instead of resolving it through `ServiceRegister`, has to pass the new collaborator. An integration that only uses the classes `BootstrapComponent` registers is unaffected.
  - `ConnectionService`: `DeploymentsRepositoryInterface $deploymentsRepository`, `DeploymentsService $deploymentsService`
  - `CredentialsService`: `SellingCountriesServiceInterface $sellingCountriesService`
  - `CheckoutService`: `CountryConfigurationService $countryConfigurationService`
  - `OrderService`: `CheckoutService $checkoutService`
  - `GeneralSettingsController` and `SaveGeneralSettingsHandler`: `StatisticalDataService $statisticalDataService`
  - `GetGeneralSettingsHandler`: `OrderIdentifiersService $orderIdentifiersService`, `StatisticalDataService $statisticalDataService`
  - `GetGeneralSettingsResponse`: `array $listOfOrderIdentifiers`, `bool $isSendStatisticalData`
- **Breaking:** `CheckoutAPI::get()->solicitation($storeId)->solicitFor()` takes a `SolicitationRequest` instead of a `CreateOrderRequestBuilder`. A caller that still passes a builder gets a `TypeError`, which the API error handling answers as an unsuccessful response, so every solicitation fails until the call is updated. Before soliciting, the core now checks the selling country configuration, the allowed IP addresses and the product and category exclusions of the general settings. A cart that fails these checks is answered with a successful `SolicitationResponse` that has no order and no payment methods, so `getSolicitedOrder()` returns `?SeQuraOrder` and `toArray()` carries `'order' => null`.
- **Breaking:** onboarding no longer takes the merchant's statistical-data consent, which is now configured in the SeQura portal and saved through the configuration webhook. A successful onboarding connect stores the consent as given (`true`, scheduling the first report) for a store that has none stored yet, and leaves a stored consent as it is:
  - `OnboardingRequest` and `OnboardingData` drop the `bool $sendStatisticalData` constructor argument, and `OnboardingData` drops `isSendStatisticalData()` / `setSendStatisticalData()`. PHP ignores the extra argument, so a host that still passes it gets no error, but the value is no longer stored.
  - `OnboardingDataResponse` takes `?string $portalUrl` and `array $portalUrls` instead of `?StatisticalData`, and its `toArray()` carries `portalUrl` / `portalUrls` instead of `sendStatisticalData`.
  - A connect request in which no connection carries credentials is answered with an unsuccessful `ConnectionValidationResponse` instead of a success.
- **Breaking:** `WidgetSettingsService::setWidgetSettings()` validates the settings before storing them, on every save, Admin UI, configuration webhook and host migrations alike. It throws `EmptyWidgetSelectorParameterException` for a page the widgets are turned on for without a price selector, `DuplicatedWidgetProductException` for a payment method configured more than once, and `InvalidWidgetStylesException` for styles that are not valid JSON. A host that re-saves legacy widget settings, for example in a migration, has to handle the unsuccessful response before deleting what it had stored.
- **Breaking:** the API facade methods (`AdminAPI`, `CheckoutAPI`, the static `WebhookAPI::webhookHandler()` and `ConfigurationWebhookAPI::configurationHandler()`) and `Aspects::beforeEachMethodOfInstance()` / `beforeEachMethodOfService()` declare `: object` instead of `: Aspects`, so IDEs and PHPStan resolve the concrete controller. A subclass that overrides one of them with `: Aspects` fails to load on PHP 7.2 and 7.3, which have no return-type covariance.
- **Breaking:** a webhook with an unknown state is answered with `501 Not Implemented` instead of `400`.
- **Breaking:** `OrderProxyInterface::updateMerchantReference()` and `SeQuraOrderRepositoryInterface::getOrderBatchByCartIds()` are new interface methods. An integration with its own implementation of either interface, test doubles included, has to implement them.
- `StoreIntegrationService::createStoreIntegration()` returns the id of the registered integration as a `string` instead of `void`. Callers ignoring the return value are unaffected, but an integration that subclasses the service and overrides this method has to adopt the new return type: on PHP 8 an override that keeps `void` is a fatal error.
- `GeneralSettingsService::getGeneralSettings()` returns a `GeneralSettings` instead of `?GeneralSettings`: a store that has not stored its general settings yet is answered with the defaults (no order report, no hosted page, empty lists, `P1Y` end date) rather than `null`, with the three service lists derived from the stored credentials either way. `GeneralSettingsResponse::toArray()` and the `get-general-settings` webhook answer therefore carry the defaults for such a store instead of an empty array, and `CheckoutService` judges a virtual product by the merchant's contract whether or not the store has saved its settings. An integration that reads the response to tell a store that saved its settings from one that did not has to ask `GeneralSettingsRepositoryInterface::getGeneralSettings()` instead, which is still `null` until something is saved; one that subclasses the service and overrides this method has to adopt the new return type, since on PHP 8 an override that keeps `?GeneralSettings` is a fatal error.

## Fixed
- `CheckoutService` cached the general settings for the whole process regardless of the store, so after a call for one store the checkout guards (IP allowlist, product and category exclusions, services) of another store in the same process were judged against the first store's settings. The cache is now kept for the active store only.
- A credential without a merchant reference (`ref`) for a country the shop sells in made `ConnectionService::connect()` stop at that deployment on its first connection, leaving its credentials stored without a connection and skipping the deployments after it. That deployment is now left unconnected and the others are still connected; `connect()` then throws the `EmptyCountryConfigurationParameterException`, answered as `general.errors.countries.empty`, and logs a warning naming the deployment. The credentials stored for the failed deployment are replaced on its next connect.
- The portal URLs of the onboarding and connection responses (`portalUrl`, `portalUrls`) were `null` for a deployment stored before deployments carried their portal URL, until another screen happened to refresh the deployments. `ConnectionService::getPortalBaseUrl()` now fetches the deployments from the API, which also stores them, when the connection's deployment is not stored or has no portal URL; if the API cannot be reached it logs a warning and answers `null` as before.
- Saving widget settings with empty `widgetStyles` (or an empty custom widget style) through `AdminAPI::get()->widgetConfiguration($storeId)->setWidgetSettings()` answered `UnsuccessfulJsonResponse`, while the same settings were stored through the `save-widget-settings` configuration webhook. Empty styles are accepted by both now; styles that are not valid JSON are still refused.
- The service lists of the general settings (`enabledForServices`, `allowFirstServicePaymentDelay`, `allowServiceRegistrationItems`) were empty for a store that had connected but not yet saved its general settings, because they were derived only after a stored row was found. They come from the merchant's contract, so a merchant whose account allows services saw no service fields on their products until they saved the general settings once in the portal.
- `Tracking::fromArray()` instantiated the abstract `Tracking` class, so loading a `SeQuraOrder` with stored trackings, or building a `CreateOrderRequest`, `UpdateOrderRequest` or `OrderReport` from an array with trackings, ended in a fatal error. It now builds the subtype the `type` names (`TrackingPostal`, `TrackingPickupPoint`, `TrackingPickupStore`) and throws `InvalidTrackingTypeException`, answered as `general.errors.order.invalidTrackingType`, for any other type.

# [v5.8.0](https://github.com/sequra/integration-core/tree/v5.8.0)
## Added
- Payment methods of an already solicited order, from the storefront: `CheckoutAPI::get()->solicitedOrderPaymentMethods($storeId)->getPaymentMethodsInCategories(new PaymentMethodsInCategoriesRequest($orderRef))` answers with the methods SeQura offers for that order, grouped in the categories it returns them in. It depends on `OrderService` alone, so an integration that solicits orders without configuring the checkout library can use it; the methods a merchant offers before an order exists still come from `cachedPaymentMethods()`. The payload carries the categories under `categories` and, because a category with no method is returned as well, a `hasAvailablePaymentMethods` flag telling whether the buyer has anything to choose from.
- `OrderMerchantNotFoundException`, raised for a stored order whose merchant carries no id, so the failure names the order rather than surfacing further down as a missing credentials error with nothing pointing back at it.
- `SEQURA_SKIP_STORE_INTEGRATION_REGISTRATION` env var that, when set to `1`/`true`, skips store integration registration (and therefore webhook registration) during connect, re-registration and the store integration migration task. Honored for sandbox connections only; it is ignored in live mode.

## Changed
- The `$merchantId` argument of `OrderService::getAvailablePaymentMethodsInCategories()` is optional (`?string`, `null` by default). Omitting it reads the merchant off the stored order, which then has to exist; a caller that holds the merchant keeps passing it and is unaffected, and an empty string is still passed through rather than treated as omitted. Existing two argument calls need no change, but an integration that subclasses `OrderService` and overrides this method has to adopt the new signature: on PHP 8 an override that keeps the old one is a fatal error.
- `OrderNotFoundException` and `OrderMerchantNotFoundException` are answered by the API error handling as `404` responses carrying `general.errors.order.notFound` and `general.errors.order.merchantNotFound`, instead of falling through to `general.errors.unknown`. An integration that translates error codes needs the two new labels; one that does not have them renders the English `errorMessage` the response already carries. No endpoint that existed before reaches either exception, so the change is visible only through the new payment methods endpoint.

## Fixed
- Creating an order from a webhook raises `OrderMerchantNotFoundException` when the stored order carries no merchant id, rather than reading the id straight off the order and failing further down in the credentials lookup. The order reference is part of the message, so a webhook that fails this way points back at the order that caused it.
- `QueueItem::setFailureDescription(null)` stores an empty string. The property and `getFailureDescription()` are typed `string`, so a null kept as it came made the getter throw a `TypeError` instead of returning.
- A partial disconnect no longer rewrites the country configuration of a store that has none stored: `getCountryConfiguration()` answering `null` is told apart from an empty list, and the deployment cleanup leaves the record alone instead of saving an empty one over it.

# [v5.6.0](https://github.com/sequra/integration-core/tree/v5.6.0)
## Added
- Affiliate outbound postbacks: an `AffiliateProxy` (under `SeQuraAPI/Affiliate`) that sends the conversion and cancellation postbacks already shaped for their destination and without attaching the connection credentials, plus a `CheckoutAPI` affiliate facade (`affiliate($storeId)->reportConversion(...)` / `->reportCancellation(...)`) that sources the affiliate credentials from the stored `AffiliateSettings` and dispatches only when affiliate marketing is enabled.

# [v5.5.0](https://github.com/sequra/integration-core/tree/v5.5.0)
## Added
- Affiliate configuration support: the `AffiliateSettings` entity and `AffiliateSettingsService`, the `get-affiliate-settings` and `save-affiliate-settings` configuration webhook topics, and connect time provisioning that reads the `affiliate` block from the merchant `configuration_data` and persists it.

# [v1.0.13](https://github.com/sequra/integration-core/tree/v1.0.13)
## Changed
- Added compatibility with PHP8.2.

# [v1.0.12](https://github.com/sequra/integration-core/tree/v1.0.12)
**BREAKING CHANGES**
- The `SeQura\Core\BusinessLogic\Webhook\Repositories\OrderStatusMappingRepository` interface is moved and renamed to
`SeQura\Core\BusinessLogic\Domain\OrderStatusSettings\RepositoryContracts\OrderStatusSettingsRepositoryInterface`,
- The `SeQura\Core\BusinessLogic\Domain\OrderStatusSettings\Models\OrderStatusSettings` entity is removed.
- The `SeQura\Core\BusinessLogic\Webhook\Services\StatusMappingService` service is moved and renamed to 
`SeQura\Core\BusinessLogic\Domain\OrderStatusSettings\Services\OrderStatusSettingsService`

# [v1.0.11](https://github.com/sequra/integration-core/tree/v1.0.11)
**BREAKING CHANGES**
- The `\SeQura\Core\BusinessLogic\Webhook\Services\ShopOrderService::updateStatus` method signature is changed.
Now the whole `Webhook` instance is passed as first argument instead of shop order reference. Existing code can get
the shop order id directly from `Webhook` instance.
- The `\SeQura\Core\BusinessLogic\SeQuraAPI\Order\OrderProxy::updateOrderCarts` method has been removed since it is 
the same as `updateOrder` method from the same class. Also 
`\SeQura\Core\BusinessLogic\SeQuraAPI\Order\Requests\UpdateOrderCartsHttpRequest` has been removed since it is the same 
as `\SeQura\Core\BusinessLogic\SeQuraAPI\Order\Requests\UpdateOrderHttpRequest`.

# [v1.0.10](https://github.com/sequra/integration-core/tree/v1.0.10)
## Changed
- Added order total calculation in cart items setter.

# [v1.0.9](https://github.com/sequra/integration-core/tree/v1.0.9)
## Changed
- Added optional parameters to the updateStatus method of ShopOrderService interface.

# [v1.0.8](https://github.com/sequra/integration-core/tree/v1.0.8)
## Changed
- Made methods of webhook handler protected.

# [v1.0.7](https://github.com/sequra/integration-core/tree/v1.0.7)
## Changed
- Fixed a duplicated cart bug when transforming order update request.

# [v1.0.6](https://github.com/sequra/integration-core/tree/v1.0.6)
## Changed
- Removed operator reference from merchant DTO.

# [v1.0.5](https://github.com/sequra/integration-core/tree/v1.0.5)
## Changed
- Updated the endpoint URL for updating order carts in proxy.

# [v1.0.4](https://github.com/sequra/integration-core/tree/v1.0.4)
## Changed
- Updated the cart DTO to allow updating order items.

# [v1.0.3](https://github.com/sequra/integration-core/tree/v1.0.3)
## Added
- Added a proxy method for updating carts on the SeQura API

# [v1.0.2](https://github.com/sequra/integration-core/tree/v1.0.2)
## Changed
- Updated webhook handling logic to execute synchronously in order to return an error response in case there are any errors while updating the target shop order status.

# [v1.0.1](https://github.com/sequra/integration-core/tree/v1.0.1)
## Added
- Function to fetch grouped payment methods.

## [v1.0.0](https://github.com/sequra/integration-core/tree/v1.0.0)
- Initial release

<?php

namespace SeQura\Core\BusinessLogic\WebhookAPI\Response;

/**
 * @package SeQura\Core\BusinessLogic\WebhookAPI\Response
 */
class WebhookValidationErrorResponse extends WebhookErrorResponse
{
    /**
     * @return bool
     */
    public function isValidationError(): bool
    {
        return true;
    }
}

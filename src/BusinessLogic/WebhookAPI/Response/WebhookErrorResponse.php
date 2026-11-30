<?php

namespace SeQura\Core\BusinessLogic\WebhookAPI\Response;

use SeQura\Core\BusinessLogic\AdminAPI\Response\ErrorResponse;

/**
 * Class WebhookErrorResponse
 *
 * @package SeQura\Core\BusinessLogic\WebhookAPI\Response
 */
class WebhookErrorResponse extends ErrorResponse
{
    /**
     * @return bool
     */
    public function isValidationError(): bool
    {
        return false;
    }
}

<?php

namespace SeQura\Core\BusinessLogic\Domain\Order\Exceptions;

use SeQura\Core\BusinessLogic\Domain\Translations\Model\BaseTranslatableException;
use SeQura\Core\BusinessLogic\Domain\Translations\Model\TranslatableLabel;
use Throwable;

/**
 * Class OrderNotFoundAtSeQuraException
 *
 * SeQura does not know the order the update was sent for under the order reference (order_ref_1) it was sent with.
 *
 * @package SeQura\Core\BusinessLogic\Domain\Order\Exceptions
 */
class OrderNotFoundAtSeQuraException extends BaseTranslatableException
{
    /**
     * Error code the API answers an update of an order SeQura does not know with.
     */
    public const ERROR_CODE = 'general.errors.order.notFoundAtSeQura';

    /**
     * @var int
     */
    protected $code = 404;

    /**
     * @param Throwable $previous SeQura's not-found answer
     */
    public function __construct(Throwable $previous)
    {
        parent::__construct(new TranslatableLabel(
            $previous->getMessage(),
            self::ERROR_CODE
        ), $previous);
    }
}

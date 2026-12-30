<?php

namespace App\Exceptions;

use RuntimeException;

class DuplicateInvoiceNumberException extends RuntimeException
{
    /**
     * @param  class-string  $model
     */
    public function __construct(public readonly int $invoiceNumber, public readonly string $model)
    {
        parent::__construct('رقم الفاتورة '.$invoiceNumber.' مستخدم مسبقاً.');
    }
}

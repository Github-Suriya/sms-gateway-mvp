<?php

namespace App\Exceptions;

class ProtocolException extends \RuntimeException
{
    public function __construct(public string $errorCode, public int $httpStatus, string $message)
    {
        parent::__construct($message);
    }
}

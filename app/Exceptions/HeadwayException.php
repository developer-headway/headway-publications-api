<?php

namespace App\Exceptions;

use RuntimeException;

class HeadwayException extends RuntimeException
{
    public int $status;

    public function __construct(int $status, string $message)
    {
        parent::__construct($message, $status);
        $this->status = $status;
    }
}


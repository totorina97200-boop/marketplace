<?php

namespace App\Services;

use RuntimeException;

class CjApiException extends RuntimeException
{
    public function __construct(
        public readonly string $reason,
        public readonly ?int $httpStatus = null,
        public readonly ?int $apiCode = null
    ) {
        parent::__construct('La connexion à l’API CJ a échoué.');
    }
}

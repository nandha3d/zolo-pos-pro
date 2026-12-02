<?php

namespace App\Domain\Payments\Exceptions;

use Symfony\Component\HttpKernel\Exception\BadRequestHttpException;

final class InvalidPaymentSignatureException extends BadRequestHttpException {}

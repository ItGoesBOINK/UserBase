<?php

declare(strict_types=1);

namespace UserBase\Controller;

use UserBase\Exception\InvalidEmailException;
use UserBase\Http\RequestContext;
use UserBase\Service\PasswordResetRequestService;

final class PasswordResetRequestController extends ControllerBase
{
    public const string SUCCESS_MESSAGE = 'If an account exists for that E-Mail Address, an E-Mail will be sent with a link to reset your password';

    public function __construct(
        private readonly PasswordResetRequestService $requestService
    ) {}

    #[Override]
    public function Execute(RequestContext $context): void {
        $body = $context->body;

        if (
            !is_array($body) ||
            !isset($body['email']) ||
            !is_string($body['email'])
        ) {
            $this->Error(
                'invalid_request',
                'A valid E-Mail Address is required',
                400
            );
        }

        try {
            $this->requestService->RequestReset($body['email']);
        } catch (InvalidEmailException $e) {
            $this->Error(
                'invalid_email',
                $e->getMessage(),
                400
            );
        }

        $this->Success([
            'message' => self::SUCCESS_MESSAGE
        ]);
    }

}
<?php

declare(strict_types=1);

namespace UserBase\Controller;

use DomainException;
use UserBase\Http\RequestContext;
use UserBase\Service\PasswordResetService;

final class PasswordResetController extends ControllerBase
{

    public const string SUCCESS_MESSAGE = 'Password reset successful.  Please log-in with your new password.';

    public function __construct(
        private readonly PasswordResetService $resetService
    ) {}

    #[Override]
    public function Execute(RequestContext $context): void {
        $body = $context->body;

        if (
            !is_array($body) ||
            !isset($body['token'], $body['password']) ||
            !is_string($body['token']) ||
            !is_string($body['password'])
        ) {
            $this->Error(
                'invalid_request',
                'A password reset token and new password are required',
                400
            );
        }

        try {
            $this->resetService->ResetPassword(
                $body['token'],
                $body['password']
            );
        } catch (DomainException $e) {
            $this->Error(
                'password_reset_failed',
                $e->getMessage(),
                400
            );
        }

        $this->Success([
            'message' => self::SUCCESS_MESSAGE
        ]);
    }

}
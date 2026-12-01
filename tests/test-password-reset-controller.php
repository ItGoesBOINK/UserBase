<?php

declare(strict_types=1);

require_once __DIR__ . '/test_base.php';
require_once __DIR__ . '/Out.php';
require_once __DIR__ . '/TestEmailSender.php';

use UserBase\Repository\UserRepository;
use UserBase\Repository\PasswordResetRepository;
use UserBase\Service\PasswordResetRequestService;
use UserBase\Controller\PasswordResetController;
use UserBase\Time\SystemClock;
use UserBase\Config\Configuration;
use UserBase\Security\TokenUtility;
use UserBase\Validation\InputValidator;
use UserBase\Mail\IEmailSender;
use UserBase\Tests\TestEmailSender;
use UserBase\Tests\Out;

$userRepo = new UserRepository($pdo);
$tokenRepo = new PasswordResetRepository($pdo);
$clock = new SystemClock();
$testEmailSender = new TestEmailSender();

$userID = null;

$m_post = 'POST';
$p = '/password-reset/complete';

$msg_invalid_request = 'invalid_request';
$msg_reset_failed = 'password_reset_failed';

$jsonHeaders = [
    'Content-Type: application/json',
    'Accept: application/json'
];

try {

    $userID = $userRepo->Create(
        $username,
        $usernameNormalized,
        $email,
        $emailNormalized,
        $passwordHash
    );

    $userRepo->MarkEmailVerified($userID, $clock->Now());

    $requestService = new PasswordResetRequestService(
        $config,
        $pdo,
        $userRepo,
        $tokenRepo,
        $clock,
        $testEmailSender
    );

    $requestService->RequestReset($email);

    AssertTest(
        $testEmailSender->SentEmailCount() === 1,
        'Password reset request should send one email'
    );

    $resetEmail = $testEmailSender->sentEmails[0];
    parse_str(parse_url($resetEmail['url'], PHP_URL_QUERY), $query);
    $rawToken = $query['token'] ?? null;


    AssertTest(
        is_string($rawToken) && InputValidator::IsValidVerificationToken($rawToken),
        'Password reset email should contain a valid reset token'
    );

    // 1. Missing token
    $response = $HTTP(
        $m_post,
        $p,
        json_encode(['password' => 'new-test-password']),
        $jsonHeaders
    );

    AssertTest(
        $response['status'] === 400 &&
        ($response['body']['error']['code'] ?? null) === 'invalid_request',
        'Missing token should return 400 invalid_request'
    );

    // 2. Missing password
    $response = $HTTP(
        $m_post,
        $p,
        json_encode(['token' => $rawToken]),
        $jsonHeaders
    );

    AssertTest(
        $response['status'] === 400 &&
        ($response['body']['error']['code'] ?? null) === 'invalid_request',
        'Missing password should return 400 invalid_request'
    );

    // 3. Null token
    $response = $HTTP(
        $m_post,
        $p,
        json_encode(['token' => null, 'password' => 'new-test-password']),
        $jsonHeaders
    );

    AssertTest(
        $response['status'] === 400 &&
        ($response['body']['error']['code'] ?? null) === 'invalid_request',
        'Null token should return 400 invalid_request'
    );

    // 4. Null password
    $response = $HTTP(
        $m_post,
        $p,
        json_encode(['token' => $rawToken, 'password' => null]),
        $jsonHeaders
    );

    AssertTest(
        $response['status'] === 400 &&
        ($response['body']['error']['code'] ?? null) === 'invalid_request',
        'Null password should return 400 invalid_request'
    );

    // 5. Non-string token
    $response = $HTTP(
        $m_post,
        $p,
        json_encode(['token' => 123, 'password' => 'new-test-password']),
        $jsonHeaders
    );

    AssertTest(
        $response['status'] === 400 &&
        ($response['body']['error']['code'] ?? null) === 'invalid_request',
        'Non-string token should return 400 invalid_request'
    );

    // 6. Non-string password
    $response = $HTTP(
        $m_post,
        $p,
        json_encode(['token' => $rawToken, 'password' => 123]),
        $jsonHeaders
    );

    AssertTest(
        $response['status'] === 400 &&
        ($response['body']['error']['code'] ?? null) === 'invalid_request',
        'Non-string password should return 400 invalid_request'
    );

    // 7. Non-object JSON body
    $response = $HTTP(
        $m_post,
        $p,
        'null',
        $jsonHeaders
    );

    AssertTest(
        $response['status'] === 400 &&
        ($response['body']['error']['code'] ?? null) === 'invalid_request',
        'Non-object JSON body should return 400 invalid_request'
    );


    $unknownToken = TokenUtility::NewToken();

    $response = $HTTP(
        $m_post,
        $p,
        json_encode([
            'token' => $unknownToken,
            'password' => 'new-test-password'
        ]),
        $jsonHeaders
    );

    AssertTest(
        $response['status'] === 400 &&
        ($response['body']['error']['code'] ?? null) === 'password_reset_failed',
        'Unknown token should return 400 password_reset_failed'
    );

    // 9. Expired token
    $expiredRawToken = TokenUtility::NewToken();
    $now = $clock->Now();

    $tokenRepo->Create(
        (string)$userID,
        TokenUtility::TokenToHash($expiredRawToken),
        $now->modify('-1 second'),
        $now->modify('-1 hour')
    );

    $response = $HTTP(
        $m_post,
        $p,
        json_encode([
            'token' => $expiredRawToken,
            'password' => 'new-test-password'
        ]),
        $jsonHeaders
    );

    AssertTest(
        $response['status'] === 400 &&
        ($response['body']['error']['code'] ?? null) === $msg_reset_failed,
        'Expired token should return 400 password_reset_failed'
    );


    // 10. Invalid password
    $response = $HTTP(
        $m_post,
        $p,
        json_encode([
            'token' => $rawToken,
            'password' => ''
        ]),
        $jsonHeaders
    );

    AssertTest(
        $response['status'] === 400 &&
        ($response['body']['error']['code'] ?? null) === $msg_reset_failed,
        'Invalid password should return 400 password_reset_failed'
    );


    // 11. Successful password reset
    $newPassword = 'new-test-password';

    $response = $HTTP(
        $m_post,
        $p,
        json_encode([
            'token' => $rawToken,
            'password' => $newPassword
        ]),
        $jsonHeaders
    );

    AssertTest(
        $response['status'] === 200,
        'Successful password reset should return HTTP 200'
    );


    AssertTest(
        ($response['body']['data']['message'] ?? null) === PasswordResetController::SUCCESS_MESSAGE,
        'Successful password reset should return the expected message'
    );

    $stmt = $pdo->prepare(
        'SELECT password_hash FROM users WHERE id = :id'
    );

    $stmt->execute(['id' => $userID]);

    $storedPasswordHash = $stmt->fetchColumn();

    AssertTest(
        is_string($storedPasswordHash) &&
        password_verify($newPassword, $storedPasswordHash),
        'Password reset should update the stored password hash'
    );

    // 12. Reuse consumed token
    $response = $HTTP(
        $m_post,
        $p,
        json_encode([
            'token' => $rawToken,
            'password' => 'another-new-password'
        ]),
        $jsonHeaders
    );

    AssertTest(
        $response['status'] === 400 &&
        ($response['body']['error']['code'] ?? null) === $msg_reset_failed,
        'Consumed reset token should not be reusable'
    );

    HandleComplete(__FILE__);

} finally {

}
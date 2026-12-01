<?php

declare(strict_types=1);

require_once __DIR__ . '/test_base.php';
require_once __DIR__ . '/Out.php';

use UserBase\Config\Configuration;
use UserBase\Repository\UserRepository;
use UserBase\Time\SystemClock;
use UserBase\Tests\Out;
use UserBase\Validation\InputValidator;
use UserBase\Controller\PasswordResetRequestController;

$userRepo = new UserRepository($pdo);
$clock = new SystemClock();

$userID = null;
$unverifiedUserID = null;

$m_get = 'GET';
$m_post = 'POST';
$p = '/password-reset/request';

$msg_invalid_request = 'invalid_request';
$msg_invalid_email = 'invalid_email';

$jsonHeaders = [
    'Content-Type: application/json',
    'Accept: application/json'
];

try {

    // 0. Create a verified test user
    $userID = $userRepo->Create(
        $username,
        $usernameNormalized,
        $email,
        $emailNormalized,
        $passwordHash
    );

    $userRepo->MarkEmailVerified($userID, $clock->Now());

    // 0.1 Create an unverified test user
    $unverifiedUsername = $username . '_unverified';
    $unverifiedEmail = $unverifiedUsername . '@test.test';

    $unverifiedUserID = $userRepo->Create(
        $unverifiedUsername,
        InputValidator::NormalizeUserName($unverifiedUsername),
        $unverifiedEmail,
        InputValidator::NormalizeEmail($unverifiedEmail),
        $passwordHash
    );

    // 1. Missing E-Mail
    $response = $HTTP(
        $m_post, $p,
        '{}',
        $jsonHeaders
    );

    AssertTest(
        $response['status'] === 400,
        'Missing E-Mail returns HTTP 400'
    );

    $val = ($response['body']['error']['code'] ?? null);
    AssertTest(
        $val === $msg_invalid_request,
        "Missing E-Mail returns [{$msg_invalid_request}] ? ({$val})"
    );

    // 2. Null E-Mail
    $response = $HTTP(
        $m_post, $p,
        '{"email":null}',
        $jsonHeaders
    );

    $val = ($response['body']['error']['code'] ?? null);
    AssertTest(
        $response['status'] === 400 &&
        $val === $msg_invalid_request,
        "Null E-Mail returns [{$msg_invalid_request}] ? ({$val})"
    );

    // 3. Non-String E-Mail
    $response = $HTTP(
        $m_post, $p,
        '{"email":123}',
        $jsonHeaders
    );

    $val = ($response['body']['error']['code'] ?? null);
    AssertTest(
        $response['status'] === 400 &&
        $val === $msg_invalid_request,
        "Non-String E-Mail returns [{$msg_invalid_request}] ? ({$val})"
    );

    // 4. Non-Object Body
    $response = $HTTP(
        $m_post, $p,
        'null',
        $jsonHeaders
    );

    $val = ($response['body']['error']['code'] ?? null);
    AssertTest(
        $response['status'] === 400 &&
        $val === $msg_invalid_request,
        "Non-Object Body returns [{$msg_invalid_request}] ? ({$val})"
    );

    // 5. Invalid E-Mail Format
    $response = $HTTP(
        $m_post, $p,
        json_encode([
            'email' => 'not-an-email'
        ], JSON_THROW_ON_ERROR),
        $jsonHeaders
    );

    $val = ($response['body']['error']['code'] ?? null);
    AssertTest(
        $response['status'] === 400 &&
        $val === $msg_invalid_email,
        "Invalid E-Mail format returns [{$msg_invalid_email}] ? ({$val})"
    );

    $expectedMessage = PasswordResetRequestController::SUCCESS_MESSAGE;
    // 6. Unknown E-Mail
    $response = $HTTP(
        $m_post, $p,
        json_encode([
            'email' => 'unknown_' . $username . '@test.test'
        ], JSON_THROW_ON_ERROR),
        $jsonHeaders
    );

    AssertTest(
        $response['status'] === 200,
        'Unknown E-Mail returns HTTP 200'
    );

    AssertTest(
        ($response['body']['data']['message'] ?? null) === $expectedMessage,
        'Unknown E-Mail returns generic success message'
    );

    // 7. Unverified Account
    $response = $HTTP(
        $m_post, $p,
        json_encode([
            'email' => $unverifiedEmail
        ], JSON_THROW_ON_ERROR),
        $jsonHeaders
    );

    AssertTest(
        $response['status'] === 200,
        'Unverified E-Mail returns HTTP 200'
    );

    AssertTest(
        ($response['body']['data']['message'] ?? null) === $expectedMessage,
        'Unverified E-Mail returns generic success message'
    );

    // 8. Verified Account
    $response = $HTTP(
        $m_post, $p,
        json_encode([
            'email' => $email
        ], JSON_THROW_ON_ERROR),
        $jsonHeaders
    );

    AssertTest(
        $response['status'] === 200,
        'Verified E-Mail returns HTTP 200'
    );

    AssertTest(
        ($response['body']['data']['message'] ?? null) === $expectedMessage,
        'Verified E-Mail returns generic success message'
    );


    HandleComplete(__FILE__);

} finally {
    if ($userID !== null) {
        RemoveTestUser($pdo, $userID);
    }

    if ($unverifiedUserID !== null) {
        RemoveTestUser($pdo, $unverifiedUserID);
    }
}
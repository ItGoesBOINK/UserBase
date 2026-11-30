<?php

declare(strict_types=1);

namespace UserBase\Core;

use PDO;
use RuntimeException;
use UserBase\Mail\PHPMailerEmailSender;

use UserBase\Time\IClock;
use UserBase\Config\Configuration;
use UserBase\Config\SessionSettings;

use UserBase\Http\ExceptionHandler;
use UserBase\Http\RouteDescriptor;
use UserBase\Http\RouteModule;
use UserBase\Http\AuthenticationRequirement;

use UserBase\Controller\HealthController;
use UserBase\Controller\IDController;
use UserBase\Controller\LoginController;
use UserBase\Controller\LogOutController;
use UserBase\Controller\RegistrationController;
use UserBase\Controller\EmailVerificationController;
use UserBase\Controller\PasswordResetRequestController;
use UserBase\Controller\PasswordResetController;

use UserBase\Service\LoginService;
use UserBase\Service\SessionService;
use UserBase\Service\RegistrationService;
use UserBase\Service\EmailVerificationService;
use UserBase\Service\CSRFTokenService;
use UserBase\Service\PasswordResetRequestService;
use UserBase\Service\PasswordResetService;

use UserBase\Repository\UserRepository;
use UserBase\Repository\AuthSessionRepository;
use UserBase\Repository\EmailVerificationTokenRepository;
use UserBase\Repository\PasswordResetRepository;

use UserBase\Security\Cookies\SessionCookie;
use UserBase\Security\Authentication\SessionCredentialResolver;
use UserBase\Security\RateLimit\RateLimitManager;
use UserBase\Security\RateLimit\RateLimitSubjectType;

class DefaultRouteModule extends RouteModule
{
    // Controllers
    protected readonly HealthController $ctrlHealth;
    protected readonly IDController $ctrlID;
    protected readonly LoginController $ctrlLogin;
    protected readonly LogOutController $ctrlLogout;
    protected readonly RegistrationController $ctrlRegistration;
    protected readonly EmailVerificationController $ctrlVerification;
    protected readonly PasswordResetRequestController $ctrlPasswordResetRequest;
    protected readonly PasswordResetController $ctrlPasswordResetComplete;

    // Services
    protected readonly LoginService $serviceLogin;
    protected readonly RegistrationService $serviceRegistration;
    protected readonly EmailVerificationService $serviceEmailVerification;
    protected readonly PasswordResetRequestService $passwordResetRequestService;
    protected readonly PasswordResetService $passwordResetCompleteService;

    // Repositories
    protected readonly UserRepository $userRepo;
    protected readonly EmailVerificationTokenRepository $verificationTokenRepo;
    protected readonly PasswordResetRepository $passwordResetRepo;

    // E-Mail
    protected readonly PHPMailerEmailSender $emailSender;

    public function __construct(
        Configuration $config,
        IClock $clock,
        PDO $connection,
        SessionService $sessionService,
        CSRFTokenService $csrfTokenService,
        SessionCookie $cookie,
        SessionCredentialResolver $credentialResolver,
        RateLimitManager $rateLimitManager
    ) {
        $this->InitDefaultRoutes(
            $config,
            $clock,
            $connection,
            $sessionService,
            $csrfTokenService,
            $cookie,
            $credentialResolver,
            $rateLimitManager
        );
    }

    public function InitDefaultRoutes(
        Configuration $config,
        IClock $clock,
        PDO $connection,
        SessionService $sessionService,
        CSRFTokenService $csrfTokenService,
        SessionCookie $cookie,
        SessionCredentialResolver $credentialResolver,
        RateLimitManager $rateLimitManager
    ): void {

        $pub = AuthenticationRequirement::Public;
        $req = AuthenticationRequirement::Required;

        $rateLimit_clientIP = RateLimitSubjectType::ClientIP->name;
        $rateLimit_accountID = RateLimitSubjectType::AccountIdentifier->name;
        $rateLimit_emailID = RateLimitSubjectType::EmailIdentifier->name;

        $get = 'GET';
        $post = 'POST';
        $api = '/';

        $p_health   = $api . 'health';
        $p_id       = $api . 'id';
        $p_login    = $api . 'login';
        $p_logout   = $api . 'logout';
        $p_register = $api . 'register';
        $p_verify   = $api . 'verify';
        $p_passwordResetRequest  = $api . 'password-reset/request';
        $p_passwordResetComplete = $api . 'password-reset/complete';

        $t_min5 = 300;
        $t_hr1 = 3600;


        // Login Rate-Limit Policies
        $policyKey_loginIP = 'login:ip';
        $policyKey_loginAccount = 'login:account';
        $policies_login = [$policyKey_loginIP, $policyKey_loginAccount];

        $rateLimitManager->AddPolicy(
            $policyKey_loginIP, 10, $t_min5,
            $rateLimit_clientIP
        );

        $rateLimitManager->AddPolicy(
            $policyKey_loginAccount, 10, $t_min5,
            $rateLimit_accountID
        );


        // Logout Rate-Limit Policies
        $policyKey_logoutIP = 'logout:ip';
        $policyKey_logoutAccount = 'logout:account';
        $policies_logout = [$policyKey_logoutIP, $policyKey_logoutAccount];

        $rateLimitManager->AddPolicy(
            $policyKey_logoutIP, 10, $t_min5,
            $rateLimit_clientIP
        );

        $rateLimitManager->AddPolicy(
            $policyKey_logoutAccount, 10, $t_min5,
            $rateLimit_accountID
        );


        // ID Rate-Limit Policies
        $policyKey_idIP = 'id:ip';
        $policyKey_idAccount = 'id:account';
        $policies_id = [$policyKey_idIP, $policyKey_idAccount];

        $rateLimitManager->AddPolicy(
            $policyKey_idIP, 10, $t_min5,
            $rateLimit_clientIP
        );

        $rateLimitManager->AddPolicy(
            $policyKey_idAccount, 10, $t_min5,
            $rateLimit_accountID
        );


        // Registration Rate-Limit Policies
        $policyKey_registrationIP = 'registration:ip';
        $policies_registration = [$policyKey_registrationIP];

        $rateLimitManager->AddPolicy(
            $policyKey_registrationIP, 5, $t_hr1,
            $rateLimit_clientIP
        );


        // E-Mail Verification Rate-Limit Policies
        $policyKey_verificationIP = 'verification:ip';
        $policies_verification = [$policyKey_verificationIP];

        $rateLimitManager->AddPolicy(
            $policyKey_verificationIP, 10, 300,
            $rateLimit_clientIP
        );


        // Health-Check Rate-Limit Policies
        $policyKey_healthIP = 'health:ip';
        $policies_health = [$policyKey_healthIP];

        $rateLimitManager->AddPolicy(
            $policyKey_healthIP, 10, 300,
            $rateLimit_clientIP
        );


        // Password Reset Rate-Limit Policies
        $policyKey_passwordResetRequestIP = 'password-reset:request:ip';
        $policyKey_passwordResetRequestAccount = 'password-reset:request:account';
        $policies_passwordResetRequest = [
            $policyKey_passwordResetRequestIP,
            $policyKey_passwordResetRequestAccount
        ];

        $policyKey_passwordResetCompleteIP = 'password-reset:complete:ip';
        $policies_passwordResetComplete = [$policyKey_passwordResetCompleteIP];

        $rateLimitManager->AddPolicy(
            $policyKey_passwordResetRequestIP, 10, 900,
            $rateLimit_clientIP
        );

        $rateLimitManager->AddPolicy(
            $policyKey_passwordResetRequestAccount, 3, $t_hr1,
            $rateLimit_emailID
        );

        $rateLimitManager->AddPolicy(
            $policyKey_passwordResetCompleteIP, 20, 900,
            $rateLimit_clientIP
        );



        // Init E-Mail Sender
        $this->emailSender = new PHPMailerEmailSender($config);

        // Init User Repository
        $this->userRepo = new UserRepository($connection);

        // Init E-Mail Verification Token Repository
        $this->verificationTokenRepo = new EmailVerificationTokenRepository($connection);

        // Init Password Reset Repository
        $this->passwordResetRepo = new PasswordResetRepository($connection);


        // Init Services
        $this->serviceLogin = new LoginService($this->userRepo, $sessionService);

        $this->serviceEmailVerification = new EmailVerificationService(
            $connection,
            $this->userRepo,
            $this->verificationTokenRepo,
            $clock
        );

        $this->serviceRegistration = new RegistrationService(
            $this->userRepo,
            $this->serviceEmailVerification,
            $this->emailSender,
            $config
        );

        $this->passwordResetRequestService = new PasswordResetRequestService(
            $config, $connection,
            $this->userRepo,
            $this->passwordResetRepo,
            $clock,
            $this->emailSender
        );

        $this->passwordResetCompleteService = new PasswordResetService(
            $connection,
            $this->userRepo,
            $this->passwordResetRepo,
            $sessionService,
            $clock
        );



        // Init Route Controllers
        $this->ctrlHealth =
            new HealthController();

        $this->ctrlID =
            new IDController(
                $this->userRepo,
                $csrfTokenService,
                $cookie
            );

        $this->ctrlRegistration =
            new RegistrationController
                ($this->serviceRegistration);

        $this->ctrlLogin =
            new LoginController(
                $this->serviceLogin,
                $cookie,
                $sessionService,
                $csrfTokenService
            );

        $this->ctrlLogout =
            new LogOutController
            (
                $sessionService,
                $credentialResolver,
                $cookie
            );

        $this->ctrlVerification =
            new EmailVerificationController
                ($this->serviceEmailVerification);

        $this->ctrlPasswordResetRequest =
            new PasswordResetRequestController($this->passwordResetRequestService);

        $this->ctrlPasswordResetComplete =
            new PasswordResetController($this->passwordResetCompleteService);


        // Construct Route Descriptors
        $this->descriptors = [
            new RouteDescriptor($get,  $p_health,   $pub, $this->ctrlHealth,       false, []),
            new RouteDescriptor($get,  $p_id,       $req, $this->ctrlID,           false, []),

            new RouteDescriptor($post, $p_login,    $pub, $this->ctrlLogin,        false, $policies_login),
            new RouteDescriptor($post, $p_logout,   $pub, $this->ctrlLogout,       true,  []),

            new RouteDescriptor($post, $p_register, $pub, $this->ctrlRegistration, false, $policies_registration),
            new RouteDescriptor($post, $p_verify,   $pub, $this->ctrlVerification, false, $policies_verification),

            new RouteDescriptor(
                $post,
                $p_passwordResetRequest,
                $pub,
                $this->ctrlPasswordResetRequest,
                false,
                $policies_passwordResetRequest
            ),

            new RouteDescriptor(
                $post,
                $p_passwordResetComplete,
                $pub,
                $this->ctrlPasswordResetComplete,
                false,
                $policies_passwordResetComplete
            ),
        ];
    }

}

?>
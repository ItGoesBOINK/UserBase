<?php

declare(strict_types=1);

namespace UserBase\Http;

final class APIErrors
{
    public const string CODE__AUTH_REQUIRED = 'AUTHENTICATION_REQUIRED';
    public const string DESC__AUTH_REQUIRED = 'Authentication is required to access this resource';

    public const string CODE__CSRF_INVALID = 'CSRF_TOKEN_INVALID';
    public const string DESC__CSRF_INVALID = 'The CSRF Token is missing or invalid';

    public const string CODE__RATE_LIMITED = 'RATE_LIMIT_EXCEEDED';
    public const string DESC__RATE_LIMITED = 'Too many requests were made to the service';

    public const string CODE__SERVICE_UNAVAILABLE = 'SERVICE_UNAVAILABLE';
    public const string DESC__SERVICE_UNAVAILABLE = 'Service Unavailable';
}

?>
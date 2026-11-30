<?php

declare(strict_types=1);

namespace UserBase\Security\RateLimit;

use UserBase\Http\RequestContext;
use UserBase\Validation\InputValidator;

final class EmailIdentifierResolver implements IRateLimitSubjectResolver
{
    public function Resolve(RequestContext $reqContext): ?string
    {
        $identifier = $reqContext->body['email'] ?? null;

        if (!is_string($identifier) || trim($identifier) === '')
        { return null; }

        return InputValidator::NormalizeEmail(trim($identifier));
    }
}


?>
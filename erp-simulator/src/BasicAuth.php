<?php

declare(strict_types=1);

namespace Crema\Erp;

use Psr\Http\Message\ServerRequestInterface;

/** The API and the console have separate users. Without configured credentials, nobody gets in. */
final readonly class BasicAuth
{
    public function __construct(private string $user, #[\SensitiveParameter] private string $password) {}

    public function accepts(ServerRequestInterface $request): bool
    {
        if ($this->user === '' || $this->password === '') {
            return false;
        }

        return hash_equals(
            'Basic '.base64_encode("{$this->user}:{$this->password}"), $request->getHeaderLine('Authorization'),
        );
    }
}

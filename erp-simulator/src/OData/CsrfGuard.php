<?php

declare(strict_types=1);

namespace Crema\Erp\OData;

use Crema\Erp\Domain\Clock;
use Crema\Erp\Persistence\Database;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Http\Server\MiddlewareInterface;
use Psr\Http\Server\RequestHandlerInterface;

/** The SAP handshake: fetch a token with a GET, send it back with the session cookie on every write. */
final readonly class CsrfGuard implements MiddlewareInterface
{
    public const string COOKIE = 'SAP_SESSIONID_CR1_100';

    private const int LIFETIME_SECONDS = 1800;

    public function __construct(private Database $db, private Clock $clock) {}

    public function process(ServerRequestInterface $request, RequestHandlerInterface $handler): ResponseInterface
    {
        $token = $request->getHeaderLine('x-csrf-token');
        $cookie = $request->getCookieParams()[self::COOKIE] ?? '';
        $session = is_string($cookie) ? $cookie : '';

        if (in_array($request->getMethod(), ['GET', 'HEAD'], true)) {
            $response = $handler->handle($request);

            return strcasecmp($token, 'Fetch') === 0 ? $this->issue($response) : $response;
        }

        $expected = $this->db->value(
            'SELECT token FROM csrf_session WHERE session = ? AND expires_at > ?',
            [$session, $this->clock->now()->getTimestamp()],
        );

        if ($expected === null || ! hash_equals($expected, $token)) {
            throw ODataError::csrf();
        }

        return $handler->handle($request);
    }

    public function expireAll(): void
    {
        $this->db->run('DELETE FROM csrf_session');
    }

    private function issue(ResponseInterface $response): ResponseInterface
    {
        $now = $this->clock->now()->getTimestamp();
        $session = bin2hex(random_bytes(16));
        $token = bin2hex(random_bytes(16));

        $this->db->run('DELETE FROM csrf_session WHERE expires_at <= ?', [$now]);
        $this->db->insert('csrf_session', [
            'session' => $session, 'token' => $token, 'expires_at' => $now + self::LIFETIME_SECONDS,
        ]);

        return $response
            ->withHeader('x-csrf-token', $token)
            ->withAddedHeader('Set-Cookie', self::COOKIE."={$session}; Path=/sap; HttpOnly; SameSite=Strict");
    }
}

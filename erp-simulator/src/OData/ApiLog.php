<?php

declare(strict_types=1);

namespace Crema\Erp\OData;

use Crema\Erp\Domain\Clock;
use Crema\Erp\FailureModes\FailureInjector;
use Crema\Erp\Persistence\Database;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;

/** Every request and response. Headers are reduced to the harmless ones, and credentials are masked. */
final readonly class ApiLog
{
    private const int KEEP = 500;

    private const int BODY_LIMIT = 4000;

    public function __construct(private Database $db, private Clock $clock) {}

    public function record(ServerRequestInterface $request, ResponseInterface $response, float $startedAt): void
    {
        $uri = $request->getUri();
        $status = (string) $response->getStatusCode();

        $this->db->insert('api_log', [
            'at' => $this->clock->now()->format('Y-m-d H:i:s'),
            'method' => $request->getMethod(),
            'path' => $uri->getPath().($uri->getQuery() === '' ? '' : '?'.rawurldecode($uri->getQuery())),
            'status' => $response->hasHeader(FailureInjector::DROP_HEADER) ? "{$status}, dropped" : $status,
            'duration_ms' => (int) round((microtime(true) - $startedAt) * 1000),
            'request' => $this->describe($request->getHeaderLine('Authorization') === '' ? '' : "Authorization: Basic ***\n", (string) $request->getBody()),
            'response' => $this->describe('', (string) $response->getBody()),
        ]);
        $this->db->run('DELETE FROM api_log WHERE id <= (SELECT MAX(id) FROM api_log) - ?', [self::KEEP]);
    }

    private function describe(string $headers, string $body): string
    {
        return $headers.(strlen($body) > self::BODY_LIMIT ? mb_strcut($body, 0, self::BODY_LIMIT).'…' : $body);
    }
}

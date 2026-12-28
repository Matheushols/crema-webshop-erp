<?php

declare(strict_types=1);

namespace Crema\Erp\FailureModes;

use Crema\Erp\OData\CsrfGuard;
use Crema\Erp\OData\ODataError;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Http\Server\MiddlewareInterface;
use Psr\Http\Server\RequestHandlerInterface;

final readonly class FailureInjector implements MiddlewareInterface
{
    /** The web server aborts the connection when it sees this header. See the Caddyfile. */
    public const string DROP_HEADER = 'X-Crema-Drop-Connection';

    public function __construct(private FailureSwitchboard $switchboard, private CsrfGuard $csrf) {}

    public function process(ServerRequestInterface $request, RequestHandlerInterface $handler): ResponseInterface
    {
        preg_match('#/sap/opu/odata/sap/([A-Z_]+)/([A-Za-z_]+)#', $request->getUri()->getPath(), $path);
        $service = $path[1] ?? '';
        $write = ! in_array($request->getMethod(), ['GET', 'HEAD'], true);
        $movesStock = $write && ($service === 'API_MATERIAL_DOCUMENT_SRV' || ($path[2] ?? '') === 'PostGoodsIssue');

        if (($delay = $this->switchboard->strikes(FailureMode::Slow, $service)) !== null) {
            usleep($delay * 1000);
        }
        if ($this->switchboard->strikes(FailureMode::Unavailable, $service) !== null) {
            throw ODataError::unavailable('The ERP is unavailable (failure mode).');
        }
        if ($movesStock && $this->switchboard->strikes(FailureMode::StockLocked, $service) !== null) {
            throw ODataError::unavailable('The stock is locked by another user (failure mode).');
        }
        if ($write && $this->switchboard->strikes(FailureMode::CsrfExpired, $service) !== null) {
            $this->csrf->expireAll();
        }

        $response = $handler->handle($request);

        // Errors are exceptions, so reaching this line on a write means the document is saved.
        return $write && $this->switchboard->strikes(FailureMode::LostResponse, $service) !== null
            ? $response->withHeader(self::DROP_HEADER, '1')
            : $response;
    }
}

<?php

declare(strict_types=1);

namespace Crema\Erp\OData;

use Crema\Erp\BasicAuth;
use Crema\Erp\FailureModes\FailureInjector;
use Crema\Erp\Kernel;
use Psr\Container\ContainerInterface;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Http\Server\RequestHandlerInterface;
use Slim\App;
use Slim\Exception\HttpException;
use Slim\Factory\AppFactory;

final class Api
{
    /** @return App<ContainerInterface|null> */
    public static function create(Kernel $kernel, BasicAuth $auth): App
    {
        $app = AppFactory::create();
        $csrf = new CsrfGuard($kernel->db, $kernel->clock);
        $log = new ApiLog($kernel->db, $kernel->clock);

        $app->get('/health', static function (ServerRequestInterface $request, ResponseInterface $response): ResponseInterface {
            $response->getBody()->write('ok');

            return $response;
        });
        $app->get('/docs/openapi.json', static function (ServerRequestInterface $request, ResponseInterface $response): ResponseInterface {
            $response->getBody()->write(json_encode(OpenApi::document(), JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES));

            return $response->withHeader('Content-Type', 'application/json');
        });
        $app->any('/sap/opu/odata/sap/{service}/{resource:.+}', new ServiceHandler(
            new EntityReader($kernel->db), $kernel->createSalesOrder, $kernel->rejectItem, $kernel->createDelivery,
            $kernel->postGoodsIssue, $kernel->postGoodsMovement, $kernel->reverse,
        ));

        // Slim runs the last added middleware first.
        $app->add($csrf);
        $app->add(new FailureInjector($kernel->failures, $csrf));
        $app->add(static function (ServerRequestInterface $request, RequestHandlerInterface $handler) use ($kernel, $auth, $log): ResponseInterface {
            if ($request->getUri()->getPath() === '/health') {
                $kernel->db->value('SELECT 1');

                return self::mark($handler->handle($request));
            }

            // The description holds no data. Swagger UI reads it before anybody has signed in.
            if ($request->getUri()->getPath() === '/docs/openapi.json') {
                return self::mark($handler->handle($request));
            }

            $startedAt = microtime(true);

            try {
                $response = $auth->accepts($request) ? $handler->handle($request) : throw ODataError::unauthorized();
            } catch (ODataError $error) {
                $response = Json::error($error);
            } catch (HttpException $error) {
                $response = Json::error($error->getCode() === 404
                    ? ODataError::notFound('Unknown path.')
                    : new ODataError((int) $error->getCode(), 'CREMA/001', $error->getMessage()));
            } catch (\Throwable $error) {
                error_log((string) $error);
                $response = Json::error(new ODataError(500, 'CREMA/099', 'Internal error in the simulator.'));
            }

            $log->record($request, $response, $startedAt);

            return self::mark($response);
        });

        return $app;
    }

    /** Nobody should mistake this for a real system. */
    private static function mark(ResponseInterface $response): ResponseInterface
    {
        return $response->withHeader('X-Simulated-System', 'crema-erp-simulator');
    }
}

<?php

declare(strict_types=1);

namespace Crema\Erp\OData;

use Psr\Http\Message\ResponseInterface;
use Slim\Psr7\Response;

/** The OData V2 envelope: everything inside "d", errors inside "error". */
final class Json
{
    /** @param array<string, mixed> $data */
    public static function data(array $data, int $status = 200): ResponseInterface
    {
        return self::write(new Response($status), ['d' => $data]);
    }

    public static function error(ODataError $error): ResponseInterface
    {
        $response = self::write(new Response($error->status), ['error' => [
            'code' => $error->errorCode,
            'message' => ['lang' => 'en', 'value' => $error->getMessage()],
        ]]);

        foreach ($error->headers as $name => $value) {
            $response = $response->withHeader($name, $value);
        }

        return $response;
    }

    /** @param array<string, mixed> $body */
    private static function write(ResponseInterface $response, array $body): ResponseInterface
    {
        $response->getBody()->write(json_encode($body, JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE));

        return $response->withHeader('Content-Type', 'application/json');
    }
}

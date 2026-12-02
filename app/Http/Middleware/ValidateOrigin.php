<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class ValidateOrigin
{
    public function handle(Request $request, Closure $next): Response
    {
        if (in_array($request->method(), ['POST', 'PUT', 'PATCH', 'DELETE'], true) && $request->headers->has('Origin')) {
            $origins = $request->headers->all('Origin');

            abort_unless(
                count($origins) === 1
                && preg_match('~\A(https?)://(\[[0-9a-f:.]+\]|[a-z0-9._-]+)(?::([0-9]{1,5}))?\z~i', $origins[0], $parts),
                403,
            );

            $scheme = strtolower($parts[1]);
            $host = $this->normalizeHost($parts[2]);
            $port = isset($parts[3]) ? (int) $parts[3] : ($scheme === 'https' ? 443 : 80);

            abort_unless(
                $scheme === $request->getScheme()
                && $host !== false
                && $host === $this->normalizeHost($request->getHost())
                && $port === (int) $request->getPort(),
                403,
            );
        }

        return $next($request);
    }

    private function normalizeHost(string $host): string|false
    {
        if (! str_starts_with($host, '[')) {
            return strtolower($host);
        }

        $packed = inet_pton(substr($host, 1, -1));

        return $packed === false ? false : '['.inet_ntop($packed).']';
    }
}

<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Symfony\Component\HttpFoundation\Response;

class RustPublicReads
{
    private const PARAMS = [
        'acc' => [],
        'cumpleanos' => [],
        'doc' => [],
        'proc' => [],
        'ttypp' => ['fecha'],
        'guiastelefonicas' => ['search', 'filtroInstitucion', 'perPage', 'sortField', 'sortDirection', 'page'],
        'buscadorsentencias' => ['search', 'filtroInstancia', 'perPage', 'sortField', 'sortDirection', 'page'],
    ];

    public function handle(Request $request, Closure $next): Response
    {
        $path = $request->path();
        if (! $request->isMethod('GET') || ! isset(self::PARAMS[$path])
            || ! in_array($path, config('rust.reads', []), true)) {
            return $next($request);
        }

        $query = [];
        foreach (self::PARAMS[$path] as $key) {
            $value = $request->query->all()[$key] ?? null;
            if (is_string($value)) {
                $query[$key] = mb_substr($value, 0, 128);
            }
        }

        try {
            $result = Http::withoutRedirecting()->connectTimeout(1)->timeout(5)
                ->withOptions(['proxy' => ''])
                ->get('http://127.0.0.1:8811/'.$path, $query);
            if ($result->ok() && strtolower(trim(explode(';', $result->header('Content-Type'))[0])) === 'text/html'
                && $result->body() !== '') {
                return response($result->body(), 200, [
                    'Content-Type' => 'text/html; charset=utf-8',
                    'Cache-Control' => 'private, no-store',
                    'X-Top-Renderer' => 'rust',
                ]);
            }
            $reason = $result->status();
        } catch (ConnectionException) {
            $reason = 'connection';
        }

        Log::warning('Vista pública atendida por PHP', ['route' => $path, 'reason' => $reason]);

        return $next($request);
    }
}

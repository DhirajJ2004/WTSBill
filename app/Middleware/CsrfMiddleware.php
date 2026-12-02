<?php

declare(strict_types=1);

namespace WTSBill\Middleware;

use WTSBill\Core\Request;
use WTSBill\Core\Response;
use WTSBill\Core\Session;

/**
 * Cross-Site Request Forgery (CSRF) Protection Middleware.
 */
class CsrfMiddleware
{
    private array $except = [
        '/api/*', // Stateless API endpoints with Bearer tokens are exempt from cookie CSRF
    ];

    public function __construct(array $except = [])
    {
        if (!empty($except)) {
            $this->except = array_merge($this->except, $except);
        }
    }

    public function handle(Request $request): ?Response
    {
        $method = $request->getMethod();

        // Safe HTTP methods do not require CSRF token
        if (in_array($method, ['GET', 'HEAD', 'OPTIONS'], true)) {
            return null;
        }

        // Check if route is in the exempt list
        if ($this->isExempt($request->getPath())) {
            return null;
        }

        // Extract first non-empty CSRF token from POST body, JSON body, or HTTP headers
        $candidates = [
            $request->input('_csrf_token'),
            $request->input('_token'),
            $request->input('csrf_token'),
            $request->getHeader('x-csrf-token'),
            $request->getHeader('x-xsrf-token'),
            $_SERVER['HTTP_X_CSRF_TOKEN'] ?? null,
            $_SERVER['HTTP_X_XSRF_TOKEN'] ?? null,
        ];
        $token = null;
        foreach ($candidates as $candidate) {
            if (is_string($candidate) && trim($candidate) !== '') {
                $token = trim($candidate);
                break;
            }
        }

        if (!Session::verifyCsrfToken($token)) {
            if ($request->expectsJson()) {
                return Response::json([
                    'success' => false,
                    'csrf_expired' => true,
                    'message' => 'Your session has expired.',
                    'hint' => 'Refresh the page and submit your form again.',
                ], 419);
            }

            // Graceful handling for login form submission with an expired session
            $path = $request->getPath();
            if ($path === '/login' || $path === '/login.php') {
                Session::start();
                return Response::redirect('/login?session_expired=1');
            }

            return Response::html(
                '<!DOCTYPE html><html><head><meta charset="UTF-8"><meta name="viewport" content="width=device-width,initial-scale=1">' .
                '<title>Session Expired — WTSBill ERP</title>' .
                '<style>body{font-family:system-ui,-apple-system,sans-serif;background:#F7F8F0;color:#1E293B;display:flex;align-items:center;justify-content:center;min-height:100vh;margin:0;padding:1rem;}' .
                '.card{background:#FFFFFF;padding:2.25rem;border-radius:1rem;text-align:center;max-width:440px;width:100%;border:1.5px solid #7AAACE;box-shadow:0 12px 30px rgba(53,88,114,0.12);}' .
                'h1{color:#355872;font-size:1.5rem;margin:0 0 0.65rem 0;}p{color:#334155;font-size:0.95rem;line-height:1.5;margin:0 0 0.75rem 0;}' .
                '.hint{font-size:0.85rem;color:#475569;background:#EBF5FC;padding:0.65rem 0.9rem;border-radius:8px;margin-bottom:1.25rem;}' .
                '.btn{display:inline-block;background:#355872;color:#FFFFFF;text-decoration:none;font-weight:600;padding:0.6rem 1.25rem;border-radius:8px;}</style></head><body>' .
                '<div class="card"><h1>Your session has expired</h1>' .
                '<p>For your security, this form submission could not be verified.</p>' .
                '<div class="hint"><strong>Hint:</strong> Refresh the page and submit your form again.</div>' .
                '<a class="btn" href="javascript:location.reload()">&#8635; Refresh Page</a></div></body></html>',
                419
            );
        }

        return null;
    }

    private function isExempt(string $path): bool
    {
        foreach ($this->except as $pattern) {
            $regex = '#^' . str_replace('\*', '.*', preg_quote($pattern, '#')) . '$#';
            if (preg_match($regex, $path)) {
                return true;
            }
        }
        return false;
    }

    public function __invoke(Request $request): ?Response
    {
        return $this->handle($request);
    }
}

// Backward compatibility alias
if (!class_exists('App\Middleware\CsrfMiddleware', false)) {
    class_alias(CsrfMiddleware::class, 'App\Middleware\CsrfMiddleware');
}

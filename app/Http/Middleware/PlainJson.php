<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Support\Header;
use Symfony\Component\HttpFoundation\Response;

/**
 * Lets apps use the same controllers as the website, so both follow the same rules.
 * A page answers with its props, and a form that would redirect answers with its message.
 */
class PlainJson
{
    public function handle(Request $request, Closure $next): Response
    {
        $request->headers->set('Accept', 'application/json');
        // Further pages of a list (?more=1) are plain JSON on the website already.
        if (!$request->boolean('more')) {
            $request->headers->set(Header::INERTIA, 'true');
        }

        // Never started, so nothing is stored: it only carries the message of this one request.
        $messages = app('session.store');
        $messages->forget(['success', 'error', 'errors']);

        $response = $next($request);

        if ($response instanceof RedirectResponse) {
            $error = $messages->get('error');

            return new JsonResponse(['message' => $error ?? $messages->get('success')], $error ? 422 : 200);
        }
        if ($response instanceof JsonResponse && $response->headers->has(Header::INERTIA)) {
            $response->setData($response->getData()->props);
            $response->headers->remove(Header::INERTIA);
        }

        return $response;
    }
}

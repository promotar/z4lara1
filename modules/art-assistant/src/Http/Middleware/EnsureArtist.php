<?php

namespace Modules\ArtAssistant\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Modules\ArtAssistant\Services\ArtistContext;
use Symfony\Component\HttpFoundation\Response;

final class EnsureArtist
{
    public function __construct(private readonly ArtistContext $artists) {}

    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();

        if ($user === null) {
            return redirect()->guest(route('login'));
        }

        if (! $this->artists->canUse((int) $user->id)) {
            return response()->view('art-assistant::not-artist', [], 403);
        }

        return $next($request);
    }
}

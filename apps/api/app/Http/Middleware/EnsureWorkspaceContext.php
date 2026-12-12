<?php

namespace App\Http\Middleware;

use App\Models\User;
use App\Services\CurrentWorkspaceResolver;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException;

/**
 * Fondasi isolasi data workspace untuk endpoint bisnis pada phase selanjutnya.
 * Memastikan setiap request memiliki konteks workspace yang valid dan terverifikasi keanggotaannya.
 */
class EnsureWorkspaceContext
{
    public function __construct(
        private readonly CurrentWorkspaceResolver $workspaceResolver,
    ) {}

    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();
        if (! $user instanceof User) {
            abort(401, 'Unauthenticated.');
        }

        $workspace = $this->workspaceResolver->resolve($request, $user);

        if ($workspace === null) {
            throw new AccessDeniedHttpException('Workspace aktif belum dipilih atau tidak tersedia.');
        }

        $request->attributes->set('current_workspace', $workspace);

        return $next($request);
    }
}

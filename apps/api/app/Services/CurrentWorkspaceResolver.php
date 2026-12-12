<?php

namespace App\Services;

use App\Models\User;
use App\Models\Workspace;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException;

class CurrentWorkspaceResolver
{
    public const SESSION_KEY = 'current_workspace_id';

    /**
     * Selesaikan workspace aktif yang valid untuk pengguna terautentikasi.
     * Menolak akses jika client mengirim ID workspace yang bukan miliknya.
     */
    public function resolve(Request $request, User $user): ?Workspace
    {
        $requestedId = $this->extractRequestedWorkspaceId($request);

        if ($requestedId !== null) {
            if (! Str::isUuid($requestedId)) {
                throw new AccessDeniedHttpException('Anda tidak memiliki akses ke workspace ini.');
            }

            $workspace = Workspace::query()
                ->forMember($user)
                ->with('owner')
                ->where('id', $requestedId)
                ->first();

            if ($workspace === null) {
                throw new AccessDeniedHttpException('Anda tidak memiliki akses ke workspace ini.');
            }

            if ($request->hasSession()) {
                $request->session()->put(self::SESSION_KEY, $workspace->id);
            }

            return $workspace;
        }

        if ($request->hasSession()) {
            $sessionWorkspaceId = $request->session()->get(self::SESSION_KEY);
            if (is_string($sessionWorkspaceId) && Str::isUuid($sessionWorkspaceId)) {
                $sessionWorkspace = Workspace::query()
                    ->forMember($user)
                    ->with('owner')
                    ->where('id', $sessionWorkspaceId)
                    ->first();

                if ($sessionWorkspace !== null) {
                    return $sessionWorkspace;
                }

                $request->session()->forget(self::SESSION_KEY);
            }
        }

        $fallbackWorkspace = Workspace::query()
            ->forMember($user)
            ->with('owner')
            ->orderBy('created_at')
            ->first();

        if ($fallbackWorkspace !== null && $request->hasSession()) {
            $request->session()->put(self::SESSION_KEY, $fallbackWorkspace->id);
        }

        return $fallbackWorkspace;
    }

    private function extractRequestedWorkspaceId(Request $request): ?string
    {
        $headerId = $request->header('X-Workspace-Id');
        if (is_string($headerId) && trim($headerId) !== '') {
            return trim($headerId);
        }

        $queryId = $request->query('workspace_id');
        if (is_string($queryId) && trim($queryId) !== '') {
            return trim($queryId);
        }

        return null;
    }
}

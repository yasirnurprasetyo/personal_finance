<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\PaymentMethod\ListPaymentMethodsRequest;
use App\Http\Requests\PaymentMethod\StorePaymentMethodRequest;
use App\Http\Requests\PaymentMethod\UpdatePaymentMethodRequest;
use App\Http\Resources\PaymentMethodResource;
use App\Models\PaymentMethod;
use App\Models\User;
use App\Models\Workspace;
use App\Services\PaymentMethodService;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Gate;

class PaymentMethodController extends Controller
{
    public function __construct(
        private readonly PaymentMethodService $paymentMethodService,
    ) {}

    public function index(ListPaymentMethodsRequest $request, Workspace $workspace): JsonResponse
    {
        $paginator = $this->paymentMethodService->list($workspace, $request->validated());

        return response()->json([
            'payment_methods' => PaymentMethodResource::collection($paginator->items()),
            'meta' => [
                'current_page' => $paginator->currentPage(),
                'last_page' => $paginator->lastPage(),
                'per_page' => $paginator->perPage(),
                'total' => $paginator->total(),
            ],
        ]);
    }

    public function store(StorePaymentMethodRequest $request, Workspace $workspace): JsonResponse
    {
        /** @var User $actor */
        $actor = $request->user();

        $method = $this->paymentMethodService->create(
            workspace: $workspace,
            data: $request->validated(),
            actor: $actor,
        );

        return response()->json([
            'message' => 'Metode pembayaran berhasil dibuat.',
            'payment_method' => new PaymentMethodResource($method),
        ], 201);
    }

    public function show(Workspace $workspace, PaymentMethod $method): JsonResponse
    {
        Gate::authorize('readMasterData', $workspace);

        if ($method->workspace_id !== $workspace->id) {
            abort(404, 'Metode pembayaran tidak ditemukan pada workspace ini.');
        }

        Gate::authorize('view', $method);

        return response()->json([
            'payment_method' => new PaymentMethodResource($method),
        ]);
    }

    public function update(
        UpdatePaymentMethodRequest $request,
        Workspace $workspace,
        PaymentMethod $method,
    ): JsonResponse {
        if ($method->workspace_id !== $workspace->id) {
            abort(404, 'Metode pembayaran tidak ditemukan pada workspace ini.');
        }

        Gate::authorize('update', $method);

        /** @var User $actor */
        $actor = $request->user();

        $updated = $this->paymentMethodService->update(
            workspace: $workspace,
            method: $method,
            data: $request->validated(),
            actor: $actor,
        );

        return response()->json([
            'message' => 'Metode pembayaran berhasil diperbarui.',
            'payment_method' => new PaymentMethodResource($updated),
        ]);
    }

    public function destroy(Workspace $workspace, PaymentMethod $method): JsonResponse
    {
        Gate::authorize('manageMasterData', $workspace);

        if ($method->workspace_id !== $workspace->id) {
            abort(404, 'Metode pembayaran tidak ditemukan pada workspace ini.');
        }

        Gate::authorize('delete', $method);

        /** @var User $actor */
        $actor = request()->user();

        $this->paymentMethodService->delete(
            workspace: $workspace,
            method: $method,
            actor: $actor,
        );

        return response()->json([
            'message' => 'Metode pembayaran berhasil dihapus.',
        ]);
    }
}

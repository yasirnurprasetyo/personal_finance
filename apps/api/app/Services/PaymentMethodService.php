<?php

namespace App\Services;

use App\Enums\PaymentMethodType;
use App\Models\PaymentMethod;
use App\Models\User;
use App\Models\Workspace;
use App\Support\HierarchyHelper;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class PaymentMethodService
{
    public function __construct(
        private readonly MasterDataUsageChecker $usageChecker,
    ) {}

    /**
     * @param  array<string, mixed>  $filters
     * @return LengthAwarePaginator<int, PaymentMethod>
     */
    public function list(Workspace $workspace, array $filters): LengthAwarePaginator
    {
        $query = PaymentMethod::query()
            ->forWorkspace($workspace)
            ->orderBy('name');

        $search = isset($filters['search']) ? trim((string) $filters['search']) : '';
        if ($search !== '') {
            $like = '%'.HierarchyHelper::escapeLike(Str::lower($search)).'%';
            $query->whereRaw('LOWER(name) LIKE ?', [$like]);
        }

        if (isset($filters['method_type']) && $filters['method_type'] !== null && $filters['method_type'] !== '') {
            $methodType = $filters['method_type'] instanceof PaymentMethodType
                ? $filters['method_type']
                : PaymentMethodType::from((string) $filters['method_type']);
            $query->where('method_type', $methodType->value);
        }

        if (array_key_exists('is_active', $filters) && $filters['is_active'] !== null) {
            $query->where('is_active', (bool) $filters['is_active']);
        }

        $perPage = isset($filters['per_page']) ? (int) $filters['per_page'] : 50;
        $perPage = max(1, min(100, $perPage));

        return $query->paginate($perPage);
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function create(Workspace $workspace, array $data, User $actor): PaymentMethod
    {
        $name = (string) $data['name'];
        $methodType = PaymentMethodType::from((string) $data['method_type']);

        return DB::transaction(function () use ($workspace, $data, $name, $methodType, $actor): PaymentMethod {
            $this->assertUniqueName($workspace->id, $methodType, $name);

            $method = PaymentMethod::query()->create([
                'workspace_id' => $workspace->id,
                'name' => $name,
                'method_type' => $methodType,
                'description' => $data['description'] ?? null,
                'is_active' => array_key_exists('is_active', $data) ? (bool) $data['is_active'] : true,
            ]);

            Log::info('payment_method.created', [
                'workspace_id' => $workspace->id,
                'payment_method_id' => $method->id,
                'method_type' => $method->method_type->value,
                'actor_user_id' => $actor->id,
                'occurred_at' => now()->toIso8601String(),
            ]);

            return $method;
        });
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function update(
        Workspace $workspace,
        PaymentMethod $method,
        array $data,
        User $actor,
    ): PaymentMethod {
        if ($method->workspace_id !== $workspace->id) {
            abort(404, 'Metode pembayaran tidak ditemukan pada workspace ini.');
        }

        return DB::transaction(function () use ($workspace, $method, $data, $actor): PaymentMethod {
            /** @var PaymentMethod $locked */
            $locked = PaymentMethod::query()
                ->where('id', $method->id)
                ->where('workspace_id', $workspace->id)
                ->lockForUpdate()
                ->firstOrFail();

            $name = array_key_exists('name', $data) ? (string) $data['name'] : $locked->name;
            $methodType = array_key_exists('method_type', $data)
                ? PaymentMethodType::from((string) $data['method_type'])
                : $locked->method_type;

            $this->assertUniqueName($workspace->id, $methodType, $name, $locked->id);

            $locked->name = $name;
            $locked->method_type = $methodType;
            if (array_key_exists('description', $data)) {
                $locked->description = $data['description'];
            }
            if (array_key_exists('is_active', $data)) {
                $locked->is_active = (bool) $data['is_active'];
            }

            $locked->save();

            Log::info('payment_method.updated', [
                'workspace_id' => $workspace->id,
                'payment_method_id' => $locked->id,
                'method_type' => $locked->method_type->value,
                'actor_user_id' => $actor->id,
                'occurred_at' => now()->toIso8601String(),
            ]);

            return $locked;
        });
    }

    public function delete(Workspace $workspace, PaymentMethod $method, User $actor): void
    {
        if ($method->workspace_id !== $workspace->id) {
            abort(404, 'Metode pembayaran tidak ditemukan pada workspace ini.');
        }

        DB::transaction(function () use ($workspace, $method, $actor): void {
            /** @var PaymentMethod $locked */
            $locked = PaymentMethod::query()
                ->where('id', $method->id)
                ->where('workspace_id', $workspace->id)
                ->lockForUpdate()
                ->firstOrFail();

            if ($this->usageChecker->isPaymentMethodUsed($locked)) {
                throw ValidationException::withMessages([
                    'payment_method' => ['Metode pembayaran sudah digunakan pada transaksi sehingga tidak dapat dihapus. Nonaktifkan statusnya (is_active = false) sebagai gantinya.'],
                ]);
            }

            $methodId = $locked->id;
            $methodType = $locked->method_type->value;
            $locked->delete();

            Log::info('payment_method.deleted', [
                'workspace_id' => $workspace->id,
                'payment_method_id' => $methodId,
                'method_type' => $methodType,
                'actor_user_id' => $actor->id,
                'occurred_at' => now()->toIso8601String(),
            ]);
        });
    }

    private function assertUniqueName(
        string $workspaceId,
        PaymentMethodType $methodType,
        string $name,
        ?string $ignoreId = null,
    ): void {
        $query = PaymentMethod::query()
            ->where('workspace_id', $workspaceId)
            ->where('method_type', $methodType->value)
            ->whereRaw('LOWER(name) = ?', [Str::lower($name)]);

        if ($ignoreId !== null) {
            $query->where('id', '!=', $ignoreId);
        }

        if ($query->exists()) {
            throw ValidationException::withMessages([
                'name' => ['Nama metode pembayaran sudah digunakan untuk tipe yang sama pada workspace ini.'],
            ]);
        }
    }
}

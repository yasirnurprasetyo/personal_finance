<?php

namespace App\Services;

use App\Enums\PartyType;
use App\Models\RelatedParty;
use App\Models\User;
use App\Models\Workspace;
use App\Support\HierarchyHelper;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class RelatedPartyService
{
    public function __construct(
        private readonly MasterDataUsageChecker $usageChecker,
    ) {}

    /**
     * @param  array<string, mixed>  $filters
     * @return LengthAwarePaginator<int, RelatedParty>
     */
    public function list(Workspace $workspace, array $filters): LengthAwarePaginator
    {
        $query = RelatedParty::query()
            ->forWorkspace($workspace)
            ->orderBy('name');

        $search = isset($filters['search']) ? trim((string) $filters['search']) : '';
        if ($search !== '') {
            $like = '%'.HierarchyHelper::escapeLike(Str::lower($search)).'%';
            $query->whereRaw('LOWER(name) LIKE ?', [$like]);
        }

        if (isset($filters['party_type']) && $filters['party_type'] !== null && $filters['party_type'] !== '') {
            $partyType = $filters['party_type'] instanceof PartyType
                ? $filters['party_type']
                : PartyType::from((string) $filters['party_type']);
            $query->where('party_type', $partyType->value);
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
    public function create(Workspace $workspace, array $data, User $actor): RelatedParty
    {
        $partyType = PartyType::from((string) $data['party_type']);

        return DB::transaction(function () use ($workspace, $data, $partyType, $actor): RelatedParty {
            $party = RelatedParty::query()->create([
                'workspace_id' => $workspace->id,
                'name' => (string) $data['name'],
                'party_type' => $partyType,
                'email' => $data['email'] ?? null,
                'phone' => $data['phone'] ?? null,
                'address' => $data['address'] ?? null,
                'notes' => $data['notes'] ?? null,
                'is_active' => array_key_exists('is_active', $data) ? (bool) $data['is_active'] : true,
            ]);

            Log::info('related_party.created', [
                'workspace_id' => $workspace->id,
                'related_party_id' => $party->id,
                'party_type' => $party->party_type->value,
                'actor_user_id' => $actor->id,
                'occurred_at' => now()->toIso8601String(),
            ]);

            return $party;
        });
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function update(
        Workspace $workspace,
        RelatedParty $party,
        array $data,
        User $actor,
    ): RelatedParty {
        if ($party->workspace_id !== $workspace->id) {
            abort(404, 'Pihak terkait tidak ditemukan pada workspace ini.');
        }

        return DB::transaction(function () use ($workspace, $party, $data, $actor): RelatedParty {
            /** @var RelatedParty $locked */
            $locked = RelatedParty::query()
                ->where('id', $party->id)
                ->where('workspace_id', $workspace->id)
                ->lockForUpdate()
                ->firstOrFail();

            if (array_key_exists('name', $data)) {
                $locked->name = (string) $data['name'];
            }
            if (array_key_exists('party_type', $data)) {
                $locked->party_type = PartyType::from((string) $data['party_type']);
            }
            if (array_key_exists('email', $data)) {
                $locked->email = $data['email'];
            }
            if (array_key_exists('phone', $data)) {
                $locked->phone = $data['phone'];
            }
            if (array_key_exists('address', $data)) {
                $locked->address = $data['address'];
            }
            if (array_key_exists('notes', $data)) {
                $locked->notes = $data['notes'];
            }
            if (array_key_exists('is_active', $data)) {
                $locked->is_active = (bool) $data['is_active'];
            }

            $locked->save();

            Log::info('related_party.updated', [
                'workspace_id' => $workspace->id,
                'related_party_id' => $locked->id,
                'party_type' => $locked->party_type->value,
                'actor_user_id' => $actor->id,
                'occurred_at' => now()->toIso8601String(),
            ]);

            return $locked;
        });
    }

    public function delete(Workspace $workspace, RelatedParty $party, User $actor): void
    {
        if ($party->workspace_id !== $workspace->id) {
            abort(404, 'Pihak terkait tidak ditemukan pada workspace ini.');
        }

        DB::transaction(function () use ($workspace, $party, $actor): void {
            /** @var RelatedParty $locked */
            $locked = RelatedParty::query()
                ->where('id', $party->id)
                ->where('workspace_id', $workspace->id)
                ->lockForUpdate()
                ->firstOrFail();

            if ($this->usageChecker->isRelatedPartyUsed($locked)) {
                throw ValidationException::withMessages([
                    'party' => ['Pihak terkait sudah digunakan pada transaksi sehingga tidak dapat dihapus. Nonaktifkan statusnya (is_active = false) sebagai gantinya.'],
                ]);
            }

            $partyId = $locked->id;
            $partyType = $locked->party_type->value;
            $locked->delete();

            Log::info('related_party.deleted', [
                'workspace_id' => $workspace->id,
                'related_party_id' => $partyId,
                'party_type' => $partyType,
                'actor_user_id' => $actor->id,
                'occurred_at' => now()->toIso8601String(),
            ]);
        });
    }
}

<?php

namespace App\Models;

use App\Enums\PartyType;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Master data pihak terkait (customer, supplier, employee, other) per workspace.
 *
 * Integrasi modul transaksi mendatang:
 * Tambahkan relasi `transactions(): HasMany` (dengan foreign key opsional `related_party_id`
 * ber-`ON DELETE RESTRICT` pada tabel transaksi) agar penghapusan otomatis ditolak bila sudah dipakai transaksi.
 */
#[Fillable([
    'workspace_id',
    'name',
    'party_type',
    'email',
    'phone',
    'address',
    'notes',
    'is_active',
])]
class RelatedParty extends Model
{
    use HasFactory, HasUuids;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'party_type' => PartyType::class,
            'is_active' => 'boolean',
        ];
    }

    /**
     * @return BelongsTo<Workspace, $this>
     */
    public function workspace(): BelongsTo
    {
        return $this->belongsTo(Workspace::class);
    }

    /**
     * @return HasMany<FinancialTransaction, $this>
     */
    public function transactions(): HasMany
    {
        return $this->hasMany(FinancialTransaction::class, 'related_party_id');
    }

    /**
     * @return HasMany<Asset, $this>
     */
    public function assets(): HasMany
    {
        return $this->hasMany(Asset::class, 'related_party_id');
    }

    /**
     * @return HasMany<Liability, $this>
     */
    public function liabilities(): HasMany
    {
        return $this->hasMany(Liability::class, 'related_party_id');
    }

    /**
     * Batasi query pihak terkait hanya pada workspace tertentu.
     *
     * @param  Builder<RelatedParty>  $query
     * @return Builder<RelatedParty>
     */
    public function scopeForWorkspace(Builder $query, Workspace|string $workspace): Builder
    {
        $workspaceId = $workspace instanceof Workspace ? $workspace->id : $workspace;

        return $query->where('workspace_id', $workspaceId);
    }
}

<?php

namespace App\Models;

use App\Enums\PaymentMethodType;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Master data metode pembayaran per workspace (klasifikasi cara pembayaran, bukan akun keuangan).
 *
 * Integrasi modul transaksi mendatang:
 * Tambahkan relasi `transactions(): HasMany` (dengan `ON DELETE RESTRICT` pada tabel transaksi)
 * untuk mencegah penghapusan metode pembayaran yang sudah memiliki histori transaksi.
 */
#[Fillable([
    'workspace_id',
    'name',
    'method_type',
    'description',
    'is_active',
])]
class PaymentMethod extends Model
{
    use HasFactory, HasUuids;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'method_type' => PaymentMethodType::class,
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
        return $this->hasMany(FinancialTransaction::class, 'payment_method_id');
    }

    /**
     * Batasi query metode pembayaran hanya pada workspace tertentu.
     *
     * @param  Builder<PaymentMethod>  $query
     * @return Builder<PaymentMethod>
     */
    public function scopeForWorkspace(Builder $query, Workspace|string $workspace): Builder
    {
        $workspaceId = $workspace instanceof Workspace ? $workspace->id : $workspace;

        return $query->where('workspace_id', $workspaceId);
    }
}

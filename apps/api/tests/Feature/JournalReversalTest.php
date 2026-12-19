<?php

namespace Tests\Feature;

use App\Contracts\AccountingPeriodGuard;
use App\Enums\AccountType;
use App\Enums\JournalAuditEventType;
use App\Enums\JournalStatus;
use App\Enums\WorkspaceRole;
use App\Enums\WorkspaceType;
use App\Models\Account;
use App\Models\JournalAuditEvent;
use App\Models\JournalEntry;
use App\Models\JournalEntryLine;
use App\Models\JournalSequence;
use App\Models\User;
use App\Models\Workspace;
use App\Models\WorkspaceMember;
use Carbon\CarbonInterface;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use LogicException;
use Tests\TestCase;

class JournalReversalTest extends TestCase
{
    use RefreshDatabase;

    /**
     * @return array<string, string>
     */
    private function spaHeaders(array $extra = []): array
    {
        return array_merge([
            'Origin' => 'http://localhost:3000',
            'Referer' => 'http://localhost:3000',
        ], $extra);
    }

    private function loginAs(User $user): void
    {
        $this->withHeaders($this->spaHeaders())
            ->postJson('/api/logout');

        Auth::forgetGuards();

        $this->withHeaders($this->spaHeaders())
            ->postJson('/api/login', [
                'email' => $user->email,
                'password' => 'password',
            ])
            ->assertOk();
    }

    /**
     * @return array{
     *     workspace: Workspace,
     *     owner: User,
     *     admin: User,
     *     member: User,
     *     viewer: User,
     *     cashAccount: Account,
     *     expenseAccount: Account,
     *     incomeAccount: Account
     * }
     */
    private function createWorkspaceFixture(): array
    {
        $owner = User::factory()->create();
        $admin = User::factory()->create();
        $member = User::factory()->create();
        $viewer = User::factory()->create();

        $workspace = Workspace::query()->create([
            'name' => 'Workspace Reversal',
            'type' => WorkspaceType::SHARED,
            'owner_id' => $owner->id,
        ]);

        foreach ([
            [$owner, WorkspaceRole::OWNER],
            [$admin, WorkspaceRole::ADMIN],
            [$member, WorkspaceRole::MEMBER],
            [$viewer, WorkspaceRole::VIEWER],
        ] as [$user, $role]) {
            WorkspaceMember::query()->create([
                'workspace_id' => $workspace->id,
                'user_id' => $user->id,
                'role' => $role,
                'joined_at' => now(),
            ]);
        }

        $cashAccount = Account::query()->create([
            'workspace_id' => $workspace->id,
            'code' => '1101',
            'name' => 'Kas Utama',
            'account_type' => AccountType::ASSET,
            'normal_balance' => AccountType::ASSET->expectedNormalBalance(),
            'is_active' => true,
        ]);

        $expenseAccount = Account::query()->create([
            'workspace_id' => $workspace->id,
            'code' => '5101',
            'name' => 'Beban Operasional',
            'account_type' => AccountType::EXPENSE,
            'normal_balance' => AccountType::EXPENSE->expectedNormalBalance(),
            'is_active' => true,
        ]);

        $incomeAccount = Account::query()->create([
            'workspace_id' => $workspace->id,
            'code' => '4101',
            'name' => 'Pendapatan Jasa',
            'account_type' => AccountType::INCOME,
            'normal_balance' => AccountType::INCOME->expectedNormalBalance(),
            'is_active' => true,
        ]);

        return compact(
            'workspace',
            'owner',
            'admin',
            'member',
            'viewer',
            'cashAccount',
            'expenseAccount',
            'incomeAccount',
        );
    }

    private function createAndPostJournal(
        Workspace $workspace,
        User $actor,
        Account $debitAccount,
        Account $creditAccount,
        string $amount = '125000.50',
        string $date = '2026-12-10',
    ): string {
        $this->loginAs($actor);

        $createRes = $this->withHeaders($this->spaHeaders())
            ->postJson("/api/workspaces/{$workspace->id}/journals", [
                'journal_date' => $date,
                'description' => 'Pencatatan biaya operasional',
                'reference_number' => 'DOC-100',
                'lines' => [
                    [
                        'account_id' => $debitAccount->id,
                        'description' => 'Sisi debit awal',
                        'debit' => $amount,
                        'credit' => '0.00',
                    ],
                    [
                        'account_id' => $creditAccount->id,
                        'description' => 'Sisi kredit awal',
                        'debit' => '0.00',
                        'credit' => $amount,
                    ],
                ],
            ])
            ->assertCreated();

        $journalId = (string) $createRes->json('journal.id');

        $this->withHeaders($this->spaHeaders())
            ->postJson("/api/workspaces/{$workspace->id}/journals/{$journalId}/post")
            ->assertOk();

        return $journalId;
    }

    public function test_unauthenticated_request_to_reverse_endpoint_is_rejected(): void
    {
        $workspaceId = (string) Str::uuid();
        $journalId = (string) Str::uuid();

        $this->postJson("/api/workspaces/{$workspaceId}/journals/{$journalId}/reverse", [
            'reversal_date' => '2026-12-19',
            'reason' => 'Uji tanpa autentikasi',
        ])->assertUnauthorized();
    }

    public function test_posted_journal_can_be_reversed_with_exact_inversion_and_preserved_original_data(): void
    {
        $ctx = $this->createWorkspaceFixture();
        $workspace = $ctx['workspace'];

        $originalId = $this->createAndPostJournal(
            $workspace,
            $ctx['owner'],
            $ctx['expenseAccount'],
            $ctx['cashAccount'],
            '350000.75',
            '2026-12-10',
        );

        $this->loginAs($ctx['admin']);

        $reverseRes = $this->withHeaders($this->spaHeaders())
            ->postJson("/api/workspaces/{$workspace->id}/journals/{$originalId}/reverse", [
                'reversal_date' => '2026-12-19',
                'reason' => 'Koreksi kesalahan pencatatan nominal',
            ]);

        $reverseRes->assertCreated()
            ->assertJsonPath('message', 'Jurnal pembalik berhasil dibuat dan diposting.')
            // Original remains POSTED with derived DIBALIKKAN state and original date intact
            ->assertJsonPath('original_journal.id', $originalId)
            ->assertJsonPath('original_journal.status', 'POSTED')
            ->assertJsonPath('original_journal.derived_state', 'DIBALIKKAN')
            ->assertJsonPath('original_journal.is_reversed', true)
            ->assertJsonPath('original_journal.is_reversal', false)
            ->assertJsonPath('original_journal.journal_date', '2026-12-10')
            ->assertJsonPath('original_journal.journal_number', 'JRN-2026-000001')
            ->assertJsonPath('original_journal.reversed_by', $ctx['admin']->id)
            ->assertJsonPath('original_journal.reversal_of_id', null)
            // Reversal journal is POSTED with unique number and inverted lines
            ->assertJsonPath('reversal_journal.status', 'POSTED')
            ->assertJsonPath('reversal_journal.derived_state', null)
            ->assertJsonPath('reversal_journal.is_reversed', false)
            ->assertJsonPath('reversal_journal.is_reversal', true)
            ->assertJsonPath('reversal_journal.reversal_of_id', $originalId)
            ->assertJsonPath('reversal_journal.original_journal.id', $originalId)
            ->assertJsonPath('reversal_journal.original_journal.journal_number', 'JRN-2026-000001')
            ->assertJsonPath('reversal_journal.journal_date', '2026-12-19')
            ->assertJsonPath('reversal_journal.journal_number', 'JRN-2026-000002')
            ->assertJsonPath('reversal_journal.total_debit', '350000.75')
            ->assertJsonPath('reversal_journal.total_credit', '350000.75')
            ->assertJsonPath('reversal_journal.is_balanced', true)
            ->assertJsonPath('reversal_journal.lines.0.account_id', $ctx['expenseAccount']->id)
            ->assertJsonPath('reversal_journal.lines.0.debit', '0.00')
            ->assertJsonPath('reversal_journal.lines.0.credit', '350000.75')
            ->assertJsonPath('reversal_journal.lines.1.account_id', $ctx['cashAccount']->id)
            ->assertJsonPath('reversal_journal.lines.1.debit', '350000.75')
            ->assertJsonPath('reversal_journal.lines.1.credit', '0.00');

        $reversalId = (string) $reverseRes->json('reversal_journal.id');
        $this->assertSame($reversalId, $reverseRes->json('original_journal.reversal_journal_id'));
        $this->assertNotNull($reverseRes->json('original_journal.reversed_at'));
        $this->assertStringContainsString(
            'Koreksi kesalahan pencatatan nominal',
            (string) $reverseRes->json('reversal_journal.description'),
        );

        // Original journal lines remain untouched
        $originalLines = JournalEntryLine::query()
            ->where('journal_entry_id', $originalId)
            ->orderBy('line_number')
            ->get();
        $this->assertCount(2, $originalLines);
        $this->assertSame('350000.75', (string) $originalLines[0]->debit);
        $this->assertSame('0.00', (string) $originalLines[0]->credit);
        $this->assertSame('0.00', (string) $originalLines[1]->debit);
        $this->assertSame('350000.75', (string) $originalLines[1]->credit);

        // Detail endpoint exposes reversal metadata without recursion
        $this->withHeaders($this->spaHeaders())
            ->getJson("/api/workspaces/{$workspace->id}/journals/{$originalId}")
            ->assertOk()
            ->assertJsonPath('journal.status', 'POSTED')
            ->assertJsonPath('journal.derived_state', 'DIBALIKKAN')
            ->assertJsonPath('journal.is_reversed', true)
            ->assertJsonPath('journal.reversal_journal_id', $reversalId)
            ->assertJsonPath('journal.reversal_journal.journal_number', 'JRN-2026-000002')
            ->assertJsonPath('journal.reversed_by', $ctx['admin']->id);

        $this->withHeaders($this->spaHeaders())
            ->getJson("/api/workspaces/{$workspace->id}/journals/{$reversalId}")
            ->assertOk()
            ->assertJsonPath('journal.reversal_of_id', $originalId)
            ->assertJsonPath('journal.original_journal.id', $originalId)
            ->assertJsonPath('journal.is_reversed', false);
    }

    public function test_invalid_reversal_operations_are_rejected(): void
    {
        $ctx = $this->createWorkspaceFixture();
        $workspace = $ctx['workspace'];

        // 1. Create a DRAFT journal
        $this->loginAs($ctx['owner']);
        $draftId = (string) $this->withHeaders($this->spaHeaders())
            ->postJson("/api/workspaces/{$workspace->id}/journals", [
                'journal_date' => '2026-12-18',
                'description' => 'Draft belum posting',
                'lines' => [
                    ['account_id' => $ctx['expenseAccount']->id, 'debit' => '50000', 'credit' => '0'],
                    ['account_id' => $ctx['cashAccount']->id, 'debit' => '0', 'credit' => '50000'],
                ],
            ])
            ->assertCreated()
            ->json('journal.id');

        // Cannot reverse DRAFT
        $this->withHeaders($this->spaHeaders())
            ->postJson("/api/workspaces/{$workspace->id}/journals/{$draftId}/reverse", [
                'reversal_date' => '2026-12-19',
                'reason' => 'Coba balikkan draft',
            ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['journal']);

        // 2. Post and reverse once
        $postedId = $this->createAndPostJournal(
            $workspace,
            $ctx['owner'],
            $ctx['expenseAccount'],
            $ctx['cashAccount'],
        );

        $reversalId = (string) $this->withHeaders($this->spaHeaders())
            ->postJson("/api/workspaces/{$workspace->id}/journals/{$postedId}/reverse", [
                'reversal_date' => '2026-12-19',
                'reason' => 'Pembalikan pertama',
            ])
            ->assertCreated()
            ->json('reversal_journal.id');

        // Cannot reverse an already reversed journal
        $this->withHeaders($this->spaHeaders())
            ->postJson("/api/workspaces/{$workspace->id}/journals/{$postedId}/reverse", [
                'reversal_date' => '2026-12-20',
                'reason' => 'Pembalikan kedua',
            ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['journal']);

        // Cannot reverse a reversal journal through the normal reversal endpoint
        $this->withHeaders($this->spaHeaders())
            ->postJson("/api/workspaces/{$workspace->id}/journals/{$reversalId}/reverse", [
                'reversal_date' => '2026-12-20',
                'reason' => 'Membalikkan jurnal pembalik',
            ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['journal']);

        // Non-existent journal UUID -> 404
        $missingId = (string) Str::uuid();
        $this->withHeaders($this->spaHeaders())
            ->postJson("/api/workspaces/{$workspace->id}/journals/{$missingId}/reverse", [
                'reversal_date' => '2026-12-20',
                'reason' => 'Jurnal tidak ada',
            ])
            ->assertNotFound();

        // Missing required reversal_date & reason -> 422
        $this->withHeaders($this->spaHeaders())
            ->postJson("/api/workspaces/{$workspace->id}/journals/{$postedId}/reverse", [])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['reversal_date', 'reason']);
    }

    public function test_reversal_respects_rbac_and_cross_workspace_isolation(): void
    {
        $ctx = $this->createWorkspaceFixture();
        $workspace = $ctx['workspace'];

        $postedForViewer = $this->createAndPostJournal(
            $workspace,
            $ctx['owner'],
            $ctx['expenseAccount'],
            $ctx['cashAccount'],
        );
        $postedForMember = $this->createAndPostJournal(
            $workspace,
            $ctx['owner'],
            $ctx['cashAccount'],
            $ctx['incomeAccount'],
        );

        // VIEWER cannot reverse
        $this->loginAs($ctx['viewer']);
        $this->withHeaders($this->spaHeaders())
            ->postJson("/api/workspaces/{$workspace->id}/journals/{$postedForViewer}/reverse", [
                'reversal_date' => '2026-12-19',
                'reason' => 'Percobaan viewer',
            ])
            ->assertForbidden();

        // MEMBER can reverse
        $this->loginAs($ctx['member']);
        $this->withHeaders($this->spaHeaders())
            ->postJson("/api/workspaces/{$workspace->id}/journals/{$postedForMember}/reverse", [
                'reversal_date' => '2026-12-19',
                'reason' => 'Koreksi oleh member',
            ])
            ->assertCreated();

        // Cross-workspace isolation
        $otherOwner = User::factory()->create();
        $otherWs = Workspace::query()->create([
            'name' => 'Workspace Asing',
            'type' => WorkspaceType::PERSONAL,
            'owner_id' => $otherOwner->id,
        ]);
        WorkspaceMember::query()->create([
            'workspace_id' => $otherWs->id,
            'user_id' => $otherOwner->id,
            'role' => WorkspaceRole::OWNER,
            'joined_at' => now(),
        ]);
        $otherCash = Account::query()->create([
            'workspace_id' => $otherWs->id,
            'code' => '1101',
            'name' => 'Kas Asing',
            'account_type' => AccountType::ASSET,
            'normal_balance' => AccountType::ASSET->expectedNormalBalance(),
            'is_active' => true,
        ]);
        $otherExp = Account::query()->create([
            'workspace_id' => $otherWs->id,
            'code' => '5101',
            'name' => 'Beban Asing',
            'account_type' => AccountType::EXPENSE,
            'normal_balance' => AccountType::EXPENSE->expectedNormalBalance(),
            'is_active' => true,
        ]);
        $foreignJournalId = $this->createAndPostJournal($otherWs, $otherOwner, $otherExp, $otherCash);

        $this->loginAs($ctx['owner']);

        $this->withHeaders($this->spaHeaders())
            ->postJson("/api/workspaces/{$otherWs->id}/journals/{$foreignJournalId}/reverse", [
                'reversal_date' => '2026-12-19',
                'reason' => 'Akses lintas workspace',
            ])
            ->assertForbidden();

        $this->withHeaders($this->spaHeaders())
            ->postJson("/api/workspaces/{$workspace->id}/journals/{$foreignJournalId}/reverse", [
                'reversal_date' => '2026-12-19',
                'reason' => 'ID jurnal workspace lain',
            ])
            ->assertNotFound();
    }

    public function test_reversal_idempotency_atomic_rollback_and_single_reversal_constraint(): void
    {
        $ctx = $this->createWorkspaceFixture();
        $workspace = $ctx['workspace'];

        $originalId = $this->createAndPostJournal(
            $workspace,
            $ctx['owner'],
            $ctx['expenseAccount'],
            $ctx['cashAccount'],
        );

        // Simulate closed period on reversal_date -> must roll back completely
        $toggleableGuard = new class implements AccountingPeriodGuard
        {
            public bool $allow = false;

            public function assertDateIsPostable(Workspace $workspace, CarbonInterface $journalDate): void
            {
                if (! $this->allow) {
                    throw ValidationException::withMessages([
                        'journal_date' => ['Periode akuntansi pada tanggal pembalikan sudah ditutup.'],
                    ]);
                }
            }
        };
        $this->app->instance(AccountingPeriodGuard::class, $toggleableGuard);

        $this->loginAs($ctx['owner']);
        $key = (string) Str::uuid();

        $this->withHeaders($this->spaHeaders(['Idempotency-Key' => $key]))
            ->postJson("/api/workspaces/{$workspace->id}/journals/{$originalId}/reverse", [
                'reversal_date' => '2026-12-19',
                'reason' => 'Koreksi tanggal tertutup',
            ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['journal_date']);

        // Rollback check: only 1 journal (original), sequence stays at 1, no reversal metadata
        $this->assertDatabaseCount('journal_entries', 1);
        $this->assertSame(
            1,
            JournalSequence::query()->where('workspace_id', $workspace->id)->where('year', 2026)->value('last_number'),
        );
        $original = JournalEntry::query()->findOrFail($originalId);
        $this->assertNull($original->reversed_at);
        $this->assertNull($original->reversed_by);

        // Allow period and retry with same Idempotency-Key
        $toggleableGuard->allow = true;

        $firstReverse = $this->withHeaders($this->spaHeaders(['Idempotency-Key' => $key]))
            ->postJson("/api/workspaces/{$workspace->id}/journals/{$originalId}/reverse", [
                'reversal_date' => '2026-12-19',
                'reason' => 'Koreksi tanggal tertutup',
            ]);

        $firstReverse->assertCreated()
            ->assertHeaderMissing('X-Idempotent-Replayed')
            ->assertJsonPath('reversal_journal.journal_number', 'JRN-2026-000002');

        // Replay with identical key and payload returns exact original result without duplicate reversal
        $replay = $this->withHeaders($this->spaHeaders(['Idempotency-Key' => $key]))
            ->postJson("/api/workspaces/{$workspace->id}/journals/{$originalId}/reverse", [
                'reversal_date' => '2026-12-19',
                'reason' => 'Koreksi tanggal tertutup',
            ]);

        $replay->assertCreated()
            ->assertHeader('X-Idempotent-Replayed', 'true')
            ->assertJsonPath('reversal_journal.id', $firstReverse->json('reversal_journal.id'))
            ->assertJsonPath('reversal_journal.journal_number', 'JRN-2026-000002');

        $this->assertDatabaseCount('journal_entries', 2);
        $this->assertSame(
            2,
            JournalSequence::query()->where('workspace_id', $workspace->id)->where('year', 2026)->value('last_number'),
        );

        // Same key with different reason returns 409 Conflict
        $this->withHeaders($this->spaHeaders(['Idempotency-Key' => $key]))
            ->postJson("/api/workspaces/{$workspace->id}/journals/{$originalId}/reverse", [
                'reversal_date' => '2026-12-19',
                'reason' => 'Alasan berbeda',
            ])
            ->assertStatus(409);

        // Database unique partial index blocks creating a second reversal journal for the same original
        $duplicateBlocked = false;
        try {
            JournalEntry::query()->create([
                'workspace_id' => $workspace->id,
                'journal_date' => '2026-12-19',
                'description' => 'Pembalikan ganda langsung DB',
                'status' => JournalStatus::DRAFT,
                'total_debit' => '125000.50',
                'total_credit' => '125000.50',
                'created_by' => $ctx['owner']->id,
                'reversal_of_id' => $originalId,
            ]);
        } catch (QueryException) {
            $duplicateBlocked = true;
        }
        $this->assertTrue($duplicateBlocked);

        // Original journal reversal metadata cannot be overwritten once set
        $original->refresh();
        $overwriteBlocked = false;
        try {
            $original->reversed_by = $ctx['admin']->id;
            $original->save();
        } catch (LogicException) {
            $overwriteBlocked = true;
        }
        $this->assertTrue($overwriteBlocked);
    }

    public function test_journal_lifecycle_audit_events_are_recorded_and_immutable(): void
    {
        $ctx = $this->createWorkspaceFixture();
        $workspace = $ctx['workspace'];

        // 1. Draft create -> update -> delete lifecycle
        $this->loginAs($ctx['member']);
        $draftId = (string) $this->withHeaders($this->spaHeaders())
            ->postJson("/api/workspaces/{$workspace->id}/journals", [
                'journal_date' => '2026-12-18',
                'description' => 'Draft sementara',
                'lines' => [
                    ['account_id' => $ctx['expenseAccount']->id, 'debit' => '10000', 'credit' => '0'],
                    ['account_id' => $ctx['cashAccount']->id, 'debit' => '0', 'credit' => '10000'],
                ],
            ])
            ->assertCreated()
            ->json('journal.id');

        $this->withHeaders($this->spaHeaders())
            ->putJson("/api/workspaces/{$workspace->id}/journals/{$draftId}", [
                'description' => 'Draft diubah',
            ])
            ->assertOk();

        $this->withHeaders($this->spaHeaders())
            ->deleteJson("/api/workspaces/{$workspace->id}/journals/{$draftId}")
            ->assertOk();

        $draftEvents = JournalAuditEvent::query()
            ->where('workspace_id', $workspace->id)
            ->where('journal_id', $draftId)
            ->orderBy('event_timestamp')
            ->get();

        $this->assertSame(
            [
                JournalAuditEventType::JOURNAL_CREATED,
                JournalAuditEventType::JOURNAL_UPDATED,
                JournalAuditEventType::JOURNAL_DELETED,
            ],
            $draftEvents->pluck('event_type')->all(),
        );
        $this->assertSame($ctx['member']->id, $draftEvents[0]->actor_id);
        $this->assertNotNull($draftEvents[0]->event_timestamp);

        // 2. Create -> Post (by owner) -> Reverse (by admin)
        $originalId = $this->createAndPostJournal(
            $workspace,
            $ctx['owner'],
            $ctx['expenseAccount'],
            $ctx['cashAccount'],
        );

        $this->loginAs($ctx['admin']);
        $reversalId = (string) $this->withHeaders($this->spaHeaders())
            ->postJson("/api/workspaces/{$workspace->id}/journals/{$originalId}/reverse", [
                'reversal_date' => '2026-12-19',
                'reason' => 'Audit trail verification',
            ])
            ->assertCreated()
            ->json('reversal_journal.id');

        $originalEvents = JournalAuditEvent::query()
            ->where('workspace_id', $workspace->id)
            ->where('journal_id', $originalId)
            ->orderBy('event_timestamp')
            ->get();

        $this->assertSame(
            [
                JournalAuditEventType::JOURNAL_CREATED,
                JournalAuditEventType::JOURNAL_POSTED,
                JournalAuditEventType::JOURNAL_REVERSED,
            ],
            $originalEvents->pluck('event_type')->all(),
        );
        $this->assertSame($ctx['owner']->id, $originalEvents[1]->actor_id);
        $this->assertSame($ctx['admin']->id, $originalEvents[2]->actor_id);
        $this->assertSame($reversalId, $originalEvents[2]->metadata['reversal_journal_id'] ?? null);
        $this->assertSame('Audit trail verification', $originalEvents[2]->metadata['reason'] ?? null);

        $reversalEvents = JournalAuditEvent::query()
            ->where('workspace_id', $workspace->id)
            ->where('journal_id', $reversalId)
            ->get();
        $this->assertCount(1, $reversalEvents);
        $this->assertSame(JournalAuditEventType::JOURNAL_POSTED, $reversalEvents[0]->event_type);
        $this->assertSame($originalId, $reversalEvents[0]->metadata['reversal_of_id'] ?? null);

        // Audit events are append-only (cannot be updated or deleted)
        $auditRecord = $originalEvents[0];

        $updateBlocked = false;
        try {
            $auditRecord->event_type = JournalAuditEventType::JOURNAL_DELETED;
            $auditRecord->save();
        } catch (LogicException) {
            $updateBlocked = true;
        }
        $this->assertTrue($updateBlocked);

        $deleteBlocked = false;
        try {
            $auditRecord->delete();
        } catch (LogicException) {
            $deleteBlocked = true;
        }
        $this->assertTrue($deleteBlocked);
    }
}

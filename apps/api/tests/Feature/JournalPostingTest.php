<?php

namespace Tests\Feature;

use App\Contracts\AccountingPeriodGuard;
use App\Enums\AccountType;
use App\Enums\JournalStatus;
use App\Enums\WorkspaceRole;
use App\Enums\WorkspaceType;
use App\Models\Account;
use App\Models\JournalEntry;
use App\Models\JournalEntryLine;
use App\Models\JournalSequence;
use App\Models\User;
use App\Models\Workspace;
use App\Models\WorkspaceMember;
use Carbon\CarbonInterface;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use LogicException;
use Tests\TestCase;

class JournalPostingTest extends TestCase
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
            'name' => 'Workspace Posting',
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
            'name' => 'Pendapatan Usaha',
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

    /**
     * @param  array<int, array{account: Account, debit: string, credit: string}>  $lines
     */
    private function createDraftEntry(
        Workspace $workspace,
        User $creator,
        array $lines,
        string $journalDate = '2026-12-18',
        string $totalDebit = '100000.00',
        string $totalCredit = '100000.00',
    ): JournalEntry {
        $entry = JournalEntry::query()->create([
            'workspace_id' => $workspace->id,
            'journal_number' => null,
            'journal_date' => $journalDate,
            'description' => 'Draft Uji Posting',
            'status' => JournalStatus::DRAFT,
            'total_debit' => $totalDebit,
            'total_credit' => $totalCredit,
            'created_by' => $creator->id,
        ]);

        foreach (array_values($lines) as $index => $line) {
            JournalEntryLine::query()->create([
                'journal_entry_id' => $entry->id,
                'account_id' => $line['account']->id,
                'debit' => $line['debit'],
                'credit' => $line['credit'],
                'line_number' => $index + 1,
            ]);
        }

        return $entry;
    }

    public function test_unauthenticated_request_to_post_endpoint_is_rejected(): void
    {
        $workspaceId = (string) Str::uuid();
        $journalId = (string) Str::uuid();

        $this->postJson("/api/workspaces/{$workspaceId}/journals/{$journalId}/post")
            ->assertUnauthorized();
    }

    public function test_balanced_draft_journal_posts_successfully_with_sequential_numbers_per_workspace_and_year(): void
    {
        $ctx = $this->createWorkspaceFixture();
        $workspace = $ctx['workspace'];

        $otherWs = Workspace::query()->create([
            'name' => 'Workspace Kedua',
            'type' => WorkspaceType::PERSONAL,
            'owner_id' => $ctx['owner']->id,
        ]);
        WorkspaceMember::query()->create([
            'workspace_id' => $otherWs->id,
            'user_id' => $ctx['owner']->id,
            'role' => WorkspaceRole::OWNER,
            'joined_at' => now(),
        ]);
        $otherCash = Account::query()->create([
            'workspace_id' => $otherWs->id,
            'code' => '1101',
            'name' => 'Kas Kedua',
            'account_type' => AccountType::ASSET,
            'normal_balance' => AccountType::ASSET->expectedNormalBalance(),
            'is_active' => true,
        ]);
        $otherExpense = Account::query()->create([
            'workspace_id' => $otherWs->id,
            'code' => '5101',
            'name' => 'Beban Kedua',
            'account_type' => AccountType::EXPENSE,
            'normal_balance' => AccountType::EXPENSE->expectedNormalBalance(),
            'is_active' => true,
        ]);

        // Create two 2026 drafts and one 2027 draft in Workspace 1, plus one 2026 draft in Workspace 2
        $draft1 = $this->createDraftEntry($workspace, $ctx['owner'], [
            ['account' => $ctx['expenseAccount'], 'debit' => '100000.25', 'credit' => '0.00'],
            ['account' => $ctx['cashAccount'], 'debit' => '0.00', 'credit' => '100000.25'],
        ], '2026-12-18', '100000.25', '100000.25');

        $draft2 = $this->createDraftEntry($workspace, $ctx['admin'], [
            ['account' => $ctx['cashAccount'], 'debit' => '250000.00', 'credit' => '0.00'],
            ['account' => $ctx['incomeAccount'], 'debit' => '0.00', 'credit' => '250000.00'],
        ], '2026-12-19', '250000.00', '250000.00');

        $draft2027 = $this->createDraftEntry($workspace, $ctx['member'], [
            ['account' => $ctx['expenseAccount'], 'debit' => '75000.00', 'credit' => '0.00'],
            ['account' => $ctx['cashAccount'], 'debit' => '0.00', 'credit' => '75000.00'],
        ], '2027-01-05', '75000.00', '75000.00');

        $otherDraft = $this->createDraftEntry($otherWs, $ctx['owner'], [
            ['account' => $otherExpense, 'debit' => '50000.00', 'credit' => '0.00'],
            ['account' => $otherCash, 'debit' => '0.00', 'credit' => '50000.00'],
        ], '2026-12-18', '50000.00', '50000.00');

        // OWNER posts draft1 -> JRN-2026-000001
        $this->loginAs($ctx['owner']);
        $res1 = $this->withHeaders($this->spaHeaders())
            ->postJson("/api/workspaces/{$workspace->id}/journals/{$draft1->id}/post");

        $res1->assertOk()
            ->assertJsonPath('message', 'Jurnal berhasil diposting.')
            ->assertJsonPath('journal.status', 'POSTED')
            ->assertJsonPath('journal.journal_number', 'JRN-2026-000001')
            ->assertJsonPath('journal.posted_by', $ctx['owner']->id)
            ->assertJsonPath('journal.total_debit', '100000.25')
            ->assertJsonPath('journal.total_credit', '100000.25');
        $this->assertNotNull($res1->json('journal.posted_at'));

        // ADMIN posts draft2 -> JRN-2026-000002
        $this->loginAs($ctx['admin']);
        $this->withHeaders($this->spaHeaders())
            ->postJson("/api/workspaces/{$workspace->id}/journals/{$draft2->id}/post")
            ->assertOk()
            ->assertJsonPath('journal.status', 'POSTED')
            ->assertJsonPath('journal.journal_number', 'JRN-2026-000002')
            ->assertJsonPath('journal.posted_by', $ctx['admin']->id);

        // MEMBER posts draft2027 -> sequence resets for 2027: JRN-2027-000001
        $this->loginAs($ctx['member']);
        $this->withHeaders($this->spaHeaders())
            ->postJson("/api/workspaces/{$workspace->id}/journals/{$draft2027->id}/post")
            ->assertOk()
            ->assertJsonPath('journal.status', 'POSTED')
            ->assertJsonPath('journal.journal_number', 'JRN-2027-000001')
            ->assertJsonPath('journal.posted_by', $ctx['member']->id);

        // Other workspace starts independently at JRN-2026-000001
        $this->loginAs($ctx['owner']);
        $this->withHeaders($this->spaHeaders())
            ->postJson("/api/workspaces/{$otherWs->id}/journals/{$otherDraft->id}/post")
            ->assertOk()
            ->assertJsonPath('journal.journal_number', 'JRN-2026-000001');
    }

    public function test_posting_rejects_unbalanced_zero_total_single_line_inactive_and_cross_workspace_accounts(): void
    {
        $ctx = $this->createWorkspaceFixture();
        $workspace = $ctx['workspace'];

        $otherWs = Workspace::query()->create([
            'name' => 'Workspace Asing',
            'type' => WorkspaceType::PERSONAL,
            'owner_id' => $ctx['owner']->id,
        ]);
        $foreignAccount = Account::query()->create([
            'workspace_id' => $otherWs->id,
            'code' => '1101',
            'name' => 'Kas Asing',
            'account_type' => AccountType::ASSET,
            'normal_balance' => AccountType::ASSET->expectedNormalBalance(),
            'is_active' => true,
        ]);

        // 1. Unbalanced draft
        $unbalanced = $this->createDraftEntry($workspace, $ctx['owner'], [
            ['account' => $ctx['expenseAccount'], 'debit' => '100000.00', 'credit' => '0.00'],
            ['account' => $ctx['cashAccount'], 'debit' => '0.00', 'credit' => '99999.99'],
        ], '2026-12-18', '100000.00', '99999.99');

        // 2. Zero-total draft (even if headers tampered)
        $zeroTotal = $this->createDraftEntry($workspace, $ctx['owner'], [
            ['account' => $ctx['expenseAccount'], 'debit' => '0.00', 'credit' => '0.00'],
            ['account' => $ctx['cashAccount'], 'debit' => '0.00', 'credit' => '0.00'],
        ], '2026-12-18', '0.00', '0.00');

        // 3. Fewer than 2 lines
        $singleLine = $this->createDraftEntry($workspace, $ctx['owner'], [
            ['account' => $ctx['expenseAccount'], 'debit' => '10000.00', 'credit' => '0.00'],
        ], '2026-12-18', '10000.00', '0.00');

        // 4. Draft whose account became inactive before posting
        $deactivatedAccount = Account::query()->create([
            'workspace_id' => $workspace->id,
            'code' => '5998',
            'name' => 'Beban Akan Nonaktif',
            'account_type' => AccountType::EXPENSE,
            'normal_balance' => AccountType::EXPENSE->expectedNormalBalance(),
            'is_active' => true,
        ]);
        $deactivatedLater = $this->createDraftEntry($workspace, $ctx['owner'], [
            ['account' => $deactivatedAccount, 'debit' => '50000.00', 'credit' => '0.00'],
            ['account' => $ctx['cashAccount'], 'debit' => '0.00', 'credit' => '50000.00'],
        ]);
        $deactivatedAccount->update(['is_active' => false]);

        // 5. Draft referencing cross-workspace account
        $crossWorkspaceAccountDraft = $this->createDraftEntry($workspace, $ctx['owner'], [
            ['account' => $foreignAccount, 'debit' => '50000.00', 'credit' => '0.00'],
            ['account' => $ctx['cashAccount'], 'debit' => '0.00', 'credit' => '50000.00'],
        ]);

        $this->loginAs($ctx['owner']);

        $this->withHeaders($this->spaHeaders())
            ->postJson("/api/workspaces/{$workspace->id}/journals/{$unbalanced->id}/post")
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['journal']);

        $this->withHeaders($this->spaHeaders())
            ->postJson("/api/workspaces/{$workspace->id}/journals/{$zeroTotal->id}/post")
            ->assertUnprocessable();

        $this->withHeaders($this->spaHeaders())
            ->postJson("/api/workspaces/{$workspace->id}/journals/{$singleLine->id}/post")
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['lines']);

        $this->withHeaders($this->spaHeaders())
            ->postJson("/api/workspaces/{$workspace->id}/journals/{$deactivatedLater->id}/post")
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['lines.0.account_id']);

        $this->withHeaders($this->spaHeaders())
            ->postJson("/api/workspaces/{$workspace->id}/journals/{$crossWorkspaceAccountDraft->id}/post")
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['lines.0.account_id']);

        // Failed postings must not create or advance any sequence numbers
        $this->assertSame(0, JournalSequence::query()->where('workspace_id', $workspace->id)->count());
        foreach ([$unbalanced, $zeroTotal, $singleLine, $deactivatedLater, $crossWorkspaceAccountDraft] as $entry) {
            $entry->refresh();
            $this->assertSame(JournalStatus::DRAFT, $entry->status);
            $this->assertNull($entry->journal_number);
            $this->assertNull($entry->posted_by);
            $this->assertNull($entry->posted_at);
        }
    }

    public function test_posted_journal_cannot_be_reposted_and_is_strictly_immutable(): void
    {
        $ctx = $this->createWorkspaceFixture();
        $workspace = $ctx['workspace'];

        $draft = $this->createDraftEntry($workspace, $ctx['owner'], [
            ['account' => $ctx['expenseAccount'], 'debit' => '100000.00', 'credit' => '0.00'],
            ['account' => $ctx['cashAccount'], 'debit' => '0.00', 'credit' => '100000.00'],
        ]);

        $this->loginAs($ctx['owner']);

        $this->withHeaders($this->spaHeaders())
            ->postJson("/api/workspaces/{$workspace->id}/journals/{$draft->id}/post")
            ->assertOk()
            ->assertJsonPath('journal.journal_number', 'JRN-2026-000001');

        // Re-posting without matching idempotency key is rejected
        $this->withHeaders($this->spaHeaders())
            ->postJson("/api/workspaces/{$workspace->id}/journals/{$draft->id}/post")
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['journal']);

        // Re-posting with a new idempotency key is also rejected and does not advance sequence
        $this->withHeaders($this->spaHeaders(['Idempotency-Key' => 'new-key-after-post']))
            ->postJson("/api/workspaces/{$workspace->id}/journals/{$draft->id}/post")
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['journal']);

        $this->assertSame(
            1,
            JournalSequence::query()->where('workspace_id', $workspace->id)->where('year', 2026)->value('last_number'),
        );

        // API edit & delete endpoints reject POSTED journal
        $this->withHeaders($this->spaHeaders())
            ->putJson("/api/workspaces/{$workspace->id}/journals/{$draft->id}", [
                'description' => 'Diubah setelah posting',
                'journal_date' => '2026-12-25',
            ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['journal']);

        $this->withHeaders($this->spaHeaders())
            ->deleteJson("/api/workspaces/{$workspace->id}/journals/{$draft->id}")
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['journal']);

        // Eloquent model-level immutability prevents changing header, journal_number, lines, or deleting
        $posted = JournalEntry::query()->findOrFail($draft->id);

        $entryUpdateBlocked = false;
        try {
            $posted->journal_number = 'JRN-TAMPERED';
            $posted->save();
        } catch (LogicException) {
            $entryUpdateBlocked = true;
        }
        $this->assertTrue($entryUpdateBlocked);

        $entryDeleteBlocked = false;
        try {
            $posted->delete();
        } catch (LogicException) {
            $entryDeleteBlocked = true;
        }
        $this->assertTrue($entryDeleteBlocked);

        $line = $posted->lines()->firstOrFail();

        $lineUpdateBlocked = false;
        try {
            $line->debit = '999.00';
            $line->save();
        } catch (LogicException) {
            $lineUpdateBlocked = true;
        }
        $this->assertTrue($lineUpdateBlocked);

        $lineDeleteBlocked = false;
        try {
            $line->delete();
        } catch (LogicException) {
            $lineDeleteBlocked = true;
        }
        $this->assertTrue($lineDeleteBlocked);

        $lineCreateBlocked = false;
        try {
            JournalEntryLine::query()->create([
                'journal_entry_id' => $posted->id,
                'account_id' => $ctx['incomeAccount']->id,
                'debit' => '0.00',
                'credit' => '100.00',
                'line_number' => 3,
            ]);
        } catch (LogicException) {
            $lineCreateBlocked = true;
        }
        $this->assertTrue($lineCreateBlocked);
    }

    public function test_idempotency_key_replays_original_response_and_detects_conflicts(): void
    {
        $ctx = $this->createWorkspaceFixture();
        $workspace = $ctx['workspace'];

        $draftA = $this->createDraftEntry($workspace, $ctx['owner'], [
            ['account' => $ctx['expenseAccount'], 'debit' => '100000.00', 'credit' => '0.00'],
            ['account' => $ctx['cashAccount'], 'debit' => '0.00', 'credit' => '100000.00'],
        ]);

        $draftB = $this->createDraftEntry($workspace, $ctx['owner'], [
            ['account' => $ctx['expenseAccount'], 'debit' => '200000.00', 'credit' => '0.00'],
            ['account' => $ctx['cashAccount'], 'debit' => '0.00', 'credit' => '200000.00'],
        ]);

        $this->loginAs($ctx['owner']);
        $key = (string) Str::uuid();

        // First request succeeds and assigns JRN-2026-000001
        $firstResponse = $this->withHeaders($this->spaHeaders(['Idempotency-Key' => $key]))
            ->postJson("/api/workspaces/{$workspace->id}/journals/{$draftA->id}/post");

        $firstResponse->assertOk()
            ->assertHeaderMissing('X-Idempotent-Replayed')
            ->assertJsonPath('journal.journal_number', 'JRN-2026-000001');

        // Repeated request with same key and same journal replays original response without incrementing sequence
        $replayResponse = $this->withHeaders($this->spaHeaders(['Idempotency-Key' => $key]))
            ->postJson("/api/workspaces/{$workspace->id}/journals/{$draftA->id}/post");

        $replayResponse->assertOk()
            ->assertHeader('X-Idempotent-Replayed', 'true')
            ->assertJsonPath('journal.id', $draftA->id)
            ->assertJsonPath('journal.journal_number', 'JRN-2026-000001')
            ->assertJsonPath('journal.posted_at', $firstResponse->json('journal.posted_at'));

        $this->assertSame(
            1,
            JournalSequence::query()->where('workspace_id', $workspace->id)->where('year', 2026)->value('last_number'),
        );

        // Same key used for a different journal returns 409 Conflict
        $this->withHeaders($this->spaHeaders(['Idempotency-Key' => $key]))
            ->postJson("/api/workspaces/{$workspace->id}/journals/{$draftB->id}/post")
            ->assertStatus(409);

        // Same key used with a different request payload on draftA returns 409 Conflict
        $this->withHeaders($this->spaHeaders(['Idempotency-Key' => $key]))
            ->postJson("/api/workspaces/{$workspace->id}/journals/{$draftA->id}/post", ['extra' => 'changed'])
            ->assertStatus(409);

        // DraftB remains unposted
        $this->assertSame(JournalStatus::DRAFT, $draftB->fresh()->status);

        // Another user using the same key in the same workspace is scoped separately
        $this->loginAs($ctx['admin']);
        $this->withHeaders($this->spaHeaders(['Idempotency-Key' => $key]))
            ->postJson("/api/workspaces/{$workspace->id}/journals/{$draftB->id}/post")
            ->assertOk()
            ->assertJsonPath('journal.journal_number', 'JRN-2026-000002');
    }

    public function test_failed_posting_rolls_back_atomically_including_period_guard_and_idempotency(): void
    {
        $ctx = $this->createWorkspaceFixture();
        $workspace = $ctx['workspace'];

        $draft = $this->createDraftEntry($workspace, $ctx['owner'], [
            ['account' => $ctx['expenseAccount'], 'debit' => '50000.00', 'credit' => '0.00'],
            ['account' => $ctx['cashAccount'], 'debit' => '0.00', 'credit' => '50000.00'],
        ], '2026-11-15', '50000.00', '50000.00');

        // Simulate Phase 10 closed period guard rejecting the posting date
        $toggleableGuard = new class implements AccountingPeriodGuard
        {
            public bool $allow = false;

            public function assertDateIsPostable(Workspace $workspace, CarbonInterface $journalDate): void
            {
                if (! $this->allow) {
                    throw ValidationException::withMessages([
                        'journal_date' => ['Periode akuntansi untuk tanggal ini telah ditutup.'],
                    ]);
                }
            }
        };
        $this->app->instance(AccountingPeriodGuard::class, $toggleableGuard);

        $this->loginAs($ctx['owner']);
        $retryKey = (string) Str::uuid();

        $this->withHeaders($this->spaHeaders(['Idempotency-Key' => $retryKey]))
            ->postJson("/api/workspaces/{$workspace->id}/journals/{$draft->id}/post")
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['journal_date']);

        // Everything rolled back: draft unchanged, sequence not created, idempotency key not poisoned
        $draft->refresh();
        $this->assertSame(JournalStatus::DRAFT, $draft->status);
        $this->assertNull($draft->journal_number);
        $this->assertDatabaseCount('journal_sequences', 0);
        $this->assertDatabaseCount('idempotency_keys', 0);

        // Once period guard allows posting again, same idempotency key can be used cleanly
        $toggleableGuard->allow = true;

        $this->withHeaders($this->spaHeaders(['Idempotency-Key' => $retryKey]))
            ->postJson("/api/workspaces/{$workspace->id}/journals/{$draft->id}/post")
            ->assertOk()
            ->assertJsonPath('journal.status', 'POSTED')
            ->assertJsonPath('journal.journal_number', 'JRN-2026-000001');
    }

    public function test_rbac_and_cross_workspace_isolation_for_journal_posting(): void
    {
        $ctx = $this->createWorkspaceFixture();
        $workspace = $ctx['workspace'];

        $draftForViewer = $this->createDraftEntry($workspace, $ctx['owner'], [
            ['account' => $ctx['expenseAccount'], 'debit' => '10000.00', 'credit' => '0.00'],
            ['account' => $ctx['cashAccount'], 'debit' => '0.00', 'credit' => '10000.00'],
        ]);

        // VIEWER cannot post
        $this->loginAs($ctx['viewer']);
        $this->withHeaders($this->spaHeaders())
            ->postJson("/api/workspaces/{$workspace->id}/journals/{$draftForViewer->id}/post")
            ->assertForbidden();

        $this->assertSame(JournalStatus::DRAFT, $draftForViewer->fresh()->status);

        // Another workspace isolation
        $otherOwner = User::factory()->create();
        $otherWs = Workspace::query()->create([
            'name' => 'Workspace Luar',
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
            'name' => 'Kas Luar',
            'account_type' => AccountType::ASSET,
            'normal_balance' => AccountType::ASSET->expectedNormalBalance(),
            'is_active' => true,
        ]);
        $otherExp = Account::query()->create([
            'workspace_id' => $otherWs->id,
            'code' => '5101',
            'name' => 'Beban Luar',
            'account_type' => AccountType::EXPENSE,
            'normal_balance' => AccountType::EXPENSE->expectedNormalBalance(),
            'is_active' => true,
        ]);
        $otherDraft = $this->createDraftEntry($otherWs, $otherOwner, [
            ['account' => $otherExp, 'debit' => '25000.00', 'credit' => '0.00'],
            ['account' => $otherCash, 'debit' => '0.00', 'credit' => '25000.00'],
        ]);

        $this->loginAs($ctx['owner']);

        // Posting on foreign workspace URL -> 403
        $this->withHeaders($this->spaHeaders())
            ->postJson("/api/workspaces/{$otherWs->id}/journals/{$otherDraft->id}/post")
            ->assertForbidden();

        // Posting foreign journal on own workspace URL -> 404
        $this->withHeaders($this->spaHeaders())
            ->postJson("/api/workspaces/{$workspace->id}/journals/{$otherDraft->id}/post")
            ->assertNotFound();
    }
}

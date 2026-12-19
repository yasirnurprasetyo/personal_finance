<?php

namespace Tests\Feature;

use App\Enums\AccountType;
use App\Enums\JournalStatus;
use App\Enums\WorkspaceRole;
use App\Enums\WorkspaceType;
use App\Models\Account;
use App\Models\JournalEntry;
use App\Models\JournalEntryLine;
use App\Models\User;
use App\Models\Workspace;
use App\Models\WorkspaceMember;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Str;
use Tests\TestCase;

class JournalDraftTest extends TestCase
{
    use RefreshDatabase;

    /**
     * @return array<string, string>
     */
    private function spaHeaders(): array
    {
        return [
            'Origin' => 'http://localhost:3000',
            'Referer' => 'http://localhost:3000',
        ];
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
     *     incomeAccount: Account,
     *     inactiveAccount: Account
     * }
     */
    private function createWorkspaceFixture(): array
    {
        $owner = User::factory()->create();
        $admin = User::factory()->create();
        $member = User::factory()->create();
        $viewer = User::factory()->create();

        $workspace = Workspace::query()->create([
            'name' => 'Workspace Jurnal',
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
            'name' => 'Beban Listrik',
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

        $inactiveAccount = Account::query()->create([
            'workspace_id' => $workspace->id,
            'code' => '5999',
            'name' => 'Beban Nonaktif',
            'account_type' => AccountType::EXPENSE,
            'normal_balance' => AccountType::EXPENSE->expectedNormalBalance(),
            'is_active' => false,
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
            'inactiveAccount',
        );
    }

    public function test_unauthenticated_requests_to_journal_endpoints_are_rejected(): void
    {
        $workspaceId = (string) Str::uuid();
        $journalId = (string) Str::uuid();

        $this->getJson("/api/workspaces/{$workspaceId}/journals")->assertUnauthorized();
        $this->postJson("/api/workspaces/{$workspaceId}/journals", [])->assertUnauthorized();
        $this->getJson("/api/workspaces/{$workspaceId}/journals/{$journalId}")->assertUnauthorized();
        $this->putJson("/api/workspaces/{$workspaceId}/journals/{$journalId}", [])->assertUnauthorized();
        $this->deleteJson("/api/workspaces/{$workspaceId}/journals/{$journalId}")->assertUnauthorized();
    }

    public function test_authorized_roles_can_create_view_update_and_delete_draft_journals(): void
    {
        $ctx = $this->createWorkspaceFixture();
        $workspaceId = $ctx['workspace']->id;

        foreach ([$ctx['owner'], $ctx['admin'], $ctx['member']] as $index => $actor) {
            $this->loginAs($actor);

            // Create draft journal (and verify client-sent totals are ignored)
            $createResponse = $this->withHeaders($this->spaHeaders())
                ->postJson("/api/workspaces/{$workspaceId}/journals", [
                    'journal_date' => '2026-12-18',
                    'description' => 'Pembayaran tagihan listrik '.$index,
                    'reference_number' => 'REF-00'.$index,
                    'total_debit' => '9999999.00',
                    'total_credit' => '1.00',
                    'lines' => [
                        [
                            'account_id' => $ctx['expenseAccount']->id,
                            'description' => 'Biaya listrik',
                            'debit' => '250000.50',
                            'credit' => '0',
                        ],
                        [
                            'account_id' => $ctx['cashAccount']->id,
                            'description' => 'Keluar dari kas',
                            'debit' => 0,
                            'credit' => '250000.50',
                        ],
                    ],
                ]);

            $createResponse->assertCreated()
                ->assertJsonPath('message', 'Draft jurnal berhasil dibuat.')
                ->assertJsonPath('journal.status', 'DRAFT')
                ->assertJsonPath('journal.journal_number', null)
                ->assertJsonPath('journal.posted_by', null)
                ->assertJsonPath('journal.posted_at', null)
                ->assertJsonPath('journal.created_by', $actor->id)
                ->assertJsonPath('journal.total_debit', '250000.50')
                ->assertJsonPath('journal.total_credit', '250000.50')
                ->assertJsonPath('journal.is_balanced', true)
                ->assertJsonPath('journal.lines_count', 2)
                ->assertJsonPath('journal.lines.0.line_number', 1)
                ->assertJsonPath('journal.lines.0.account.code', '5101')
                ->assertJsonPath('journal.lines.1.line_number', 2)
                ->assertJsonPath('journal.lines.1.account.code', '1101');

            $journalId = (string) $createResponse->json('journal.id');
            $this->assertTrue(Str::isUuid($journalId));

            // Detail endpoint returns lines in order
            $this->withHeaders($this->spaHeaders())
                ->getJson("/api/workspaces/{$workspaceId}/journals/{$journalId}")
                ->assertOk()
                ->assertJsonPath('journal.id', $journalId)
                ->assertJsonCount(2, 'journal.lines')
                ->assertJsonPath('journal.lines.0.debit', '250000.50')
                ->assertJsonPath('journal.lines.1.credit', '250000.50');

            // Update draft (including replacing lines with unbalanced temporary draft)
            $updateResponse = $this->withHeaders($this->spaHeaders())
                ->putJson("/api/workspaces/{$workspaceId}/journals/{$journalId}", [
                    'journal_date' => '2026-12-19',
                    'description' => 'Revisi draft '.$index,
                    'reference_number' => null,
                    'lines' => [
                        [
                            'account_id' => $ctx['expenseAccount']->id,
                            'description' => 'Baris 1',
                            'debit' => '100000.00',
                            'credit' => '0.00',
                        ],
                        [
                            'account_id' => $ctx['cashAccount']->id,
                            'description' => 'Baris 2',
                            'debit' => '0.00',
                            'credit' => '75000.00',
                        ],
                        [
                            'account_id' => $ctx['incomeAccount']->id,
                            'description' => 'Baris 3',
                            'debit' => '0.00',
                            'credit' => '50000.00',
                        ],
                    ],
                ]);

            $updateResponse->assertOk()
                ->assertJsonPath('message', 'Draft jurnal berhasil diperbarui.')
                ->assertJsonPath('journal.journal_date', '2026-12-19')
                ->assertJsonPath('journal.description', 'Revisi draft '.$index)
                ->assertJsonPath('journal.reference_number', null)
                ->assertJsonPath('journal.total_debit', '100000.00')
                ->assertJsonPath('journal.total_credit', '125000.00')
                ->assertJsonPath('journal.is_balanced', false)
                ->assertJsonCount(3, 'journal.lines')
                ->assertJsonPath('journal.lines.2.line_number', 3);

            // Account used in a journal line cannot be deleted
            $this->assertDatabaseHas('journal_entry_lines', [
                'journal_entry_id' => $journalId,
                'account_id' => $ctx['incomeAccount']->id,
            ]);

            // Delete draft
            $this->withHeaders($this->spaHeaders())
                ->deleteJson("/api/workspaces/{$workspaceId}/journals/{$journalId}")
                ->assertOk()
                ->assertJsonPath('message', 'Draft jurnal berhasil dihapus.');

            $this->assertDatabaseMissing('journal_entries', ['id' => $journalId]);
            $this->assertDatabaseMissing('journal_entry_lines', ['journal_entry_id' => $journalId]);
            $this->assertDatabaseHas('accounts', ['id' => $ctx['cashAccount']->id]);
        }
    }

    public function test_viewer_is_read_only_for_journals(): void
    {
        $ctx = $this->createWorkspaceFixture();
        $workspaceId = $ctx['workspace']->id;

        $journal = JournalEntry::query()->create([
            'workspace_id' => $workspaceId,
            'journal_date' => '2026-12-18',
            'description' => 'Draft oleh owner',
            'status' => JournalStatus::DRAFT,
            'total_debit' => '50000.00',
            'total_credit' => '50000.00',
            'created_by' => $ctx['owner']->id,
        ]);
        JournalEntryLine::query()->create([
            'journal_entry_id' => $journal->id,
            'account_id' => $ctx['expenseAccount']->id,
            'debit' => '50000.00',
            'credit' => '0.00',
            'line_number' => 1,
        ]);
        JournalEntryLine::query()->create([
            'journal_entry_id' => $journal->id,
            'account_id' => $ctx['cashAccount']->id,
            'debit' => '0.00',
            'credit' => '50000.00',
            'line_number' => 2,
        ]);

        $this->loginAs($ctx['viewer']);

        $this->withHeaders($this->spaHeaders())
            ->getJson("/api/workspaces/{$workspaceId}/journals")
            ->assertOk()
            ->assertJsonCount(1, 'journals');

        $this->withHeaders($this->spaHeaders())
            ->getJson("/api/workspaces/{$workspaceId}/journals/{$journal->id}")
            ->assertOk()
            ->assertJsonCount(2, 'journal.lines');

        $this->withHeaders($this->spaHeaders())
            ->postJson("/api/workspaces/{$workspaceId}/journals", [
                'journal_date' => '2026-12-18',
                'description' => 'Ilegal',
                'lines' => [
                    ['account_id' => $ctx['expenseAccount']->id, 'debit' => '1000', 'credit' => '0'],
                    ['account_id' => $ctx['cashAccount']->id, 'debit' => '0', 'credit' => '1000'],
                ],
            ])
            ->assertForbidden();

        $this->withHeaders($this->spaHeaders())
            ->putJson("/api/workspaces/{$workspaceId}/journals/{$journal->id}", [
                'description' => 'Ilegal',
            ])
            ->assertForbidden();

        $this->withHeaders($this->spaHeaders())
            ->deleteJson("/api/workspaces/{$workspaceId}/journals/{$journal->id}")
            ->assertForbidden();
    }

    public function test_journal_validates_minimum_two_lines_and_line_amounts(): void
    {
        $ctx = $this->createWorkspaceFixture();
        $workspaceId = $ctx['workspace']->id;
        $this->loginAs($ctx['owner']);

        // Missing lines
        $this->withHeaders($this->spaHeaders())
            ->postJson("/api/workspaces/{$workspaceId}/journals", [
                'journal_date' => '2026-12-18',
                'description' => 'Tanpa baris',
            ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['lines']);

        // Empty lines
        $this->withHeaders($this->spaHeaders())
            ->postJson("/api/workspaces/{$workspaceId}/journals", [
                'journal_date' => '2026-12-18',
                'description' => 'Baris kosong',
                'lines' => [],
            ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['lines']);

        // Single line (< 2)
        $this->withHeaders($this->spaHeaders())
            ->postJson("/api/workspaces/{$workspaceId}/journals", [
                'journal_date' => '2026-12-18',
                'description' => 'Hanya satu baris',
                'lines' => [
                    ['account_id' => $ctx['cashAccount']->id, 'debit' => '1000', 'credit' => '0'],
                ],
            ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['lines']);

        // Negative amount
        $this->withHeaders($this->spaHeaders())
            ->postJson("/api/workspaces/{$workspaceId}/journals", [
                'journal_date' => '2026-12-18',
                'description' => 'Nominal negatif',
                'lines' => [
                    ['account_id' => $ctx['expenseAccount']->id, 'debit' => '-100.00', 'credit' => '0'],
                    ['account_id' => $ctx['cashAccount']->id, 'debit' => '0', 'credit' => '100.00'],
                ],
            ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['lines.0.debit']);

        // Both debit and credit > 0 on same line
        $this->withHeaders($this->spaHeaders())
            ->postJson("/api/workspaces/{$workspaceId}/journals", [
                'journal_date' => '2026-12-18',
                'description' => 'Dua sisi terisi',
                'lines' => [
                    ['account_id' => $ctx['expenseAccount']->id, 'debit' => '100.00', 'credit' => '50.00'],
                    ['account_id' => $ctx['cashAccount']->id, 'debit' => '0', 'credit' => '50.00'],
                ],
            ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['lines.0']);

        // Both debit and credit equal zero on same line
        $this->withHeaders($this->spaHeaders())
            ->postJson("/api/workspaces/{$workspaceId}/journals", [
                'journal_date' => '2026-12-18',
                'description' => 'Baris bernilai nol',
                'lines' => [
                    ['account_id' => $ctx['expenseAccount']->id, 'debit' => '0.00', 'credit' => '0.00'],
                    ['account_id' => $ctx['cashAccount']->id, 'debit' => '0', 'credit' => '50.00'],
                ],
            ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['lines.0']);

        // More than 2 decimal places rejected
        $this->withHeaders($this->spaHeaders())
            ->postJson("/api/workspaces/{$workspaceId}/journals", [
                'journal_date' => '2026-12-18',
                'description' => 'Presisi berlebih',
                'lines' => [
                    ['account_id' => $ctx['expenseAccount']->id, 'debit' => '100.123', 'credit' => '0'],
                    ['account_id' => $ctx['cashAccount']->id, 'debit' => '0', 'credit' => '100.12'],
                ],
            ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['lines.0.debit']);
    }

    public function test_journal_validates_account_existence_active_status_and_workspace_ownership(): void
    {
        $ctx = $this->createWorkspaceFixture();
        $workspaceId = $ctx['workspace']->id;

        $otherWs = Workspace::query()->create([
            'name' => 'Workspace Lain',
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

        $this->loginAs($ctx['owner']);

        // Non-existent account UUID
        $this->withHeaders($this->spaHeaders())
            ->postJson("/api/workspaces/{$workspaceId}/journals", [
                'journal_date' => '2026-12-18',
                'description' => 'Akun tidak ada',
                'lines' => [
                    ['account_id' => (string) Str::uuid(), 'debit' => '1000', 'credit' => '0'],
                    ['account_id' => $ctx['cashAccount']->id, 'debit' => '0', 'credit' => '1000'],
                ],
            ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['lines.0.account_id']);

        // Inactive account
        $this->withHeaders($this->spaHeaders())
            ->postJson("/api/workspaces/{$workspaceId}/journals", [
                'journal_date' => '2026-12-18',
                'description' => 'Akun nonaktif',
                'lines' => [
                    ['account_id' => $ctx['inactiveAccount']->id, 'debit' => '1000', 'credit' => '0'],
                    ['account_id' => $ctx['cashAccount']->id, 'debit' => '0', 'credit' => '1000'],
                ],
            ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['lines.0.account_id']);

        // Foreign workspace account
        $this->withHeaders($this->spaHeaders())
            ->postJson("/api/workspaces/{$workspaceId}/journals", [
                'journal_date' => '2026-12-18',
                'description' => 'Akun workspace lain',
                'lines' => [
                    ['account_id' => $foreignAccount->id, 'debit' => '1000', 'credit' => '0'],
                    ['account_id' => $ctx['cashAccount']->id, 'debit' => '0', 'credit' => '1000'],
                ],
            ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['lines.0.account_id']);
    }

    public function test_client_cannot_set_protected_lifecycle_fields(): void
    {
        $ctx = $this->createWorkspaceFixture();
        $workspaceId = $ctx['workspace']->id;
        $this->loginAs($ctx['owner']);

        $this->withHeaders($this->spaHeaders())
            ->postJson("/api/workspaces/{$workspaceId}/journals", [
                'journal_date' => '2026-12-18',
                'description' => 'Manipulasi status',
                'status' => 'POSTED',
                'journal_number' => 'JRN-999',
                'posted_by' => $ctx['owner']->id,
                'posted_at' => '2026-12-18T10:00:00Z',
                'workspace_id' => (string) Str::uuid(),
                'created_by' => (string) Str::uuid(),
                'lines' => [
                    ['account_id' => $ctx['expenseAccount']->id, 'debit' => '1000', 'credit' => '0'],
                    ['account_id' => $ctx['cashAccount']->id, 'debit' => '0', 'credit' => '1000'],
                ],
            ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors([
                'status',
                'journal_number',
                'posted_by',
                'posted_at',
                'workspace_id',
                'created_by',
            ]);
    }

    public function test_decimal_precision_without_floating_point_drift(): void
    {
        $ctx = $this->createWorkspaceFixture();
        $workspaceId = $ctx['workspace']->id;
        $this->loginAs($ctx['owner']);

        $response = $this->withHeaders($this->spaHeaders())
            ->postJson("/api/workspaces/{$workspaceId}/journals", [
                'journal_date' => '2026-12-18',
                'description' => 'Uji presisi desimal',
                'lines' => [
                    [
                        'account_id' => $ctx['expenseAccount']->id,
                        'debit' => '12345678901234.56',
                        'credit' => '0',
                    ],
                    [
                        'account_id' => $ctx['expenseAccount']->id,
                        'debit' => '0.44',
                        'credit' => '0',
                    ],
                    [
                        'account_id' => $ctx['cashAccount']->id,
                        'debit' => '0',
                        'credit' => '12345678901235.00',
                    ],
                ],
            ]);

        $response->assertCreated()
            ->assertJsonPath('journal.total_debit', '12345678901235.00')
            ->assertJsonPath('journal.total_credit', '12345678901235.00')
            ->assertJsonPath('journal.is_balanced', true);

        // Classic binary float trap: 0.10 + 0.20 must be exact 0.30
        $floatTrapResponse = $this->withHeaders($this->spaHeaders())
            ->postJson("/api/workspaces/{$workspaceId}/journals", [
                'journal_date' => '2026-12-18',
                'description' => 'Uji 0.10 + 0.20',
                'lines' => [
                    ['account_id' => $ctx['expenseAccount']->id, 'debit' => '0.10', 'credit' => '0'],
                    ['account_id' => $ctx['expenseAccount']->id, 'debit' => '0.20', 'credit' => '0'],
                    ['account_id' => $ctx['cashAccount']->id, 'debit' => '0', 'credit' => '0.30'],
                ],
            ]);

        $floatTrapResponse->assertCreated()
            ->assertJsonPath('journal.total_debit', '0.30')
            ->assertJsonPath('journal.total_credit', '0.30')
            ->assertJsonPath('journal.is_balanced', true);
    }

    public function test_posted_journal_cannot_be_updated_or_deleted(): void
    {
        $ctx = $this->createWorkspaceFixture();
        $workspaceId = $ctx['workspace']->id;

        $postedJournal = JournalEntry::query()->create([
            'workspace_id' => $workspaceId,
            'journal_number' => null,
            'journal_date' => '2026-12-18',
            'description' => 'Jurnal sudah diposting',
            'status' => JournalStatus::DRAFT,
            'total_debit' => '150000.00',
            'total_credit' => '150000.00',
            'created_by' => $ctx['owner']->id,
        ]);

        JournalEntryLine::query()->create([
            'journal_entry_id' => $postedJournal->id,
            'account_id' => $ctx['expenseAccount']->id,
            'debit' => '150000.00',
            'credit' => '0.00',
            'line_number' => 1,
        ]);
        JournalEntryLine::query()->create([
            'journal_entry_id' => $postedJournal->id,
            'account_id' => $ctx['cashAccount']->id,
            'debit' => '0.00',
            'credit' => '150000.00',
            'line_number' => 2,
        ]);

        $postedJournal->update([
            'journal_number' => 'JRN-2026-000001',
            'status' => JournalStatus::POSTED,
            'posted_by' => $ctx['owner']->id,
            'posted_at' => now(),
        ]);

        $this->loginAs($ctx['owner']);

        $this->withHeaders($this->spaHeaders())
            ->putJson("/api/workspaces/{$workspaceId}/journals/{$postedJournal->id}", [
                'description' => 'Coba ubah posted',
            ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['journal']);

        $this->withHeaders($this->spaHeaders())
            ->deleteJson("/api/workspaces/{$workspaceId}/journals/{$postedJournal->id}")
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['journal']);

        $this->assertDatabaseHas('journal_entries', [
            'id' => $postedJournal->id,
            'status' => 'POSTED',
            'description' => 'Jurnal sudah diposting',
        ]);
    }

    public function test_journal_list_search_filters_sorting_and_pagination(): void
    {
        $ctx = $this->createWorkspaceFixture();
        $workspaceId = $ctx['workspace']->id;

        JournalEntry::query()->create([
            'workspace_id' => $workspaceId,
            'journal_date' => '2026-12-01',
            'description' => 'Belanja Perlengkapan',
            'reference_number' => 'INV-100',
            'status' => JournalStatus::DRAFT,
            'total_debit' => '100000.00',
            'total_credit' => '100000.00',
            'created_by' => $ctx['owner']->id,
        ]);

        JournalEntry::query()->create([
            'workspace_id' => $workspaceId,
            'journal_number' => 'JRN-202612-0001',
            'journal_date' => '2026-12-10',
            'description' => 'Penerimaan Konsultasi',
            'reference_number' => 'RCV-200',
            'status' => JournalStatus::POSTED,
            'total_debit' => '500000.00',
            'total_credit' => '500000.00',
            'created_by' => $ctx['owner']->id,
            'posted_by' => $ctx['owner']->id,
            'posted_at' => now(),
        ]);

        JournalEntry::query()->create([
            'workspace_id' => $workspaceId,
            'journal_date' => '2026-12-15',
            'description' => 'Tagihan Internet Kantor',
            'reference_number' => 'INV-300',
            'status' => JournalStatus::DRAFT,
            'total_debit' => '250000.00',
            'total_credit' => '250000.00',
            'created_by' => $ctx['member']->id,
        ]);

        $this->loginAs($ctx['viewer']);

        // Search by description
        $this->withHeaders($this->spaHeaders())
            ->getJson("/api/workspaces/{$workspaceId}/journals?search=internet")
            ->assertOk()
            ->assertJsonCount(1, 'journals')
            ->assertJsonPath('journals.0.reference_number', 'INV-300');

        // Search by reference_number
        $this->withHeaders($this->spaHeaders())
            ->getJson("/api/workspaces/{$workspaceId}/journals?search=RCV-200")
            ->assertOk()
            ->assertJsonCount(1, 'journals')
            ->assertJsonPath('journals.0.status', 'POSTED');

        // Filter by status and date range
        $this->withHeaders($this->spaHeaders())
            ->getJson("/api/workspaces/{$workspaceId}/journals?status=DRAFT&date_from=2026-12-05&date_to=2026-12-20")
            ->assertOk()
            ->assertJsonCount(1, 'journals')
            ->assertJsonPath('journals.0.reference_number', 'INV-300');

        // Sort ascending by journal_date + pagination
        $this->withHeaders($this->spaHeaders())
            ->getJson("/api/workspaces/{$workspaceId}/journals?sort_by=journal_date&sort_direction=asc&per_page=2&page=1")
            ->assertOk()
            ->assertJsonCount(2, 'journals')
            ->assertJsonPath('journals.0.journal_date', '2026-12-01')
            ->assertJsonPath('journals.1.journal_date', '2026-12-10')
            ->assertJsonPath('meta.total', 3);
    }

    public function test_journal_cross_workspace_isolation_and_account_deletion_guard(): void
    {
        $ctxA = $this->createWorkspaceFixture();

        $ownerB = User::factory()->create();
        $wsB = Workspace::query()->create([
            'name' => 'Workspace B',
            'type' => WorkspaceType::PERSONAL,
            'owner_id' => $ownerB->id,
        ]);
        WorkspaceMember::query()->create([
            'workspace_id' => $wsB->id,
            'user_id' => $ownerB->id,
            'role' => WorkspaceRole::OWNER,
            'joined_at' => now(),
        ]);

        $journalB = JournalEntry::query()->create([
            'workspace_id' => $wsB->id,
            'journal_date' => '2026-12-18',
            'description' => 'Jurnal Rahasia B',
            'status' => JournalStatus::DRAFT,
            'total_debit' => '10000.00',
            'total_credit' => '10000.00',
            'created_by' => $ownerB->id,
        ]);

        // Create a draft in Workspace A referencing cashAccount & expenseAccount
        $journalA = JournalEntry::query()->create([
            'workspace_id' => $ctxA['workspace']->id,
            'journal_date' => '2026-12-18',
            'description' => 'Jurnal A',
            'status' => JournalStatus::DRAFT,
            'total_debit' => '10000.00',
            'total_credit' => '10000.00',
            'created_by' => $ctxA['owner']->id,
        ]);
        JournalEntryLine::query()->create([
            'journal_entry_id' => $journalA->id,
            'account_id' => $ctxA['expenseAccount']->id,
            'debit' => '10000.00',
            'credit' => '0.00',
            'line_number' => 1,
        ]);
        JournalEntryLine::query()->create([
            'journal_entry_id' => $journalA->id,
            'account_id' => $ctxA['cashAccount']->id,
            'debit' => '0.00',
            'credit' => '10000.00',
            'line_number' => 2,
        ]);

        $this->loginAs($ctxA['owner']);

        // Direct access to Workspace B journal endpoints -> 403
        $this->withHeaders($this->spaHeaders())
            ->getJson("/api/workspaces/{$wsB->id}/journals")
            ->assertForbidden();

        $this->withHeaders($this->spaHeaders())
            ->getJson("/api/workspaces/{$wsB->id}/journals/{$journalB->id}")
            ->assertForbidden();

        // Cross-workspace journal ID on Workspace A URL -> 404
        $this->withHeaders($this->spaHeaders())
            ->getJson("/api/workspaces/{$ctxA['workspace']->id}/journals/{$journalB->id}")
            ->assertNotFound();

        $this->withHeaders($this->spaHeaders())
            ->putJson("/api/workspaces/{$ctxA['workspace']->id}/journals/{$journalB->id}", ['description' => 'Hijack'])
            ->assertNotFound();

        $this->withHeaders($this->spaHeaders())
            ->deleteJson("/api/workspaces/{$ctxA['workspace']->id}/journals/{$journalB->id}")
            ->assertNotFound();

        // Referenced COA account cannot be deleted while journal line exists
        $this->withHeaders($this->spaHeaders())
            ->deleteJson("/api/workspaces/{$ctxA['workspace']->id}/accounts/{$ctxA['cashAccount']->id}")
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['account']);
    }
}

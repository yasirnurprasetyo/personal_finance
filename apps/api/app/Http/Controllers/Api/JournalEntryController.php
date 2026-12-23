<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\Journal\ListJournalsRequest;
use App\Http\Requests\Journal\PostJournalRequest;
use App\Http\Requests\Journal\ReverseJournalRequest;
use App\Http\Requests\Journal\StoreJournalRequest;
use App\Http\Requests\Journal\UpdateJournalRequest;
use App\Http\Resources\JournalEntryResource;
use App\Models\JournalEntry;
use App\Models\User;
use App\Models\Workspace;
use App\Services\JournalEntryService;
use App\Services\JournalPostingService;
use App\Services\JournalReversalService;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Gate;

class JournalEntryController extends Controller
{
    public function __construct(
        private readonly JournalEntryService $journalService,
        private readonly JournalPostingService $postingService,
        private readonly JournalReversalService $reversalService,
    ) {}

    public function index(ListJournalsRequest $request, Workspace $workspace): JsonResponse
    {
        $paginator = $this->journalService->list($workspace, $request->validated());

        return response()->json([
            'journals' => JournalEntryResource::collection($paginator->items()),
            'meta' => [
                'current_page' => $paginator->currentPage(),
                'last_page' => $paginator->lastPage(),
                'per_page' => $paginator->perPage(),
                'total' => $paginator->total(),
            ],
        ]);
    }

    public function store(StoreJournalRequest $request, Workspace $workspace): JsonResponse
    {
        /** @var User $actor */
        $actor = $request->user();

        $journal = $this->journalService->createDraft(
            workspace: $workspace,
            data: $request->validated(),
            actor: $actor,
        );

        return response()->json([
            'message' => 'Draft jurnal berhasil dibuat.',
            'journal' => new JournalEntryResource($journal),
        ], 201);
    }

    public function show(Workspace $workspace, JournalEntry $journal): JsonResponse
    {
        Gate::authorize('readFinancialRecords', $workspace);

        if ($journal->workspace_id !== $workspace->id) {
            abort(404, 'Jurnal tidak ditemukan pada workspace ini.');
        }

        Gate::authorize('view', $journal);

        $journal->load([
            'lines.account',
            'creator',
            'poster',
            'reverser',
            'reverses',
            'reversalJournal',
            'reversalAuditEvent',
            'financialTransaction',
        ])->loadCount('lines');

        return response()->json([
            'journal' => new JournalEntryResource($journal),
        ]);
    }

    public function update(
        UpdateJournalRequest $request,
        Workspace $workspace,
        JournalEntry $journal,
    ): JsonResponse {
        if ($journal->workspace_id !== $workspace->id) {
            abort(404, 'Jurnal tidak ditemukan pada workspace ini.');
        }

        Gate::authorize('update', $journal);

        /** @var User $actor */
        $actor = $request->user();

        $updated = $this->journalService->updateDraft(
            workspace: $workspace,
            journal: $journal,
            data: $request->validated(),
            actor: $actor,
        );

        return response()->json([
            'message' => 'Draft jurnal berhasil diperbarui.',
            'journal' => new JournalEntryResource($updated),
        ]);
    }

    public function destroy(Workspace $workspace, JournalEntry $journal): JsonResponse
    {
        Gate::authorize('manageFinancialRecords', $workspace);

        if ($journal->workspace_id !== $workspace->id) {
            abort(404, 'Jurnal tidak ditemukan pada workspace ini.');
        }

        Gate::authorize('delete', $journal);

        /** @var User $actor */
        $actor = request()->user();

        $this->journalService->deleteDraft(
            workspace: $workspace,
            journal: $journal,
            actor: $actor,
        );

        return response()->json([
            'message' => 'Draft jurnal berhasil dihapus.',
        ]);
    }

    public function post(
        PostJournalRequest $request,
        Workspace $workspace,
        JournalEntry $journal,
    ): JsonResponse {
        if ($journal->workspace_id !== $workspace->id) {
            abort(404, 'Jurnal tidak ditemukan pada workspace ini.');
        }

        Gate::authorize('post', $journal);

        /** @var User $actor */
        $actor = $request->user();

        $bodyPayload = collect($request->all())
            ->except(['idempotency_key'])
            ->all();

        $result = $this->postingService->post(
            workspace: $workspace,
            journal: $journal,
            actor: $actor,
            idempotencyKey: $request->idempotencyKey(),
            requestPayload: $bodyPayload,
        );

        $response = response()->json($result['payload'], $result['status']);

        if ($result['replayed']) {
            $response->header('X-Idempotent-Replayed', 'true');
        }

        return $response;
    }

    public function reverse(
        ReverseJournalRequest $request,
        Workspace $workspace,
        JournalEntry $journal,
    ): JsonResponse {
        if ($journal->workspace_id !== $workspace->id) {
            abort(404, 'Jurnal tidak ditemukan pada workspace ini.');
        }

        Gate::authorize('reverse', $journal);

        /** @var User $actor */
        $actor = $request->user();

        $result = $this->reversalService->reverse(
            workspace: $workspace,
            journal: $journal,
            actor: $actor,
            reversalDate: (string) $request->validated('reversal_date'),
            reason: (string) $request->validated('reason'),
            idempotencyKey: $request->idempotencyKey(),
        );

        $response = response()->json($result['payload'], $result['status']);

        if ($result['replayed']) {
            $response->header('X-Idempotent-Replayed', 'true');
        }

        return $response;
    }
}

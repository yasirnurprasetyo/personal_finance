<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\Category\ListCategoriesRequest;
use App\Http\Requests\Category\StoreCategoryRequest;
use App\Http\Requests\Category\UpdateCategoryRequest;
use App\Http\Resources\CategoryResource;
use App\Models\Category;
use App\Models\User;
use App\Models\Workspace;
use App\Services\CategoryService;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Gate;

class CategoryController extends Controller
{
    public function __construct(
        private readonly CategoryService $categoryService,
    ) {}

    public function index(ListCategoriesRequest $request, Workspace $workspace): JsonResponse
    {
        $result = $this->categoryService->list($workspace, $request->validated());

        if ($result instanceof LengthAwarePaginator) {
            return response()->json([
                'categories' => CategoryResource::collection($result->items()),
                'meta' => [
                    'current_page' => $result->currentPage(),
                    'last_page' => $result->lastPage(),
                    'per_page' => $result->perPage(),
                    'total' => $result->total(),
                ],
            ]);
        }

        return response()->json([
            'categories' => CategoryResource::collection($result),
            'meta' => [
                'tree' => true,
                'total' => $result->count(),
            ],
        ]);
    }

    public function store(StoreCategoryRequest $request, Workspace $workspace): JsonResponse
    {
        /** @var User $actor */
        $actor = $request->user();

        $category = $this->categoryService->create(
            workspace: $workspace,
            data: $request->validated(),
            actor: $actor,
        );

        return response()->json([
            'message' => 'Kategori berhasil dibuat.',
            'category' => new CategoryResource($category),
        ], 201);
    }

    public function show(Workspace $workspace, Category $category): JsonResponse
    {
        Gate::authorize('readMasterData', $workspace);

        if ($category->workspace_id !== $workspace->id) {
            abort(404, 'Kategori tidak ditemukan pada workspace ini.');
        }

        Gate::authorize('view', $category);

        $category->load(['parent', 'linkedCoa', 'children'])->loadCount('children');

        return response()->json([
            'category' => new CategoryResource($category),
        ]);
    }

    public function update(
        UpdateCategoryRequest $request,
        Workspace $workspace,
        Category $category,
    ): JsonResponse {
        if ($category->workspace_id !== $workspace->id) {
            abort(404, 'Kategori tidak ditemukan pada workspace ini.');
        }

        Gate::authorize('update', $category);

        /** @var User $actor */
        $actor = $request->user();

        $updated = $this->categoryService->update(
            workspace: $workspace,
            category: $category,
            data: $request->validated(),
            actor: $actor,
        );

        return response()->json([
            'message' => 'Kategori berhasil diperbarui.',
            'category' => new CategoryResource($updated),
        ]);
    }

    public function destroy(Workspace $workspace, Category $category): JsonResponse
    {
        Gate::authorize('manageMasterData', $workspace);

        if ($category->workspace_id !== $workspace->id) {
            abort(404, 'Kategori tidak ditemukan pada workspace ini.');
        }

        Gate::authorize('delete', $category);

        /** @var User $actor */
        $actor = request()->user();

        $this->categoryService->delete(
            workspace: $workspace,
            category: $category,
            actor: $actor,
        );

        return response()->json([
            'message' => 'Kategori berhasil dihapus.',
        ]);
    }
}

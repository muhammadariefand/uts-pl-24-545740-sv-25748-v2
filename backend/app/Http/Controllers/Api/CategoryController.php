<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Category;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class CategoryController extends Controller
{
    public const MAX_CATEGORIES_PER_USER = 5;

    public function index(Request $request): JsonResponse
    {
        $categories = $request->user()
            ->categories()
            ->orderBy('name')
            ->get();

        return response()->json([
            'data' => $categories,
        ]);
    }

    public function store(Request $request): JsonResponse
    {
        $user = $request->user();

        if ($user->categories()->count() >= self::MAX_CATEGORIES_PER_USER) {
            throw ValidationException::withMessages([
                'name' => ['Maksimal '.self::MAX_CATEGORIES_PER_USER.' kategori per pengguna.'],
            ]);
        }

        $validated = $request->validate([
            'name' => [
                'required',
                'string',
                'max:100',
                Rule::unique('categories', 'name')->where('user_id', $user->id),
            ],
            'type' => ['required', Rule::in(['income', 'expense'])],
        ]);

        $category = $user->categories()->create($validated);

        Log::info('category.created', [
            'actor' => 'user',
            'user_id' => $user->id,
            'category_id' => $category->id,
            'type' => $category->type,
        ]);

        return response()->json([
            'message' => 'Kategori berhasil dibuat.',
            'data' => $category,
        ], 201);
    }

    public function destroy(Request $request, Category $category): JsonResponse
    {
        abort_unless($category->user_id === $request->user()->id, 404);

        if ($category->transactions()->exists()) {
            throw ValidationException::withMessages([
                'category' => ['Kategori tidak dapat dihapus karena masih digunakan oleh transaksi.'],
            ]);
        }

        $category->delete();

        Log::info('category.deleted', [
            'actor' => 'user',
            'user_id' => $request->user()->id,
            'category_id' => $category->id,
        ]);

        return response()->json([
            'message' => 'Kategori berhasil dihapus.',
        ]);
    }
}

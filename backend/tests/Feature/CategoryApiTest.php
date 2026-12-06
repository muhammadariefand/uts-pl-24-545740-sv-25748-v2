<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class CategoryApiTest extends TestCase
{
    use RefreshDatabase;

    public function test_user_can_create_and_list_own_categories(): void
    {
        $user = User::factory()->create();

        $createResponse = $this
            ->actingAs($user, 'sanctum')
            ->postJson('/api/categories', [
                'name' => 'Iuran Bulanan',
                'type' => 'income',
            ]);

        $createResponse
            ->assertCreated()
            ->assertJsonPath('data.name', 'Iuran Bulanan')
            ->assertJsonPath('data.type', 'income');

        $listResponse = $this
            ->actingAs($user, 'sanctum')
            ->getJson('/api/categories');

        $listResponse
            ->assertOk()
            ->assertJsonCount(1, 'data');
    }

    public function test_sixth_category_for_same_user_is_rejected_with_422(): void
    {
        $user = User::factory()->create();

        for ($i = 1; $i <= 5; $i++) {
            $this->actingAs($user, 'sanctum')
                ->postJson('/api/categories', [
                    'name' => "Kategori {$i}",
                    'type' => 'income',
                ])
                ->assertCreated();
        }

        $this->actingAs($user, 'sanctum')
            ->postJson('/api/categories', [
                'name' => 'Kategori 6',
                'type' => 'expense',
            ])
            ->assertUnprocessable();
    }

    public function test_duplicate_category_name_for_same_user_is_rejected_with_422(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user, 'sanctum')
            ->postJson('/api/categories', [
                'name' => 'Konsumsi Rapat',
                'type' => 'expense',
            ])
            ->assertCreated();

        $this->actingAs($user, 'sanctum')
            ->postJson('/api/categories', [
                'name' => 'Konsumsi Rapat',
                'type' => 'expense',
            ])
            ->assertUnprocessable();
    }

    public function test_category_in_use_by_transaction_cannot_be_deleted(): void
    {
        $user = User::factory()->create();

        $usedCategoryId = $this->actingAs($user, 'sanctum')
            ->postJson('/api/categories', [
                'name' => 'Operasional',
                'type' => 'expense',
            ])
            ->assertCreated()
            ->json('data.id');

        $this->actingAs($user, 'sanctum')
            ->postJson('/api/transactions', [
                'type' => 'expense',
                'category_id' => $usedCategoryId,
                'title' => 'Beli ATK',
                'amount' => 25000,
                'transaction_date' => '2026-12-06',
            ])
            ->assertCreated();

        $this->actingAs($user, 'sanctum')
            ->deleteJson("/api/categories/{$usedCategoryId}")
            ->assertUnprocessable();

        $unusedCategoryId = $this->actingAs($user, 'sanctum')
            ->postJson('/api/categories', [
                'name' => 'Donasi',
                'type' => 'income',
            ])
            ->assertCreated()
            ->json('data.id');

        $this->actingAs($user, 'sanctum')
            ->deleteJson("/api/categories/{$unusedCategoryId}")
            ->assertOk();
    }

    public function test_user_cannot_delete_or_use_another_users_category(): void
    {
        $owner = User::factory()->create();
        $otherUser = User::factory()->create();

        $categoryId = $this->actingAs($owner, 'sanctum')
            ->postJson('/api/categories', [
                'name' => 'Kas Sosial',
                'type' => 'income',
            ])
            ->assertCreated()
            ->json('data.id');

        $this->actingAs($otherUser, 'sanctum')
            ->deleteJson("/api/categories/{$categoryId}")
            ->assertNotFound();

        $this->actingAs($otherUser, 'sanctum')
            ->postJson('/api/transactions', [
                'type' => 'income',
                'category_id' => $categoryId,
                'title' => 'Coba pakai kategori orang lain',
                'amount' => 50000,
                'transaction_date' => '2026-12-06',
            ])
            ->assertUnprocessable();
    }
}

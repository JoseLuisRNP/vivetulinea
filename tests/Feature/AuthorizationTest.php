<?php

namespace Tests\Feature;

use App\Filament\Resources\FoodResource\Pages\ListFood;
use App\Filament\Resources\UserResource\Pages\ListUsers;
use App\Models\Food;
use App\Models\Guideline;
use App\Models\Recipe;
use App\Models\User;
use App\Models\UserFood;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

class AuthorizationTest extends TestCase
{
    use RefreshDatabase;

    public function test_member_cannot_update_another_members_guideline(): void
    {
        $member = User::factory()->create();
        $guideline = Guideline::factory()->create(['water' => 2]);

        $this->actingAs($member)
            ->post(route('guidelines.store', $guideline), ['water' => 5, 'fruit' => 0, 'vegetable' => 0, 'sport' => 0])
            ->assertForbidden();

        $this->assertSame(2, (int) $guideline->fresh()->water);
    }

    public function test_member_can_update_their_own_guideline(): void
    {
        $member = User::factory()->create();
        $guideline = Guideline::factory()->create(['user_id' => $member->id]);

        $this->actingAs($member)
            ->post(route('guidelines.store', $guideline), ['water' => 5, 'fruit' => 0, 'vegetable' => 0, 'sport' => 0])
            ->assertRedirect();

        $this->assertSame(5, (int) $guideline->fresh()->water);
    }

    public function test_member_cannot_delete_another_members_recipe(): void
    {
        $member = User::factory()->create();
        $recipe = Recipe::factory()->create();

        $this->actingAs($member)
            ->delete(route('recipes.destroy', $recipe))
            ->assertForbidden();

        $this->assertModelExists($recipe);
    }

    public function test_member_cannot_open_another_members_recipe_on_the_points_screen(): void
    {
        $member = User::factory()->create();
        $recipe = Recipe::factory()->create(['name' => 'Receta ajena']);

        $this->actingAs($member)
            ->get(route('points.show', ['food' => $recipe->id, 'recipe' => 1]))
            ->assertOk()
            ->assertInertia(fn ($page) => $page->where('food', null));
    }

    public function test_member_cannot_log_a_meal_with_another_members_recipe(): void
    {
        $member = User::factory()->create();
        $recipe = Recipe::factory()->create();

        $this->actingAs($member)
            ->post(route('points.store'), [
                'points' => 3,
                'quantity' => 1,
                'name' => 'Receta ajena',
                'color' => 'blue',
                'time_of_day' => 'Cena',
                'consumed_at' => '2026-03-15',
                'recipe_id' => $recipe->id,
            ])
            ->assertSessionHasErrors('recipe_id');

        $this->assertDatabaseMissing('meals', ['recipe_id' => $recipe->id]);
    }

    public function test_member_cannot_overwrite_another_members_recipe(): void
    {
        $member = User::factory()->create();
        $recipe = Recipe::factory()->create(['name' => 'Original']);
        $food = Food::factory()->create();

        $this->actingAs($member)
            ->post(route('recipes.create'), $this->recipePayload([
                'id' => $recipe->id,
                'foods' => [['food_id' => $food->id, 'quantity' => 1, 'unit' => 'g']],
            ]))
            ->assertSessionHasErrors('id');

        $this->assertSame('Original', $recipe->fresh()->name);
    }

    public function test_member_cannot_use_another_members_food_in_a_recipe(): void
    {
        $member = User::factory()->create();
        $foreignFood = UserFood::factory()->create();

        $this->actingAs($member)
            ->post(route('recipes.create'), $this->recipePayload([
                'foods' => [['user_food_id' => $foreignFood->id, 'quantity' => 1, 'unit' => 'g']],
            ]))
            ->assertSessionHasErrors('foods.0.user_food_id');
    }

    public function test_member_can_create_a_recipe_with_their_own_food(): void
    {
        $member = User::factory()->create();
        $ownFood = UserFood::factory()->create(['user_id' => $member->id]);

        $this->actingAs($member)
            ->post(route('recipes.create'), $this->recipePayload([
                'foods' => [['user_food_id' => $ownFood->id, 'quantity' => 1, 'unit' => 'g']],
            ]))
            ->assertRedirect(route('recipes.index'));

        $this->assertDatabaseHas('recipes', ['user_id' => $member->id, 'name' => 'Mi receta']);
    }

    public function test_guests_cannot_list_no_count_foods(): void
    {
        $this->get(route('food.no-count'))->assertRedirect(route('login'));
    }

    public function test_dietician_cannot_open_the_diary_of_another_dieticians_member(): void
    {
        $dietician = User::factory()->create(['role' => 'dietician']);
        $otherDietician = User::factory()->create(['role' => 'dietician']);
        $member = User::factory()->create(['dietician_id' => $otherDietician->id]);

        $this->actingAs($dietician)
            ->get(route('filament.admin.resources.users.diary', $member))
            ->assertForbidden();
    }

    public function test_dietician_can_open_the_diary_of_their_own_member(): void
    {
        $dietician = User::factory()->create(['role' => 'dietician']);
        $member = User::factory()->create(['dietician_id' => $dietician->id]);

        $this->actingAs($dietician)
            ->get(route('filament.admin.resources.users.diary', $member))
            ->assertOk();
    }

    public function test_dietician_bulk_delete_only_removes_their_own_members(): void
    {
        $dietician = User::factory()->create(['role' => 'dietician']);
        $ownMember = User::factory()->create(['dietician_id' => $dietician->id]);
        $foreignMember = User::factory()->create(['dietician_id' => User::factory()->create(['role' => 'dietician'])->id]);
        $admin = User::factory()->create(['role' => 'admin']);

        $this->actingAs($dietician);
        Filament::setCurrentPanel('admin');

        Livewire::test(ListUsers::class)
            ->callTableBulkAction('delete', [$ownMember, $foreignMember, $admin]);

        $this->assertModelMissing($ownMember);
        $this->assertModelExists($foreignMember);
        $this->assertModelExists($admin);
    }

    public function test_dietician_cannot_bulk_delete_foods(): void
    {
        $dietician = User::factory()->create(['role' => 'dietician']);
        $food = Food::factory()->create();

        $this->actingAs($dietician);
        Filament::setCurrentPanel('admin');

        Livewire::test(ListFood::class)
            ->assertTableBulkActionHidden('delete');

        $this->assertModelExists($food);
    }

    /**
     * @param  array<string, mixed>  $overrides
     * @return array<string, mixed>
     */
    private function recipePayload(array $overrides): array
    {
        return array_merge([
            'name' => 'Mi receta',
            'ration' => 1,
            'proteins' => 1,
            'sugars' => 1,
            'fats' => 1,
            'empty_points' => 0,
            'points' => 3,
        ], $overrides);
    }
}

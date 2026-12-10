<?php

use App\Models\Food;
use App\Models\Recipe;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::create('recipe_food', function (Blueprint $table) {
            $table->id();
            $table->float('quantity');
            $table->foreignIdFor(Food::class)->constrained()->cascadeOnDelete();
            $table->string('unit');
            $table->foreignIdFor(Recipe::class)->constrained()->cascadeOnDelete();
            $table->timestamps();
        });
    }
};

<?php

namespace App\Providers;

// use Illuminate\Support\Facades\Gate;
use App\Models\Guideline;
use App\Models\Recipe;
use App\Models\UserFood;
use App\Models\Weight;
use App\Policies\GuidelinePolicy;
use App\Policies\RecipePolicy;
use App\Policies\UserFoodPolicy;
use App\Policies\WeightPolicy;
use Illuminate\Foundation\Support\Providers\AuthServiceProvider as ServiceProvider;

class AuthServiceProvider extends ServiceProvider
{
    /**
     * The model to policy mappings for the application.
     *
     * @var array<class-string, class-string>
     */
    protected $policies = [
        Guideline::class => GuidelinePolicy::class,
        Recipe::class => RecipePolicy::class,
        UserFood::class => UserFoodPolicy::class,
        Weight::class => WeightPolicy::class,
    ];

    /**
     * Register any authentication / authorization services.
     */
    public function boot(): void
    {
        //
    }
}

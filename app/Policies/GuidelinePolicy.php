<?php

namespace App\Policies;

use App\Models\Guideline;
use App\Models\User;

class GuidelinePolicy
{
    public function update(User $user, Guideline $guideline): bool
    {
        return $user->id === $guideline->user_id;
    }
}

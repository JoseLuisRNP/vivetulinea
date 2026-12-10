<?php

namespace App\Policies;

use App\Models\User;
use App\Models\Weight;
use Illuminate\Auth\Access\Response;

class WeightPolicy
{
    public function update(User $user, Weight $weight): Response
    {
        return $this->owns($user, $weight);
    }

    public function delete(User $user, Weight $weight): Response
    {
        return $this->owns($user, $weight);
    }

    /**
     * Another user's weight answers 404 so ids cannot be probed.
     */
    private function owns(User $user, Weight $weight): Response
    {
        return $user->id === $weight->user_id
            ? Response::allow()
            : Response::denyAsNotFound();
    }
}

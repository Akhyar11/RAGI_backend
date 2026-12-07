<?php

namespace App\Policies\Spmb;

use App\Models\Spmb\CbtAttempt;
use App\Models\Spmb\PendaftaranCalonMhs;
use App\Models\User;

class CbtAttemptPolicy
{
    public function viewAny(User $user): bool
    {
        return PendaftaranCalonMhs::query()
            ->where('user_id', $user->getKey())
            ->exists();
    }

    public function view(User $user, CbtAttempt $attempt): bool
    {
        return $this->ownsAttempt($user, $attempt);
    }

    public function update(User $user, CbtAttempt $attempt): bool
    {
        return $this->ownsAttempt($user, $attempt);
    }

    private function ownsAttempt(User $user, CbtAttempt $attempt): bool
    {
        return (int) $attempt->user_id === (int) $user->getKey()
            && PendaftaranCalonMhs::query()
                ->whereKey($attempt->pendaftaran_id)
                ->where('user_id', $user->getKey())
                ->exists();
    }
}

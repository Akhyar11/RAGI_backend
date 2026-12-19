<?php

use App\Models\User;
use Illuminate\Support\Facades\Broadcast;

Broadcast::channel('helpdesk.pengguna.{id}', fn (User $user, int $id) => $user->id === $id, ['guards' => ['api']]);

Broadcast::channel('helpdesk.petugas', fn (User $user) => $user->hasPermission('iam.helpdesk.read'), ['guards' => ['api']]);

Broadcast::channel('spmb.cbt.rekap', fn (User $user) => $user->hasPermission('spmb.cbt.read'), ['guards' => ['api']]);

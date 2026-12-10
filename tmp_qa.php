<?php

require __DIR__ . '/vendor/autoload.php';
$app = require_once __DIR__ . '/bootstrap/app.php';
$kernel = $app->make(Illuminate\Contracts\Console\Kernel::class);
$kernel->bootstrap();

use App\Models\User;
use Illuminate\Support\Facades\Hash;
use Spatie\Permission\Models\Role;

$user = User::query()->firstOrNew(['email' => 'qa-rbac@example.com']);
$user->name = 'QA RBAC';
$user->password = Hash::make('Secret123!');
$user->status = User::STATUS_ACTIVE;
$user->phone = '01700000001';
$user->email_verified_at = now();
$user->save();
$user->syncRoles([Role::findByName('Super Admin')->name]);

echo 'ok ' . $user->id . PHP_EOL;

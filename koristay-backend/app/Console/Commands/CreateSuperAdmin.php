<?php

namespace App\Console\Commands;

use App\Models\ActivityLog;
use App\Models\User;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;

#[Signature('koristay:create-super-admin')]
#[Description('Create a new platform administrator and send an email verification link')]
class CreateSuperAdmin extends Command
{
    public function handle(): int
    {
        $data = [
            'name' => trim((string) $this->ask('Name')),
            'email' => strtolower(trim((string) $this->ask('Email'))),
            'password' => $this->secret('Password'),
            'password_confirmation' => $this->secret('Confirm password'),
        ];
        $validator = Validator::make($data, [
            'name' => ['required', 'string', 'max:255'],
            'email' => ['required', 'email', 'max:255', 'unique:users,email'],
            'password' => ['required', 'string', 'min:12', 'max:72', 'confirmed'],
        ]);
        if ($validator->fails()) {
            $this->error($validator->errors()->first());

            return self::FAILURE;
        }
        $user = DB::transaction(function () use ($validator) {
            $user = User::forceCreate([...$validator->validated(), 'is_super_admin' => true]);
            ActivityLog::forceCreate(['event' => 'admin.created', 'subject_type' => $user->getMorphClass(), 'subject_id' => $user->id, 'metadata' => ['subject_ulid' => $user->ulid]]);

            return $user;
        });
        $user->sendEmailVerificationNotification();
        $this->info('Administrator created. Verify the email before using platform endpoints.');

        return self::SUCCESS;
    }
}

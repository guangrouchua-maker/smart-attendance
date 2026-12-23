<?php

namespace App\Console\Commands;

use App\Models\User;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rules\Password;

/** Development helper: set a new password for one or more accounts. */
class ResetPassword extends Command
{
    protected $signature = 'user:reset-password {ids?* : Student / lecturer ID numbers} {--all : Every account}';

    protected $description = 'Set a new password for the given accounts (development helper)';

    public function handle(): int
    {
        $ids = $this->argument('ids');
        if (! $ids && ! $this->option('all')) {
            $this->error('Give one or more ID numbers (e.g. L10001 22086037) or use --all.');
            return self::FAILURE;
        }

        $users = $this->option('all') ? User::all() : User::whereIn('id_number', $ids)->get();
        $missing = array_diff($ids, $users->pluck('id_number')->all());
        if ($missing) {
            $this->warn('Not found: ' . implode(', ', $missing));
        }
        if ($users->isEmpty()) {
            return self::FAILURE;
        }

        $this->line("Accounts to update ({$users->count()}): " . $users->take(10)->pluck('id_number')->join(', ') . ($users->count() > 10 ? ', …' : ''));

        $password = $this->secret('New password (hidden)');
        $confirm = $this->secret('Type it again');

        $validator = Validator::make(
            ['password' => $password, 'password_confirmation' => $confirm],
            ['password' => ['required', 'confirmed', Password::min(8)->mixedCase()->numbers()->symbols()]],
        );
        if ($validator->fails()) {
            foreach ($validator->errors()->all() as $message) {
                $this->error($message);
            }
            return self::FAILURE;
        }

        $hash = Hash::make($password);
        User::whereKey($users->pluck('id'))->update([
            'password' => $hash,
            'password_changed_at' => now(),
            'remember_token' => null,
        ]);

        if (config('session.driver') === 'database' && Schema::hasTable(config('session.table', 'sessions'))) {
            DB::table(config('session.table', 'sessions'))->whereIn('user_id', $users->pluck('id'))->delete();
        }

        $this->info("Password updated for {$users->count()} account(s). They have been signed out everywhere.");

        return self::SUCCESS;
    }
}

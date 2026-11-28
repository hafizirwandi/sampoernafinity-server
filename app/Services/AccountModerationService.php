<?php

namespace App\Services;

use App\Models\BlockedEmail;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use RuntimeException;

/**
 * Admin actions on customer accounts: block (email can never sign in or
 * re-register, by password or Google), unblock, and delete.
 */
class AccountModerationService
{
    public function block(User $user, ?string $reason, User $admin): void
    {
        $this->guard($user, $admin);

        DB::transaction(function () use ($user, $reason, $admin) {
            BlockedEmail::block($user->email, $reason, $admin->id);
            $user->update(['is_active' => false]);
            $this->signOutEverywhere($user);
        });
    }

    public function unblock(User $user): void
    {
        DB::transaction(function () use ($user) {
            BlockedEmail::unblock($user->email);
            $user->update(['is_active' => true]);
        });
    }

    /**
     * Deletes the account. Subscriptions and login logs go with it; payments
     * are kept (detached, with the buyer's name/email snapshot) so finance
     * reports don't change.
     */
    public function delete(User $user, bool $alsoBlock, ?string $reason, User $admin): void
    {
        $this->guard($user, $admin);

        DB::transaction(function () use ($user, $alsoBlock, $reason, $admin) {
            if ($alsoBlock) {
                BlockedEmail::block($user->email, $reason ?: 'Akun dihapus admin', $admin->id);
            }

            $user->payments()->whereNull('customer_email')->update(['customer_name' => $user->name, 'customer_email' => $user->email]);
            $this->signOutEverywhere($user);
            $user->delete();
        });
    }

    private function signOutEverywhere(User $user): void
    {
        // Desktop app (Sanctum tokens) and browser sessions (database driver).
        $user->tokens()->delete();
        DB::table('sessions')->where('user_id', $user->id)->delete();
    }

    private function guard(User $user, User $admin): void
    {
        if ($user->is($admin)) {
            throw new RuntimeException('Tidak bisa memblokir atau menghapus akun sendiri.');
        }
        if ($user->can('access admin')) {
            throw new RuntimeException('Akun staf/admin dikelola di menu Users Admin.');
        }
    }
}

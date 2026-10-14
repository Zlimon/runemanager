<?php

namespace App\Actions\Jetstream;

use App\Models\Account;
use App\Models\PluginRequest;
use App\Models\Team;
use App\Models\User;
use App\Services\Accounts\DeleteAccount;
use App\Services\Screenshots\DeleteScreenshots;
use App\Services\Users\LastOwnerGuard;
use App\Support\Instance;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Laravel\Jetstream\Contracts\DeletesTeams;
use Laravel\Jetstream\Contracts\DeletesUsers;

class DeleteUser implements DeletesUsers
{
    /**
     * Create a new action instance.
     */
    public function __construct(
        protected DeletesTeams $deletesTeams,
        protected DeleteScreenshots $deleteScreenshots,
        protected LastOwnerGuard $lastOwnerGuard,
        protected DeleteAccount $deleteAccount,
    ) {}

    /**
     * Delete the given user — from the profile page's "Delete account" or the
     * admin user page. The last active owner is refused either way. The error
     * sits on `password` because that is the only field Jetstream's delete
     * form shows.
     *
     * With `$withGameData` the user's OSRS accounts are erased too (GDPR
     * Art. 17). The plugin request log naming the user (by id or login email,
     * with IPs) is erased either way. Every caller passes the flag except
     * Jetstream's CurrentUserController, which calls this with the user only;
     * the `null` fallback to the profile form's `delete_game_data` field
     * exists for that call alone.
     *
     * @throws ValidationException when the user is the last active owner
     */
    public function delete(User $user, ?bool $withGameData = null): void
    {
        $message = 'The last active owner cannot be deleted. Make another user an owner first.';
        $withGameData ??= request()->boolean('delete_game_data');

        $this->lastOwnerGuard->run($user, $message, function () use ($user, $withGameData) {
            $this->deleteTeams($user);
            $user->deleteProfilePhoto();
            $user->tokens->each->delete();

            if ($withGameData) {
                $user->account()->get()->each(fn (Account $account) => $this->deleteGameData($account));
            }

            // An OSRS account outlives the user who claimed it and goes back to
            // the roster as unclaimed. The foreign key nulls this too, but doing
            // it here keeps the behaviour the same on a connection where foreign
            // keys are not enforced — a left-behind id would hide the account
            // from the "unclaimed accounts" list and strand it. The event-map
            // opt-in, the screenshot default and the screenshots were this
            // user's, so they go with them (a mass update skips Account's hooks
            // that do this on a claim).
            $accountIds = $user->account()->pluck('id')->all();
            $user->account()->update(['user_id' => null, 'show_events_on_map' => false, 'hide_new_screenshots' => false]);
            $this->deleteScreenshots->forAccounts($accountIds);
            $user->delete();

            DB::afterCommit(fn () => PluginRequest::where('user_id', $user->id)->orWhere('login_email', $user->email)->delete());
        }, 'password');
    }

    /**
     * Erase an account and everything recorded about it. In clan and group
     * mode the member is still on the roster the owner manages (and the
     * owner's next roster push would re-create them anyway), so a fresh
     * unclaimed stub takes its place: the username, account type and clan
     * rank only, with none of the erased history. In clan mode that is only
     * for an account the clan roster push put there (it carries a rank).
     */
    protected function deleteGameData(Account $account): void
    {
        $this->deleteAccount->run($account);

        $onRoster = Instance::isGroup() || (Instance::isClan() && $account->clan_rank !== null);

        if (! $onRoster) {
            return;
        }

        $stub = Account::rosterPlaceholder($account->username, $account->account_type);
        $stub->clan_rank = $account->clan_rank;
        $stub->clan_title = $account->clan_title;
        $stub->save();
    }

    /**
     * Delete the teams and team associations attached to the user.
     */
    protected function deleteTeams(User $user): void
    {
        $user->teams()->detach();

        $user->ownedTeams->each(function (Team $team) {
            $this->deletesTeams->delete($team);
        });
    }
}

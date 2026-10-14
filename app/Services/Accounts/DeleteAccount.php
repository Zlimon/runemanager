<?php

namespace App\Services\Accounts;

use App\Models\Account;
use App\Models\Bank;
use App\Models\CollectionLog;
use App\Models\FeedEvent;
use App\Models\Inventory;
use App\Models\Loot;
use App\Models\LootingBag;
use App\Models\PluginRequest;
use App\Models\Quest;
use App\Models\WomDailySnapshot;
use App\Services\Screenshots\ScreenshotStorage;
use Illuminate\Support\Facades\DB;

/**
 * Remove one account and everything keyed to it: an admin removing a roster
 * member, or a user erasing their game data along with their login
 * (DeleteUser).
 *
 * The relational children (hiscores, diaries, combat achievements, equipment,
 * feed events, username histories, Wise Old Man players, achievements and
 * records, calendar RSVPs, announcement reads) cascade at the database. The
 * MongoDB documents are keyed on `account_id` with no constraint behind them,
 * so they have to be cleared here or they outlive the account forever. The
 * group bank is instance-wide, not account-scoped, and stays. The feed
 * events' screenshots and the 3D avatar are files, so they are removed here
 * too. Keep this list in step with ResetInstanceData, which wipes the same
 * data for every account at once.
 *
 * Safe inside a transaction: the documents and files go once it commits, so a
 * rolled-back change keeps them.
 */
class DeleteAccount
{
    public function __construct(private ScreenshotStorage $screenshots, private StoreAvatar $avatars) {}

    public function run(Account $account): void
    {
        $screenshotPaths = FeedEvent::query()->where('account_id', $account->id)->withScreenshot()->pluck('screenshot_path')->all();

        // The account row goes first: if deleting it fails (a legacy table
        // still references it), the snapshots are still there. The other order
        // would wipe a live account's bank and loot and leave no way back.
        $account->delete();

        DB::afterCommit(function () use ($account, $screenshotPaths): void {
            Inventory::where('account_id', $account->id)->delete();
            Bank::where('account_id', $account->id)->delete();
            LootingBag::where('account_id', $account->id)->delete();
            Quest::where('account_id', $account->id)->delete();
            CollectionLog::where('account_id', $account->id)->delete();
            Loot::where('account_id', $account->id)->delete();
            WomDailySnapshot::where('account_id', $account->id)->delete();
            // Request metadata names the account (id, hash, username).
            PluginRequest::where('account_id', $account->id)->delete();

            $this->screenshots->delete($screenshotPaths);
            $this->avatars->delete($account);
        });
    }
}

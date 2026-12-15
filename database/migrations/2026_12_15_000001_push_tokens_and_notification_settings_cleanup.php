<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Push notification data cleanup:
 * - every user gets a notification settings row (all on), so pushes are not skipped;
 * - one row per user + phone (devices_id): older duplicates are removed;
 * - one token belongs to one user: when several users hold the same token, only the user who
 *   logged in on that phone last keeps it.
 */
class PushTokensAndNotificationSettingsCleanup extends Migration
{
    public function up()
    {
        DB::statement("INSERT INTO user_notification_settings
                (user_id, is_all, is_save_search, is_chat, is_follower, is_rating, is_watchlist, is_coin, created_at, updated_at)
            SELECT u.id, 1, 1, 1, 1, 1, 1, 1, NOW(), NOW() FROM users u
            WHERE NOT EXISTS (SELECT 1 FROM user_notification_settings s WHERE s.user_id = u.id)");

        DB::statement("DELETE d1 FROM user_logindevice_info d1 JOIN user_logindevice_info d2
            ON d1.appuser_id = d2.appuser_id AND d1.devices_id = d2.devices_id AND d1.id < d2.id
            WHERE d1.devices_id IS NOT NULL AND d1.devices_id <> ''");

        DB::statement("UPDATE user_logindevice_info d1 JOIN user_logindevice_info d2
            ON d1.devices_token = d2.devices_token AND d1.id < d2.id
            SET d1.devices_token = NULL
            WHERE d1.devices_token IS NOT NULL AND d1.devices_token <> ''");
    }

    public function down()
    {
        // data cleanup only: restore from the backup if needed
    }
}

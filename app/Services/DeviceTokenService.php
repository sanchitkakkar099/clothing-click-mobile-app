<?php

namespace App\Services;

use App\user_logindevice_info;

/**
 * One row per user + phone (devices_id) holding that phone's current FCM token. A user can have
 * several phones; one token belongs to one user only (the last one who logged in on that phone).
 */
class DeviceTokenService
{
    const FIELDS = ['devices_type', 'devices_token', 'devices_name', 'os', 'app_version'];

    /**
     * Save the phone's token for this user. $data uses the login field names. Pass the
     * Passport token id at login so logout_device_users can revoke it later.
     */
    public static function register($userId, array $data, $accessTokenId = null)
    {
        $token = trim((string) ($data['devices_token'] ?? ''));
        $deviceId = trim((string) ($data['devices_id'] ?? ''));

        $values = [];
        foreach (self::FIELDS as $f) {
            if (array_key_exists($f, $data) && $data[$f] !== null && $data[$f] !== '') {
                $values[$f] = $data[$f];
            }
        }
        if ($accessTokenId) {
            $values['access_token_id'] = $accessTokenId;
        }

        // the phone now belongs to this user: another account on it must stop getting its pushes
        if ($token !== '') {
            user_logindevice_info::where('devices_token', $token)->where('appuser_id', '!=', $userId)
                ->update(['devices_token' => null]);
        }

        if ($deviceId === '') {
            // old clients without a device id: keep the previous behaviour, one row per login
            return user_logindevice_info::create($values + ['appuser_id' => $userId, 'devices_id' => null]);
        }

        $rows = user_logindevice_info::where('appuser_id', $userId)->where('devices_id', $deviceId)
            ->orderBy('id', 'desc')->get();
        $row = $rows->shift();
        if ($rows->isNotEmpty()) {
            user_logindevice_info::whereIn('id', $rows->pluck('id'))->delete(); // old duplicates
        }

        // other rows of this user holding the same token (saved under another device id)
        if ($token !== '') {
            user_logindevice_info::where('appuser_id', $userId)->where('devices_token', $token)
                ->when($row, function ($q) use ($row) { $q->where('id', '!=', $row->id); })
                ->update(['devices_token' => null]);
        }

        if ($row) {
            $row->fill($values);
            if ($row->isDirty()) {
                $row->save();
            }
            return $row;
        }

        return user_logindevice_info::create($values + ['appuser_id' => $userId, 'devices_id' => $deviceId]);
    }
}

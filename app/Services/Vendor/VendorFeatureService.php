<?php

namespace App\Services\Vendor;

use App\Models\AuditLog;
use App\Models\Setting;
use Illuminate\Support\Facades\Schema;

/**
 * System-wide switch for the vendor (supplier) module, controlled by Super Admins (Admin › Vendor Settings).
 *
 * Defaults to enabled when unset so existing installations keep the vendor portal, API, and admin screens.
 */
class VendorFeatureService
{
    public const SETTING = 'vendor_enabled';

    public function isEnabled(): bool
    {
        if (! Schema::hasTable('settings')) {
            return true;
        }

        $value = Setting::get(self::SETTING, '1');

        return ! in_array($value, ['0', 0, false, 'false'], true);
    }

    public function setEnabled(bool $enabled): Setting
    {
        $before = $this->isEnabled();

        $setting = Setting::updateOrCreate(
            ['key' => self::SETTING],
            ['value' => $enabled ? '1' : '0', 'type' => 'boolean', 'group' => 'vendor'],
        );

        AuditLog::record(
            'vendor_feature_updated',
            $setting,
            ['enabled' => $before],
            ['enabled' => $enabled],
            $enabled ? 'Vendor module enabled' : 'Vendor module disabled',
        );

        return $setting;
    }
}

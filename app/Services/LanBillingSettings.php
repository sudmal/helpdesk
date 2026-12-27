<?php

namespace App\Services;

use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\File;

final class LanBillingSettings
{
    private static function path(): string
    {
        return storage_path('app/private/lanbilling-settings.enc');
    }

    public static function current(): array
    {
        $path = self::path();
        if (!is_file($path)) {
            return config('lanbilling');
        }

        return json_decode(Crypt::decryptString(File::get($path)), true, flags: JSON_THROW_ON_ERROR);
    }

    public static function save(array $data): void
    {
        $settings = [
            'url' => $data['url'],
            'login' => $data['login'],
            'password' => filled($data['password'] ?? null) ? $data['password'] : self::current()['password'],
        ];
        File::replace(self::path(), Crypt::encryptString(json_encode($settings, JSON_THROW_ON_ERROR)), 0600);
    }
}

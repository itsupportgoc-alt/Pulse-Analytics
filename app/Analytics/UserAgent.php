<?php

declare(strict_types=1);

namespace App\Analytics;

/**
 * Lightweight user-agent parser (browser, OS, device category). No fingerprinting.
 */
final class UserAgent
{
    /** @return array{browser:string,browser_version:?string,os:string,os_version:?string,device_type:string,is_bot:bool} */
    public static function parse(string $ua): array
    {
        $ua = substr(trim($ua), 0, 512);
        $isBot = $ua === '' || preg_match('/bot|crawl|spider|slurp|facebookexternalhit|bingpreview|headless|monitor|uptime|curl|wget|python-requests|go-http-client|java\/|libwww|httpclient|axios|okhttp|scrapy/i', $ua) === 1;

        $browser = 'Other';
        $version = null;
        $map = [
            'Edg'        => ['Edge', '/Edg(?:e|A|iOS)?\/([\d.]+)/'],
            'OPR'        => ['Opera', '/OPR\/([\d.]+)/'],
            'SamsungBrowser' => ['Samsung Internet', '/SamsungBrowser\/([\d.]+)/'],
            'YaBrowser'  => ['Yandex', '/YaBrowser\/([\d.]+)/'],
            'UCBrowser'  => ['UC Browser', '/UCBrowser\/([\d.]+)/'],
            'Firefox'    => ['Firefox', '/Firefox\/([\d.]+)/'],
            'Chrome'     => ['Chrome', '/(?:Chrome|CriOS)\/([\d.]+)/'],
            'Safari'     => ['Safari', '/Version\/([\d.]+).*Safari/'],
            'MSIE'       => ['Internet Explorer', '/(?:MSIE |rv:)([\d.]+)/'],
        ];
        foreach ($map as [$name, $regex]) {
            if (preg_match($regex, $ua, $m)) {
                $browser = $name;
                $version = $m[1] ?? null;
                break;
            }
        }

        $os = 'Other';
        $osVersion = null;
        if (preg_match('/Windows NT ([\d.]+)/', $ua, $m)) {
            $os = 'Windows';
            $osVersion = ['10.0' => '10/11', '6.3' => '8.1', '6.2' => '8', '6.1' => '7'][$m[1]] ?? $m[1];
        } elseif (preg_match('/Android ([\d.]+)/', $ua, $m)) {
            $os = 'Android';
            $osVersion = $m[1];
        } elseif (preg_match('/(?:iPhone|iPad|iPod).*?OS ([\d_]+)/', $ua, $m)) {
            $os = 'iOS';
            $osVersion = str_replace('_', '.', $m[1]);
        } elseif (preg_match('/Mac OS X ([\d_.]+)/', $ua, $m)) {
            $os = 'macOS';
            $osVersion = str_replace('_', '.', $m[1]);
        } elseif (preg_match('/CrOS/', $ua)) {
            $os = 'Chrome OS';
        } elseif (preg_match('/Ubuntu/', $ua)) {
            $os = 'Ubuntu';
        } elseif (preg_match('/Linux/', $ua)) {
            $os = 'Linux';
        }

        $device = 'desktop';
        if ($isBot) {
            $device = 'bot';
        } elseif (preg_match('/iPad|Tablet|PlayBook|Silk|(?:Android(?!.*Mobile))/i', $ua)) {
            $device = 'tablet';
        } elseif (preg_match('/Mobi|iPhone|iPod|Android.*Mobile|Windows Phone|BlackBerry|Opera Mini/i', $ua)) {
            $device = 'mobile';
        }

        return [
            'browser'         => $browser,
            'browser_version' => $version,
            'os'              => $os,
            'os_version'      => $osVersion,
            'device_type'     => $device,
            'is_bot'          => $isBot,
        ];
    }
}

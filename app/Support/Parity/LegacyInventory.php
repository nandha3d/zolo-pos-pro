<?php

namespace App\Support\Parity;

use RuntimeException;

final class LegacyInventory
{
    public const string MENU = 'main_script/application/views/userHome.php';

    public const string ALIASES = 'main_script/application/config/routes.php';

    public const string CONTROLLERS = 'docs/upgrade/feature-parity.csv';

    /**
     * @return array<string, array{target: string, source: string, access: string}>
     */
    public static function entries(): array
    {
        $entries = [];
        $handle = fopen(base_path(self::CONTROLLERS), 'r');
        if ($handle === false) {
            throw new RuntimeException('Legacy controller inventory is missing.');
        }
        try {
            fgetcsv($handle, escape: '');
            while (($row = fgetcsv($handle, escape: '')) !== false) {
                if (isset($row[0], $row[1], $row[2])) {
                    $entries[$row[0]] = ['target' => $row[1], 'source' => $row[2], 'access' => ''];
                }
            }
        } finally {
            fclose($handle);
        }

        $menu = self::source(self::MENU);
        preg_match_all('~<li\b[^>]*?\bdata-access="([a-z0-9_-]*)"[^>]*>\s*<a\b[^>]*?href="<\?php\s+echo\s+base_url\(\)\s*;?\s*\?>\s*([^"<\s]+)~is', $menu, $permissions, PREG_SET_ORDER);
        $accessByTarget = [];
        foreach ($permissions as $match) {
            $accessByTarget[$match[2]] = $match[1];
        }

        preg_match_all('~href\s*=\s*"<\?php\s+echo\s+base_url\(\)\s*;?\s*\?>\s*([^"<\s]+)~i', $menu, $links);
        foreach (array_unique($links[1]) as $link) {
            $entries['NAV-'.substr(hash('sha256', $link), 0, 12)] = [
                'target' => $link,
                'source' => self::MENU,
                'access' => $accessByTarget[$link] ?? '',
            ];
        }

        preg_match_all('~^\s*\$route\[\'([^\']+)\'\]\s*=\s*\'([^\']+)\'~m', self::source(self::ALIASES), $aliases, PREG_SET_ORDER);
        $targets = [];
        foreach ($aliases as $match) {
            if (! in_array($match[1], ['default_controller', '404_override', 'translate_uri_dashes'], true)) {
                $targets[$match[1]] = $match[2];
            }
        }
        foreach ($targets as $alias => $target) {
            $entries['ALIAS-'.substr(hash('sha256', $alias), 0, 12)] = [
                'target' => "{$alias} = {$target}",
                'source' => self::ALIASES,
                'access' => '',
            ];
        }

        return $entries;
    }

    private static function source(string $path): string
    {
        $source = file_get_contents(base_path($path));
        if ($source === false) {
            throw new RuntimeException("Cannot read legacy source {$path}.");
        }

        return $source;
    }
}

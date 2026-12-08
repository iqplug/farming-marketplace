<?php

namespace IqpBox\Services;

/**
 * v13 C5: harvest calendar. Each entry (crop, region, months, keywords matched against product names) must cite a
 * source with a link. The shop's "In season now" filter and Farm World's stall order use it. The seed holds only what
 * FAO GIEWS country briefs for Nigeria state; staff add more in Admin → Harvest calendar.
 */
final class HarvestService
{
    public static function add(int $adminId, string $crop, string $keywords, string $region, array $months, string $title, string $url): void
    {
        $crop = trim($crop); $region = trim($region); $title = trim($title); $url = trim($url);
        $months = array_values(array_unique(array_filter(array_map('intval', $months), fn($m) => $m >= 1 && $m <= 12))); sort($months);
        $kw = implode(',', array_filter(array_map(fn($k) => mb_strtolower(trim($k)), explode(',', $keywords))));
        if ($crop === '' || $region === '' || $kw === '' || !$months) throw new \DomainException('Enter the crop, the words to match in product names, the region and the months.');
        if ($title === '' || !preg_match('#^https://#', $url)) throw new \DomainException('Every entry needs a source: its title and an https link.');
        \DB::run('INSERT INTO harvest_calendar (crop, keywords, region, months, source_title, source_url, added_by) VALUES (?,?,?,?,?,?,?)
                  ON DUPLICATE KEY UPDATE keywords=VALUES(keywords), months=VALUES(months), source_title=VALUES(source_title), source_url=VALUES(source_url), added_by=VALUES(added_by)',
            [mb_substr($crop, 0, 60), mb_substr($kw, 0, 200), mb_substr($region, 0, 80), implode(',', $months), mb_substr($title, 0, 200), mb_substr($url, 0, 255), $adminId]);
    }

    public static function delete(int $id): void { \DB::run('DELETE FROM harvest_calendar WHERE id=?', [$id]); }

    public static function all(): array { return \DB::fetchAll('SELECT * FROM harvest_calendar ORDER BY crop, region'); }

    public static function inSeason(?int $month = null): array
    {
        $m = $month ?: (int)date('n');
        return array_values(array_filter(self::all(), fn($r) => in_array($m, array_map('intval', explode(',', (string)$r['months'])), true)));
    }

    public static function matches(string $productName, array $rows): bool
    {
        $n = mb_strtolower($productName);
        foreach ($rows as $r) foreach (explode(',', (string)$r['keywords']) as $k) if ($k !== '' && preg_match('/\b' . preg_quote($k, '/') . '\b/u', $n)) return true;
        return false;
    }
}

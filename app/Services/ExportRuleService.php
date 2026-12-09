<?php
declare(strict_types=1);
namespace IqpBox\Services;

/** v14 Phase 4: what each destination needs, with sources; staff edit the rules and record when they last checked them. */
final class ExportRuleService
{
    public static function all(bool $activeOnly = true): array
    {
        if (!dbTableExists('export_rules')) return [];
        $rows = \DB::fetchAll('SELECT code, flag, name, region, sort, documents, note, sources, checked_at, active FROM export_rules' . ($activeOnly ? ' WHERE active=1' : '') . ' ORDER BY sort, name');
        return array_map([self::class, 'shape'], $rows);
    }

    public static function get(string $code): ?array
    {
        $r = dbTableExists('export_rules') ? \DB::fetch('SELECT code, flag, name, region, sort, documents, note, sources, checked_at, active FROM export_rules WHERE code=?', [$code]) : null;
        return $r ? self::shape($r) : null;
    }

    /** Find a rule by code or by (part of) its name, for the AI agent's tool. */
    public static function find(string $q): ?array
    {
        $q = trim(mb_strtolower($q)); if ($q === '') return null;
        foreach (self::all() as $r) if ($r['code'] === $q || str_contains(mb_strtolower($r['name']), $q)) return $r;
        return null;
    }

    private static function shape(array $r): array
    {
        $src = json_decode((string)$r['sources'], true);
        return ['code' => $r['code'], 'flag' => $r['flag'], 'name' => $r['name'], 'region' => $r['region'], 'sort' => (int)$r['sort'],
            'documents' => array_values(array_filter(array_map('trim', explode("\n", (string)$r['documents'])))), 'note' => (string)$r['note'],
            'sources' => is_array($src) ? array_values(array_filter($src, fn($s) => is_array($s) && count($s) === 2 && preg_match('~^https://~', (string)$s[1]))) : [],
            'checked_at' => $r['checked_at'], 'active' => (int)$r['active']];
    }

    /** Admin save. Sources come as lines "Title | https://…"; anything that is not an https link is refused. */
    public static function save(string $code, array $in, int $adminId): void
    {
        $r = \DB::fetch('SELECT code FROM export_rules WHERE code=?', [$code]); if (!$r) throw new \DomainException('Unknown destination.');
        $docs = trim((string)($in['documents'] ?? '')); if ($docs === '') throw new \DomainException('List at least one document.');
        $src = [];
        foreach (preg_split('/\R/', (string)($in['sources'] ?? '')) as $line) {
            $line = trim($line); if ($line === '') continue;
            $p = array_map('trim', explode('|', $line, 2));
            if (count($p) !== 2 || !preg_match('~^https://\S+$~', $p[1])) throw new \DomainException('Write each source as "Title | https://link".');
            $src[] = [mb_substr($p[0], 0, 120), mb_substr($p[1], 0, 300)];
        }
        $before = \DB::fetch('SELECT * FROM export_rules WHERE code=?', [$code]);
        \DB::run('UPDATE export_rules SET name=?, documents=?, note=?, sources=?, active=?, checked_at=IF(?, CURDATE(), checked_at) WHERE code=?',
            [mb_substr(trim((string)($in['name'] ?? $before['name'])), 0, 80), $docs, trim((string)($in['note'] ?? '')), json_encode($src, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES), empty($in['active']) ? 0 : 1, empty($in['checked']) ? 0 : 1, $code]);
        if (function_exists('audit')) audit('export_rule.edit', 'export_rule', $code, $before, \DB::fetch('SELECT * FROM export_rules WHERE code=?', [$code]));
    }
}

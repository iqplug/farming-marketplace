<?php
use IqpBox\Services\ExportRuleService as R;
use IqpBox\Services\ExportService as EX;
// v14 Phase 4: export rules with sources; staff edits are validated; readiness per destination for a product.
return [
    'African rules are seeded with https sources and start unchecked' => function () {
        $codes = array_column(R::all(), 'code');
        foreach (['ecowas', 'aes', 'afcfta', 'ghana', 'southafrica', 'kenya', 'egypt', 'morocco'] as $c) {
            t_assert(in_array($c, $codes, true), $c . ' present');
            $r = R::get($c); t_assert(count($r['sources']) >= 1, $c . ' has a source');
            foreach ($r['sources'] as $s) t_assert(str_starts_with($s[1], 'https://'), $c . ' source is https');
            t_assert($r['region'] === 'africa', $c . ' in Africa');
        }
        t_equal(R::find('egypt')['code'], 'egypt', 'found by name');
    },
    'saving refuses a source without an https link and records the check date' => function () {
        $before = R::get('kenya');
        try {
            $msg = ''; try { R::save('kenya', ['documents' => 'A', 'sources' => 'Not a link'], 1); } catch (\DomainException $e) { $msg = $e->getMessage(); }
            t_assert(str_contains($msg, 'https'), 'bad source refused');
            R::save('kenya', ['name' => 'Kenya', 'documents' => "KEPHIS import permit\nPhytosanitary certificate", 'note' => 'n', 'sources' => 'Kenya law | https://new.kenyalaw.org/x', 'active' => 1, 'checked' => 1], 1);
            $r = R::get('kenya'); t_equal($r['documents'], ['KEPHIS import permit', 'Phytosanitary certificate'], 'documents saved');
            t_equal($r['checked_at'], date('Y-m-d'), 'checked today');
        } finally {
            \DB::run('UPDATE export_rules SET name=?, documents=?, note=?, sources=?, checked_at=?, active=? WHERE code=?', [$before['name'], implode("\n", $before['documents']), $before['note'], json_encode($before['sources'], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE), $before['checked_at'], $before['active'], 'kenya']);
        }
    },
    'readiness table shows approved, waiting and missing documents per destination' => function () {
        $i = t_db_reset_fixture(); $pid = (int)$i['products']['sellerA'][0]; $s = (int)$i['sellerA'];
        \DB::run('DELETE FROM export_documents WHERE product_id=?', [$pid]);
        \DB::run("INSERT INTO export_documents (seller_id, product_id, destination, doc_type, file, status, expires_on) VALUES (?,?,'GH','phytosanitary','uploads/export/x.pdf','approved',NULL),(?,?,'GH','origin','uploads/export/y.pdf','approved',NULL),(?,?,'EG','phytosanitary','uploads/export/z.pdf','pending',NULL)", [$s, $pid, $s, $pid, $s, $pid]);
        try {
            $t = array_column(EX::readinessTable($pid), null, 'code');
            t_assert($t['GH']['ready'], 'Ghana ready'); t_equal($t['EG']['docs'], ['phytosanitary' => 'pending', 'origin' => 'missing'], 'Egypt waiting and missing');
            t_equal($t['EG']['rule'], 'egypt', 'links to the Egypt rule'); t_assert(!$t['KE']['ready'], 'Kenya not ready');
        } finally { \DB::run('DELETE FROM export_documents WHERE product_id=?', [$pid]); }
    },
];

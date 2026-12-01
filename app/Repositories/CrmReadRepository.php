<?php

namespace IqpBox\Repositories;

final class CrmReadRepository
{
    /**
     * Contact list with aggregate counts — replaces 3 correlated subqueries per row.
     *
     * @param list<string> $where SQL fragments (without WHERE keyword)
     * @param list<mixed> $params
     */
    public function listContacts(array $where, array $params, int $limit = 120, int $offset = 0): array
    {
        $sql = 'SELECT c.*,
                    COALESCE(f.due_count, 0) AS due_followups,
                    COALESCE(n.note_count, 0) AS note_count,
                    COALESCE(l.log_count, 0) AS log_count
                 FROM crm_contacts c
                 LEFT JOIN (
                     SELECT contact_id, COUNT(*) AS due_count
                     FROM crm_followups
                     WHERE completed = 0 AND due_at <= NOW()
                     GROUP BY contact_id
                 ) f ON f.contact_id = c.id
                 LEFT JOIN (
                     SELECT contact_id, COUNT(*) AS note_count
                     FROM crm_notes
                     GROUP BY contact_id
                 ) n ON n.contact_id = c.id
                 LEFT JOIN (
                     SELECT contact_id, COUNT(*) AS log_count
                     FROM crm_logs
                     GROUP BY contact_id
                 ) l ON l.contact_id = c.id
                 WHERE ' . implode(' AND ', $where) . '
                 ORDER BY FIELD(c.pipeline_stage, "lead", "qualified", "proposal", "negotiation", "won", "lost"),
                          c.updated_at DESC, c.created_at DESC
                 LIMIT ? OFFSET ?';

        return \DB::fetchAll($sql, array_merge($params, [$limit, $offset]));
    }

    /** @return array<string, int> stage => count */
    public function pipelineCounts(): array
    {
        $rows = \DB::fetchAll(
            'SELECT pipeline_stage, COUNT(*) AS n
             FROM crm_contacts
             GROUP BY pipeline_stage'
        );
        $out = [];
        foreach ($rows as $row) {
            $out[(string)$row['pipeline_stage']] = (int)$row['n'];
        }
        return $out;
    }
}

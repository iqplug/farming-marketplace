<?php

namespace IqpBox\Repositories;

final class KpiRepository
{
    public function createMetric(array $data): void
    {
        \DB::insert(
            'INSERT INTO kpi_metrics (metric_key,metric_name,value_decimal,value_text,target_decimal,period,source) VALUES (?,?,?,?,?,?,?)',
            [
                $data['metric_key'],
                $data['metric_name'],
                $data['value_decimal'],
                $data['value_text'],
                $data['target_decimal'],
                $data['period'],
                'admin',
            ]
        );
    }
}

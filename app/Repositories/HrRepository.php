<?php

namespace IqpBox\Repositories;

final class HrRepository
{
    public function createEmployee(array $data): void
    {
        \DB::insert(
            'INSERT INTO employees (position,department,hire_date,status,location) VALUES (?,?,?,?,?)',
            [$data['position'], $data['department'], $data['hire_date'], $data['status'], $data['location']]
        );
    }

    public function createTimesheet(array $data): void
    {
        \DB::insert(
            'INSERT INTO timesheets (employee_id,work_date,hours,notes) VALUES (?,?,?,?)',
            [$data['employee_id'], $data['work_date'], $data['hours'], $data['notes']]
        );
    }

    public function createPayrollRun(array $data): void
    {
        \DB::insert(
            'INSERT INTO payroll_runs (employee_id,pay_period_start,pay_period_end,gross_pay,net_pay,status) VALUES (?,?,?,?,?,?)',
            [
                $data['employee_id'],
                $data['pay_period_start'],
                $data['pay_period_end'],
                $data['gross_pay'],
                $data['net_pay'],
                $data['status'],
            ]
        );
    }
}

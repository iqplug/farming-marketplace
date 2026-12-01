<?php

namespace IqpBox\Services;

use IqpBox\Helpers\ActionGuard;
use IqpBox\Helpers\RedirectHelper;
use IqpBox\Repositories\HrRepository;

final class HrActionService
{
    public function __construct(
        private HrRepository $hr = new HrRepository(),
    ) {
    }

    public function createEmployee(array $post): void
    {
        ActionGuard::requireTable('employees', 'HR module not installed.', '/admin/hr.php');
        $this->hr->createEmployee([
            'position' => sanitize($post['position'] ?? ''),
            'department' => sanitize($post['department'] ?? ''),
            'hire_date' => sanitize($post['hire_date'] ?? '') ?: null,
            'status' => sanitize($post['status'] ?? 'active'),
            'location' => sanitize($post['location'] ?? ''),
        ]);
        flash('success', 'Employee record created.');
        RedirectHelper::afterPost('/admin/hr.php');
    }

    public function createTimesheet(array $post): void
    {
        ActionGuard::requireTable('timesheets', 'Timesheets not available.', '/admin/hr.php');
        $this->hr->createTimesheet([
            'employee_id' => (int)($post['employee_id'] ?? 0),
            'work_date' => sanitize($post['work_date'] ?? '') ?: null,
            'hours' => (float)($post['hours'] ?? 0),
            'notes' => sanitize($post['notes'] ?? ''),
        ]);
        flash('success', 'Timesheet saved.');
        RedirectHelper::afterPost('/admin/hr.php');
    }

    public function createPayrollRun(array $post): void
    {
        ActionGuard::requireTable('payroll_runs', 'Payroll module not available.', '/admin/hr.php');
        $this->hr->createPayrollRun([
            'employee_id' => (int)($post['employee_id'] ?? 0),
            'pay_period_start' => sanitize($post['pay_period_start'] ?? '') ?: null,
            'pay_period_end' => sanitize($post['pay_period_end'] ?? '') ?: null,
            'gross_pay' => (float)($post['gross_pay'] ?? 0),
            'net_pay' => (float)($post['net_pay'] ?? 0),
            'status' => sanitize($post['status'] ?? 'pending'),
        ]);
        flash('success', 'Payroll run created.');
        RedirectHelper::afterPost('/admin/hr.php');
    }
}

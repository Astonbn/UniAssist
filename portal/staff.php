<?php
require __DIR__ . '/../app/bootstrap.php';

use UniAssist\Core\Crud;

Crud::run(array(
    'title' => 'Staff records', 'singular' => 'Staff record', 'entity' => 'staff record', 'active' => 'portal/staff.php', 'self' => 'portal/staff.php',
    'table' => 'staff_profiles', 'view_perm' => 'hr.manage', 'manage_perm' => 'hr.manage',
    'intro' => 'Link a staff member\'s user account to their HR details. Create the user account first under Users.',
    'select' => 't.id, t.staff_number, t.job_title, t.employment_type, t.hire_date, t.contract_end, t.status, u.full_name, d.name AS department_name',
    'joins' => ' JOIN users u ON u.id = t.user_id LEFT JOIN departments d ON d.id = t.department_id', 'order' => 'u.full_name', 'search' => array('t.staff_number', 'u.full_name', 't.job_title'),
    'columns' => array(array('staff_number', 'Staff no'), array('full_name', 'Name'), array('job_title', 'Job title'), array('department_name', 'Department'), array('employment_type', 'Type'), array('hire_date', 'Hired', 'date'), array('status', 'Status')),
    'fields' => array(
        array('name' => 'user_id', 'label' => 'User account', 'type' => 'select', 'required' => true, 'options_sql' => "SELECT u.id, CONCAT(u.full_name, ' (', u.username, ')') FROM users u WHERE u.status = 'active' AND NOT EXISTS (SELECT 1 FROM students s WHERE s.user_id = u.id) ORDER BY u.full_name"),
        array('name' => 'staff_number', 'label' => 'Staff number', 'type' => 'text', 'required' => true, 'max' => 20, 'upper' => true),
        array('name' => 'job_title', 'label' => 'Job title', 'type' => 'text', 'required' => true, 'max' => 120),
        array('name' => 'department_id', 'label' => 'Department', 'type' => 'select', 'nullable' => true, 'blank' => 'None', 'options_sql' => 'SELECT id, name FROM departments WHERE is_active = 1 ORDER BY name'),
        array('name' => 'employment_type', 'label' => 'Employment type', 'type' => 'select', 'required' => true, 'options' => array('permanent' => 'Permanent', 'contract' => 'Contract', 'part_time' => 'Part-time')),
        array('name' => 'hire_date', 'label' => 'Hire date', 'type' => 'date', 'required' => true),
        array('name' => 'contract_end', 'label' => 'Contract end', 'type' => 'date', 'nullable' => true),
        array('name' => 'status', 'label' => 'Status', 'type' => 'select', 'required' => true, 'options' => array('active' => 'Active', 'on_leave' => 'On leave', 'terminated' => 'Terminated')),
    ),
    'validate' => function ($data, $id) {
        if (!empty($data['contract_end']) && !empty($data['hire_date']) && $data['contract_end'] < $data['hire_date']) {
            return array('contract_end' => 'The contract cannot end before the hire date.');
        }
        return array();
    },
));

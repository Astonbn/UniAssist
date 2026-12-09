<?php
require __DIR__ . '/../app/bootstrap.php';

use UniAssist\Core\Crud;

Crud::run(array(
    'title' => 'Leave types', 'singular' => 'Leave type', 'entity' => 'leave type', 'active' => 'portal/leave-types.php', 'self' => 'portal/leave-types.php',
    'table' => 'leave_types', 'view_perm' => 'hr.manage', 'manage_perm' => 'hr.manage',
    'select' => 't.id, t.name, t.days_per_year, t.is_active', 'order' => 't.name', 'search' => array('t.name'),
    'columns' => array(array('name', 'Leave type'), array('days_per_year', 'Working days per year'), array('is_active', 'Status', 'bool')),
    'fields' => array(
        array('name' => 'name', 'label' => 'Name', 'type' => 'text', 'required' => true, 'max' => 80),
        array('name' => 'days_per_year', 'label' => 'Working days per year', 'type' => 'number', 'required' => true, 'min' => 0, 'max' => 365),
        array('name' => 'is_active', 'label' => 'Active', 'type' => 'bool', 'default' => 1),
    ),
));

<?php
require __DIR__ . '/../app/bootstrap.php';

use UniAssist\Core\Crud;

Crud::run(array(
    'title' => 'Departments', 'singular' => 'Department', 'entity' => 'department', 'active' => 'portal/departments.php', 'self' => 'portal/departments.php',
    'table' => 'departments', 'view_perm' => 'structure.view', 'manage_perm' => 'structure.manage',
    'select' => 't.id, t.code, t.name, f.name AS faculty_name, t.is_active', 'joins' => 'JOIN faculties f ON f.id = t.faculty_id',
    'order' => 'f.name, t.name', 'search' => array('t.code', 't.name', 'f.name'),
    'columns' => array(array('code', 'Code'), array('name', 'Department'), array('faculty_name', 'Faculty'), array('is_active', 'Status', 'bool')),
    'fields' => array(
        array('name' => 'faculty_id', 'label' => 'Faculty', 'type' => 'select', 'required' => true, 'options_sql' => 'SELECT id, name FROM faculties ORDER BY name'),
        array('name' => 'code', 'label' => 'Code', 'type' => 'text', 'required' => true, 'max' => 12, 'upper' => true, 'pattern' => '/^[A-Za-z0-9-]{2,12}$/', 'pattern_msg' => 'Use 2-12 letters, digits or hyphens.'),
        array('name' => 'name', 'label' => 'Department name', 'type' => 'text', 'required' => true, 'max' => 150),
        array('name' => 'head_user_id', 'label' => 'Head of department', 'type' => 'select', 'nullable' => true, 'blank' => '- none -',
            'options_sql' => "SELECT id, CONCAT(full_name, ' (', username, ')') FROM users WHERE status = 'active' ORDER BY full_name"),
        array('name' => 'is_active', 'label' => 'Active', 'type' => 'bool', 'default' => 1),
    ),
));

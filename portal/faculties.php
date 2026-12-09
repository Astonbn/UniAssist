<?php
require __DIR__ . '/../app/bootstrap.php';

use UniAssist\Core\Crud;

Crud::run(array(
    'title' => 'Faculties', 'singular' => 'Faculty', 'entity' => 'faculty', 'active' => 'portal/faculties.php', 'self' => 'portal/faculties.php',
    'table' => 'faculties', 'view_perm' => 'structure.view', 'manage_perm' => 'structure.manage',
    'select' => 't.id, t.code, t.name, t.is_active', 'order' => 't.name', 'search' => array('t.code', 't.name'),
    'columns' => array(array('code', 'Code'), array('name', 'Faculty'), array('is_active', 'Status', 'bool')),
    'fields' => array(
        array('name' => 'code', 'label' => 'Code', 'type' => 'text', 'required' => true, 'max' => 12, 'upper' => true, 'pattern' => '/^[A-Za-z0-9-]{2,12}$/', 'pattern_msg' => 'Use 2-12 letters, digits or hyphens.'),
        array('name' => 'name', 'label' => 'Faculty name', 'type' => 'text', 'required' => true, 'max' => 150),
        array('name' => 'description', 'label' => 'Description (shown on the public website)', 'type' => 'textarea', 'max' => 1000),
        array('name' => 'dean_user_id', 'label' => 'Dean', 'type' => 'select', 'nullable' => true, 'blank' => '- none -',
            'options_sql' => "SELECT id, CONCAT(full_name, ' (', username, ')') FROM users WHERE status = 'active' ORDER BY full_name"),
        array('name' => 'is_active', 'label' => 'Active (shown on the website)', 'type' => 'bool', 'default' => 1),
    ),
));

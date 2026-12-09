<?php
require __DIR__ . '/../app/bootstrap.php';

use UniAssist\Core\Crud;

Crud::run(array(
    'title' => 'Hostels', 'singular' => 'Hostel', 'entity' => 'hostel', 'active' => 'portal/hostels.php', 'self' => 'portal/hostels.php',
    'table' => 'hostels', 'view_perm' => 'accommodation.manage', 'manage_perm' => 'accommodation.manage',
    'select' => 't.id, t.code, t.name, t.gender, t.is_active', 'order' => 't.code', 'search' => array('t.code', 't.name'),
    'columns' => array(array('code', 'Code'), array('name', 'Hostel'), array('gender', 'For'), array('is_active', 'Status', 'bool')),
    'fields' => array(
        array('name' => 'code', 'label' => 'Code', 'type' => 'text', 'required' => true, 'max' => 16, 'upper' => true, 'pattern' => '/^[A-Za-z0-9-]{1,16}$/', 'pattern_msg' => 'Use letters, digits or hyphens.'),
        array('name' => 'name', 'label' => 'Hostel name', 'type' => 'text', 'required' => true, 'max' => 120),
        array('name' => 'gender', 'label' => 'For', 'type' => 'select', 'required' => true, 'options' => array('female' => 'Female students', 'male' => 'Male students', 'mixed' => 'Mixed')),
        array('name' => 'is_active', 'label' => 'Active', 'type' => 'bool', 'default' => 1),
    ),
));

<?php
require __DIR__ . '/../app/bootstrap.php';

use UniAssist\Core\Crud;

Crud::run(array(
    'title' => 'Courses', 'singular' => 'Course', 'entity' => 'course', 'active' => 'portal/courses.php', 'self' => 'portal/courses.php',
    'table' => 'courses', 'view_perm' => 'structure.view', 'manage_perm' => 'courses.manage',
    'select' => 't.id, t.code, t.title, d.name AS department_name, t.credits, t.is_active', 'joins' => 'JOIN departments d ON d.id = t.department_id',
    'order' => 't.code', 'search' => array('t.code', 't.title', 'd.name'),
    'columns' => array(array('code', 'Code'), array('title', 'Title'), array('department_name', 'Department'), array('credits', 'Credits'), array('is_active', 'Status', 'bool')),
    'fields' => array(
        array('name' => 'code', 'label' => 'Course code', 'type' => 'text', 'required' => true, 'max' => 16, 'upper' => true, 'pattern' => '/^[A-Za-z0-9-]{2,16}$/', 'pattern_msg' => 'Use 2-16 letters, digits or hyphens.'),
        array('name' => 'title', 'label' => 'Course title', 'type' => 'text', 'required' => true, 'max' => 180),
        array('name' => 'department_id', 'label' => 'Department', 'type' => 'select', 'required' => true, 'options_sql' => 'SELECT id, name FROM departments ORDER BY name'),
        array('name' => 'credits', 'label' => 'Credit units', 'type' => 'number', 'required' => true, 'min' => 1, 'max' => 30, 'default' => '3'),
        array('name' => 'description', 'label' => 'Description', 'type' => 'textarea', 'max' => 1000),
        array('name' => 'is_active', 'label' => 'Active', 'type' => 'bool', 'default' => 1),
    ),
));

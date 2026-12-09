<?php
require __DIR__ . '/../app/bootstrap.php';

use UniAssist\Core\Crud;

$levels = array('certificate' => 'Certificate', 'diploma' => 'Diploma', 'bachelor' => 'Bachelor', 'postgraduate_diploma' => 'Postgraduate diploma', 'masters' => 'Masters', 'doctorate' => 'Doctorate');
Crud::run(array(
    'title' => 'Programmes', 'singular' => 'Programme', 'entity' => 'programme', 'active' => 'portal/programmes.php', 'self' => 'portal/programmes.php',
    'table' => 'programmes', 'view_perm' => 'structure.view', 'manage_perm' => 'structure.manage',
    'select' => 't.id, t.code, t.name, t.level, t.duration_years, d.name AS department_name, t.is_active',
    'joins' => 'JOIN departments d ON d.id = t.department_id', 'order' => 't.name', 'search' => array('t.code', 't.name', 'd.name'),
    'columns' => array(array('code', 'Code'), array('name', 'Programme'), array('level', 'Level', 'map', $levels), array('duration_years', 'Years'), array('department_name', 'Department'), array('is_active', 'Status', 'bool')),
    'fields' => array(
        array('name' => 'department_id', 'label' => 'Department', 'type' => 'select', 'required' => true,
            'options_sql' => "SELECT d.id, CONCAT(d.name, ' (', f.code, ')') FROM departments d JOIN faculties f ON f.id = d.faculty_id ORDER BY d.name"),
        array('name' => 'code', 'label' => 'Programme code', 'type' => 'text', 'required' => true, 'max' => 16, 'upper' => true, 'pattern' => '/^[A-Za-z0-9-]{2,16}$/', 'pattern_msg' => 'Use 2-16 letters, digits or hyphens.'),
        array('name' => 'name', 'label' => 'Programme name', 'type' => 'text', 'required' => true, 'max' => 180),
        array('name' => 'level', 'label' => 'Level', 'type' => 'select', 'required' => true, 'options' => $levels, 'default' => 'bachelor'),
        array('name' => 'duration_years', 'label' => 'Duration (years)', 'type' => 'number', 'required' => true, 'min' => 0.5, 'max' => 10, 'step' => '0.5', 'default' => '4'),
        array('name' => 'study_modes', 'label' => 'Study modes', 'type' => 'set', 'required' => true, 'options' => array('full_time' => 'Full time', 'part_time' => 'Part time', 'distance' => 'Distance'), 'default' => 'full_time'),
        array('name' => 'total_credits', 'label' => 'Total credit units', 'type' => 'number', 'min' => 0, 'max' => 2000, 'default' => '0'),
        array('name' => 'entry_requirements', 'label' => 'Entry requirements (shown on the Admissions page)', 'type' => 'textarea', 'max' => 1500),
        array('name' => 'description', 'label' => 'Description', 'type' => 'textarea', 'max' => 1500),
        array('name' => 'is_active', 'label' => 'Active (shown on the website)', 'type' => 'bool', 'default' => 1),
    ),
));

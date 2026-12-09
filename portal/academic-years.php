<?php
require __DIR__ . '/../app/bootstrap.php';

use UniAssist\Core\Crud;

Crud::run(array(
    'title' => 'Academic years', 'singular' => 'Academic year', 'entity' => 'academic_year', 'active' => 'portal/academic-years.php', 'self' => 'portal/academic-years.php',
    'table' => 'academic_years', 'view_perm' => 'structure.view', 'manage_perm' => 'structure.manage',
    'select' => 't.id, t.name, t.start_date, t.end_date, t.is_current', 'order' => 't.start_date DESC', 'search' => array('t.name'),
    'columns' => array(array('name', 'Academic year'), array('start_date', 'Starts', 'date'), array('end_date', 'Ends', 'date'), array('is_current', 'Current', 'yesno')),
    'fields' => array(
        array('name' => 'name', 'label' => 'Name (for example 2026/2027)', 'type' => 'text', 'required' => true, 'max' => 20, 'pattern' => '/^\\d{4}\\/\\d{4}$/', 'pattern_msg' => 'Use the format 2026/2027.'),
        array('name' => 'start_date', 'label' => 'Start date', 'type' => 'date', 'required' => true),
        array('name' => 'end_date', 'label' => 'End date', 'type' => 'date', 'required' => true),
        array('name' => 'is_current', 'label' => 'This is the current academic year', 'type' => 'bool'),
    ),
    'validate' => function ($d) {
        return $d['end_date'] <= $d['start_date'] ? array('end_date' => 'The end date must be after the start date.') : null;
    },
    'after_save' => function ($pdo, $id, $d) {
        if ((int) $d['is_current'] === 1) {
            $pdo->prepare('UPDATE academic_years SET is_current = 0 WHERE id <> ?')->execute(array($id));
        }
    },
));

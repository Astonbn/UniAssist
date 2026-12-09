<?php
require __DIR__ . '/../app/bootstrap.php';

use UniAssist\Core\Crud;

Crud::run(array(
    'title' => 'Grading scale', 'singular' => 'Grade', 'entity' => 'grade_scale', 'active' => 'portal/grade-scale.php', 'self' => 'portal/grade-scale.php',
    'table' => 'grade_scale', 'view_perm' => 'results.view', 'manage_perm' => 'grades.manage',
    'select' => 't.id, t.min_mark, t.grade, t.points, t.is_pass', 'order' => 't.min_mark DESC', 'search' => array('t.grade'),
    'intro' => 'A final mark receives the grade with the highest minimum mark that it reaches. Keep one grade with minimum 0. Changes affect results computed afterwards; published results are not recalculated.',
    'columns' => array(array('min_mark', 'From mark'), array('grade', 'Grade'), array('points', 'Grade points'), array('is_pass', 'Pass', 'yesno')),
    'fields' => array(
        array('name' => 'min_mark', 'label' => 'Minimum mark (0-100)', 'type' => 'number', 'required' => true, 'min' => 0, 'max' => 100, 'step' => '0.5'),
        array('name' => 'grade', 'label' => 'Grade', 'type' => 'text', 'required' => true, 'max' => 4, 'upper' => true),
        array('name' => 'points', 'label' => 'Grade points', 'type' => 'number', 'required' => true, 'min' => 0, 'max' => 9, 'step' => '0.1', 'default' => '0'),
        array('name' => 'is_pass', 'label' => 'This is a pass', 'type' => 'bool', 'default' => 1),
    ),
));

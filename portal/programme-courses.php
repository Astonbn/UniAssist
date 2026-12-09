<?php
require __DIR__ . '/../app/bootstrap.php';

use UniAssist\Core\Crud;

Crud::run(array(
    'title' => 'Programme courses', 'singular' => 'Programme course', 'entity' => 'programme_course', 'active' => 'portal/programme-courses.php', 'self' => 'portal/programme-courses.php',
    'table' => 'programme_courses', 'view_perm' => 'structure.view', 'manage_perm' => 'courses.manage',
    'select' => 't.id, p.code AS programme_code, c.code AS course_code, c.title, t.year_of_study, t.semester_no, t.is_core',
    'joins' => 'JOIN programmes p ON p.id = t.programme_id JOIN courses c ON c.id = t.course_id',
    'order' => 'p.code, t.year_of_study, t.semester_no, c.code', 'search' => array('p.code', 'p.name', 'c.code', 'c.title'),
    'intro' => 'Students can only register for courses that belong to their programme.',
    'columns' => array(array('programme_code', 'Programme'), array('course_code', 'Course'), array('title', 'Title'), array('year_of_study', 'Year'), array('semester_no', 'Semester'), array('is_core', 'Core', 'yesno')),
    'fields' => array(
        array('name' => 'programme_id', 'label' => 'Programme', 'type' => 'select', 'required' => true, 'options_sql' => 'SELECT id, CONCAT(code, " - ", name) FROM programmes ORDER BY code'),
        array('name' => 'course_id', 'label' => 'Course', 'type' => 'select', 'required' => true, 'options_sql' => 'SELECT id, CONCAT(code, " - ", title) FROM courses ORDER BY code'),
        array('name' => 'year_of_study', 'label' => 'Year of study', 'type' => 'number', 'required' => true, 'min' => 1, 'max' => 8, 'default' => '1'),
        array('name' => 'semester_no', 'label' => 'Semester number', 'type' => 'number', 'required' => true, 'min' => 1, 'max' => 3, 'default' => '1'),
        array('name' => 'is_core', 'label' => 'Core (compulsory) course', 'type' => 'bool', 'default' => 1),
    ),
));

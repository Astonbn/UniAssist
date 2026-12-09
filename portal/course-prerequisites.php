<?php
require __DIR__ . '/../app/bootstrap.php';

use UniAssist\Core\Crud;

Crud::run(array(
    'title' => 'Course prerequisites', 'singular' => 'Prerequisite', 'entity' => 'course_prerequisite', 'active' => 'portal/course-prerequisites.php', 'self' => 'portal/course-prerequisites.php',
    'table' => 'course_prerequisites', 'view_perm' => 'structure.view', 'manage_perm' => 'courses.manage',
    'select' => 't.id, c.code AS course_code, c.title AS course_title, q.code AS pre_code, q.title AS pre_title',
    'joins' => 'JOIN courses c ON c.id = t.course_id JOIN courses q ON q.id = t.prerequisite_course_id',
    'order' => 'c.code, q.code', 'search' => array('c.code', 'c.title', 'q.code', 'q.title'),
    'intro' => 'A student can register for a course only after passing its prerequisites (a pass is recorded by the results module).',
    'columns' => array(array('course_code', 'Course'), array('course_title', 'Title'), array('pre_code', 'Requires'), array('pre_title', 'Prerequisite title')),
    'fields' => array(
        array('name' => 'course_id', 'label' => 'Course', 'type' => 'select', 'required' => true, 'options_sql' => 'SELECT id, CONCAT(code, " - ", title) FROM courses ORDER BY code'),
        array('name' => 'prerequisite_course_id', 'label' => 'Must have passed', 'type' => 'select', 'required' => true, 'options_sql' => 'SELECT id, CONCAT(code, " - ", title) FROM courses ORDER BY code'),
    ),
    'validate' => function (array $d) {
        return isset($d['course_id'], $d['prerequisite_course_id']) && (int) $d['course_id'] === (int) $d['prerequisite_course_id'] ? array('prerequisite_course_id' => 'A course cannot be its own prerequisite.') : array();
    },
));

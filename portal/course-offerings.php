<?php
require __DIR__ . '/../app/bootstrap.php';

use UniAssist\Core\Crud;

Crud::run(array(
    'title' => 'Course offerings', 'singular' => 'Course offering', 'entity' => 'course_offering', 'active' => 'portal/course-offerings.php', 'self' => 'portal/course-offerings.php',
    'table' => 'course_offerings', 'view_perm' => 'structure.view', 'manage_perm' => 'offerings.manage',
    'select' => 't.id, c.code, c.title, y.name AS year_name, s.name AS semester_name, t.capacity, t.is_open, (SELECT COUNT(*) FROM course_registrations r WHERE r.offering_id = t.id AND r.status = \'registered\') AS registered',
    'joins' => 'JOIN courses c ON c.id = t.course_id JOIN semesters s ON s.id = t.semester_id JOIN academic_years y ON y.id = s.academic_year_id',
    'order' => 'y.start_date DESC, s.start_date, c.code', 'search' => array('c.code', 'c.title', 's.name', 'y.name'),
    'intro' => 'A course is offered in a semester. Students register for offerings while the semester\'s registration period is open. Capacity 0 means no limit.',
    'columns' => array(array('code', 'Course'), array('title', 'Title'), array('year_name', 'Year'), array('semester_name', 'Semester'), array('capacity', 'Capacity'), array('registered', 'Registered'), array('is_open', 'Open', 'yesno')),
    'fields' => array(
        array('name' => 'course_id', 'label' => 'Course', 'type' => 'select', 'required' => true, 'options_sql' => 'SELECT id, CONCAT(code, " - ", title) FROM courses WHERE is_active = 1 ORDER BY code'),
        array('name' => 'semester_id', 'label' => 'Semester', 'type' => 'select', 'required' => true, 'options_sql' => 'SELECT s.id, CONCAT(y.name, " - ", s.name) FROM semesters s JOIN academic_years y ON y.id = s.academic_year_id ORDER BY y.start_date DESC, s.start_date'),
        array('name' => 'capacity', 'label' => 'Capacity (0 = no limit)', 'type' => 'number', 'required' => true, 'min' => 0, 'max' => 5000, 'default' => '0'),
        array('name' => 'is_open', 'label' => 'Open for registration', 'type' => 'bool', 'default' => 1),
    ),
));

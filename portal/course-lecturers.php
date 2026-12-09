<?php
require __DIR__ . '/../app/bootstrap.php';

use UniAssist\Core\Crud;

Crud::run(array(
    'title' => 'Lecturer assignments', 'singular' => 'Lecturer assignment', 'entity' => 'course_lecturer', 'active' => 'portal/course-lecturers.php', 'self' => 'portal/course-lecturers.php',
    'table' => 'course_lecturers', 'view_perm' => 'timetable.view', 'manage_perm' => 'teaching.assign',
    'select' => 't.id, c.code, c.title, y.name AS year_name, s.name AS semester_name, u.full_name, t.is_lead',
    'joins' => 'JOIN course_offerings o ON o.id = t.offering_id JOIN courses c ON c.id = o.course_id JOIN semesters s ON s.id = o.semester_id JOIN academic_years y ON y.id = s.academic_year_id JOIN users u ON u.id = t.user_id',
    'order' => 'y.start_date DESC, s.start_date, c.code', 'search' => array('c.code', 'c.title', 'u.full_name'),
    'intro' => 'Only an assigned lecturer can take attendance and enter marks for a course offering.',
    'columns' => array(array('code', 'Course'), array('title', 'Title'), array('year_name', 'Year'), array('semester_name', 'Semester'), array('full_name', 'Lecturer'), array('is_lead', 'Lead', 'yesno')),
    'fields' => array(
        array('name' => 'offering_id', 'label' => 'Course offering', 'type' => 'select', 'required' => true,
            'options_sql' => 'SELECT o.id, CONCAT(c.code, " - ", c.title, " (", y.name, " ", s.name, ")") FROM course_offerings o JOIN courses c ON c.id = o.course_id JOIN semesters s ON s.id = o.semester_id JOIN academic_years y ON y.id = s.academic_year_id ORDER BY y.start_date DESC, s.start_date, c.code'),
        array('name' => 'user_id', 'label' => 'Lecturer', 'type' => 'select', 'required' => true,
            'options_sql' => "SELECT u.id, CONCAT(u.full_name, ' (', u.username, ')') FROM users u JOIN user_roles ur ON ur.user_id = u.id JOIN roles r ON r.id = ur.role_id WHERE r.role_key = 'lecturer' AND u.status = 'active' GROUP BY u.id, u.full_name, u.username ORDER BY u.full_name"),
        array('name' => 'is_lead', 'label' => 'Lead lecturer', 'type' => 'bool', 'default' => 1),
    ),
));

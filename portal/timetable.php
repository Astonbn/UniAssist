<?php
require __DIR__ . '/../app/bootstrap.php';

use UniAssist\Core\Crud;
use UniAssist\Modules\Teaching;

Crud::run(array(
    'title' => 'Timetable slots', 'singular' => 'Timetable slot', 'entity' => 'timetable_slot', 'active' => 'portal/timetable.php', 'self' => 'portal/timetable.php',
    'table' => 'timetable_slots', 'view_perm' => 'timetable.view', 'manage_perm' => 'timetable.manage',
    'select' => "t.id, c.code, y.name AS year_name, s.name AS semester_name, t.day_of_week, CONCAT(TIME_FORMAT(t.start_time,'%H:%i'), '-', TIME_FORMAT(t.end_time,'%H:%i')) AS time_range, v.code AS venue_code, u.full_name AS lecturer_name, t.slot_type",
    'joins' => 'JOIN course_offerings o ON o.id = t.offering_id JOIN courses c ON c.id = o.course_id JOIN semesters s ON s.id = o.semester_id JOIN academic_years y ON y.id = s.academic_year_id JOIN venues v ON v.id = t.venue_id LEFT JOIN users u ON u.id = t.lecturer_user_id',
    'order' => 'y.start_date DESC, s.start_date, t.day_of_week, t.start_time', 'search' => array('c.code', 'c.title', 'v.code', 'u.full_name'),
    'intro' => 'Saving is refused when the venue or the lecturer is already booked at that time, or when two core courses of the same programme and year would overlap.',
    'columns' => array(array('code', 'Course'), array('year_name', 'Year'), array('semester_name', 'Semester'), array('day_of_week', 'Day', 'map', Teaching::DAYS), array('time_range', 'Time'), array('venue_code', 'Venue'), array('lecturer_name', 'Lecturer'), array('slot_type', 'Type')),
    'fields' => array(
        array('name' => 'offering_id', 'label' => 'Course offering', 'type' => 'select', 'required' => true,
            'options_sql' => 'SELECT o.id, CONCAT(c.code, " - ", c.title, " (", y.name, " ", s.name, ")") FROM course_offerings o JOIN courses c ON c.id = o.course_id JOIN semesters s ON s.id = o.semester_id JOIN academic_years y ON y.id = s.academic_year_id ORDER BY y.start_date DESC, s.start_date, c.code'),
        array('name' => 'venue_id', 'label' => 'Venue', 'type' => 'select', 'required' => true, 'options_sql' => 'SELECT id, CONCAT(code, " - ", name, " (", capacity, " seats)") FROM venues WHERE is_active = 1 ORDER BY code'),
        array('name' => 'lecturer_user_id', 'label' => 'Lecturer (must be assigned to the offering)', 'type' => 'select', 'nullable' => true, 'blank' => '- none -',
            'options_sql' => "SELECT u.id, u.full_name FROM users u JOIN user_roles ur ON ur.user_id = u.id JOIN roles r ON r.id = ur.role_id WHERE r.role_key = 'lecturer' AND u.status = 'active' GROUP BY u.id, u.full_name ORDER BY u.full_name"),
        array('name' => 'day_of_week', 'label' => 'Day', 'type' => 'select', 'required' => true, 'options' => Teaching::DAYS, 'default' => '1'),
        array('name' => 'start_time', 'label' => 'Starts (HH:MM)', 'type' => 'text', 'required' => true, 'max' => 8, 'pattern' => '/^\d{1,2}:\d{2}(:\d{2})?$/', 'pattern_msg' => 'Enter the time as HH:MM, for example 08:00.'),
        array('name' => 'end_time', 'label' => 'Ends (HH:MM)', 'type' => 'text', 'required' => true, 'max' => 8, 'pattern' => '/^\d{1,2}:\d{2}(:\d{2})?$/', 'pattern_msg' => 'Enter the time as HH:MM, for example 10:00.'),
        array('name' => 'slot_type', 'label' => 'Type', 'type' => 'select', 'required' => true, 'options' => array('lecture' => 'Lecture', 'tutorial' => 'Tutorial', 'practical' => 'Practical'), 'default' => 'lecture'),
    ),
    'validate' => function (array $d, $id = 0) {
        $err = Teaching::slotProblems($d['offering_id'], $d['venue_id'], $d['lecturer_user_id'], $d['day_of_week'], $d['start_time'], $d['end_time'], $id);
        if (!$err && !empty($d['lecturer_user_id']) && !Teaching::isAssigned($d['lecturer_user_id'], $d['offering_id'])) {
            $err['lecturer_user_id'] = 'This lecturer is not assigned to the offering. Assign the lecturer first (Lecturer assignments).';
        }
        return $err;
    },
));

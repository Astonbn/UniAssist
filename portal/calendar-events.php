<?php
require __DIR__ . '/../app/bootstrap.php';

use UniAssist\Core\Crud;

Crud::run(array(
    'title' => 'Academic calendar', 'singular' => 'Calendar event', 'entity' => 'calendar_event', 'active' => 'portal/calendar-events.php', 'self' => 'portal/calendar-events.php',
    'table' => 'academic_calendar', 'view_perm' => 'calendar.manage', 'manage_perm' => 'calendar.manage',
    'select' => 't.id, t.event_name, t.event_date, t.academic_year, t.event_description', 'order' => 't.event_date DESC', 'search' => array('t.event_name', 't.academic_year'),
    'intro' => 'These dates appear on the public Calendar page and are used by the student assistant when students ask about key dates.',
    'columns' => array(array('event_name', 'Event'), array('event_date', 'Date', 'date'), array('academic_year', 'Academic year'), array('event_description', 'Details', 'short')),
    'fields' => array(
        array('name' => 'event_name', 'label' => 'Event', 'type' => 'text', 'required' => true, 'max' => 150),
        array('name' => 'event_date', 'label' => 'Date', 'type' => 'date', 'required' => true),
        array('name' => 'academic_year', 'label' => 'Academic year (for example 2026/2027)', 'type' => 'text', 'required' => true, 'max' => 20, 'pattern' => '/^\\d{4}\\/\\d{4}$/', 'pattern_msg' => 'Use the format 2026/2027.'),
        array('name' => 'event_description', 'label' => 'Details', 'type' => 'textarea', 'max' => 500, 'rows' => 3),
    ),
));

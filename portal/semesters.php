<?php
require __DIR__ . '/../app/bootstrap.php';

use UniAssist\Core\Crud;

Crud::run(array(
    'title' => 'Semesters', 'singular' => 'Semester', 'entity' => 'semester', 'active' => 'portal/semesters.php', 'self' => 'portal/semesters.php',
    'table' => 'semesters', 'view_perm' => 'structure.view', 'manage_perm' => 'structure.manage',
    'select' => 't.id, y.name AS year_name, t.name, t.start_date, t.end_date, t.registration_opens, t.registration_closes, t.is_current',
    'joins' => 'JOIN academic_years y ON y.id = t.academic_year_id', 'order' => 'y.start_date DESC, t.start_date', 'search' => array('t.name', 'y.name'),
    'intro' => 'The registration period set here decides when students may register for courses (Phase 2).',
    'columns' => array(array('year_name', 'Academic year'), array('name', 'Semester'), array('start_date', 'Starts', 'date'), array('end_date', 'Ends', 'date'),
        array('registration_opens', 'Registration opens', 'date'), array('registration_closes', 'Registration closes', 'date'), array('is_current', 'Current', 'yesno')),
    'fields' => array(
        array('name' => 'academic_year_id', 'label' => 'Academic year', 'type' => 'select', 'required' => true, 'options_sql' => 'SELECT id, name FROM academic_years ORDER BY start_date DESC'),
        array('name' => 'name', 'label' => 'Semester name', 'type' => 'text', 'required' => true, 'max' => 40),
        array('name' => 'start_date', 'label' => 'Start date', 'type' => 'date', 'required' => true),
        array('name' => 'end_date', 'label' => 'End date', 'type' => 'date', 'required' => true),
        array('name' => 'registration_opens', 'label' => 'Registration opens', 'type' => 'date'),
        array('name' => 'registration_closes', 'label' => 'Registration closes', 'type' => 'date'),
        array('name' => 'is_current', 'label' => 'This is the current semester', 'type' => 'bool'),
    ),
    'validate' => function ($d) {
        $e = array();
        if ($d['end_date'] <= $d['start_date']) {
            $e['end_date'] = 'The end date must be after the start date.';
        }
        if ($d['registration_opens'] && $d['registration_closes'] && $d['registration_closes'] < $d['registration_opens']) {
            $e['registration_closes'] = 'Registration cannot close before it opens.';
        }
        return $e ? $e : null;
    },
    'after_save' => function ($pdo, $id, $d) {
        if ((int) $d['is_current'] === 1) {
            $pdo->prepare('UPDATE semesters SET is_current = 0 WHERE id <> ?')->execute(array($id));
        }
    },
));

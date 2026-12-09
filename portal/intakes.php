<?php
require __DIR__ . '/../app/bootstrap.php';

use UniAssist\Core\Crud;

Crud::run(array(
    'title' => 'Admission intakes', 'singular' => 'Intake', 'entity' => 'intake', 'active' => 'portal/intakes.php', 'self' => 'portal/intakes.php',
    'table' => 'intakes', 'view_perm' => 'applications.view', 'manage_perm' => 'intakes.manage',
    'select' => 't.id, t.name, y.name AS year_name, t.opens_on, t.closes_on, t.is_active', 'joins' => 'JOIN academic_years y ON y.id = t.academic_year_id',
    'order' => 't.opens_on DESC', 'search' => array('t.name', 'y.name'),
    'intro' => 'Applications can only be started and submitted while an intake is active and today is between its opening and closing dates.',
    'columns' => array(array('name', 'Intake'), array('year_name', 'Academic year'), array('opens_on', 'Opens', 'date'), array('closes_on', 'Closes', 'date'), array('is_active', 'Active', 'bool')),
    'fields' => array(
        array('name' => 'name', 'label' => 'Intake name', 'type' => 'text', 'required' => true, 'max' => 80),
        array('name' => 'academic_year_id', 'label' => 'Academic year', 'type' => 'select', 'required' => true, 'options_sql' => 'SELECT id, name FROM academic_years ORDER BY start_date DESC'),
        array('name' => 'opens_on', 'label' => 'Applications open on', 'type' => 'date', 'required' => true),
        array('name' => 'closes_on', 'label' => 'Applications close on', 'type' => 'date', 'required' => true),
        array('name' => 'is_active', 'label' => 'Active', 'type' => 'bool', 'default' => 1),
    ),
    'validate' => function (array $d) {
        return $d['closes_on'] !== null && $d['opens_on'] !== null && $d['closes_on'] < $d['opens_on'] ? array('closes_on' => 'The closing date must be on or after the opening date.') : array();
    },
));

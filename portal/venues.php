<?php
require __DIR__ . '/../app/bootstrap.php';

use UniAssist\Core\Crud;

Crud::run(array(
    'title' => 'Venues', 'singular' => 'Venue', 'entity' => 'venue', 'active' => 'portal/venues.php', 'self' => 'portal/venues.php',
    'table' => 'venues', 'view_perm' => 'timetable.view', 'manage_perm' => 'venues.manage',
    'select' => 't.id, t.code, t.name, t.capacity, t.is_active', 'order' => 't.code', 'search' => array('t.code', 't.name'),
    'columns' => array(array('code', 'Code'), array('name', 'Venue'), array('capacity', 'Seats'), array('is_active', 'Status', 'bool')),
    'fields' => array(
        array('name' => 'code', 'label' => 'Code', 'type' => 'text', 'required' => true, 'max' => 16, 'upper' => true, 'pattern' => '/^[A-Za-z0-9-]{2,16}$/', 'pattern_msg' => 'Use 2-16 letters, digits or hyphens.'),
        array('name' => 'name', 'label' => 'Venue name', 'type' => 'text', 'required' => true, 'max' => 120),
        array('name' => 'capacity', 'label' => 'Seats', 'type' => 'number', 'required' => true, 'min' => 0, 'max' => 5000, 'default' => '0'),
        array('name' => 'is_active', 'label' => 'Active', 'type' => 'bool', 'default' => 1),
    ),
));

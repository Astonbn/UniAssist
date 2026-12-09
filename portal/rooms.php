<?php
require __DIR__ . '/../app/bootstrap.php';

use UniAssist\Core\Crud;

Crud::run(array(
    'title' => 'Rooms', 'singular' => 'Room', 'entity' => 'room', 'active' => 'portal/rooms.php', 'self' => 'portal/rooms.php',
    'table' => 'rooms', 'view_perm' => 'accommodation.manage', 'manage_perm' => 'accommodation.manage',
    'intro' => 'The fee is charged as an invoice to the student when the room is allocated (0 = no charge).',
    'select' => 't.id, t.room_no, t.capacity, t.fee, t.is_active, h.name AS hostel_name, (SELECT COUNT(*) FROM room_allocations a WHERE a.room_id = t.id AND a.status = \'active\') AS occupied',
    'joins' => ' JOIN hostels h ON h.id = t.hostel_id', 'order' => 'h.name, t.room_no', 'search' => array('t.room_no', 'h.name'),
    'columns' => array(array('hostel_name', 'Hostel'), array('room_no', 'Room'), array('capacity', 'Beds'), array('occupied', 'Occupied'), array('fee', 'Fee'), array('is_active', 'Status', 'bool')),
    'fields' => array(
        array('name' => 'hostel_id', 'label' => 'Hostel', 'type' => 'select', 'required' => true, 'options_sql' => 'SELECT id, name FROM hostels WHERE is_active = 1 ORDER BY name'),
        array('name' => 'room_no', 'label' => 'Room number', 'type' => 'text', 'required' => true, 'max' => 16),
        array('name' => 'capacity', 'label' => 'Beds', 'type' => 'number', 'required' => true, 'min' => 1, 'max' => 20, 'default' => '2'),
        array('name' => 'fee', 'label' => 'Fee per semester', 'type' => 'number', 'required' => true, 'min' => 0, 'max' => 99999999, 'step' => '0.01', 'default' => '0'),
        array('name' => 'is_active', 'label' => 'Active', 'type' => 'bool', 'default' => 1),
    ),
    'validate' => function ($data, $id) {
        if ($id > 0) {
            $st = db()->prepare("SELECT COUNT(*) FROM room_allocations WHERE room_id = ? AND status = 'active'");
            $st->execute(array((int) $id));
            if ((int) $data['capacity'] < (int) $st->fetchColumn()) {
                return array('capacity' => 'The room already has more students than that.');
            }
        }
        return array();
    },
));

<?php
require __DIR__ . '/../app/bootstrap.php';

use UniAssist\Core\Crud;

Crud::run(array(
    'title' => 'Department contacts', 'singular' => 'Contact', 'entity' => 'department_contact', 'active' => 'portal/contacts.php', 'self' => 'portal/contacts.php',
    'table' => 'department_contacts', 'view_perm' => 'calendar.manage', 'manage_perm' => 'calendar.manage',
    'select' => 't.id, t.department_name, t.email, t.phone, t.office_location', 'order' => 't.department_name', 'search' => array('t.department_name', 't.email', 't.office_location'),
    'intro' => 'Shown on the public Contact page and used by the chatbot when students ask how to reach an office.',
    'columns' => array(array('department_name', 'Office'), array('email', 'E-mail'), array('phone', 'Phone'), array('office_location', 'Location')),
    'fields' => array(
        array('name' => 'department_name', 'label' => 'Office / department', 'type' => 'text', 'required' => true, 'max' => 100),
        array('name' => 'email', 'label' => 'E-mail', 'type' => 'email', 'max' => 150),
        array('name' => 'phone', 'label' => 'Phone', 'type' => 'text', 'max' => 40),
        array('name' => 'office_location', 'label' => 'Office location', 'type' => 'text', 'max' => 150),
        array('name' => 'description', 'label' => 'Description', 'type' => 'textarea', 'max' => 500, 'rows' => 3),
    ),
));

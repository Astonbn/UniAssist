<?php
require __DIR__ . '/../app/bootstrap.php';

use UniAssist\Core\Crud;

Crud::run(array(
    'title' => 'Request types', 'singular' => 'Request type', 'entity' => 'request type', 'active' => 'portal/request-types.php', 'self' => 'portal/request-types.php',
    'table' => 'request_types', 'view_perm' => 'requests.manage', 'manage_perm' => 'requests.manage',
    'select' => 't.id, t.name, t.description, t.is_active', 'order' => 't.name', 'search' => array('t.name'),
    'columns' => array(array('name', 'Type'), array('description', 'Description'), array('is_active', 'Status', 'bool')),
    'fields' => array(
        array('name' => 'name', 'label' => 'Name', 'type' => 'text', 'required' => true, 'max' => 100),
        array('name' => 'description', 'label' => 'Description', 'type' => 'text', 'max' => 300),
        array('name' => 'is_active', 'label' => 'Active', 'type' => 'bool', 'default' => 1),
    ),
));

<?php
require __DIR__ . '/../app/bootstrap.php';

use UniAssist\Core\Crud;

Crud::run(array(
    'title' => 'Fee structures', 'singular' => 'Fee item', 'entity' => 'fee item', 'active' => 'portal/fee-structures.php', 'self' => 'portal/fee-structures.php',
    'table' => 'fee_structures', 'view_perm' => 'finance.view', 'manage_perm' => 'finance.manage',
    'intro' => 'Fee items are added to each active student\'s invoice when invoices are generated. Year of study 0 means every year.',
    'select' => 't.id, t.name, t.year_of_study, t.amount, t.is_active, p.name AS programme_name', 'joins' => ' JOIN programmes p ON p.id = t.programme_id',
    'order' => 'p.name, t.year_of_study, t.name', 'search' => array('t.name', 'p.name'),
    'columns' => array(array('programme_name', 'Programme'), array('year_of_study', 'Year'), array('name', 'Fee item'), array('amount', 'Amount'), array('is_active', 'Status', 'bool')),
    'fields' => array(
        array('name' => 'programme_id', 'label' => 'Programme', 'type' => 'select', 'required' => true, 'options_sql' => 'SELECT id, name FROM programmes WHERE is_active = 1 ORDER BY name'),
        array('name' => 'year_of_study', 'label' => 'Year of study (0 = all)', 'type' => 'number', 'required' => true, 'min' => 0, 'max' => 10, 'default' => '0'),
        array('name' => 'name', 'label' => 'Fee item', 'type' => 'text', 'required' => true, 'max' => 80),
        array('name' => 'amount', 'label' => 'Amount', 'type' => 'number', 'required' => true, 'min' => 0.01, 'max' => 99999999, 'step' => '0.01'),
        array('name' => 'is_active', 'label' => 'Active', 'type' => 'bool', 'default' => 1),
    ),
));

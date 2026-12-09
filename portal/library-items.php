<?php
require __DIR__ . '/../app/bootstrap.php';

use UniAssist\Core\Crud;

Crud::run(array(
    'title' => 'Library catalogue', 'singular' => 'Item', 'entity' => 'item', 'active' => 'portal/library-items.php', 'self' => 'portal/library-items.php',
    'table' => 'library_items', 'view_perm' => 'library.manage', 'manage_perm' => 'library.manage',
    'intro' => 'Local catalogue. The Koha integration is pending configuration.',
    'select' => 't.id, t.accession, t.title, t.author, t.copies, t.is_active, (SELECT COUNT(*) FROM library_loans l WHERE l.item_id = t.id AND l.returned_on IS NULL) AS on_loan',
    'order' => 't.title', 'search' => array('t.accession', 't.title', 't.author', 't.isbn'),
    'columns' => array(array('accession', 'Accession'), array('title', 'Title'), array('author', 'Author'), array('copies', 'Copies'), array('on_loan', 'On loan'), array('is_active', 'Status', 'bool')),
    'fields' => array(
        array('name' => 'accession', 'label' => 'Accession number', 'type' => 'text', 'required' => true, 'max' => 30, 'upper' => true),
        array('name' => 'title', 'label' => 'Title', 'type' => 'text', 'required' => true, 'max' => 220),
        array('name' => 'author', 'label' => 'Author', 'type' => 'text', 'max' => 160),
        array('name' => 'isbn', 'label' => 'ISBN', 'type' => 'text', 'max' => 20),
        array('name' => 'copies', 'label' => 'Copies', 'type' => 'number', 'required' => true, 'min' => 1, 'max' => 1000, 'default' => '1'),
        array('name' => 'is_active', 'label' => 'Active', 'type' => 'bool', 'default' => 1),
    ),
    'validate' => function ($data, $id) {
        if ($id > 0) {
            $st = db()->prepare('SELECT COUNT(*) FROM library_loans WHERE item_id = ? AND returned_on IS NULL');
            $st->execute(array((int) $id));
            if ((int) $data['copies'] < (int) $st->fetchColumn()) {
                return array('copies' => 'More copies than that are currently on loan.');
            }
        }
        return array();
    },
));

<?php
require __DIR__ . '/../app/bootstrap.php';

use UniAssist\Core\Crud;

$cats = array('news' => 'News', 'announcement' => 'Announcement', 'examination' => 'Examination notice', 'registration' => 'Registration reminder', 'fees' => 'Fee reminder', 'admission' => 'Admission notice');
$aud = array('all' => 'Everyone', 'students' => 'Students', 'staff' => 'Staff', 'faculty' => 'One faculty', 'department' => 'One department', 'programme' => 'One programme');
Crud::run(array(
    'title' => 'Manage announcements', 'singular' => 'Announcement', 'entity' => 'announcement', 'active' => 'portal/announcements-manage.php', 'self' => 'portal/announcements-manage.php',
    'table' => 'announcements', 'view_perm' => 'announcements.manage', 'manage_perm' => 'announcements.manage',
    'select' => 't.id, t.title, t.category, t.audience, t.is_public, t.is_published, t.published_at', 'order' => 't.published_at DESC', 'search' => array('t.title', 't.body'),
    'intro' => 'Tick "Show on the public website" for news that visitors may read. Targeting by faculty, department or programme is applied to students once student records exist (Phase 2).',
    'defaults_insert' => array('created_by' => 0),
    'columns' => array(array('title', 'Title'), array('category', 'Type', 'map', $cats), array('audience', 'Audience', 'map', $aud), array('is_public', 'Public', 'yesno'), array('is_published', 'Published', 'yesno'), array('published_at', 'Date', 'date')),
    'fields' => array(
        array('name' => 'title', 'label' => 'Title', 'type' => 'text', 'required' => true, 'max' => 200),
        array('name' => 'body', 'label' => 'Message', 'type' => 'textarea', 'required' => true, 'max' => 4000, 'rows' => 7),
        array('name' => 'category', 'label' => 'Type', 'type' => 'select', 'required' => true, 'options' => $cats, 'default' => 'news'),
        array('name' => 'audience', 'label' => 'Audience', 'type' => 'select', 'required' => true, 'options' => $aud, 'default' => 'all'),
        array('name' => 'faculty_id', 'label' => 'Faculty (when audience is "One faculty")', 'type' => 'select', 'nullable' => true, 'blank' => '- not applicable -', 'options_sql' => 'SELECT id, name FROM faculties ORDER BY name'),
        array('name' => 'department_id', 'label' => 'Department (when audience is "One department")', 'type' => 'select', 'nullable' => true, 'blank' => '- not applicable -', 'options_sql' => 'SELECT id, name FROM departments ORDER BY name'),
        array('name' => 'programme_id', 'label' => 'Programme (when audience is "One programme")', 'type' => 'select', 'nullable' => true, 'blank' => '- not applicable -', 'options_sql' => 'SELECT id, name FROM programmes ORDER BY name'),
        array('name' => 'published_at', 'label' => 'Publish date and time', 'type' => 'datetime', 'required' => true, 'default' => date('Y-m-d\\TH:i')),
        array('name' => 'expires_at', 'label' => 'Hide after (optional)', 'type' => 'datetime'),
        array('name' => 'is_public', 'label' => 'Show on the public website (News page)', 'type' => 'bool'),
        array('name' => 'is_published', 'label' => 'Published', 'type' => 'bool', 'default' => 1),
    ),
    'validate' => function ($d) {
        $map = array('faculty' => 'faculty_id', 'department' => 'department_id', 'programme' => 'programme_id');
        $e = array();
        if (isset($map[$d['audience']]) && empty($d[$map[$d['audience']]])) {
            $e[$map[$d['audience']]] = 'Choose which one this announcement is for.';
        }
        return $e ? $e : null;
    },
));

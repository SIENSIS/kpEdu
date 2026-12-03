<?php
/**
 * The "Page" tab of a page's editor (D-67-01): the CRUD's edit form (settings and meta) under the
 * editor's tab bar, inside the back-office layout. kpcrudy's layout (`setLayout()` with the
 * section `pageForm`): the CRUD goes into that section, this view adds the tab bar.
 *
 * @var string $layout the back-office layout
 * @var string $tabs   the tab bar (Pages::tabs())
 */
?>
<?= $this->extend($layout) ?>
<?= $this->section('content') ?>
<?= $tabs ?>
<?= $this->renderSection('pageForm') ?>
<?= $this->endSection() ?>

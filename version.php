<?php
defined('MOODLE_INTERNAL') || die();

$plugin->component = 'local_rennixtutorbotplus';
$plugin->version   = 2026080800;
$plugin->requires  = 2024100700; // Moodle 4.5
$plugin->maturity  = MATURITY_ALPHA;
$plugin->release   = '0.1.0';
$plugin->dependencies = [
    'local_rennixtutorbot' => 2026080800,
];

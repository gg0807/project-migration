<?php
/**
 * MedCare CRM - CakePHP 2.10 URL Routing
 */

Router::connect('/', array('controller' => 'users', 'action' => 'login'));
Router::connect('/login', array('controller' => 'users', 'action' => 'login'));
Router::connect('/logout', array('controller' => 'users', 'action' => 'logout'));
Router::connect('/dashboard', array('controller' => 'users', 'action' => 'dashboard'));
Router::connect('/patients', array('controller' => 'patients', 'action' => 'index'));
Router::connect('/appointments', array('controller' => 'appointments', 'action' => 'index'));
Router::connect('/billing', array('controller' => 'billing', 'action' => 'index'));
Router::connect('/reports', array('controller' => 'reports', 'action' => 'index'));

CakePlugin::routes();
require CAKE . 'Config' . DS . 'routes.php';

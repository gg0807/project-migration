<?php
/**
 * MedCare CRM - Legacy CakePHP 2.10 Core Configuration (PHP 5.6)
 */

Configure::write('debug', 2);

Configure::write('Error', array(
    'handler' => 'ErrorHandler::handleError',
    'level'   => E_ALL ^ E_NOTICE ^ E_DEPRECATED,
    'trace'   => true
));

Configure::write('Exception', array(
    'handler'  => 'ErrorHandler::handleException',
    'renderer' => 'ExceptionRenderer',
    'log'      => true
));

Configure::write('App.encoding', 'UTF-8');

Configure::write('Session', array(
    'defaults' => 'php',
    'cookie'   => 'MEDCARE_CAKE_SID'
));

Configure::write('Security.salt', 'DYhG93b0qyJfIxfs2guVoUubWwvniR2G0FgaC9miMedCare2015');
Configure::write('Security.cipherSeed', '76859309657453542496749683645');

$engine = 'File';
$duration = '+999 days';
if (Configure::read('debug') > 0) {
    $duration = '+10 seconds';
}

Cache::config('default', array('engine' => $engine));
Cache::config('_cake_core_', array(
    'engine'    => $engine,
    'prefix'    => 'medcare_cake_core_',
    'path'      => CACHE . 'persistent' . DS,
    'serialize' => true,
    'duration'  => $duration
));
Cache::config('_cake_model_', array(
    'engine'    => $engine,
    'prefix'    => 'medcare_cake_model_',
    'path'      => CACHE . 'models' . DS,
    'serialize' => true,
    'duration'  => $duration
));

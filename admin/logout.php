<?php

declare(strict_types=1);

require_once dirname(__DIR__) . '/src/Bootstrap.php';

\App\Auth::logout();
flash('info', 'You have been signed out of the Admin Portal.');
redirect('login.php');

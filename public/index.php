<?php
declare(strict_types=1);
require dirname(__DIR__) . '/private/src/bootstrap.php';

redirect(current_user() ? '/dashboard.php' : '/login.php');

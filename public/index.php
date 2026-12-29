<?php

declare(strict_types=1);

use App\Core\App;

require dirname(__DIR__) . '/vendor/autoload.php';

$app = App::boot(dirname(__DIR__));
$app->run();

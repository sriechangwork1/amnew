<?php

declare(strict_types=1);

namespace App\Services;

use RuntimeException;

/** Zoom refuses to change a host key while that host has a meeting running: the current key stays valid. */
final class ZoomMeetingRunning extends RuntimeException
{
}

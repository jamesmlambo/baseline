<?php

declare(strict_types=1);

namespace App\Listeners;

use RuntimeException;

/**
 * SEC-08 / OPS-MEM: a picture that cannot be cleaned or opened safely. The message is written for the person uploading.
 */
final class PictureRefused extends RuntimeException {}

<?php

declare(strict_types=1);

namespace App\Services\MailCentre\Server;

use RuntimeException;

/**
 * MAIL-01: a mail server could not be reached, refused the login or failed a command. The message never
 * contains the password.
 */
final class MailServerException extends RuntimeException {}

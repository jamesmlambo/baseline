<?php

declare(strict_types=1);

namespace App\Actions\MailCentre;

use RuntimeException;

/**
 * MAIL-02: why an email was not sent, in words staff can act on (never containing a password).
 */
final class EmailNotSent extends RuntimeException {}

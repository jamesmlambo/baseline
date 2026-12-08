<?php

declare(strict_types=1);

namespace App\Services\MailCentre;

use RuntimeException;

/**
 * MAIL-01: the mail server answered so slowly that the lock on the folder being read may have run out. Reading
 * that folder stops at once and nothing more is written; the next run carries on from the last email saved.
 */
final class FolderLockLapsed extends RuntimeException {}

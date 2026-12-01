<?php

namespace App\Services;

use RuntimeException;

/** A data-migration file that cannot be accepted; the message is safe to show to the admin. */
class MigrationError extends RuntimeException {}

<?php

namespace App\Exceptions;

use RuntimeException;

/** Raised when code tries to edit or delete a posted ledger entry or a recorded payment. Post a reversal instead. */
class LedgerImmutable extends RuntimeException {}

<?php

namespace App\Services;

use RuntimeException;

/** PayMongo refused or could not be reached; the message is safe to show. */
class PayMongoError extends RuntimeException {}

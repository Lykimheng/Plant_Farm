<?php

namespace App\Services;

use RuntimeException;

/** A step that isn't possible right now. The message is shown to the driver or admin as it is. */
class DeliveryException extends RuntimeException {}

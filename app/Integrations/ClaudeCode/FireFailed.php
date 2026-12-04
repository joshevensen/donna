<?php

namespace App\Integrations\ClaudeCode;

use RuntimeException;

/**
 * A fire the scheduled task refused, or that never reached it.
 */
class FireFailed extends RuntimeException {}

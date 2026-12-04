<?php

namespace App\Code\Tasks;

use RuntimeException;

/**
 * A change to a Code Task that was refused partway, in plain words for the
 * model. Thrown so that whatever the change had done so far is rolled back.
 */
class Refused extends RuntimeException {}

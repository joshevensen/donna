<?php

namespace App\Actions;

use RuntimeException;

/**
 * An action that was tried and is known not to have happened. Its message
 * is the reason in short, plain words, fit for the card and the log: never
 * a stack trace, never a credential.
 */
class ActionFailed extends RuntimeException {}

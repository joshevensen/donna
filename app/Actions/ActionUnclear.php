<?php

namespace App\Actions;

/**
 * An action that was sent and may or may not have happened: the service
 * answered with an error after the request went out, or only part of it
 * went through. It is kept as failed with its outcome unknown, shown that
 * way, and never sent again without Josh's tap.
 */
class ActionUnclear extends ActionFailed {}

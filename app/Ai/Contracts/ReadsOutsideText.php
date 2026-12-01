<?php

namespace App\Ai\Contracts;

/**
 * A tool whose result is text neither Josh nor Donna wrote: something
 * synced from GitHub. Once a reply has used one, what she does in it could
 * have been talked into by that text, so the reply is marked: every action
 * records it, and a fact is only forgotten on Josh's tap.
 */
interface ReadsOutsideText {}

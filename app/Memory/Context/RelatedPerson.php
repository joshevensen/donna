<?php

namespace App\Memory\Context;

use App\Models\Fact;
use App\Models\Person;
use Illuminate\Support\Collection;

/**
 * Someone the message names, or a retrieved fact is about.
 */
final readonly class RelatedPerson
{
    /**
     * @param  Collection<int, Fact>  $facts
     * @param  list<string>  $why  Named in the message, or the subject of a retrieved fact.
     */
    public function __construct(
        public Person $person,
        public Collection $facts,
        public array $why = [],
    ) {}
}

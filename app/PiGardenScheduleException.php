<?php

namespace App;

use Exception;

/**
 * Thrown when the schedules of a zone could not be saved. The outcome tells what
 * piGarden is left with, which is what the user needs to know.
 */
class PiGardenScheduleException extends Exception
{
    /** Nothing was sent: the schedules are the ones of before */
    const UNCHANGED = 'unchanged';
    /** The saving failed halfway and the schedules of before were put back */
    const RESTORED = 'restored';
    /** The schedules of before could not be put back: they may be incomplete */
    const UNKNOWN = 'unknown';

    /** @var string */
    protected $outcome;

    public function __construct($outcome, Exception $previous)
    {
        parent::__construct($previous->getMessage(), 0, $previous);
        $this->outcome = $outcome;
    }

    public function getOutcome()
    {
        return $this->outcome;
    }
}

<?php

declare(strict_types=1);

namespace App\Domain;

/** Whether an event tells of something that failed. */
enum Outcome: string
{
    case Ok = 'OK';
    case Failed = 'FAILED';

    /** the statuses of a finished run (`data.status`) that mean it failed */
    private const array FAILED_STATUSES = ['FAILED', 'TIMED_OUT'];

    /** Read from what happened (`….failed`), or from the status the event carries. */
    public static function of(EventType $type, ?string $status): self
    {
        $failed = $type->action() === 'failed'
            || ($status !== null && in_array(strtoupper($status), self::FAILED_STATUSES, true));

        return $failed ? self::Failed : self::Ok;
    }
}

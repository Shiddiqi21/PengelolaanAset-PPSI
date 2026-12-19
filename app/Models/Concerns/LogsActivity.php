<?php

namespace App\Models\Concerns;

use App\Observers\ActivityObserver;

trait LogsActivity
{
    public static function bootLogsActivity(): void
    {
        static::observe(ActivityObserver::class);
    }
}

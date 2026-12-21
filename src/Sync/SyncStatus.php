<?php

namespace App\Sync;

enum SyncStatus: string
{
    case Ok = 'ok';
    case Degraded = 'degraded';
    case Failed = 'failed';

    public function worse(self $other): self
    {
        return $other->severity() > $this->severity() ? $other : $this;
    }

    private function severity(): int
    {
        return match ($this) {
            self::Ok => 0,
            self::Degraded => 1,
            self::Failed => 2,
        };
    }
}

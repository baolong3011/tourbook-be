<?php

namespace App\Models\Concerns;

/**
 * Trait override serializeDate cho Eloquent Model.
 *
 * Mặc định Laravel serialize date thành UTC ISO 8601 với suffix `Z` —
 * gây hiểu lầm khi xem raw API ở Việt Nam (lệch 7 tiếng).
 *
 * Trait này đổi format thành ISO 8601 KÈM timezone offset (vd: +07:00) —
 * giờ hiển thị đúng local + parse được bằng new Date() ở frontend.
 */
trait SerializesDatesLocally
{
    protected function serializeDate(\DateTimeInterface $date): string
    {
        return $date->format('Y-m-d\TH:i:sP'); // 2026-06-01T15:51:09+07:00
    }
}

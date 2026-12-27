<?php

namespace App\Http\Controllers;

abstract class Controller
{
    // Page size from the address, kept within what the apps use. Odd values fall back to the default.
    protected function pageSize(\Illuminate\Http\Request $request, int $default): int
    {
        $size = filter_var($request->input('per_page'), FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
        return min($size ?: $default, 200);
    }
}

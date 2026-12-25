<?php

namespace App\Exceptions;

use Illuminate\Http\Request;
use RuntimeException;

class IllegalStep extends RuntimeException
{
    public function __construct(string $model, public readonly ?string $from, public readonly string $to)
    {
        parent::__construct(class_basename($model).' cannot go from '.($from ?? 'nothing').' to '.$to.'.');
    }

    public function render(Request $request)
    {
        return $request->expectsJson()
            ? response()->json(['message' => __('ui.step_changed'), 'code' => 'step_changed'], 409)
            : back()->with('error', __('ui.step_changed'));
    }
}

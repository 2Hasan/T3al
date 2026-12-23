<?php

namespace App\Exceptions;

use RuntimeException;

class ActivityCannotBeReversed extends RuntimeException
{
    public function __construct()
    {
        parent::__construct(__('app.undo_not_possible'));
    }
}

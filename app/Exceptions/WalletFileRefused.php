<?php

namespace App\Exceptions;

use RuntimeException;

/**
 * A file from Apple or Google that cannot be used. The message tells the admin which file is needed.
 */
class WalletFileRefused extends RuntimeException
{
    /**
     * @param  string  $reason  the end of a "wallet_refused_" text
     */
    public function __construct(string $reason)
    {
        parent::__construct(__('app.wallet_refused_'.$reason));
    }
}

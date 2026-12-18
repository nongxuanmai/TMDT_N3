<?php
namespace App\Middleware;

final class RedirectException extends \RuntimeException
{
    public function __construct(public string $to, public string $flash = '')
    {
        parent::__construct('redirect');
    }
}

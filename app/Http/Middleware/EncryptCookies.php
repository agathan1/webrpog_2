<?php

namespace App\Http\Middleware;

use Illuminate\Cookie\Middleware\EncryptCookies as Middleware;

class EncryptCookies extends Middleware
{
    /** Native PHP session cookies used by the legacy portals must remain readable by PHP. */
    protected $except = [
        'PHPSESSID',
        'KOPDESMEMBER',
        'KOPDESFARMER',
        'KOPDESCOURIER',
    ];
}

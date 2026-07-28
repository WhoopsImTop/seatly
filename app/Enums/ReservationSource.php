<?php

namespace App\Enums;

enum ReservationSource: string
{
    case Online = 'online';
    case Walkin = 'walkin';
}

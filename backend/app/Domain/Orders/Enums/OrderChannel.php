<?php

namespace App\Domain\Orders\Enums;

enum OrderChannel: string
{
    case App = 'app';
    case Web = 'web';
    case WhatsApp = 'whatsapp';
    case Pos = 'pos';
}

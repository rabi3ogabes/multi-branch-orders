<?php

namespace App\Domain\Identity\Otp;

enum OtpChannel: string
{
    case Sms = 'sms';
    case WhatsApp = 'whatsapp';
}

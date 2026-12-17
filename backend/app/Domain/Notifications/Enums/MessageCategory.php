<?php

namespace App\Domain\Notifications\Enums;

/**
 * What a message is, in WhatsApp's pricing terms. Service: a free-form reply inside an
 * open customer service window. Utility, Marketing and Authentication are template categories.
 */
enum MessageCategory: string
{
    case Service = 'service';
    case Utility = 'utility';
    case Marketing = 'marketing';
    case Authentication = 'authentication';
}

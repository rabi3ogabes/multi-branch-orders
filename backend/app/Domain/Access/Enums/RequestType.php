<?php

namespace App\Domain\Access\Enums;

/** What a request to HQ is about. */
enum RequestType: string
{
    /** Use an admin area the account can't open today. */
    case Access = 'access';
    /** A feature, a setting or anything else, in the requester's words. */
    case Feature = 'feature';
    /** A branch's own logo, cover, colours or tagline; applied when HQ approves. */
    case BranchLook = 'branch_look';
    /** A branch's own copy of the brand menu; made when HQ approves. */
    case OwnMenu = 'own_menu';

    public function label(): string
    {
        return __("admin_access.types.{$this->value}");
    }
}

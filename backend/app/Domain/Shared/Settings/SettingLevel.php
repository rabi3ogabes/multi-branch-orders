<?php

namespace App\Domain\Shared\Settings;

/**
 * Where a setting value lives. Resolution walks from the most specific
 * level (branch) to the least specific (global), then config defaults.
 */
enum SettingLevel: string
{
    case Global = 'global';
    case Company = 'company';
    case Brand = 'brand';
    case Branch = 'branch';
}

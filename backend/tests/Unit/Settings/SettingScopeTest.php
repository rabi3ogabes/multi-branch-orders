<?php

use App\Domain\Shared\Settings\SettingLevel;
use App\Domain\Shared\Settings\SettingScope;

it('orders levels from most to least specific and skips missing ones', function () {
    $chain = (new SettingScope(companyId: 1, branchId: 7))->chain();

    expect($chain)->toBe([
        [SettingLevel::Branch, 7],
        [SettingLevel::Company, 1],
        [SettingLevel::Global, null],
    ]);
});

it('has only the global level for a global scope', function () {
    expect(SettingScope::global()->chain())->toBe([[SettingLevel::Global, null]]);
});

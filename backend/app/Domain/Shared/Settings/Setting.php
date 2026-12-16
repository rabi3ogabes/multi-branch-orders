<?php

namespace App\Domain\Shared\Settings;

use Illuminate\Database\Eloquent\Model;

/**
 * One overridden setting value at one level.
 *
 * @property int $id
 * @property SettingLevel $scope_type
 * @property int|null $scope_id
 * @property string $key
 * @property mixed $value
 */
class Setting extends Model
{
    protected $fillable = ['scope_type', 'scope_id', 'key', 'value'];

    protected function casts(): array
    {
        return [
            'scope_type' => SettingLevel::class,
            'scope_id' => 'integer',
            // JSON keeps the type: booleans stay booleans, numbers stay numbers.
            'value' => 'json',
        ];
    }
}

<?php

namespace App\Filament\Resources\Categories\Pages;

use App\Domain\Menu\MenuChoices;
use App\Filament\Resources\Categories\CategoryResource;
use App\Models\User;
use Filament\Resources\Pages\CreateRecord;

class CreateCategory extends CreateRecord
{
    protected static string $resource = CategoryResource::class;

    /**
     * The chosen menu becomes the category's brand and, for a branch's own
     * menu, its branch.
     *
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    protected function mutateFormDataBeforeCreate(array $data): array
    {
        $user = auth()->user();
        $menu = MenuChoices::resolve($user instanceof User ? $user : null, (string) ($data['menu'] ?? ''));
        abort_if($menu === null, 403);
        unset($data['menu']);

        return [...$data, ...$menu];
    }
}

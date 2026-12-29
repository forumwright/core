<?php

namespace Forumwright\Admin;

use Filament\Auth\MultiFactor\Contracts\MultiFactorAuthenticationProvider;
use Filament\Auth\MultiFactor\Pages\SetUpRequiredMultiFactorAuthentication;
use Filament\Facades\Filament;
use Filament\Schemas\Components\Component;
use Filament\Schemas\Components\Group;
use Filament\Schemas\Components\Section;
use Filament\Support\Components\Attributes\Unexposed;

/** Filament's page, without an empty strip for a way that has nothing to show: passkeys, while the owner doesn't offer them. */
class SetUpTwoFactor extends SetUpRequiredMultiFactorAuthentication
{
    #[Unexposed]
    public function getMultiFactorAuthenticationContentComponent(): Component
    {
        $user = Filament::auth()->user();

        return Section::make()->compact()->divided()->secondary()->schema(collect(Filament::getMultiFactorAuthenticationProviders())
            ->sortBy(fn (MultiFactorAuthenticationProvider $way): int => $user !== null && $way->isEnabled($user) ? 0 : 1)
            ->map(fn (MultiFactorAuthenticationProvider $way): array => [$way->getId(), $way->getManagementSchemaComponents()])
            ->filter(fn (array $way): bool => $way[1] !== [])
            ->map(fn (array $way): Component => Group::make($way[1])->statePath($way[0]))->values()->all());
    }
}

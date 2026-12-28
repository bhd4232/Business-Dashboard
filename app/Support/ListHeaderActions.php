<?php

namespace App\Support;

use App\Filament\Pages\Reports;
use Filament\Actions\Action;
use Filament\Actions\ActionGroup;
use Filament\Actions\CreateAction;
use Filament\Facades\Filament;
use Filament\Resources\Pages\ListRecords;
use Filament\Support\Icons\Heroicon;

/**
 * A list page of the admin panel shows one main button; everything else in its header sits under "⋯" (menu redesign,
 * 2026-12-26). Used by the page header view, so a list page declares its actions as before.
 *
 * The main button is the Create action. A page that declares none keeps its first action (not Trash) as the button. An
 * action marked `data-header-pinned` stays a button too. Phones are not affected: there the whole header is in the
 * page menu already.
 */
class ListHeaderActions
{
    public static function appliesTo(object $page): bool
    {
        return ($page instanceof ListRecords || $page instanceof Reports)
            && Filament::getCurrentPanel()?->getId() === 'admin';
    }

    /**
     * @param  array<Action|ActionGroup>  $actions
     * @return array<Action|ActionGroup> the "⋯" group first, then the buttons
     */
    public static function arrange(array $actions): array
    {
        [$buttons, $more] = self::split($actions);

        if ($more === []) {
            return $actions;
        }

        return [self::menu(array_map(fn (Action|ActionGroup $action): Action|ActionGroup => clone $action, $more)), ...$buttons];
    }

    /**
     * The header's "⋯" button, also used by a record's view and edit pages. It is a button with a hidden label, not an
     * icon button, so a phone hides it with the other header buttons: its actions are in the page menu there.
     *
     * @param  array<Action|ActionGroup>  $actions
     */
    public static function menu(array $actions): ActionGroup
    {
        return ActionGroup::make($actions)
            ->label(__('More actions'))
            ->icon(Heroicon::EllipsisHorizontal)
            ->button()
            ->hiddenLabel()
            ->color('gray')
            ->dropdownPlacement('bottom-end')
            ->extraAttributes(['class' => 'zz-header-more']);
    }

    /**
     * The actions as a phone's page menu lists them: what a "⋯" button holds appears directly, not behind a second tap
     * on a row that would show only the dots.
     *
     * @param  array<Action|ActionGroup>  $actions
     * @return list<Action|ActionGroup>
     */
    public static function flattened(array $actions): array
    {
        $flat = [];

        foreach ($actions as $action) {
            if ($action instanceof ActionGroup && str_contains((string) ($action->getExtraAttributes()['class'] ?? ''), 'zz-header-more')) {
                // The page menu puts these in a group of its own, so each must carry the page itself: without it
                // an action finds no record.
                foreach ($action->getActions() as $inner) {
                    $flat[] = $action->getLivewire() ? (clone $inner)->livewire($action->getLivewire()) : clone $inner;
                }
            } else {
                $flat[] = $action;
            }
        }

        return $flat;
    }

    /**
     * @param  array<Action|ActionGroup>  $actions
     * @return array{0: list<Action|ActionGroup>, 1: list<Action|ActionGroup>} the buttons, and what goes under "⋯"
     */
    public static function split(array $actions): array
    {
        $visible = array_values(array_filter($actions, fn (Action|ActionGroup $action): bool => $action->isVisible()));

        $buttons = array_values(array_filter($visible, fn (Action|ActionGroup $action): bool => $action instanceof CreateAction
            || ! empty($action->getExtraAttributes()['data-header-pinned'])));

        $declaresCreate = array_filter($actions, fn (Action|ActionGroup $action): bool => $action instanceof CreateAction) !== [];

        if ($buttons === [] && ! $declaresCreate) {
            $buttons = array_slice(array_values(array_filter(
                $visible,
                fn (Action|ActionGroup $action): bool => $action instanceof Action && $action->getName() !== 'trash',
            )), 0, 1);
        }

        $more = array_values(array_filter($visible, fn (Action|ActionGroup $action): bool => ! in_array($action, $buttons, true)));

        // A menu that would be the only thing in the header, holding one action, is that action.
        if ($buttons === [] && count($more) < 2) {
            return [$more, []];
        }

        return [$buttons, $more];
    }
}

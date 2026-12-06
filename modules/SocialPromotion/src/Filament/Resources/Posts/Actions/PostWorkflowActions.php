<?php

declare(strict_types=1);

namespace Modules\SocialPromotion\Filament\Resources\Posts\Actions;

use Filament\Actions\Action;
use Filament\Forms\Components\DateTimePicker;
use Filament\Forms\Components\Textarea;
use Filament\Notifications\Notification;
use Filament\Support\Icons\Heroicon;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Gate;
use Modules\SocialPromotion\Application\Actions\ApprovePostAction;
use Modules\SocialPromotion\Application\Actions\PublishPostAction;
use Modules\SocialPromotion\Application\Actions\SchedulePostAction;
use Modules\SocialPromotion\Application\Actions\SubmitPostAction;
use Modules\SocialPromotion\Domain\Models\Post;
use Modules\SocialPromotion\Filament\Support\NotifiesRuleViolations;

/**
 * Every transition is authorised through PostPolicy and delegated to the domain
 * action, so draft → published is rejected by the same rule as the API workflow.
 */
final class PostWorkflowActions
{
    public static function submit(): Action
    {
        return Action::make('submit')
            ->label(__('social::actions.submit'))
            ->icon(Heroicon::OutlinedPaperAirplane)
            ->authorize(fn (Post $record): bool => Gate::allows('submit', $record))
            ->action(function (Post $record, Action $action): void {
                NotifiesRuleViolations::run($action, static function () use ($record): void {
                    app(SubmitPostAction::class)->handle($record);
                    Notification::make()->success()->title(__('social::notifications.submitted'))->send();
                });
            });
    }

    public static function approve(): Action
    {
        return Action::make('approve')
            ->label(__('social::actions.approve'))
            ->icon(Heroicon::OutlinedCheckCircle)
            ->color('success')
            ->authorize(fn (Post $record): bool => Gate::allows('approve', $record))
            ->modalWidth('md')
            ->schema([
                Textarea::make('note')
                    ->label(__('social::actions.approve_note'))
                    ->maxLength(500)
                    ->rows(3),
            ])
            ->action(function (Post $record, array $data, Action $action): void {
                NotifiesRuleViolations::run($action, static function () use ($record, $data): void {
                    app(ApprovePostAction::class)->handle(
                        $record,
                        (int) auth()->id(),
                        filled($data['note'] ?? null) ? (string) $data['note'] : null,
                    );
                    Notification::make()->success()->title(__('social::notifications.approved'))->send();
                });
            });
    }

    public static function schedule(): Action
    {
        return Action::make('schedule')
            ->label(__('social::actions.schedule'))
            ->icon(Heroicon::OutlinedCalendarDays)
            ->authorize(fn (Post $record): bool => Gate::allows('schedule', $record))
            ->modalHeading(__('social::actions.schedule_heading'))
            ->schema([
                DateTimePicker::make('scheduled_at')
                    ->label(__('social::fields.scheduled_at'))
                    ->native(false)
                    ->seconds(false)
                    ->minDate(now()->addMinute())
                    ->required(),
            ])
            ->action(function (Post $record, array $data, Action $action): void {
                NotifiesRuleViolations::run($action, static function () use ($record, $data): void {
                    app(SchedulePostAction::class)->handle($record, Carbon::parse((string) $data['scheduled_at']));
                    Notification::make()->success()->title(__('social::notifications.scheduled'))->send();
                });
            });
    }

    public static function publish(): Action
    {
        return Action::make('publish')
            ->label(__('social::actions.publish'))
            ->icon(Heroicon::OutlinedPlay)
            ->color('success')
            ->authorize(fn (Post $record): bool => Gate::allows('publish', $record))
            ->requiresConfirmation()
            ->action(function (Post $record, Action $action): void {
                NotifiesRuleViolations::run($action, static function () use ($record): void {
                    app(PublishPostAction::class)->handle($record, (int) auth()->id());
                    Notification::make()->success()->title(__('social::notifications.published'))->send();
                });
            });
    }
}

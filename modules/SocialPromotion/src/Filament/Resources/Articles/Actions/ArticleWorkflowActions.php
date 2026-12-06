<?php

declare(strict_types=1);

namespace Modules\SocialPromotion\Filament\Resources\Articles\Actions;

use Filament\Actions\Action;
use Filament\Forms\Components\DateTimePicker;
use Filament\Forms\Components\Textarea;
use Filament\Notifications\Notification;
use Filament\Support\Icons\Heroicon;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Gate;
use Modules\SocialPromotion\Application\Actions\ApproveArticleAction;
use Modules\SocialPromotion\Application\Actions\PublishArticleAction;
use Modules\SocialPromotion\Application\Actions\ScheduleArticleAction;
use Modules\SocialPromotion\Application\Actions\SubmitArticleAction;
use Modules\SocialPromotion\Domain\Models\Article;
use Modules\SocialPromotion\Filament\Support\NotifiesRuleViolations;

/**
 * Editorial workflow row actions. Authorization is checked by the policy/Gate
 * and every transition is delegated to its domain action, so an illegal jump
 * (for example draft → published) is refused rather than forced.
 */
final class ArticleWorkflowActions
{
    public static function submit(): Action
    {
        return Action::make('submit')
            ->label(__('social::actions.submit'))
            ->icon(Heroicon::OutlinedPaperAirplane)
            ->authorize(fn (Article $record): bool => Gate::allows('update', $record))
            ->action(function (Article $record, Action $action): void {
                NotifiesRuleViolations::run($action, static function () use ($record): void {
                    app(SubmitArticleAction::class)->handle($record);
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
            ->authorize(fn (Article $record): bool => Gate::allows('approve', $record))
            ->modalWidth('md')
            ->schema([
                Textarea::make('note')
                    ->label(__('social::actions.approve_note'))
                    ->maxLength(500)
                    ->rows(3),
            ])
            ->action(function (Article $record, array $data, Action $action): void {
                NotifiesRuleViolations::run($action, static function () use ($record, $data): void {
                    app(ApproveArticleAction::class)->handle(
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
            ->authorize(fn (Article $record): bool => Gate::allows('update', $record))
            ->modalHeading(__('social::actions.schedule_heading'))
            ->schema([
                DateTimePicker::make('scheduled_at')
                    ->label(__('social::fields.scheduled_at'))
                    ->native(false)
                    ->seconds(false)
                    ->minDate(now()->addMinute())
                    ->required(),
            ])
            ->action(function (Article $record, array $data, Action $action): void {
                NotifiesRuleViolations::run($action, static function () use ($record, $data): void {
                    app(ScheduleArticleAction::class)->handle($record, Carbon::parse((string) $data['scheduled_at']));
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
            ->authorize(fn (Article $record): bool => Gate::allows('publish', $record))
            ->requiresConfirmation()
            ->action(function (Article $record, Action $action): void {
                NotifiesRuleViolations::run($action, static function () use ($record): void {
                    app(PublishArticleAction::class)->handle($record);
                    Notification::make()->success()->title(__('social::notifications.published'))->send();
                });
            });
    }
}

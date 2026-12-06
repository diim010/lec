<?php

declare(strict_types=1);

namespace Modules\SocialPromotion\Filament\Support;

use BackedEnum;
use Filament\Support\Contracts\HasLabel;
use Modules\Core\Domain\Contracts\LocaleProvider;
use Modules\SocialPromotion\Domain\Enums\CampaignGoal;
use Modules\SocialPromotion\Domain\Enums\ChannelPlatform;

/**
 * Shared option lists for the SocialPromotion admin screens. Enum labels stay
 * translated through the enum's HasLabel contract instead of being duplicated.
 */
final class SocialLookups
{
    /**
     * @return array<string, string>
     */
    public static function locales(): array
    {
        $options = [];
        foreach (app(LocaleProvider::class)->active() as $locale) {
            $options[$locale] = strtoupper($locale);
        }

        return $options !== [] ? $options : ['en' => 'EN'];
    }

    public static function defaultLocale(): string
    {
        return app(LocaleProvider::class)->default();
    }

    /**
     * @param  list<BackedEnum&HasLabel>  $cases
     * @return array<string, string>
     */
    public static function enumOptions(array $cases): array
    {
        $options = [];
        foreach ($cases as $case) {
            $options[(string) $case->value] = $case->getLabel();
        }

        return $options;
    }

    /**
     * @return array<string, string>
     */
    public static function platforms(): array
    {
        return self::enumOptions(ChannelPlatform::cases());
    }

    /**
     * @return array<string, string>
     */
    public static function goals(): array
    {
        return self::enumOptions(CampaignGoal::cases());
    }

    /**
     * @return array<string, string>
     */
    public static function channelStatuses(): array
    {
        $options = [];
        foreach (['draft', 'active', 'paused', 'disabled'] as $status) {
            $options[$status] = __('social::enums.channel_status.'.$status);
        }

        return $options;
    }

    /**
     * @return array<string, string>
     */
    public static function contentFormats(): array
    {
        $options = [];
        foreach (['markdown', 'html'] as $format) {
            $options[$format] = __('social::enums.content_format.'.$format);
        }

        return $options;
    }

    /**
     * @return array<string, string>
     */
    public static function scopeTypes(): array
    {
        $options = [];
        foreach (['channel', 'campaign', 'post', 'article', 'keyword'] as $type) {
            $options[$type] = __('social::enums.scope_type.'.$type);
        }

        return $options;
    }

    public static function label(BackedEnum|string|null $value): ?string
    {
        if ($value instanceof HasLabel) {
            return $value->getLabel();
        }

        return is_string($value) && $value !== '' ? $value : null;
    }
}

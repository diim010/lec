<?php

declare(strict_types=1);

namespace Modules\Catalog\Application\Data;

use Modules\Catalog\Domain\Enums\OptionRuleType;

final readonly class RuleDefinition
{
    /**
     * @param  array<string, mixed>  $condition
     * @param  array<string, string>  $message  locale => text
     * @param  list<string>|null  $targetValues  null = the whole option
     */
    public function __construct(
        public int $id,
        public OptionRuleType $type,
        public array $condition,
        public string $targetOption,
        public ?array $targetValues,
        public array $message,
        public int $priority,
    ) {}

    public function messageFor(string $locale, string $fallback = 'en'): ?string
    {
        $messages = $this->message;

        return $messages[$locale] ?? $messages[$fallback] ?? (reset($messages) ?: null);
    }
}

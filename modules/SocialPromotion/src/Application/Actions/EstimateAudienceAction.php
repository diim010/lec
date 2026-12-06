<?php

declare(strict_types=1);

namespace Modules\SocialPromotion\Application\Actions;

use Modules\Core\Application\Action;
use Modules\SocialPromotion\Domain\Models\Audience;
use Modules\SocialPromotion\Domain\Services\AudienceMatcher;

final class EstimateAudienceAction extends Action
{
    /**
     * Candidates are scalar-only context snapshots. Emails, phones and IPs must
     * never be passed here — count and reason codes are the only output.
     *
     * @param  list<array<string, mixed>>  $candidates
     * @return array{eligible_count: int, total: int, reasons: array<string, int>}
     */
    public function handle(Audience $audience, array $candidates): array
    {
        $matcher = new AudienceMatcher;
        $rules = [
            'is_active' => $audience->is_active,
            'locale' => $audience->locale,
            'consent_required' => $audience->consent_required,
            'segment_codes' => $audience->segment_codes,
            'include_keywords' => $audience->include_keywords,
            'negative_keywords' => $audience->negative_keywords,
        ];

        $eligible = 0;
        $reasons = [];

        foreach ($candidates as $candidate) {
            $decision = $matcher->matches($rules, $candidate);
            if ($decision->eligible) {
                $eligible++;
            }

            foreach ($decision->reasons as $reason) {
                $reasons[$reason] = ($reasons[$reason] ?? 0) + 1;
            }
        }

        return [
            'eligible_count' => $eligible,
            'total' => count($candidates),
            'reasons' => $reasons,
        ];
    }
}

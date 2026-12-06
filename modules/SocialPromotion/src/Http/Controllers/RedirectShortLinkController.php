<?php

declare(strict_types=1);

namespace Modules\SocialPromotion\Http\Controllers;

use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Modules\SocialPromotion\Application\Actions\RecordClickAction;
use Modules\SocialPromotion\Domain\Models\Link;
use Modules\SocialPromotion\Domain\Services\TargetUrlGuard;

final class RedirectShortLinkController
{
    public function __invoke(Request $request, string $slug, RecordClickAction $recordClick): RedirectResponse
    {
        $link = Link::query()
            ->where('slug', $slug)
            ->where('is_active', true)
            ->firstOrFail();

        $guard = new TargetUrlGuard((array) config('social.allowed_hosts', []));
        if (! $guard->allows((string) $link->target_url)) {
            abort(404);
        }

        $clickKey = hash_hmac(
            'sha256',
            $link->slug.'|'.now()->toDateString(),
            (string) config('app.key'),
        );

        $recordClick->handle($link, $clickKey);

        $target = $this->appendUtmParameters((string) $link->target_url, (array) ($link->utm ?? []));

        return redirect()->away($target);
    }

    /**
     * @param  array<string, mixed>  $utm
     */
    private function appendUtmParameters(string $url, array $utm): string
    {
        $utm = array_filter($utm, static fn (mixed $value): bool => is_string($value) && $value !== '');
        if ($utm === []) {
            return $url;
        }

        $parts = parse_url($url);
        if ($parts === false) {
            return $url;
        }

        parse_str((string) ($parts['query'] ?? ''), $query);
        $query = array_merge($query, $utm);
        $queryString = http_build_query($query);

        $scheme = isset($parts['scheme']) ? $parts['scheme'].'://' : '';
        $user = (string) ($parts['user'] ?? '');
        $pass = isset($parts['pass']) ? ':'.$parts['pass'] : '';
        $auth = $user !== '' ? $user.$pass.'@' : '';
        $host = (string) ($parts['host'] ?? '');
        $port = isset($parts['port']) ? ':'.$parts['port'] : '';
        $path = (string) ($parts['path'] ?? '');
        $fragment = isset($parts['fragment']) ? '#'.$parts['fragment'] : '';

        return $scheme.$auth.$host.$port.$path.($queryString !== '' ? '?'.$queryString : '').$fragment;
    }
}

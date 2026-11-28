@php
    use Modules\Identity\Application\PartnerPanels;
    use Modules\Identity\Application\Services\ImpersonationSession;
    use Modules\Identity\Domain\Enums\PartnerType;

    $grant = ImpersonationSession::make()->current();
    $target = $grant?->target ?? auth()->user();

    $partnerType = null;
    if ($grant !== null && is_string($grant->target_panel)) {
        $role = PartnerPanels::tryRole($grant->target_panel);
        $partnerType = $role !== null ? PartnerType::tryFrom($role) : null;
    }
@endphp

@if ($grant !== null && $target !== null)
    <div role="region" aria-label="{{ __('identity::impersonation.title') }}" data-testid="impersonation-banner"
        style="position:sticky;top:0;z-index:60;display:flex;flex-wrap:wrap;align-items:center;gap:12px;
            padding:10px 18px;background:var(--rf-surface,#ffffff);border-bottom:1px solid var(--rf-line,#dfe5ee);
            color:var(--rf-ink,#172033);font-size:13px;line-height:1.4;">
        <span style="display:inline-flex;align-items:center;flex:none;padding:3px 9px;border-radius:999px;
            border:1px solid var(--rf-line,#dfe5ee);font-weight:600;letter-spacing:.03em;">
            {{ $partnerType?->getLabel() ?? __('identity::impersonation.role') }}
        </span>

        <strong aria-live="polite" style="font-weight:600;">
            {{ __('identity::impersonation.acting_as', ['name' => $target->name]) }}
        </strong>

        <form method="POST" action="{{ route('identity.impersonation.end') }}" style="margin-inline-start:auto;">
            @csrf
            <button type="submit"
                style="cursor:pointer;min-height:44px;padding:5px 12px;border-radius:8px;border:1px solid var(--rf-line,#dfe5ee);
                    background:transparent;color:inherit;font:inherit;font-weight:600;">
                {{ __('identity::impersonation.exit') }}
            </button>
        </form>
    </div>
@endif

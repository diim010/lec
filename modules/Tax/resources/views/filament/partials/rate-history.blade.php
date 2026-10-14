@if ($rates->isEmpty())
    <p class="tax-history-empty">{{ __('tax::rates.history_empty') }}</p>
@else
    <ul class="tax-history">
        @foreach ($rates as $rate)
            <li>
                <strong>{{ rtrim(rtrim((string) $rate->rate, '0'), '.') }} %</strong>
                <span>
                    {{ $rate->valid_from->toDateString() }} → {{ $rate->valid_to?->toDateString() ?? '∞' }}
                    @if ($rate->is_compound)
                        · {{ __('tax::rates.compound_short') }}
                    @endif
                    · {{ __('tax::fields.priority') }} {{ $rate->priority }}
                    · <code>{{ $rate->code }}</code>
                </span>
            </li>
        @endforeach
    </ul>
@endif

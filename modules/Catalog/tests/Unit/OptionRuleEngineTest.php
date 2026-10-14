<?php

use Modules\Catalog\Domain\Enums\OptionRuleType;
use Modules\Catalog\Domain\Enums\OptionType;
use Modules\Catalog\Domain\Services\ConditionEvaluator;
use Modules\Catalog\Domain\Services\OptionRuleEngine;
use Modules\Catalog\Tests\Support\OptionFixtures as F;

beforeEach(function () {
    $this->engine = new OptionRuleEngine(new ConditionEvaluator);
    $this->definitions = F::apparel();
    $codes = fn ($outcome) => array_map(fn ($e) => "{$e->option}:{$e->code}", $outcome->errors);
    $this->codes = $codes;
});

it('accepts a complete valid selection', function () {
    $outcome = $this->engine->evaluate($this->definitions, [], ['color' => 'red', 'size' => 'm'], 'en');

    expect($outcome->isValid())->toBeTrue()
        ->and($outcome->states['color']->required)->toBeTrue()
        ->and($outcome->states['engraving']->required)->toBeFalse()
        ->and($outcome->states['color']->allowedValues)->toBe(['red', 'blue', 'green'])
        ->and($outcome->states['engraving']->allowedValues)->toBeNull();
});

it('reports missing required, unknown options and invalid or multiple values', function () {
    $outcome = $this->engine->evaluate($this->definitions, [], ['size' => ['s', 'm'], 'color' => 'pink', 'ghost' => 'x'], 'en');

    expect(($this->codes)($outcome))->toEqualCanonicalizing(['ghost:unknown_option', 'color:invalid_value', 'size:single_value_only']);

    $missing = $this->engine->evaluate($this->definitions, [], [], 'en');
    expect(($this->codes)($missing))->toEqualCanonicalizing(['color:required', 'size:required']);
});

it('validates free-form options by their config', function () {
    $options = [
        F::option('engraving', OptionType::Text, required: false, variant: false, config: ['max_length' => 5, 'regex' => '^[A-Z]+$']),
        F::option('copies', OptionType::Number, required: false, variant: false, config: ['min' => 1, 'max' => 10, 'step' => 1]),
        F::option('ship', OptionType::Date, required: false, variant: false, config: ['min_days' => 2, 'max_days' => 30]),
    ];

    $bad = $this->engine->evaluate($options, [], ['engraving' => 'toolong', 'copies' => '11.5', 'ship' => (new DateTimeImmutable('+1 day'))->format('Y-m-d')], 'en');
    expect(($this->codes)($bad))->toContain('engraving:too_long', 'engraving:bad_format', 'copies:too_large', 'copies:bad_step', 'ship:date_too_early');

    $ok = $this->engine->evaluate($options, [], ['engraving' => 'ABC', 'copies' => '3', 'ship' => (new DateTimeImmutable('+10 days'))->format('Y-m-d')], 'en');
    expect($ok->isValid())->toBeTrue();

    $garbage = $this->engine->evaluate($options, [], ['ship' => 'not-a-date'], 'en');
    expect(($this->codes)($garbage))->toBe(['ship:bad_date']);

    $notNumber = $this->engine->evaluate($options, [], ['copies' => 'abc'], 'en');
    expect(($this->codes)($notNumber))->toBe(['copies:not_a_number']);
});

it('shows_if hides an option until the condition holds and flags submitted selections', function () {
    $rules = [F::rule(OptionRuleType::ShowsIf, ['option' => 'material', 'in' => ['metal']], 'engraving')];

    $hidden = $this->engine->evaluate($this->definitions, $rules, ['color' => 'red', 'size' => 'm', 'material' => 'cotton'], 'en');
    expect($hidden->states['engraving']->visible)->toBeFalse()->and($hidden->isValid())->toBeTrue();

    $submitted = $this->engine->evaluate($this->definitions, $rules, ['color' => 'red', 'size' => 'm', 'material' => 'cotton', 'engraving' => 'Hi'], 'en');
    expect(($this->codes)($submitted))->toBe(['engraving:not_available'])
        ->and($submitted->effectiveSelections)->not->toHaveKey('engraving');

    $shown = $this->engine->evaluate($this->definitions, $rules, ['color' => 'red', 'size' => 'm', 'material' => 'metal', 'engraving' => 'Hi'], 'en');
    expect($shown->states['engraving']->visible)->toBeTrue()->and($shown->isValid())->toBeTrue();
});

it('shows_if on specific values narrows the allowed values', function () {
    $rules = [F::rule(OptionRuleType::ShowsIf, ['option' => 'size', 'in' => ['l']], 'color', ['green'])];

    $outcome = $this->engine->evaluate($this->definitions, $rules, ['size' => 'm', 'color' => 'green'], 'en');

    expect($outcome->states['color']->allowedValues)->toBe(['red', 'blue'])
        ->and(($this->codes)($outcome))->toBe(['color:value_not_available']);

    expect($this->engine->evaluate($this->definitions, $rules, ['size' => 'l', 'color' => 'green'], 'en')->isValid())->toBeTrue();
});

it('hides chains of options consistently (hidden selections do not satisfy other conditions)', function () {
    $rules = [
        F::rule(OptionRuleType::ShowsIf, ['option' => 'material', 'in' => ['metal']], 'engraving'),
        F::rule(OptionRuleType::Requires, ['option' => 'engraving', 'filled' => true], 'size', ['l'], ['en' => 'Engraved items ship in L only']),
    ];

    // engraving is hidden for cotton → its (submitted) text must not trigger the requires rule.
    $outcome = $this->engine->evaluate($this->definitions, $rules, ['color' => 'red', 'size' => 'm', 'material' => 'cotton', 'engraving' => 'Hi'], 'en');
    expect(($this->codes)($outcome))->toBe(['engraving:not_available']);
});

it('excludes forbids values (with the rule message) and prunes the allowed set', function () {
    $rules = [F::rule(OptionRuleType::Excludes, ['option' => 'color', 'in' => ['red']], 'size', ['s'], ['en' => 'Red is not made in S', 'ru' => 'Красный не шьём в S'])];

    $outcome = $this->engine->evaluate($this->definitions, $rules, ['color' => 'red', 'size' => 's'], 'en');
    expect($outcome->errors)->toHaveCount(1)
        ->and($outcome->errors[0]->message)->toBe('Red is not made in S')
        ->and($outcome->states['size']->allowedValues)->toBe(['m', 'l']);

    $ru = $this->engine->evaluate($this->definitions, $rules, ['color' => 'red', 'size' => 's'], 'ru');
    expect($ru->errors[0]->message)->toBe('Красный не шьём в S');

    expect($this->engine->evaluate($this->definitions, $rules, ['color' => 'blue', 'size' => 's'], 'en')->isValid())->toBeTrue();
});

it('excludes on a whole option makes it unavailable', function () {
    $rules = [F::rule(OptionRuleType::Excludes, ['option' => 'material', 'in' => ['cotton']], 'engraving')];

    $outcome = $this->engine->evaluate($this->definitions, $rules, ['color' => 'red', 'size' => 'm', 'material' => 'cotton', 'engraving' => 'Hi'], 'en');

    expect(($this->codes)($outcome))->toBe(['engraving:excluded'])->and($outcome->states['engraving']->visible)->toBeFalse();
});

it('requires makes an optional option or specific values mandatory', function () {
    $rules = [
        F::rule(OptionRuleType::Requires, ['option' => 'material', 'in' => ['metal']], 'engraving'),
        F::rule(OptionRuleType::Requires, ['option' => 'color', 'in' => ['green']], 'size', ['l', 'm']),
    ];

    $missing = $this->engine->evaluate($this->definitions, $rules, ['color' => 'red', 'size' => 's', 'material' => 'metal'], 'en');
    expect(($this->codes)($missing))->toBe(['engraving:required'])->and($missing->states['engraving']->required)->toBeTrue();

    $wrongSize = $this->engine->evaluate($this->definitions, $rules, ['color' => 'green', 'size' => 's'], 'en');
    expect(($this->codes)($wrongSize))->toBe(['size:required_value']);

    expect($this->engine->evaluate($this->definitions, $rules, ['color' => 'green', 'size' => 'l'], 'en')->isValid())->toBeTrue();
});

it('supports checkbox options with several values', function () {
    $options = [F::option('extras', OptionType::Checkbox, ['gift', 'wrap', 'card'], required: false)];

    expect($this->engine->evaluate($options, [], ['extras' => ['gift', 'card']], 'en')->isValid())->toBeTrue();

    $rules = [F::rule(OptionRuleType::Excludes, ['option' => 'extras', 'in' => ['gift']], 'extras', ['wrap'])];
    expect($this->engine->evaluate($options, $rules, ['extras' => ['gift', 'wrap']], 'en')->errors)->toHaveCount(1);
});

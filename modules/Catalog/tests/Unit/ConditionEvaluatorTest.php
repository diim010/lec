<?php

use Modules\Catalog\Domain\Exceptions\CatalogRuleViolation;
use Modules\Catalog\Domain\Services\ConditionEvaluator;

beforeEach(fn () => $this->evaluator = new ConditionEvaluator);

it('evaluates leaf operators', function (array $node, array $selection, bool $expected) {
    expect($this->evaluator->evaluate($node, $selection))->toBe($expected);
})->with([
    'in matches' => [['option' => 'material', 'in' => ['metal', 'wood']], ['material' => 'metal'], true],
    'in misses' => [['option' => 'material', 'in' => ['metal']], ['material' => 'wood'], false],
    'in with checkbox list' => [['option' => 'extras', 'in' => ['gift']], ['extras' => ['wrap', 'gift']], true],
    'not_in true when nothing selected' => [['option' => 'size', 'not_in' => ['xs']], [], true],
    'not_in false when excluded value chosen' => [['option' => 'size', 'not_in' => ['xs']], ['size' => 'xs'], false],
    'filled true' => [['option' => 'text', 'filled' => true], ['text' => 'Hello'], true],
    'filled false for empty string' => [['option' => 'text', 'filled' => true], ['text' => ''], false],
    'filled false operand' => [['option' => 'text', 'filled' => false], [], true],
    'empty true' => [['option' => 'text', 'empty' => true], ['text' => null], true],
    'gt' => [['option' => 'qty', 'gt' => 5], ['qty' => '6'], true],
    'gt equal' => [['option' => 'qty', 'gt' => 5], ['qty' => '5'], false],
    'gte equal' => [['option' => 'qty', 'gte' => 5], ['qty' => '5'], true],
    'lt' => [['option' => 'qty', 'lt' => 5], ['qty' => '4.5'], true],
    'lte' => [['option' => 'qty', 'lte' => 5], ['qty' => '5'], true],
    'numeric compare on non-number is false' => [['option' => 'qty', 'gt' => 1], ['qty' => 'abc'], false],
]);

it('evaluates nested all / any / not trees', function () {
    $tree = ['all' => [
        ['option' => 'material', 'in' => ['metal']],
        ['any' => [
            ['option' => 'size', 'not_in' => ['xs']],
            ['option' => 'text', 'filled' => true],
        ]],
    ]];

    expect($this->evaluator->evaluate($tree, ['material' => 'metal', 'size' => 'l']))->toBeTrue()
        ->and($this->evaluator->evaluate($tree, ['material' => 'metal', 'size' => 'xs']))->toBeFalse()
        ->and($this->evaluator->evaluate($tree, ['material' => 'metal', 'size' => 'xs', 'text' => 'x']))->toBeTrue()
        ->and($this->evaluator->evaluate($tree, ['material' => 'wood', 'size' => 'l']))->toBeFalse()
        ->and($this->evaluator->evaluate(['not' => ['option' => 'a', 'in' => ['1']]], ['a' => '1']))->toBeFalse();
});

it('treats empty composites as vacuous truth / falsity', function () {
    expect($this->evaluator->evaluate(['all' => []], []))->toBeTrue()
        ->and($this->evaluator->evaluate(['any' => []], []))->toBeFalse();
});

it('lists the options a condition depends on', function () {
    $tree = ['all' => [['option' => 'a', 'in' => ['1']], ['any' => [['option' => 'b', 'filled' => true], ['not' => ['option' => 'a', 'empty' => true]]]]]];

    expect($this->evaluator->referencedOptions($tree))->toEqualCanonicalizing(['a', 'b']);
});

it('rejects malformed leaves', function (array $node) {
    $this->evaluator->assertValid($node);
})->with([
    'no option' => [['in' => ['x']]],
    'no operator' => [['option' => 'a']],
    'two operators' => [['option' => 'a', 'in' => ['x'], 'filled' => true]],
    'nested bad leaf' => [['all' => [['option' => 'a', 'in' => ['x']], ['option' => 'b']]]],
])->throws(CatalogRuleViolation::class);

it('accepts well-formed trees and the empty condition', function () {
    $this->evaluator->assertValid([]);
    $this->evaluator->assertValid(['all' => [['option' => 'a', 'in' => ['x']], ['not' => ['option' => 'b', 'empty' => true]]]]);

    expect(true)->toBeTrue();
});

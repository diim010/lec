<?php

use Modules\Catalog\Domain\Models\Category;
use Modules\Core\Domain\Exceptions\DomainRuleViolation;

it('maintains materialized path and depth', function () {
    $root = Category::factory()->create();
    $child = Category::factory()->under($root)->create();
    $leaf = Category::factory()->under($child)->create();

    expect($root->fresh()->path)->toBe("/{$root->id}/")
        ->and($root->fresh()->depth)->toBe(0)
        ->and($child->fresh()->path)->toBe("/{$root->id}/{$child->id}/")
        ->and($leaf->fresh()->depth)->toBe(2)
        ->and($leaf->fresh()->pathIds())->toBe([$root->id, $child->id, $leaf->id]);
});

it('moves a whole subtree and fixes paths and depths', function () {
    $a = Category::factory()->create();
    $b = Category::factory()->create();
    $a1 = Category::factory()->under($a)->create();
    $a11 = Category::factory()->under($a1)->create();

    $a1->update(['parent_id' => $b->id]);

    expect($a1->fresh()->path)->toBe("/{$b->id}/{$a1->id}/")
        ->and($a11->fresh()->path)->toBe("/{$b->id}/{$a1->id}/{$a11->id}/")
        ->and($a11->fresh()->depth)->toBe(2)
        ->and($a->fresh()->path)->toBe("/{$a->id}/")
        ->and(Category::descendantsOf($b->fresh())->pluck('id')->sort()->values()->all())->toBe(collect([$b->id, $a1->id, $a11->id])->sort()->values()->all());
});

it('moves a node to the root', function () {
    $root = Category::factory()->create();
    $child = Category::factory()->under($root)->create();
    $grandchild = Category::factory()->under($child)->create();

    $child->update(['parent_id' => null]);

    expect($child->fresh()->path)->toBe("/{$child->id}/")
        ->and($child->fresh()->depth)->toBe(0)
        ->and($grandchild->fresh()->path)->toBe("/{$child->id}/{$grandchild->id}/")
        ->and($grandchild->fresh()->depth)->toBe(1);
});

it('refuses to move a category into its own subtree', function () {
    $root = Category::factory()->create();
    $child = Category::factory()->under($root)->create();

    $root->update(['parent_id' => $child->id]);
})->throws(DomainRuleViolation::class);

<?php

declare(strict_types=1);

namespace Modules\Catalog\Filament\Support;

use Filament\Notifications\Notification;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Gate;
use Modules\Catalog\Application\Actions\ChangeProductStatus;
use Modules\Catalog\Domain\Enums\ProductStatus;
use Modules\Catalog\Domain\Models\Product;
use Modules\Core\Domain\Exceptions\DomainRuleViolation;

/**
 * Applies a status through the domain action for one or many products. Products that violate a rule
 * (for example no active variant to publish) are skipped and reported, the rest still change.
 */
final class ChangesProductStatus
{
    /**
     * @param  iterable<Model>  $products  non-product models are ignored
     * @return int number of products whose status changed
     */
    public static function apply(iterable $products, ProductStatus $status): int
    {
        $changed = 0;
        $failures = [];

        foreach ($products as $product) {
            if (! $product instanceof Product) {
                continue;
            }

            $ability = $status === ProductStatus::Active ? 'publish' : 'update';
            if (! Gate::allows($ability, $product)) {
                $failures[] = $product->sku.': '.__('catalog::products_ui.notifications.not_allowed');

                continue;
            }

            try {
                ChangeProductStatus::make()->handle($product, $status);
                $changed++;
            } catch (DomainRuleViolation $violation) {
                $failures[] = $product->sku.': '.$violation->getMessage();
            }
        }

        if ($changed > 0) {
            Notification::make()->success()
                ->title(__('catalog::products_ui.notifications.status_changed', ['count' => $changed, 'status' => $status->getLabel()]))
                ->send();
        }

        if ($failures !== []) {
            Notification::make()->danger()
                ->title(__('catalog::products_ui.notifications.status_failed', ['count' => count($failures)]))
                ->body(implode("\n", array_slice($failures, 0, 5)))
                ->persistent()
                ->send();
        }

        return $changed;
    }
}

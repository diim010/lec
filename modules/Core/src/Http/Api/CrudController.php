<?php

declare(strict_types=1);

namespace Modules\Core\Http\Api;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Http\Resources\Json\JsonResource;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Spatie\QueryBuilder\AllowedFilter;
use Spatie\QueryBuilder\AllowedSort;
use Spatie\QueryBuilder\QueryBuilder;

/**
 * Conventional admin CRUD endpoint (ADR-0008): policy-authorized, filter/sort/include via
 * spatie/laravel-query-builder (?filter[x]=&sort=-y&include=z), offset or cursor pagination,
 * validation through rules(), records addressed by public_id. Subclasses declare:
 *
 *   protected string $model = Currency::class;
 *   protected string $resource = CurrencyResource::class;
 *   protected function rules(?Model $record): array { ... }
 *
 * Writes go through persist() so subclasses can delegate to an Action.
 *
 * @template TModel of Model
 */
abstract class CrudController
{
    /** @var class-string<TModel> */
    protected string $model;

    /** @var class-string<JsonResource> */
    protected string $resource;

    protected string $routeKey = 'public_id';

    protected int $perPage = 25;

    protected int $maxPerPage = 100;

    protected bool $cursorPagination = false;

    /**
     * @return list<string|AllowedFilter>
     */
    protected function filters(): array
    {
        return [];
    }

    /**
     * @return list<string|AllowedSort>
     */
    protected function sorts(): array
    {
        return ['created_at'];
    }

    protected function defaultSort(): string
    {
        return '-created_at';
    }

    /**
     * @return list<string>
     */
    protected function includes(): array
    {
        return [];
    }

    /**
     * @return array<string, mixed>
     */
    abstract protected function rules(?Model $record): array;

    /**
     * @param  Builder<TModel>  $query
     * @return Builder<TModel>
     */
    protected function scope(Builder $query, Request $request): Builder
    {
        return $query;
    }

    public function index(Request $request): AnonymousResourceCollection
    {
        Gate::authorize('viewAny', $this->model);

        $query = QueryBuilder::for($this->scope($this->model::query(), $request), $request)
            ->allowedFilters(...$this->filters())
            ->allowedSorts(...$this->sorts())
            ->allowedIncludes(...$this->includes())
            ->defaultSort($this->defaultSort());

        $perPage = min(max((int) $request->integer('per_page', $this->perPage), 1), $this->maxPerPage);

        $page = $this->cursorPagination
            ? $query->cursorPaginate($perPage)->withQueryString()
            : $query->paginate($perPage)->withQueryString();

        return $this->resource::collection($page);
    }

    public function show(Request $request, string $id): JsonResource|JsonResponse
    {
        $record = $this->find($id, $request);
        Gate::authorize('view', $record);

        return new $this->resource($record);
    }

    public function store(Request $request): JsonResponse
    {
        Gate::authorize('create', $this->model);

        $data = $request->validate($this->rules(null));
        $record = DB::transaction(fn (): Model => $this->persist(new $this->model, $data, $request));

        return (new $this->resource($record->refresh()))->response()->setStatusCode(201);
    }

    public function update(Request $request, string $id): JsonResource|JsonResponse
    {
        $record = $this->find($id, $request);
        Gate::authorize('update', $record);

        $data = $request->validate($this->rules($record));
        $record = DB::transaction(fn (): Model => $this->persist($record, $data, $request));

        return new $this->resource($record->refresh());
    }

    public function destroy(Request $request, string $id): Response
    {
        $record = $this->find($id, $request);
        Gate::authorize('delete', $record);

        DB::transaction(fn () => $record->delete());

        return response()->noContent();
    }

    /**
     * @param  TModel  $record
     * @param  array<string, mixed>  $data
     * @return TModel
     */
    protected function persist(Model $record, array $data, Request $request): Model
    {
        $record->fill($data)->save();

        return $record;
    }

    /**
     * @return TModel
     */
    protected function find(string $id, Request $request): Model
    {
        return QueryBuilder::for($this->scope($this->model::query(), $request), $request)
            ->allowedIncludes(...$this->includes())
            ->where($this->routeKey, $id)
            ->firstOrFail();
    }
}

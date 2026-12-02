<?php

namespace Kitar\Dynamodb\Query;

use Closure;
use Traversable;
use Kitar\Dynamodb\Connection;
use Kitar\Dynamodb\Query\Grammar;
use Kitar\Dynamodb\Query\Processor;
use Kitar\Dynamodb\Query\ExpressionAttributes;
use Illuminate\Contracts\Support\Arrayable;
use Illuminate\Support\Str;
use Illuminate\Database\Query\Builder as BaseBuilder;

class Builder extends BaseBuilder
{
    /**
     * Name of the index.
     * @var string|null
     */
    public $index;

    /**
     * The key.
     * @var array
     */
    public $key = [];

    /**
     * The item.
     * @var array
     */
    public $item = [];

    /**
     * The key/values to update.
     * @var array
     */
    public $updates = [
        'set' => [],
        'remove' => []
    ];

    /**
     * Keys array for BatchGetItem
     * https://docs.aws.amazon.com/amazondynamodb/latest/APIReference/API_BatchGetItem.html
     * @var array
     */
    public $batch_get_keys = [];

    /**
     * RequestItems array for BatchWriteItem
     * https://docs.aws.amazon.com/amazondynamodb/latest/APIReference/API_BatchWriteItem.html
     * @var array
     */
    public $batch_write_request_items = [];

    /**
     * ScanIndexForward option.
     */
    public $scan_index_forward;

    /**
     * LastEvaluatedKey option.
     * @var array|null
     */
    public $exclusive_start_key;

    /**
     * ConsistentRead option.
     * @var boolean|null
     */
    public $consistent_read;

    /**
     * dry run option.
     * @var boolean
     */
    public $dry_run = false;

    /**
     * The model class name used to transform the DynamoDB responses.
     * @var string|null
     */
    public $model_class;

    /**
     * The ExpressionAttributes object.
     * @var Kitar\Dynamodb\Query\ExpressionAttributes
     */
    protected $expression_attributes;

    /**
     * Available where methods which will pass to dedicated queries.
     * @var array
     */
    protected $available_wheres;

    /**
     * The attribute name to place compiled wheres.
     * @var string
     */
    protected $where_as;

    /**
     * Dedicated query for building FilterExpression.
     * @var \Kitar\Dynamodb\Query\Builder
     */
    protected $filter_query;

    /**
     * Dedicated query for building ConditionExpression.
     * @var \Kitar\Dynamodb\Query\Builder
     */
    protected $condition_query;

    /**
     * Dedicated query for building KeyConditionExpression.
     * @var \Kitar\Dynamodb\Query\Builder
     */
    protected $key_condition_query;

    /**
     * The attributes to be returned in the result
     * @var string
     */
    protected $selectAttributes = 'ALL_ATTRIBUTES';

    /**
     * Create a new query builder instance.
     *
     * @param \Kitar\Dynamodb\Connection $connection
     * @param \Kitar\Dynamodb\Query\Grammar|null $grammar
     * @param \Kitar\Dynamodb\Query\Processor|null $processor
     * @param \Kitar\Dynamodb\Query\ExpressionAttributes|null $expression_attributes
     * @param bool $is_nested_query
     * @return void
     */
    public function __construct(Connection $connection, ?Grammar $grammar = null, ?Processor $processor = null, $expression_attributes = null, $is_nested_query = false)
    {
        $this->connection = $connection;

        $this->grammar = $grammar ?: $connection->getQueryGrammar();

        $this->processor = $processor ?: $connection->getPostProcessor();

        // Nested queries share the ExpressionAttributes and do not need dedicated queries.
        $this->expression_attributes = $expression_attributes ?? new ExpressionAttributes();

        if (! $is_nested_query) {
            $this->initializeDedicatedQueries();
        }
    }

    /**
     * Set the index name.
     *
     * @param string $index
     * @return $this
     */
    public function index(string $index)
    {
        $this->index = $index;

        return $this;
    }

    /**
     * Set the key.
     *
     * @param array $key
     * @return $this
     */
    public function key(array $key)
    {
        $this->key = $key;

        return $this;
    }

    /**
     * Set the ScanIndexForward option.
     *
     * @param bool $bool
     * @return $this
     */
    public function scanIndexForward($bool)
    {
        $this->scan_index_forward = $bool;

        return $this;
    }

    /**
     * Set the ExclusiveStartKey option.
     *
     * @param array $key
     * @return $this
     */
    public function exclusiveStartKey($key)
    {
        $this->exclusive_start_key = $key;

        return $this;
    }

    /**
     * Set the ConsistentRead option.
     *
     * @param bool $active
     * @return $this
     */
    public function consistentRead($active = true)
    {
        $this->consistent_read = $active;

        return $this;
    }

    /**
     * Set the dry run option.
     *
     * @param bool $active
     * @return $this
     */
    public function dryRun($active = true)
    {
        $this->dry_run = $active;

        return $this;
    }

    /**
     * If set, response items will be converted to the model instance by using:
     * (new $model_class)->newFromBuilder($item).
     *
     * @var string
     * @return $this
     */
    public function usingModel($class_name)
    {
        $this->model_class = $class_name;

        return $this;
    }

    /**
     * Set key name of wheres. eg. FilterExpression
     *
     * @param string $condition_key_name
     * @return $this
     */
    protected function whereAs($condition_key_name)
    {
        $this->where_as = $condition_key_name;

        return $this;
    }

    /**
     * Get the where_as attribute.
     *
     * @return string
     */
    public function getWhereAs()
    {
        return $this->where_as;
    }

    /**
     * Set select attributes
     *
     * @param  string  $selectAttributes
     * @return $this
     */
    protected function selectAttributes(string $selectAttributes) {
        $this->selectAttributes = $selectAttributes;

        return $this;
    }

    /**
     * Get item.
     *
     * @param array|null $key
     * @return array|null
     */
    public function getItem($key = null)
    {
        if ($key) {
            $this->key($key);
        }

        return $this->process('getItem', 'processSingleItem');
    }

    /**
     * Put item.
     *
     * @param array $item
     * @return \Aws\Result
     */
    public function putItem($item)
    {
        $this->item = $item;

        return $this->process('putItem', null);
    }

    /**
     * Delete item.
     *
     * @param array $key;
     * @return \Aws\Result
     */
    public function deleteItem($key)
    {
        $this->key($key);

        return $this->process('deleteItem', null);
    }

    /**
     * Update item.
     *
     * @param array $item
     * @return array|null
     */
    public function updateItem($item)
    {
        foreach ($item as $name => $value) {
            $name = $this->expression_attributes->addName($name);

            // If value is null, it will pass to REMOVE actions.
            if ($value === null) {
                $this->updates['remove'][] = $name;

            // If value set, it will pass to SET actions.
            } else {
                $value = $this->expression_attributes->addValue($value);
                $this->updates['set'][] = "{$name} = {$value}";
            }
        }

        return $this->process('updateItem', 'processSingleItem');
    }

    public function batchGetItem($keys)
    {
        $this->batch_get_keys = $keys;

        return $this->process('batchGetItem', 'processBatchGetItems');
    }

    public function batchPutItem($items)
    {
        $this->batch_write_request_items = collect($items)->map(function ($item) {
            return [
                'PutRequest' => [
                    'Item' => $item,
                ],
            ];
        })->toArray();

        return $this->batchWriteItem();
    }

    public function batchDeleteItem($keys)
    {
        $this->batch_write_request_items = collect($keys)->map(function ($key) {
            return [
                'DeleteRequest' => [
                    'Key' => $key,
                ],
            ];
        })->toArray();

        return $this->batchWriteItem();
    }

    public function batchWriteItem($request_items = [])
    {
        if (! empty($request_items)) {
            $this->batch_write_request_items = $request_items;
        }

        return $this->process('batchWriteItem', null);
    }

    public function count($columns = '*') {
        // Like Laravel's count(), run on a clone so that this builder keeps its columns and
        // select attributes for the following calls (e.g. query()).
        return (clone $this)->select([])->selectAttributes('COUNT')->process('clientQuery', 'processCount');
    }

    /**
     * @inheritdoc
     */
    public function increment($column, $amount = 1, array $extra = [])
    {
        return $this->incrementOrDecrement($column, '+', $amount, $extra);
    }

    /**
     * @inheritdoc
     */
    public function decrement($column, $amount = 1, array $extra = [])
    {
        return $this->incrementOrDecrement($column, '-', $amount, $extra);
    }

    /**
     * Increment or decrement column's value by a given amount.
     *
     * @param $column
     * @param $symbol
     * @param int $amount
     * @param array $extra
     * @return array|\Aws\Result|Aws\Result|\Illuminate\Support\Collection
     */
    protected function incrementOrDecrement($column, $symbol, $amount = 1, array $extra = [])
    {
        $name = $this->expression_attributes->addName($column);
        $value = $this->expression_attributes->addValue($amount);
        $this->updates['set'][] = "{$name} = {$name} {$symbol} {$value}";

        return $this->updateItem($extra);
    }

    /**
     * Query.
     *
     * @return \Illuminate\Support\Collection|array
     */
    public function query()
    {
        return $this->process('clientQuery', 'processMultipleItems');
    }

    /**
     * Scan.
     *
     * @param  array $columns
     * @return \Illuminate\Support\Collection|array
     */
    public function scan($columns = [])
    {
        if (! empty($columns)) {
            $this->select($columns);
        }

        return $this->process('scan', 'processMultipleItems');
    }

    /**
     * Make individual Builder instance for condition types.
     *
     * @return void
     */
    protected function initializeDedicatedQueries()
    {
        // Set builder instances.
        $this->filter_query = $this->newQuery()->whereAs('FilterExpression');
        $this->condition_query = $this->newQuery()->whereAs('ConditionExpression');
        $this->key_condition_query = $this->newQuery()->whereAs('KeyConditionExpression');

        // Make method map.
        // Array of: 'incomingMethodName' => [ 'target_builder_instance_name', 'targetMethodName' ]
        foreach (['filter', 'condition', 'key_condition'] as $query_type) {
            foreach (['', 'or'] as $boolean) {
                foreach (['', 'in', 'between'] as $where_type) {
                    $target_query = $query_type . '_query';
                    $source_method = Str::camel(implode('_', [$boolean, $query_type, $where_type]));
                    $target_method = Str::camel(implode('_', [$boolean, 'where', $where_type]));

                    $this->available_wheres[$source_method] = [$target_query, $target_method];
                }
            }
        }
    }

    /**
     * Perform where methods within dedicated queries.
     *
     * @param string $method
     * @param array $parameters
     * @return $this
     */
    public function __call($method, $parameters)
    {
        if (isset($this->available_wheres[$method])) {
            $target_query = $this->available_wheres[$method][0];
            $target_method = $this->available_wheres[$method][1];

            $this->$target_query = call_user_func_array([$this->$target_query, $target_method], $parameters);

            return $this;
        }

        if ($this->hasNamedScope($method)) {
            return $this->callNamedScope($method, $parameters);
        }

        if (static::hasMacro($method)) {
            return $this->macroCall($method, $parameters);
        }

        // Laravel's dynamic where (e.g. whereName()) is omitted: wheres on this builder are not compiled.
        static::throwBadMethodCallException($method);
    }

    /**
     * Determine if the given model has a scope.
     *
     * @param  string  $scope
     *
     * @return bool
     */
    public function hasNamedScope($scope)
    {
        // This builder has the model class instead of an instance.
        return $this->model_class && (new $this->model_class)->hasNamedScope($scope);
    }

    /**
     * Apply the given named scope on the current builder instance.
     *
     * @param  string  $scope
     * @param  array  $parameters
     *
     * @return mixed
     */
    protected function callNamedScope($scope, array $parameters = [])
    {
        // Like Eloquent's callScope(), count the wheres before the scope so that the ones it adds
        // are grouped on their own. The wheres are kept in three dedicated queries here, so each
        // of them is grouped. Global scopes do not exist here.
        $queries = [$this->filter_query, $this->condition_query, $this->key_condition_query];

        $originalWhereCounts = array_map(fn ($query) => count($query->wheres), $queries);

        $result = (new $this->model_class)->callNamedScope($scope, array_merge([$this], $parameters)) ?? $this;

        foreach ($queries as $i => $query) {
            if (count($query->wheres) > $originalWhereCounts[$i]) {
                $this->addNewWheresWithinGroup($query, $originalWhereCounts[$i]);
            }
        }

        return $result;
    }

    /**
     * Nest where conditions by slicing them at the given where count.
     *
     * @param  \Kitar\Dynamodb\Query\Builder  $query
     * @param  int  $originalWhereCount
     * @return void
     */
    protected function addNewWheresWithinGroup(self $query, $originalWhereCount)
    {
        // Here, we totally remove all of the where clauses since we are going to
        // rebuild them as nested queries by slicing the groups of wheres into
        // their own sections. This is to prevent any confusing logic order.
        $allWheres = $query->wheres;

        $query->wheres = [];

        $this->groupWhereSliceForScope(
            $query, array_slice($allWheres, 0, $originalWhereCount)
        );

        $this->groupWhereSliceForScope(
            $query, array_slice($allWheres, $originalWhereCount)
        );
    }

    /**
     * Create a where slice for scope and add it to the query when it contains an "or".
     *
     * @param  \Kitar\Dynamodb\Query\Builder  $query
     * @param  array  $whereSlice
     * @return void
     */
    protected function groupWhereSliceForScope(self $query, $whereSlice)
    {
        $whereBooleans = collect($whereSlice)->pluck('boolean');

        // Here we'll check if the given subset of where clauses contains any "or"
        // booleans and in this case create a nested where expression. That way
        // we don't add any unnecessary nesting thus keeping the query clean.
        if ($whereBooleans->contains(fn ($logicalOperator) => str_contains($logicalOperator, 'or'))) {
            $query->wheres[] = $this->createNestedWhere(
                $query, $whereSlice, str_replace(' not', '', $whereBooleans->first())
            );
        } else {
            $query->wheres = array_merge($query->wheres, $whereSlice);
        }
    }

    /**
     * Create a nested where from the given slice of wheres.
     *
     * @param  \Kitar\Dynamodb\Query\Builder  $query  The dedicated query that holds the wheres.
     * @param  array  $whereSlice
     * @param  string  $boolean
     * @return array
     */
    protected function createNestedWhere(self $query, $whereSlice, $boolean = 'and')
    {
        // Unlike Eloquent, the nested query comes from the dedicated query, not from this builder.
        $whereGroup = $query->forNestedWhere();

        $whereGroup->wheres = $whereSlice;

        return ['type' => 'Nested', 'query' => $whereGroup, 'boolean' => $boolean];
    }

    /**
     * @inheritdoc
     *
     * The Expression, subquery, JSON and bitwise branches of Laravel's where() are omitted
     * because DynamoDB cannot express them.
     */
    public function where($column, $operator = null, $value = null, $boolean = 'and')
    {
        // If the column is an array, we will assume it is an array of key-value pairs
        // and can add them each as a where clause. We will maintain the boolean we
        // received when the method was called and pass it into the nested where.
        if (is_array($column)) {
            return $this->addArrayOfWheres($column, $boolean);
        }

        // Here we will make some assumptions about the operator. If only 2 values are
        // passed to the method, we will assume that the operator is an equals sign
        // and keep going. Otherwise, we'll require the operator to be passed in.
        // A function name such as attribute_exists is an operator, not a value.
        [$value, $operator] = $this->prepareValueAndOperator(
            $value, $operator, func_num_args() === 2 && ! in_array($operator, $this->grammar->getFunctions(), true)
        );

        // If the column is actually a Closure instance, we will assume the developer
        // wants to begin a nested where statement which is wrapped in parentheses.
        // We will add that Closure to the query and return back out immediately.
        if ($column instanceof Closure) {
            return $this->whereNested($column, $boolean);
        }

        // If the given operator is not found in the list of valid operators we will
        // assume that the developer is just short-cutting the '=' operators and
        // we will set the operators to '=' and set the values appropriately.
        if ($this->invalidOperator($operator)) {
            [$value, $operator] = [$operator, '='];
        }

        // Convert column and value to ExpressionAttributes. A null value is a DynamoDB
        // NULL for comparison operators, and absent for functions such as attribute_exists.
        $column = $this->expression_attributes->addName($column);

        if ($value !== null || in_array($operator, $this->operators, true)) {
            $value = $this->expression_attributes->addValue($value);
        }

        $type = 'Basic';

        // Now that we are working with just a simple query we can put the elements
        // in our array and add the query binding to our array of bindings that
        // will be bound to each SQL statements when it is finally executed.
        $this->wheres[] = [
            'type' => $type, 'column' => $column, 'operator' => $operator, 'value' => $value, 'boolean' => $boolean,
        ];

        $this->addBinding($this->flattenValue($value), 'where');

        return $this;
    }

    /**
     * @inheritdoc
     */
    public function orWhere($column, $operator = null, $value = null)
    {
        [$value, $operator] = $this->prepareValueAndOperator(
            $value, $operator, func_num_args() === 2 && ! in_array($operator, $this->grammar->getFunctions(), true)
        );

        return $this->where($column, $operator, $value, 'or');
    }

    /**
     * @inheritdoc
     */
    public function whereIn($column, $values, $boolean = 'and', $not = false)
    {
        if ($values instanceof Arrayable) {
            $values = $values->toArray();
        }

        // Replace the column and values with placeholders before the parent builds the clause.
        $column = $this->expression_attributes->addName($column);

        foreach ($values as &$value) {
            $value = $this->expression_attributes->addValue($value);
        }

        return parent::whereIn($column, $values, $boolean, $not);
    }

    /**
     * @inheritdoc
     */
    public function whereBetween($column, iterable $values, $boolean = 'and', $not = false)
    {
        if ($values instanceof Traversable) {
            $values = iterator_to_array($values, false);
        }

        // Replace the column and values with placeholders before the parent builds the clause.
        $column = $this->expression_attributes->addName($column);

        foreach ($values as &$value) {
            $value = $this->expression_attributes->addValue($value);
        }

        return parent::whereBetween($column, $values, $boolean, $not);
    }

    /**
     * @inheritdoc
     */
    public function newQuery()
    {
        // Share the ExpressionAttributes so that placeholders stay unique across the nested queries.
        return new static($this->connection, $this->grammar, $this->processor, $this->expression_attributes, true);
    }

    /**
     * Execute DynamoDB call and returns processed result.
     *
     * @param string $query_method
     * @param array $params
     * @param string $processor_method
     * @return array|\Illuminate\Support\Collection|\Aws\Result
     */
    protected function process($query_method, $processor_method = null)
    {
        $table_name = $this->connection->getTablePrefix() . $this->from;

        // Projection names are registered for this request only, so that they don't remain
        // in the shared ExpressionAttributes and reach a later request without a projection.
        $expression_attributes = clone $this->expression_attributes;

        // Compile columns and wheres attributes.
        // These attributes needs to interact with ExpressionAttributes during compile,
        // so it need to run before compileExpressionAttributes.
        $params = array_merge(
            $this->grammar->compileSelectAttributes($this->selectAttributes),
            $this->grammar->compileProjectionExpression($this->columns, $expression_attributes),
            $this->grammar->compileConditions($this->filter_query),
            $this->grammar->compileConditions($this->condition_query),
            $this->grammar->compileConditions($this->key_condition_query)
        );

        // Compile rest of attributes.
        $params = array_merge(
            $params,
            $this->grammar->compileTableName($table_name),
            $this->grammar->compileIndexName($this->index),
            $this->grammar->compileKey($this->key),
            $this->grammar->compileItem($this->item),
            $this->grammar->compileUpdates($this->updates),
            $this->grammar->compileBatchGetRequestItems($table_name, $this->batch_get_keys),
            $this->grammar->compileBatchWriteRequestItems($table_name, $this->batch_write_request_items),
            $this->grammar->compileDynamodbLimit($this->limit),
            $this->grammar->compileScanIndexForward($this->scan_index_forward),
            $this->grammar->compileExclusiveStartKey($this->exclusive_start_key),
            $this->grammar->compileConsistentRead($this->consistent_read),
            $this->grammar->compileExpressionAttributes($expression_attributes)
        );

        // Dry run.
        if ($this->dry_run) {
            return [
                'method' => $query_method,
                'params' => $params,
                'processor' => $processor_method
            ];
        }

        // Execute.
        $response = $this->connection->$query_method($params);

        // Process.
        if ($processor_method) {
            // Like Eloquent, the retrieved models record the name of the connection they came from.
            return $this->processor->$processor_method($response, $this->model_class, $this->connection->getName());
        } else {
            return $response;
        }
    }
}

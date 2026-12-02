<?php

namespace Kitar\Dynamodb\Tests\Query;

use Aws\Result;
use BadMethodCallException;
use InvalidArgumentException;
use Mockery as m;
use Kitar\Dynamodb\Connection;
use Kitar\Dynamodb\Model\Model;
use Kitar\Dynamodb\Tests\Model\UserA;
use Kitar\Dynamodb\Query\Builder;
use Kitar\Dynamodb\Query\Grammar;
use Kitar\Dynamodb\Query\Processor;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Mockery\Adapter\Phpunit\MockeryPHPUnitIntegration;

class Product extends Model
{
}

class BuilderTest extends TestCase
{
    use MockeryPHPUnitIntegration;

    protected $connection;

    protected function setUp() :void
    {
        $this->connection = new Connection([]);
    }

    protected function tearDown() :void
    {
        Builder::flushMacros();
        m::close();
    }

    protected function newQuery($table_name)
    {
        return $this->connection->table($table_name)->dryRun();
    }

    #[Test]
    public function dry_run_is_disabled_by_default()
    {
        $builder = (new Connection([]))->table('ProductCatalog');

        $this->assertFalse($builder->dry_run);
    }

    #[Test]
    public function it_can_set_index()
    {
        $params = [
            'TableName' => 'Reply',
            'IndexName' => 'PostedBy-Message-index',
            'KeyConditionExpression' => '#1 = :1 and #2 = :2',
            'ExpressionAttributeNames' => [
                '#1' => 'PostedBy',
                '#2' => 'Message'
            ],
            'ExpressionAttributeValues' => [
                ':1' => [
                    'S' => 'User A'
                ],
                ':2' => [
                    'S' => 'DynamoDB Thread 1 Reply 1 text'
                ]
            ]
        ];

        $query = $this->newQuery('Reply')
                      ->index('PostedBy-Message-index')
                      ->keyCondition('PostedBy', '=', 'User A')
                      ->keyCondition('Message', '=', 'DynamoDB Thread 1 Reply 1 text')
                      ->query();

        $this->assertEquals($params, $query['params']);
    }

    #[Test]
    public function it_can_set_key()
    {
        $params = [
            'TableName' => 'ProductCatalog',
            'Key' => [
                'Id' => [
                    'N' => '101'
                ]
            ]
        ];

        $query = $this->newQuery('ProductCatalog')->key(['Id' => 101])->getItem();

        $this->assertEquals($params, $query['params']);
    }

    #[Test]
    public function it_can_set_limit()
    {
        $params = [
            'TableName' => 'ProductCatalog',
            'Limit' => 5
        ];

        $query = $this->newQuery('ProductCatalog')
                      ->limit(5)
                      ->scan();

        $this->assertEquals($params, $query['params']);
    }

    #[Test]
    public function it_can_set_scan_index_forward()
    {
        $params = [
            'TableName' => 'ProductCatalog',
            'ScanIndexForward' => false,
            'Key' => [
                'Id' => [
                    'N' => '101'
                ]
            ]
        ];
        $query = $this->newQuery('ProductCatalog')
                      ->scanIndexForward(false)
                      ->getItem(['Id'=> 101]);

        $this->assertEquals($params, $query['params']);
    }

    #[Test]
    public function it_can_set_exclusive_start_key()
    {
        $params = [
            'TableName' => 'ProductCatalog',
            'ExclusiveStartKey' => [
                'Id' => [
                    'N' => '101'
                ]
            ]
        ];

        $query = $this->newQuery('ProductCatalog')
                      ->ExclusiveStartKey([
                        'Id' => [
                            'N' => '101'
                        ]
                      ])->scan();

        $this->assertEquals($params, $query['params']);
    }

    #[Test]
    public function it_can_set_consistent_read()
    {
        $params = [
            'TableName' => 'ProductCatalog',
            'ConsistentRead' => true,
            'Key' => [
                'Id' => [
                    'N' => '101'
                ]
            ]
        ];
        $query = $this->newQuery('ProductCatalog')
                      ->consistentRead()
                      ->getItem(['Id'=> 101]);

        $this->assertEquals($params, $query['params']);
    }

    #[Test]
    public function it_can_set_model_class()
    {
        $query = $this->newQuery('ProductCatalog')
                      ->usingModel(Product::class);

        $this->assertEquals(Product::class, $query->model_class);
    }

    #[Test]
    public function it_can_process_filter()
    {
        $params = [
            'TableName' => 'Thread',
            'FilterExpression' => '#1 = :1',
            'ExpressionAttributeNames' => [
                '#1' => 'ForumName'
            ],
            'ExpressionAttributeValues' => [
                ':1' => [
                    'S' => 'Amazon DynamoDB'
                ]
            ]
        ];
        $query = $this->newQuery('Thread')
                      ->filter('ForumName', '=', 'Amazon DynamoDB')
                      ->scan();

        $this->assertEquals($params, $query['params']);
    }

    #[Test]
    public function it_can_process_filter_with_short_syntax()
    {
        $params = [
            'TableName' => 'Thread',
            'FilterExpression' => '#1 = :1',
            'ExpressionAttributeNames' => [
                '#1' => 'ForumName'
            ],
            'ExpressionAttributeValues' => [
                ':1' => [
                    'S' => 'Amazon DynamoDB'
                ]
            ]
        ];
        $query = $this->newQuery('Thread')
                      ->filter('ForumName', 'Amazon DynamoDB')
                      ->scan();

        $this->assertEquals($params, $query['params']);
    }

    #[Test]
    public function it_can_process_condition()
    {
        $params = [
            'TableName' => 'ProductCatalog',
            'ConditionExpression' => 'attribute_not_exists(#1)',
            'ExpressionAttributeNames' => [
                '#1' => 'Id'
            ],
            'Item' => [
                'Id' => [
                    'N' => '101'
                ]
            ]
        ];
        $query = $this->newQuery('ProductCatalog')
                      ->condition('Id', 'attribute_not_exists')
                      ->putItem(['Id' => 101]);

        $this->assertEquals($params, $query['params']);
    }

    #[Test]
    public function it_can_process_key_condition()
    {
        $params = [
            'TableName' => 'ProductCatalog',
            'KeyConditionExpression' => '#1 = :1',
            'ExpressionAttributeNames' => [
                '#1' => 'Id'
            ],
            'ExpressionAttributeValues' => [
                ':1' => [
                    'N' => '101'
                ]
            ]
        ];
        $query = $this->newQuery('ProductCatalog')
                      ->keyCondition('Id', '=', 101)
                      ->query();

        $this->assertEquals($params, $query['params']);
    }

    #[Test]
    public function it_can_process_key_condition_and_filter_at_the_same_time()
    {
        $params = [
            'TableName' => 'Thread',
            'KeyConditionExpression' => '#1 = :1 and #2 = :2',
            'FilterExpression' => '#3 > :3',
            'ExpressionAttributeNames' => [
                '#1' => 'ForumName',
                '#2' => 'Subject',
                '#3' => 'Views'
            ],
            'ExpressionAttributeValues' => [
                ':1' => [
                    'S' => 'Amazon DynamoDB'
                ],
                ':2' => [
                    'S' => 'DynamoDB Thread 1'
                ],
                ':3' => [
                    'N' => '3'
                ]
            ]
        ];

        $query = $this->newQuery('Thread')
                      ->keyCondition('ForumName', '=', 'Amazon DynamoDB')
                      ->keyCondition('Subject', '=', 'DynamoDB Thread 1')
                      ->filter('Views', '>', 3)
                      ->query();

        $this->assertEquals($params, $query['params']);
    }

    #[Test]
    public function it_can_process_or_filter()
    {
        $params = [
            'TableName' => 'ProductCatalog',
            'FilterExpression' => '#1 = :1 or #1 = :2',
            'ExpressionAttributeNames' => [
                '#1' => 'BicycleType'
            ],
            'ExpressionAttributeValues' => [
                ':1' => [
                    'S' => 'Mountain'
                ],
                ':2' => [
                    'S' => 'Hybrid'
                ]
            ]
        ];

        $query = $this->newQuery('ProductCatalog')
                      ->filter('BicycleType', '=', 'Mountain')
                      ->orFilter('BicycleType', '=', 'Hybrid')
                      ->scan();

        $this->assertEquals($params, $query['params']);
    }

    #[Test]
    public function it_can_process_or_condition()
    {
        $params = [
            'TableName' => 'ProductCatalog',
            'ConditionExpression' => 'attribute_not_exists(#1) or attribute_not_exists(#2)',
            'Item' => [
                'Id' => [
                    'N' => '101'
                ]
            ],
            'ExpressionAttributeNames' => [
                '#1' => 'Id',
                '#2' => 'Price'
            ]
        ];

        $query = $this->newQuery('ProductCatalog')
                      ->condition('Id', 'attribute_not_exists')
                      ->orCondition('Price', 'attribute_not_exists')
                      ->putItem(['Id' => 101]);

        $this->assertEquals($params, $query['params']);
    }

    #[Test]
    public function it_compares_null_value_as_dynamodb_null()
    {
        $params = [
            'TableName' => 'ProductCatalog',
            'FilterExpression' => '#1 = :1 and #2 <> :1',
            'ExpressionAttributeNames' => [
                '#1' => 'Brand',
                '#2' => 'Color'
            ],
            'ExpressionAttributeValues' => [
                ':1' => ['NULL' => true]
            ]
        ];

        $query = $this->newQuery('ProductCatalog')
                      ->filter('Brand', '=', null)
                      ->filter('Color', '<>', null)
                      ->scan();

        $this->assertEquals($params, $query['params']);
    }

    #[Test]
    public function it_can_process_two_argument_where_with_null()
    {
        $params = [
            'TableName' => 'ProductCatalog',
            'FilterExpression' => '#1 = :1 or #2 = :1',
            'ExpressionAttributeNames' => [
                '#1' => 'Brand',
                '#2' => 'Color'
            ],
            'ExpressionAttributeValues' => [
                ':1' => ['NULL' => true]
            ]
        ];

        $query = $this->newQuery('ProductCatalog')
                      ->filter('Brand', null)
                      ->orFilter('Color', null)
                      ->scan();

        $this->assertEquals($params, $query['params']);
    }

    #[Test]
    public function it_can_process_two_argument_or_where_with_value_and_function()
    {
        $params = [
            'TableName' => 'ProductCatalog',
            'FilterExpression' => '#1 = :1 or attribute_exists(#2)',
            'ExpressionAttributeNames' => [
                '#1' => 'Brand',
                '#2' => 'Color'
            ],
            'ExpressionAttributeValues' => [
                ':1' => ['S' => 'Mountain A']
            ]
        ];

        $query = $this->newQuery('ProductCatalog')
                      ->filter('Brand', 'Mountain A')
                      ->orFilter('Color', 'attribute_exists')
                      ->scan();

        $this->assertEquals($params, $query['params']);
    }

    #[Test]
    public function it_treats_non_operator_in_operator_position_as_value()
    {
        // The third argument is discarded, and no unused value is registered.
        $params = [
            'TableName' => 'ProductCatalog',
            'FilterExpression' => '#1 = :1 or #2 = :2',
            'ExpressionAttributeNames' => [
                '#1' => 'Brand',
                '#2' => 'Color'
            ],
            'ExpressionAttributeValues' => [
                ':1' => ['S' => 'foo'],
                ':2' => ['S' => 'red']
            ]
        ];

        $query = $this->newQuery('ProductCatalog')
                      ->filter('Brand', 'foo', 'bar')
                      ->orFilter('Color', 'red', 'blue')
                      ->scan();

        $this->assertEquals($params, $query['params']);
    }

    #[Test]
    public function it_treats_second_argument_as_value_unless_it_is_a_function()
    {
        $params = [
            'TableName' => 'ProductCatalog',
            'FilterExpression' => '#1 = :1 or #2 = :2 and attribute_exists(#3)',
            'ExpressionAttributeNames' => [
                '#1' => 'Brand',
                '#2' => 'Color',
                '#3' => 'Size'
            ],
            'ExpressionAttributeValues' => [
                ':1' => ['S' => 'like'],
                ':2' => ['S' => '>']
            ]
        ];

        $query = $this->newQuery('ProductCatalog')
                      ->filter('Brand', 'like')
                      ->orFilter('Color', '>')
                      ->filter('Size', 'attribute_exists')
                      ->scan();

        $this->assertEquals($params, $query['params']);
    }

    #[Test]
    public function it_can_process_filter_in()
    {
        $params = [
            'TableName' => 'ProductCatalog',
            'FilterExpression' => '(#1 in (:1, :2, :3))',
            'ExpressionAttributeNames' => [
                '#1' => 'Id'
            ],
            'ExpressionAttributeValues' => [
                ':1' => [
                    'N' => '101'
                ],
                ':2' => [
                    'N' => '102'
                ],
                ':3' => [
                    'N' => '201'
                ]
            ]
        ];

        $query = $this->newQuery('ProductCatalog')
                      ->filterIn('Id', [101, 102, 201])
                      ->scan();

        $this->assertEquals($params, $query['params']);
    }

    #[Test]
    public function it_can_process_filter_in_with_arrayable()
    {
        $query = $this->newQuery('ProductCatalog')
                      ->filterIn('Id', collect([101, 102]))
                      ->scan();

        $this->assertEquals('(#1 in (:1, :2))', $query['params']['FilterExpression']);
        $this->assertEquals([':1' => ['N' => 101], ':2' => ['N' => 102]], $query['params']['ExpressionAttributeValues']);
    }

    #[Test]
    public function it_can_process_filter_between()
    {
        $params = [
            'TableName' => 'ProductCatalog',
            'FilterExpression' => '(#1 between :1 and :2)',
            'ExpressionAttributeNames' => [
                '#1' => 'Id'
            ],
            'ExpressionAttributeValues' => [
                ':1' => [
                    'N' => '101'
                ],
                ':2' => [
                    'N' => '103'
                ]
            ]
        ];

        $query = $this->newQuery('ProductCatalog')
                      ->filterBetween('Id', [101, 103])
                      ->scan();

        $this->assertEquals($params, $query['params']);
    }

    #[Test]
    public function it_can_process_filter_between_with_traversable()
    {
        $query = $this->newQuery('ProductCatalog')
                      ->filterBetween('Price', collect([0, 100]))
                      ->scan();

        $this->assertEquals('(#1 between :1 and :2)', $query['params']['FilterExpression']);
        $this->assertEquals([':1' => ['N' => 0], ':2' => ['N' => 100]], $query['params']['ExpressionAttributeValues']);
    }

    #[Test]
    public function it_can_process_negated_filter_in_and_filter_between()
    {
        $params = [
            'TableName' => 'ProductCatalog',
            'FilterExpression' => '#1 = :1 and not (#2 in (:2, :3)) or not (#3 between :4 and :5)',
            'ExpressionAttributeNames' => [
                '#1' => 'ProductCategory',
                '#2' => 'Brand',
                '#3' => 'Price'
            ],
            'ExpressionAttributeValues' => [
                ':1' => ['S' => 'Bicycle'],
                ':2' => ['S' => 'A'],
                ':3' => ['S' => 'B'],
                ':4' => ['N' => 10],
                ':5' => ['N' => 100]
            ]
        ];

        $query = $this->newQuery('ProductCatalog')
                      ->filter('ProductCategory', 'Bicycle')
                      ->filterIn('Brand', ['A', 'B'], 'and', true)
                      ->filterBetween('Price', [10, 100], 'or', true)
                      ->scan();

        $this->assertEquals($params, $query['params']);
    }

    #[Test]
    public function it_can_process_negated_condition_in_and_condition_between()
    {
        $query = $this->newQuery('ProductCatalog')
                      ->conditionIn('Brand', ['A', 'B'], 'and', true)
                      ->conditionBetween('Price', [10, 100], 'and', true)
                      ->putItem(['Id' => 1]);

        $this->assertEquals(
            'not (#1 in (:1, :2)) and not (#2 between :3 and :4)',
            $query['params']['ConditionExpression']
        );
    }

    #[Test]
    public function it_can_process_negated_key_condition_between_and_in()
    {
        // DynamoDB itself does not accept NOT in a KeyConditionExpression;
        // the expression is compiled in the same way as for the other expressions.
        $query = $this->newQuery('ProductCatalog')
                      ->keyConditionIn('Brand', ['A'], 'and', true)
                      ->keyConditionBetween('Price', [10, 100], 'and', true)
                      ->query();

        $this->assertEquals(
            'not (#1 in (:1)) and not (#2 between :2 and :3)',
            $query['params']['KeyConditionExpression']
        );
    }

    #[Test]
    public function it_can_process_nested_negated_filters()
    {
        $query = $this->newQuery('ProductCatalog')
                      ->filter(function ($query) {
                          $query->where('Brand', 'A')->whereIn('Color', ['red', 'blue'], 'or', true);
                      })
                      ->filter('Price', '>', 10)
                      ->scan();

        $this->assertEquals(
            '(#1 = :1 or not (#2 in (:2, :3))) and #3 > :4',
            $query['params']['FilterExpression']
        );
    }

    #[Test]
    public function it_can_process_nested_filters()
    {
        $params = [
            'TableName' => 'ProductCatalog',
            'FilterExpression' => '(((#1 = :1 and #2 = :2) or (#1 = :3 and #3 < :4)) or #3 >= :5)',
            'ExpressionAttributeNames' => [
                '#1' => 'ProductCategory',
                '#2' => 'Brand',
                '#3' => 'Price'
            ],
            'ExpressionAttributeValues' => [
                ':1' => [
                    'S' => 'Bicycle'
                ],
                ':2' => [
                    'S' => 'Mountain A'
                ],
                ':3' => [
                    'S' => 'Book'
                ],
                ':4' => [
                    'N' => 10
                ],
                ':5' => [
                    'N' => 500
                ]
            ]
        ];

        $query = $this->newQuery('ProductCatalog')->filter(function ($query) {
            $query->where(function ($query) {
                $query->where(function ($query) {
                    $query->where('ProductCategory', 'Bicycle');
                    $query->where('Brand', 'Mountain A');
                });
                $query->orWhere(function ($query) {
                    $query->where('ProductCategory', 'Book');
                    $query->where('Price', '<', 10);
                });
            });
            $query->orWhere('Price', '>=', 500);
        })->scan();

        $this->assertEquals($params, $query['params']);
    }

    #[Test]
    public function it_can_process_attribute_exists_function()
    {
        $params = [
            'TableName' => 'Forum',
            'FilterExpression' => 'attribute_exists(#1)',
            'ExpressionAttributeNames' => [
                '#1' => 'Messages'
            ]
        ];

        $query = $this->newQuery('Forum')
                      ->filter('Messages', 'attribute_exists')
                      ->scan();

        $this->assertEquals($params, $query['params']);
    }

    #[Test]
    public function it_can_process_attribute_not_exists_function()
    {
        $params = [
            'TableName' => 'Forum',
            'FilterExpression' => 'attribute_not_exists(#1)',
            'ExpressionAttributeNames' => [
                '#1' => 'Messages'
            ]
        ];

        $query = $this->newQuery('Forum')
                      ->filter('Messages', 'attribute_not_exists')
                      ->scan();

        $this->assertEquals($params, $query['params']);
    }

    #[Test]
    public function it_can_process_attribute_type_function()
    {
        $params = [
            'TableName' => 'Forum',
            'FilterExpression' => 'attribute_type(#1, :1)',
            'ExpressionAttributeNames' => [
                '#1' => 'Messages'
            ],
            'ExpressionAttributeValues' => [
                ':1' => [
                    'S' => 'N'
                ]
            ]
        ];

        $query = $this->newQuery('Forum')
                      ->filter('Messages', 'attribute_type', 'N')
                      ->scan();

        $this->assertEquals($params, $query['params']);
    }

    #[Test]
    public function it_can_process_begins_with_function()
    {
        $params = [
            'TableName' => 'ProductCatalog',
            'FilterExpression' => 'begins_with(#1, :1)',
            'ExpressionAttributeNames' => [
                '#1' => 'Title'
            ],
            'ExpressionAttributeValues' => [
                ':1' => [
                    'S' => 'Book'
                ]
            ]
        ];

        $query = $this->newQuery('ProductCatalog')
                      ->filter('Title', 'begins_with', 'Book')
                      ->scan();

        $this->assertEquals($params, $query['params']);
    }

    #[Test]
    public function it_can_process_contains_function()
    {
        $params = [
            'TableName' => 'ProductCatalog',
            'FilterExpression' => 'contains(#1, :1)',
            'ExpressionAttributeNames' => [
                '#1' => 'Title'
            ],
            'ExpressionAttributeValues' => [
                ':1' => [
                    'S' => 'Bike'
                ]
            ]
        ];

        $query = $this->newQuery('ProductCatalog')
                      ->filter('Title', 'contains', 'Bike')
                      ->scan();

        $this->assertEquals($params, $query['params']);
    }

    #[Test]
    public function it_can_process_get_item()
    {
        $method = 'getItem';
        $params = [
            'TableName' => 'Thread',
            'Key' => [
                'ForumName' => ['S' => 'Amazon DynamoDB'],
                'Subject' => ['S' => 'DynamoDB Thread 1']
            ]
        ];
        $processor = 'processSingleItem';

        $query = $this->newQuery('Thread')
                      ->key(['ForumName' => 'Amazon DynamoDB', 'Subject' => 'DynamoDB Thread 1'])
                      ->getItem();

        $this->assertEquals($method, $query['method']);
        $this->assertEquals($params, $query['params']);
        $this->assertEquals($processor, $query['processor']);
    }

    #[Test]
    public function it_can_process_get_item_with_key()
    {
        $params = [
            'TableName' => 'Thread',
            'Key' => [
                'ForumName' => ['S' => 'Amazon DynamoDB'],
                'Subject' => ['S' => 'DynamoDB Thread 1']
            ]
        ];

        $query = $this->newQuery('Thread')
                      ->getItem(['ForumName' => 'Amazon DynamoDB', 'Subject' => 'DynamoDB Thread 1']);

        $this->assertEquals($params, $query['params']);
    }

    #[Test]
    public function it_can_process_get_item_with_expressions()
    {
        $params = [
            'TableName' => 'Thread',
            'Key' => [
                'ForumName' => ['S' => 'Amazon DynamoDB'],
                'Subject' => ['S' => 'DynamoDB Thread 1']
            ],
            'ProjectionExpression' => '#1, #2',
            'ExpressionAttributeNames' => [
                '#1' => 'LastPostedBy',
                '#2' => 'LastPostedDateTime'
            ]
        ];

        $query = $this->newQuery('Thread')
                      ->select(['LastPostedBy', 'LastPostedDateTime'])
                      ->getItem(['ForumName' => 'Amazon DynamoDB', 'Subject' => 'DynamoDB Thread 1']);

        $this->assertEquals($params, $query['params']);
    }

    #[Test]
    public function it_can_process_put_item()
    {
        $method = 'putItem';
        $params = [
            'TableName' => 'Thread',
            'Item' => [
                'ForumName' => [
                    'S' => 'Laravel'
                ],
                'Subject' => [
                    'S' => 'Laravel Thread 1'
                ]
            ]
        ];
        $query = $this->newQuery('Thread')
                      ->putItem([
                          'ForumName' => 'Laravel',
                          'Subject' => 'Laravel Thread 1'
                      ]);

        $this->assertEquals($method, $query['method']);
        $this->assertEquals($params, $query['params']);
        $this->assertNull($query['processor']);
    }

    #[Test]
    public function it_can_process_delete_item()
    {
        $method = 'deleteItem';
        $params = [
            'TableName' => 'Thread',
            'Key' => [
                'ForumName' => [
                    'S' => 'Laravel'
                ],
                'Subject' => [
                    'S' => 'Laravel Thread 1'
                ]
            ]
        ];
        $query = $this->newQuery('Thread')
                      ->deleteItem([
                          'ForumName' => 'Laravel',
                          'Subject' => 'Laravel Thread 1'
                      ]);

        $this->assertEquals($method, $query['method']);
        $this->assertEquals($params, $query['params']);
        $this->assertNull($query['processor']);
    }

    #[Test]
    public function it_can_process_update_item()
    {
        $method = 'updateItem';
        $params = [
            'TableName' => 'Thread',
            'Key' => [
                'ForumName' => [
                    'S' => 'Laravel'
                ],
                'Subject' => [
                    'S' => 'Laravel Thread 1'
                ]
            ],
            'UpdateExpression' => 'set #1 = :1, #2 = :2 remove #3, #4',
            'ReturnValues' => 'UPDATED_NEW',
            'ExpressionAttributeNames' => [
                '#1' => 'LastPostedBy',
                '#2' => 'Replies',
                '#3' => 'Tags',
                '#4' => 'Views'
            ],
            'ExpressionAttributeValues' => [
                ':1' => [
                    'S' => 'User A'
                ],
                ':2' => [
                    'N' => '1'
                ]
            ]
        ];
        $processor = 'processSingleItem';

        $query = $this->newQuery('Thread')
             ->key([
                 'ForumName' => 'Laravel',
                 'Subject' => 'Laravel Thread 1'
             ])->updateItem([
                'LastPostedBy' => 'User A',
                'Replies' => 1,
                'Tags' => null,
                'Views' => null
             ]);

        $this->assertEquals($method, $query['method']);
        $this->assertEquals($params, $query['params']);
        $this->assertEquals($processor, $query['processor']);
    }

    #[Test]
    public function it_can_process_batch_get_item()
    {
        $method = 'batchGetItem';
        $params = [
            'TableName' => 'Thread',
            'RequestItems' => [
                'Thread' => [
                    'Keys' => [
                        [
                            'ForumName' => [
                                'S' => 'Amazon DynamoDB'
                            ],
                            'Subject' => [
                                'S' => 'DynamoDB Thread 1'
                            ]
                        ],
                        [
                            'ForumName' => [
                                'S' => 'Amazon DynamoDB'
                            ],
                            'Subject' => [
                                'S' => 'DynamoDB Thread 2'
                            ]
                        ]
                    ]
                ]
            ]
        ];
        $processor = 'processBatchGetItems';

        $query = $this->newQuery('Thread')
            ->batchGetItem([
                [
                    'ForumName' => 'Amazon DynamoDB',
                    'Subject' => 'DynamoDB Thread 1'
                ],
                [
                    'ForumName' => 'Amazon DynamoDB',
                    'Subject' => 'DynamoDB Thread 2'
                ]
            ]);

        $this->assertEquals($method, $query['method']);
        $this->assertEquals($params, $query['params']);
        $this->assertEquals($processor, $query['processor']);
    }

    #[Test]
    public function it_can_process_batch_put_item()
    {
        $method = 'batchWriteItem';
        $params = [
            'TableName' => 'Thread',
            'RequestItems' => [
                'Thread' => [
                    [
                        'PutRequest' => [
                            'Item' => [
                                'ForumName' => [
                                    'S' => 'Amazon DynamoDB'
                                ],
                                'Subject' => [
                                    'S' => 'DynamoDB Thread 3'
                                ]
                            ]
                        ]
                    ],
                    [
                        'PutRequest' => [
                            'Item' => [
                                'ForumName' => [
                                    'S' => 'Amazon DynamoDB'
                                ],
                                'Subject' => [
                                    'S' => 'DynamoDB Thread 4'
                                ]
                            ]
                        ]
                    ]
                ]
            ]
        ];

        $query = $this->newQuery('Thread')
            ->batchPutItem([
                [
                    'ForumName' => 'Amazon DynamoDB',
                    'Subject' => 'DynamoDB Thread 3'
                ],
                [
                    'ForumName' => 'Amazon DynamoDB',
                    'Subject' => 'DynamoDB Thread 4'
                ]
            ]);

        $this->assertEquals($method, $query['method']);
        $this->assertEquals($params, $query['params']);
        $this->assertNull($query['processor']);
    }

    #[Test]
    public function it_can_process_batch_delete_item()
    {
        $method = 'batchWriteItem';
        $params = [
            'TableName' => 'Thread',
            'RequestItems' => [
                'Thread' => [
                    [
                        'DeleteRequest' => [
                            'Key' => [
                                'ForumName' => [
                                    'S' => 'Amazon DynamoDB'
                                ],
                                'Subject' => [
                                    'S' => 'DynamoDB Thread 1'
                                ]
                            ]
                        ]
                    ],
                    [
                        'DeleteRequest' => [
                            'Key' => [
                                'ForumName' => [
                                    'S' => 'Amazon DynamoDB'
                                ],
                                'Subject' => [
                                    'S' => 'DynamoDB Thread 2'
                                ]
                            ]
                        ]
                    ]
                ]
            ]
        ];

        $query = $this->newQuery('Thread')
            ->batchDeleteItem([
                [
                    'ForumName' => 'Amazon DynamoDB',
                    'Subject' => 'DynamoDB Thread 1'
                ],
                [
                    'ForumName' => 'Amazon DynamoDB',
                    'Subject' => 'DynamoDB Thread 2'
                ]
            ]);

        $this->assertEquals($method, $query['method']);
        $this->assertEquals($params, $query['params']);
        $this->assertNull($query['processor']);
    }

    #[Test]
    public function it_can_process_batch_write_item()
    {
        $method = 'batchWriteItem';
        $params = [
            'TableName' => 'Thread',
            'RequestItems' => [
                'Thread' => [
                    [
                        'PutRequest' => [
                            'Item' => [
                                'ForumName' => [
                                    'S' => 'Amazon DynamoDB'
                                ],
                                'Subject' => [
                                    'S' => 'DynamoDB Thread 3'
                                ]
                            ]
                        ]
                    ],
                    [
                        'DeleteRequest' => [
                            'Key' => [
                                'ForumName' => [
                                    'S' => 'Amazon DynamoDB'
                                ],
                                'Subject' => [
                                    'S' => 'DynamoDB Thread 1'
                                ]
                            ]
                        ]
                    ]
                ]
            ]
        ];

        $query = $this->newQuery('Thread')
            ->batchWriteItem([
                [
                    'PutRequest' => [
                        'Item' => [
                            'ForumName' => 'Amazon DynamoDB',
                            'Subject' => 'DynamoDB Thread 3'
                        ]
                    ]
                ],
                [
                    'DeleteRequest' => [
                        'Key' => [
                            'ForumName' => 'Amazon DynamoDB',
                            'Subject' => 'DynamoDB Thread 1'
                        ]
                    ]
                ]
            ]);

        $this->assertEquals($method, $query['method']);
        $this->assertEquals($params, $query['params']);
        $this->assertNull($query['processor']);
    }

    #[Test]
    public function it_can_increment_value_of_attribute()
    {
        $method = 'updateItem';
        $params = [
            'TableName' => 'Thread',
            'Key' => [
                'ForumName' => [
                    'S' => 'Laravel'
                ],
                'Subject' => [
                    'S' => 'Laravel Thread 1'
                ]
            ],
            'UpdateExpression' => 'set #1 = #1 + :1, #2 = :2',
            'ExpressionAttributeNames' => [
                '#1' => 'Replies',
                '#2' => 'LastPostedBy'
            ],
            'ExpressionAttributeValues' => [
                ':1' => [
                    'N' => '2'
                ],
                ':2' => [
                    'S' => 'User A'
                ]
            ],
            'ReturnValues' => 'UPDATED_NEW'
        ];

        $query = $this->newQuery('Thread')
            ->key([
                'ForumName' => 'Laravel',
                'Subject' => 'Laravel Thread 1'
            ])->increment('Replies', 2, [
                'LastPostedBy' => 'User A'
            ]);

        $processor = 'processSingleItem';

        $this->assertEquals($method, $query['method']);
        $this->assertEquals($params, $query['params']);
        $this->assertEquals($processor, $query['processor']);
    }

    #[Test]
    public function it_can_decrement_value_of_attribute()
    {
        $method = 'updateItem';
        $params = [
            'TableName' => 'Thread',
            'Key' => [
                'ForumName' => [
                    'S' => 'Laravel'
                ],
                'Subject' => [
                    'S' => 'Laravel Thread 1'
                ]
            ],
            'UpdateExpression' => 'set #1 = #1 - :1, #2 = :2',
            'ExpressionAttributeNames' => [
                '#1' => 'Replies',
                '#2' => 'LastPostedBy'
            ],
            'ExpressionAttributeValues' => [
                ':1' => [
                    'N' => '2'
                ],
                ':2' => [
                    'S' => 'User A'
                ]
            ],
            'ReturnValues' => 'UPDATED_NEW'
        ];

        $processor = 'processSingleItem';

        $query = $this->newQuery('Thread')
            ->key([
                'ForumName' => 'Laravel',
                'Subject' => 'Laravel Thread 1'
            ])->decrement('Replies', 2, [
                'LastPostedBy' => 'User A'
            ]);

        $this->assertEquals($method, $query['method']);
        $this->assertEquals($params, $query['params']);
        $this->assertEquals($processor, $query['processor']);
    }

    #[Test]
    public function it_can_set_single_attribute()
    {
        $query = $this->newQuery('Thread')
             ->key([
                 'ForumName' => 'Laravel',
                 'Subject' => 'Laravel Thread 1'
             ])->updateItem([
                'LastPostedBy' => 'User A',
             ]);

        $this->assertEquals(
            $query['params']['UpdateExpression'],
            'set #1 = :1'
        );
    }

    #[Test]
    public function it_can_set_multiple_attributes()
    {
        $query = $this->newQuery('Thread')
             ->key([
                 'ForumName' => 'Laravel',
                 'Subject' => 'Laravel Thread 1'
             ])->updateItem([
                'LastPostedBy' => 'User A',
                'Replies' => 1,
             ]);

        $this->assertEquals(
            $query['params']['UpdateExpression'],
            'set #1 = :1, #2 = :2'
        );
    }

    #[Test]
    public function it_can_remove_single_attribute()
    {
        $query = $this->newQuery('Thread')
             ->key([
                 'ForumName' => 'Laravel',
                 'Subject' => 'Laravel Thread 1'
             ])->updateItem([
                'Tags' => null,
             ]);

        $this->assertEquals(
            $query['params']['UpdateExpression'],
            'remove #1'
        );
    }

    #[Test]
    public function it_can_remove_multiple_attributes()
    {
        $query = $this->newQuery('Thread')
             ->key([
                 'ForumName' => 'Laravel',
                 'Subject' => 'Laravel Thread 1'
             ])->updateItem([
                'Tags' => null,
                'Views' => null
             ]);

        $this->assertEquals(
            $query['params']['UpdateExpression'],
            'remove #1, #2'
        );
    }

    #[Test]
    public function it_can_process_query()
    {
        $method = 'clientQuery';
        $params = [
            'TableName' => 'ProductCatalog',
            'KeyConditionExpression' => '#1 = :1',
            'ExpressionAttributeNames' => [
                '#1' => 'Id'
            ],
            'ExpressionAttributeValues' => [
                ':1' => [
                    'N' => '101'
                ]
            ]
        ];
        $processor = 'processMultipleItems';
        $query = $this->newQuery('ProductCatalog')
                      ->keyCondition('Id', '=', 101)
                      ->query();

        $this->assertEquals($method, $query['method']);
        $this->assertEquals($params, $query['params']);
        $this->assertEquals($processor, $query['processor']);
    }

    #[Test]
    public function it_can_process_scan()
    {
        $method = 'scan';
        $params = [
            'TableName' => 'Forum'
        ];
        $processor = 'processMultipleItems';

        $query = $this->newQuery('Forum')
                      ->scan();

        $this->assertEquals($method, $query['method']);
        $this->assertEquals($params, $query['params']);
        $this->assertEquals($processor, $query['processor']);
    }

    #[Test]
    public function it_can_process_scan_with_columns_specified()
    {
        $method = 'scan';
        $params = [
            'TableName' => 'Forum',
            'ProjectionExpression' => '#1, #2',
            'ExpressionAttributeNames' => [
                '#1' => 'foo',
                '#2' => 'bar'
            ]
        ];
        $processor = 'processMultipleItems';

        $query = $this->newQuery('Forum')
                      ->scan(['foo', 'bar']);

        $this->assertEquals($method, $query['method']);
        $this->assertEquals($params, $query['params']);
        $this->assertEquals($processor, $query['processor']);
    }

    #[Test]
    public function it_can_process_process()
    {
        $connection = m::mock(Connection::class);
        $connection->shouldReceive('getTablePrefix');
        $connection->shouldReceive('getName');
        $connection->shouldReceive('scan')
                   ->with(['TableName' => 'Forum'])
                   ->andReturn(new Result(['Items' => []]))
                   ->once();

        $query = new Builder($connection, new Grammar($connection), new Processor);

        $query->from('Forum')->scan();
    }

    #[Test]
    public function it_can_process_process_with_no_processor()
    {
        $connection = m::mock(Connection::class);
        $connection->shouldReceive('getTablePrefix');
        $connection->shouldReceive('putItem')
                   ->with([
                       'TableName' => 'Thread',
                       'Item' => [
                           'ForumName' => [
                               'S' => 'Laravel'
                           ],
                           'Subject' => [
                               'S' => 'Laravel Thread 1'
                           ]
                       ]
                    ])->andReturn(new Result(['Items' => []]))->once();

        $query = new Builder($connection, new Grammar($connection), new Processor);

        $query->from('Thread')->putItem([
            'ForumName' => 'Laravel',
            'Subject' => 'Laravel Thread 1'
        ]);
    }

    #[Test]
    public function it_can_forward_call_to_unknown_method()
    {
        $query = $this->newQuery('Thread');

        $this->expectException(BadMethodCallException::class);

        $query->filterNotIn(['foo', 'bar']);
    }

    #[Test]
    public function it_can_process_filter_with_array_of_wheres()
    {
        $params = [
            'TableName' => 'ProductCatalog',
            'FilterExpression' => '(#1 = :1 and #2 > :2)',
            'ExpressionAttributeNames' => [
                '#1' => 'ProductCategory',
                '#2' => 'Price'
            ],
            'ExpressionAttributeValues' => [
                ':1' => ['S' => 'Book'],
                ':2' => ['N' => 10]
            ]
        ];

        $query = $this->newQuery('ProductCatalog')
                      ->filter(['ProductCategory' => 'Book', ['Price', '>', 10]])
                      ->scan();

        $this->assertEquals($params, $query['params']);
    }

    #[Test]
    public function it_cannot_process_filter_with_illegal_operator_and_value_combination()
    {
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('Illegal operator and value combination.');

        $this->newQuery('ProductCatalog')->filter('Price', '>', null);
    }

    #[Test]
    public function it_cannot_process_or_filter_with_illegal_operator_and_value_combination()
    {
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('Illegal operator and value combination.');

        $this->newQuery('ProductCatalog')->filter('Price', 1)->orFilter('Price', '>', null);
    }

    #[Test]
    public function it_can_call_macro()
    {
        Builder::macro('onlyBooks', function () {
            return $this->filter('ProductCategory', 'Book');
        });

        $query = $this->newQuery('ProductCatalog')->onlyBooks()->scan();

        $this->assertEquals('#1 = :1', $query['params']['FilterExpression']);
    }

    #[Test]
    public function it_prefers_named_scope_over_macro()
    {
        Builder::macro('active', function () {
            return $this->filter('status', '=', 'from_macro');
        });

        $query = $this->newQuery('User')->usingModel(UserA::class)->active()->scan();

        $this->assertEquals(['S' => 'active'], $query['params']['ExpressionAttributeValues'][':1']);
    }

    #[Test]
    public function it_falls_back_to_connection_grammar_and_processor()
    {
        $query = new Builder($this->connection);

        $this->assertSame($this->connection->getQueryGrammar(), $query->getGrammar());
        $this->assertSame($this->connection->getPostProcessor(), $query->getProcessor());
    }

    #[Test]
    public function it_returns_prefixed_builder()
    {
        $connection = new Connection(['prefix' => 'my_table_prefix_']);

        $result = $connection
            ->table('some_table')
            ->dryRun()
            ->getItem(['id' => 'hello']);

        $this->assertEquals(
            'my_table_prefix_some_table',
            $result['params']['TableName']
        );
    }

    #[Test]
    public function it_can_process_count_with_key_condition()
    {
        $method = 'clientQuery';
        $params = [
            'TableName' => 'ProductCatalog',
            'Select' => 'COUNT',
            'KeyConditionExpression' => '#1 = :1',
            'ExpressionAttributeNames' => [
                '#1' => 'Id'
            ],
            'ExpressionAttributeValues' => [
                ':1' => [
                    'N' => '101'
                ]
            ]
        ];
        $processor = 'processCount';

        $query = $this->newQuery('ProductCatalog')
                      ->keyCondition('Id', '=', 101)
                      ->count();

        $this->assertEquals($method, $query['method']);
        $this->assertEquals($params, $query['params']);
        $this->assertEquals($processor, $query['processor']);
    }

    #[Test]
    public function it_can_process_count_with_filter()
    {
        $method = 'clientQuery';
        $params = [
            'TableName' => 'Thread',
            'Select' => 'COUNT',
            'KeyConditionExpression' => '#1 = :1',
            'FilterExpression' => '#2 = :2',
            'ExpressionAttributeNames' => [
                '#1' => 'ForumName',
                '#2' => 'Subject'
            ],
            'ExpressionAttributeValues' => [
                ':1' => [
                    'S' => 'Amazon DynamoDB'
                ],
                ':2' => [
                    'S' => 'DynamoDB Thread 1'
                ]
            ]
        ];
        $processor = 'processCount';

        $query = $this->newQuery('Thread')
                      ->keyCondition('ForumName', '=', 'Amazon DynamoDB')
                      ->filter('Subject', '=', 'DynamoDB Thread 1')
                      ->count();

        $this->assertEquals($method, $query['method']);
        $this->assertEquals($params, $query['params']);
        $this->assertEquals($processor, $query['processor']);
    }

    #[Test]
    public function count_does_not_change_the_builder()
    {
        $builder = $this->newQuery('Thread')
                        ->keyCondition('ForumName', '=', 'Amazon DynamoDB')
                        ->select('Subject');

        $count = $builder->count();
        $query = $builder->query();

        $this->assertEquals('COUNT', $count['params']['Select']);
        $this->assertArrayNotHasKey('Select', $query['params']);
        $this->assertEquals('#2', $query['params']['ProjectionExpression']);
        $this->assertEquals('Subject', $query['params']['ExpressionAttributeNames']['#2']);
    }

    #[Test]
    public function count_after_query_with_select_does_not_send_unused_names()
    {
        $builder = $this->newQuery('Thread')
                        ->keyCondition('ForumName', '=', 'Amazon DynamoDB')
                        ->select('Subject');

        $first = $builder->query();
        $count = $builder->count();
        $second = $builder->query();

        $this->assertEquals('#2', $first['params']['ProjectionExpression']);
        $this->assertEquals(['#1' => 'ForumName'], $count['params']['ExpressionAttributeNames']);
        $this->assertArrayNotHasKey('ProjectionExpression', $count['params']);

        // The builder keeps its columns and conditions, and numbers the names in the same way.
        $this->assertEquals($first['params'], $second['params']);
    }

    #[Test]
    public function it_returns_the_response_of_count_without_model()
    {
        $connection = m::mock(Connection::class);
        $connection->shouldReceive('getTablePrefix');
        $connection->shouldReceive('getName');
        $connection->shouldReceive('clientQuery')
                   ->andReturn(new Result([
                       'Count' => 3,
                       'ScannedCount' => 5,
                       'LastEvaluatedKey' => ['ForumName' => ['S' => 'Amazon DynamoDB']],
                   ]))
                   ->once();

        $response = (new Builder($connection, new Grammar($connection), new Processor))
            ->from('Thread')
            ->keyCondition('ForumName', '=', 'Amazon DynamoDB')
            ->count();

        $this->assertSame(3, $response['Count']);
        $this->assertSame(5, $response['ScannedCount']);
        // LastEvaluatedKey stays in the DynamoDB format so that it can be passed to exclusiveStartKey().
        $this->assertSame(['ForumName' => ['S' => 'Amazon DynamoDB']], $response['LastEvaluatedKey']);
    }

    #[Test]
    public function it_groups_wheres_of_scope_containing_or_after_existing_filter()
    {
        $query = $this->newQuery('User')->usingModel(UserA::class)
                      ->filter('owner', '=', 'alice')
                      ->openOrRecent()
                      ->scan();

        $this->assertEquals('#1 = :1 and (#2 = :2 or #3 = :3)', $query['params']['FilterExpression']);
        $this->assertEquals(
            ['#1' => 'owner', '#2' => 'state', '#3' => 'recent'],
            $query['params']['ExpressionAttributeNames']
        );
        $this->assertEquals(
            [':1' => ['S' => 'alice'], ':2' => ['S' => 'open'], ':3' => ['BOOL' => true]],
            $query['params']['ExpressionAttributeValues']
        );
    }

    #[Test]
    public function it_groups_wheres_containing_or_before_a_scope()
    {
        $query = $this->newQuery('User')->usingModel(UserA::class)
                      ->filter('a', '=', 1)
                      ->orFilter('b', '=', 2)
                      ->ownedBy('alice')
                      ->scan();

        $this->assertEquals('(#1 = :1 or #2 = :2) and #3 = :3', $query['params']['FilterExpression']);
    }

    #[Test]
    public function it_does_not_group_wheres_of_scope_without_or()
    {
        $query = $this->newQuery('User')->usingModel(UserA::class)
                      ->filter('a', '=', 1)
                      ->ownedBy('alice')
                      ->scan();

        $this->assertEquals('#1 = :1 and #2 = :2', $query['params']['FilterExpression']);
    }

    #[Test]
    public function it_groups_wheres_of_scope_containing_or_without_existing_filter()
    {
        $query = $this->newQuery('User')->usingModel(UserA::class)->openOrRecent()->scan();

        $this->assertEquals('(#1 = :1 or #2 = :2)', $query['params']['FilterExpression']);
    }

    #[Test]
    public function it_groups_wheres_of_scope_for_condition_and_key_condition()
    {
        $query = $this->newQuery('User')->usingModel(UserA::class)
                      ->condition('exists', 'attribute_exists')
                      ->guarded()
                      ->ofPartitionOrSort('p')
                      ->putItem(['partition' => 'p']);

        $this->assertEquals('attribute_exists(#1) and (#2 = :1 or #3 = :2)', $query['params']['ConditionExpression']);
        $this->assertEquals('(#4 = :3 or #5 = :4)', $query['params']['KeyConditionExpression']);

        $query = $this->newQuery('User')->usingModel(UserA::class)
                      ->ofPartition('p')
                      ->guarded()
                      ->query();

        $this->assertEquals('#1 = :1', $query['params']['KeyConditionExpression']);
        $this->assertEquals('(#2 = :2 or #3 = :3)', $query['params']['ConditionExpression']);
    }
}

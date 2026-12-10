<?php

declare(strict_types=1);

namespace Rebet\Tests\Tools\Utility;

use Override;
use Rebet\Tests\RebetTestCase;
use Rebet\Tools\Utility\ArrayKeyable;
use Rebet\Tools\Utility\Arrays;
use Rebet\Tools\Utility\Callbacks;
use Rebet\Tools\Utility\Exception\ArrayKeyUnavailableException;
use Rebet\Tools\Utility\OverrideOption;
use TestApp\Enum\Gender;
use TestApp\Stub\CountableStub;
use TestApp\Stub\IteratorAggregateStub;
use TestApp\Stub\JsonSerializableStub;
use TestApp\Stub\ToArrayStub;

class ArraysTest extends RebetTestCase
{
    #[Override]
    protected function setUp(): void
    {
        parent::setUp();
        $this->vfs([
            'dummy.txt' => 'dummy',
        ]);
    }

    public function test_random(): void
    {
        $list = ['a', 'b', 'c', 'd', 'e', 'f'];
        sort($list);
        $size = count($list);
        for ($i = 0; $i <= $size; $i++) {
            [$actual_winner, $actual_loser] = Arrays::random($list, $i);
            $this->assertSame($i, count($actual_winner));
            $this->assertSame($size - $i, count($actual_loser));
            $combined_actual = array_merge($actual_winner, $actual_loser);
            sort($combined_actual);
            $this->assertSame($list, array_values($combined_actual));
        }
    }

    public function test_isSequential(): void
    {
        $this->assertFalse(Arrays::isSequential(null));

        $this->assertTrue(Arrays::isSequential([]));
        $this->assertTrue(Arrays::isSequential([1]));
        $this->assertTrue(Arrays::isSequential([1, 2, 3]));
        $this->assertTrue(Arrays::isSequential([0 => 'a', 1 => 'b', 2 => 'c']));
        $this->assertTrue(Arrays::isSequential([0 => 'a', '1' => 'b']));

        $this->assertFalse(Arrays::isSequential([0 => 'a', 2 => 'c', 1 => 'b']));
        $this->assertFalse(Arrays::isSequential([1 => 'c', 2 => 'b']));
        $this->assertFalse(Arrays::isSequential([0 => 'a', 'a' => 'b']));
        $this->assertFalse(Arrays::isSequential(['a' => 'a', 'b' => 'b']));
    }

    public function test_flatten(): void
    {
        $this->assertNull(Arrays::flatten(null));
        $this->assertSame([], Arrays::flatten([]));
        $this->assertSame([1, 2], Arrays::flatten([1, 2]));
        $this->assertSame([1, 2, 3], Arrays::flatten([1, 2, [3]]));
        $this->assertSame([1, 2, 3, 4], Arrays::flatten([1, 2, [3, [4]]]));
        $this->assertSame([1, 2, 3, 4, 5], Arrays::flatten([1, 2, [3, [4], 5]]));
        $this->assertSame([1, 2, 3, 4, 5, 6], Arrays::flatten([1, 2, [3, [4], 5, [], 6]]));


        // Flat arrays are unaffected
        $array = ['#foo', '#bar', '#baz'];
        $this->assertEquals(['#foo', '#bar', '#baz'], Arrays::flatten($array));
        // Nested arrays are flattened with existing flat items
        $array = [['#foo', '#bar'], '#baz'];
        $this->assertEquals(['#foo', '#bar', '#baz'], Arrays::flatten($array));
        // Flattened array includes "null" items
        $array = [['#foo', null], '#baz', null];
        $this->assertEquals(['#foo', null, '#baz', null], Arrays::flatten($array));
        // Sets of nested arrays are flattened
        $array = [['#foo', '#bar'], ['#baz']];
        $this->assertEquals(['#foo', '#bar', '#baz'], Arrays::flatten($array));
        // Deeply nested arrays are flattened
        $array = [['#foo', ['#bar']], ['#baz']];
        $this->assertEquals(['#foo', '#bar', '#baz'], Arrays::flatten($array));
        // Nested arrays are flattened alongside arrays
        $array = [new \ArrayObject(['#foo', '#bar']), ['#baz']];
        $this->assertEquals(['#foo', '#bar', '#baz'], Arrays::flatten($array));
        // Nested arrays containing plain arrays are flattened
        $array = [new \ArrayObject(['#foo', ['#bar']]), ['#baz']];
        $this->assertEquals(['#foo', '#bar', '#baz'], Arrays::flatten($array));
        // Nested arrays containing arrays are flattened
        $array = [['#foo', new \ArrayObject(['#bar'])], ['#baz']];
        $this->assertEquals(['#foo', '#bar', '#baz'], Arrays::flatten($array));
        // Nested arrays containing arrays containing arrays are flattened
        $array = [['#foo', new \ArrayObject(['#bar', ['#zap']])], ['#baz']];
        $this->assertEquals(['#foo', '#bar', '#zap', '#baz'], Arrays::flatten($array));
    }

    public function test_pluck(): void
    {
        $list = [
            ['user_id' => 21, 'name' => 'John'],
            ['user_id' => 35, 'name' => 'David'],
            ['user_id' => 43, 'name' => 'Linda'],
        ];

        $this->assertSame([], Arrays::pluck(null, 'user_id'));
        $this->assertSame([], Arrays::pluck([], 'user_id'));
        $this->assertSame([21, 35, 43], Arrays::pluck($list, 'user_id'));
        $this->assertSame(['user_0' => 21, 'user_1' => 35, 'user_2' => 43], Arrays::pluck($list, 'user_id', fn($i, $key, $row) => "user_{$i}"));
        $this->assertSame([21 => 'John', 35 => 'David', 43 => 'Linda'], Arrays::pluck($list, 'name', 'user_id'));
        $this->assertSame(
            [
                21 => ['user_id' => 21, 'name' => 'John'],
                35 => ['user_id' => 35, 'name' => 'David'],
                43 => ['user_id' => 43, 'name' => 'Linda'],
            ],
            Arrays::pluck($list, null, 'user_id'),
        );
        $this->assertSame(
            [
                21 => 'John(21)',
                35 => 'David(35)',
                43 => 'Linda(43)',
            ],
            Arrays::pluck($list, fn($i, $key, $row) => "{$row['name']}({$row['user_id']})", 'user_id'),
        );
    }

    public function test_override(): void
    {
        $this->assertSame(1, Arrays::override(null, 1));
        $this->assertNull(Arrays::override(1, null));
        $this->assertSame([1, 2], Arrays::override(1, [1, 2]));
        $this->assertSame(1, Arrays::override([1, 2], 1));
        $this->assertSame([1, 2, 3], Arrays::override([1, 2], [3]));
        $this->assertSame([3, 1, 2], Arrays::override([1, 2], [3], [], OverrideOption::PREPEND));
        $this->assertSame([3], Arrays::override([1, 2], [3], [], OverrideOption::REPLACE));
        $this->assertSame([3], Arrays::override(['a' => 1, 'b' => 2], [3]));
        $this->assertSame(
            ['a' => 3, 'b' => 2],
            Arrays::override(['a' => 1, 'b' => 2], ['a' => 3]),
        );
        $this->assertSame(
            ['a' => 3, 'b' => 2, 'c' => 3],
            Arrays::override(['a' => 1, 'b' => 2], ['a' => 3, 'c' => 3]),
        );
        $this->assertSame(
            ['a' => 3, 'b' => [2], 'c' => 3],
            Arrays::override(['a' => [1], 'b' => [2]], ['a' => 3, 'c' => 3]),
        );
        $this->assertSame(
            ['a' => ['A' => 3, 'B' => 2, 'C' => 3], 'b' => 2, 'c' => 3],
            Arrays::override(['a' => ['A' => 1, 'B' => 2], 'b' => 2], ['a' => ['A' => 3, 'C' => 3], 'c' => 3]),
        );
        $this->assertSame(
            ['a' => ['A' => ['α' => 1], 'B' => 2, 'C' => 3], 'b' => 2, 'c' => 3],
            Arrays::override(['a' => ['A' => 1, 'B' => 2], 'b' => 2], ['a' => ['A' => ['α' => 1], 'C' => 3], 'c' => 3]),
        );
        $this->assertSame(
            ['a' => ['A' => 1, 'B' => 2], 'b' => 2, 'c' => 3],
            Arrays::override(['a' => ['A' => 1, 'B' => 2], 'b' => 2], ['a' => [], 'c' => 3]),
        );
        $this->assertSame(
            ['a' => [], 'b' => 2, 'c' => 3],
            Arrays::override(['a' => ['A' => 1, 'B' => 2], 'b' => 2], ['a=' => [], 'c' => 3]),
        );
        $this->assertSame(
            ['a' => [['A' => 1], ['B' => 2], ['A' => 3]], 'b' => 2, 'c' => 3],
            Arrays::override(['a' => [['A' => 1], ['B' => 2]], 'b' => 2], ['a' => [['A' => 3]], 'c' => 3]),
        );

        $this->assertSame(
            [
                'map'   => ['a' => ['A' => 'A', 'B' => 'B'], 'b' => 'b', 'c' => 'C'],
                'array' => ['a', 'b', 'c'],
            ],
            Arrays::override(
                [
                    'map'   => ['a' => ['A' => 'A'], 'b' => 'b'],
                    'array' => ['a', 'b'],
                ],
                [
                    'map'   => ['a' => ['B' => 'B'], 'c' => 'C'],
                    'array' => ['c'],
                ],
            ),
        );

        $merged = Arrays::override(new \ArrayObject([1, 2]), [3]);
        $this->assertFalse(is_array($merged));
        $this->assertInstanceOf(\ArrayObject::class, $merged);
        $this->assertEquals(new \ArrayObject([1, 2, 3]), $merged);

        $merged = Arrays::override(new \ArrayObject([1, 2]), new \ArrayObject([3]));
        $this->assertFalse(is_array($merged));
        $this->assertInstanceOf(\ArrayObject::class, $merged);
        $this->assertEquals(new \ArrayObject([1, 2, 3]), $merged);

        $merged = Arrays::override([1, 2], new \ArrayObject([3]));
        $this->assertTrue(is_array($merged)); // the type of the base is kept when merged
        $this->assertEquals([1, 2, 3], $merged);


        $merged = Arrays::override(new \ArrayObject([1, 2]), [3], [], OverrideOption::PREPEND);
        $this->assertFalse(is_array($merged));
        $this->assertInstanceOf(\ArrayObject::class, $merged);
        $this->assertEquals(new \ArrayObject([3, 1, 2]), $merged);

        $merged = Arrays::override(new \ArrayObject([1, 2]), new \ArrayObject([3]), [], OverrideOption::PREPEND);
        $this->assertFalse(is_array($merged));
        $this->assertInstanceOf(\ArrayObject::class, $merged);
        $this->assertEquals(new \ArrayObject([3, 1, 2]), $merged);

        $merged = Arrays::override([1, 2], new \ArrayObject([3]), [], OverrideOption::PREPEND);
        $this->assertTrue(is_array($merged));
        $this->assertEquals([3, 1, 2], $merged);
    }

    public function test_override_accessibleObject(): void
    {
        // The given base / diff objects are never changed (the merged items are set to the clone)
        $base   = new \ArrayObject(['a' => 1, 'b' => ['x' => 1]]);
        $merged = Arrays::override($base, ['a' => 2, 'b' => ['y' => 2], 'c' => 3]);
        $this->assertNotSame($base, $merged);
        $this->assertEquals(new \ArrayObject(['a' => 1, 'b' => ['x' => 1]]), $base);
        $this->assertEquals(new \ArrayObject(['a' => 2, 'b' => ['x' => 1, 'y' => 2], 'c' => 3]), $merged);

        $diff   = new \ArrayObject(['a' => 2]);
        $merged = Arrays::override(['a' => 1, 'b' => 1], $diff);
        $this->assertEquals(new \ArrayObject(['a' => 2]), $diff);
        $this->assertSame(['a' => 2, 'b' => 1], $merged); // the type of the base (array) is kept

        // The type of the base object is kept when merged even if the diff is the other type of object
        $base   = new Arrays_OverrideMockA(['a' => 1, 'b' => 1]);
        $merged = Arrays::override($base, new Arrays_OverrideMockB(['a' => 2]));
        $this->assertInstanceOf(Arrays_OverrideMockA::class, $merged);
        $this->assertEquals(['a' => 2, 'b' => 1], $merged->getArrayCopy());

        // The type of the base object is kept when the diff is an array
        $merged = Arrays::override($base, ['a' => 2]);
        $this->assertInstanceOf(Arrays_OverrideMockA::class, $merged);
        $this->assertEquals(['a' => 2, 'b' => 1], $merged->getArrayCopy());

        // The nested object is also merged without the change of the original
        $base   = ['nested' => new Arrays_OverrideMockA(['a' => 1, 'b' => 1])];
        $merged = Arrays::override($base, ['nested' => ['a' => 2]]);
        $this->assertInstanceOf(Arrays_OverrideMockA::class, $merged['nested']);
        $this->assertEquals(['a' => 2, 'b' => 1], $merged['nested']->getArrayCopy());
        $this->assertEquals(['a' => 1, 'b' => 1], $base['nested']->getArrayCopy());

        // The replace option replaces the base by the diff as it is
        $diff = new Arrays_OverrideMockB(['a' => 2]);
        $this->assertSame($diff, Arrays::override(['nested' => new Arrays_OverrideMockA(['a' => 1, 'b' => 1])], ['nested=' => $diff])['nested']);
        $diff = new \ArrayObject(['a' => 2]);
        $this->assertSame($diff, Arrays::override(['nested' => ['a' => 1, 'b' => 1]], ['nested=' => $diff])['nested']);

        // The base is replaced by the diff as it is when the one is sequential and the other is not
        $diff = new \ArrayObject(['a' => 2]);
        $this->assertSame($diff, Arrays::override(new Arrays_OverrideMockA([1, 2]), $diff));

        // The non accessible diff replaces the base as it is
        $this->assertNull(Arrays::override(['nested' => new Arrays_OverrideMockA(['a' => 1])], ['nested' => null])['nested']);
    }

    public function test_override_accessibleObject_applyDifference(): void
    {
        // Only the added / changed keys are set (the unchanged keys are not touched)
        $base   = new Arrays_OverrideMockRecorder(['a' => 1, 'b' => ['x' => 1], 'c' => 3]);
        $merged = Arrays::override($base, ['b' => ['y' => 2], 'd' => 4]);
        $this->assertSame(['a' => 1, 'b' => ['x' => 1, 'y' => 2], 'c' => 3, 'd' => 4], $merged->getArrayCopy());
        $this->assertSame(['set:b', 'set:d'], $merged->log);
        $this->assertSame([], $base->log);

        // The sequential list that is prepended is rewritten (the indexes are shifted)
        $merged = Arrays::override(new Arrays_OverrideMockRecorder(['A', 'B']), ['X'], [], OverrideOption::PREPEND);
        $this->assertSame(['X', 'A', 'B'], $merged->getArrayCopy());
        $this->assertSame(['set:0', 'set:1', 'set:[]'], $merged->log);

        // The sequential list that is appended is set only the appended items
        $merged = Arrays::override(new Arrays_OverrideMockRecorder(['A', 'B']), ['X'], [], OverrideOption::APPEND);
        $this->assertSame(['A', 'B', 'X'], $merged->getArrayCopy());
        $this->assertSame(['set:[]'], $merged->log);

        // The new items are pushed, so that the object that does not accept the new index (e.g. SplDoublyLinkedList) is also supported
        $queue   = new \SplQueue();
        $queue[] = 'A';
        $queue[] = 'B';
        $merged  = Arrays::override($queue, ['X']);
        $this->assertInstanceOf(\SplQueue::class, $merged);
        $this->assertSame(['A', 'B', 'X'], iterator_to_array($merged));
        $this->assertSame(['A', 'B'], iterator_to_array($queue));
        $this->assertSame(['X', 'A', 'B'], iterator_to_array(Arrays::override($queue, ['X'], [], OverrideOption::PREPEND)));
    }

    public function test_override_option(): void
    {
        $this->assertSame(
            [
                'map'   => ['a' => ['B' => 'B'], 'b' => 'b', 'c' => 'C'],
                'array' => ['c'],
            ],
            Arrays::override(
                [
                    'map'   => ['a' => ['A' => 'A'], 'b' => 'b'],
                    'array' => ['a', 'b'],
                ],
                [
                    'map'   => ['a' => ['B' => 'B'], 'c' => 'C'],
                    'array' => ['c'],
                ],
                [
                    'map'   => ['a' => OverrideOption::REPLACE],
                    'array' => OverrideOption::REPLACE,
                ],
            ),
        );
    }

    public function test_override_optionInline(): void
    {
        $this->assertSame(
            [
                'map'   => ['a' => ['B' => 'B'], 'b' => 'b', 'c' => 'C'],
                'array' => ['c', 'b'],
            ],
            Arrays::override(
                [
                    'map'   => ['a' => ['A' => 'A'], 'b' => 'b'],
                    'array' => ['a', 'b'],
                ],
                [
                    'map'    => ['a=' => ['B' => 'B'], 'c' => 'C'],
                    'array+' => ['c'],
                ],
            ),
        );
    }

    public function test_override_defaultModePrepend(): void
    {
        $this->assertSame(
            [
                'array' => ['c', 'a', 'b'],
            ],
            Arrays::override(
                [
                    'array' => ['a', 'b'],
                ],
                [
                    'array' => ['c'],
                ],
                [],
                OverrideOption::PREPEND,
            ),
        );

        $this->assertSame(
            [
                'array' => ['c', 'a', 'b'],
            ],
            Arrays::override(
                [
                    'array' => ['a', 'b'],
                ],
                [
                    'array<' => ['c'],
                ],
                [],
                OverrideOption::PREPEND,
            ),
        );

        $this->assertSame(
            [
                'array' => ['a', 'b', 'c'],
            ],
            Arrays::override(
                [
                    'array' => ['a', 'b'],
                ],
                [
                    'array>' => ['c'],
                ],
                [],
                OverrideOption::PREPEND,
            ),
        );

        $this->assertSame(
            [
                'array' => ['c'],
            ],
            Arrays::override(
                [
                    'array' => ['a', 'b'],
                ],
                [
                    'array=' => ['c'],
                ],
                [],
                OverrideOption::PREPEND,
            ),
        );

        $this->assertSame(
            [
                'array' => ['c', 'b'],
            ],
            Arrays::override(
                [
                    'array' => ['a', 'b'],
                ],
                [
                    'array+' => ['c'],
                ],
                [],
                OverrideOption::PREPEND,
            ),
        );

        $this->assertSame(
            [
                'array' => ['a', 'b', 'c'],
            ],
            Arrays::override(
                [
                    'array' => ['a', 'b'],
                ],
                [
                    'array' => ['c'],
                ],
                ['array' => OverrideOption::APPEND],
                OverrideOption::PREPEND,
            ),
        );

        $this->assertSame(
            [
                'array' => ['c', 'b'],
            ],
            Arrays::override(
                [
                    'array' => ['a', 'b'],
                ],
                [
                    'array+' => ['c'],
                ],
                ['array' => OverrideOption::APPEND],
                OverrideOption::PREPEND,
            ),
        );
    }

    public function test_override_defaultModeReplace(): void
    {
        $this->assertSame(
            [
                'array' => ['c'],
            ],
            Arrays::override(
                [
                    'array' => ['a', 'b'],
                ],
                [
                    'array' => ['c'],
                ],
                [],
                OverrideOption::REPLACE,
            ),
        );
    }

    public function test_override_defaultModeMerge(): void
    {
        $this->assertSame(
            [
                'array' => ['c', 'b'],
            ],
            Arrays::override(
                [
                    'array' => ['a', 'b'],
                ],
                [
                    'array' => ['c'],
                ],
                [],
                OverrideOption::MERGE,
            ),
        );

        $this->assertSame(
            [
                'array' => ['c'],
            ],
            Arrays::override(
                [
                    'array' => 'a',
                ],
                [
                    'array' => ['c'],
                ],
                [],
                OverrideOption::MERGE,
            ),
        );

        $this->assertSame(
            [
                'array' => ['foo' => 'a', 'bar' => 'b', 0 => 'c'],
            ],
            Arrays::override(
                [
                    'array' => ['foo' => 'a', 'bar' => 'b'],
                ],
                [
                    'array' => ['c'],
                ],
                [],
                OverrideOption::MERGE,
            ),
        );
    }

    public function test_override_wildCard(): void
    {
        $this->assertSame(
            [
                'foo' => [
                    'a' => [
                        'r' => ['rc1'],
                        'm' => ['mc1', 'mb1'],
                        'p' => ['pc1', 'pa1', 'pb1'],
                    ],
                    'b' => [
                        'r' => ['rc2'],
                        'm' => ['mc2', 'mb2'],
                        'p' => ['pc2', 'pa2', 'pb2'],
                    ],
                ],
            ],
            Arrays::override(
                [
                    'foo' => [
                        'a' => [
                            'r' => ['ra1', 'rb1'],
                            'm' => ['ma1', 'mb1'],
                            'p' => ['pa1', 'pb1'],
                        ],
                        'b' => [
                            'r' => ['ra2', 'rb2'],
                            'm' => ['ma2', 'mb2'],
                            'p' => ['pa2', 'pb2'],
                        ],
                    ],
                ],
                [
                    'foo' => [
                        'a' => [
                            'r' => ['rc1'],
                            'm' => ['mc1'],
                            'p' => ['pc1'],
                        ],
                        'b' => [
                            'r' => ['rc2'],
                            'm' => ['mc2'],
                            'p' => ['pc2'],
                        ],
                    ],
                ],
                ['foo' => ['*' => ['r' => OverrideOption::REPLACE, 'm' => OverrideOption::MERGE, 'p' => OverrideOption::PREPEND]]],
            ),
        );
    }

    public function test_duplicate(): void
    {
        $this->assertNull(Arrays::duplicate(null));
        $this->assertSame([], Arrays::duplicate([]));
        $this->assertSame([], Arrays::duplicate([1, 2, 3]));
        $this->assertSame([1, 3, 'a'], Arrays::duplicate(
            [1, 2, 3, '1', 3, 'a', 'b', 'c', 'a', 'a', 'B'],
        ));
    }

    public function test_shuffleWithSeed(): void
    {
        $this->assertNull(Arrays::shuffle(null, 1234));
        $this->assertEquals([], Arrays::shuffle([], 1234));

        $this->assertEquals(
            Arrays::shuffle(range(0, 100, 10), 1234),
            Arrays::shuffle(range(0, 100, 10), 1234),
        );
    }

    public function test_pull(): void
    {
        $array = ['name' => 'Desk', 'price' => 100];
        $name  = Arrays::pull($array, 'name');
        $this->assertEquals('Desk', $name);
        $this->assertEquals(['price' => 100], $array);
        // Works on first level keys with out nest
        $array = ['joe@example.com' => 'Joe', 'jane@localhost' => 'Jane'];
        $name  = Arrays::pull($array, 'joe@example.com');
        $this->assertEquals('Joe', $name);
        $this->assertEquals(['jane@localhost' => 'Jane'], $array);
        // Works on nested last level keys
        $array = ['emails' => ['joe@example.com' => 'Joe', 'jane@localhost' => 'Jane']];
        $name  = Arrays::pull($array, 'emails.joe@example.com');
        $this->assertEquals('Joe', $name);
        $this->assertEquals(['emails' => ['joe@example.com' => 'Joe', 'jane@localhost' => 'Jane']], $array);
        // Does not work for nested middle keys
        $array = ['joe@example.com' => ['name' => 'Joe']];
        $name  = Arrays::pull($array, 'joe@example.com.name');
        $this->assertNull($name);
        $this->assertEquals(['joe@example.com' => ['name' => 'Joe']], $array);
    }

    public function test_prepend(): void
    {
        $array = Arrays::prepend(['one', 'two', 'three', 'four'], 'zero');
        $this->assertEquals(['zero', 'one', 'two', 'three', 'four'], $array);
        $array = Arrays::prepend(['one' => 1, 'two' => 2], 0, 'zero');
        $this->assertEquals(['zero' => 0, 'one' => 1, 'two' => 2], $array);
    }

    public function test_only(): void
    {
        $array = ['name' => 'Desk', 'price' => 100, 'orders' => 10];
        $array = Arrays::only($array, ['name', 'price']);
        $this->assertEquals(['name' => 'Desk', 'price' => 100], $array);
    }

    public function test_last(): void
    {
        $array = [100, 200, 300];
        $last  = Arrays::last($array, fn($value) => $value < 250);
        $this->assertEquals(200, $last);
        $last = Arrays::last($array, fn($value, $key) => $key < 2);
        $this->assertEquals(200, $last);
        $this->assertEquals(300, Arrays::last($array));
    }

    public function test_find(): void
    {
        $array = ['a' => 100, 'b' => 200, 'c' => 300];
        $this->assertEquals('b', Arrays::find($array, fn($value) => $value >= 150));
    }

    public function test_first(): void
    {
        $array = [100, 200, 300];
        $value = Arrays::first($array, fn($value) => $value >= 150);
        $this->assertEquals(200, $value);
        $this->assertEquals(100, Arrays::first($array));
    }

    public function test_where(): void
    {
        $array = [100, '200', 300, '400', 500];
        $array = Arrays::where($array, null);
        $this->assertEquals([100, '200', 300, '400', 500], $array);

        $array = [100, '200', 300, '400', 500];
        $array = Arrays::where($array, fn($value, $key) => is_string($value));
        $this->assertEquals([1 => 200, 3 => 400], $array);
    }

    public function test_compact(): void
    {
        $array = [0, null, [], '', false, 500];
        $array = Arrays::compact($array);
        $this->assertEquals([0 => 0, 4 => false, 5 => 500], $array);
    }

    public function test_unique(): void
    {
        $array = [1, 1, 2, 3, 2, '3', 4];
        $array = Arrays::unique($array);
        $this->assertEquals([0 => 1, 2 => 2, 3 => 3, 6 => 4], $array);
    }

    public function test_remove(): void
    {
        $array = ['foo' => 'F', 'bar' => 'B'];
        $this->assertSame(null, Arrays::remove($array, null));
        $this->assertEquals(['foo' => 'F', 'bar' => 'B'], $array);

        $this->assertSame(null, Arrays::remove($array, 'nothing'));
        $this->assertEquals(['foo' => 'F', 'bar' => 'B'], $array);

        $this->assertSame('B', Arrays::remove($array, 'bar'));
        $this->assertEquals(['foo' => 'F'], $array);

        $this->assertSame('F', Arrays::remove($array, 'foo'));
        $this->assertEquals([], $array);
    }

    public function test_forget(): void
    {
        $array = ['products' => ['desk' => ['price' => 100]]];
        Arrays::forget($array, null);
        $this->assertEquals(['products' => ['desk' => ['price' => 100]]], $array);
        $array = ['products' => ['desk' => ['price' => 100]]];
        Arrays::forget($array, []);
        $this->assertEquals(['products' => ['desk' => ['price' => 100]]], $array);
        $array = ['products' => ['desk' => ['price' => 100]]];
        Arrays::forget($array, 'products.desk');
        $this->assertEquals(['products' => []], $array);
        $array = ['products' => ['desk' => ['price' => 100]]];
        Arrays::forget($array, 'products.desk.price');
        $this->assertEquals(['products' => ['desk' => []]], $array);
        $array = ['products' => ['desk' => ['price' => 100]]];
        Arrays::forget($array, 'products.final.price');
        $this->assertEquals(['products' => ['desk' => ['price' => 100]]], $array);
        $array = ['shop' => ['cart' => [150 => 0]]];
        Arrays::forget($array, 'shop.final.cart');
        $this->assertEquals(['shop' => ['cart' => [150 => 0]]], $array);
        $array = ['products' => ['desk' => ['price' => ['original' => 50, 'taxes' => 60]]]];
        Arrays::forget($array, 'products.desk.price.taxes');
        $this->assertEquals(['products' => ['desk' => ['price' => ['original' => 50]]]], $array);
        $array = ['products' => ['desk' => ['price' => ['original' => 50, 'taxes' => 60]]]];
        Arrays::forget($array, 'products.desk.final.taxes');
        $this->assertEquals(['products' => ['desk' => ['price' => ['original' => 50, 'taxes' => 60]]]], $array);
        $array = ['products' => ['desk' => ['price' => 50], null => 'something']];
        Arrays::forget($array, ['products.amount.all', 'products.desk.price']);
        $this->assertEquals(['products' => ['desk' => [], null => 'something']], $array);
        // Only works on first level keys
        $array = ['joe@example.com' => 'Joe', 'jane@example.com' => 'Jane'];
        Arrays::forget($array, 'joe@example.com');
        $this->assertEquals(['jane@example.com' => 'Jane'], $array);
        // Does not work for nested keys
        $array = ['emails' => ['joe@example.com' => ['name' => 'Joe'], 'jane@localhost' => ['name' => 'Jane']]];
        Arrays::forget($array, ['emails.joe@example.com', 'emails.jane@localhost']);
        $this->assertEquals(['emails' => ['joe@example.com' => ['name' => 'Joe']]], $array);
    }

    public function test_except(): void
    {
        $array = ['name' => 'Desk', 'price' => 100];
        $array = Arrays::except($array, ['price']);
        $this->assertEquals(['name' => 'Desk'], $array);
    }

    public function test_exists(): void
    {
        $this->assertTrue(Arrays::exists([1], 0));
        $this->assertTrue(Arrays::exists([null], 0));
        $this->assertTrue(Arrays::exists(['a' => 1], 'a'));
        $this->assertTrue(Arrays::exists(['a' => null], 'a'));
        $this->assertTrue(Arrays::exists(new \ArrayObject(['a' => null]), 'a'));
        $this->assertFalse(Arrays::exists([1], 1));
        $this->assertFalse(Arrays::exists([null], 1));
        $this->assertFalse(Arrays::exists(['a' => 1], 0));
        $this->assertFalse(Arrays::exists(new \ArrayObject(['a' => null]), 'b'));
    }

    public function test_crossJoin(): void
    {
        // Single dimension
        $this->assertSame(
            [[1, 'a'], [1, 'b'], [1, 'c']],
            Arrays::crossJoin([1], ['a', 'b', 'c']),
        );
        // Square matrix
        $this->assertSame(
            [[1, 'a'], [1, 'b'], [2, 'a'], [2, 'b']],
            Arrays::crossJoin([1, 2], ['a', 'b']),
        );
        // Rectangular matrix
        $this->assertSame(
            [[1, 'a'], [1, 'b'], [1, 'c'], [2, 'a'], [2, 'b'], [2, 'c']],
            Arrays::crossJoin([1, 2], ['a', 'b', 'c']),
        );
        // 3D matrix
        $this->assertSame(
            [
                [1, 'a', 'I'], [1, 'a', 'II'], [1, 'a', 'III'],
                [1, 'b', 'I'], [1, 'b', 'II'], [1, 'b', 'III'],
                [2, 'a', 'I'], [2, 'a', 'II'], [2, 'a', 'III'],
                [2, 'b', 'I'], [2, 'b', 'II'], [2, 'b', 'III'],
            ],
            Arrays::crossJoin([1, 2], ['a', 'b'], ['I', 'II', 'III']),
        );
        // With 1 empty dimension
        $this->assertEmpty(Arrays::crossJoin([], ['a', 'b'], ['I', 'II', 'III']));
        $this->assertEmpty(Arrays::crossJoin([1, 2], [], ['I', 'II', 'III']));
        $this->assertEmpty(Arrays::crossJoin([1, 2], ['a', 'b'], []));
        // With empty arrays
        $this->assertEmpty(Arrays::crossJoin([], [], []));
        $this->assertEmpty(Arrays::crossJoin([], []));
        $this->assertEmpty(Arrays::crossJoin([]));
        // Not really a proper usage, still, test for preserving BC
        $this->assertSame([[]], Arrays::crossJoin());
    }

    public function test_collapse(): void
    {
        $data = [['foo', 'bar'], ['baz']];
        $this->assertEquals(['foo', 'bar', 'baz'], Arrays::collapse($data));
    }

    public function test_count(): void
    {
        $this->assertSame(0, Arrays::count(null));
        $this->assertSame(1, Arrays::count(''));
        $this->assertSame(1, Arrays::count(0));
        $this->assertSame(0, Arrays::count([]));
        $this->assertSame(3, Arrays::count([1, 2, 3]));
        $this->assertSame(4, Arrays::count(new CountableStub(4)));
        $this->assertSame(5, Arrays::count(new IteratorAggregateStub([1, 2, 3, 4, 5])));

        $odd_counter = fn($v) => $v % 2 === 1;
        $this->assertSame(2, Arrays::count([1, 2, 3], $odd_counter));
        $this->assertSame(3, Arrays::count(new IteratorAggregateStub([1, 2, 3, 4, 5]), $odd_counter));
    }

    public function test_toArray(): void
    {
        $this->assertNull(Arrays::toArray(null));

        $this->assertSame([], Arrays::toArray([]));
        $this->assertSame([1, 2], Arrays::toArray([1, 2]));
        $this->assertSame(['a' => 'A'], Arrays::toArray(['a' => 'A']));

        $this->assertSame([''], Arrays::toArray(''));
        $this->assertSame(['a'], Arrays::toArray('a'));
        $this->assertSame(['a,b,c'], Arrays::toArray('a,b,c'));

        $to_array = new ToArrayStub([1, 2, 'a' => 'A']);
        $this->assertSame([1, 2, 'a' => 'A'], Arrays::toArray($to_array));

        $travers = new \ArrayObject([1, 2, 'a' => 'A']);
        $this->assertSame([1, 2, 'a' => 'A'], Arrays::toArray($travers));

        $jsonValue = Gender::Male;
        $this->assertSame([$jsonValue], Arrays::toArray($jsonValue));
        $jsonValue = new JsonSerializableStub('abc');
        $this->assertSame([$jsonValue], Arrays::toArray($jsonValue));

        $jsonArray = new JsonSerializableStub([1, 2, 'a' => 'A']);
        $this->assertSame([1, 2, 'a' => 'A'], Arrays::toArray($jsonArray));

        $this->assertSame([1], Arrays::toArray(1));
        $this->assertSame([1.2], Arrays::toArray(1.2));
        $this->assertSame([true], Arrays::toArray(true));

        $resource = fopen('vfs://root/dummy.txt', 'r');
        $this->assertSame([$resource], Arrays::toArray($resource));
        fclose($resource);
    }

    public function test_diff(): void
    {
        $this->assertNull(Arrays::diff(null, null));

        $array = ['id' => 1, 'first_word' => 'Hello'];
        $items = ['first_word' => 'Hello', 'last_word' => 'World'];
        $this->assertEquals(['id' => 1], Arrays::diff($array, $items));
        $this->assertEquals(['id' => 1], Arrays::diff($array, new \ArrayObject($items)));

        $this->assertEquals(['id' => 1, 'first_word' => 'Hello'], Arrays::diff($array, null));


        $array = ['en_GB', 'fr', 'HR'];
        $items = ['en_gb', 'hr'];
        $this->assertEquals(['en_GB', 'fr', 'HR'], Arrays::diff($array, $items));
        $this->assertEquals([1 => 'fr'], Arrays::diff($array, $items, 'strcasecmp'));

        $this->assertEquals(['en_GB', 'fr', 'HR'], Arrays::diff($array, null, 'strcasecmp'));
    }

    public function test_intersect(): void
    {
        $this->assertNull(Arrays::intersect(null, null));

        $array = ['id' => 1, 'first_word' => 'Hello'];
        $this->assertEquals([], Arrays::intersect($array, null));
        $this->assertEquals([], Arrays::intersect($array, []));

        $other = ['first_world' => 'Hello', 'last_word' => 'World'];
        $this->assertEquals(['first_word' => 'Hello'], Arrays::intersect($array, $other));
        $this->assertEquals(['first_word' => 'Hello'], Arrays::intersect($array, new \ArrayObject($other)));

        $other = ['first_world' => 'HELLO', 'last_word' => 'World'];
        $this->assertEquals([], Arrays::intersect($array, $other));
        $this->assertEquals(['first_word' => 'Hello'], Arrays::intersect($array, $other, 'strcasecmp'));
    }

    public function test_every(): void
    {
        $array = null;
        $this->assertTrue(Arrays::every($array, fn() => false));

        $array = [];
        $this->assertTrue(Arrays::every($array, fn() => false));

        $array = [['age' => 18], ['age' => 20], ['age' => 20]];
        $this->assertTrue(Arrays::every($array, Callbacks::test('age', '>=', 18)));
        $this->assertFalse(Arrays::every($array, Callbacks::test('age', '<', 18)));
        $this->assertTrue(Arrays::every($array, fn($item) => $item['age'] >= 18));
        $this->assertFalse(Arrays::every($array, fn($item) => $item['age'] >= 20));

        $array = [null, null];
        $this->assertTrue(Arrays::every($array, fn($item) => $item === null));
    }

    public function test_groupByAttribute(): void
    {
        $this->assertNull(Arrays::groupBy(null, 'rating'));

        $data = [
            ['rating' => 1, 'url' => 'a'],
            ['rating' => 1, 'url' => 'b'],
            ['rating' => 2, 'url' => 'b'],
        ];

        $result = Arrays::groupBy($data, 'rating');
        $this->assertSame([
            1 => [
                ['rating' => 1, 'url' => 'a'],
                ['rating' => 1, 'url' => 'b'],
            ],
            2 => [
                ['rating' => 2, 'url' => 'b'],
            ],
        ], $result);

        $result = Arrays::groupBy($data, 'url');
        $this->assertSame([
            'a' => [
                ['rating' => 1, 'url' => 'a'],
            ],
            'b' => [
                ['rating' => 1, 'url' => 'b'],
                ['rating' => 2, 'url' => 'b'],
            ],
        ], $result);
    }

    public function test_groupByAttributePreservingKeys(): void
    {
        $data = [
            10 => ['rating' => 1, 'url' => 'a'],
            20 => ['rating' => 1, 'url' => 'b'],
            30 => ['rating' => 2, 'url' => 'b'],
        ];

        $result = Arrays::groupBy($data, 'rating', true);

        $expected_result = [
            1 => [
                10 => ['rating' => 1, 'url' => 'a'],
                20 => ['rating' => 1, 'url' => 'b'],
            ],
            2 => [
                30 => ['rating' => 2, 'url' => 'b'],
            ],
        ];

        $this->assertEquals($expected_result, $result);
    }

    public function test_groupByClosureWhereItemsHaveSingleGroup(): void
    {
        $data = [
            ['rating' => 1, 'url' => 'a'],
            ['rating' => 1, 'url' => 'b'],
            ['rating' => 2, 'url' => 'b'],
        ];

        $result = Arrays::groupBy($data, fn($item) => $item['rating']);

        $this->assertEquals([
            1 => [
                ['rating' => 1, 'url' => 'a'],
                ['rating' => 1, 'url' => 'b'],
            ],
            2 => [
                ['rating' => 2, 'url' => 'b'],
            ],
        ], $result);
    }

    public function test_groupByClosureWhereItemsHaveSingleGroupPreservingKeys(): void
    {
        $data = [
            10 => ['rating' => 1, 'url' => 'a'],
            20 => ['rating' => 1, 'url' => 'b'],
            30 => ['rating' => 2, 'url' => 'b'],
        ];

        $result = Arrays::groupBy($data, fn($item) => $item['rating'], true);

        $expected_result = [
            1 => [
                10 => ['rating' => 1, 'url' => 'a'],
                20 => ['rating' => 1, 'url' => 'b'],
            ],
            2 => [
                30 => ['rating' => 2, 'url' => 'b'],
            ],
        ];

        $this->assertEquals($expected_result, $result);
    }

    public function test_groupByClosureWhereItemsHaveMultipleGroups(): void
    {
        $data = [
            ['user' => 1, 'roles' => ['Role_1', 'Role_3']],
            ['user' => 2, 'roles' => ['Role_1', 'Role_2']],
            ['user' => 3, 'roles' => ['Role_1'          ]],
        ];

        $result = Arrays::groupBy($data, 'roles');

        $expected_result = [
            'Role_1' => [
                ['user' => 1, 'roles' => ['Role_1', 'Role_3']],
                ['user' => 2, 'roles' => ['Role_1', 'Role_2']],
                ['user' => 3, 'roles' => ['Role_1'          ]],
            ],
            'Role_2' => [
                ['user' => 2, 'roles' => ['Role_1', 'Role_2']],
            ],
            'Role_3' => [
                ['user' => 1, 'roles' => ['Role_1', 'Role_3']],
            ],
        ];

        $this->assertEquals($expected_result, $result);
    }

    public function test_groupByClosureWhereItemsHaveMultipleGroupsPreservingKeys(): void
    {
        $data = [
            10 => ['user' => 1, 'roles' => ['Role_1', 'Role_3']],
            20 => ['user' => 2, 'roles' => ['Role_1', 'Role_2']],
            30 => ['user' => 3, 'roles' => ['Role_1'          ]],
        ];

        $result = Arrays::groupBy($data, 'roles', true);

        $expected_result = [
            'Role_1' => [
                10 => ['user' => 1, 'roles' => ['Role_1', 'Role_3']],
                20 => ['user' => 2, 'roles' => ['Role_1', 'Role_2']],
                30 => ['user' => 3, 'roles' => ['Role_1'          ]],
            ],
            'Role_2' => [
                20 => ['user' => 2, 'roles' => ['Role_1', 'Role_2']],
            ],
            'Role_3' => [
                10 => ['user' => 1, 'roles' => ['Role_1', 'Role_3']],
            ],
        ];

        $this->assertEquals($expected_result, $result);
    }

    public function test_groupByMultiLevelAndClosurePreservingKeys(): void
    {
        $data = [
            10 => ['user' => 1, 'skilllevel' => 1, 'roles' => ['Role_1', 'Role_3']],
            20 => ['user' => 2, 'skilllevel' => 1, 'roles' => ['Role_1', 'Role_2']],
            30 => ['user' => 3, 'skilllevel' => 2, 'roles' => ['Role_1'          ]],
            40 => ['user' => 4, 'skilllevel' => 2, 'roles' => ['Role_2'          ]],
        ];

        $result = Arrays::groupBy($data, ['skilllevel', 'roles'], true);

        $expected_result = [
            1 => [
                'Role_1' => [
                    10 => ['user' => 1, 'skilllevel' => 1, 'roles' => ['Role_1', 'Role_3']],
                    20 => ['user' => 2, 'skilllevel' => 1, 'roles' => ['Role_1', 'Role_2']],
                ],
                'Role_3' => [
                    10 => ['user' => 1, 'skilllevel' => 1, 'roles' => ['Role_1', 'Role_3']],
                ],
                'Role_2' => [
                    20 => ['user' => 2, 'skilllevel' => 1, 'roles' => ['Role_1', 'Role_2']],
                ],
            ],
            2 => [
                'Role_1' => [
                    30 => ['user' => 3, 'skilllevel' => 2, 'roles' => ['Role_1']],
                ],
                'Role_2' => [
                    40 => ['user' => 4, 'skilllevel' => 2, 'roles' => ['Role_2']],
                ],
            ],
        ];

        $this->assertEquals($expected_result, $result);
    }

    public function test_groupByObjects(): void
    {
        $data = [
            10 => $user_1 = (object) ['user' => 1, 'skilllevel' => 1, 'roles' => ['Role_1', 'Role_3']],
            20 => $user_2 = (object) ['user' => 2, 'skilllevel' => 1, 'roles' => ['Role_1', 'Role_2']],
            30 => $user_3 = (object) ['user' => 3, 'skilllevel' => 2, 'roles' => ['Role_1'          ]],
            40 => $user_4 = (object) ['user' => 4, 'skilllevel' => 2, 'roles' => ['Role_2'          ]],
        ];

        $result = Arrays::groupBy($data, ['skilllevel', 'roles'], true);

        $expected_result = [
            1 => [
                'Role_1' => [
                    10 => $user_1,
                    20 => $user_2,
                ],
                'Role_3' => [
                    10 => $user_1,
                ],
                'Role_2' => [
                    20 => $user_2,
                ],
            ],
            2 => [
                'Role_1' => [
                    30 => $user_3,
                ],
                'Role_2' => [
                    40 => $user_4,
                ],
            ],
        ];

        $this->assertEquals($expected_result, $result);
    }

    public function test_union(): void
    {
        $array = ['name' => 'Hello'];
        $this->assertNull(Arrays::union(null, null));
        $this->assertEquals(['name' => 'Hello'], Arrays::union($array, null));
        $this->assertEquals(['name' => 'Hello'], Arrays::union($array, []));

        $this->assertEquals(['name' => 'Hello', 'id' => 1], Arrays::union($array, ['id' => 1]));
        $this->assertEquals(['name' => 'Hello', 'id' => 1], Arrays::union($array, new \ArrayObject(['id' => 1])));

        $this->assertEquals(['name' => 'Hello', 'id' => 1], Arrays::union($array, ['name' => 'World', 'id' => 1]));
    }

    public function test_min(): void
    {
        $this->assertNull(Arrays::min(null));

        $array = [1, 2, 5, -2, 4];
        $this->assertSame(-2, Arrays::min($array));

        $array = ['b', 'a', 'c'];
        $this->assertSame('a', Arrays::min($array));

        $array = [['name' => 'c'], ['name' => 'b'], ['name' => 'a']];
        $this->assertSame(['name' => 'a'], Arrays::min($array, 'name'));

        $array = [['key' => 'c'], ['key' => 'b'], ['key' => 'a']];
        $this->assertSame(['key' => 'a'], Arrays::min($array, '@key'));

        $array = ['1111', '22', '333'];
        $this->assertSame('22', Arrays::min($array, 'mb_strlen'));

        $array = ['1111', '2222', '333'];
        $this->assertSame('44', Arrays::min($array, 'mb_strlen', '44'));
    }

    public function test_max(): void
    {
        $this->assertNull(Arrays::max(null));

        $array = [1, 2, 5, -2, 4];
        $this->assertSame(5, Arrays::max($array));

        $array = ['b', 'a', 'c'];
        $this->assertSame('c', Arrays::max($array));

        $array = [['name' => 'c'], ['name' => 'b'], ['name' => 'a']];
        $this->assertSame(['name' => 'c'], Arrays::max($array, 'name'));

        $array = [['key' => 'c'], ['key' => 'b'], ['key' => 'a']];
        $this->assertSame(['key' => 'c'], Arrays::max($array, '@key'));

        $array = ['1111', '22', '333'];
        $this->assertSame('1111', Arrays::max($array, 'mb_strlen'));

        $array = ['1111', '2222', '333'];
        $this->assertSame('1111', Arrays::max($array, 'mb_strlen', '44'));
    }

    public function test_sort(): void
    {
        $this->assertEquals([2 => 1, 3 => 2, 1 => 3, 4 => 4, 0 => 5], Arrays::sort([5, 3, 1, 2, 4]));
        $this->assertEquals([0 => 5, 4 => 4, 1 => 3, 3 => 2, 2 => 1], Arrays::sort([5, 3, 1, 2, 4], SORT_DESC));

        $this->assertEquals(
            [4 => -5, 3 => -4, 1 => -3, 2 => -2, 0 => -1, 5 => 0, 8 => 1, 9 => 2, 7 => 3, 10 => 4, 6 => 5],
            Arrays::sort([-1, -3, -2, -4, -5, 0, 5, 3, 1, 2, 4]),
        );

        $this->assertEquals([2 => 'foo', 1 => 'bar-10', 0 => 'bar-1'], Arrays::sort(['bar-1', 'bar-10', 'foo']));

        $this->assertEquals([2 => '123', 3 => '22', 1 => '3', 4 => '44', 0 => '5'], Arrays::sort(['5', '3', '123', '22', '44']));
        $this->assertEquals([1 => '3', 0 => '5', 3 => '22', 4 => '44', 2 => '123'], Arrays::sort(['5', '3', '123', '22', '44'], SORT_ASC, SORT_NUMERIC));

        $comparator = function ($a, $b) {
            $a = str_pad($a, 3, '0', STR_PAD_LEFT);
            $b = str_pad($b, 3, '0', STR_PAD_LEFT);
            if ($a === $b) {
                return 0;
            }
            return $a < $b ? -1 : 1 ;
        };
        $this->assertEquals([1 => '3', 0 => '5', 3 => '22', 4 => '44', 2 => '123'], Arrays::sort(['5', '3', '123', '22', '44'], SORT_ASC, $comparator));
        $this->assertEquals([2 => '123', 4 => '44', 3 => '22', 0 => '5', 1 => '3'], Arrays::sort(['5', '3', '123', '22', '44'], SORT_DESC, $comparator));
    }

    public function test_sortBy(): void
    {
        $data      = ['23', '8', '14'];
        $retriever = fn($x) => $x;
        $this->assertEquals(['8', '14', '23'], array_values(Arrays::sortBy($data, $retriever)));
        $this->assertEquals(['23', '14', '8'], array_values(Arrays::sortBy($data, $retriever, SORT_DESC)));
        $this->assertEquals(['8', '23', '14'], array_values(Arrays::sortBy($data, 'mb_strlen')));
        $this->assertEquals(['14', '23', '8'], array_values(Arrays::sortBy($data, 'mb_strlen', SORT_DESC)));

        $data      = [['age' => '23'], ['age' => '8'], ['age' => '14']];
        $retriever = 'age';
        $this->assertEquals([['age' => '8'], ['age' => '14'], ['age' => '23']], array_values(Arrays::sortBy($data, $retriever)));
        $this->assertEquals([['age' => '23'], ['age' => '14'], ['age' => '8']], array_values(Arrays::sortBy($data, $retriever, SORT_DESC)));

        $this->assertEquals([['age' => '14'], ['age' => '23'], ['age' => '8']], array_values(Arrays::sortBy($data, $retriever, SORT_ASC, SORT_STRING)));
        $this->assertEquals([['age' => '8'], ['age' => '23'], ['age' => '14']], array_values(Arrays::sortBy($data, $retriever, SORT_DESC, SORT_STRING)));

        $comparator = function ($a, $b) {
            $a = str_pad($a, 2, '0', STR_PAD_LEFT);
            $b = str_pad($b, 2, '0', STR_PAD_LEFT);
            if ($a === $b) {
                return 0;
            }
            return $a < $b ? -1 : 1 ;
        };
        $this->assertEquals([['age' => '8'], ['age' => '14'], ['age' => '23']], array_values(Arrays::sortBy($data, $retriever, SORT_ASC, $comparator)));
        $this->assertEquals([['age' => '23'], ['age' => '14'], ['age' => '8']], array_values(Arrays::sortBy($data, $retriever, SORT_DESC, $comparator)));

        $retriever = fn($item) => intval($item['age']);
        $this->assertEquals([['age' => '8'], ['age' => '14'], ['age' => '23']], array_values(Arrays::sortBy($data, $retriever)));
        $this->assertEquals([['age' => '23'], ['age' => '14'], ['age' => '8']], array_values(Arrays::sortBy($data, $retriever, SORT_DESC)));

        $this->assertEquals([['age' => '14'], ['age' => '23'], ['age' => '8']], array_values(Arrays::sortBy($data, $retriever, SORT_ASC, SORT_STRING)));
        $this->assertEquals([['age' => '8'], ['age' => '23'], ['age' => '14']], array_values(Arrays::sortBy($data, $retriever, SORT_DESC, SORT_STRING)));
        $comparator = function ($a, $b) {
            $a = $a % 10;
            $b = $b % 10;
            if ($a === $b) {
                return 0;
            }
            return $a < $b ? -1 : 1 ;
        };
        $this->assertEquals([['age' => '23'], ['age' => '14'], ['age' => '8']], array_values(Arrays::sortBy($data, $retriever, SORT_ASC, $comparator)));
        $this->assertEquals([['age' => '8'], ['age' => '14'], ['age' => '23']], array_values(Arrays::sortBy($data, $retriever, SORT_DESC, $comparator)));

        $data      = ['c' => 'C', 'a' => 'A', 'b' => 'B'];
        $retriever = fn($x) => $x;
        $this->assertEquals(['a' => 'A', 'b' => 'B', 'c' => 'C'], Arrays::sortBy($data, $retriever));

        $data      = ['c' => ['age' => '23'], 'a' => ['age' => '8'], 'b' => ['age' => '14']];
        $retriever = 'age';
        $this->assertEquals(['b' => ['age' => '14'], 'c' => ['age' => '23'], 'a' => ['age' => '8']], Arrays::sortBy($data, $retriever));
    }

    public function test_sortKeys(): void
    {
        $data = ['c' => 'C', 'a' => 'A', 'b' => 'B'];
        $this->assertEquals(['a' => 'A', 'b' => 'B', 'c' => 'C'], Arrays::sortKeys($data));
        $this->assertEquals(['c' => 'C', 'b' => 'B', 'a' => 'A'], Arrays::sortKeys($data, SORT_DESC));

        $data = ['22' => 'C', '8' => 'A', '14' => 'B'];
        $this->assertEquals(['8' => 'A', '14' => 'B', '22' => 'C'], Arrays::sortKeys($data, SORT_ASC));
        $this->assertEquals(['14' => 'B', '22' => 'C', '8' => 'A'], Arrays::sortKeys($data, SORT_ASC, SORT_STRING));

        $comparator = function ($a, $b) {
            $a = $a % 10;
            $b = $b % 10;
            if ($a === $b) {
                return 0;
            }
            return $a < $b ? -1 : 1 ;
        };
        $this->assertEquals(['22' => 'C', '14' => 'B', '8' => 'A'], Arrays::sortKeys($data, SORT_ASC, $comparator));
    }

    public function test_sum(): void
    {
        $this->assertNull(Arrays::sum(null));
        $this->assertSame('0', Arrays::sum([])->value());
        $this->assertSame('55', Arrays::sum(range(1, 10))->value());
        $this->assertSame('55', Arrays::sum(range(1, 10), fn($x) => $x)->value());
        $this->assertSame('88', Arrays::sum([['age' => 12], ['age' => 27], ['age' => 31], ['age' => 18]], 'age')->value());
        $this->assertSame('58', Arrays::sum([['age' => 12], ['age' => 27], ['age' => 31], ['age' => 18]], fn($v) => $v['age'] > 20 ? $v['age'] : 0)->value());
        $this->assertSame('58', Arrays::sum([['age' => 12], ['age' => 27], ['age' => 31], ['age' => 18]], fn($v) => $v['age'] > 20 ? $v['age'] : null)->value());
        $this->assertSame('10', Arrays::sum([1, 2, 3, null, 4])->value());
        $this->assertSame('10', Arrays::sum([1, 2, 3, null, 4], fn($v) => $v)->value());

        $this->assertFalse(0.3 == array_sum([0.1, 0.2]));
        $this->assertTrue(0.3 == Arrays::sum([0.1, 0.2])->value());
        $this->assertTrue(0.3 == Arrays::sum([0.1, 0.2], null, true)->value());

        $data = array_fill(0, 1000, 0.1);
        $this->assertFalse(100 == array_sum($data));
        $this->assertFalse(100 == Arrays::sum($data)->value());
        $this->assertTrue(100 == Arrays::sum($data, null, true)->value());
    }

    public function test_avg(): void
    {
        $this->assertNull(Arrays::avg(null));
        $this->assertNull(Arrays::avg([]));
        $this->assertSame('5.5', Arrays::avg(range(1, 10))->value());
        $this->assertSame('5.5', Arrays::avg(range(1, 10), fn($x) => $x)->value());
        $this->assertSame('22', Arrays::avg([['age' => 12], ['age' => 27], ['age' => 31], ['age' => 18]], 'age')->value());
        $this->assertSame('14.5', Arrays::avg([['age' => 12], ['age' => 27], ['age' => 31], ['age' => 18]], fn($v) => $v['age'] > 20 ? $v['age'] : 0)->value());
        $this->assertSame('29', Arrays::avg([['age' => 12], ['age' => 27], ['age' => 31], ['age' => 18]], fn($v) => $v['age'] > 20 ? $v['age'] : null)->value());
        $this->assertSame('2', Arrays::avg([1, 2, 3, null, 4])->value());
        $this->assertSame('2.5', Arrays::avg([1, 2, 3, null, 4], fn($v) => $v)->value());

        $this->assertFalse(0.15 == array_sum([0.1, 0.2]) / 2);
        $this->assertTrue(0.15 == Arrays::avg([0.1, 0.2])->value());
        $this->assertTrue(0.15 == Arrays::avg([0.1, 0.2], null, true)->value());

        $data = array_fill(0, 1000, 0.1);
        $this->assertFalse(0.1 == array_sum($data) / 1000);
        $this->assertFalse(0.1 == Arrays::avg($data)->value());
        $this->assertTrue(0.1 == Arrays::avg($data, null, true)->value());
    }

    public function test_median(): void
    {
        $this->assertNull(Arrays::median(null));
        $this->assertNull(Arrays::median([]));
        $this->assertSame('5.5', Arrays::median(range(1, 10))->value());
        $this->assertSame('5.5', Arrays::median(range(1, 10), fn($x) => $x)->value());
        $this->assertSame('22.5', Arrays::median([['age' => 12], ['age' => 27], ['age' => 31], ['age' => 18]], 'age')->value());
        $this->assertSame('18', Arrays::median([['age' => 12], ['age' => 27], ['age' => 31], ['age' => 18], ['age' => 9]], 'age')->value());
        $this->assertSame('13.5', Arrays::median([['age' => 12], ['age' => 27], ['age' => 31], ['age' => 18]], fn($v) => $v['age'] > 20 ? $v['age'] : 0)->value());
        $this->assertSame('29', Arrays::median([['age' => 12], ['age' => 27], ['age' => 31], ['age' => 18]], fn($v) => $v['age'] > 20 ? $v['age'] : null)->value());
        $this->assertSame('2.5', Arrays::median([1, 2, 3, null, 4])->value());
        $this->assertSame('2.5', Arrays::median([1, 2, 3, null, 4], fn($v) => $v)->value());

        $this->assertFalse(0.15 == array_sum([0.1, 0.2]) / 2);
        $this->assertTrue(0.15 == Arrays::median([0.1, 0.2])->value());
        $this->assertTrue(0.15 == Arrays::median([0.1, 0.2], null, true)->value());
    }

    public function test_mode(): void
    {
        $this->assertNull(Arrays::mode(null));
        $this->assertNull(Arrays::mode([]));

        $this->assertSame([1, 2, 3], Arrays::mode([1, 2, null, 3]));
        $this->assertSame([4], Arrays::mode([1, 2, 3, 4, 4, 5]));
        $this->assertSame([1, 4], Arrays::mode([1, 2, 3, 4, 4, 5, 1]));
        $this->assertSame([1], Arrays::mode([1, 2, 3, 4, 1, 4, 5, 1]));
        $this->assertSame([4], Arrays::mode([['no' => 1], ['no' => 2], ['no' => 3], ['no' => 4], ['no' => 4], ['no' => 5]], 'no'));
    }

    public function test_peel(): void
    {
        $this->assertNull(Arrays::peel(null));
        $this->assertNull(Arrays::peel([]));
        $this->assertSame(1, Arrays::peel([1]));
        $this->assertSame(1, Arrays::peel(['a' => 1]));
        $this->assertSame(['a' => 1, 'b' => 2], Arrays::peel(['a' => 1, 'b' => 2]));
        $this->assertSame(1, Arrays::peel(new \ArrayObject([1])));
        $this->assertNull(Arrays::peel(new \ArrayObject([])));
    }

    public function test_implode(): void
    {
        $this->assertNull(Arrays::implode(null));
        $this->assertSame('', Arrays::implode([]));
        $this->assertSame('1, 2, 3', Arrays::implode([1, 2, 3]));
        $this->assertSame('1／2／3', Arrays::implode([1, 2, 3], '／'));
        $this->assertSame('1, 2, 3', Arrays::implode(new \ArrayObject([1, 2, 3])));
        $this->assertNull(Arrays::implode(Gender::Male));
        $this->assertSame('foo=1 bar=2', Arrays::implode(['foo' => 1, 'bar' => 2], ' ', '='));
    }

    public function test_pop(): void
    {
        $array = ['a' => 'A', 'b' => 'B', 'c' => 'C'];
        $this->assertSame(['key' => 'c', 'value' => 'C'], Arrays::pop($array));
        $this->assertSame(['a' => 'A', 'b' => 'B'], $array);
        $this->assertSame(['key' => 'b', 'value' => 'B'], Arrays::pop($array));
        $this->assertSame(['a' => 'A'], $array);
        $this->assertSame(['key' => 'a', 'value' => 'A'], Arrays::pop($array));
        $this->assertSame([], $array);
        $this->assertSame(['key' => null, 'value' => null], Arrays::pop($array));
        $this->assertSame([], $array);
    }

    public function test_toQuery(): void
    {
        $array = ['a' => 'A', 'b' => 'B b', 'c' => ['foo' => 'foo', 'bar' => 'bar']];
        $this->assertSame(null, Arrays::toQuery(null));
        $this->assertSame('', Arrays::toQuery([]));
        $this->assertSame('a=A', Arrays::toQuery(['a' => 'A']));
        $this->assertSame('a=A&b=B+b', Arrays::toQuery(['a' => 'A', 'b' => 'B b']));
        $this->assertSame('a=A&b=B%20b', Arrays::toQuery(['a' => 'A', 'b' => 'B b'], PHP_QUERY_RFC3986));
        $this->assertSame('a=A&b=B+b&c%5Bfoo%5D=foo&c%5Bbar%5D=bar', Arrays::toQuery(['a' => 'A', 'b' => 'B b', 'c' => ['foo' => 'foo', 'bar' => 'bar']]));
    }

    public function test_map(): void
    {
        $this->assertSame(null, Arrays::map(null, fn($v, $k) => $v));
        $this->assertSame([2, 4], Arrays::map([1, 2], fn($v, $k) => $v * 2));
        $this->assertSame(["0 : 1", "1 : 2"], Arrays::map([1, 2], fn($v, $k) => "{$k} : {$v}"));
    }

    public function test_reduce(): void
    {
        $this->assertSame(null, Arrays::reduce(null, fn($c, $i) => $c + $i));
        $this->assertSame(6, Arrays::reduce([1, 2, 3], fn($c, $i) => $c + $i, 0));
    }

    public function test_asKey(): void
    {
        // int : as it is
        $this->assertSame(1, Arrays::asKey(1));
        $this->assertSame(0, Arrays::asKey(0));
        $this->assertSame(-5, Arrays::asKey(-5));

        // string : the canonical form of the PHP array key
        $this->assertSame(1, Arrays::asKey('1'));
        $this->assertSame(-5, Arrays::asKey('-5'));
        $this->assertSame('01', Arrays::asKey('01'));
        $this->assertSame('1.0', Arrays::asKey('1.0'));
        $this->assertSame(' 1', Arrays::asKey(' 1'));
        $this->assertSame('-0', Arrays::asKey('-0'));
        $this->assertSame('', Arrays::asKey(''));
        $this->assertSame('abc', Arrays::asKey('abc'));

        // bool : same as the implicit conversion of PHP array key (true is 1 and false is 0)
        $this->assertSame(1, Arrays::asKey(true));
        $this->assertSame(0, Arrays::asKey(false));
        $this->assertSame(Arrays::asKey(1), Arrays::asKey(true));
        $this->assertSame(Arrays::asKey(0), Arrays::asKey(false));

        // enum : the value of backed enum, the name of pure enum
        $this->assertSame(3, Arrays::asKey(ArraysTest_IntEnum::Three));
        $this->assertSame('x', Arrays::asKey(ArraysTest_StringEnum::X));
        $this->assertSame(7, Arrays::asKey(ArraysTest_StringEnum::Seven));
        $this->assertSame('Pure', Arrays::asKey(ArraysTest_PureEnum::Pure));

        // ArrayKeyable : the result of asArrayKey() (it is prior to the enum)
        $this->assertSame('key', Arrays::asKey(new ArraysTest_ArrayKeyable('key')));
        $this->assertSame(10, Arrays::asKey(new ArraysTest_ArrayKeyable('10')));
        $this->assertSame('overridden', Arrays::asKey(ArraysTest_KeyableEnum::A));
        $this->assertSame(5, Arrays::asKey(new ArraysTest_IntKeyable(5)));
        $this->assertSame('abc', Arrays::asKey(new ArraysTest_IntKeyable('abc')));

        // The key can be used as it is
        $array = [Arrays::asKey('1') => 'a', Arrays::asKey(false) => 'b', Arrays::asKey('') => 'c'];
        $this->assertSame([1 => 'a', 0 => 'b', '' => 'c'], $array);

        // same as the implicit conversion of PHP array key
        $native        = [];
        $native[true]  = 'x';
        $native[false] = 'z';
        $this->assertSame($native, [Arrays::asKey(true) => 'x', Arrays::asKey(false) => 'z']);
    }

    public function test_asKey_unsupported(): void
    {
        $this->expectException(\TypeError::class);

        Arrays::asKey(new \stdClass());    // @phpstan-ignore argument.type
    }

    public function test_asKey_unsupportedArray(): void
    {
        $this->expectException(\TypeError::class);

        Arrays::asKey([1, 2]);    // @phpstan-ignore argument.type
    }

    public function test_asKey_unsupportedFloat(): void
    {
        // float is not supported (the implicit conversion of PHP array key is deprecated)
        $this->expectException(\TypeError::class);

        Arrays::asKey(1.0);    // @phpstan-ignore argument.type
    }

    public function test_asKey_unsupportedNull(): void
    {
        // null is not supported (the implicit conversion of PHP array key will be deprecated)
        $this->expectException(\TypeError::class);

        Arrays::asKey(null);    // @phpstan-ignore argument.type
    }

    public function test_asKey_unavailable(): void
    {
        $unavailable = new class implements ArrayKeyable {
            public function asArrayKey(): int|string
            {
                throw new ArrayKeyUnavailableException("not identified");
            }
        };

        // asKey() throws the exception as it is, but tryAsKey() returns null
        $this->assertNull(Arrays::tryAsKey($unavailable));
        $this->expectException(ArrayKeyUnavailableException::class);
        $this->expectExceptionMessage("not identified");
        Arrays::asKey($unavailable);
    }

    public function test_tryAsKey(): void
    {
        // same as asKey() for the supported types
        foreach ([1, '1', '01', true, false, '', 'abc', ArraysTest_IntEnum::Three, ArraysTest_StringEnum::Seven, ArraysTest_PureEnum::Pure, new ArraysTest_ArrayKeyable('10')] as $value) {
            $this->assertSame(Arrays::asKey($value), Arrays::tryAsKey($value));
        }

        // null for the unsupported types (float and null are not supported)
        $this->assertNull(Arrays::tryAsKey(1.0));
        $this->assertNull(Arrays::tryAsKey(1.5));
        $this->assertNull(Arrays::tryAsKey(-0.0));
        $this->assertNull(Arrays::tryAsKey(NAN));
        $this->assertNull(Arrays::tryAsKey(INF));
        $this->assertNull(Arrays::tryAsKey(null));
        $this->assertNull(Arrays::tryAsKey([]));
        $this->assertNull(Arrays::tryAsKey([1, 2]));
        $this->assertNull(Arrays::tryAsKey(new \stdClass()));
        $this->assertNull(Arrays::tryAsKey(fn() => 1));
        $this->assertNull(Arrays::tryAsKey(new \ArrayObject([])));
        $resource = fopen('php://memory', 'r');
        $this->assertNull(Arrays::tryAsKey($resource));
        fclose($resource);
    }
}

enum ArraysTest_IntEnum: int
{
    case Three = 3;
}

enum ArraysTest_StringEnum: string
{
    case X     = 'x';
    case Seven = '7';
}

enum ArraysTest_PureEnum
{
    case Pure;
}

enum ArraysTest_KeyableEnum: int implements ArrayKeyable
{
    case A = 1;

    #[Override]
    public function asArrayKey(): string
    {
        return 'overridden';
    }
}

class ArraysTest_IntKeyable implements ArrayKeyable
{
    public function __construct(private int|string $key) {}

    #[Override]
    public function asArrayKey(): int|string
    {
        return $this->key;
    }
}

class ArraysTest_ArrayKeyable implements ArrayKeyable
{
    public function __construct(private string $key) {}

    #[Override]
    public function asArrayKey(): string
    {
        return $this->key;
    }
}

class Arrays_OverrideMockA extends \ArrayObject {}

class Arrays_OverrideMockB extends \ArrayObject {}

class Arrays_OverrideMockRecorder extends \ArrayObject
{
    public array $log = [];

    #[Override]
    public function offsetSet(mixed $key, mixed $value): void
    {
        $this->log[] = 'set:' . ($key ?? '[]');
        parent::offsetSet($key, $value);
    }

    #[Override]
    public function offsetUnset(mixed $key): void
    {
        $this->log[] = "unset:{$key}";
        parent::offsetUnset($key);
    }
}

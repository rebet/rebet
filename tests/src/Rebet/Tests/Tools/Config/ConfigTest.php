<?php

declare(strict_types=1);

namespace Rebet\Tests\Tools\Config;

use Override;
use Rebet\Tests\RebetTestCase;
use Rebet\Tools\Config\Config;
use Rebet\Tools\Config\Configurable;
use Rebet\Tools\Config\Exception\ConfigNotDefineException;
use Rebet\Tools\Config\Layer;
use Rebet\Tools\DateTime\DateTime;
use Rebet\Tools\Exception\LogicException;

class ConfigTest extends RebetTestCase
{
    #[Override]
    protected function setUp(): void
    {
        parent::setUp();
        \putenv('PROMISE_TEST=');
    }

    #[Override]
    protected function tearDown(): void
    {
        \putenv('PROMISE_TEST=');
        parent::tearDown();
    }

    public function test_instantiate(): void
    {
        $this->assertSame('default', Config::instantiate(ConfigTest_MockInstantiate::class, 'mock_instantiate')->value);
        $this->assertSame('arg', Config::instantiate(ConfigTest_MockInstantiate::class, 'mock_instantiate_arg')->value);
        $this->assertSame('map', Config::instantiate(ConfigTest_MockInstantiate::class, 'mock_instantiate_map')->value);
    }

    public function test_instantiate_delegatorArgs(): void
    {
        Config::application([
            'ConfigTestShared'                => ['locale' => 'ja', 'nested' => ['code' => 'JP']],
            ConfigTest_MockInstantiate::class => [
                'refer_arg'    => [ConfigTest_MockInstantiate::class, 'value' => Config::refer('ConfigTestShared', 'locale')],
                'refer_nested' => [ConfigTest_MockInstantiate::class, 'value' => ['locale' => Config::refer('ConfigTestShared', 'locale'), 'nested' => Config::refer('ConfigTestShared', 'nested')]],
                'promise_arg'  => [ConfigTest_MockInstantiate::class, 'value' => Config::promise(fn() => \getenv('PROMISE_TEST') ?: 'default', false)],
            ],
        ]);

        // The DotAccessDelegator in the definition is resolved (and it follows the change of the referred configuration)
        $this->assertSame('ja', Config::instantiate(ConfigTest_MockInstantiate::class, 'refer_arg')->value);
        $this->assertSame(['locale' => 'ja', 'nested' => ['code' => 'JP']], Config::instantiate(ConfigTest_MockInstantiate::class, 'refer_nested')->value);
        Config::runtime(['ConfigTestShared' => ['locale' => 'en']]);
        $this->assertSame('en', Config::instantiate(ConfigTest_MockInstantiate::class, 'refer_arg')->value);

        \putenv('PROMISE_TEST=1');
        $this->assertSame('1', Config::instantiate(ConfigTest_MockInstantiate::class, 'promise_arg')->value);
        \putenv('PROMISE_TEST=2');
        $this->assertSame('2', Config::instantiate(ConfigTest_MockInstantiate::class, 'promise_arg')->value);
    }

    public function test_clear(): void
    {
        $this->assertSame('mysql', Config::get(ConfigTest_Mock::class, 'driver'));
        $this->assertSame('a', Config::get(ConfigTest_MockOption::class, 'map.a'));
        $this->assertSame('b', Config::get(ConfigTest_MockOption::class, 'map.b'));

        Config::framework([
            ConfigTest_Mock::class       => [
                'driver' => 'sqlite',
            ],
            ConfigTest_MockOption::class => [
                'map' => ['a' => 'A', 'b' => 'B'],
            ],
        ]);
        $this->assertSame('sqlite', Config::get(ConfigTest_Mock::class, 'driver'));
        $this->assertSame('A', Config::get(ConfigTest_MockOption::class, 'map.a'));
        $this->assertSame('B', Config::get(ConfigTest_MockOption::class, 'map.b'));

        Config::application([
            ConfigTest_MockOption::class => [
                'map' => ['b' => 'BB'],
            ],
        ]);
        $this->assertSame('sqlite', Config::get(ConfigTest_Mock::class, 'driver'));
        $this->assertSame('A', Config::get(ConfigTest_MockOption::class, 'map.a'));
        $this->assertSame('BB', Config::get(ConfigTest_MockOption::class, 'map.b'));

        Config::reset(ConfigTest_MockOption::class, Layer::FRAMEWORK);
        $this->assertSame('sqlite', Config::get(ConfigTest_Mock::class, 'driver'));
        $this->assertSame('a', Config::get(ConfigTest_MockOption::class, 'map.a'));
        $this->assertSame('BB', Config::get(ConfigTest_MockOption::class, 'map.b'));

        Config::reset(ConfigTest_MockOption::class);
        $this->assertSame('sqlite', Config::get(ConfigTest_Mock::class, 'driver'));
        $this->assertSame('a', Config::get(ConfigTest_MockOption::class, 'map.a'));
        $this->assertSame('b', Config::get(ConfigTest_MockOption::class, 'map.b'));

        Config::reset();
        $this->assertSame('mysql', Config::get(ConfigTest_Mock::class, 'driver'));
        $this->assertSame('a', Config::get(ConfigTest_MockOption::class, 'map.a'));
        $this->assertSame('b', Config::get(ConfigTest_MockOption::class, 'map.b'));
    }

    public function test_get(): void
    {
        $this->assertSame(
            [
                'driver'   => 'mysql',
                'host'     => 'localhost',
                'port'     => 3306,
                'database' => null,
                'user'     => null,
            ],
            Config::get(ConfigTest_Mock::class),
        );
        $this->assertSame('mysql', Config::get(ConfigTest_Mock::class, 'driver'));
        $this->assertSame('localhost', Config::get(ConfigTest_Mock::class, 'host'));
        $this->assertSame(3306, Config::get(ConfigTest_Mock::class, 'port'));
        $this->assertNull(Config::get(ConfigTest_Mock::class, 'database', false));
        $this->assertSame('default_db', Config::get(ConfigTest_Mock::class, 'database', false, 'default_db'));
        $this->assertSame('refer_database', Config::get(ConfigTest_MockRefer::class, 'database'));
        $this->assertNull(Config::get(ConfigTest_Mock::class, 'user', false));
        $this->assertSame('default_user', Config::get(ConfigTest_Mock::class, 'user', false, 'default_user'));

        Config::framework([
            ConfigTest_Mock::class => [
                'host'     => '192.168.1.1',
                'port'     => 3307,
                'database' => 'rebet_db',
            ],
            'global'               => [
                'lang' => 'en_us',
            ],
        ]);

        $this->assertSame(
            [
                'driver'   => 'mysql',
                'host'     => '192.168.1.1',
                'port'     => 3307,
                'database' => 'rebet_db',
                'user'     => null,
            ],
            Config::get(ConfigTest_Mock::class),
        );
        $this->assertSame('mysql', Config::get(ConfigTest_Mock::class, 'driver'));
        $this->assertSame('192.168.1.1', Config::get(ConfigTest_Mock::class, 'host'));
        $this->assertSame(3307, Config::get(ConfigTest_Mock::class, 'port'));
        $this->assertSame('rebet_db', Config::get(ConfigTest_Mock::class, 'database'));
        $this->assertSame('rebet_db', Config::get(ConfigTest_Mock::class, 'database', false, 'default_db'));
        $this->assertSame('rebet_db', Config::get(ConfigTest_MockRefer::class, 'database'));
        $this->assertNull(Config::get(ConfigTest_Mock::class, 'user', false));
        $this->assertSame('default_user', Config::get(ConfigTest_Mock::class, 'user', false, 'default_user'));
        $this->assertSame('en_us', Config::get('global', 'lang'));

        Config::application([
            ConfigTest_Mock::class => [
                'port'     => 3308,
                'database' => 'rebet_sample',
                'user'     => 'rebet_user',
            ],
            'global'               => [
                'lang' => 'ja_JP',
            ],
        ]);

        $this->assertSame(
            [
                'driver'   => 'mysql',
                'host'     => '192.168.1.1',
                'port'     => 3308,
                'database' => 'rebet_sample',
                'user'     => 'rebet_user',
            ],
            Config::get(ConfigTest_Mock::class),
        );
        $this->assertSame('mysql', Config::get(ConfigTest_Mock::class, 'driver'));
        $this->assertSame('192.168.1.1', Config::get(ConfigTest_Mock::class, 'host'));
        $this->assertSame(3308, Config::get(ConfigTest_Mock::class, 'port'));
        $this->assertSame('rebet_sample', Config::get(ConfigTest_Mock::class, 'database'));
        $this->assertSame('rebet_sample', Config::get(ConfigTest_Mock::class, 'database', false, 'default_db'));
        $this->assertSame('rebet_sample', Config::get(ConfigTest_MockRefer::class, 'database'));
        $this->assertSame('rebet_user', Config::get(ConfigTest_Mock::class, 'user'));
        $this->assertSame('rebet_user', Config::get(ConfigTest_Mock::class, 'user', false, 'default_user'));
        $this->assertSame('ja_JP', Config::get('global', 'lang'));

        Config::runtime([
            ConfigTest_Mock::class => [
                'database' => null,
            ],
            'global'               => [
                'lang' => 'en_us',
            ],
        ]);
        $this->assertSame(
            [
                'driver'   => 'mysql',
                'host'     => '192.168.1.1',
                'port'     => 3308,
                'database' => null,
                'user'     => 'rebet_user',
            ],
            Config::get(ConfigTest_Mock::class),
        );
        $this->assertSame('en_us', Config::get('global', 'lang'));
        $this->assertSame('refer_database', Config::get(ConfigTest_MockRefer::class, 'database'));
    }

    public function test_get_blank(): void
    {
        $this->expectException(ConfigNotDefineException::class);
        $this->expectExceptionMessage("Required config Rebet\Tests\Tools\Config\ConfigTest_Mock.database is blank or not define.");

        Config::get(ConfigTest_Mock::class, 'database');
    }

    public function test_get_undfine(): void
    {
        $this->expectException(ConfigNotDefineException::class);
        $this->expectExceptionMessage("Required config Rebet\Tests\Tools\Config\ConfigTest_Mock.undfine is blank or not define.");

        Config::get(ConfigTest_Mock::class, 'undfine');
    }

    public function test_get_frameworkOrverrideBlank(): void
    {
        $this->expectException(ConfigNotDefineException::class);
        $this->expectExceptionMessage("Required config Rebet\Tests\Tools\Config\ConfigTest_Mock.driver is blank or not define.");

        $this->assertSame('mysql', Config::get(ConfigTest_Mock::class, 'driver'));

        Config::framework([
            ConfigTest_Mock::class => [
                'driver' => null,
            ],
        ]);

        Config::get(ConfigTest_Mock::class, 'driver');
    }

    public function test_get_applicationOrverrideBlank(): void
    {
        $this->expectException(ConfigNotDefineException::class);
        $this->expectExceptionMessage("Required config Rebet\Tests\Tools\Config\ConfigTest_Mock.driver is blank or not define.");

        $this->assertSame('mysql', Config::get(ConfigTest_Mock::class, 'driver'));

        Config::application([
            ConfigTest_Mock::class => [
                'driver' => null,
            ],
        ]);

        Config::get(ConfigTest_Mock::class, 'driver');
    }

    public function test_get_runtimeOrverrideBlank(): void
    {
        $this->expectException(ConfigNotDefineException::class);
        $this->expectExceptionMessage("Required config Rebet\Tests\Tools\Config\ConfigTest_Mock.driver is blank or not define.");

        $this->assertSame('mysql', Config::get(ConfigTest_Mock::class, 'driver'));

        Config::runtime([
            ConfigTest_Mock::class => [
                'driver' => null,
            ],
        ]);

        Config::get(ConfigTest_Mock::class, 'driver');
    }

    public function test_get_optionNothing(): void
    {
        $this->assertSame(
            [
                'map'    => ['a' => 'a', 'b' => 'b'],
                'array'  => ['a', 'b'],
                'parent' => [
                    'map'   => ['a' => 'a', 'b' => 'b'],
                    'array' => ['a', 'b'],
                ],
            ],
            Config::get(ConfigTest_MockOption::class),
        );

        Config::framework([
            ConfigTest_MockOption::class => [
                'map'    => ['a' => 'A', 'c' => 'C'],
                'array'  => ['c'],
                'parent' => [
                    'map'   => ['a' => 'aa', 'c' => 'cc'],
                    'array' => ['cc'],
                ],
            ],
        ]);

        $this->assertSame(
            [
                'map'    => ['a' => 'A', 'b' => 'b', 'c' => 'C'],
                'array'  => ['c', 'a', 'b'],
                'parent' => [
                    'map'   => ['a' => 'aa', 'b' => 'b', 'c' => 'cc'],
                    'array' => ['cc', 'a', 'b'],
                ],
            ],
            Config::get(ConfigTest_MockOption::class),
        );
        $this->assertSame(
            ['a' => 'A', 'b' => 'b', 'c' => 'C'],
            Config::get(ConfigTest_MockOption::class, 'map'),
        );
        $this->assertSame(
            ['c', 'a', 'b'],
            Config::get(ConfigTest_MockOption::class, 'array'),
        );
        $this->assertSame(
            [
                'map'   => ['a' => 'aa', 'b' => 'b', 'c' => 'cc'],
                'array' => ['cc', 'a', 'b'],
            ],
            Config::get(ConfigTest_MockOption::class, 'parent'),
        );
        $this->assertSame(
            ['a' => 'aa', 'b' => 'b', 'c' => 'cc'],
            Config::get(ConfigTest_MockOption::class, 'parent.map'),
        );
        $this->assertSame(
            ['cc', 'a', 'b'],
            Config::get(ConfigTest_MockOption::class, 'parent.array'),
        );
        $this->assertSame('aa', Config::get(ConfigTest_MockOption::class, 'parent.map.a'));
        $this->assertSame('b', Config::get(ConfigTest_MockOption::class, 'parent.map.b'));
        $this->assertSame('cc', Config::get(ConfigTest_MockOption::class, 'parent.map.c'));
    }

    public function test_get_optionMapReplace(): void
    {
        $this->assertSame(
            [
                'map'    => ['a' => 'a', 'b' => 'b'],
                'array'  => ['a', 'b'],
                'parent' => [
                    'map'   => ['a' => 'a', 'b' => 'b'],
                    'array' => ['a', 'b'],
                ],
            ],
            Config::get(ConfigTest_MockOption::class),
        );

        Config::framework([
            ConfigTest_MockOption::class => [
                'map='   => ['a' => 'A', 'c' => 'C'],
                'array'  => ['c'],
                'parent' => [
                    'map='  => ['a' => 'aa', 'c' => 'cc'],
                    'array' => ['cc'],
                ],
            ],
        ]);

        $this->assertSame(
            [
                'map'    => ['a' => 'A', 'c' => 'C'],
                'array'  => ['c', 'a', 'b'],
                'parent' => [
                    'map'   => ['a' => 'aa', 'c' => 'cc'],
                    'array' => ['cc', 'a', 'b'],
                ],
            ],
            Config::get(ConfigTest_MockOption::class),
        );
        $this->assertSame(
            ['a' => 'A', 'c' => 'C'],
            Config::get(ConfigTest_MockOption::class, 'map'),
        );
        $this->assertSame(
            ['c', 'a', 'b'],
            Config::get(ConfigTest_MockOption::class, 'array'),
        );
        $this->assertSame(
            [
                'map'   => ['a' => 'aa', 'c' => 'cc'],
                'array' => ['cc', 'a', 'b'],
            ],
            Config::get(ConfigTest_MockOption::class, 'parent'),
        );
        $this->assertSame(
            ['a' => 'aa', 'c' => 'cc'],
            Config::get(ConfigTest_MockOption::class, 'parent.map'),
        );
        $this->assertSame(
            ['cc', 'a', 'b'],
            Config::get(ConfigTest_MockOption::class, 'parent.array'),
        );
        $this->assertSame('aa', Config::get(ConfigTest_MockOption::class, 'parent.map.a'));
        $this->assertNull(Config::get(ConfigTest_MockOption::class, 'parent.map.b', false));
        $this->assertSame('cc', Config::get(ConfigTest_MockOption::class, 'parent.map.c'));
    }

    public function test_get_optionArrayReplace(): void
    {
        $this->assertSame(
            [
                'map'    => ['a' => 'a', 'b' => 'b'],
                'array'  => ['a', 'b'],
                'parent' => [
                    'map'   => ['a' => 'a', 'b' => 'b'],
                    'array' => ['a', 'b'],
                ],
            ],
            Config::get(ConfigTest_MockOption::class),
        );

        Config::framework([
            ConfigTest_MockOption::class => [
                'map'    => ['a' => 'A', 'c' => 'C'],
                'array=' => ['c'],
                'parent' => [
                    'map'    => ['a' => 'aa', 'c' => 'cc'],
                    'array=' => ['cc'],
                ],
            ],
        ]);

        $this->assertSame(
            [
                'map'    => ['a' => 'A', 'b' => 'b', 'c' => 'C'],
                'array'  => ['c'],
                'parent' => [
                    'map'   => ['a' => 'aa', 'b' => 'b', 'c' => 'cc'],
                    'array' => ['cc'],
                ],
            ],
            Config::get(ConfigTest_MockOption::class),
        );
        $this->assertSame(
            ['a' => 'A', 'b' => 'b', 'c' => 'C'],
            Config::get(ConfigTest_MockOption::class, 'map'),
        );
        $this->assertSame(
            ['c'],
            Config::get(ConfigTest_MockOption::class, 'array'),
        );
        $this->assertSame(
            [
                'map'   => ['a' => 'aa', 'b' => 'b', 'c' => 'cc'],
                'array' => ['cc'],
            ],
            Config::get(ConfigTest_MockOption::class, 'parent'),
        );
        $this->assertSame(
            ['a' => 'aa', 'b' => 'b', 'c' => 'cc'],
            Config::get(ConfigTest_MockOption::class, 'parent.map'),
        );
        $this->assertSame(
            ['cc'],
            Config::get(ConfigTest_MockOption::class, 'parent.array'),
        );
        $this->assertSame('aa', Config::get(ConfigTest_MockOption::class, 'parent.map.a'));
        $this->assertSame('b', Config::get(ConfigTest_MockOption::class, 'parent.map.b'));
        $this->assertSame('cc', Config::get(ConfigTest_MockOption::class, 'parent.map.c'));
    }

    public function test_get_optionParentReplace(): void
    {
        $this->assertSame(
            [
                'map'    => ['a' => 'a', 'b' => 'b'],
                'array'  => ['a', 'b'],
                'parent' => [
                    'map'   => ['a' => 'a', 'b' => 'b'],
                    'array' => ['a', 'b'],
                ],
            ],
            Config::get(ConfigTest_MockOption::class),
        );

        Config::framework([
            ConfigTest_MockOption::class => [
                'map'     => ['a' => 'A', 'c' => 'C'],
                'array'   => ['c'],
                'parent=' => [
                    'map'   => ['a' => 'aa', 'c' => 'cc'],
                    'array' => ['cc'],
                ],
            ],
        ]);

        $this->assertSame(
            [
                'map'    => ['a' => 'A', 'b' => 'b', 'c' => 'C'],
                'array'  => ['c', 'a', 'b'],
                'parent' => [
                    'map'   => ['a' => 'aa', 'c' => 'cc'],
                    'array' => ['cc'],
                ],
            ],
            Config::get(ConfigTest_MockOption::class),
        );
        $this->assertSame(
            ['a' => 'A', 'b' => 'b', 'c' => 'C'],
            Config::get(ConfigTest_MockOption::class, 'map'),
        );
        $this->assertSame(
            ['c', 'a', 'b'],
            Config::get(ConfigTest_MockOption::class, 'array'),
        );
        $this->assertSame(
            [
                'map'   => ['a' => 'aa', 'c' => 'cc'],
                'array' => ['cc'],
            ],
            Config::get(ConfigTest_MockOption::class, 'parent'),
        );
        $this->assertSame(
            ['a' => 'aa', 'c' => 'cc'],
            Config::get(ConfigTest_MockOption::class, 'parent.map'),
        );
        $this->assertSame(
            ['cc'],
            Config::get(ConfigTest_MockOption::class, 'parent.array'),
        );
        $this->assertSame('aa', Config::get(ConfigTest_MockOption::class, 'parent.map.a'));
        $this->assertNull(Config::get(ConfigTest_MockOption::class, 'parent.map.b', false));
        $this->assertSame('cc', Config::get(ConfigTest_MockOption::class, 'parent.map.c'));
    }

    public function test_get_optionArrayPrepend(): void
    {
        $this->assertSame(
            [
                'map'    => ['a' => 'a', 'b' => 'b'],
                'array'  => ['a', 'b'],
                'parent' => [
                    'map'   => ['a' => 'a', 'b' => 'b'],
                    'array' => ['a', 'b'],
                ],
            ],
            Config::get(ConfigTest_MockOption::class),
        );

        Config::framework([
            ConfigTest_MockOption::class => [
                'map'    => ['a' => 'A', 'c' => 'C'],
                'array<' => ['c'],
                'parent' => [
                    'map'    => ['a' => 'aa', 'c' => 'cc'],
                    'array<' => ['cc'],
                ],
            ],
        ]);

        $this->assertSame(
            [
                'map'    => ['a' => 'A', 'b' => 'b', 'c' => 'C'],
                'array'  => ['c', 'a', 'b'],
                'parent' => [
                    'map'   => ['a' => 'aa', 'b' => 'b', 'c' => 'cc'],
                    'array' => ['cc', 'a', 'b'],
                ],
            ],
            Config::get(ConfigTest_MockOption::class),
        );
        $this->assertSame(
            ['a' => 'A', 'b' => 'b', 'c' => 'C'],
            Config::get(ConfigTest_MockOption::class, 'map'),
        );
        $this->assertSame(
            ['c', 'a', 'b'],
            Config::get(ConfigTest_MockOption::class, 'array'),
        );
        $this->assertSame(
            [
                'map'   => ['a' => 'aa', 'b' => 'b', 'c' => 'cc'],
                'array' => ['cc', 'a', 'b'],
            ],
            Config::get(ConfigTest_MockOption::class, 'parent'),
        );
        $this->assertSame(
            ['a' => 'aa', 'b' => 'b', 'c' => 'cc'],
            Config::get(ConfigTest_MockOption::class, 'parent.map'),
        );
        $this->assertSame(
            ['cc', 'a', 'b'],
            Config::get(ConfigTest_MockOption::class, 'parent.array'),
        );
        $this->assertSame('aa', Config::get(ConfigTest_MockOption::class, 'parent.map.a'));
        $this->assertSame('b', Config::get(ConfigTest_MockOption::class, 'parent.map.b'));
        $this->assertSame('cc', Config::get(ConfigTest_MockOption::class, 'parent.map.c'));
    }

    public function test_get_optionMixed(): void
    {
        $this->assertSame(
            [
                'map'    => ['a' => 'a', 'b' => 'b'],
                'array'  => ['a', 'b'],
                'parent' => [
                    'map'   => ['a' => 'a', 'b' => 'b'],
                    'array' => ['a', 'b'],
                ],
            ],
            Config::get(ConfigTest_MockOption::class),
        );

        Config::framework([
            ConfigTest_MockOption::class => [
                'map='   => ['a' => 'A', 'c' => 'C'],
                'array'  => ['c'],
                'parent' => [
                    'map'    => ['a' => 'aa', 'c' => 'cc'],
                    'array>' => ['cc'],
                ],
            ],
        ]);

        Config::application([
            ConfigTest_MockOption::class => [
                'map'    => ['d' => 'D'],
                'array=' => ['d'],
                'parent' => [
                    'array' => ['d'],
                    'new'   => 'new',
                ],
            ],
        ]);

        Config::runtime([
            ConfigTest_MockOption::class => [
                'array>' => ['e'],
                'parent' => [
                    'new' => 'NEW',
                ],
            ],
        ]);

        $this->assertSame(
            [
                'map'    => ['a' => 'A', 'c' => 'C', 'd' => 'D'],
                'array'  => ['d', 'e'],
                'parent' => [
                    'map'   => ['a' => 'aa', 'b' => 'b', 'c' => 'cc'],
                    'array' => ['d', 'a', 'b', 'cc'],
                    'new'   => 'NEW',
                ],
            ],
            Config::get(ConfigTest_MockOption::class),
        );
        $this->assertSame(
            ['a' => 'A', 'c' => 'C', 'd' => 'D'],
            Config::get(ConfigTest_MockOption::class, 'map'),
        );
        $this->assertSame(
            ['d', 'e'],
            Config::get(ConfigTest_MockOption::class, 'array'),
        );
        $this->assertSame(
            [
                'map'   => ['a' => 'aa', 'b' => 'b', 'c' => 'cc'],
                'array' => ['d', 'a', 'b', 'cc'],
                'new'   => 'NEW',
            ],
            Config::get(ConfigTest_MockOption::class, 'parent'),
        );
        $this->assertSame(
            ['a' => 'aa', 'b' => 'b', 'c' => 'cc'],
            Config::get(ConfigTest_MockOption::class, 'parent.map'),
        );
        $this->assertSame(
            ['d', 'a', 'b', 'cc'],
            Config::get(ConfigTest_MockOption::class, 'parent.array'),
        );
        $this->assertSame(
            'NEW',
            Config::get(ConfigTest_MockOption::class, 'parent.new'),
        );
        $this->assertSame('aa', Config::get(ConfigTest_MockOption::class, 'parent.map.a'));
        $this->assertSame('b', Config::get(ConfigTest_MockOption::class, 'parent.map.b'));
        $this->assertSame('cc', Config::get(ConfigTest_MockOption::class, 'parent.map.c'));
    }

    public function test_get_all(): void
    {
        Config::reset();

        $config = Config::all();
        $this->assertSame([], $config);

        DateTime::setTestNow('2010-01-23');
        $config = Config::all();

        $this->assertSame(
            '2010-01-23',
            $config[DateTime::class]['test_now'],
        );
    }

    public function test_has_digitKeyAccessLast(): void
    {
        $this->expectException(LogicException::class);
        $this->expectExceptionMessage("Invalid config key access, the key 'array.1' contains digit only part.");

        Config::application([
            ConfigTest_Mock::class => [
                'array' => [1, 2, 3],
            ],
        ]);

        $this->assertTrue(Config::has(ConfigTest_Mock::class, 'array'));
        Config::has(ConfigTest_Mock::class, 'array.1');
    }

    public function test_has_digitKeyAccessOnly(): void
    {
        $this->expectException(LogicException::class);
        $this->expectExceptionMessage("Invalid config key access, the key '1' contains digit only part.");

        Config::has(ConfigTest_Mock::class, '1');
    }

    public function test_has_digitKeyAccessMiddle(): void
    {
        $this->expectException(LogicException::class);
        $this->expectExceptionMessage("Invalid config key access, the key 'driver.123.dummy' contains digit only part.");

        Config::has(ConfigTest_Mock::class, 'driver.123.dummy');
    }

    public function test_get_promise(): void
    {
        ConfigTest_MockPromise::config('dummy', false);

        \putenv('PROMISE_TEST=1');
        $this->assertSame('default', ConfigTest_MockPromise::config('promise_not', false));
        $this->assertSame('1', ConfigTest_MockPromise::config('promise_once', false));
        $this->assertSame('1', ConfigTest_MockPromise::config('promise_every', false));
        $this->assertSame('1', ConfigTest_MockPromiseReferrer::config('refer_promise_once', false));
        $this->assertSame('1', ConfigTest_MockPromiseReferrer::config('refer_promise_every', false));

        \putenv('PROMISE_TEST=2');
        $this->assertSame('default', ConfigTest_MockPromise::config('promise_not', false));
        $this->assertSame('1', ConfigTest_MockPromise::config('promise_once', false));
        $this->assertSame('2', ConfigTest_MockPromise::config('promise_every', false));
        $this->assertSame('1', ConfigTest_MockPromiseReferrer::config('refer_promise_once', false));
        $this->assertSame('2', ConfigTest_MockPromiseReferrer::config('refer_promise_every', false));
    }

    public function test_get_anonymousClass(): void
    {
        $a = new class {
            use Configurable;

            #[Override]
            public static function defaultConfig()
            {
                return [ 'key' => 'a' ];
            }
        };
        $b = new class {
            use Configurable;

            #[Override]
            public static function defaultConfig()
            {
                return [ 'key' => 'b' ];
            }
        };

        $this->assertSame('a', Config::get($a::class, 'key'));
        $this->assertSame('b', Config::get($b::class, 'key'));
    }

    public function test_all_sections(): void
    {
        Config::reset();
        Config::get(ConfigTest_Mock::class, 'driver');
        Config::get(ConfigTest_MockRefer::class, 'database', false);

        // The given sections only (the referrer is resolved)
        $this->assertSame(
            [
                ConfigTest_Mock::class      => ['driver' => 'mysql', 'host' => 'localhost', 'port' => 3306, 'database' => null, 'user' => null],
                ConfigTest_MockRefer::class => ['database' => 'refer_database'],
            ],
            Config::all(ConfigTest_Mock::class, ConfigTest_MockRefer::class),
        );

        // The section that is not loaded is null
        $this->assertSame(['NotLoadedSection' => null], Config::all('NotLoadedSection'));

        // All loaded sections
        $all = Config::all();
        $this->assertArrayHasKey(ConfigTest_Mock::class, $all);
        $this->assertArrayHasKey(ConfigTest_MockRefer::class, $all);
    }

    public function test_dump(): void
    {
        Config::reset();
        Config::get(ConfigTest_Mock::class, 'driver');

        $dump = Config::dump(ConfigTest_Mock::class);
        $this->assertStringContainsString(ConfigTest_Mock::class, $dump);
        $this->assertStringContainsString('mysql', $dump);
        $this->assertStringContainsString('3306', $dump);
        $this->assertStringNotContainsString(ConfigTest_MockOption::class, $dump);

        $this->assertStringContainsString(ConfigTest_Mock::class, Config::dump());
    }

    public function test_get_section(): void
    {
        // The whole section is returned with the referrer and the promise resolved
        $this->assertSame(['database' => 'refer_database'], Config::get(ConfigTest_MockRefer::class));
        ConfigTest_MockPromise::config('dummy', false); // load the library config before the environment is changed
        \putenv('PROMISE_TEST=1');
        $this->assertSame(['promise_not' => 'default', 'promise_once' => '1', 'promise_every' => '1'], Config::get(ConfigTest_MockPromise::class));

        // The section that has no library configuration is empty array
        $this->assertSame([], Config::get('NoLibraryConfigSection', null, false));
        $this->assertSame('default', Config::get('NoLibraryConfigSection', 'key', false, 'default'));
    }

    public function test_get_requiredSectionIsBlank(): void
    {
        $this->expectException(ConfigNotDefineException::class);
        $this->expectExceptionMessage("Required config NoLibraryConfigSection is blank or not define.");
        Config::get('NoLibraryConfigSection');
    }

    public function test_get_falsyValueIsNotBlank(): void
    {
        Config::application([
            ConfigTest_Mock::class => [
                'zero'   => 0,
                'false'  => false,
                'string' => '0',
                'empty'  => [],
            ],
        ]);

        // 0, false and '0' are not blank, so that the required config does not throw the exception
        $this->assertSame(0, Config::get(ConfigTest_Mock::class, 'zero'));
        $this->assertFalse(Config::get(ConfigTest_Mock::class, 'false'));
        $this->assertSame('0', Config::get(ConfigTest_Mock::class, 'string'));

        // The empty array is blank
        $this->assertSame([], Config::get(ConfigTest_Mock::class, 'empty', false));
        $this->assertSame([], Config::get(ConfigTest_Mock::class, 'empty', false, 'default')); // the default is used only for null
        $this->expectException(ConfigNotDefineException::class);
        Config::get(ConfigTest_Mock::class, 'empty');
    }

    public function test_get_digitKey(): void
    {
        $this->expectException(LogicException::class);
        $this->expectExceptionMessage("Invalid config key access, the key 'map.01' contains digit only part.");
        Config::get(ConfigTest_MockOption::class, 'map.01');
    }

    public function test_get_notDigitKey(): void
    {
        // The key part that contains not only digits is valid
        Config::application([ConfigTest_Mock::class => ['1a' => 'a', 'a1' => ['b2' => 'b']]]);
        $this->assertSame('a', Config::get(ConfigTest_Mock::class, '1a'));
        $this->assertSame('b', Config::get(ConfigTest_Mock::class, 'a1.b2'));
        $this->assertTrue(Config::has(ConfigTest_Mock::class, 'a1.b2'));
    }

    public function test_validateKey_isCheckedEveryTimeForInvalidKey(): void
    {
        // The valid key is memorized, but the invalid key is checked (and rejected) every time
        $this->assertSame('mysql', Config::get(ConfigTest_Mock::class, 'driver'));
        $this->assertSame('mysql', Config::get(ConfigTest_Mock::class, 'driver'));
        foreach ([1, 2] as $i) {
            try {
                Config::get(ConfigTest_Mock::class, 'driver.0', false);
                $this->fail("Must not execute. ($i)");
            } catch (LogicException $e) {
                $this->assertSame("Invalid config key access, the key 'driver.0' contains digit only part.", $e->getMessage());
            }
        }
    }

    public function test_refer_digitKey(): void
    {
        $this->expectException(LogicException::class);
        $this->expectExceptionMessage("Invalid config key access, the key 'array.0' contains digit only part.");
        Config::refer(ConfigTest_Mock::class, 'array.0');
    }

    public function test_get_referrerFollowsTheChangeOfReferredSection(): void
    {
        $this->assertSame('refer_database', Config::get(ConfigTest_MockRefer::class, 'database'));

        Config::runtime([ConfigTest_Mock::class => ['database' => 'runtime_db']]);
        $this->assertSame('runtime_db', Config::get(ConfigTest_MockRefer::class, 'database'));

        Config::reset(ConfigTest_Mock::class, Layer::RUNTIME);
        $this->assertSame('refer_database', Config::get(ConfigTest_MockRefer::class, 'database'));

        Config::application([ConfigTest_Mock::class => ['database' => 'app_db']]);
        $this->assertSame('app_db', Config::get(ConfigTest_MockRefer::class, 'database'));
        $this->assertSame(['database' => 'app_db'], Config::get(ConfigTest_MockRefer::class));

        // The referrer itself can be overridden
        Config::runtime([ConfigTest_MockRefer::class => ['database' => 'own_db']]);
        $this->assertSame('own_db', Config::get(ConfigTest_MockRefer::class, 'database'));
    }

    public function test_get_valueIsNotSharedByReference(): void
    {
        // The returned array is a copy, so that modifying it does not affect the configuration
        $map      = Config::get(ConfigTest_MockOption::class, 'map');
        $map['a'] = 'modified';
        $this->assertSame('a', Config::get(ConfigTest_MockOption::class, 'map.a'));
    }

    public function test_reset_layerOfAllSections(): void
    {
        Config::framework([ConfigTest_Mock::class => ['driver' => 'fw'], ConfigTest_MockOption::class => ['map' => ['a' => 'fw']]]);
        Config::application([ConfigTest_Mock::class => ['host' => 'app']]);
        $this->assertSame('fw', Config::get(ConfigTest_Mock::class, 'driver'));
        $this->assertSame('fw', Config::get(ConfigTest_MockOption::class, 'map.a'));
        $this->assertSame('app', Config::get(ConfigTest_Mock::class, 'host'));

        // Reset the framework layer of all sections (the application layer is kept)
        Config::reset(null, Layer::FRAMEWORK);
        $this->assertSame('mysql', Config::get(ConfigTest_Mock::class, 'driver'));
        $this->assertSame('a', Config::get(ConfigTest_MockOption::class, 'map.a'));
        $this->assertSame('app', Config::get(ConfigTest_Mock::class, 'host'));
    }

    public function test_has_blankKeyAndSection(): void
    {
        $this->assertTrue(Config::has(ConfigTest_Mock::class, ''));
        $this->assertTrue(Config::has(ConfigTest_Mock::class, 'driver'));
        $this->assertFalse(Config::has(ConfigTest_Mock::class, 'driver.nothing'));
        $this->assertFalse(Config::has(ConfigTest_MockOption::class, 'map.nothing'));
        $this->assertTrue(Config::has(ConfigTest_MockOption::class, 'parent.map.a'));
        $this->assertTrue(Config::has(ConfigTest_MockRefer::class, 'database'));
    }

    public function test_instantiate_undefined(): void
    {
        $this->expectException(ConfigNotDefineException::class);
        $this->expectExceptionMessage("Unable to instantiate 'nothing' in ConfigTest_MockInstantiate. Undefined configure '" . ConfigTest_MockInstantiate::class . ".nothing'.");
        Config::instantiate(ConfigTest_MockInstantiate::class, 'nothing');
    }

    public function test_instantiate_notRequiredAndInstantiated(): void
    {
        $this->assertNull(Config::instantiate(ConfigTest_MockInstantiate::class, 'nothing', false));
        $this->assertSame('default', Config::instantiate(ConfigTest_MockInstantiate::class, 'nothing', false, ConfigTest_MockInstantiate::class)->value);

        // The instantiated object is returned as it is
        $instance = new ConfigTest_MockInstantiate('instance');
        Config::application([ConfigTest_MockInstantiate::class => ['instance' => $instance]]);
        $this->assertSame($instance, Config::instantiate(ConfigTest_MockInstantiate::class, 'instance'));
    }

    public function test_instantiate_callable(): void
    {
        $closure = fn($value = 'default') => "closure {$value}";
        Config::application([ConfigTest_MockInstantiate::class => [
            'closure'  => $closure,
            'callable' => [ConfigTest_MockInstantiate::class, 'build'],
            'string'   => 'strtoupper',
        ]]);

        // The callable definition is returned as it is
        $this->assertSame($closure, Config::instantiate(ConfigTest_MockInstantiate::class, 'closure', callable: true));
        $this->assertSame([ConfigTest_MockInstantiate::class, 'build'], Config::instantiate(ConfigTest_MockInstantiate::class, 'callable', callable: true));
        $this->assertSame('strtoupper', Config::instantiate(ConfigTest_MockInstantiate::class, 'string', callable: true));

        // The callable is not checked by the expect
        $this->assertSame($closure, Config::instantiate(ConfigTest_MockInstantiate::class, 'closure', callable: true, expect: ConfigTest_MockInstantiate::class));

        // The non callable definition is instantiated
        $this->assertSame('default', Config::instantiate(ConfigTest_MockInstantiate::class, 'mock_instantiate', callable: true)->value);

        // Without callable, the closure is evaluated as a factory
        $this->assertSame('closure default', Config::instantiate(ConfigTest_MockInstantiate::class, 'closure'));
    }

    public function test_instantiate_expect(): void
    {
        $this->assertSame('default', Config::instantiate(ConfigTest_MockInstantiate::class, 'mock_instantiate', expect: ConfigTest_MockInstantiate::class)->value);

        // The null (not required) is returned as it is without the check
        $this->assertNull(Config::instantiate(ConfigTest_MockInstantiate::class, 'nothing', false, expect: ConfigTest_MockInstantiate::class));

        $this->expectException(LogicException::class);
        $this->expectExceptionMessage("Invalid " . ConfigTest_MockInstantiate::class . ".mock_instantiate, the instance of stdClass is expected but " . ConfigTest_MockInstantiate::class . " given.");
        Config::instantiate(ConfigTest_MockInstantiate::class, 'mock_instantiate', expect: \stdClass::class);
    }

    public function test_instantiate_expectMultiple(): void
    {
        // Any of the expected classes is matched
        $this->assertSame('default', Config::instantiate(ConfigTest_MockInstantiate::class, 'mock_instantiate', expect: [\stdClass::class, ConfigTest_MockInstantiate::class])->value);
        $this->assertCount(2, Config::instantiateMap(ConfigTest_MockInstantiateList::class, 'map', expect: [\stdClass::class, ConfigTest_MockInstantiate::class]));

        // The empty array means no check
        $this->assertSame('default', Config::instantiate(ConfigTest_MockInstantiate::class, 'mock_instantiate', expect: [])->value);
        $this->assertCount(4, Config::instantiateList(ConfigTest_MockInstantiateList::class, 'list', expect: []));

        $this->expectException(LogicException::class);
        $this->expectExceptionMessage("Invalid " . ConfigTest_MockInstantiate::class . ".mock_instantiate, the instance of stdClass|ArrayObject is expected but " . ConfigTest_MockInstantiate::class . " given.");
        Config::instantiate(ConfigTest_MockInstantiate::class, 'mock_instantiate', expect: [\stdClass::class, \ArrayObject::class]);
    }

    public function test_instantiateList(): void
    {
        $list = Config::instantiateList(ConfigTest_MockInstantiateList::class, 'list');
        $this->assertSame([0, 1, 2, 3], array_keys($list));
        $this->assertSame('default', $list[0]->value);
        $this->assertSame('arg', $list[1]->value);
        $this->assertSame('map', $list[2]->value);
        $this->assertNull($list[3]); // the null element is kept

        // The keys of the map are renumbered
        $list = Config::instantiateList(ConfigTest_MockInstantiateList::class, 'map');
        $this->assertSame([0, 1], array_keys($list));
        $this->assertSame('a', $list[0]->value);
        $this->assertSame('b', $list[1]->value);

        // The not required undefined/blank configuration returns an empty array
        $this->assertSame([], Config::instantiateList(ConfigTest_MockInstantiateList::class, 'nothing'));
        $this->assertSame([], Config::instantiateList(ConfigTest_MockInstantiateList::class, 'blank'));

        // The expect check
        $this->assertCount(2, Config::instantiateList(ConfigTest_MockInstantiateList::class, 'map', expect: ConfigTest_MockInstantiate::class));
    }

    public function test_instantiateList_callable(): void
    {
        $list = Config::instantiateList(ConfigTest_MockInstantiateList::class, 'callables', callable: true, expect: ConfigTest_MockInstantiate::class);
        $this->assertInstanceOf(\Closure::class, $list[0]); // the callable is not checked by the expect
        $this->assertSame('strtoupper', $list[1]);
        $this->assertSame('default', $list[2]->value);

        // Without callable, the closure is evaluated as a factory
        $list = Config::instantiateList(ConfigTest_MockInstantiateList::class, 'closures', expect: ConfigTest_MockInstantiate::class);
        $this->assertSame('via closure', $list[0]->value);
    }

    public function test_instantiateList_required(): void
    {
        $this->expectException(ConfigNotDefineException::class);
        Config::instantiateList(ConfigTest_MockInstantiateList::class, 'blank', true);
    }

    public function test_instantiateList_nullElementWithExpect(): void
    {
        $this->expectException(LogicException::class);
        $this->expectExceptionMessage("Invalid " . ConfigTest_MockInstantiateList::class . ".list.3, the instance of " . ConfigTest_MockInstantiate::class . " is expected but null given.");
        Config::instantiateList(ConfigTest_MockInstantiateList::class, 'list', expect: ConfigTest_MockInstantiate::class);
    }

    public function test_instantiateList_unexpected(): void
    {
        $this->expectException(LogicException::class);
        $this->expectExceptionMessage("Invalid " . ConfigTest_MockInstantiateList::class . ".map.a, the instance of stdClass is expected but " . ConfigTest_MockInstantiate::class . " given.");
        Config::instantiateMap(ConfigTest_MockInstantiateList::class, 'map', expect: \stdClass::class);
    }

    public function test_instantiateList_notArray(): void
    {
        $this->expectException(LogicException::class);
        $this->expectExceptionMessage("Invalid " . ConfigTest_MockInstantiateList::class . ".not_array, the list/map of the instantiation definitions is expected but string given.");
        Config::instantiateList(ConfigTest_MockInstantiateList::class, 'not_array');
    }

    public function test_instantiateMap(): void
    {
        $map = Config::instantiateMap(ConfigTest_MockInstantiateList::class, 'map');
        $this->assertSame(['a', 'b'], array_keys($map));
        $this->assertSame('a', $map['a']->value);
        $this->assertSame('b', $map['b']->value);

        $map = Config::instantiateMap(ConfigTest_MockInstantiateList::class, 'list');
        $this->assertSame([0, 1, 2, 3], array_keys($map));
        $this->assertNull($map[3]);

        $this->assertSame([], Config::instantiateMap(ConfigTest_MockInstantiateList::class, 'nothing'));
    }

    public function test_has(): void
    {
        $this->assertTrue(Config::has(ConfigTest_Mock::class, 'driver'));
        $this->assertTrue(Config::has(ConfigTest_Mock::class, 'database'));
        $this->assertFalse(Config::has(ConfigTest_Mock::class, 'undefined'));
        $this->assertFalse(Config::has(ConfigTest_Mock::class, 'invalid'));
        $this->assertFalse(Config::has(ConfigTest_Mock::class, 'nothing'));

        Config::framework([
            ConfigTest_Mock::class => [
                'undefined' => 'defined',
            ],
        ]);

        $this->assertTrue(Config::has(ConfigTest_Mock::class, 'driver'));
        $this->assertTrue(Config::has(ConfigTest_Mock::class, 'database'));
        $this->assertTrue(Config::has(ConfigTest_Mock::class, 'undefined'));
        $this->assertFalse(Config::has(ConfigTest_Mock::class, 'invalid'));
        $this->assertFalse(Config::has(ConfigTest_Mock::class, 'nothing'));

        Config::application([
            ConfigTest_Mock::class => [
                'invalid' => 'not invalid',
            ],
        ]);

        $this->assertTrue(Config::has(ConfigTest_Mock::class, 'driver'));
        $this->assertTrue(Config::has(ConfigTest_Mock::class, 'database'));
        $this->assertTrue(Config::has(ConfigTest_Mock::class, 'undefined'));
        $this->assertTrue(Config::has(ConfigTest_Mock::class, 'invalid'));
        $this->assertFalse(Config::has(ConfigTest_Mock::class, 'nothing'));

        Config::runtime([
            ConfigTest_Mock::class => [
                'nothing' => 'something',
            ],
        ]);

        $this->assertTrue(Config::has(ConfigTest_Mock::class, 'driver'));
        $this->assertTrue(Config::has(ConfigTest_Mock::class, 'database'));
        $this->assertTrue(Config::has(ConfigTest_Mock::class, 'undefined'));
        $this->assertTrue(Config::has(ConfigTest_Mock::class, 'invalid'));
        $this->assertTrue(Config::has(ConfigTest_Mock::class, 'nothing'));
    }
}


// ========== Mocks ==========

class ConfigTest_Mock
{
    use Configurable;

    #[Override]
    public static function defaultConfig()
    {
        return [
            'driver'   => 'mysql',
            'host'     => 'localhost',
            'port'     => 3306,
            'database' => null,
            'user'     => null,
        ];
    }
}
class ConfigTest_MockOption
{
    use Configurable;

    #[Override]
    public static function defaultConfig()
    {
        return [
            'map'    => ['a' => 'a', 'b' => 'b'],
            'array'  => ['a', 'b'],
            'parent' => [
                'map'   => ['a' => 'a', 'b' => 'b'],
                'array' => ['a', 'b'],
            ],
        ];
    }
}
class ConfigTest_MockRefer
{
    use Configurable;

    #[Override]
    public static function defaultConfig()
    {
        return [
            'database' => Config::refer(ConfigTest_Mock::class, 'database', 'refer_database'),
        ];
    }
}
class ConfigTest_MockPromise
{
    use Configurable;

    #[Override]
    public static function defaultConfig()
    {
        return [
            'promise_not'   => \getenv('PROMISE_TEST') ?: 'default',
            'promise_once'  => Config::promise(fn() => \getenv('PROMISE_TEST') ?: 'default'),
            'promise_every' => Config::promise(fn() => \getenv('PROMISE_TEST') ?: 'default', false),
        ];
    }
}
class ConfigTest_MockPromiseReferrer
{
    use Configurable;

    #[Override]
    public static function defaultConfig()
    {
        return [
            'refer_promise_once'  => Config::refer(ConfigTest_MockPromise::class, 'promise_once'),
            'refer_promise_every' => Config::refer(ConfigTest_MockPromise::class, 'promise_every'),
        ];
    }
}

class ConfigTest_MockInstantiate
{
    use Configurable;

    #[Override]
    public static function defaultConfig()
    {
        return [
            'mock_instantiate'     => ConfigTest_MockInstantiate::class,
            'mock_instantiate_arg' => [ConfigTest_MockInstantiate::class, 'arg'],
            'mock_instantiate_map' => [ConfigTest_MockInstantiate::class, 'value' => 'map'],
        ];
    }

    public $value = null;

    public function __construct($value = 'default')
    {
        $this->value = $value;
    }

    public static function getInstance()
    {
        return new static('via getInstance()');
    }

    public static function build($value)
    {
        return new static($value . ' via build()');
    }
}

class ConfigTest_MockInstantiateList
{
    use Configurable;

    #[Override]
    public static function defaultConfig()
    {
        return [
            'list'      => [
                ConfigTest_MockInstantiate::class,
                [ConfigTest_MockInstantiate::class, 'arg'],
                [ConfigTest_MockInstantiate::class, 'value' => 'map'],
                null,
            ],
            'map'       => [
                'a' => [ConfigTest_MockInstantiate::class, 'a'],
                'b' => [ConfigTest_MockInstantiate::class, 'b'],
            ],
            'callables' => [
                fn() => new ConfigTest_MockInstantiate('via closure'),
                'strtoupper',
                ConfigTest_MockInstantiate::class,
            ],
            'closures'  => [fn() => new ConfigTest_MockInstantiate('via closure')],
            'blank'     => [],
            'not_array' => 'string',
        ];
    }
}

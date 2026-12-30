<?php

namespace admintests\admin\ngrest\base;

use admintests\AdminModelTestCase;
use admintests\data\models\PoolModel;
use luya\admin\models\Lang;
use luya\admin\models\TagRelation;
use luya\admin\models\User;
use luya\admin\ngrest\base\NgRestActiveQuery;
use luya\testsuite\fixtures\NgRestModelFixture;
use yii\db\Connection;
use yii\helpers\Json;

class NgRestActiveQueryTest extends AdminModelTestCase
{
    public function testJsonWhere()
    {
        new NgRestModelFixture([
            'modelClass' => User::class,
        ]);

        $query = new NgRestActiveQuery(User::class);
        $this->assertSame([
            '>=',
            'JSON_EXTRACT(jsonfield, "$.key")',
            'value'
        ], $query->jsonWhere('>=', 'jsonfield', 'key', 'value')->where);
    }

    public function testJsonArrayWhere()
    {
        new NgRestModelFixture([
            'modelClass' => User::class,
        ]);

        $query = new NgRestActiveQuery(User::class);
        [$operator, $column, $value] = $query->jsonArrayWhere('jsonfield', 'key', 'value')->where;
        $param = key($column->params);

        $this->assertSame(['>', 0], [$operator, $value]);
        $this->assertSame([$param => 'value'], $column->params);
        $this->assertSame('JSON_CONTAINS(JSON_EXTRACT(jsonfield, "$[*].key"), ' . $param . ')', $column->expression);
    }

    /**
     * @dataProvider emulatePrepareProvider
     */
    public function testJsonArrayWhereRows(bool $emulatePrepare)
    {
        $db = new Connection(['dsn' => DB_DSN, 'username' => DB_USER, 'password' => DB_PASS, 'charset' => 'utf8mb4', 'emulatePrepare' => $emulatePrepare]);
        $db->createCommand('CREATE TEMPORARY TABLE test_shelf (id INT PRIMARY KEY, books TEXT) CHARACTER SET utf8mb4')->execute();
        $db->createCommand('CREATE TEMPORARY TABLE test_room (id INT PRIMARY KEY, shelf_id INT, doors TEXT) CHARACTER SET utf8mb4')->execute();
        $db->createCommand()->batchInsert('test_shelf', ['id', 'books'], [
            [1, '[{"size":1,"title":"red"},{"size":2,"title":"Children\'s books"}]'],
            [2, '[{"size":2,"title":"red"}]'],
            [3, '[{"size":12,"title":"grün"}]'],
            [4, '[]'],
        ])->execute();
        $db->createCommand()->batchInsert('test_room', ['id', 'shelf_id', 'doors'], [
            [1, 1, '[{"size":1}]'],
            [2, 2, '[{"size":2}]'],
            [3, 3, '[{"size":2}]'],
        ])->execute();
        $shelves = fn () => (new NgRestActiveQuery(User::class))->select('id')->from('test_shelf')->orderBy('id');
        $ids = fn ($query) => array_map('intval', $query->column($db));

        // numbers
        $this->assertSame([1, 2], $ids($shelves()->jsonArrayWhere('books', 'size', 2)));
        $this->assertSame([1, 2], $ids($shelves()->jsonArrayWhere('books', 'size', '2')));
        $this->assertSame([3], $ids($shelves()->jsonArrayWhere('books', 'size', 12)));
        $this->assertSame([], $ids($shelves()->jsonArrayWhere('books', 'size', 5)));
        // words
        $this->assertSame([1, 2], $ids($shelves()->jsonArrayWhere('books', 'title', '"red"')));
        $this->assertSame([1], $ids($shelves()->jsonArrayWhere('books', 'title', Json::encode("Children's books"))));
        $this->assertSame([3], $ids($shelves()->jsonArrayWhere('books', 'title', Json::encode('grün'))));
        // two calls in one query
        $this->assertSame([1], $ids($shelves()->jsonArrayWhere('books', 'size', 1)->jsonArrayWhere('books', 'title', '"red"')));
        // a subquery, with a query class of its own as a model may have it
        $rooms = (new class (User::class) extends NgRestActiveQuery {
        })->select('shelf_id')->from('test_room')->jsonArrayWhere('doors', 'size', 2);
        $this->assertSame([2], $ids($shelves()->jsonArrayWhere('books', 'title', '"red"')->andWhere(['id' => $rooms])));
    }

    public function emulatePrepareProvider(): array
    {
        return ['emulated' => [true], 'native' => [false]];
    }

    public function testI18nWhere()
    {
        new NgRestModelFixture([
            'modelClass' => Lang::class,
        ]);

        $query = new NgRestActiveQuery(Lang::class);
        $this->assertSame([
            '=',
            'JSON_EXTRACT(key, "$.en")',
            'value'
        ], $query->i18nWhere('key', 'value')->where);
    }

    public function testJsonOrderBy()
    {
        new NgRestModelFixture([
            'modelClass' => Lang::class,
        ]);

        $query = new NgRestActiveQuery(Lang::class);
        $exp = $query->jsonOrderBy('attribute', 'key', 'asc')->orderBy;

        $this->assertSame('attribute->"$.key" asc', $exp[0]->expression);
    }

    public function testInPool()
    {
        new NgRestModelFixture([
            'modelClass' => User::class,
        ]);

        $query = new NgRestActiveQuery(User::class);

        $this->assertSame(null, $query->inPool()->where);

        $q = $query->inPool('notexisting');
        $this->assertInstanceOf(NgRestActiveQuery::class, $q);
    }

    public function testInPoolException()
    {
        new NgRestModelFixture([
            'modelClass' => User::class,
        ]);

        $query = new NgRestActiveQuery(User::class);

        $this->expectException("yii\base\InvalidConfigException");
        $query->inPool('notexisting', true);
    }

    public function testInPoolWhereCondition()
    {
        new NgRestModelFixture([
            'modelClass' => PoolModel::class,
        ]);

        $query = new NgRestActiveQuery(PoolModel::class);

        $this->assertSame(['field' => 'value'], $query->inPool('pool1')->where);
    }

    public function testFindByPrimaryKey()
    {
        new NgRestModelFixture([
            'modelClass' => User::class,
        ]);

        $query = new NgRestActiveQuery(User::class);
        $this->assertSame(['id' => 1], $query->byPrimaryKey(1)->where);

        $query = new NgRestActiveQuery(User::class);
        $this->assertSame(['id' => 1], $query->byPrimaryKey([1])->where);

        new NgRestModelFixture([
            'modelClass' => TagRelation::class,
            'primaryKey' => ['tag_id' => 'int(11)', 'table_name' => 'int(11)', 'pk_id' => 'int(11)', 'PRIMARY KEY (tag_id, table_name, pk_id)'],
        ]);

        $query = new NgRestActiveQuery(TagRelation::class);
        $this->assertSame(['tag_id' => 1, 'table_name' => 'name', 'pk_id' => 3], $query->byPrimaryKey("1,name,3")->where);

        $query = new NgRestActiveQuery(TagRelation::class);
        $this->assertSame(['tag_id' => 1, 'table_name' => 'name', 'pk_id' => 3], $query->byPrimaryKey([1,'name',3])->where);
    }

    public function testFailingFindByPrimaryKey()
    {
        new NgRestModelFixture([
            'modelClass' => User::class,
        ]);
        $query = new NgRestActiveQuery(User::class);
        $this->expectException("yii\db\Exception");
        $this->assertSame(['and', ['id' => '1'], ['id' => '1']], $query->byPrimaryKey("1,2")->where);
        $this->assertSame(['and', ['id' => '1'], ['id' => '1']], $query->byPrimaryKey([1,2])->where);
    }
}

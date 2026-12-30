<?php

namespace admintests\admin\models;

use admintests\AdminModelTestCase;
use luya\admin\behaviors\LogBehavior;
use luya\admin\models\NgrestLog;
use luya\admin\models\Tag;
use luya\admin\models\User;
use luya\testsuite\scopes\PermissionScope;
use m261230_100000_ngrest_log_login_fields;
use m261230_100100_sign_out_users;
use yii\db\ActiveRecord;
use yii\db\AfterSaveEvent;
use yii\db\Connection;
use yii\db\Query;
use yii\helpers\Json;

class OwnUser extends User
{
    public const LOGIN_FIELDS = ['email'];

    public static function tableName()
    {
        return '{{admin_user}}';
    }

    public static function ngRestApiEndpoint()
    {
        return 'api-shop-person';
    }
}

/**
 * Has a table of its own, but nobody thought of the API.
 */
class OtherUser extends User
{
    public const LOGIN_FIELDS = ['email'];

    public static function tableName()
    {
        return '{{%shop_user}}';
    }
}

class SameTable extends ActiveRecord
{
    public static function tableName()
    {
        return '{{admin_user}}';
    }
}

class NgrestLogTest extends AdminModelTestCase
{
    private function account(): array
    {
        return array_fill_keys(User::LOGIN_FIELDS, 'secret "}, \\') + ['login_2fa_enabled' => 1];
    }

    private function insertLog(int $id, $json, $diff = null, $table = '{{%admin_user}}', string $api = 'api-admin-user')
    {
        $this->app->db->createCommand()->insert('admin_ngrest_log', [
            'id' => $id, 'user_id' => 1, 'timestamp_create' => 1, 'table_name' => $table, 'api' => $api, 'attributes_json' => $json, 'attributes_diff_json' => $diff,
        ])->execute();
    }

    private function stored(): array
    {
        return (new Query())->select(['attributes_json', 'attributes_diff_json', 'id'])->from('admin_ngrest_log')->indexBy('id')->orderBy('id')->all($this->app->db);
    }

    public function testTheChangeLogNeverTakesLoginFields()
    {
        PermissionScope::run($this->app, function (PermissionScope $scope) {
            $this->createAdminTagFixture();
            $user = new User(['id' => 5, 'firstname' => 'Ada', 'lastname' => 'L', 'email' => 'ada@example.com'] + $this->account());
            $user->insert(false);
            $user->firstname = 'Eve';
            $user->login_2fa_secret = 'new secret';
            $user->update(false);
            $user->changePassword('Another-secret-1');
            $user->trigger(User::EVENT_AFTER_DELETE);

            $logs = $this->stored();
            $this->assertCount(4, $logs);
            foreach ($logs as $log) {
                foreach (User::LOGIN_FIELDS as $field) {
                    $this->assertStringNotContainsString("\"$field\":", $log['attributes_json'] . $log['attributes_diff_json']);
                }
                $this->assertStringContainsString('"login_2fa_enabled":', $log['attributes_json']);
            }
            $this->assertSame('{"firstname":"Ada"}', array_values($logs)[1]['attributes_diff_json']);

            // a field of the same name in another table is none of our business
            $tag = new Tag(['name' => 'password']);
            $tag->insert(false);
            $this->assertStringContainsString('"name":"password"', NgrestLog::find()->select('attributes_json')->orderBy(['id' => SORT_DESC])->scalar());
        });
    }

    public function testTheChangeLogKnowsOwnUserClassesAndOtherSpellings()
    {
        PermissionScope::run($this->app, function (PermissionScope $scope) {
            // more login fields and another spelling, and a class which only shares the table
            $values = ['id' => 5, 'firstname' => 'Ada', 'lastname' => 'L', 'email' => 'ada@example.com'] + $this->account();
            foreach ([new OwnUser($values), new SameTable($values)] as $model) {
                $model->attachBehavior('LogBehavior', LogBehavior::class);
                $model->trigger(ActiveRecord::EVENT_AFTER_INSERT);
                $model->trigger(ActiveRecord::EVENT_AFTER_UPDATE, new AfterSaveEvent(['changedAttributes' => $this->account() + ['email' => 'x', 'lastname' => 'Old']]));
            }

            $logs = array_values($this->stored());
            $this->assertCount(4, $logs);
            foreach ($logs as $log) {
                foreach (User::LOGIN_FIELDS as $field) {
                    $this->assertStringNotContainsString("\"$field\":", $log['attributes_json'] . $log['attributes_diff_json']);
                }
                $this->assertStringContainsString('"firstname":"Ada"', $log['attributes_json']);
            }
            $this->assertStringNotContainsString('"email":', $logs[0]['attributes_json']);
            $this->assertSame('{"login_2fa_enabled":1,"lastname":"Old"}', $logs[1]['attributes_diff_json']);
            $this->assertSame('{"login_2fa_enabled":1,"email":"x","lastname":"Old"}', $logs[3]['attributes_diff_json']);
            $this->assertArrayNotHasKey('email', (new OwnUser())->fields());
            $this->assertArrayNotHasKey('password', (new OwnUser())->fields());
        });
    }

    public function testRemoveLoginFieldsFromStoredEntries()
    {
        $this->createAdminNgRestLogFixture();
        $settings = Json::encode(['password' => 'a setting']);
        $keep = ['id' => 1, 'firstname' => 'Zoë "/" password', 'settings' => $settings, 'api_last_activity' => null];
        $all = Json::encode($keep + $this->account());

        $this->insertLog(1, $all, Json::encode($this->account()));
        $this->insertLog(2, Json::encode($this->account() + $keep), '[]', 'admin_user');
        $this->insertLog(3, Json::encode(['id' => 1, 'password' => null, 'firstname' => 'Ada', 'auth_token' => 123, 'lastname' => 'x']), null, null);
        // no table name, as the oldest entries
        $this->insertLog(4, $all, null, null, 'api-admin-apiuser');
        // other spellings of the table, whatever the API
        $this->insertLog(5, $all, null, '{{admin_user}}', 'api-shop-person');
        $this->insertLog(6, $all, null, '`admin_user`', 'api-shop-person');
        // somebody else's entries, even if the API is the one of the accounts
        foreach (['{{%visitor}}', '{{%admin_user_group}}', '{{%my_admin_user}}'] as $key => $table) {
            $this->insertLog(7 + $key, $all, $all, $table);
        }
        $this->insertLog(10, $all, $all, null, 'api-shop-visitor');

        $this->assertSame([6, []], NgrestLog::removeLoginFields());
        $logs = $this->stored();
        $this->assertCount(10, $logs);
        $kept = Json::encode($keep + ['login_2fa_enabled' => 1]);
        $this->assertSame([$kept, '{"login_2fa_enabled":1}'], [$logs[1]['attributes_json'], $logs[1]['attributes_diff_json']]);
        $this->assertSame([['login_2fa_enabled' => 1] + $keep, '[]'], [Json::decode($logs[2]['attributes_json']), $logs[2]['attributes_diff_json']]);
        $this->assertSame(['{"id":1,"firstname":"Ada","lastname":"x"}', null], [$logs[3]['attributes_json'], $logs[3]['attributes_diff_json']]);
        $this->assertSame([$kept, $kept, $kept], [$logs[4]['attributes_json'], $logs[5]['attributes_json'], $logs[6]['attributes_json']]);
        foreach ([7, 8, 9, 10] as $id) {
            $this->assertSame([$all, $all], [$logs[$id]['attributes_json'], $logs[$id]['attributes_diff_json']]);
        }

        $this->assertSame([0, []], NgrestLog::removeLoginFields());
        $this->assertSame($logs, $this->stored());
    }

    /**
     * Only fields of the account itself are removed, all other values keep their type.
     */
    public function testRemoveLoginFieldsReadsJson()
    {
        $this->createAdminNgRestLogFixture();
        $values = [
            '{"id": 1, "password": "x", "firstname": "Ada"}' => '{"id": 1,"firstname": "Ada"}',
            "\n{\"password\" :\"x\" , \"id\":1}\n" => '{"id":1}',
            '{"pass\u0077ord":"x","id":1}' => '{"id":1}',
            '{"password":{"a":[1,{"b":"}"}]},"id":1}' => '{"id":1}',
            '{"id":1,"password":"x","settings":{"password":"mine","list":[],"map":{}}}' => '{"id":1,"settings":{"password":"mine","list":[],"map":{}}}',
            // no value is written anew, whatever PHP makes of it
            '{"big":12345678901234567890,"n":1.0,"e":1.50e3,"b":true,"z":null,"password":null,"t":"Zoë \u00eb \ud83d\ude00 😀 / \/ \"x\""}' => '{"big":12345678901234567890,"n":1.0,"e":1.50e3,"b":true,"z":null,"t":"Zoë \u00eb \ud83d\ude00 😀 / \/ \"x\""}',
            '{"password":"x"}' => '{}',
            // nothing to remove, not a single character changes
            '{"id": 1, "Password": "a label", "password_hint": "y"}' => '{"id": 1, "Password": "a label", "password_hint": "y"}',
            '[]' => '[]',
            // long and deep, the limits of the search are far away
            ($long = '{"list":[' . str_repeat('{"a":"\\"}"},', 5000) . '1],"deep":' . str_repeat('[', 500) . str_repeat(']', 500)) . ',"password":"' . str_repeat('\\"', 30000) . '"}' => "$long}",
        ];
        foreach (array_keys($values) as $key => $value) {
            $this->insertLog($key + 1, $value, $value);
        }

        $this->assertSame([8, []], NgrestLog::removeLoginFields());
        $this->assertSame(array_values($values), array_column($this->stored(), 'attributes_json'));
        $this->assertSame(array_values($values), array_column($this->stored(), 'attributes_diff_json'));
    }

    public function testRemoveLoginFieldsLeavesWhatIsNotReadable()
    {
        $this->createAdminNgRestLogFixture();
        $this->insertLog(1, '{"id":1,"password":"x","auth_tok');
        $this->insertLog(2, '{"id":2,"password":"x"}', '{"password":"x');
        $this->insertLog(3, '{"id":3,"password":"x"}');

        $this->assertSame([2, ['1 attributes_json', '2 attributes_diff_json']], NgrestLog::removeLoginFields());
        $logs = $this->stored();
        $this->assertSame(['{"id":1,"password":"x","auth_tok', '{"id":2}', '{"id":3}'], array_column($logs, 'attributes_json'));
        $this->assertSame('{"password":"x', $logs[2]['attributes_diff_json']);
    }

    /**
     * One entry the database does not take back must not stop an update.
     */
    public function testRemoveLoginFieldsGoesOnAfterARefusedWrite()
    {
        $this->createAdminNgRestLogFixture();
        foreach (range(1, 9) as $id) {
            $this->insertLog($id, '{"id":1,"password":"x"}', '{"auth_token":"x"}');
        }
        $this->app->db->pdo->exec("CREATE TRIGGER refuse BEFORE UPDATE ON admin_ngrest_log WHEN OLD.id IN (4, 9) BEGIN SELECT RAISE(ABORT, 'refused'); END");

        $left = ['4 attributes_json, attributes_diff_json (database error 23000)', '9 attributes_json, attributes_diff_json (database error 23000)'];
        $this->assertSame([7, $left], NgrestLog::removeLoginFields());
        $logs = $this->stored();
        $this->assertSame([4, 9], array_keys(array_filter($logs, fn ($log) => $log['attributes_json'] === '{"id":1,"password":"x"}')));
        $this->assertSame([0, $left], NgrestLog::removeLoginFields());
        $this->assertSame($logs, $this->stored());
    }

    /**
     * Old tables of MySQL do not take an emoji, but they can hold an escaped one next to other characters.
     */
    public function testRemoveLoginFieldsInAnOldCharacterSet()
    {
        $db = new Connection(['dsn' => DB_DSN, 'username' => DB_USER, 'password' => DB_PASS, 'charset' => 'utf8mb4', 'tablePrefix' => 'old_']);
        $db->createCommand('CREATE TEMPORARY TABLE {{%admin_ngrest_log}} (id INT PRIMARY KEY, api VARCHAR(80), table_name VARCHAR(80), attributes_json TEXT, attributes_diff_json TEXT) CHARACTER SET utf8')->execute();
        $mixed = '"firstname":"Zoë","lastname":"\ud83d\ude00 \u00eb"}';
        $rows = [
            [1, "{\"password\":\"x\",$mixed", null, 'old_admin_user'],
            [2, "{ $mixed", "{\"auth_token\":\"x\",$mixed", '{{%admin_user}}'],
            [3, "{\"Password\" : 1.0, $mixed", "{ $mixed", 'admin_user'],
            [4, "{\"password\":\"x\",$mixed", null, 'old_visitor'],
        ];
        $db->createCommand()->batchInsert('{{%admin_ngrest_log}}', ['id', 'attributes_json', 'attributes_diff_json', 'table_name'], $rows)->execute();

        $this->assertSame([2, []], NgrestLog::removeLoginFields($db));
        $rows[0][1] = $rows[1][2] = "{{$mixed}";
        $stored = fn () => (new Query())->select(['id', 'attributes_json', 'attributes_diff_json', 'table_name'])->from('{{%admin_ngrest_log}}')->orderBy('id')->createCommand($db)->queryAll(\PDO::FETCH_NUM);
        $this->assertEquals($rows, $stored());
        $this->assertSame([0, []], NgrestLog::removeLoginFields($db));
        $this->assertEquals($rows, $stored());
    }

    /**
     * An entry changed by somebody else after it was read is read again, a deleted one stays away.
     */
    public function testRemoveLoginFieldsKeepsAWriteInBetween()
    {
        $this->createAdminNgRestLogFixture();
        foreach ([1, 2, 3] as $id) {
            $this->insertLog($id, '{"firstname":"Ada","password":"x"}');
        }
        $write = function () use (&$write) {
            $this->app->db->off(Connection::EVENT_BEGIN_TRANSACTION, $write);
            $this->app->db->createCommand()->update('admin_ngrest_log', ['attributes_json' => '{"firstname":"ada","password":"y"}'], ['id' => 1])->execute();
            $this->app->db->createCommand()->delete('admin_ngrest_log', ['id' => 2])->execute();
        };
        $this->app->db->on(Connection::EVENT_BEGIN_TRANSACTION, $write);

        $this->assertSame([2, []], NgrestLog::removeLoginFields());
        $this->assertSame(['{"firstname":"ada"}', '{"firstname":"Ada"}'], array_column($this->stored(), 'attributes_json'));
    }

    /**
     * Two runs at the same time on a SQLite file: none may stop, every entry is cleaned once.
     */
    public function testRemoveLoginFieldsTwiceAtTheSameTime()
    {
        $file = tempnam(sys_get_temp_dir(), 'log');
        $first = new Connection(['dsn' => "sqlite:$file"]);
        $second = new Connection(['dsn' => "sqlite:$file"]);
        // long enough to see that it waits, short enough for a test
        $second->attributes = [\PDO::ATTR_TIMEOUT => 1];
        $first->createCommand()->createTable('admin_ngrest_log', ['id' => 'pk', 'api' => 'string', 'table_name' => 'string', 'attributes_json' => 'text', 'attributes_diff_json' => 'text'])->execute();
        $first->createCommand()->insert('admin_ngrest_log', ['id' => 1, 'table_name' => 'admin_user', 'attributes_json' => '{"id":1,"password":"x"}'])->execute();

        // the second one is about to write while the first one holds the database
        $second->on(Connection::EVENT_BEGIN_TRANSACTION, function () use ($first) {
            if (!$first->getTransaction()) {
                $first->beginTransaction();
                $first->createCommand()->update('admin_ngrest_log', ['api' => 'x'])->execute();
            }
        });
        $start = microtime(true);
        [$changed, $left] = NgrestLog::removeLoginFields($second);
        $this->assertGreaterThan(0.9, microtime(true) - $start, 'It has to wait for the first one.');
        // which never ends here
        $this->assertSame([0, 1], [$changed, count($left)]);
        $this->assertStringStartsWith('1 attributes_json (', $left[0]);
        $first->getTransaction()->rollBack();
        $second->off(Connection::EVENT_BEGIN_TRANSACTION);

        $this->assertSame([[1, []], [0, []]], [NgrestLog::removeLoginFields($second), NgrestLog::removeLoginFields($first)]);
        unlink($file);
    }

    /**
     * Fields of an own class count for its table, or for its API where the table is missing. All other entries keep them.
     */
    public function testRemoveLoginFieldsOfAnOwnUserClass()
    {
        $this->createAdminNgRestLogFixture();
        $all = '{"id":1,"email":"x","password":"x"}';
        $entries = [['{{%admin_user}}', 'api-admin-user'], [null, 'api-admin-user'], [null, 'api-shop-person'], ['{{%shop_user}}', 'api-admin-user'], ['`shop_user`', 'x'], ['{{%shop_group}}', 'api-shop-person']];
        $insert = function () use ($entries, $all) {
            $this->app->db->createCommand()->delete('admin_ngrest_log')->execute();
            foreach ($entries as $key => [$table, $api]) {
                $this->insertLog($key + 1, $all, $all, $table, $api);
            }
        };
        $noPassword = '{"id":1,"email":"x"}';
        $none = '{"id":1}';

        foreach ([
            User::class => [2, [$noPassword, $noPassword, $all, $all, $all, $all]],
            // the same table as the admin, an API of its own
            OwnUser::class => [2, [$none, $all, $none, $all, $all, $all]],
            // a table of its own, the inherited API belongs to the accounts of the admin
            OtherUser::class => [2, [$all, $all, $all, $none, $none, $all]],
        ] as $class => [$changed, $expected]) {
            $insert();
            $this->assertSame([$changed, []], NgrestLog::removeLoginFields(null, $class));
            $this->assertSame([$expected, $expected], [array_column($this->stored(), 'attributes_json'), array_column($this->stored(), 'attributes_diff_json')], $class);
        }
    }

    public function testRemoveLoginFieldsFromManyEntriesAndAfterAStop()
    {
        $this->createAdminNgRestLogFixture();
        $escaped = Json::encode(['id' => 1, 'password' => str_repeat('\\"', 16000), 'firstname' => 'Ada']);
        for ($id = 1; $id <= 250; $id++) {
            // as after a stop: the first ones are done
            $this->insertLog($id, $id <= 120 ? '{"id":1}' : ($id === 200 ? $escaped : '{"id":1,"password":"x"}'));
        }

        $this->assertSame([130, []], NgrestLog::removeLoginFields());
        $this->assertSame(['{"id":1}', '{"id":1,"firstname":"Ada"}'], array_values(array_unique(array_column($this->stored(), 'attributes_json'))));
        $this->assertSame([0, []], NgrestLog::removeLoginFields());
    }

    public function testMigrations()
    {
        $this->createAdminNgRestLogFixture();
        $this->insertLog(1, '{"id":1,"password":"x"}');
        $this->insertLog(2, '{"id":2,"password":"x');
        $token = ['password_verification_token' => 'x', 'password_verification_token_timestamp' => time() + 900, 'login_2fa_enabled' => 1, 'login_2fa_secret' => 'x', 'password' => 'x'];
        $this->createAdminUserFixture([
            ['id' => 1, 'is_deleted' => 0, 'is_api_user' => 0, 'auth_token' => 'person'] + $token,
            ['id' => 2, 'is_deleted' => 0, 'is_api_user' => 1, 'auth_token' => 'machine'] + $token,
        ]);
        $this->createAdminUserLoginFixture([
            ['id' => 1, 'user_id' => 1, 'timestamp_create' => 1, 'auth_token' => 'person', 'ip' => '127.0.0.1', 'is_destroyed' => 0],
        ]);
        $this->createAdminUserOnlineFixture([['id' => 1, 'user_id' => 1, 'last_timestamp' => time(), 'invoken_route' => 'x']]);
        $this->app->getModule('admin')->logoutOnUserIpChange = false;
        $this->assertNotNull(User::findIdentity(1));

        // the migration works on its own connection, whatever the application uses
        $db = $this->app->db;
        $this->app->set('db', ['class' => Connection::class, 'dsn' => 'sqlite::memory:']);
        $this->createAdminNgRestLogFixture([1 => ['id' => 1, 'user_id' => 1, 'timestamp_create' => 1, 'api' => 'api-admin-user', 'attributes_json' => '{"password":"x"}']]);

        ob_start();
        foreach ([m261230_100000_ngrest_log_login_fields::class, m261230_100100_sign_out_users::class] as $class) {
            require_once dirname(__DIR__, 3) . "/src/migrations/$class.php";
            $migration = new $class(['db' => $db]);
            $this->assertNotFalse($migration->up());
            $this->assertNotFalse($migration->down());
        }
        $output = ob_get_clean();
        $other = $this->stored()[1]['attributes_json'];
        $this->app->set('db', $db);

        $this->assertSame('{"id":1}', $this->stored()[1]['attributes_json']);
        $this->assertSame('{"password":"x"}', $other);
        // one old entry does not stop the update, and its content is not shown
        $this->assertStringContainsString('entry 2 attributes_json', $output);
        $this->assertStringNotContainsString('"password"', $output);
        $this->assertNull(User::findIdentity(1));
        $this->assertNull(User::findIdentityByAccessToken('person'));
        $this->assertSame('2', (string) User::findIdentityByAccessToken('machine')->id);
        foreach (User::find()->all() as $user) {
            $this->assertNull($user->password_verification_token);
            $this->assertNull($user->password_verification_token_timestamp);
            $this->assertTrue($user->hasTwoFactorAuth());
            $this->assertSame('x', $user->password);
        }
        $this->assertSame(0, (int) (new Query())->from('admin_user_online')->count('*', $this->app->db));
    }
}

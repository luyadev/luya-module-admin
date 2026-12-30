<?php

namespace admintests\admin\apis;

use admintests\AdminModelTestCase;
use luya\admin\apis\ApiUserController;
use luya\admin\apis\StorageController;
use luya\admin\apis\UserController;
use luya\admin\models\Property;
use luya\admin\models\Scheduler;
use luya\admin\models\SearchData;
use luya\admin\models\StorageFile;
use luya\admin\models\StorageFolder;
use luya\admin\models\TagRelation;
use luya\admin\models\User;
use luya\admin\models\UserDevice;
use luya\admin\models\UserLogin;
use luya\admin\models\UserRequest;
use luya\admin\ngrest\base\Api;
use luya\admin\tests\data\properties\MyTestProperty;
use luya\cms\admin\apis\AdminController;
use luya\cms\models\Log;
use luya\testsuite\fixtures\ActiveRecordFixture;
use luya\testsuite\fixtures\NgRestModelFixture;
use luya\testsuite\scopes\PermissionScope;
use ReflectionMethod;
use yii\base\InvalidCallException;
use yii\caching\ArrayCache;
use yii\db\Query;
use yii\helpers\Inflector;
use yii\helpers\Json;
use yii\helpers\StringHelper;
use yii\web\BadRequestHttpException;
use yii\web\ForbiddenHttpException;
use yii\web\NotFoundHttpException;

/**
 * Walks through all actions of all standard APIs and asks for everything an account is related to.
 * No answer may contain a field someone could sign in with, whoever asks and whatever they are allowed to do.
 */
class AccountSecretsTest extends AdminModelTestCase
{
    private const SECRETS = [
        'password', 'password_salt', 'auth_token', 'auth_key', 'cookie_token', 'secure_token', 'email_verification_token',
        'password_verification_token', 'password_verification_token_timestamp', 'login_2fa_secret', 'login_2fa_backup_key',
    ];

    private const EXPAND = 'user,user.userLogins,user.devices,user.groups,userLogins,userLogins.user,devices,groups,groups.users,users,ngrestLogs,ngrestLogs.user,'
        . 'lastloginTimestamp,file,file.user,images,images.file,images.file.user,images.file.user.userLogins,tinyCropImage.file.user,tags,tagRelations,createUser,updateUser';

    private const BODY = [
        'id' => 2, 'title' => '1', 'firstname' => 'Ada', 'lastname' => 'Made-up', 'email' => 'new@example.test', 'password' => 'secret-of-Password-1', 'name' => 'Made-up new', 'type' => 1, 'mute' => 1, 'tagId' => 2, 'fileId' => 2, 'imageId' => 2,
        'ids' => [2], 'name_original' => 'Made-up.png', 'oldpass' => 'old', 'newpass' => 'Made-up-1', 'newpassrepeat' => 'Made-up-1', 'newpasswd' => 'Made-up-1', 'folderId' => 2, 'deviceId' => 1, 'data' => ['id' => 2, 'toggle_open' => 1],
        // what is required to create a record
        'identifier' => 'new', 'value' => 'x', 'var_name' => 'new', 'class_name' => MyTestProperty::class, 'config' => '{}', 'build_token' => 'x', 'attributes_json' => '{}', 'short_code' => 'xx', 'message' => 'x',
        'machine_id' => 2, 'queue_id' => 2, 'queue_log_id' => 2, 'file_id' => 2, 'user_id' => 2, 'timestamp' => 1, 'timestamp_create' => 1, 'push_timestamp' => 1, 'expiration_time' => 1, 'time' => 1,
    ];

    /** Everything has to answer with content. Except these: the only exception or HTTP status allowed, or null for an empty answer, and the reason. */
    private const NO_CONTENT = [
        '.*/(delete|options|unlock|truncate)' => [null, 'answers without content'],
        '.*/(toggle-notification|change-password) fields' => [null, 'has none of these fields'],
        '.*/active-button' => [null, 'no standard API has a button'],
        '.*/active-selection' => [NotFoundHttpException::class, 'no standard API has a button for selected rows'],
        '.*/relation-call' => [InvalidCallException::class, 'no standard API has a relation'],
        'api-admin-(?!user|apiuser)\w+/filter.*' => [InvalidCallException::class, 'only accounts have a filter'],
        'api-admin-(?!group)\w+/permissions' => [null, 'only groups have permissions'],
        'api-admin-user/disable-twofa' => [null, 'answers without content'],
        'api-admin-common/(data-modules|scheduler-log|scheduler-delete|get-filemanager-folder-state)' => [null, 'no website module, no planned task and no open folder here'],
        'api-admin-common/scheduler-add' => [ForbiddenHttpException::class, 'no field of these models can be planned'],
        'api-admin-common/reload-button-call' => [NotFoundHttpException::class, 'no button is configured'],
        'api-admin-storage/(filemanager-move-files|filemanager-update-caption|file-replace)' => [null, 'answers without content'],
        'api-admin-storage/(images-upload|files-upload)' => [422, 'needs an uploaded file'],
        'api-admin-user/(register-twofa|change-email)' => [422, 'refuses the made-up code'],
        'api-admin-tag/active-window-callback DeleteTagsActiveWindow remove' => [422, 'refuses the wrong name'],
        'api-admin-storage/file-crop' => [\InvalidArgumentException::class, 'needs an uploaded picture'],
        'api-admin-remote/.*' => [ForbiddenHttpException::class, 'needs the remote token, describes the installation'],
        'api-admin-proxy/.*' => [ForbiddenHttpException::class, 'needs a registered machine, whole tables are copied to it on purpose'],
    ];

    /** Where the account of somebody else goes out. Every other API gives one with the locked record in its services. */
    private const WITH_ACCOUNT = [
        'api-admin-user' => 'index,list,view,create,update,search,filter,export,services,session-update,active-window-render UserHistorySummaryActiveWindow,active-window-render ApiRequestInsightActiveWindow',
        'api-admin-apiuser' => 'index,list,view,update,search,filter,export,services,active-window-render UserHistorySummaryActiveWindow,active-window-render ApiRequestInsightActiveWindow',
        'api-admin-group' => 'index,list,me,search,services',
        'api-admin-ngrestlog' => 'index,list,search,services',
        'api-admin-storageimage' => 'index,list,view,update,search,services',
        'api-admin-storage' => 'data-files,file,file-info,file-update,image,image-filter,images-info',
        'api-admin-common' => 'last-logins',
        'api-admin-menu' => 'dashboard,items',
        'api-admin-search' => 'index',
        'api-admin-timestamp' => 'index',
        'api-admin-tag' => 'services',
        'api-admin-config' => 'services',
        'api-cms-admin' => 'dashboard-log',
    ];

    /**
     * In its own process, as it includes many view files.
     *
     * @runInSeparateProcess
     * @dataProvider provideWho
     */
    public function testNoAnswerContainsLoginFields(int $isApiUser)
    {
        $leaks = $wrong = $withAccount = $used = [];

        PermissionScope::run($this->app, function (PermissionScope $scope) use (&$leaks, &$wrong, &$withAccount, &$used) {
            $app = $scope->getApp();
            $module = $app->getModule('admin');
            $module->apiUserAllowActionsWithoutPermissions = true;
            // as the bootstrap does it, the search asks the APIs
            $module->controllerMap = $module->apis;
            $app->set('cache', ArrayCache::class);
            $this->prepare($scope);
            // the menu remembers what the first one who asks may see
            $scope->loginUser();

            foreach ($module->apis + ['api-cms-admin' => AdminController::class] as $api => $class) {
                $controller = new $class($api, $module);
                $id = $api === 'api-admin-apiuser' ? 3 : 2;
                foreach ($this->callsOf($controller, $id) as $call => [$action, $query, $body]) {
                    $transaction = $app->db->beginTransaction();
                    if ($controller instanceof Api) {
                        $app->db->createCommand()->update('admin_user_online', ['lock_table' => $controller->model->tableName()], ['user_id' => 2])->execute();
                    }
                    $app->session->remove('tempNgRestFileKey');
                    $app->request->setQueryParams($query + ['expand' => self::EXPAND]);
                    $app->request->setBodyParams($body + self::BODY);

                    $app->response->statusCode = 200;
                    $message = '';
                    try {
                        $answer = $scope->runControllerAction(new $class($api, $module), $action, $this->paramsOf($controller, $action, $id), $this->verbOf($module, $api, $action));
                        $outcome = $answer ? 'content' : null;
                        $answer = Json::encode($answer);
                        if ($key = $app->session->get('tempNgRestFileKey')) {
                            $answer .= $app->cache->get(['download', $key]) ?: 'the file is missing';
                            $this->assertStringNotContainsString('the file is missing', $answer);
                        }
                        $outcome = in_array($answer, ['[]', '{}', 'null', 'false'], true) ? null : $outcome;
                        if ($app->response->statusCode >= 400) {
                            [$outcome, $message] = [$app->response->statusCode, $answer];
                        }
                        if (preg_match('~Ada|Eve~', $answer)) {
                            $withAccount[] = $call;
                        }
                        // stored json is part of the answer as a string, its quotes are escaped there
                        preg_match_all('~\\\\*"(' . implode('|', self::SECRETS) . ')\\\\*":~', $answer, $names);
                        preg_match_all('~secret-of-(\w+)~', $answer, $values);
                        if ($found = array_unique(array_merge($names[1], $values[1]))) {
                            $leaks[] = "$call: " . implode(', ', $found);
                        }
                    } catch (\Exception $e) {
                        $outcome = get_class($e);
                        $message = $e->getMessage();
                    }
                    $transaction->rollBack();

                    $expected = 'content';
                    foreach (self::NO_CONTENT as $pattern => [$other]) {
                        if (preg_match("~^$pattern$~", $call) || preg_match("~^$pattern$~", str_replace(' fields', '', $call))) {
                            $expected = $other;
                            $used[$pattern] = true;
                        }
                    }
                    if ($outcome !== $expected) {
                        $wrong[$call] = [$outcome, $message];
                    }
                }
            }
        }, function (PermissionScope $config) use ($isApiUser) {
            $config->userFixtureData = ['is_api_user' => $isApiUser, 'password' => password_hash('oldsecret-of-password_salt', PASSWORD_BCRYPT, ['cost' => 4])] + $this->account('John');
        });
        $this->assertSame([], $wrong);
        $this->assertSame(array_keys(self::NO_CONTENT), array_keys(array_intersect_key(self::NO_CONTENT, $used)));
        $expected = [];
        foreach (self::WITH_ACCOUNT as $api => $actions) {
            foreach (explode(',', $actions) as $action) {
                $expected[] = "$api/$action";
                // also where only some fields are asked for, an ID alone proves nothing
                if (strpos($action, 'active-window') === false) {
                    $expected[] = "$api/$action fields";
                }
            }
        }
        $this->assertSame([], array_values(array_diff($expected, $withAccount)), 'These have to give the account of somebody else, otherwise the walk proves nothing.');
        // the only place for a token: the window of an API user where it is created and read
        $this->assertSame(['api-admin-apiuser/active-window-render ApiOverviewActiveWindow: auth_token'], $leaks);
    }

    /**
     * What is not in the list of exports can not be asked for either.
     *
     * @dataProvider provideWho
     */
    public function testExportRefusesLoginFields(int $isApiUser)
    {
        $refused = 0;
        PermissionScope::run($this->app, function (PermissionScope $scope) use ($isApiUser, &$refused) {
            [$api, $class] = $isApiUser ? ['api-admin-apiuser', ApiUserController::class] : ['api-admin-user', UserController::class];
            $scope->createAndAllowApi($api);
            foreach (User::LOGIN_FIELDS as $field) {
                $scope->getApp()->request->setBodyParams(['type' => 'csv', 'attributes' => [['value' => $field]]]);
                try {
                    $scope->runControllerAction(new $class($api, $scope->getApp()->getModule('admin')), 'export');
                } catch (BadRequestHttpException $e) {
                    $refused++;
                }
            }
        });
        $this->assertSame(count(User::LOGIN_FIELDS), $refused);
    }

    public function provideWho()
    {
        return ['person' => [0], 'api user' => [1]];
    }

    /**
     * All calls of an API with their query and body: each action as it is and with the login fields asked for, each window, each callback of a window, each export.
     */
    private function callsOf($controller, int $id): array
    {
        $calls = [];
        $name = $controller->id;
        foreach ($this->actionsOf($controller) as $action) {
            if (in_array($action, ['active-window-render', 'active-window-callback'])) {
                continue;
            }
            $body = [];
            if ($action === 'export') {
                $body['type'] = 'csv';
                $attributes = array_keys($controller->model->ngRestExport()) ?: $controller->model->attributes();
                $body['attributes'] = array_map(fn ($attribute) => ['value' => $attribute], $attributes);
            }
            $calls["$name/$action"] = [$action, [], $body];
            $calls["$name/$action fields"] = [$action, ['fields' => implode(',', self::SECRETS) . ',id,firstname,attributes_json'], $body];
        }

        foreach ($controller instanceof Api ? $controller->model->getNgRestConfig()->getPointer('aw', []) : [] as $hash => $window) {
            $class = $window['objectConfig']['class'];
            $label = StringHelper::basename($class);
            $calls["$name/active-window-render $label"] = ['active-window-render', [], ['activeWindowHash' => $hash, 'itemId' => [$id]]];
            foreach (preg_grep('/^callback[A-Z]/', get_class_methods($class)) as $method) {
                $this->app->session->set($hash, $id);
                $callback = Inflector::camel2id(substr($method, 8));
                $calls["$name/active-window-callback $label $callback"] = ['active-window-callback', ['activeWindowHash' => $hash, 'activeWindowCallback' => $callback], []];
            }
        }

        return $calls;
    }

    private function verbOf($module, string $api, string $action): string
    {
        $verbs = ['create' => 'POST', 'update' => 'PUT', 'delete' => 'DELETE', 'options' => 'OPTIONS'];
        foreach ($module->apiRules[$api] ?? [] as $patterns) {
            foreach ($patterns as $pattern => $route) {
                $verbs[$route] = strtok($pattern, ' ');
            }
        }

        return $verbs[$action] ?? 'GET';
    }

    private function actionsOf($controller): array
    {
        if ($controller instanceof AdminController) {
            return ['dashboard-log'];
        }

        $actions = array_keys($controller->actions());
        foreach (get_class_methods($controller) as $method) {
            if (preg_match('/^action([A-Z]\w*)$/', $method, $name)) {
                $actions[] = Inflector::camel2id($name[1]);
            }
        }

        return array_unique($actions);
    }

    private function paramsOf($controller, string $action, int $id): array
    {
        $values = [
            'id' => $id, 'query' => $action === 'filter' ? null : 'Made-up', 'filterName' => 'Removed', 'tableName' => 'admin_storage_file', 'nodeId' => $this->app->adminmenu->getItems()[0]['module']['id'], 'folderId' => 2, 'token' => 'token', 'key' => 'key',
            'tagId' => 1, 'pkId' => 1, 'pk' => 2, 'model' => User::class, 'target' => 'firstname', 'jobId' => 1, 'arrayIndex' => 0, 'modelClass' => base64_encode(User::class), 'hash' => 'x', 'index' => 0,
        ];
        $params = [];
        $method = 'action' . Inflector::id2camel($action);
        if (method_exists($controller, $method)) {
            foreach ((new ReflectionMethod($controller, $method))->getParameters() as $param) {
                $params[$param->getName()] = $values[$param->getName()] ?? ($param->isOptional() ? $param->getDefaultValue() : 1);
            }
        } else {
            $params['id'] = $id;
        }

        return $params;
    }

    private function account(string $firstname): array
    {
        $row = ['firstname' => $firstname, 'lastname' => 'Made-up', 'title' => 1, 'settings' => '{"luyadminlanguage":"en"}', 'login_2fa_enabled' => 1, 'login_attempt' => 0];
        foreach (self::SECRETS as $name) {
            $row[$name] = $name === 'password_verification_token_timestamp' ? 1 : "secret-of-$name";
        }
        unset($row['auth_key']);

        return $row;
    }

    /**
     * All permissions, and another account with everything that refers to it.
     */
    private function prepare(PermissionScope $scope)
    {
        $db = $scope->getApp()->db;
        $module = $scope->getApp()->getModule('admin');
        $authId = 0;

        foreach ($module->apis as $name => $apiClass) {
            $scope->addPermissionApi(++$authId, $name);
            $scope->assignGroupAuth(1, $authId);
            $modelClass = get_class_vars($apiClass)['modelClass'] ?? null;
            if ($modelClass) {
                new NgRestModelFixture(['modelClass' => $modelClass]);
                $tables[] = $modelClass::tableName();
            }
        }
        foreach ([UserLogin::class, UserDevice::class, UserRequest::class, TagRelation::class, SearchData::class, Property::class, Scheduler::class, Log::class] as $modelClass) {
            new ActiveRecordFixture(['modelClass' => $modelClass]);
        }
        foreach ([StorageFile::class, StorageFolder::class] as $modelClass) {
            new NgRestModelFixture(['modelClass' => $modelClass]);
        }
        foreach ([StorageController::PERMISSION_ROUTE, 'cmsadmin/default/index'] as $route) {
            $scope->addPermissionRoute(++$authId, $route);
            $scope->assignGroupAuth(1, $authId);
        }

        $rows = [
            'admin_user' => ['id' => 2, 'email' => 'ada@example.test', 'is_deleted' => 0, 'is_api_user' => 0] + $this->account('Ada'),
            'admin_user_group' => ['id' => 2, 'user_id' => 2, 'group_id' => 1],
            'admin_user_login' => ['user_id' => 2, 'timestamp_create' => 1, 'auth_token' => 'secret-of-auth_token', 'ip' => '', 'is_destroyed' => 0],
            'admin_user_device' => ['id' => 2, 'user_id' => 2, 'auth_key' => 'secret-of-auth_key', 'user_agent' => 'x', 'user_agent_checksum' => 'x'],
            'admin_user_request' => ['user_id' => 2, 'request_url' => 'x', 'timestamp' => 1, 'response_time' => 1],
            'admin_user_online' => ['user_id' => 2, 'last_timestamp' => time(), 'invoken_route' => 'x', 'lock_table' => 'any', 'lock_pk' => 1],
            'admin_storage_file' => ['id' => 2, 'name_original' => 'Made-up.png', 'name_new' => 'a', 'name_new_compound' => 'a.png', 'mime_type' => 'image/png', 'extension' => 'png', 'hash_file' => 'x', 'hash_name' => 'x', 'folder_id' => 2, 'is_deleted' => 0, 'is_hidden' => 0, 'file_size' => 1, 'upload_user_id' => 2, 'caption' => '{}'],
            'admin_storage_image' => ['id' => 2, 'file_id' => 2, 'filter_id' => 0],
            'admin_property' => ['id' => 2, 'class_name' => MyTestProperty::class, 'module_name' => 'Made-up', 'is_deleted' => 0],
            'admin_storage_folder' => ['id' => 2, 'name' => 'Made-up', 'parent_id' => 0, 'is_deleted' => 0],
            'admin_tag' => ['id' => 1, 'name' => 'Made-up'],
            'admin_tag_relation' => ['tag_id' => 1, 'pk_id' => 2, 'table_name' => 'admin_storage_file'],
            'cms_log' => ['user_id' => 2, 'timestamp' => 1, 'is_insertion' => 1, 'is_update' => 0, 'is_deletion' => 0, 'table_name' => 'x', 'row_id' => 1],
        ];
        foreach ($rows as $table => $row) {
            $db->createCommand()->insert($table, $row)->execute();
        }
        // an API user, and removed accounts for the filter
        foreach ([3 => [0, 1, 'Eve'], 4 => [1, 0, 'Ada'], 5 => [1, 1, 'Eve']] as $id => [$isDeleted, $isApiUser, $name]) {
            $db->createCommand()->insert('admin_user', ['id' => $id, 'email' => "$id@example.test", 'is_deleted' => $isDeleted, 'is_api_user' => $isApiUser, 'auth_token' => "secret-of-auth_token-$id"] + $this->account($name))->execute();
        }
        foreach (array_unique($tables) as $table) {
            if (!(new Query())->from($table)->where(['id' => 2])->exists($db)) {
                $row = ['id' => 2];
                foreach ($db->getTableSchema($table)->columns as $name => $column) {
                    $row += [$name => $column->phpType === 'string' ? (strpos($name, 'json') ? '{}' : 'Made-up') : 0];
                }
                $db->createCommand()->insert($table, $row)->execute();
            }
        }
        // the signed in person has an open login and more too, it is loaded together with the account
        foreach (['admin_user_login' => [], 'admin_user_online' => ['lock_table' => ''], 'admin_user_device' => ['id' => 1, 'auth_key' => 'secret-of-auth_key-1']] as $table => $row) {
            $db->createCommand()->insert($table, ['user_id' => 1] + $row + $rows[$table])->execute();
        }
        $db->createCommand()->insert('admin_user_request', ['user_id' => 3] + $rows['admin_user_request'])->execute();
        $db->createCommand()->update('admin_group', ['name' => 'Made-up', 'is_deleted' => 0])->execute();
        $db->createCommand()->createTable('admin_queue', ['id' => 'pk'])->execute();

        // written by the change log itself
        $ada = User::findOne(2);
        $ada->login_2fa_secret = 'secret-of-login_2fa_secret-new';
        $ada->update(false, ['login_2fa_secret']);
        $db->createCommand()->update('admin_ngrest_log', ['user_id' => 2])->execute();
    }
}

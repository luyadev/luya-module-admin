<?php

namespace admintests\admin\ngrest\base;

use admintests\AdminModelTestCase;
use luya\admin\apis\SearchController;
use luya\admin\base\Module;
use luya\admin\base\RestActiveController;
use luya\admin\buttons\DuplicateActiveButton;
use luya\admin\components\AdminMenu;
use luya\admin\components\AdminMenuBuilder;
use luya\admin\components\Auth;
use luya\admin\models\Group;
use luya\admin\models\SearchData;
use luya\admin\models\UserAuthNotification;
use luya\admin\ngrest\base\ActiveWindow;
use luya\admin\ngrest\base\Api;
use luya\admin\ngrest\base\Controller;
use luya\admin\ngrest\base\NgRestModel;
use luya\admin\selections\DeleteActiveSelection;
use luya\testsuite\fixtures\NgRestModelFixture;
use luya\testsuite\scopes\PermissionScope;
use yii\base\InvalidCallException;
use yii\web\ForbiddenHttpException;

/**
 * Which account may use the actions of an NgRest api, and which items the api refuses with checkAccess().
 */
class ApiPermissionTest extends AdminModelTestCase
{
    public function getConfigArray()
    {
        $config = parent::getConfigArray();
        $config['modules']['permission'] = ['class' => PermissionModule::class];
        return $config;
    }

    private function runScope(array $permissions, callable $fn, $apiClass = PermissionItemApi::class)
    {
        PermissionScope::run($this->app, function (PermissionScope $scope) use ($permissions, $fn, $apiClass) {
            new NgRestModelFixture(['modelClass' => PermissionItem::class, 'fixtureData' => [
                1 => ['id' => 1, 'name' => 'one'],
                2 => ['id' => 2, 'name' => 'two'],
            ]]);
            new NgRestModelFixture(['modelClass' => UserAuthNotification::class]);
            $scope->createAndAllowApi('api-test-item', ...$permissions);
            $fn($scope, new $apiClass('api-test-item', $this->app->getModule('admin')));
        }, function (PermissionScope $scope) {
            $scope->userFixtureData = ['is_api_user' => 0];
        });
    }

    private function assertThrows($exception, callable $fn)
    {
        try {
            $fn();
        } catch (\Exception $e) {
            $this->assertInstanceOf($exception, $e, $e->getMessage());
            return;
        }
        $this->fail("The action must be refused with {$exception}.");
    }

    private function selection(PermissionScope $scope, Api $api, $index, array $ids)
    {
        $this->app->request->setBodyParams(['ids' => $ids]);
        return $scope->runControllerAction($api, 'active-selection', ['index' => $index], 'POST');
    }

    private function window(PermissionScope $scope, Api $api, $class, $id)
    {
        $this->app->request->setBodyParams(['itemId' => [$id], 'activeWindowHash' => sha1($class)]);
        return $scope->runControllerAction($api, 'active-window-render', [], 'POST');
    }

    private function windowCallback(PermissionScope $scope, Api $api, $class)
    {
        $params = ['activeWindowHash' => sha1($class), 'activeWindowCallback' => 'hello'];
        $this->app->request->setQueryParams($params);
        return $scope->runControllerAction($api, 'active-window-callback', $params, 'POST');
    }

    public function testListActionsAskTheApi()
    {
        $this->runScope([], function (PermissionScope $scope, RefusingItemApi $api) {
            $api->refusedAction = 'list';
            $relation = ['arrayIndex' => 0, 'id' => 1, 'modelClass' => base64_encode(PermissionItem::class)];
            foreach (['services' => [], 'search' => ['query' => 'one'], 'filter' => ['filterName' => 'all'], 'export' => [], 'relation-call' => $relation] as $action => $params) {
                $this->assertThrows(ForbiddenHttpException::class, fn () => $scope->runControllerAction($api, $action, $params));
            }

            $api->refusedAction = null;
            $this->assertCount(1, $scope->runControllerAction($api, 'search', ['query' => 'one']));
            $this->assertCount(2, $scope->runControllerAction($api, 'filter', ['filterName' => 'all']));
            $this->assertCount(2, $scope->runControllerAction($api, 'relation-call', $relation));
        }, RefusingItemApi::class);
    }

    public function testGlobalSearchChecksListAccess()
    {
        $this->runScope([], function (PermissionScope $scope) {
            new NgRestModelFixture(['modelClass' => SearchData::class]);
            $this->app->set('auth', ['class' => Auth::class]);
            $this->app->set('adminmenu', ['class' => AdminMenu::class]);
            $admin = $this->app->getModule('admin');
            $scope->loginUser();
            $search = fn () => $scope->runControllerAction(new SearchController('api-admin-search', $admin), 'index', ['query' => 'one']);

            $admin->controllerMap['api-test-item'] = PermissionItemApi::class;
            $this->assertSame(['one'], array_column($search()[0]['data'], 'name'));
            $admin->controllerMap['api-test-item'] = ['class' => RefusingItemApi::class, 'refusedAction' => 'list'];
            $this->assertSame([], $search());
        });
    }

    public function testDeleteSelectionChecksEveryRowBeforeDeleting()
    {
        $this->runScope([false, false, true], function (PermissionScope $scope, Api $api) {
            $this->assertThrows(ForbiddenHttpException::class, fn () => $scope->runControllerAction($api, 'delete', ['id' => 2], 'DELETE'));
            $this->assertThrows(ForbiddenHttpException::class, fn () => $this->selection($scope, $api, 1, [1, 2]));
            $this->assertEquals(2, PermissionItem::find()->count());
            $this->assertTrue($this->selection($scope, $api, 1, [1])['success']);
            $this->assertEquals([2], PermissionItem::find()->select('id')->column());
        }, DeleteRefusingItemApi::class);
    }

    public function testRelationCallOnlyForTheOwnModel()
    {
        $this->runScope([], function (PermissionScope $scope, Api $api) {
            foreach ([base64_encode(PermissionItem::class) => 1, base64_encode(\stdClass::class) => 0] as $modelClass => $arrayIndex) {
                $this->assertThrows(InvalidCallException::class, fn () => $scope->runControllerAction($api, 'relation-call', ['arrayIndex' => $arrayIndex, 'id' => 1, 'modelClass' => $modelClass]));
            }
        });
    }

    public function testItemActionsAskTheApi()
    {
        $this->runScope([], function (PermissionScope $scope, RefusingItemApi $api) {
            $button = ['hash' => sha1(PermissionButton::class)];
            $this->assertTrue($scope->runControllerAction($api, 'active-button', $button + ['id' => 2])['success']);
            $this->assertSame('content', $this->window($scope, $api, PermissionWindow::class, 2)['content']);
            $this->assertSame('hello 2', $this->windowCallback($scope, $api, PermissionWindow::class));
            $this->assertTrue($this->selection($scope, $api, 0, [2])['success']);

            $this->assertThrows(ForbiddenHttpException::class, fn () => $scope->runControllerAction($api, 'active-button', $button + ['id' => 1]));
            $this->assertThrows(ForbiddenHttpException::class, fn () => $this->window($scope, $api, PermissionWindow::class, 1));
            $this->app->session->set(sha1(PermissionWindow::class), '1');
            $this->assertThrows(ForbiddenHttpException::class, fn () => $this->windowCallback($scope, $api, PermissionWindow::class));
            $this->assertThrows(ForbiddenHttpException::class, fn () => $this->selection($scope, $api, 0, [2, 1]));
        }, RefusingItemApi::class);
    }

    public function testViewPermissionForSelections()
    {
        $this->runScope([false, false, false], function (PermissionScope $scope, Api $api) {
            $this->assertThrows(ForbiddenHttpException::class, fn () => $this->selection($scope, $api, 0, [2]));
            $this->assertThrows(ForbiddenHttpException::class, fn () => $this->selection($scope, $api, 1, [2]));
            $this->assertTrue($this->selection($scope, $api, 2, [2])['success']);
        });
    }

    public function testUpdatePermissionIsNotEnoughToDelete()
    {
        $this->runScope([false, true, false], function (PermissionScope $scope, Api $api) {
            $this->assertTrue($this->selection($scope, $api, 0, [2])['success']);
            $this->assertThrows(ForbiddenHttpException::class, fn () => $this->selection($scope, $api, 1, [2]));
            $this->assertThrows(ForbiddenHttpException::class, fn () => $this->window($scope, $api, DeletePermissionWindow::class, 2));
            $this->app->session->set(sha1(DeletePermissionWindow::class), '2');
            $this->assertThrows(ForbiddenHttpException::class, fn () => $this->windowCallback($scope, $api, DeletePermissionWindow::class));
            $this->assertThrows(ForbiddenHttpException::class, fn () => $scope->runControllerAction($api, 'active-button', ['hash' => sha1(DeletePermissionButton::class), 'id' => 2]));
            $this->assertEquals(2, PermissionItem::find()->count());
        });
    }

    /**
     * A refused request signs the user out in the admin UI, so nobody may see a selection which would be refused.
     */
    public function testSelectionsAreOnlyDisplayedWithPermission()
    {
        foreach ([[[false, false, false], [2]], [[false, true, false], [0, 2]], [[false, true, true], [0, 1, 2]]] as [$permissions, $expected]) {
            $this->runScope($permissions, function (PermissionScope $scope) use ($expected) {
                $scope->createAndAllowApi('api-admin-group'); // target of the relation
                $this->app->set('auth', ['class' => Auth::class]);
                $this->app->set('adminmenu', ['class' => AdminMenu::class]);
                $html = $scope->runControllerAction(new PermissionItemController('item', $this->app->getModule('permission')), 'index');
                preg_match_all('/sendActiveSelection\((\d)\)/', $html, $matches);
                $this->assertEquals($expected, $matches[1]);
            });
        }
    }

    public function testCustomControlsRequireUpdateAndTheirConfiguredLevel()
    {
        foreach ([[false, true], [true, false], [true, true]] as [$update, $delete]) {
            $this->runScope([false, $update, $delete], function (PermissionScope $scope) use ($update, $delete) {
                $scope->createAndAllowApi('api-admin-group');
                $this->app->set('auth', ['class' => Auth::class]);
                $this->app->set('adminmenu', ['class' => AdminMenu::class]);
                $html = $scope->runControllerAction(new PermissionItemController('item', $this->app->getModule('permission')), 'index');
                $this->assertSame($delete, str_contains($html, 'sendActiveSelection(1)'));
                $this->assertSame($update, str_contains($html, sha1(PermissionWindow::class)));
                $this->assertSame($update, str_contains($html, sha1(PermissionButton::class)));
                $this->assertSame($update && $delete, str_contains($html, sha1(DeletePermissionWindow::class)));
                $this->assertSame($update && $delete, str_contains($html, sha1(DeletePermissionButton::class)));
            });
        }
    }

    public function testTruncateAsksTheApi()
    {
        $this->runScope([], function (PermissionScope $scope, RefusingItemApi $api) {
            $api->truncateAction = true;
            $api->refusedAction = 'truncate';
            $this->assertThrows(ForbiddenHttpException::class, fn () => $scope->runControllerAction($api, 'truncate'));
            $this->assertEquals(2, PermissionItem::find()->count());
        }, RefusingItemApi::class);
    }

    public function testStandardActionsOfActiveControllers()
    {
        $this->runScope([false, false, false], function (PermissionScope $scope, RestActiveController $api) {
            $this->assertCount(2, $scope->runControllerAction($api, 'index'));
            $this->assertSame('one', $scope->runControllerAction($api, 'view', ['id' => 1])['name']);
            $this->assertSame('custom', $scope->runControllerAction($api, 'custom'));
            $this->assertThrows(ForbiddenHttpException::class, fn () => $scope->runControllerAction($api, 'create', [], 'POST'));
            $this->assertThrows(ForbiddenHttpException::class, fn () => $scope->runControllerAction($api, 'update', ['id' => 1], 'PUT'));
            $this->assertThrows(ForbiddenHttpException::class, fn () => $scope->runControllerAction($api, 'delete', ['id' => 1], 'DELETE'));

            $scope->denyApi('api-test-item');
            $this->app->set('auth', ['class' => Auth::class]);
            $this->assertThrows(ForbiddenHttpException::class, fn () => $scope->runControllerAction($api, 'index'));

            // an api which is not part of the permission system stays open for signed in users
            $scope->removeApi('api-test-item');
            $this->app->set('auth', ['class' => Auth::class]);
            $this->assertCount(2, $scope->runControllerAction($api, 'index'));
        }, UndeclaredItemApi::class);
    }
}

class PermissionItem extends NgRestModel
{
    public static function ngRestApiEndpoint()
    {
        return 'api-test-item';
    }

    public static function tableName()
    {
        return 'permission_item';
    }

    public function rules()
    {
        return [[['name'], 'string']];
    }

    public function ngRestAttributeTypes()
    {
        return ['name' => 'text'];
    }

    public function ngRestScopes()
    {
        return [[['list', 'create', 'update'], ['name']]];
    }

    public function ngRestFilters()
    {
        return ['all' => self::ngRestFind()];
    }

    public function ngRestRelations()
    {
        return [
            ['label' => 'Items', 'targetModel' => self::class, 'dataProvider' => self::find()],
            ['label' => 'Groups', 'targetModel' => Group::class, 'dataProvider' => Group::find()],
        ];
    }

    public function ngRestActiveSelections()
    {
        return [
            ['label' => 'Default', 'action' => fn () => true],
            ['class' => DeleteActiveSelection::class],
            ['label' => 'Viewer', 'permissionLevel' => Auth::CAN_VIEW, 'action' => fn () => true],
        ];
    }

    public function ngRestActiveButtons()
    {
        return [
            ['class' => PermissionButton::class],
            ['class' => DeletePermissionButton::class, 'permissionLevel' => Auth::CAN_DELETE],
        ];
    }

    public function ngRestActiveWindows()
    {
        return [
            ['class' => PermissionWindow::class],
            ['class' => DeletePermissionWindow::class, 'permissionLevel' => Auth::CAN_DELETE],
        ];
    }
}

class PermissionModule extends Module
{
    public function getMenu()
    {
        return (new AdminMenuBuilder($this))->node('Test', 'star')->group('Test')->itemApi('Items', 'permission/item/index', 'star', 'api-test-item');
    }
}

class PermissionItemController extends Controller
{
    public $modelClass = PermissionItem::class;
}

class PermissionButton extends DuplicateActiveButton
{
    public function handle(NgRestModel $model)
    {
        return $this->sendSuccess('done');
    }
}

class DeletePermissionButton extends PermissionButton
{
}

class PermissionWindow extends ActiveWindow
{
    public $module = '@admin';

    public function index()
    {
        return 'content';
    }

    public function callbackHello()
    {
        return 'hello ' . $this->getItemId();
    }
}

class DeletePermissionWindow extends PermissionWindow
{
}

class PermissionItemApi extends Api
{
    public $modelClass = PermissionItem::class;
}

class RefusingItemApi extends PermissionItemApi
{
    public $refusedAction;

    public function checkAccess($action, $model = null, $params = [])
    {
        if ($action === $this->refusedAction || ($action === 'update' && $model->id === 1)) {
            throw new ForbiddenHttpException();
        }
    }
}

class DeleteRefusingItemApi extends PermissionItemApi
{
    public function checkAccess($action, $model = null, $params = [])
    {
        if ($action === 'delete' && $model->id === 2) {
            throw new ForbiddenHttpException();
        }
    }
}

class UndeclaredItemApi extends RestActiveController
{
    public $modelClass = PermissionItem::class;

    public function actionCustom()
    {
        return 'custom';
    }
}

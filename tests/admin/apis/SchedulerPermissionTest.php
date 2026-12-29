<?php

namespace luya\admin\tests\admin\apis;

use admintests\AdminModelTestCase;
use luya\admin\apis\CommonController;
use luya\admin\apis\TagController;
use luya\admin\base\Module;
use luya\admin\models\Config;
use luya\admin\models\Scheduler;
use luya\admin\models\Tag;
use luya\admin\models\TagRelation;
use luya\admin\models\User;
use luya\testsuite\fixtures\ActiveRecordFixture;
use luya\testsuite\fixtures\NgRestModelFixture;
use luya\testsuite\scopes\PermissionScope;
use yii\web\ForbiddenHttpException;

/**
 * The scheduler must not change anything the user could not change with the update api.
 */
class SchedulerPermissionTest extends AdminModelTestCase
{
    public function getConfigArray()
    {
        $config = parent::getConfigArray();
        $config['modules']['schedule'] = ['class' => ScheduleModule::class];
        return $config;
    }

    private function runScope(callable $fn)
    {
        PermissionScope::run($this->app, function (PermissionScope $scope) use ($fn) {
            $this->createAdminQueueTable();
            $this->createAdminQueueLogFixture();
            new NgRestModelFixture(['modelClass' => Config::class]);
            new NgRestModelFixture(['modelClass' => Tag::class, 'fixtureData' => [
                1 => ['id' => 1, 'name' => 'before'],
            ]]);
            new ActiveRecordFixture(['modelClass' => Scheduler::class, 'fixtureData' => [
                1 => ['id' => 1, 'model_class' => Tag::class, 'primary_key' => '1', 'target_attribute_name' => 'name', 'new_attribute_value' => 'after', 'schedule_timestamp' => time() + 3600, 'is_done' => 0],
            ]]);
            $fn($scope, new CommonController('api-admin-common', $this->app->getModule('admin')));
        }, function (PermissionScope $scope) {
            $scope->userFixtureData = ['is_api_user' => 0];
        });
    }

    private function add(PermissionScope $scope, CommonController $ctrl, $class, $attribute, $value = 'after')
    {
        $this->app->request->setBodyParams([
            'model_class' => $class,
            'primary_key' => '1',
            'target_attribute_name' => $attribute,
            'new_attribute_value' => $value,
            'schedule_timestamp' => time() + 3600,
        ]);
        return $scope->runControllerAction($ctrl, 'scheduler-add', [], 'POST');
    }

    private function assertForbidden(callable $fn)
    {
        try {
            $fn();
        } catch (ForbiddenHttpException $e) {
            $this->addToAssertionCount(1);
            return;
        }
        $this->fail('The action must be forbidden.');
    }

    public function testUpdatePermissionIsEnough()
    {
        $this->runScope(function (PermissionScope $scope, CommonController $ctrl) {
            $scope->createAndAllowApi('api-admin-tag', false, true, false);

            $this->assertArrayHasKey('id', $this->add($scope, $ctrl, Tag::class, 'name'));
            $log = ['model' => Tag::class, 'pk' => 1, 'target' => 'name'];
            $this->assertCount(2, $scope->runControllerAction($ctrl, 'scheduler-log', $log));
            $this->assertSame(1, $scope->runControllerAction($ctrl, 'scheduler-delete', ['id' => 1], 'DELETE'));
        });
    }

    public function testViewPermissionIsNotEnough()
    {
        $this->runScope(function (PermissionScope $scope, CommonController $ctrl) {
            $scope->createAndAllowApi('api-admin-tag', false, false, false);

            $this->assertForbidden(fn () => $this->add($scope, $ctrl, Tag::class, 'name'));
            $this->assertForbidden(fn () => $scope->runControllerAction($ctrl, 'scheduler-log', ['model' => Tag::class, 'pk' => 1, 'target' => 'name']));
            $this->assertForbidden(fn () => $scope->runControllerAction($ctrl, 'scheduler-delete', ['id' => 1], 'DELETE'));
            $this->assertEquals(1, Scheduler::find()->count());
        });
    }

    public function testOnlyAttributesOfTheUpdateApi()
    {
        $this->runScope(function (PermissionScope $scope, CommonController $ctrl) {
            $scope->createAndAllowApi('api-admin-user');

            $this->assertArrayHasKey('id', $this->add($scope, $ctrl, User::class, 'firstname'));
            $this->assertForbidden(fn () => $this->add($scope, $ctrl, User::class, 'password'));
        });
    }

    public function testItemRefusedByTheApi()
    {
        $this->runScope(function (PermissionScope $scope, CommonController $ctrl) {
            $scope->createAndAllowApi('api-admin-tag');
            $this->app->getModule('admin')->controllerMap['api-admin-tag'] = RefusingTagController::class;

            $this->assertForbidden(fn () => $this->add($scope, $ctrl, Tag::class, 'name'));
        });
    }

    public function testOtherClassesNeedAModule()
    {
        $this->runScope(function (PermissionScope $scope, CommonController $ctrl) {
            $this->assertArrayHasKey('id', $this->add($scope, $ctrl, TagRelation::class, 'allowed'));
            $this->assertForbidden(fn () => $this->add($scope, $ctrl, TagRelation::class, 'other'));
            $this->assertForbidden(fn () => $this->add($scope, $ctrl, Scheduler::class, 'is_done', 1));
            $this->assertForbidden(fn () => $this->add($scope, $ctrl, 'NotExisting', 'allowed'));
            $this->assertForbidden(fn () => $this->add($scope, $ctrl, [], 'allowed'));
        });
    }
}

class ScheduleModule extends Module
{
    public function canSchedule($class, $attribute, $primaryKey)
    {
        return $class === TagRelation::class && $attribute === 'allowed' && $primaryKey === '1';
    }
}

class RefusingTagController extends TagController
{
    public function checkAccess($action, $model = null, $params = [])
    {
        if ($action === 'update' && $model->id === 1) {
            throw new ForbiddenHttpException();
        }
    }
}

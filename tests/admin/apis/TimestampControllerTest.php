<?php

namespace luya\admin\tests\admin\apis;

use admintests\AdminModelTestCase;
use luya\admin\apis\TagController;
use luya\admin\apis\TimestampController;
use luya\admin\models\Tag;
use luya\testsuite\scopes\PermissionScope;

class TimestampControllerTest extends AdminModelTestCase
{
    public function testIndexAction()
    {
        PermissionScope::run($this->app, function (PermissionScope $scope) {
            $this->createAdminUserOnlineFixture([
                'user1' => [
                    'id' => 1,
                    'user_id' => 1,
                ]
            ]);
            $ctrl = new TimestampController('timestamp', $scope->getApp()->getModule('admin'));
            $scope->loginUser();
            $response = $scope->runControllerAction($ctrl, 'index');

            $this->assertArrayHasKey('notifications', $response);
            $this->assertArrayHasKey('lastKeyStroke', $response);
            $this->assertArrayHasKey('idleSeconds', $response);
            $this->assertArrayHasKey('idlePercentage', $response);
            $this->assertArrayHasKey('idleStrokeDashoffset', $response);
            $this->assertArrayHasKey('useronline', $response);
            $this->assertArrayHasKey('forceReload', $response);
            $this->assertArrayHasKey('locked', $response);
        }, function (PermissionScope $config) {
            $config->userFixtureData = ['is_api_user' => 0];
        });
    }

    public function testOnlineUsersAndLocksOnlyTellWhoItIs()
    {
        PermissionScope::run($this->app, function (PermissionScope $scope) {
            $this->createAdminTagFixture();
            $this->createAdminTagRelationFixture();
            $scope->getApp()->db->createCommand()->insert('admin_user', ['id' => 2, 'firstname' => 'Ada', 'lastname' => 'Example', 'email' => 'ada@example.com', 'is_deleted' => 0, 'is_api_user' => 0, 'password' => 'x'])->execute();
            foreach ([1, 2] as $id) {
                $scope->getApp()->db->createCommand()->insert('admin_user_online', ['user_id' => $id, 'last_timestamp' => time(), 'invoken_route' => 'x', 'lock_table' => $id == 2 ? Tag::tableName() : '', 'lock_pk' => '1'])->execute();
            }
            $scope->createAndAllowApi('api-admin-tag');
            $scope->loginUser();

            $response = $scope->runControllerAction(new TimestampController('timestamp', $scope->getApp()->getModule('admin')), 'index');
            $this->assertCount(2, $response['useronline']);
            $this->assertSame(['firstname', 'lastname', 'last_timestamp', 'is_active', 'inactive_since', 'lock_description'], array_keys($response['useronline'][1]));
            $this->assertCount(1, $response['locked']);
            $this->assertSame(['user_id', 'lock_pk', 'lock_table', 'last_timestamp', 'firstname', 'lastname', 'id'], array_keys($response['locked'][0]));
            $this->assertSame(['Ada', '1', Tag::tableName()], [$response['locked'][0]['firstname'], $response['locked'][0]['lock_pk'], $response['locked'][0]['lock_table']]);

            $response = $scope->runControllerAction(new TagController('api-admin-tag', $scope->getApp()->getModule('admin')), 'services');
            $this->assertCount(1, $response['_locked']['data']);
            $this->assertSame(['user_id', 'lock_pk', 'last_timestamp', 'firstname', 'lastname', 'id'], array_keys($response['_locked']['data'][0]));
        }, function (PermissionScope $config) {
            $config->userFixtureData = ['is_api_user' => 0];
        });
    }
}

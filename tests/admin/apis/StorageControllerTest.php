<?php

namespace luya\admin\tests\admin\apis;

use admintests\AdminModelTestCase;
use InvalidArgumentException;
use luya\admin\apis\StorageController;
use luya\admin\models\StorageFile;
use luya\testsuite\fixtures\NgRestModelFixture;
use luya\testsuite\scopes\PermissionScope;
use luya\testsuite\traits\AdminDatabaseTableTrait;

class StorageControllerTest extends AdminModelTestCase
{
    use AdminDatabaseTableTrait;

    public function testFlushApiCache()
    {
        $this->createAdminLangFixture();
        $ctrl = new StorageController('id', $this->app);

        $this->assertEmpty($this->invokeMethod($ctrl, 'flushApiCache'));
    }

    public function testPermissionBasedAction()
    {
        $this->createAdminLangFixture();
        $ctrl = new StorageController('id', $this->app);

        PermissionScope::run($this->app, function (PermissionScope $scope) use ($ctrl) {
            $scope->createAndAllowRoute(StorageController::PERMISSION_ROUTE);
            $this->assertNotEmpty($scope->runControllerAction($ctrl, 'images-upload'));
        });

        PermissionScope::run($this->app, function (PermissionScope $scope) use ($ctrl) {
            $scope->createRoute(StorageController::PERMISSION_ROUTE);
            $this->expectException('yii\web\ForbiddenHttpException');
            $scope->runControllerAction($ctrl, 'images-upload');
        });
    }

    public function testPermissionLessDataAction()
    {
        $this->createAdminLangFixture();
        $ctrl = new StorageController('id', $this->app);

        PermissionScope::run($this->app, function (PermissionScope $scope) use ($ctrl) {
            $fixture = new NgRestModelFixture([
                'modelClass' => StorageFile::class,
            ]);
            $data = $scope->runControllerAction($ctrl, 'data-files');
            $this->assertSame([], $data);
            $fixture->cleanup();
        }, function (PermissionScope $config) {
            $config->userFixtureData = [
                'is_api_user' => 0,
            ];
        });
    }

    public function testFileCrop()
    {
        PermissionScope::run($this->app, function (PermissionScope $scope) {
            new NgRestModelFixture([
                'modelClass' => StorageFile::class,
            ]);

            $scope->createAndAllowRoute(StorageController::PERMISSION_ROUTE);

            $ctrl = new StorageController('id', $this->app);

            $this->expectException(InvalidArgumentException::class);
            $data = $scope->runControllerAction($ctrl, 'file-crop');
        });
    }

    public function testFileReplace()
    {
        PermissionScope::run($this->app, function (PermissionScope $scope) {
            new NgRestModelFixture([
                'modelClass' => StorageFile::class,
            ]);

            $scope->createAndAllowRoute(StorageController::PERMISSION_ROUTE);

            $ctrl = new StorageController('id', $this->app);

            $data = $scope->runControllerAction($ctrl, 'file-replace');

            $this->assertFalse($data);
        });
    }

    public function testUploaderIsOnlyAName()
    {
        PermissionScope::run($this->app, function (PermissionScope $scope) {
            $scope->getApp()->db->createCommand()->insert('admin_user', ['id' => 2, 'firstname' => 'Ada', 'lastname' => 'Example', 'email' => 'ada@example.com', 'is_deleted' => 0, 'password' => 'x'])->execute();
            $file = ['name_original' => 'a.png', 'name_new' => 'a', 'name_new_compound' => 'a.png', 'mime_type' => 'image/png', 'extension' => 'png', 'hash_file' => 'x', 'hash_name' => 'x', 'folder_id' => 0, 'is_deleted' => 0, 'is_hidden' => 0, 'file_size' => 1, 'caption' => '{}'];
            $this->createAdminStorageFileFixture([1 => $file + ['id' => 1, 'upload_user_id' => 2], 2 => $file + ['id' => 2, 'upload_user_id' => 99]]);
            $this->createAdminStorageImageFixture();
            $this->createAdminTagFixture();
            $this->createAdminTagRelationFixture();
            $ctrl = new StorageController('id', $scope->getApp()->getModule('admin'));

            $name = ['firstname' => 'Ada', 'lastname' => 'Example'];
            $this->assertSame($name, $scope->runControllerAction($ctrl, 'file-info', ['id' => 1])['user']);
            $this->assertNull($scope->runControllerAction($ctrl, 'file-info', ['id' => 2])['user']);

            $scope->getApp()->request->setQueryParams(['expand' => 'user.email,user.password,user.groups']);
            $this->assertSame($name, $scope->runControllerAction($ctrl, 'file', ['id' => 1])['user']);
        }, function (PermissionScope $config) {
            $config->userFixtureData = ['is_api_user' => 0];
        });
    }
}

<?php

namespace admintests\models;

use admintests\AdminModelTestCase;
use luya\admin\models\User;
use luya\admin\models\UserDevice;
use luya\testsuite\fixtures\NgRestModelFixture;
use luya\testsuite\traits\AdminDatabaseTableTrait;
use yii\base\InvalidArgumentException;

class UserModelTest extends AdminModelTestCase
{
    use AdminDatabaseTableTrait;

    public function testTwoFactorChecksRequireAnEnabledAccountAndSecret()
    {
        $user = $this->createAdminUserFixture()->newModel;
        $user->login_2fa_secret = 'example';
        foreach ([null, false, 0, '0', 2] as $disabled) {
            $user->login_2fa_enabled = $disabled;
            $this->assertFalse($user->hasTwoFactorAuth());
        }
        foreach ([true, 1, '1'] as $enabled) {
            $user->login_2fa_enabled = $enabled;
            $this->assertTrue($user->hasTwoFactorAuth());
        }
        foreach ([null, '', false, 0, []] as $missing) {
            $user->login_2fa_secret = $missing;
            $this->assertFalse($user->hasTwoFactorAuth());
        }
    }

    public function testDeviceKeyMustMatchExactlyForThisUser()
    {
        $user = $this->createAdminUserFixture()->newModel;
        $user->id = 7;
        new NgRestModelFixture([
            'modelClass' => UserDevice::class,
            'schema' => ['user_id' => 'integer', 'auth_key' => 'text COLLATE NOCASE'],
            'fixtureData' => [
                ['user_id' => 7, 'auth_key' => 'DeviceKey'],
                ['user_id' => 7, 'auth_key' => '123'],
                ['user_id' => 7, 'auth_key' => ''],
                ['user_id' => 8, 'auth_key' => 'OtherDevice'],
            ],
        ]);

        $this->assertTrue($user->validateAuthKey('DeviceKey'));
        $this->assertTrue($user->validateAuthKey('123'));
        foreach ([0, 123, false, true, null, '', [], ['DeviceKey'], 'devicekey', 'DeviceKey ', 'OtherDevice'] as $key) {
            $this->assertFalse($user->validateAuthKey($key));
        }
    }

    public function testAccessTokenMustMatchExactly()
    {
        new NgRestModelFixture([
            'modelClass' => User::class,
            'schema' => ['auth_token' => 'text COLLATE NOCASE', 'is_deleted' => 'integer', 'api_last_activity' => 'integer'],
            'fixtureData' => [['id' => 1, 'auth_token' => 'AccessToken', 'is_deleted' => 0]],
        ]);
        $this->assertNull(User::findIdentityByAccessToken('accesstoken'));
        $this->assertEquals(1, User::findIdentityByAccessToken('AccessToken')->id);
    }

    public function testInvalidAccessTokenIsRejectedBeforeDispatch()
    {
        foreach ([0, 123, false, true, null, '', ['AccessToken']] as $token) {
            try {
                User::findIdentityByAccessToken($token);
                $this->fail('Expected an invalid access token to be rejected.');
            } catch (InvalidArgumentException $e) {
                $this->assertSame('The provided access token is invalid.', $e->getMessage());
            }
        }
    }

    public function testUser()
    {
        $user = $this->createAdminUserFixture();

        $this->assertSame(false, $user->newModel->getAuthKey());

        $this->app->request->headers->add('User-Agent', 'barfoo');
        $devices = new NgRestModelFixture(['modelClass' => UserDevice::class]);
        $this->assertSame(false, $user->newModel->getAuthKey());

        $this->assertFalse($user->newModel->validateAuthKey('bar'));
    }

    public function testDeletedUserExistsValidator()
    {
        $this->createAdminNgRestLogFixture();
        $user = $this->createAdminUserFixture();

        $user1 = $user->newModel;
        $user1->title = 1;
        $user1->password = 'ABCdef123!@';
        $user1->email = 'delete@luya.io';
        $user1->firstname = 'delete';
        $user1->lastname = 'delete';
        $user1->is_deleted = 1;

        $this->assertTrue($user1->save());

        $user2 = $user->newModel;
        $user2->title = 1;
        $user2->password = 'ABCdef123!@';
        $user2->email = 'delete@luya.io';
        $user2->firstname = 'delete';
        $user2->lastname = 'delete';

        $this->assertFalse($user2->save());
        $this->assertSame('The provided email address is already in use by a deleted account.', $user2->getFirstError('email'));
    }
}

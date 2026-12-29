<?php

namespace luya\admin\tests\admin\controllers;

use admintests\AdminModelTestCase;
use luya\admin\controllers\LoginController;
use luya\admin\models\UserLoginLockout;
use luya\admin\Module;
use luya\testsuite\fixtures\NgRestModelFixture;
use luya\testsuite\traits\AdminDatabaseTableTrait;
use RobThree\Auth\TwoFactorAuth;
use yii\web\Response;

class LoginControllerTest extends AdminModelTestCase
{
    use AdminDatabaseTableTrait;

    public function testTwoFactorChecksStopBeforeVerifyingCodesWithoutEnrollment()
    {
        $this->createAdminUserFixture([
            ['id' => 1, 'is_deleted' => 0, 'login_2fa_enabled' => 0, 'login_2fa_secret' => (new TwoFactorAuth())->createSecret()],
            ['id' => 2, 'is_deleted' => 0, 'login_2fa_enabled' => 1, 'login_2fa_secret' => ''],
        ]);
        new NgRestModelFixture(['modelClass' => UserLoginLockout::class]);
        $_SERVER['REMOTE_ADDR'] = '127.0.0.1';
        $login = new LoginController('login', $this->app->getModule('admin'));
        foreach ([1, 2] as $id) {
            $this->app->session->set('secureId', $id);
            foreach (['verfiy_code', 'backup_code'] as $field) {
                $this->app->request->bodyParams = [$field => 'invalid'];
                $result = $login->actionTwofaToken();
                $this->assertFalse($result['refresh']);
                $this->assertSame(Module::t('login_async_token_globalerror'), $result['errors'][0]['message']);
            }
        }
    }

    public function testTwoFactorLoginWithEnrollment()
    {
        $twoFa = new TwoFactorAuth();
        $secret = $twoFa->createSecret();
        $this->createAdminLangFixture();
        $this->createAdminUserFixture([[
            'id' => 1,
            'is_deleted' => 0,
            'is_api_user' => 0,
            'settings' => '[]',
            'login_2fa_enabled' => 1,
            'login_2fa_secret' => $secret,
            'login_2fa_backup_key' => $this->app->security->generatePasswordHash('1234567', 4),
        ]]);
        new NgRestModelFixture(['modelClass' => UserLoginLockout::class]);
        $_SERVER['REMOTE_ADDR'] = '127.0.0.1';
        $login = new LoginController('login', $this->app->getModule('admin'));
        foreach ([
            ['verfiy_code', 'invalid', false],
            ['backup_code', '7654321', false],
            ['verfiy_code', $twoFa->getCode($secret), true],
            ['backup_code', '1234567', true],
        ] as [$field, $code, $success]) {
            $this->app->adminuser->setIdentity(null);
            $this->app->session->set('secureId', 1);
            $this->app->request->bodyParams = [$field => $code];
            $this->assertSame($success, $login->actionTwofaToken()['refresh']);
            $this->assertSame(!$success, $this->app->adminuser->isGuest);
        }
    }

    public function testResetRequiresAnExactToken()
    {
        $this->createAdminUserFixture([[
            'id' => 1,
            'is_deleted' => 0,
            'password_verification_token' => 'ResetCode',
            'password_verification_token_timestamp' => time() + 600,
        ]]);
        $module = $this->app->getModule('admin');
        $module->resetPassword = true;
        $login = new LoginController('login', $module);
        $this->app->controller = $login;

        foreach ([0, false, null, '', ['ResetCode'], 'resetcode'] as $value) {
            $this->assertInstanceOf(Response::class, $login->actionPasswordReset($value, 1));
        }
        $this->assertIsString($login->actionPasswordReset('ResetCode', 1));
    }

    public function testSendArray()
    {
        $login = new LoginController('login', $this->app->getModule('admin'));

        $reponse = $this->invokeMethod($login, 'sendArray', [
            true, ['foo' => 'bar'], true
        ]);

        unset($reponse['time']);

        $this->assertSame([
            'refresh' => true,
            'message' => null,
            'errors' => [
                0 => [
                    'field' => 'foo',
                    'message' => 'bar',
                ],
            ],
            'enterSecureToken' => true,
            'enterTwoFaToken' => false,
        ], $reponse);
    }

    public function testLogin()
    {
        $this->createAdminUserOnlineFixture();
        $this->createAdminUserFixture();
        $_SERVER['REMOTE_ADDR'] = '127.0.0.1';
        new NgRestModelFixture(['modelClass' => UserLoginLockout::class]);

        $module = $this->app->getModule('admin');
        $module->resetPassword = true;
        $login = new LoginController('login', $module);
        $this->app->controller = $login;

        $r = $login->actionIndex();
        $this->assertStringNotContainsString('name="login[autologin]"', $r);
        $r = $login->actionAsync();
        $this->assertNotNull($r);
        $r = $login->actionAsyncToken();
        $this->assertNotNull($r);
        $r = $login->actionTwofaToken();
        $this->assertNotNull($r);


        $r = $login->actionReset();
        $this->assertNotNull($r);

        $r = $login->actionPasswordReset('token', 1);
        $this->assertNotNull($r);
    }
}

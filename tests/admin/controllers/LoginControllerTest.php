<?php

namespace luya\admin\tests\admin\controllers;

use admintests\AdminModelTestCase;
use luya\admin\controllers\LoginController;
use luya\admin\models\User;
use luya\admin\models\UserLoginLockout;
use luya\admin\Module;
use luya\components\Mail;
use luya\testsuite\fixtures\NgRestModelFixture;
use luya\testsuite\traits\AdminDatabaseTableTrait;
use RobThree\Auth\TwoFactorAuth;
use yii\base\Event;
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
            'password_verification_token' => sha1('ResetCode'),
            'password_verification_token_timestamp' => time() + 600,
        ], [
            'id' => 2,
            'is_deleted' => 0,
            'password_verification_token' => 'StoredByAnEarlierVersion',
            'password_verification_token_timestamp' => time() + 600,
        ], [
            'id' => 3,
            'is_deleted' => 0,
            'password_verification_token' => sha1('ResetCode'),
            'password_verification_token_timestamp' => time() - 1,
        ]]);
        $module = $this->app->getModule('admin');
        $module->resetPassword = true;
        $login = new LoginController('login', $module);
        $this->app->controller = $login;

        foreach ([0, false, null, '', ['ResetCode'], 'resetcode', sha1('ResetCode')] as $value) {
            $this->assertInstanceOf(Response::class, $login->actionPasswordReset($value, 1));
        }
        $this->assertInstanceOf(Response::class, $login->actionPasswordReset('StoredByAnEarlierVersion', 2));
        $this->assertInstanceOf(Response::class, $login->actionPasswordReset('ResetCode', 3));
        $this->assertIsString($login->actionPasswordReset('ResetCode', 1));
    }

    public function testResetLink()
    {
        $this->createAdminNgRestLogFixture();
        $this->createAdminUserFixture([['id' => 1, 'firstname' => 'Ada', 'lastname' => 'Example', 'title' => 1, 'email' => 'ada@example.com', 'password' => 'x', 'is_deleted' => 0, 'is_api_user' => 0]]);
        $mail = new class () extends Mail {
            public $html;

            public function send()
            {
                $this->html = $this->mailer->Body;
                return true;
            }
        };
        $this->app->set('mail', $mail);
        $_SERVER['REQUEST_URI'] = '/admin/login/reset';
        $_SERVER['REQUEST_METHOD'] = 'POST';
        $module = $this->app->getModule('admin');
        $module->resetPassword = true;
        $login = new LoginController('login', $module);
        $this->app->controller = $login;

        $this->app->request->bodyParams = ['reset' => ['email' => 'ada@example.com']];
        $login->actionReset();
        $this->assertSame(1, preg_match('~token=([\w-]{32})(?:&|&amp;)id=1~', $mail->html, $match));
        $user = User::findOne(1);
        $this->assertSame(sha1($match[1]), $user->password_verification_token);
        $this->assertEqualsWithDelta(time() + 900, $user->password_verification_token_timestamp, 5);

        $this->app->request->bodyParams = ['change' => ['password' => 'Another-secret-1', 'password_repeat' => 'Another-secret-1']];
        $login->actionPasswordReset($match[1], 1);
        $user->refresh();
        $this->assertTrue($user->validatePassword('Another-secret-1'));
        $this->assertNull($user->password_verification_token);
        $this->assertNull($user->password_verification_token_timestamp);

        // only once
        $this->app->request->bodyParams = ['change' => ['password' => 'Another-secret-2', 'password_repeat' => 'Another-secret-2']];
        $login->actionPasswordReset($match[1], 1);
        $this->assertTrue(User::findOne(1)->validatePassword('Another-secret-1'));
        unset($_SERVER['REQUEST_URI'], $_SERVER['REQUEST_METHOD']);
    }

    /**
     * Without the new password the link stays, without the link the password stays.
     */
    public function testResetLinkAndPasswordChangeTogether()
    {
        $this->createAdminNgRestLogFixture();
        $this->createAdminUserFixture([[
            'id' => 1, 'firstname' => 'Ada', 'lastname' => 'Example', 'title' => 1, 'email' => 'ada@example.com', 'password' => 'x', 'is_deleted' => 0, 'is_api_user' => 0,
            'password_verification_token' => sha1('ResetCode'), 'password_verification_token_timestamp' => time() + 600,
        ]]);
        $_SERVER['REQUEST_URI'] = '/admin/login/password-reset';
        $_SERVER['REQUEST_METHOD'] = 'POST';
        $module = $this->app->getModule('admin');
        $module->resetPassword = true;
        $login = new LoginController('login', $module);
        $this->app->controller = $login;
        $this->app->request->bodyParams = ['change' => ['password' => 'Another-secret-1']];

        // the password can not be stored
        $refuse = function ($event) {
            $event->isValid = false;
        };
        Event::on(User::class, User::EVENT_BEFORE_UPDATE, $refuse);
        $login->actionPasswordReset('ResetCode', 1);
        Event::off(User::class, User::EVENT_BEFORE_UPDATE, $refuse);
        $user = User::findOne(1);
        $this->assertSame(['x', sha1('ResetCode')], [$user->password, $user->password_verification_token]);

        // another request uses the link after this one has read the account
        $useUp = function () {
            User::updateAll(['password_verification_token' => null]);
        };
        Event::on(User::class, User::EVENT_AFTER_FIND, $useUp);
        $login->actionPasswordReset('ResetCode', 1);
        Event::off(User::class, User::EVENT_AFTER_FIND, $useUp);
        $this->assertSame('x', User::findOne(1)->password);
        unset($_SERVER['REQUEST_URI'], $_SERVER['REQUEST_METHOD']);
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

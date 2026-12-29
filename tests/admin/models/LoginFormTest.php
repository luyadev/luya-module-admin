<?php

namespace luya\admin\tests\admin\models;

use admintests\AdminModelTestCase;
use luya\admin\models\LoginForm;
use luya\admin\models\User;
use luya\admin\Module;
use luya\testsuite\traits\AdminDatabaseTableTrait;

class LoginFormTest extends AdminModelTestCase
{
    use AdminDatabaseTableTrait;

    public function testSecureTokenMustBeNonEmptyText()
    {
        $this->createAdminUserFixture([[
            'id' => 1,
            'is_deleted' => 0,
            'secure_token' => sha1('123456'),
            'secure_token_timestamp' => time(),
        ]]);
        $login = new LoginForm();
        foreach ([0, 123456, false, true, null, '', ['123456'], '654321'] as $value) {
            $this->assertFalse($login->validateSecureToken($value, 1));
        }
        $this->assertInstanceOf(User::class, $login->validateSecureToken('123456', 1));
    }

    public function testSendSecureToken()
    {
        $user = $this->createAdminUserFixture([
            'user' => [
                'id' => 1,
                'firstname' => 'John',
                'lastname' => 'Doe',
                'email' => 'test@luya.io',
                'is_deleted' => 0,
                'is_api_user' => 0,
            ]
        ]);

        $this->createAdminNgRestLogFixture();

        $login = new LoginForm();
        $login->email = 'test@luya.io';
        $this->assertFalse($login->sendSecureLogin());

        $token = 'testtoken';
        $emailBody = User::generateTokenEmail($token, Module::t('login_securetoken_mail_subject'), Module::t('login_securetoken_mail'));

        $this->assertStringContainsString($token, $emailBody);
        $this->assertStringContainsString(Module::t('login_securetoken_mail_subject'), $emailBody);
        $this->assertStringContainsString(Module::t('login_securetoken_mail'), $emailBody);
    }
}

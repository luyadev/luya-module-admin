<?php

namespace luya\admin\tests\admin\components;

use admintests\AdminModelTestCase;
use luya\admin\components\AdminUser;
use luya\web\Request;

class AdminUserTest extends AdminModelTestCase
{
    public function testRememberLoginNeedsValidatedCookiesWithACustomKey()
    {
        $request = new Request();
        $this->app->set('request', $request);
        $this->assertFalse((new AdminUser())->enableAutoLogin);
        foreach ([0, 123, false, null, '', ['example']] as $key) {
            $request->cookieValidationKey = $key;
            $this->assertFalse((new AdminUser())->enableAutoLogin);
        }

        $request->cookieValidationKey = 'example';
        $this->assertTrue((new AdminUser())->enableAutoLogin);
        $this->assertFalse((new AdminUser(['enableAutoLogin' => false]))->enableAutoLogin);
        $request->enableCookieValidation = false;
        $this->assertFalse((new AdminUser())->enableAutoLogin);
    }
}

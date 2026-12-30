<?php

namespace luya\admin\tests\admin\apis;

use admintests\AdminModelTestCase;
use chillerlan\QRCode\Common\Mode;
use chillerlan\QRCode\Data\QRMatrix;
use chillerlan\QRCode\Decoder\BitMatrix;
use chillerlan\QRCode\Decoder\ReedSolomonDecoder;
use luya\admin\apis\UserController;
use luya\admin\components\Auth;
use luya\admin\controllers\AccountController;
use luya\admin\models\User;
use luya\admin\models\UserDevice;
use luya\admin\Module;
use luya\helpers\FileHelper;
use luya\testsuite\fixtures\NgRestModelFixture;
use luya\testsuite\scopes\PermissionScope;
use Yii;
use yii\base\InvalidCallException;
use yii\web\BadRequestHttpException;
use yii\web\NotFoundHttpException;

class UserControllerTest extends AdminModelTestCase
{
    public function testInvalidEmailVerificationToken()
    {
        $this->createAdminLangFixture();
        $this->createAdminUserFixture();
        $identity = new User();
        $identity->email_verification_token = sha1('123456');
        $identity->email_verification_token_timestamp = time();
        $this->app->adminuser->setIdentity($identity);
        $controller = new UserController('user', $this->app->getModule('admin'));
        foreach ([0, 123456, false, null, '', ['123456'], '654321'] as $token) {
            $this->app->request->bodyParams = ['token' => $token];
            $this->assertSame(Module::t('account_changeemail_wrongtokenorempty'), $controller->actionChangeEmail()[0]['message']);
        }
    }

    public function testActionSessionUpdate()
    {
        PermissionScope::run($this->app, function (PermissionScope $scope) {
            $scope->createAndAllowApi('user');

            $module = new Module('admin', $this->app, [
                'emailVerification' => 1,
            ]);

            $user = new UserController('user', $module);
            $user->addActionPermission(Auth::CAN_VIEW, 'session-update');

            Yii::$app->request->bodyParams = [
                'email' => 'test@test.com',
            ];

            $update = $scope->runControllerAction($user, 'session-update');

            $this->assertSame([
                [
                    'field' => 'email',
                    'message' => 'Could not send verification code to before@test.com. Make sure the mail component is configured correctly.',
                ]
            ], $update);
        }, function (PermissionScope $config) {
            $config->userFixtureData = [
                'title' => 1,
                'email' => 'before@test.com',
            ];
        });
    }

    public function testSessionData()
    {
        PermissionScope::run($this->app, function (PermissionScope $scope) {
            new NgRestModelFixture(['modelClass' => UserDevice::class]);
            $scope->createAndAllowApi('user');
            $user = new UserController('user', $this->app->getModule('admin'));
            $user->addActionPermission(Auth::CAN_VIEW, 'session');
            $data = $scope->runControllerAction($user, 'session');

            $this->assertArrayHasKey('packages', $data);
            $this->assertArrayHasKey('user', $data);
            $this->assertArrayHasKey('activities', $data);
            $this->assertArrayHasKey('settings', $data);
            $this->assertArrayHasKey('vendor_install_timestamp', $data);
            $this->assertArrayHasKey('devices', $data);
            $this->assertArrayHasKey('twoFa', $data);
        });
    }

    public function testTwoFactorPictureIsDrawnHere()
    {
        // An ASCII title, characters with a meaning in addresses and markup, and more than one byte per character.
        foreach (['Made-up', 'Zoë & Söhne: "100 %" <b>#1?secret=x&issuer=y+z/\\</b>', "L'été 東京 🔐"] as $title) {
            $this->app->siteTitle = $title;
            $twoFa = $this->sessionAnswer()['twoFa'];

            $this->assertMatchesRegularExpression('/^[A-Z2-7]{16}$/', $twoFa['secret']);
            $this->assertStringStartsWith('data:image/svg+xml;base64,', $twoFa['qrcode']);
            $svg = base64_decode(substr($twoFa['qrcode'], 26), true);
            $this->assertStringNotContainsString('://', str_replace('http://www.w3.org/2000/svg', '', $svg));
            $this->assertStringNotContainsString($twoFa['secret'], $svg);

            // The same address as before, the email address of the account is not part of it.
            $name = rawurlencode($title);
            $this->assertSame("otpauth://totp/$name?secret={$twoFa['secret']}&issuer=$name&period=30&algorithm=SHA1&digits=6", $this->readQrCode($svg));
        }
    }

    public function testTwoFactorSecretIsNotStoredByTheBrowser()
    {
        $this->sessionAnswer();
        $this->assertSame('no-store', $this->app->response->headers->get('Cache-Control'));
    }

    public function testTwoFactorSecretCanBeTypedWithoutPicture()
    {
        // More than a QR code can hold: no picture, but the page works.
        $this->app->siteTitle = str_repeat('ü', 600);
        $twoFa = $this->sessionAnswer()['twoFa'];
        $this->assertNull($twoFa['qrcode']);
        $this->assertNotEmpty($twoFa['secret']);

        $view = (new AccountController('account', $this->app->getModule('admin')))->renderPartial('dashboard');
        $this->assertStringContainsString('{{twoFa.secret}}', $view);
    }

    private function sessionAnswer(): array
    {
        $data = [];
        PermissionScope::run($this->app, function (PermissionScope $scope) use (&$data) {
            new NgRestModelFixture(['modelClass' => UserDevice::class]);
            $scope->createAndAllowApi('user');
            $user = new UserController('user', $this->app->getModule('admin'));
            $user->addActionPermission(Auth::CAN_VIEW, 'session');
            $data = $scope->runControllerAction($user, 'session');
        }, function (PermissionScope $config) {
            $config->userFixtureData = ['title' => 1, 'email' => "o'neil+a&b=c@example.com"];
        });

        return $data;
    }

    /**
     * Reads the modules of the picture with the decoder of a QR reader. Without searching a photo for the corners, so it never misses one by chance.
     */
    private function readQrCode(string $svg): string
    {
        $xml = simplexml_load_string($svg);
        $border = 4;
        $matrix = new BitMatrix((int) explode(' ', (string) $xml['viewBox'])[2] - 2 * $border);
        foreach ($xml->path as $path) {
            preg_match_all('/M(\d+) (\d+) h1 v1 h-1Z/', (string) $path['d'], $modules, PREG_SET_ORDER);
            foreach ($modules as [, $x, $y]) {
                $matrix->set($x - $border, $y - $border, (string) $path['fill'] === '#000', QRMatrix::M_DATA);
            }
        }

        $codewords = $matrix->readCodewords();
        $bits = (new ReedSolomonDecoder($matrix->getVersion(), $matrix->getEccLevel()))->decode($codewords);
        $this->assertSame(Mode::BYTE, $bits->read(4));
        $length = $bits->read($matrix->getVersion()->getVersionNumber() < 10 ? 8 : 16);

        return implode('', array_map(fn () => chr($bits->read(8)), range(1, $length)));
    }

    public function testDeviceManager()
    {
        PermissionScope::run($this->app, function (PermissionScope $scope) {
            new NgRestModelFixture(['modelClass' => UserDevice::class]);
            $scope->createAndAllowApi('user');
            $user = new UserController('user', $this->app->getModule('admin'));
            $user->addActionPermission(Auth::CAN_VIEW, 'remove-device');
            $this->expectException(NotFoundHttpException::class);
            $data = $scope->runControllerAction($user, 'remove-device');
        });
    }

    public function testTwoFactorRegistrationRequiresNonEmptyStrings()
    {
        $this->createAdminLangFixture();
        $this->createAdminUserFixture();
        $this->app->adminuser->setIdentity(new User());
        $controller = new UserController('user', $this->app->getModule('admin'));
        foreach ([0, false, null, '', ['invalid']] as $value) {
            foreach (['secret', 'verification'] as $field) {
                $this->app->request->bodyParams = [$field => $value] + ['secret' => 'example', 'verification' => 'invalid'];
                $this->assertSame(Module::t('user_register_2fa_verification_error'), $controller->actionRegisterTwofa()[0]['message']);
            }
        }
    }

    public function testTwoFa()
    {
        PermissionScope::run($this->app, function (PermissionScope $scope) {
            new NgRestModelFixture(['modelClass' => UserDevice::class]);
            $scope->createAndAllowApi('user');
            $user = new UserController('user', $this->app->getModule('admin'));
            $user->addActionPermission(Auth::CAN_VIEW, 'disable-twofa');
            $data = $scope->runControllerAction($user, 'disable-twofa');
            $this->assertsame([], $data);
        });

        PermissionScope::run($this->app, function (PermissionScope $scope) {
            new NgRestModelFixture(['modelClass' => UserDevice::class]);
            $scope->createAndAllowApi('user');
            $user = new UserController('user', $this->app->getModule('admin'));
            $user->addActionPermission(Auth::CAN_VIEW, 'register-twofa');
            $this->app->request->setBodyParams(['verification' => '123123', 'secret' => '27UZSNVXEA5W7FQC']);
            $data = $scope->runControllerAction($user, 'register-twofa');
            $this->assertsame([
                [
                    'field' => 'verificaton',
                    'message' => 'Invalid verification code, please enter the new code from the 2fa app.'
                ]
            ], $data);
        });
    }

    public function testExportWithoutFilter()
    {
        PermissionScope::run($this->app, function (PermissionScope $scope) {
            $scope->createAndAllowApi('api-admin-user');
            FileHelper::createDirectory(Yii::getAlias('@runtime'));

            Yii::$app->request->setBodyParams([
                'type' => 'csv',
            ]);
            $ctrl = new UserController('api-admin-user', $this->app->getModule('admin'));

            $response = $scope->runControllerAction($ctrl, 'export');

            $this->assertArrayHasKey('url', $response);
        });
    }

    public function testExportFilter()
    {
        PermissionScope::run($this->app, function (PermissionScope $scope) {
            $scope->createAndAllowApi('api-admin-user');
            FileHelper::createDirectory(Yii::getAlias('@runtime'));

            Yii::$app->request->setBodyParams([
                'type' => 'csv',
                'filter' => 'Removed',
            ]);
            $ctrl = new UserController('api-admin-user', $this->app->getModule('admin'));

            $response = $scope->runControllerAction($ctrl, 'export');

            $this->assertArrayHasKey('url', $response);

            Yii::$app->request->setBodyParams([
                'type' => 'csv',
                'filter' => 'Does not exists',
            ]);

            $this->expectException(InvalidCallException::class);
            $response = $scope->runControllerAction($ctrl, 'export');
        });
    }

    public function testExportWithAttributes()
    {
        PermissionScope::run($this->app, function (PermissionScope $scope) {
            $scope->createAndAllowApi('api-admin-user');
            FileHelper::createDirectory(Yii::getAlias('@runtime'));

            Yii::$app->request->setBodyParams([
                'type' => 'csv',
                // the keys must be dropped, otherwise they would end up as raw column alias in the select.
                'attributes' => [['value' => 'id'], '(SELECT 1) AS x, firstname' => ['value' => 'email']],
            ]);
            $ctrl = new UserController('api-admin-user', $this->app->getModule('admin'));

            $response = $scope->runControllerAction($ctrl, 'export');

            $this->assertArrayHasKey('url', $response);
        });
    }

    public function invalidExportAttributesProvider()
    {
        return [
            'sql in value' => [[['value' => 'id, (SELECT password_hash FROM admin_user LIMIT 1) AS x']]],
            'unknown attribute' => [[['value' => 'password_hash']]],
            'missing value' => [[['label' => 'id']]],
            'value not a string' => [[['value' => ['id']]]],
            'entry not an array' => [['id']],
            'attributes not an array' => ['id'],
        ];
    }

    /**
     * @dataProvider invalidExportAttributesProvider
     */
    public function testExportRejectsInvalidAttributes($attributes)
    {
        PermissionScope::run($this->app, function (PermissionScope $scope) use ($attributes) {
            $scope->createAndAllowApi('api-admin-user');

            Yii::$app->request->setBodyParams([
                'type' => 'csv',
                'attributes' => $attributes,
            ]);
            $ctrl = new UserController('api-admin-user', $this->app->getModule('admin'));

            $this->expectException(BadRequestHttpException::class);
            $scope->runControllerAction($ctrl, 'export');
        });
    }

    public function testSearchSyntaxError()
    {
        PermissionScope::run($this->app, function (PermissionScope $scope) {
            $scope->createAndAllowApi('api-admin-user');
            $ctrl = new UserController('api-admin-user', $this->app->getModule('admin'));
            $response = $scope->runControllerAction($ctrl, 'search', ['query' => 'test']);
            $this->assertEmpty($response);
        });
    }
}

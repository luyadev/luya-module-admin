<?php

namespace luya\admin\tests\admin\base;

use admintests\AdminTestCase;
use bizley\jwt\JwtHttpBearerAuth;
use Lcobucci\JWT\Signer;
use Lcobucci\JWT\Signer\Key\InMemory;
use luya\admin\tests\data\models\JwtModel;
use luya\helpers\ArrayHelper;

class JwtHttpBearerAuthTest extends AdminTestCase
{
    public function getConfigArray()
    {
        $config = parent::getConfigArray();

        return ArrayHelper::merge($config, [
            'components' => [
                'jwt' => [
                    'class' => 'luya\admin\components\Jwt',
                    'key' => 'Yws49qwwFNJ..F-JERufEbZPntzK4g9EFvYV.Gg!HfTNTbXmGjWtt2odmzM4bhWJuHV8_Aieyp@UKggPYxQ9.4TDxw4qF2kA2W-b',
                    'apiUserEmail' => 'foo@bar.com',
                    'issuer' => 'foobarhost',
                    'audience' => 'luya.io',
                    'identityClass' => [
                        'class' => 'luya\admin\tests\data\models\JwtModel',
                    ],
                ]
            ]
        ]);

        return $config;
    }

    public function testFilter()
    {
        $filter = new JwtHttpBearerAuth();

        $token = 'eyJhbGciOiJIUzI1NiIsInR5cCI6IkpXVCJ9.'
        . 'eyJzdWIiOiIxMjM0NTY3ODkwIn0.'
        . '2gSBz9EOsQRN9I-3iSxJoFt7NtgV6Rm0IL6a8CAwl3Q';
        $this->assertNull($filter->processToken($token));
    }

    public function testChallange()
    {
        $filter = new JwtHttpBearerAuth();

        $this->assertNull($filter->challenge($this->app->response));
    }

    public function testAuth()
    {
        $filter = new JwtHttpBearerAuth();

        $this->assertNull($filter->authenticate($this->app->adminuser, $this->app->request, $this->app->response));
    }

    public function testHeaderAuth()
    {
        $_SERVER['HTTP_Authorization'] = 'Bearer eyJ0eXAiOiJKV1QiLCJhbGciOiJIUzI1NiIsImp0aSI6IjEifQ.eyJpc3MiOiJodHRwOlwvXC9sb2NhbGhvc3Q6ODA4MCIsImF1ZCI6Imh0dHA6XC9cL2xvY2FsaG9zdDo4MDgwIiwianRpIjoiMSIsImlhdCI6MTU2NjQ4MjAxMSwiZXhwIjoxNTY2NDg1NjExLCJ1aWQiOiIxIn0.587xedNWYrOeZeurcJkkG4_S1YPyczFEOE_zBnIuTMo';
        $filter = new JwtHttpBearerAuth();
        $filter->auth = function () {
            return true;
        };
        $this->assertNull($filter->authenticate($this->app->adminuser, $this->app->request, $this->app->response));
    }

    public function testInvalidToken()
    {
        $_SERVER['HTTP_Authorization'] = 'Bearer eyJhbGciOiJIUzI1NiIsInR5cCI6IkpXVCJ9.eyJzdWIiOiIxMjM0NTY3ODkwIiwibmFtZSI6IkpvaG4gRG9lIiwiaWF0IjoxNTE2MjM5MDIyfQ.SflKxwRJSMeKKF2QT4fwpMeJf36POk6yJV_adQssw5c';
        $filter = new JwtHttpBearerAuth();
        $this->assertNull($filter->authenticate($this->app->adminuser, $this->app->request, $this->app->response));
    }

    public function testGeneratedTokenIsAccepted()
    {
        $token = $this->app->jwt->generateToken(new JwtModel());

        $claims = (new JwtHttpBearerAuth())->processToken($token)->claims()->all();
        ksort($claims);
        $this->assertSame(['aud', 'exp', 'iat', 'iss', 'jti', 'uid'], array_keys($claims));
    }

    public function testTokenOfLcobucciJwt4IsStillAccepted()
    {
        // expires in January 2027, which 5.x does not check
        $token = 'eyJ0eXAiOiJKV1QiLCJhbGciOiJIUzI1NiJ9.'
        . 'eyJpc3MiOiJmb29iYXJob3N0IiwiYXVkIjoibHV5YS5pbyIsImp0aSI6IjEiLCJ1aWQiOjEsImlhdCI6MTc5ODYzMjAwMC4xMjM0NTYsImV4cCI6MTc5ODg0ODAwMC4xMjM0NTZ9.'
        . '3scJ-cWoEGR1Im4JRt5euqaTUNUata-PzS6FDukN4E0';

        $this->assertEquals([
            'iss' => 'foobarhost',
            'aud' => ['luya.io'],
            'jti' => '1',
            'uid' => 1,
            'iat' => new \DateTimeImmutable('2026-12-30T12:00:00.123456+00:00'),
            'exp' => new \DateTimeImmutable('2027-01-02T00:00:00.123456+00:00'),
        ], (new JwtHttpBearerAuth())->processToken($token)->claims()->all());
    }

    public function testRefusedTokens()
    {
        $key = $this->app->jwt->key;
        $hs256 = new Signer\Hmac\Sha256();
        $token = $this->createToken('foobarhost', 'luya.io', $hs256, $key);

        $this->assertTrue($this->isAccepted($token));
        $this->assertFalse($this->isAccepted($this->createToken('foobarhost', 'luya.io', $hs256, str_repeat('another-key', 4))), 'another key');
        $this->assertFalse($this->isAccepted($this->createToken('foobarhost', 'luya.io', new Signer\Hmac\Sha512(), $key)), 'another algorithm');
        $this->assertFalse($this->isAccepted($this->createToken('another-host', 'luya.io', $hs256, $key)), 'another issuer');
        $this->assertFalse($this->isAccepted($this->createToken('foobarhost', 'another-audience', $hs256, $key)), 'another audience');
        $this->assertFalse($this->isAccepted(substr($token, 0, strrpos($token, '.') + 1)), 'no signature');
    }

    private function createToken(string $issuer, string $audience, Signer $signer, string $key): string
    {
        return $this->app->jwt->getBuilder()->issuedBy($issuer)->permittedFor($audience)->getToken($signer, InMemory::plainText($key))->toString();
    }

    /**
     * Whether the filter hands the token over to the login, with the settings of {{luya\admin\traits\AdminRestBehaviorTrait}}.
     */
    private function isAccepted(string $token): bool
    {
        $accepted = false;
        $filter = new JwtHttpBearerAuth(['throwException' => false, 'auth' => function () use (&$accepted) {
            $accepted = true;
        }]);
        $this->app->request->headers->set('Authorization', 'Bearer ' . $token);
        $filter->authenticate($this->app->adminuser, $this->app->request, $this->app->response);

        return $accepted;
    }

    public function testUserModelAuth()
    {
        $_SERVER['HTTP_Authorization'] = 'Bearer eyJ0eXAiOiJKV1QiLCJhbGciOiJIUzI1NiIsImp0aSI6IjEifQ.eyJpc3MiOiJodHRwOlwvXC9sb2NhbGhvc3Q6ODA4MCIsImF1ZCI6Imh0dHA6XC9cL2xvY2FsaG9zdDo4MDgwIiwianRpIjoiMSIsImlhdCI6MTU2NjQ4MjAxMSwiZXhwIjoxNTY2NDg1NjExLCJ1aWQiOiIxIn0.587xedNWYrOeZeurcJkkG4_S1YPyczFEOE_zBnIuTMo';
        $filter = new JwtHttpBearerAuth();

        $this->assertNull($filter->authenticate($this->app->adminuser, $this->app->request, $this->app->response));
    }
}

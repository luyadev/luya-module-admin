# LUYA ADMIN MODULE UPGRADE

This document will help you upgrading from a LUYA admin module version into another. For more detailed informations about the breaking changes **click the issue detail link**, there you can examples of how to change your code.

## 6.0.3

Update the admin module to 5.0.8 or later on 5.x, or 6.0.3 or later on 6.x. If you use the CMS module, update `luyadev/luya-module-cms` to 5.1.3 or later in the same step. Composer excludes older CMS versions because they cannot schedule visibility changes with this admin.

If you are upgrading from before admin 5.0.7 or 6.0.2, first follow the [login and cookie instructions for 5.x](https://github.com/luyadev/luya-module-admin/blob/5.0.8/UPGRADE.md#507) or [for 6.x](https://github.com/luyadev/luya-module-admin/blob/6.0.3/UPGRADE.md#602). Use your existing lock file. Update core to 2.3.4 or later and update Yii in the same step. Omit `luyadev/luya-module-cms` on sites without CMS.

```sh
composer update luyadev/luya-module-admin luyadev/luya-module-cms luyadev/luya-core:^2.3.4 yiisoft/yii2
```

Verify the resolved versions in `composer.lock` before deployment. You need admin 5.0.8 or later on 5.x or 6.0.3 or later on 6.x, CMS 5.1.3 or later if installed, core 2.3.4 or later and the updated Yii package.

There are no migrations and no new permissions. Groups keep their permissions, but the apis now check them in more places. The admin signs a user out when a request is refused, so check that your groups have the permissions for the work they do. **Check the pending entries of the scheduler** (table `admin_scheduler`, `is_done = 0`) before you update and verify unfamiliar entries with their owners before removing any unauthorized changes.

Check these points in your own modules:

+ **Scheduler.** An attribute can be scheduled if the user has the update permission of the api of the model, `checkAccess('update', $model)` of the api allows it and the attribute is safe in the `restupdate` scenario. For models which are not NgRest models, allow the attribute in the module class:

  ```php
  public function canSchedule($class, $attribute, $primaryKey)
  {
      return $class === MyModel::class && $attribute === 'is_online' && Yii::$app->adminuser->canRoute('mymodule/default/update');
  }
  ```

+ **Standard actions.** `index`, `view`, `create`, `update` and `delete` of a `RestActiveController` require the matching permission as soon as the api is part of the permissions (`extendPermissionApis()` or the menu). A different level can be set in `actionPermissions()`.
+ **Your own actions.** The defaults for custom actions have not changed. An action without a declared permission can still be open to every signed-in admin. For a `RestActiveController`, register the API in the menu or `extendPermissionApis()` and set the level for each custom action in `actionPermissions()`. Registration alone does not assign a level to a custom action. For a `RestController`, map the action in `permissionRoute()` to a route registered in the menu or `extendPermissionRoutes()`.
+ **Active selections.** Users need View and the configured `permissionLevel`. The default is Update. The built-in delete selection requires View and Delete. You can set `'permissionLevel' => Auth::CAN_VIEW` for a read-only selection. Before running the selection, the API checks each record. Selections with `Auth::CAN_DELETE` call `checkAccess('delete', $model)`. Other levels, including View, call `checkAccess('update', $model)`.
+ **Active windows and buttons.** Both need API Update in addition to the configured `permissionLevel`, even for a custom View or Delete level. They also call `checkAccess('update', $model)`. Open the window before making callbacks and retain its session state for the same item.
+ **Custom overrides.** Check your `checkAccess()` implementation for `list` (services, API and global search, filters, relations and export), `delete` (Delete-level selections), `update` (other selections, windows, buttons and scheduler eligibility) and `truncate`. Global search skips an API when its list check throws `ForbiddenHttpException`. Review which attributes are safe for scheduled updates and any module-specific `canSchedule()` rules.
+ **Relations.** The relation must point to the API's own model. If you configured an endpoint alias, it must match the target model's canonical `ngRestApiEndpoint()`.
+ **Views of active windows.** The user interface compiles the html of a window. Encode stored values with `Html::encode()` and add the attribute `ng-non-bindable` to the element which contains them. The `DetailViewActiveWindow` does this for the whole table, AngularJS directives in a `raw` attribute are not compiled anymore.

## 6.0.2

In the installation's **untracked** `configs/env.php`, merge this into the web request settings before `$config->toArray(...)`. Replace the placeholder before deployment with the encoded value of at least 32 random bytes generated once for this installation. Never use the placeholder, LUYA's default or a key copied from documentation. All are public.

```php
$config->webComponent('request', [
    'enableCookieValidation' => true,
    'cookieValidationKey' => '<replace with the private site key>',
]);
```

Keep the key outside version control, stable across deployments and identical on all web servers for this installation. Use separate keys for other sites and environments. If you use `getenv('LUYA_COOKIE_VALIDATION_KEY')` instead, first verify that **every web process** receives a non-empty string without printing it. PHP-FPM clears the environment by default. A missing value can make requests that read cookies fail.

Update the admin module to 5.0.7 or later on 5.x, or 6.0.2 or later on 6.x. Update `luyadev/luya-core` to 2.3.4 or later and update Yii as well. Core alone cannot fix admin authentication. On 5.x use a targeted update with your existing lock file. Plan migration to 6.x for the separate JWT fixes and review its PHP 8.2 requirement.

With the default key or validation disabled, the admin hides the remember option and ignores remembered logins even if `adminuser.enableAutoLogin` is true. Session login remains available. The dashboard tells administrators with configuration update permission. Set the key before the admin user is initialized. A late bootstrap may leave remembered login off. An explicit opt-out stays off. Browsers without a User-Agent cannot retain a device login.

Pass codes and tokens as strings. Preserve case, whitespace and leading zeros. The site's `remoteToken` setting may still be an integer. Authenticator and backup codes require an enabled account factor with a non-empty secret. Check recovery access before rollout. Custom identities and access-token event handlers must enforce exact comparisons themselves.

Switch servers together. A key change invalidates old signed cookies. Reload open forms and expect remembered users to sign in again. Server sessions may survive. If a public key was used, arrange a sign-out, revoke outstanding admin logins and device keys, expire affected server sessions and review account activity. Check any separate visitor `user` component that enables automatic login. Disable it until it has a private key and strict identity checks. This patch does not delete records or terminate sessions automatically.

## from 5.x to 6.0

+ The minimum required PHP version is now 8.2.
+ The JWT component uses `bizley/jwt` 4 and `lcobucci/jwt` 5. `luya\admin\base\JwtIdentityInterface::loginByJwtToken()` still receives a `Lcobucci\JWT\Token\Plain` token, and `$token->claims()->get('uid')` works as before. If your own code uses the `bizley/jwt` or `lcobucci/jwt` API directly, check their upgrade notes ([bizley/jwt 4.0.0](https://github.com/bizley/yii2-jwt/releases/tag/4.0.0), [lcobucci/jwt v4 to v5](https://lcobucci-jwt.readthedocs.io/en/stable/upgrading/)). `lcobucci/clock` is no longer installed with them: require it in your project if you use it.
+ The JWT component rejects tokens with an invalid signature and expired tokens. In 5.x the `exp` claim was not checked, so tokens never expired in practice. Right after the upgrade every token whose `exp` has passed is rejected: with the default `expireTime`, every token issued more than 60 hours before. Make sure your clients log in again after a 401.
+ `luya\admin\components\Jwt::$expireTime` is now applied in seconds instead of minutes, so with the default of `3600` new tokens are valid for 1 hour (5.x: 60 hours). If you set it with minutes in mind, multiply it by 60; to keep the 5.x lifetime of the default, set it to `216000`.
+ `luya\admin\components\Jwt::$key` must be at least 32 characters (256 bits) for HS256. The key is now also used to verify tokens, so with a shorter key every token is rejected and the warning "Key provided is shorter than 256 bits" is logged.

## from 4.x to 5.0

+ Support for PHP 7.x has been discontinued. The minimum required PHP version is now 8.0.

## from 4.8 to 4.9

+ [#744](https://github.com/luyadev/luya-module-admin/pull/744) Make sure you have a valid cache component registered to use the LUYA admin CRUD export system. If large tables are exported, the caching system must support such data sizes, the `file` or `redis` cache component supports large amounts of data.

## from 4.4 to 4.5

+ [#726](https://github.com/luyadev/luya-module-admin/pull/726) With the new [replaced jwt auth](https://github.com/bizley/yii2-jwt) library (which is required in order to support php 8.1) we use [lcobucci/jwt v4](https://github.com/lcobucci/jwt/releases/tag/4.0.0) which massivly changed the API. Therfore the main change for LUYA users is that `Lcobucci\JWT\Token` has been replaced with `Lcobucci\JWT\Token\Plain`. The signature of `luya\admin\base\JwtIdentityInterface` has changed from: `loginByJwtToken(Lcobucci\JWT\Token $token)` to `loginByJwtToken(Lcobucci\JWT\Token\Plain $token)` and in order to to claim the user id in the login process you have to use `$userId = $token->claims()->get('uid');` instead of `$userId = $token->getClaim('uid');`. Take a look at the [JWT Guide Diff](https://github.com/luyadev/luya/commit/74118e94ac4130226b925f6d2312a028287418c0)

## from 4.2 to 4.3

+ [#702](https://github.com/luyadev/luya-module-admin/pull/702) The `ngRestExport()` method will be used to sort and restrict all sortable attributes. This means, if `ngRestExport()` is defined, only the attributes in the array will be available in the export, but therfore and order of the export is equals to the defintion list in `ngRestExport()`. 

## from 4.1 to 4.2

+ Invert the `modules` order in your config file (e.g. `config.php`) to preserve the old admin menu order.

from:
```php
'modules' => [
   /*...*/, // bottommost module in admin menu
   'admin' => [ /*...*/ ],
   'cmsadmin' => [ /*...*/ ], // topmost module in admin menu
],
```
to:
```php
'modules' => [
   'cmsadmin' => [ /*...*/ ], // topmost module in admin menu
   'admin' => [ /*...*/ ],
   /*...*/, // bottommost module in admin menu
],
```

## from 3.x to 4.0

+ Run the migrate command, as new migrations are available.
+ Admin 4.0 requires luya core 2.0, which is part of the new minimum requirement.
+ [#601](https://github.com/luyadev/luya-module-admin/issues/601) The `luya\admin\events\FileDownloadEvent::$file` does not recieve a `luya\admin\file\Item` anymore, instead its a `luya\admin\models\StorageFile` Active Record model instead.
+ [#634](https://github.com/luyadev/luya-module-admin/pull/634) Removed deprecated properties and methods
  - `luya\admin\Module::$assets` removed
  - `luya\admin\Module::$moduleMenus` removed
  - `luya\admin\Module::setJsTranslations()` removed
+ [#599](https://github.com/luyadev/luya-module-admin/issues/599) The base filesystem requires a new method to send a file as stream (resource). Therefore `fileSystemStream()` must be implemented if you have any custom file system.

## from 3.6 to 3.7

+ [#576](https://github.com/luyadev/luya-module-admin/pull/576) Using the `yii\mutex\MysqlMutex` over `yii\mutex\FileMutex` as default mutex handler for admin queue components. This is due to less file permission conflicts when running cli consoles and runtime folder. In order to ensure the old behavior use the configuration below:
```php
'modules' => [
    'admin' => [
        'class' => 'luya\admin\Module',
        'queueMutexClass' => 'yii\mutex\FileMutex',
    ]
]
```

## from 3.1 to 3.2

+ [#484](https://github.com/luyadev/luya-module-admin/pull/484) Changed `applyFilter()` method signature in class `luya\admin\modles\StorageFilterChain` from `applyFilter($loadFromPath, $imageSavePath)` to `applyFilter(ImageInterface $image, array $saveOptions)`. Since version 3.2 the applyFilter requires an instance of `Imagine\Image\ImageInterface` and returns an array containing two elements, the image object and the saving options. This method is internally used to apply the filter chain and is typically not used in an application. If you are, for some reason, calling this method update to the new signature.

## from 2.x to 3.0

+ Run the migrate command, as new migrations are available.
+ Deprecated class `can()` has been removed. (https://github.com/luyadev/luya-module-admin/issues/429)

## from 2.1 to 2.2

+ The {{luya\admin\Module::$apiUserAllowActionsWithoutPermissions}} disables the access for **none permission protected actions** by default. This means that actions which does not have a permission system entry (like the global search) are disabled unless `$apiUserAllowActionsWithoutPermissions` is enabled. This ensures the Api Users which can be used for SPA applications won't have access to system APIs.
+ As {{luya\admin\base\RestActiveController::can()}} is deprecated you should define those permissions in {{luya\admin\base\RestActiveController::actionPermissions()}} instead. Assuming your code was looking like this:
```php
public function actionLogin()
{
    $this->can(Auth::CAN_UPDATE);
    // ... code of login
}
```
Remove the `can()` part and define in actionPermissions() instead:

```php
public function actionPermissions()
{
    return [
        'login' => Auth::CAN_UPDATE,
    ];
}
```

## from 1.2 to 2.0

+ The `table-responsive-wrapper` class got removed and replaced by the Bootstrap version of responsive tables: https://getbootstrap.com/docs/4.3/content/tables/#responsive-tables. Make sure to update your Markup accordingly.
+ Change version constraint as we follow semver (from `~1.2` to `^2.0`)
+ Change the ngRestRelation `apiEndpoint` to `targetModel`. From `'apiEndpoint' => Sale::ngRestApiEndpoint()` to `'targetModel' => Sale::class` inside of `ngRestRelations()`.
+ [#268](https://github.com/luyadev/luya-module-admin/issues/268) Deprecated classes and methods haven been removed:
    + luya\admin\aws\TagActiveWindow replaced by luya\admin\aws\TaggableActiveWindow
    + luya\admin\importers\StorageImporter
    + luya\admin\models\StorageImage::getThumbnail() replaced by luya\admin\models\StorageImage::getTinyCropImage()
    + luya\admin\ngrest\aw\ActiveField replaced by luya\admin\ngrest\aw\ActiveWindowFormField
    + luya\admin\ngrest\aw\CallbackFormWidget replaced by luya\admin\ngrest\aw\ActiveWindowFormWidget
    + luya\admin\traits\TagsTrait replaced by luya\admin\traits\TaggableTrait

## from 1.1 to 1.2

+ This release contains the new migrations. The migrations are requried in order to make the admin module more secure. Therefore make sure to run the `./vendor/bin/luya migrate` command after `composer update`.
+ [#90](https://github.com/luyadev/luya-module-admin/issues/90) Due to uglification of all javascrip files, the angularjs strict di mode is enabled. Therefore change angular controllers from `.controller(function($scope) { ... })` to `.controller(['$scope', function($scope) { }])`. Read more about strict di: https://docs.angularjs.org/guide/di or https://stackoverflow.com/a/33494259 
+ [#69](https://github.com/luyadev/luya-module-admin/issues/69) Removed deprecated `luya\admin\helpers\I18n::decodeActive` use `luya\admin\helpers\I18n::decodeFindActive` instead. Removed deprecated `luya\admin\helpers\I18n::::decodeActiveArray` use `luya\admin\helpers\I18n::decodeFindActiveArray` instead.
+ [#122](https://github.com/luyadev/luya-module-admin/issues/122) Signature change of base file system. If you are using a custom file system you should take a look at the issue description!

## from 1.0 to 1.1

+ This release contains the new migrations which are required for the user and file table. Therefore make sure to run the `./vendor/bin/luya migrate` command after `composer update`.

## Unit Testing

1. `cp phpunit.xml.dist phpunit.xml`
2. `docker-compose up`
3. `docker-compose run luyaadminphpunit tests` to run all tests or `docker-compose run luyaadminphpunit tests/src/helpers/UrlTest.php` to run a specific test.
# LUYA ADMIN MODULE UPGRADE

This document will help you upgrading from a LUYA admin module version into another. For more detailed informations about the breaking changes **click the issue detail link**, there you can examples of how to change your code.

## 5.1.0

**Only sites with own code for the `jwt` component, or with own code which searches for a word with `jsonArrayWhere()`, have to change something.** The classes of LUYA and the tokens they create stay the same, therefore this is a minor release. The packages behind them change to a new major version: `bizley/jwt` from 3 to 4 and `lcobucci/jwt` from 4 to 5. LUYA can not promise that code which uses these packages directly still works, for example a class which extends `luya\admin\components\Jwt` and builds its own tokens.

**If you skip versions,** the notes of every version in between still apply, also if you update in one step. From a version before 5.0.10: everybody sets up two-factor authentication again. From a version before 5.0.9: there are migrations, their order matters, and everybody is signed out. The step from 5.0.10 to 5.1.0 itself has no migrations and no new permissions.

```sh
composer update luyadev/luya-module-admin luyadev/luya-module-cms luyadev/luya-core:^2.3.4 yiisoft/yii2 -W
```

Omit `luyadev/luya-module-cms` on sites without CMS. **An existing `composer.lock` keeps `lcobucci/jwt` 4 and its security advisories until you update with `-W` or run a full `composer update`.** An update of the admin module alone is not enough. If your `composer.json` requires `bizley/jwt` 3 or `lcobucci/jwt` 4, or sets `config.platform.php` below 8.2, Composer refuses the update with `-W`, change that first. Check the result before the deployment:

```sh
composer show --locked lcobucci/jwt
composer audit --locked
```

On PHP 8.2 to 8.5 the lock must contain `lcobucci/jwt` 5.6.3 or a later 5.6 version, or 5.7.1 or newer.

Tokens created by `generateToken()` stay valid, also if you go back to the earlier version. As before, 5.x does not check the expiry of a token.

Check these points in your own code:

+ **The token builder.** Every call returns a new builder and leaves the old one as it is. Code which ignores the returned builder loses that value **without an error, and the token can still be accepted**, for example without the role you wanted to store in it. Chain or assign every call, and check in a test of your own that a new token contains all your claims.

```diff
- $builder->withClaim('role', 'editor');
+ $builder = $builder->withClaim('role', 'editor');
```

+ **Removed in `lcobucci/jwt`:** `Signer\Key\LocalFileReference` (use `InMemory::file()`), `InMemory::empty()`, `Validation\Constraint\ValidAt` (use `LooseValidAt`), `Configuration::forUnsecuredSigner()`, `Signer\None`, `Signer\Ecdsa::create()`, `Token\Signature::fromEmptyData()`, and all signers whose name starts with `Unsafe`.
+ **Removed in `bizley/jwt`:** the constants `Jwt::STORE`, `Jwt::STORE_IN_MEMORY` and `Jwt::STORE_LOCAL_FILE_REFERENCE`, and the option `store` of a key.
+ **The clock.** `LooseValidAt` and `StrictValidAt` take a `Psr\Clock\ClockInterface`. `lcobucci/clock` is not installed anymore. If you use its `SystemClock`, run `composer require lcobucci/clock`.
+ **Tokens with a `crit` header** are refused.

If you need more time for your code, stay on the earlier packages with `composer require bizley/jwt:^3.4` and the exception below.

**Only if your own code searches for a word with `jsonArrayWhere()`:** the value is bound as a parameter now. Remove the backslashes before the quotes, or use `Json::encode()`. Otherwise MySQL reports an error, and **MariaDB finds nothing without an error**. Numbers stay as they are.

```diff
- $query->jsonArrayWhere('field', 'key', '\"word\"');
+ $query->jsonArrayWhere('field', 'key', '"word"');
```

### PHP 8.0 and 8.1

There is no version of `lcobucci/jwt` without advisories for them. Update to PHP 8.2 or newer. Until then, new installations and a full update need an exception in the `composer.json` of the site (Composer 2.9.2 or newer):

```sh
composer config --json --merge audit.ignore '{"GHSA-g3gx-p6xp-9gxq":"ECDSA only, LUYA signs with HS256","GHSA-fj46-qx9r-97pg":"LUYA does not use the crit header"}'
```

`--merge` keeps the exceptions you already have. If they are a plain list, the command stops, then add the two numbers to the list by hand. If your `config` has a section `policy.advisories`, Composer 2.10 or newer does not read `audit.ignore`, use `policy.advisories.ignore-id` in the command instead. Other advisories are still reported. Do not use the exception if your own code checks tokens signed with ES256, ES384 or ES512, or tokens with a `crit` header.

**Remove the two entries by hand** from the `config` as soon as the site has `lcobucci/jwt` 5, and run `composer audit --locked` again.

## 5.0.10

```sh
composer update luyadev/luya-module-admin
```

There are no migrations and no new permissions. Composer also installs the small package `chillerlan/php-qrcode`, which needs no image extension. Verify in `composer.lock` that you have admin 5.0.10 or later on 5.x, or 6.0.5 or later on 6.x. If you are upgrading from an earlier version than 5.0.9 or 6.0.4, first follow the notes of the versions below.

**Set up two-factor authentication again.** Until now the QR code came from the outside service api.qrserver.com, which received the secret behind the codes. We know of no misuse, and nobody can sign in with the secret alone, the password is still needed. Whoever set up two-factor authentication before should still set it up anew after the update: open the preferences, remove two-factor authentication, scan the new QR code and write down the new backup code. Then delete the old entry in the app.

The update does not change existing setups, the old codes work until then. The setup address in the QR code is the same as before. If you build the page for the preferences yourself, `twoFa.qrcode` in the answer of `admin/api-admin-user/session` is now an SVG instead of a PNG, still as a `data:` address, and `null` if the site title is too long for a QR code.

## 5.0.9

Update the admin module to 5.0.9 or later on 5.x, or 6.0.4 or later on 6.x. If you are upgrading from an earlier version than 5.0.8 or 6.0.3, first follow the notes of the versions below. Use your existing lock file. Omit `luyadev/luya-module-cms` on sites without CMS.

```sh
composer update luyadev/luya-module-admin luyadev/luya-module-cms luyadev/luya-core:^2.3.4 yiisoft/yii2
./vendor/bin/luya migrate
```

There are two migrations and no new permissions. The tables keep their columns.

+ **The model event log is cleaned.** Passwords, tokens and two-factor secrets of accounts are removed from the stored values, the entries and all other values stay. This runs in portions of 100 entries. Writing to the log may wait for a moment. A table with 500,000 entries took between 15 seconds and 2 minutes in our test. If it stops, run the migrations again.
+ **Everybody is signed out.** Tell your editors to save their work first. Password reset links sent before the update stop working. Two-factor authentication stays set up. **API users keep their token.**

**Order of the update.** Run the migrations from one place only, not from several servers at the same time.

1. If the site is on 5.0.8 or 6.0.3 and you can choose, switch the code first. This version works before its migrations have run.
2. Wait until no request of the previous version is running anymore, on several servers until all of them have the new code.
3. Run the migrations.

If your deployment runs the migrations before it switches the code, the previous version may still write entries and sign people in. Run this command after the switch, and ask whoever signed in during that time to sign out and in again:

```sh
./vendor/bin/luya admin/log/login-fields
```

The command can be repeated at any time, also after you loaded an older database. If you go back to an earlier version, the problem is back as well. The two migrations do not run a second time by themselves: before you update again, delete the rows `m261230_100000_ngrest_log_login_fields` and `m261230_100100_sign_out_users` from the table `migration`.

**Entries which can not be read or changed.** Very old or very long entries can be cut off in the database. They stay as they are, the update goes on. The same is true if the database refuses to change an entry. The migration and the command print the ID and the column of each. They may still hold a login field. If you do not need such an entry, delete it from `admin_ngrest_log`.

**After the update,** if you have admin accounts of people you do not fully trust, or had them since version 3:

+ Everybody with an account, administrators first, changes the password and removes and sets up two-factor authentication again (Preferences).
+ Replace the tokens of API users if such people could open the model event log.
+ Check the list of users, groups and API users for changes nobody can explain.
+ Old database backups still contain the removed values.

Check these points in your own modules:

+ **Fields of an account.** The answers for an account are smaller. `luya\admin\models\User::fields()` does not return `password_verification_token`, `password_verification_token_timestamp`, `login_2fa_secret` and `login_2fa_backup_key` anymore. `password`, `password_salt`, `auth_token`, `cookie_token`, `secure_token`, `email_verification_token`, `is_deleted` and `settings` were not returned before either. In PHP all of them are still available as attributes.
+ **Your own user class.** If it extends `User` and has login fields of its own, or returns one of them under another name, list these names in a constant `LOGIN_FIELDS`. The ones of `User` always stay in the list. If your class overrides `fields()`, remove `static::loginFields()` there too: a field you return under another name (an alias) is not recognised by itself. Then clean its older entries once: `./vendor/bin/luya admin/log/login-fields "app\models\User"`, with the name of your class. This only changes entries of its table, or of its API if an entry has no table name. If the table, the API or a field had another name before, run the command with a class which returns the old name in `tableName()` or `ngRestApiEndpoint()` or lists the old field in `LOGIN_FIELDS`.
+ **Login records.** `luya\admin\models\UserLogin::fields()` does not return `auth_token` anymore.
+ **Online list and locks.** In the answer of `api-admin-timestamp`, `useronline` has no `email` anymore, it holds `firstname`, `lastname`, `last_timestamp`, `is_active`, `inactive_since` and `lock_description`. The entries of `locked` have no `user` anymore, they hold `user_id`, `id`, `firstname`, `lastname`, `lock_pk`, `lock_table` and `last_timestamp`. `_locked.data` in the answer of `services` holds the same without `lock_table`.
+ **Uploader.** `expand=user` of a file returns only `firstname` and `lastname`, also when more is asked for.
+ **Model event log.** Entries of accounts (the table `admin_user` and classes which extend `User`) do not contain the login fields anymore. If your module has accounts of its own, for example of visitors, their entries are not changed. Do not log such fields, see `luya\admin\behaviors\LogBehavior`.
+ **Reset links.** `password_verification_token` contains the sha1 hash of the token in the link. Code which creates such links itself has to store the hash.
+ **Your own queries.** `joinWith('user')` or `with('user')` together with `asArray()` returns every column of the account. Use `joinWith('user', false)` and select the columns you need, or return the models.

## 5.0.8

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

## 5.0.7

In the installation's **untracked** `configs/env.php`, merge this into the web request settings before `$config->toArray(...)`. Replace the placeholder before deployment with the encoded value of at least 32 random bytes generated once for this installation. Never use the placeholder, LUYA's default or a key copied from documentation. All are public.

```php
$config->webComponent('request', [
    'enableCookieValidation' => true,
    'cookieValidationKey' => '<replace with the private site key>',
]);
```

Keep the key outside version control, stable across deployments and identical on all web servers for this installation. Use separate keys for other sites and environments. If you use `getenv('LUYA_COOKIE_VALIDATION_KEY')` instead, first verify that **every web process** receives a non-empty string without printing it. PHP-FPM clears the environment by default. A missing value can make requests that read cookies fail.

Update the admin module to 5.0.7 or later on 5.x, or 6.0.2 or later on 6.x. Update `luyadev/luya-core` to 2.3.4 or later and update Yii as well. Core alone cannot fix admin authentication. On 5.x use this targeted update with your existing lock file. With Composer 2.9 or newer a full `composer update` stops at separate advisories in the JWT packages.

```sh
composer update 'luyadev/luya-module-admin:^5.0.7' 'luyadev/luya-core:^2.3.4' yiisoft/yii2
```

For the separate advisories in the JWT packages see the notes for 5.1.0.

Only for sites that use the `jwt` component: a token must now be signed with the configured `key`. Tokens signed with another or an earlier key are refused, so those clients have to sign in again. The `key` needs at least 32 bytes of key material (256 bits). With a shorter one, current `lcobucci/jwt` versions neither issue tokens nor accept them. If a token may have been misused, review the activity of the configured API user. As before, 5.x does not check the expiry of a token, 6.0 does.

With the default key or validation disabled, the admin hides the remember option and ignores remembered logins even if `adminuser.enableAutoLogin` is true. Session login remains available. The dashboard tells administrators with configuration update permission. Set the key before the admin user is initialized. A late bootstrap may leave remembered login off. An explicit opt-out stays off. Browsers without a User-Agent cannot retain a device login.

Pass codes and tokens as strings. Preserve case, whitespace and leading zeros. The site's `remoteToken` setting may still be an integer. Authenticator and backup codes require an enabled account factor with a non-empty secret. Check recovery access before rollout. Custom identities and access-token event handlers must enforce exact comparisons themselves.

Switch servers together. A key change invalidates old signed cookies. Reload open forms and expect remembered users to sign in again. Server sessions may survive. If a public key was used, arrange a sign-out, revoke outstanding admin logins and device keys, expire affected server sessions and review account activity. Check any separate visitor `user` component that enables automatic login. Disable it until it has a private key and strict identity checks. This patch does not delete records or terminate sessions automatically.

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
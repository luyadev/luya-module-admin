<div class="luya-content">
    <?php if (Yii::$app->adminuser->canApi('api-admin-config', \luya\admin\components\Auth::CAN_UPDATE) && !Yii::$app->adminuser->hasCustomCookieValidationKey()): ?>
        <div class="alert alert-warning" role="alert"><?= \luya\admin\Module::t('dashboard_cookie_key_warning'); ?></div>
    <?php endif; ?>
    <div class="card-columns">
    <?php foreach ($items as $dashboard): /* @var $dashboard \luya\admin\base\DashboardObjectInterface */ ?>
    	<?= $dashboard->getTemplate(); ?>
<?php endforeach; ?>
    </div>
</div>

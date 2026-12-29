<?php

use luya\admin\models\StorageFile;
use luya\admin\Module;
use luya\helpers\Html;
use yii\helpers\VarDumper;

/**
 * UserHistorySummaryActiveWindow Index View.
 *
 * @var $this \luya\admin\ngrest\base\ActiveWindowView
 * @var $model \luya\admin\models\User
 */
?>
<script>
zaa.bootstrap.register('UserHistorySummaryController', ['$scope', function($scope) {

	$scope.pie = false;

    $scope.loadPieCharts = function() {
        $scope.$parent.sendActiveWindowCallback('pie').then(function(response) {
            $scope.pie = response.data;
        });
    };    

    $scope.loadPieCharts();
}]);
</script>
<div class="row" ng-controller="UserHistorySummaryController">
	<div class="col-lg-3">
		<div class="card mb-4">
			<div class="card-header">
				<?= Module::t('aw_userhistorysummary_userdata'); ?>
		 	 </div>
			  	<div class="table-responsive">
					<?php // the ui compiles this view: ng-non-bindable keeps AngularJS from evaluating stored values. Model values can be encoded already.?>
					<table class="table table-sm table-borderless table-striped small" ng-non-bindable>
						<tr>
							<td><?= Module::t('mode_user_title'); ?></td>
							<td><?= $model->getTitleNamed(); ?></td>
						</tr>
						<tr>
							<td><?= Module::t('model_user_name'); ?></td>
							<td><?= Html::encode($model->firstname, false); ?> <?= Html::encode($model->lastname, false); ?></td>
						</tr>
						<tr>
							<td><?= Module::t('mode_user_email'); ?></td>
							<td><a href="mailto:<?= Html::encode($model->email, false); ?>"><?= Html::encode($model->email, false); ?></a></td>
						</tr>
						<tr>
							<td><?= Module::t('model_user_is_deleted'); ?></td>
							<td><?= Yii::$app->formatter->asBoolean($model->is_deleted); ?></td>
						</tr>
						<tr>
							<td><?= Module::t('model_user_groups'); ?></td>
							<td><?= Html::encode(implode(", ", $groups), false); ?></td>
						</tr>
						<tr>
							<td><?= Module::t('model_user_api_last_activity'); ?></td>
							<td><?= Yii::$app->formatter->asDatetime($model->api_last_activity, 'short'); ?></td>
						</tr>
					</table>
				</div>
		</div>
		<div class="card mb-4">
			<div class="card-header">
				<?= Module::t('aw_userhistorysummary_contribcount'); ?>
		 	 </div>
		  	<div class="card-body" ng-if="pie">
			  	<echarts id="userEchart" data="pie"></echarts>
		 	 </div>
		</div>
		<div class="card">
			<div class="card-header">
				<?= Module::t('aw_userhistorysummary_customsettings'); ?>
			</div>
			<div class="table-responsive">
				<table class="table table-sm table-borderless table-striped small" ng-non-bindable>
					<?php foreach ($model->setting->data as $key => $value): ?>
					<tr>
						<td><?= Html::encode($key); ?></td>
						<td><?= Html::encode(VarDumper::dumpAsString($value, 100, false)); ?></td>
					</tr>
					<?php endforeach; ?>
				</table>
			</div>
		</div>
	</div>
	<div class="col-lg-3">
		<div class="card">
		 	<div class="card-header">
		    	<?= Module::t('aw_userhistorysummary_lastsessions'); ?>
				</div>
				<table class="table table-sm table-striped table-borderless table-hoverable small mb-0" ng-non-bindable>
				<?php foreach ($userLogins as $login): ?>
					<tr>
						<td>
						<?php if ($login->is_destroyed): ?>
							<small class="badge badge-danger"><?= Module::t('aw_userhistorysummary_lastsessions_destroyed'); ?></small>
						<?php else: ?>
							<small class="badge badge-success"><?= Module::t('aw_userhistorysummary_lastsessions_active'); ?></small>
						<?php endif; ?>
						</td>
			   	 	<td><?= Yii::$app->formatter->asRelativeTime($login->timestamp_create); ?></td>
					<td class="text-right">
						<?= Html::encode($login->ip); ?>
					</td>
			    <?php ?>
					</tr>
		    <?php endforeach; ?>
				</table>
		</div>
	</div>
	<div class="col-lg-6">
		<div class="card">
		 	<div class="card-header">
		    <?= Module::t('aw_userhistorysummary_ngrestlogs'); ?>
		  	</div>
		  	<ul class="list-group list-group-flush">
			  	<?php foreach ($ngrestLogs as $log): ?>
			    <li class="list-group-item d-flex justify-content-between align-items-center p-2">
			    <span>
			    	<?php if ($log->is_insert): ?>
			    		<i class="material-icons" alt="Added">add_box</i> 
			    	<?php elseif ($log->is_update): ?>
			    		<i class="material-icons" alt="Updated">create</i>
		    		<?php elseif ($log->is_delete): ?>
			    		<i class="material-icons" alt="Deleted">delete</i>
			    	<?php endif; ?>
			    	<span class="badge badge-secondary" ng-non-bindable><?= Html::encode(StorageFile::cleanBaseTableName($log->table_name), false); ?></span>
			    	<span class="badge badge-info" ng-non-bindable>ID #<?= Html::encode($log->pk_value, false); ?></span>
			    	<?= Yii::$app->formatter->asRelativeTime($log->timestamp_create); ?>
			    </span>
			    <?php if (!$log->is_delete): ?>
			    <span class="badge badge-primary badge-pill" ng-click="hiddenElement<?= $log->id; ?>=!hiddenElement<?= $log->id; ?>"><?= Module::t('aw_userhistorysummary_ngrestlogs_detailbtn'); ?></span>
			    <?php endif; ?>
			    </li>
			    <li class="list-group-item p-0" ng-show="hiddenElement<?= $log->id; ?>">
					<div class="table-responsive">
			    	<table class="table table-sm table-striped table-borderless table-hoverable small" ng-non-bindable>
			    		<thead>
			    			<tr>
			    				<th class="w-25"><?= Module::t('aw_userhistorysummary_ngrestlogs_detailattribute'); ?></th>
			    				<th class="w-25"><?= Module::t('aw_userhistorysummary_ngrestlogs_detailold'); ?></th>
			    				<th class="w-50"><?= Module::t('aw_userhistorysummary_ngrestlogs_detailnew'); ?></th>
			    			</tr>
			    		</thead>
			    	<?php if ($log->is_insert): ?>
			    		<?php foreach ($log->attributes_json as $key => $value): if (empty($value)): continue; endif; ?>
			    		<tr>
			    			<td><?= Html::encode($key); ?></td>
			    			<td>-</td>
			    			<td><?= is_scalar($value) ? Html::encode($value) : Html::encode(VarDumper::dumpAsString($value)); /* format data with formatter based on variable type */ ?></td>
			    		</tr>
<?php endforeach; ?>
				    <?php elseif ($log->is_update): ?>
				    	<?php $changes = false;
				        foreach ($log->attributes_json as $key => $value): $oldValue = $log->attributesAttributeDiff($key);
				            if (empty($oldValue)): continue; endif;
				            $changes = true; ?>
			    		<tr>
			    			<td><?= Html::encode($key); ?></td>
			    			<td><?= is_scalar($oldValue) ? Html::encode($oldValue) : Html::encode(VarDumper::dumpAsString($oldValue)); ?></td>
			    			<td><?= is_scalar($value) ? Html::encode($value) : Html::encode(VarDumper::dumpAsString($value)); ?></td>
			    		</tr>
						<?php endforeach; ?>
						<?php if (!$changes): ?>
							<tr>
								<td colspan="3">No changes</td>
							</tr>
						<?php endif; ?>
				    	<?php else: ?>
				    	<?php endif; ?>
			    	</table>
			    	</div>
			    </li>
			    <?php endforeach; ?>
		  	</ul>
		</div>
	</div>
</div>

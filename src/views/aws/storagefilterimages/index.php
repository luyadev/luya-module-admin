<?php
use luya\admin\ngrest\aw\CallbackButtonWidget;
use luya\helpers\Html;

/* @var $model \luya\admin\models\StorageFilter */
?>
<?php if ((is_countable($images) ? count($images) : 0) == 0): ?>
    <div class="alert alert-warning">No images has been generated for this filter yet.</div>
<?php else: ?>
<?= CallbackButtonWidget::widget(['label' => '<i class="material-icons">delete</i><span>Remove '.(is_countable($images) ? count($images) : 0).' Images</span>', 'callback' => 'remove', 'options' => ['class' => 'btn btn-delete']]); ?>
    <?php // the ui compiles this view: ng-non-bindable keeps AngularJS from evaluating stored values?>
    <table class="table table-striped table-bordered mt-3" ng-non-bindable>
        <thead>
            <tr>
                <th>Image</th>
                <th>Path</th>
                <th>Caption</th>
            </tr>
        </thead>
        <tbody>
            <?php foreach ($images as $image): /* @var $image \luya\admin\image\Item */?>
                <tr>
                    <td><img style="max-width: 200px;" src="<?= Html::encode($image->source); ?>" alt="" class="img-fluid"></td>
                    <td><a target="_blank" href="<?= Html::encode($image->source); ?>"><?= Html::encode($image->source); ?></a></td>
                    <td><?= Html::encode($image->caption); ?></td>
                </tr>
<?php endforeach; ?>
        </tbody>
    </table>
<?php endif; ?>

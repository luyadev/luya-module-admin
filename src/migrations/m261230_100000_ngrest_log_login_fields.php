<?php

use luya\admin\models\NgrestLog;
use yii\db\Migration;

/**
 * Removes the login fields of accounts from the change log. The entries stay.
 */
class m261230_100000_ngrest_log_login_fields extends Migration
{
    /**
     * Not safeUp(), a single transaction would hold a large log until its end. After a stop it simply runs again.
     */
    public function up()
    {
        [$changed, $left] = NgrestLog::removeLoginFields($this->db);
        echo "    > login fields removed from $changed log entries\n";
        // no reason to stop the update
        foreach ($left as $entry) {
            echo "    > not readable or not changed, may still hold a login field: entry $entry\n";
        }
    }

    /**
     * There is nothing to bring back.
     */
    public function down()
    {
    }
}

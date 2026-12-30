<?php

use yii\db\Migration;

/**
 * Signs everybody out once, they get a new token with the next login. Reset links sent before stop working.
 */
class m261230_100100_sign_out_users extends Migration
{
    /**
     * {@inheritdoc}
     */
    public function safeUp()
    {
        // API users keep their token, other systems sign in with it
        $this->update('{{%admin_user}}', ['auth_token' => null], ['is_api_user' => false]);
        $this->update('{{%admin_user}}', ['password_verification_token' => null, 'password_verification_token_timestamp' => null]);
        $this->update('{{%admin_user_login}}', ['is_destroyed' => true], ['is_destroyed' => false]);
        $this->delete('{{%admin_user_online}}');
    }

    /**
     * There is nothing to bring back.
     */
    public function safeDown()
    {
    }
}

<?php

namespace admintests\admin\commands;

use admintests\AdminConsoleSqLiteTestCase;
use luya\admin\commands\LogController;
use luya\testsuite\traits\AdminDatabaseTableTrait;
use yii\db\Query;

class LogControllerTest extends AdminConsoleSqLiteTestCase
{
    use AdminDatabaseTableTrait;

    /**
     * @return LogController
     */
    private function createCommand()
    {
        $this->app->mute = 1;
        return new LogController('log', $this->app);
    }

    public function testTables()
    {
        $ctrl = $this->createCommand();


        $this->assertFalse($this->invokeMethod($ctrl, 'validateTables', ['foo']));
        $this->assertFalse($this->invokeMethod($ctrl, 'validateTables', [null]));
        $this->assertTrue($this->invokeMethod($ctrl, 'validateTables', ['all']));
        $this->assertFalse($this->invokeMethod($ctrl, 'validateTables', ['cms_log,butthisiswrong']));
        $this->assertTrue($this->invokeMethod($ctrl, 'validateTables', ['admin_ngrest_log,cms_log']));
    }

    public function testValidateYear()
    {
        $ctrl = $this->createCommand();
        $this->assertTrue($this->invokeMethod($ctrl, 'validateYears'));
        $ctrl->years = -1;
        $this->assertFalse($this->invokeMethod($ctrl, 'validateYears'));
    }

    public function testValidateRows()
    {
        $ctrl = $this->createCommand();
        $this->assertTrue($this->invokeMethod($ctrl, 'validateRows'));
        $ctrl->rows = -1;
        $this->assertFalse($this->invokeMethod($ctrl, 'validateRows'));
    }

    public function testLoginFields()
    {
        $this->createAdminNgRestLogFixture([
            1 => ['id' => 1, 'user_id' => 1, 'timestamp_create' => 1, 'api' => 'api-admin-user', 'attributes_json' => '{"id":1,"password":"x"}'],
        ]);

        $this->assertSame(0, $this->createCommand()->actionLoginFields());
        $this->assertSame('{"id":1}', (new Query())->select('attributes_json')->from('admin_ngrest_log')->scalar($this->app->db));

        // done as far as possible, but somebody has to look at it
        $this->app->db->createCommand()->update('admin_ngrest_log', ['attributes_json' => '{"password":"x'])->execute();
        $this->assertSame(1, $this->createCommand()->actionLoginFields());
        $this->assertSame(1, $this->createCommand()->actionLoginFields(self::class));
    }
}
